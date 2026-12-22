<?php
// src/Vending/PlanogramaEditorAplicador.php
//
// Aplica lo que el editor de planograma derivo: reasigna carriles, mueve
// lotes entre ellos y devuelve a la sucursal las piezas del medicamento que
// deja de estar en un carril.
//
// TODO EN UNA TRANSACCION. Un planograma a medias es peor que no tocarlo:
// deja carriles apuntando a un medicamento cuyas piezas ya se devolvieron, o
// piezas devueltas de un carril que sigue diciendo que las tiene.
//
// La devolucion usa TraspasoService::registrarCorreccion(), que es el reverso
// exacto de cargarStockFisico() (virtual -> sucursal real, motivo 19). No se
// inventa un movimiento nuevo: devolver lo que se habia cargado a un carril
// ES una correccion de resurtido. No se usa la devolucion por vencimiento,
// que va a cuarentena y es para stock vencido.

declare(strict_types=1);

namespace App\Vending;

use App\Import\LoteRegistrador;
use PDO;

final class PlanogramaEditorAplicador
{
    /**
     * @param list<array<string,mixed>> $carriles   de PlanogramaEditor::derivar()
     * @param list<array<string,mixed>> $devueltos  de PlanogramaEditor::derivar()
     * @param list<array<string,mixed>> $cargas     de PlanogramaEditor::derivar()
     * @param array<string,array<string,mixed>> $hoy
     * @param array<int,int|null> $sucursalPorMaquina
     * @return array{carriles:int,devueltos:int,cargas:int,piezas_devueltas:int,piezas_movidas:int,piezas_cargadas:int,detalle:list<string>,folios:list<array<string,mixed>>,altas:list<array<string,mixed>>}
     */
    public static function aplicar(
        PDO $pdo,
        int $idMaquina,
        array $carriles,
        array $devueltos,
        array $cargas,
        array $hoy,
        array $sucursalPorMaquina,
        string $usuario,
        int $idOperador
    ): array {
        if ($carriles === [] && $devueltos === [] && $cargas === []) {
            return ['carriles' => 0, 'devueltos' => 0, 'cargas' => 0, 'piezas_devueltas' => 0,
                    'piezas_movidas' => 0, 'piezas_cargadas' => 0,
                    'detalle' => [], 'folios' => [], 'altas' => []];
        }

        AbastoCambioCarrilAplicador::asegurarTablas($pdo);

        $transaccionPropia = !$pdo->inTransaction();
        if ($transaccionPropia) {
            $pdo->beginTransaction();
        }

        try {
            // --- 1. LOS LOTES QUE SE DEVUELVEN A LA SUCURSAL, capturados
            // antes de tocar nada.
            $aVaciar = [];
            $devueltoLote = [];
            foreach ($devueltos as $d) {
                $idCarril = (int) ($hoy[$d['llave']]['id_carril'] ?? 0);
                if ($idCarril > 0) {
                    $aVaciar[$idCarril] = self::lotesVivos($pdo, $idCarril);
                    foreach ($aVaciar[$idCarril] as $idLote) {
                        $devueltoLote[$idLote] = true;
                    }
                }
            }

            // --- 2. LOS LOTES QUE VIAJAN ENTRE CARRILES, tambien antes de
            // mover nada: en un intercambio, mover el primer carril y luego
            // consultar el segundo ya devolveria los lotes recien llegados.
            // Con los id en la mano, el orden deja de importar. Mismo motivo
            // que en AbastoCambioCarrilAplicador.
            //
            // UN LOTE DEVUELTO NO VIAJA. Puede estar en los dos sitios: se
            // arrastra un medicamento de la sucursal a un carril (sus piezas
            // vuelven) y despues ese carril se intercambia con otro. Sin esta
            // exclusion, el lote ya agotado acabaria colgando del carril
            // destino -- con cero piezas, asi que las cuentas cuadran igual,
            // pero el historico del carril mostraria un medicamento que
            // nunca estuvo ahi.
            $viajes = [];
            foreach ($carriles as $c) {
                if ($c['desde_llave'] === null) {
                    continue;
                }
                $origen = (int) ($hoy[(string) $c['desde_llave']]['id_carril'] ?? 0);
                if ($origen <= 0) {
                    continue;
                }
                foreach (self::lotesVivos($pdo, $origen) as $idLote) {
                    if (isset($devueltoLote[$idLote])) {
                        continue;
                    }
                    $viajes[$idLote] = (int) $c['id_carril'];
                }
            }

            // --- 3. Alta en el catalogo de la vending de lo que no este.
            // Un medicamento de la sucursal puede no existir todavia en
            // vendingm.productos, y un carril no puede apuntar a lo que no
            // esta dado de alta.
            $altas     = [];
            $productos = CatalogoVending::porCodigo($pdo, array_merge(
                array_map(static fn(array $c): string => (string) $c['entra']['codigo'], $carriles),
                array_map(static fn(array $g): string => (string) $g['codigo'], $cargas)
            ));
            foreach ($carriles as $c) {
                $cod = (string) $c['entra']['codigo'];
                if ($cod === '' || isset($productos[$cod])) {
                    continue;
                }
                $productos[$cod] = CatalogoVending::darDeAlta($pdo, [
                    'codigo'    => $cod,
                    'nombre'    => (string) $c['entra']['nombre'],
                    'clave'     => (string) ($c['entra']['clave'] ?? ''),
                    'comercial' => '',
                    'sustancia' => '',
                ]);
                $altas[] = ['codigo' => $cod, 'nombre' => (string) $c['entra']['nombre']];
            }

            // --- 4. DEVOLVER A LA SUCURSAL. Primero el movimiento real de
            // inventario y luego el vaciado del carril: si el traspaso no se
            // puede hacer, revienta aqui y nada queda a medias.
            $folios          = [];
            $piezasDevueltas = 0;
            $detalle         = [];
            foreach ($devueltos as $d) {
                $idSucursal = $sucursalPorMaquina[$idMaquina] ?? null;
                if ($idSucursal === null) {
                    throw new \RuntimeException(
                        'La maquina no tiene sucursal vinculada, asi que las ' . $d['piezas']
                        . ' pieza(s) de ' . $d['nombre'] . ' no tienen a donde volver.'
                    );
                }
                $idProductoAlmacen = TraspasoService::resolverIdProductoAlmacenPorUpc($pdo, (string) $d['codigo']);
                if ($idProductoAlmacen === null) {
                    throw new \RuntimeException(
                        $d['nombre'] . ' (' . $d['codigo'] . ') no esta mapeado al catalogo de almacen, '
                        . 'asi que sus ' . $d['piezas'] . ' pieza(s) no se pueden devolver a la sucursal. '
                        . 'Saca ese medicamento del carril por el camino de siempre antes de reasignarlo.'
                    );
                }

                $res = TraspasoService::registrarCorreccion(
                    $pdo, $idProductoAlmacen, (int) $d['piezas'], (int) $idSucursal, $idOperador
                );
                if (!empty($res['id_traspaso'])) {
                    $folios[] = [
                        'folio'         => (int) $res['id_traspaso'],
                        'numero_carril' => $d['numero_carril'],
                        'cantidad'      => (int) $res['cantidad_movida'],
                        'completo'      => (bool) $res['completo'],
                        'nombre'        => (string) $d['nombre'],
                    ];
                }
                $piezasDevueltas += (int) $res['cantidad_movida'];
                $detalle[] = $d['nombre'] . ': ' . (int) $res['cantidad_movida']
                    . ' pieza(s) del carril ' . $d['numero_carril'] . ' de vuelta a la sucursal'
                    . ($res['completo'] ? '' : ' (devolucion parcial)');
            }

            // Los lotes del carril se agotan: esas piezas ya no estan en la
            // maquina. No se borran, para que el historico siga contando lo
            // que paso con ellas.
            $vaciar = $pdo->prepare(
                'UPDATE vendingm.lotes SET cantidad_actual = 0 WHERE id_lote = :lote'
            );
            $tocados = [];
            foreach ($aVaciar as $idCarril => $lotes) {
                foreach ($lotes as $idLote) {
                    $vaciar->execute(['lote' => $idLote]);
                }
                $tocados[$idCarril] = true;
            }

            // --- 5. Los lotes que se quedan en la maquina cambian de carril.
            $mover = $pdo->prepare('UPDATE vendingm.lotes SET id_carril = :destino WHERE id_lote = :lote');
            foreach ($viajes as $idLote => $destino) {
                $mover->execute(['destino' => $destino, 'lote' => $idLote]);
            }

            // --- 6. Cada carril apunta a su medicamento nuevo, con bitacora.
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

            $piezasMovidas = 0;
            foreach ($carriles as $c) {
                $idCarril = (int) $c['id_carril'];
                $idEntra  = $productos[(string) $c['entra']['codigo']] ?? null;
                if ($idEntra === null) {
                    throw new \RuntimeException(
                        'El carril ' . $c['numero_carril'] . ' no tiene a que medicamento apuntar: '
                        . 'falta el codigo de barras.'
                    );
                }

                $reasignar->execute(['producto' => $idEntra, 'carril' => $idCarril]);
                $tocados[$idCarril] = true;
                $piezasMovidas     += (int) $c['piezas_viajan'];

                $bitacora->execute([
                    'maquina' => $idMaquina,
                    'origen'  => $idCarril,
                    'destino' => null,
                    'sale'    => (int) $c['sale']['id_producto'],
                    'entra'   => $idEntra,
                    'piezas'  => (int) $c['piezas_viajan'],
                    'usuario' => $usuario !== '' ? mb_substr($usuario, 0, 150) : null,
                    'archivo' => 'Editor de planograma',
                ]);

                $detalle[] = $c['desde_carril'] !== null
                    ? 'Carril ' . $c['numero_carril'] . ': entra ' . $c['entra']['nombre']
                      . ' con sus ' . (int) $c['piezas_viajan'] . ' pieza(s), del carril ' . $c['desde_carril']
                    : 'Carril ' . $c['numero_carril'] . ': de ' . $c['sale']['nombre']
                      . ' a ' . $c['entra']['nombre'];
            }

            // --- 6.5 SURTIR los carriles. Se reusa el camino del abasto
            // (LoteRegistrador -> TraspasoService), no uno nuevo: asi cada
            // carga descuenta de verdad de la sucursal y deja su folio de
            // traspaso, igual que surtir a mano o por Excel.
            //
            // Va DESPUES de reasignar los carriles: el carril ya apunta a su
            // medicamento nuevo cuando le entran los lotes. Y ANTES del
            // recalculo, para que la suma final incluya lo que acaba de
            // entrar.
            //
            // Los lotes concretos los elige el traspaso por caducidad; lo que
            // se anota en el carril es lo que de verdad salio de la sucursal
            // (lotesDeSucursal = true), no una etiqueta inventada aqui.
            $piezasCargadas = 0;
            if ($cargas !== []) {
                $porMaquina = [];
                foreach ($cargas as $g) {
                    $llave = (string) $g['llave'];
                    $corte = strpos($llave, ':');
                    if ($corte === false) {
                        continue;
                    }
                    $idMaq  = (int) substr($llave, 0, $corte);
                    $numero = (int) substr($llave, $corte + 1);
                    $cod    = (string) $g['codigo'];
                    // El id del catalogo manda sobre el que traia el estado:
                    // si el medicamento se acaba de dar de alta arriba, el
                    // del estado es null.
                    $idProducto = (int) ($productos[$cod] ?? $g['id_producto'] ?? 0);
                    if ($idProducto <= 0 || (int) $g['piezas'] <= 0) {
                        continue;
                    }
                    $porMaquina[$idMaq][] = [
                        'numero_carril'   => $numero,
                        'id_producto'     => $idProducto,
                        'cantidad'        => (int) $g['piezas'],
                        // En modo sucursal el lote y la caducidad los pone el
                        // traspaso; estos solo son el respaldo que no se usa.
                        'numero_lote'     => '',
                        'fecha_caducidad' => '',
                        'nombre'          => (string) $g['nombre'],
                    ];
                }

                foreach ($porMaquina as $idMaq => $lotes) {
                    $idSucOrigen = $sucursalPorMaquina[$idMaq] ?? null;
                    if ($idSucOrigen === null) {
                        throw new \RuntimeException(
                            'La cabina ' . $idMaq . ' no tiene sucursal de farmacia vinculada, '
                            . 'asi que no hay de donde traspasarle piezas.'
                        );
                    }

                    $insReab = $pdo->prepare(
                        'INSERT INTO vendingm.reabastecimientos (nombre_archivo_origen, usuario_operador, observaciones)
                         OUTPUT INSERTED.id_reabastecimiento
                         VALUES (:origen, :usuario, :obs)'
                    );
                    $insReab->execute([
                        'origen'  => 'Editor de planograma',
                        'usuario' => $usuario,
                        'obs'     => 'Carga desde el editor de planograma: ' . count($lotes)
                                     . ' carril(es), maquina ' . $idMaq,
                    ]);
                    $idReab = (int) $insReab->fetchColumn();
                    $insReab->closeCursor();

                    $registrador = new LoteRegistrador($pdo);
                    $registrador->registrar($idMaq, $idReab, $lotes, (int) $idSucOrigen, $idOperador, true);

                    $nombrePorCarril = [];
                    foreach ($lotes as $l) {
                        $nombrePorCarril[$l['numero_carril']] = $l['nombre'];
                    }
                    foreach ($registrador->obtenerFoliosTraspaso() as $f) {
                        $folios[] = [
                            'folio'         => (int) $f['folio'],
                            'numero_carril' => $f['numero_carril'],
                            'cantidad'      => (int) $f['cantidad'],
                            'completo'      => (bool) $f['completo'],
                            'nombre'        => (string) ($nombrePorCarril[$f['numero_carril']] ?? ''),
                            'entra'         => true,
                        ];
                        $piezasCargadas += (int) $f['cantidad'];
                        $detalle[] = ($nombrePorCarril[$f['numero_carril']] ?? '') . ': '
                            . (int) $f['cantidad'] . ' pieza(s) de la sucursal al carril ' . $f['numero_carril']
                            . ((bool) $f['completo'] ? '' : ' (carga parcial)');
                    }

                    // El recalculo de abajo tiene que ver tambien estos
                    // carriles, o la suma se quedaria en lo que habia antes.
                    foreach ($lotes as $l) {
                        $stmtC = $pdo->prepare(
                            'SELECT id_carril FROM vendingm.carriles WHERE id_maquina = :m AND numero_carril = :c'
                        );
                        $stmtC->execute(['m' => $idMaq, 'c' => $l['numero_carril']]);
                        $idC = $stmtC->fetchColumn();
                        $stmtC->closeCursor();
                        if ($idC) {
                            $tocados[(int) $idC] = true;
                        }
                    }
                }
            }

            // --- 7. Se RECALCULA cantidad_actual desde los lotes, no se
            // ajusta a mano: el carril no puede quedar descuadrado con sus
            // lotes pase lo que pase arriba. id_lote_actual queda en el lote
            // vivo que caduca antes, que es el que sale primero.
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
            'carriles'         => count($carriles),
            'devueltos'        => count($devueltos),
            'cargas'           => count($cargas),
            'piezas_devueltas' => $piezasDevueltas,
            'piezas_movidas'   => $piezasMovidas,
            'piezas_cargadas'  => $piezasCargadas,
            'detalle'          => $detalle,
            'folios'           => $folios,
            'altas'            => $altas,
        ];
    }

    /** @return list<int> */
    private static function lotesVivos(PDO $pdo, int $idCarril): array
    {
        $stmt = $pdo->prepare('SELECT id_lote FROM vendingm.lotes WHERE id_carril = :c AND cantidad_actual > 0');
        $stmt->execute(['c' => $idCarril]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Todo lo que el editor necesita de la base de datos, en un solo sitio.
     *
     * La vista previa y el paso que aplica tienen que mirar EXACTAMENTE el
     * mismo estado y derivarlo con el mismo codigo. Si cada endpoint armara
     * su contexto, bastaria con que uno filtrara distinto para que la
     * pantalla ensenara una cosa y se aplicara otra.
     *
     * @return array{porCabina:array<int,int>,hoy:array<string,array<string,mixed>>,sucursales:array<int,int|null>,catalogo:array<string,array<string,mixed>>}
     */
    public static function contexto(PDO $pdo, int $idMaquina): array
    {
        $porCabina  = AbastoExcelAnalisis::cabinas($pdo, $idMaquina);
        $hoy        = AbastoExcelAnalisis::estadoActual($pdo, $porCabina);
        $sucursales = AbastoExcelAnalisis::sucursalesVinculadas($pdo, $porCabina);

        // El listado que se arrastra sale de la sucursal de la MAESTRA: es la
        // que el editor ensena. Si las cabinas colgaran de sucursales
        // distintas, cada una tendria su propio listado -- hoy no pasa, y
        // cuando pase hay que decidirlo, no adivinarlo.
        $idSucursal = $sucursales[$idMaquina] ?? null;
        $catalogo   = [];
        if ($idSucursal !== null) {
            foreach (AbastoSucursalStock::todo($pdo, (int) $idSucursal) as $m) {
                $catalogo[$m['codigo_barras']] = $m;
            }
        }

        // El numero de carril hace falta en $hoy para que el editor pueda
        // nombrarlo; estadoActual() lo deja en la llave, no en la fila.
        foreach ($hoy as $llave => $c) {
            if (!isset($hoy[$llave]['numero_carril'])) {
                $hoy[$llave]['numero_carril'] = (int) substr($llave, strpos($llave, ':') + 1);
            }
        }

        return ['porCabina' => $porCabina, 'hoy' => $hoy, 'sucursales' => $sucursales, 'catalogo' => $catalogo];
    }
}
