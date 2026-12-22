<?php
// src/Vending/AbastoCambioCarrilAplicador.php
// Mueve de verdad lo que AbastoCambioCarril decidio: las piezas viajan al
// carril al que se mudo su medicamento, y cada carril que cambio queda
// apuntando a su producto nuevo.
//
// NO DA DE BAJA NADA. Ninguna pieza sale de la maquina: solo cambian de
// carril. Esa es toda la diferencia con vaciar la unidad, que registra
// cada pieza como merma aunque siga fisicamente dentro.
//
// Invariante que se respeta: carriles.cantidad_actual tiene que ser igual
// a la suma de cantidad_actual de sus lotes -- maquina_vaciar_stock.php se
// niega a trabajar si encuentra un carril donde no cuadre. Por eso al
// final NO se suma ni se resta: se RECALCULA desde los lotes, que es la
// unica forma de que no pueda quedar descuadrado.
declare(strict_types=1);

namespace App\Vending;

use PDO;

final class AbastoCambioCarrilAplicador
{
    /**
     * Crea la bitacora si falta, igual que SalidaRegistrador::asegurarTablas()
     * y TraspasoService::asegurarEsquema(): el proyecto crea sus tablas desde
     * el codigo, no con migraciones aparte.
     */
    public static function asegurarTablas(PDO $pdo): void
    {
        $pdo->exec("
            IF OBJECT_ID('vendingm.reubicaciones_carril', 'U') IS NULL
            BEGIN
                CREATE TABLE vendingm.reubicaciones_carril (
                    id_reubicacion INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
                    id_maquina INT NOT NULL,
                    id_carril_origen INT NOT NULL,
                    id_carril_destino INT NULL,
                    id_producto_sale INT NOT NULL,
                    id_producto_entra INT NOT NULL,
                    piezas INT NOT NULL,
                    usuario NVARCHAR(150) NULL,
                    archivo NVARCHAR(260) NULL,
                    fecha DATETIME2 NOT NULL CONSTRAINT DF_reubicacion_fecha DEFAULT SYSDATETIME()
                );
                CREATE INDEX IX_reubicacion_maquina_fecha
                    ON vendingm.reubicaciones_carril (id_maquina, fecha DESC);
            END
        ");
    }

    /**
     * @param list<array<string,mixed>> $cambios salida de AbastoCambioCarril::analizar()
     * @param array<string,array<string,mixed>> $hoy estado real, con id_carril
     * @return array{aplicados:int, reubicados:int, piezas:int, detalle:list<string>,
     *               altas:list<array{codigo:string,nombre:string}>}
     */
    public static function aplicar(
        PDO $pdo,
        int $idMaquina,
        array $cambios,
        array $hoy,
        string $usuario,
        string $archivo = ''
    ): array {
        $utiles = array_values(array_filter(
            $cambios,
            static fn(array $c): bool => $c['tipo'] !== 'bloqueado'
        ));
        if ($utiles === []) {
            return ['aplicados' => 0, 'reubicados' => 0, 'piezas' => 0, 'detalle' => [], 'altas' => []];
        }

        self::asegurarTablas($pdo);

        // --- 1. Producto nuevo de cada carril, por codigo de barras.
        $productos = CatalogoVending::porCodigo(
            $pdo,
            array_map(static fn(array $c): string => (string) $c['entra']['codigo'], $utiles)
        );

        // --- 2. Lotes que viajan. Se capturan los id ANTES de mover nada:
        // en un intercambio mutuo, mover el primer carril y luego consultar
        // el segundo ya devolveria los lotes recien llegados. Con los id en
        // la mano, el orden deja de importar.
        $viajes = [];
        foreach ($utiles as $c) {
            if ($c['tipo'] !== 'reubicacion') {
                continue;
            }
            $origen  = (int) $hoy[$c['llave']]['id_carril'];
            $destino = (int) $hoy[$c['destino']['llave']]['id_carril'];
            $stmt    = $pdo->prepare(
                'SELECT id_lote FROM vendingm.lotes WHERE id_carril = :c AND cantidad_actual > 0'
            );
            $stmt->execute(['c' => $origen]);
            foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $idLote) {
                $viajes[$idLote] = $destino;
            }
        }

        $tocados = [];
        $detalle = [];
        $piezas  = 0;
        $reubicados = 0;
        $altas   = [];

        $transaccionPropia = !$pdo->inTransaction();
        if ($transaccionPropia) {
            $pdo->beginTransaction();
        }

        try {
            // --- 2b. Alta de los medicamentos que el catalogo todavia no
            // tiene. Va DENTRO de la transaccion a proposito: si algo falla
            // mas abajo, el alta se revierte con lo demas y no queda un
            // producto creado por un cambio que no llego a aplicarse.
            foreach ($utiles as $c) {
                $codigo = trim((string) $c['entra']['codigo']);
                if ($codigo === '' || isset($productos[$codigo])) {
                    continue;
                }
                $idNuevo = CatalogoVending::darDeAlta($pdo, [
                    'codigo'    => $codigo,
                    'nombre'    => (string) ($c['entra']['nombre'] ?? ''),
                    'comercial' => (string) ($c['entra']['comercial'] ?? ''),
                    'clave'     => (string) ($c['entra']['clave'] ?? ''),
                    'sustancia' => (string) ($c['entra']['sustancia'] ?? ''),
                ]);
                $productos[$codigo] = $idNuevo;

                $etiqueta = trim((string) ($c['entra']['comercial'] ?? ''));
                if ($etiqueta === '') {
                    $etiqueta = trim((string) ($c['entra']['nombre'] ?? ''));
                }
                $altas[$codigo] = [
                    'codigo' => $codigo,
                    'nombre' => $etiqueta !== '' ? $etiqueta : $codigo,
                ];
            }

            // --- 3. Los lotes cambian de carril. El producto del lote NO se
            // toca: sigue siendo el mismo medicamento, solo que en otro sitio.
            $mover = $pdo->prepare(
                'UPDATE vendingm.lotes SET id_carril = :destino WHERE id_lote = :lote'
            );
            foreach ($viajes as $idLote => $destino) {
                $mover->execute(['destino' => $destino, 'lote' => $idLote]);
            }

            // --- 4. Cada carril que cambio apunta a su producto nuevo.
            $reasignar = $pdo->prepare(
                'UPDATE vendingm.carriles
                    SET id_producto = :producto, fecha_actualizacion = SYSDATETIME()
                  WHERE id_carril = :carril'
            );
            $bitacora = $pdo->prepare(
                'INSERT INTO vendingm.reubicaciones_carril
                 (id_maquina, id_carril_origen, id_carril_destino, id_producto_sale,
                  id_producto_entra, piezas, usuario, archivo)
                 VALUES (:maquina, :origen, :destino, :sale, :entra, :piezas, :usuario, :archivo)'
            );

            foreach ($utiles as $c) {
                $origen     = (int) $hoy[$c['llave']]['id_carril'];
                $idEntra    = $productos[$c['entra']['codigo']] ?? null;
                // El que sale es el que el carril tiene AHORA, leido de la
                // propia fila: buscarlo por codigo fallaria si el medicamento
                // se dio de baja del catalogo, y la bitacora quedaria con el
                // producto equivocado justo cuando mas importa saberlo.
                $idSale     = (int) $hoy[$c['llave']]['id_producto'];
                if ($idEntra === null) {
                    // Con el alta de 2b esto solo puede pasar si la fila no
                    // trajo codigo de barras: sin el no hay con que dar de
                    // alta ni a que apuntar el carril.
                    throw new \RuntimeException(
                        'El carril ' . $c['numero_carril'] . ' cambia a un medicamento sin codigo '
                        . 'de barras en el Excel. Sin ese dato no se puede saber de cual se trata.'
                    );
                }

                $reasignar->execute(['producto' => $idEntra, 'carril' => $origen]);
                $tocados[$origen] = true;

                $destino = null;
                if ($c['tipo'] === 'reubicacion') {
                    $destino = (int) $hoy[$c['destino']['llave']]['id_carril'];
                    $tocados[$destino] = true;
                    $piezas += (int) $c['sale']['piezas'];
                    $reubicados++;
                    $detalle[] = $c['sale']['nombre'] . ': ' . $c['sale']['piezas']
                        . ' pieza(s) del carril ' . $c['numero_carril'] . ' al ' . $c['destino']['numero_carril'];
                } else {
                    $detalle[] = 'Carril ' . $c['numero_carril'] . ' (vacio): de '
                        . $c['sale']['nombre'] . ' a ' . $c['entra']['nombre'];
                }

                $bitacora->execute([
                    'maquina' => $idMaquina,
                    'origen'  => $origen,
                    'destino' => $destino,
                    'sale'    => $idSale,
                    'entra'   => $idEntra,
                    'piezas'  => (int) $c['sale']['piezas'],
                    'usuario' => $usuario !== '' ? mb_substr($usuario, 0, 150) : null,
                    'archivo' => $archivo !== '' ? mb_substr($archivo, 0, 260) : null,
                ]);
            }

            // --- 5. Se RECALCULA cantidad_actual desde los lotes, no se ajusta
            // a mano: asi el carril no puede quedar descuadrado con sus lotes
            // pase lo que pase arriba. id_lote_actual queda en el lote vivo que
            // caduca antes, que es el que va a salir primero (FEFO).
            if ($tocados !== []) {
                $ids = implode(',', array_map('intval', array_keys($tocados)));
                $pdo->exec(
                    "UPDATE ca
                        SET cantidad_actual = ISNULL((
                                SELECT SUM(l.cantidad_actual) FROM vendingm.lotes l
                                 WHERE l.id_carril = ca.id_carril AND l.cantidad_actual > 0
                            ), 0),
                            id_lote_actual = (
                                SELECT TOP 1 l2.id_lote FROM vendingm.lotes l2
                                 WHERE l2.id_carril = ca.id_carril AND l2.cantidad_actual > 0
                                 ORDER BY l2.fecha_caducidad ASC, l2.id_lote ASC
                            ),
                            fecha_actualizacion = SYSDATETIME()
                       FROM vendingm.carriles ca
                      WHERE ca.id_carril IN ({$ids})"
                );
            }

            if ($transaccionPropia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($transaccionPropia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'aplicados'  => count($utiles),
            'reubicados' => $reubicados,
            'piezas'     => $piezas,
            'detalle'    => $detalle,
            'altas'      => array_values($altas),
        ];
    }
}
