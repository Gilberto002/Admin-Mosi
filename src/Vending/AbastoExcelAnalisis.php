<?php
// src/Vending/AbastoExcelAnalisis.php
// Derivacion compartida del resurtido por Excel: lee el archivo, resuelve
// cabina -> maquina, consulta como esta la unidad HOY y corre las dos
// cuentas (cambios de carril y reparto de piezas).
//
// Vive aqui, y no dentro de un endpoint, porque la usan DOS: el que
// muestra la vista previa y el que aplica los cambios de carril. Si cada
// uno derivara lo suyo, podrian divergir y se aplicaria algo distinto de
// lo que la persona vio y confirmo.
//
// Por eso tambien el endpoint que aplica NO recibe el plan del navegador:
// recibe el mismo archivo y lo vuelve a derivar contra el estado del
// momento. Un plan de hace diez minutos, con la maquina ya movida por
// otra persona, no se aplica a ciegas.
declare(strict_types=1);

namespace App\Vending;

use App\Import\ExcelPlanimetriaReader;
use PDO;

final class AbastoExcelAnalisis
{
    /**
     * @return array{
     *   filas:list<array<string,mixed>>, porCabina:array<int,int>,
     *   hoy:array<string,array<string,mixed>>, estado:array<string,array<string,mixed>>,
     *   cambios:list<array<string,mixed>>, lineas:list<array<string,mixed>>,
     *   resumen:array<string,int>
     * }
     */
    public static function de(
        PDO $pdo,
        string $rutaExcel,
        int $idMaquina,
        bool $apartarRepetidos = false,
        bool $desdeSucursal = true
    ): array
    {
        $lector = new ExcelPlanimetriaReader();
        $filas  = $lector->leer($rutaExcel);
        if ($filas === []) {
            throw new \RuntimeException(
                'El Excel no trae ninguna fila que se pueda leer. Usa la plantilla de carga de '
                . 'stock, con sus encabezados en la primera fila.'
            );
        }

        $porCabina = self::cabinas($pdo, $idMaquina);
        $hoy       = self::estadoActual($pdo, $porCabina);

        // Primero los cambios de carril: dejan el estado proyectado sobre el
        // que se reparte. Si se repartiera sobre el estado de hoy, un carril
        // que va a cambiar de medicamento se descartaria siempre.
        $cambio  = AbastoCambioCarril::analizar($filas, $porCabina, $hoy);

        // Un carril puede cambiar a un medicamento que todavia no esta en el
        // catalogo de la vending. Antes eso tronaba al confirmar, a mitad de
        // la transaccion. Ahora se sabe desde la vista previa cuales son, y
        // el alta se hace sola al aplicar el cambio.
        $cambio['cambios'] = self::marcarAltas($pdo, $cambio['cambios']);

        // Lo que el traspaso real va a exigir, comprobado ANTES de empezar.
        $sucursales = self::sucursalesVinculadas($pdo, $porCabina);
        // Los codigos del Excel Y los del carril: la carga se ejecuta con el
        // del carril, y un Excel puede venir sin codigo. Preguntando solo por
        // los del Excel, un carril cuyo producto no tiene mapeo de almacen
        // pasaba la vista previa y tronaba a mitad del surtido.
        $upc = self::upcMapeados($pdo, array_merge(
            array_column($filas, 'codigo_barras'),
            self::codigosDeLosCarriles($filas, $porCabina, $cambio['estado'])
        ));

        // EL STOCK REAL DE LA SUCURSAL. Desde el 22/12/2026 es el que manda:
        // la cantidad, el lote y la caducidad salen de aqui, y del Excel solo
        // se lee que medicamento va en que carril. El motivo esta en
        // AbastoSucursalStock: estos archivos no son confiables en nada mas.
        //
        // Se consulta UNA VEZ por sucursal, con todos los codigos que el Excel
        // menciona, y el reparto va descontando el pool conforme los carriles
        // lo reclaman.
        $stockSucursal = null;
        if ($desdeSucursal) {
            $stockSucursal = [];
            $codigos = self::codigosDeLosCarriles($filas, $porCabina, $cambio['estado']);
            foreach (array_unique(array_filter(array_values($sucursales), static fn($s) => $s !== null)) as $idSuc) {
                foreach (AbastoSucursalStock::porCodigo($pdo, (int) $idSuc, $codigos) as $cod => $s) {
                    $stockSucursal[$idSuc . ':' . $cod] = $s;
                }
            }
        }

        $reparto = AbastoExcelReparto::repartir(
            $filas, $porCabina, $cambio['estado'], $apartarRepetidos, $upc,
            $lector->encabezadoCantidad(), $stockSucursal, $sucursales
        );

        return [
            'filas'     => $filas,
            'porCabina' => $porCabina,
            'hoy'       => $hoy,
            'estado'    => $cambio['estado'],
            'cambios'   => $cambio['cambios'],
            'altas'     => self::altasPendientes($cambio['cambios']),
            'lineas'     => $reparto['lineas'],
            'resumen'    => $reparto['resumen'],
            'sucursales' => $sucursales,
            // Lo que la sucursal tiene, por si la pantalla quiere resumirlo
            // aparte de renglon por renglon.
            'stock_sucursal' => $stockSucursal,
            'modo_sucursal'  => $desdeSucursal,
        ];
    }

    /**
     * Los codigos de barras que hay que consultar en la sucursal.
     *
     * Son los del CARRIL, no los del Excel: la carga se ejecuta con el
     * producto que el carril tiene (ya proyectado con los cambios de carril
     * que se vayan a aplicar), y el Excel puede venir sin codigo. Preguntar
     * por el codigo del Excel traeria stock de un medicamento que ese carril
     * no dispensa.
     *
     * @param list<array<string,mixed>> $filas
     * @param array<int,int> $porCabina
     * @param array<string,array<string,mixed>> $estado
     * @return list<string>
     */
    public static function codigosDeLosCarriles(array $filas, array $porCabina, array $estado): array
    {
        $codigos = [];
        foreach ($filas as $f) {
            $cabina = (int) (($f['cabina'] ?? 1) ?: 1);
            $carril = $f['numero_carril'] ?? null;
            if ($carril === null || !isset($porCabina[$cabina])) {
                continue;
            }
            $llave = $porCabina[$cabina] . ':' . (int) $carril;
            $cod   = trim((string) ($estado[$llave]['codigo_barras'] ?? ''));
            if ($cod !== '') {
                $codigos[$cod] = true;
            }
        }

        return array_keys($codigos);
    }

    /**
     * Cabina N -> maquina, por ORDEN DE ALTA (id_maquina ascendente), que es
     * el unico criterio estable en vendingm.maquinas. Mismo que usa
     * PlanimetriaImportador: si cambia alla, tiene que cambiar aqui.
     *
     * @return array<int,int>
     */
    public static function cabinas(PDO $pdo, int $idMaquina): array
    {
        $stmt = $pdo->prepare(
            'SELECT id_maquina FROM vendingm.maquinas
              WHERE id_maquina_padre = :padre AND rol_maquina = 2
              ORDER BY id_maquina'
        );
        $stmt->execute(['padre' => $idMaquina]);

        $porCabina = [1 => $idMaquina];
        foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $i => $idSec) {
            $porCabina[$i + 2] = $idSec;
        }

        return $porCabina;
    }

    /**
     * Como esta cada carril ahora mismo. Se excluyen los multiplos de 10,
     * que no existen en la maquina (misma regla que AbastoMaquinas y que el
     * lector del Excel).
     *
     * @param array<int,int> $porCabina
     * @return array<string,array{id_carril:int,id_producto:int,stock:int,capacidad:int,codigo_barras:string,nombre:string}>
     */
    /**
     * Sucursal real vinculada a cada maquina del conjunto.
     *
     * Surtir un carril es un traspaso real desde esa sucursal (ver
     * App\Vending\TraspasoService). Si la maquina no tiene ninguna,
     * api/resurtir_vendingm.php contesta 422 y NO se carga ni una pieza: no es
     * un problema de un renglon, es que no se puede cargar nada.
     *
     * @param array<int|string, int> $porCabina
     * @return array<int, int|null> id_maquina => id_sucursal_clinica (o null)
     */
    public static function sucursalesVinculadas(PDO $pdo, array $porCabina): array
    {
        $sucursales = [];
        foreach (array_unique(array_values($porCabina)) as $idMaquina) {
            $stmt = $pdo->prepare(
                'SELECT id_sucursal_clinica FROM vendingm.maquinas WHERE id_maquina = :m'
            );
            $stmt->execute(['m' => $idMaquina]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            $valor = $fila['id_sucursal_clinica'] ?? null;
            $sucursales[(int) $idMaquina] = $valor === null ? null : (int) $valor;
        }

        return $sucursales;
    }

    /**
     * Cuales de estos codigos de barras estan mapeados al catalogo de almacen.
     *
     * El traspaso necesita el id_UPC de cat_ProductosAlmacenMaster, que es OTRO
     * catalogo distinto de vendingm.productos. Un codigo puede estar bien dado
     * de alta en el catalogo de la vending y aun asi no tener mapeo de almacen;
     * entonces LoteRegistrador lo devuelve sin traspasar y la carga se detiene
     * en ese renglon. Comprobarlo aqui es la diferencia entre enterarse antes
     * de empezar o en el lote 40 de 96.
     *
     * @param list<string> $codigos
     * @return array<string, true> los codigos que SI tienen mapeo
     */
    public static function upcMapeados(PDO $pdo, array $codigos): array
    {
        $limpios = [];
        foreach ($codigos as $codigo) {
            $codigo = trim((string) $codigo);
            if ($codigo !== '') { $limpios[$codigo] = true; }
        }
        if ($limpios === []) { return []; }

        $mapeados = [];
        foreach (array_chunk(array_keys($limpios), 500) as $tanda) {
            $marcas = implode(',', array_fill(0, count($tanda), '?'));
            $stmt = $pdo->prepare(
                "SELECT id_UPC FROM cat_ProductosAlmacenMaster WHERE id_UPC IN ($marcas)"
            );
            $stmt->execute($tanda);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $upc) {
                $mapeados[trim((string) $upc)] = true;
            }
        }

        return $mapeados;
    }

    public static function estadoActual(PDO $pdo, array $porCabina): array
    {
        $marcas = implode(',', array_fill(0, count($porCabina), '?'));
        $stmt   = $pdo->prepare(
            "SELECT ca.id_carril, ca.id_maquina, ca.numero_carril, ca.cantidad_actual,
                    CASE WHEN ca.capacidad_maxima > 0 THEN ca.capacidad_maxima ELSE 0 END AS capacidad,
                    p.id_producto, p.codigo_barras, p.nombre
               FROM vendingm.carriles ca
               INNER JOIN vendingm.productos p ON p.id_producto = ca.id_producto
              WHERE ca.id_maquina IN ({$marcas})
                AND ca.numero_carril % 10 <> 0"
        );
        $stmt->execute(array_values($porCabina));

        $hoy    = [];
        $porId  = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $llave = (int) $c['id_maquina'] . ':' . (int) $c['numero_carril'];
            $hoy[$llave] = [
                'id_carril'     => (int) $c['id_carril'],
                'id_producto'   => (int) $c['id_producto'],
                'stock'         => (int) $c['cantidad_actual'],
                'capacidad'     => (int) $c['capacidad'],
                'codigo_barras' => trim((string) $c['codigo_barras']),
                'nombre'        => trim((string) $c['nombre']),
                'lotes'         => [],
            ];
            $porId[(int) $c['id_carril']] = $llave;
        }

        // Lotes CON PIEZAS de cada carril. Sirven para reconocer un renglon
        // que ya esta dentro: un respaldo del stock repite los lotes que la
        // maquina tiene, una entrega trae otros. Los agotados no se traen:
        // son historia y no deben estorbar una entrada nueva del mismo lote.
        // Se lee por tandas como en AbastoMaquinas, que una unidad grande
        // pasa del millar de lotes.
        foreach (array_chunk(array_keys($porId), 1000) as $tanda) {
            $stmtL = $pdo->query(
                'SELECT id_carril, numero_lote, fecha_caducidad
                   FROM vendingm.lotes
                  WHERE id_carril IN (' . implode(',', $tanda) . ') AND cantidad_actual > 0'
            );
            foreach ($stmtL->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $llave = $porId[(int) $l['id_carril']] ?? null;
                if ($llave === null) {
                    continue;
                }
                $hoy[$llave]['lotes'][] = [
                    'numero_lote'     => trim((string) $l['numero_lote']),
                    'fecha_caducidad' => substr((string) $l['fecha_caducidad'], 0, 10),
                    'cantidad'        => 1,   // solo interesa que exista con piezas
                ];
            }
        }

        return $hoy;
    }

    /**
     * Marca cada cambio con si su medicamento ya esta en el catalogo de la
     * vending. El que no lo este se dara de alta al aplicar el cambio, no
     * antes: si la persona cancela, no queda un producto suelto creado por
     * una vista previa que nadie confirmo.
     *
     * @param list<array<string,mixed>> $cambios
     * @return list<array<string,mixed>>
     */
    private static function marcarAltas(PDO $pdo, array $cambios): array
    {
        $codigos = [];
        foreach ($cambios as $c) {
            if ($c['tipo'] !== 'bloqueado') {
                $codigos[] = (string) ($c['entra']['codigo'] ?? '');
            }
        }
        $enCatalogo = CatalogoVending::porCodigo($pdo, $codigos);

        foreach ($cambios as $i => $c) {
            $codigo = trim((string) ($c['entra']['codigo'] ?? ''));
            // Un cambio bloqueado no se va a aplicar, asi que no da de alta
            // nada: anunciarlo seria prometer un alta que no va a ocurrir.
            $cambios[$i]['alta'] = $c['tipo'] !== 'bloqueado'
                && $codigo !== ''
                && !isset($enCatalogo[$codigo]);
        }

        return $cambios;
    }

    /**
     * Los medicamentos que se van a dar de alta, uno por codigo, para
     * avisarlo en la vista previa.
     *
     * @param list<array<string,mixed>> $cambios
     * @return list<array{codigo:string,nombre:string,carril:int,cabina:int}>
     */
    private static function altasPendientes(array $cambios): array
    {
        $altas = [];
        foreach ($cambios as $c) {
            if (empty($c['alta'])) {
                continue;
            }
            $codigo = trim((string) $c['entra']['codigo']);
            if (isset($altas[$codigo])) {
                continue;                    // el mismo medicamento en dos carriles
            }
            $nombre = trim((string) ($c['entra']['comercial'] ?? ''));
            if ($nombre === '') {
                $nombre = trim((string) ($c['entra']['nombre'] ?? ''));
            }
            $altas[$codigo] = [
                'codigo' => $codigo,
                'nombre' => $nombre !== '' ? $nombre : $codigo,
                'carril' => (int) $c['numero_carril'],
                'cabina' => (int) $c['cabina'],
            ];
        }

        return array_values($altas);
    }
}
