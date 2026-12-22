<?php
// src/Vending/AbastoSucursalStock.php
//
// EL STOCK REAL DE LA SUCURSAL, que es el unico dato confiable de cuantas
// piezas hay para surtir una cabina.
//
// Por que existe: el Excel de abasto no es confiable. Se vio archivo por
// archivo -- cantidades que describen el contenido de la maquina en vez de
// una entrega, caducidades imposibles ("2028-27", mes 27), lotes que ya se
// vendieron. Cargar con esos numeros dejaba el inventario de la vending
// diciendo cosas que la sucursal no respalda.
//
// La sucursal SI sabe: cat_TipoProducto (lote y caducidad reales) cruzado
// con INVENTARIO_Global (piezas disponibles). Es exactamente la misma
// consulta que TraspasoService::obtenerLotesFifo() usa al EJECUTAR el
// traspaso, con el mismo orden y los mismos filtros, solo que para varios
// productos de una vez. Tiene que seguir siendo la misma: si alla cambia el
// criterio y aqui no, la vista previa prometeria piezas que el traspaso no
// va a mover.
//
// NO escribe nada. Es solo lectura, igual que upcMapeados().

declare(strict_types=1);

namespace App\Vending;

use PDO;

final class AbastoSucursalStock
{
    /**
     * Lotes disponibles en una sucursal para un conjunto de codigos de
     * barras, en ORDEN DE CADUCIDAD (el que el traspaso va a consumir).
     *
     * El codigo de barras ES el id_UPC de cat_ProductosAlmacenMaster -- no
     * hay tabla de mapeo aparte (ver TraspasoService::resolverProductoAlmacen).
     *
     * @param list<string> $codigos
     * @return array<string,array{total:int,lotes:list<array{lote:string,caducidad:string,disponibles:int}>}>
     */
    public static function porCodigo(PDO $pdo, int $idSucursal, array $codigos): array
    {
        $limpios = [];
        foreach ($codigos as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $limpios[$c] = true;
            }
        }
        if ($limpios === []) {
            return [];
        }

        $stock = [];
        // Por tandas: SQL Server corta en 2100 parametros y una unidad grande
        // pasa del centenar de productos. Mismo tope que CatalogoVending.
        foreach (array_chunk(array_keys($limpios), 500) as $tanda) {
            $marcas = implode(',', array_fill(0, count($tanda), '?'));
            $stmt   = $pdo->prepare(
                "SELECT pam.id_UPC,
                        tp.st_Lote,
                        tp.dt_FechaVigencia,
                        ig.disponibles
                   FROM cat_ProductosAlmacenMaster pam
                   INNER JOIN cat_TipoProducto tp
                           ON tp.id_ProductoAlmacen = pam.id_ProductoAlmacen
                   INNER JOIN INVENTARIO_Global ig
                           ON ig.id_TipoProducto = tp.id_TipoProducto
                  WHERE tp.id_Sucursal = ?
                    AND tp.id_Status = 1
                    AND ig.disponibles > 0
                    AND tp.dt_FechaVigencia > GETDATE()
                    AND pam.id_UPC IN ({$marcas})
                  ORDER BY tp.dt_FechaVigencia, tp.st_Lote, tp.st_Ubicacion"
            );
            $stmt->execute(array_merge([$idSucursal], $tanda));

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $upc = trim((string) $f['id_UPC']);
                if (!isset($stock[$upc])) {
                    $stock[$upc] = ['total' => 0, 'lotes' => []];
                }
                $piezas = max(0, (int) $f['disponibles']);
                $stock[$upc]['total'] += $piezas;
                $stock[$upc]['lotes'][] = [
                    'lote'        => trim((string) $f['st_Lote']),
                    'caducidad'   => substr((string) $f['dt_FechaVigencia'], 0, 10),
                    'disponibles' => $piezas,
                ];
            }
        }

        return $stock;
    }

    /**
     * TODO lo que la sucursal tiene, para el listado del editor de
     * planograma: un renglon por medicamento, con sus piezas y su caducidad
     * mas proxima.
     *
     * Mismo origen que porCodigo() -- cat_TipoProducto + INVENTARIO_Global --
     * y no view_CEDStockSucursalCaducidad, que es lo que usa resurtir_carril.
     * La razon: este listado se arrastra a un carril, y lo que se arrastra
     * tiene que ser exactamente lo que el traspaso puede mover. Una lista que
     * sume de otra vista ofreceria piezas que luego no salen.
     *
     * Trae el nombre de los DOS catalogos: el de almacen (st_Nombre) siempre,
     * y el de la vending (nombre/clave) cuando el producto ya esta dado de
     * alta ahi. La clave de salud solo vive en el de la vending, y es la que
     * decide si un carril cambia de medicamento o solo se resurte.
     *
     * @return list<array<string,mixed>>
     */
    public static function todo(PDO $pdo, int $idSucursal): array
    {
        $stmt = $pdo->prepare(
            'SELECT pam.id_UPC,
                    MAX(pam.st_Nombre)        AS nombre_almacen,
                    MAX(p.nombre)             AS nombre_vending,
                    MAX(p.clave)              AS clave,
                    MAX(p.id_producto)        AS id_producto,
                    SUM(ig.disponibles)       AS disponibles,
                    MIN(tp.dt_FechaVigencia)  AS caducidad_proxima,
                    COUNT(*)                  AS lotes
               FROM cat_ProductosAlmacenMaster pam
               INNER JOIN cat_TipoProducto tp
                       ON tp.id_ProductoAlmacen = pam.id_ProductoAlmacen
               INNER JOIN INVENTARIO_Global ig
                       ON ig.id_TipoProducto = tp.id_TipoProducto
               LEFT JOIN vendingm.productos p
                      ON p.codigo_barras = pam.id_UPC AND p.activo = 1
              WHERE tp.id_Sucursal = :suc
                AND tp.id_Status = 1
                AND ig.disponibles > 0
                AND tp.dt_FechaVigencia > GETDATE()
              GROUP BY pam.id_UPC
              ORDER BY MAX(pam.st_Nombre)'
        );
        $stmt->execute(['suc' => $idSucursal]);

        $lista = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $total = max(0, (int) $f['disponibles']);
            $lista[] = [
                'codigo_barras' => trim((string) $f['id_UPC']),
                'nombre'        => trim((string) ($f['nombre_vending'] ?: $f['nombre_almacen'])),
                'clave'         => trim((string) ($f['clave'] ?? '')),
                'id_producto'   => $f['id_producto'] === null ? null : (int) $f['id_producto'],
                'disponibles'   => $total,
                // Lo que de verdad se puede mover, ya descontada la reserva.
                // Es la cifra que el editor tiene que ensenar: ofrecer 1
                // pieza que el traspaso no va a mover es prometer de mas.
                'movibles'      => self::movibles($total),
                'caducidad'     => substr((string) $f['caducidad_proxima'], 0, 10),
                'lotes'         => (int) $f['lotes'],
            ];
        }

        return $lista;
    }

    /**
     * Cuantas piezas se pueden mover HOY de un total disponible.
     *
     * El traspaso deja siempre una existencia minima en la sucursal origen
     * (TraspasoService::RESERVA_MINIMA_CARGA_VENDING). No es un detalle
     * menor: con 1 pieza disponible NO se mueve ninguna, y la vista previa
     * tiene que decir eso mismo o prometeria una carga que el traspaso no
     * hace. Se lee la constante en vez de repetir el numero.
     */
    public static function movibles(int $total): int
    {
        return max(0, $total - TraspasoService::RESERVA_MINIMA_CARGA_VENDING);
    }

    /**
     * Reparte una cantidad entre los lotes disponibles, por caducidad.
     *
     * PURO a proposito: es la cuenta que decide que lote queda anotado en el
     * carril, y tiene que poder probarse sin base de datos. Replica el
     * consumo de ejecutarTraspasoCompleto(): toma del lote mas proximo a
     * caducar hasta agotar la cantidad.
     *
     * @param list<array{lote:string,caducidad:string,disponibles:int}> $lotes
     * @return list<array{lote:string,caducidad:string,cantidad:int}>
     */
    public static function tomarFifo(array $lotes, int $cantidad): array
    {
        $tomados = [];
        $faltan  = max(0, $cantidad);

        foreach ($lotes as $l) {
            if ($faltan <= 0) {
                break;
            }
            $de = min($faltan, max(0, (int) $l['disponibles']));
            if ($de <= 0) {
                continue;
            }
            $tomados[] = [
                'lote'      => (string) $l['lote'],
                'caducidad' => (string) $l['caducidad'],
                'cantidad'  => $de,
            ];
            $faltan -= $de;
        }

        return $tomados;
    }

    /**
     * Descuenta del pool los lotes ya tomados, para que el siguiente carril
     * del mismo medicamento no reclame las mismas piezas.
     *
     * Un medicamento puede estar en varios carriles de la misma unidad, y la
     * sucursal es una sola: sin este descuento, dos carriles con 10 piezas
     * disponibles dirian "cargo 10" cada uno y la segunda carga saldria
     * corta sin avisar.
     *
     * @param list<array{lote:string,caducidad:string,disponibles:int}> $lotes
     * @return list<array{lote:string,caducidad:string,disponibles:int}>
     */
    public static function descontar(array $lotes, int $cantidad): array
    {
        $faltan = max(0, $cantidad);
        $quedan = [];

        foreach ($lotes as $l) {
            $hay = max(0, (int) $l['disponibles']);
            if ($faltan > 0) {
                $de      = min($faltan, $hay);
                $hay    -= $de;
                $faltan -= $de;
            }
            if ($hay > 0) {
                $quedan[] = ['lote' => (string) $l['lote'], 'caducidad' => (string) $l['caducidad'], 'disponibles' => $hay];
            }
        }

        return $quedan;
    }
}
