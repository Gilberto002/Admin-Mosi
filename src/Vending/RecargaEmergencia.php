<?php

declare(strict_types=1);

namespace App\Vending;

use PDO;

/**
 * Recarga de emergencia de una vending (maestra + sus esclavas, N cabinas).
 *
 * Sube cada carril a su cupo reusando el MISMO producto/lote/caducidad que el
 * carril ya tiene -- sin planimetria, sin Excel y SIN traspaso desde la
 * sucursal: no mira ni consume existencia de la sucursal. Es un override de
 * emergencia, pensado para cuando en fisico el carril esta surtido con su lote
 * de siempre pero el contador de la maquina quedo por debajo (o en cero) y hay
 * que devolverlo a su cupo en el momento. Por eso lo gatea solo un admin
 * (usuario+contrasena) desde Abasto por maquina.
 *
 * Mantiene el invariante que SalidaRegistrador da por hecho: el
 * carriles.cantidad_actual siempre es igual a SUM(lotes.cantidad_actual) de ese
 * carril. Para lograrlo suma el faltante a UN solo lote (el representativo del
 * carril) y el mismo faltante al carril; ambos se mueven lo mismo.
 *
 * No toca el esquema de SQL Server. La traza de cada recarga vive en
 * storage/recargas_emergencia/, como DeudaErp, Reactivacion y companeros.
 */
final class RecargaEmergencia
{
    private const CARPETA = 'storage/recargas_emergencia';

    /**
     * Decision pura, sin BD: dado el detalle de carriles de la unidad, decide
     * que carril recargar, con que lote y cuantas piezas. Testeable en aislado.
     *
     * Cada carril de entrada:
     *   id_carril, id_maquina, cabina ('maestra'|'esclava'), numero_carril,
     *   id_producto (?int), nombre, stock (int), capacidad (int),
     *   id_lote_actual (?int),
     *   lotes => list of [id_lote, id_producto, numero_lote, fecha_caducidad, cantidad]
     *
     * @param list<array<string,mixed>> $carriles
     * @return array{recargas:list<array<string,mixed>>, omitidos:list<array<string,mixed>>}
     */
    public static function planificar(array $carriles): array
    {
        $recargas = [];
        $omitidos = [];

        foreach ($carriles as $c) {
            $etq  = (($c['cabina'] ?? '') === 'esclava' ? 'E-' : 'M-') . (int) ($c['numero_carril'] ?? 0);
            $base = [
                'id_carril'     => (int) ($c['id_carril'] ?? 0),
                'id_maquina'    => (int) ($c['id_maquina'] ?? 0),
                'cabina'        => (string) ($c['cabina'] ?? 'maestra'),
                'numero_carril' => (int) ($c['numero_carril'] ?? 0),
                'etiqueta'      => $etq,
                'nombre'        => (string) ($c['nombre'] ?? ''),
            ];

            // Carril sin producto asignado: no hay nada "propio" que recargar.
            if (($c['id_producto'] ?? null) === null) {
                continue;
            }

            $stock     = max(0, (int) ($c['stock'] ?? 0));
            $capacidad = (int) ($c['capacidad'] ?? 0);
            $deficit   = $capacidad - $stock;

            if ($deficit <= 0) {
                $omitidos[] = $base + ['motivo' => "ya a tope ({$stock}/{$capacidad})"];
                continue;
            }

            $lote = self::loteRepresentativo($c);
            if ($lote === null) {
                $omitidos[] = $base + ['motivo' => 'sin lote propio conocido para recargar'];
                continue;
            }

            $recargas[] = $base + [
                'id_lote'         => (int) $lote['id_lote'],
                'numero_lote'     => (string) ($lote['numero_lote'] ?? ''),
                'fecha_caducidad' => substr((string) ($lote['fecha_caducidad'] ?? ''), 0, 10),
                'stock_previo'    => $stock,
                'capacidad'       => $capacidad,
                'piezas'          => $deficit,
            ];
        }

        return ['recargas' => $recargas, 'omitidos' => $omitidos];
    }

    /**
     * El lote con el que se recarga el carril: el que la maquina ya dispensa
     * (id_lote_actual) si sigue siendo del producto del carril; si no, el del
     * mismo producto con caducidad mas lejana (el fisicamente mas fresco).
     * Solo se consideran lotes del producto ACTUAL del carril, para no revivir
     * el lote de un producto anterior tras un cambio de carril.
     *
     * @param array<string,mixed> $c
     * @return array<string,mixed>|null
     */
    private static function loteRepresentativo(array $c): ?array
    {
        $idProducto = (int) ($c['id_producto'] ?? 0);
        $lotes = array_values(array_filter(
            (array) ($c['lotes'] ?? []),
            static fn (array $l): bool => (int) ($l['id_producto'] ?? 0) === $idProducto
        ));
        if ($lotes === []) {
            return null;
        }

        $idActual = $c['id_lote_actual'] ?? null;
        if ($idActual !== null) {
            foreach ($lotes as $l) {
                if ((int) $l['id_lote'] === (int) $idActual) {
                    return $l;
                }
            }
        }

        usort($lotes, static fn (array $a, array $b): int
            => strcmp((string) ($b['fecha_caducidad'] ?? ''), (string) ($a['fecha_caducidad'] ?? '')));

        return $lotes[0];
    }

    /**
     * Resuelve la unidad fisica a partir de cualquier id_maquina del nodo:
     * devuelve la maestra y todos los id_maquina de la unidad (maestra +
     * esclavas rol 2 activas). Soporta N esclavas.
     *
     * @return array{id_maestra:int, nombre:string, numero_serie:string, ids:list<int>}
     */
    public static function unidad(PDO $pdo, int $idMaquina): array
    {
        $stmt = $pdo->prepare(
            'SELECT id_maquina, rol_maquina, id_maquina_padre, nombre_maquina, numero_serie
               FROM vendingm.maquinas
              WHERE id_maquina = :id AND id_estatus <> 3'
        );
        $stmt->execute(['id' => $idMaquina]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            throw new \RuntimeException('Máquina no encontrada o dada de baja.');
        }

        $idMaestra = (int) $m['rol_maquina'] === 2 && $m['id_maquina_padre'] !== null
            ? (int) $m['id_maquina_padre']
            : (int) $m['id_maquina'];

        $stmtM = $pdo->prepare(
            'SELECT nombre_maquina, numero_serie FROM vendingm.maquinas WHERE id_maquina = :id'
        );
        $stmtM->execute(['id' => $idMaestra]);
        $maestra = $stmtM->fetch(PDO::FETCH_ASSOC) ?: $m;

        $ids = [$idMaestra];
        $stmtE = $pdo->prepare(
            'SELECT id_maquina FROM vendingm.maquinas
              WHERE rol_maquina = 2 AND id_estatus <> 3 AND id_maquina_padre = :m
              ORDER BY id_maquina'
        );
        $stmtE->execute(['m' => $idMaestra]);
        foreach ($stmtE->fetchAll(PDO::FETCH_COLUMN) as $idE) {
            $ids[] = (int) $idE;
        }

        return [
            'id_maestra'   => $idMaestra,
            'nombre'       => (string) ($maestra['nombre_maquina'] ?? $maestra['numero_serie'] ?? ''),
            'numero_serie' => (string) ($maestra['numero_serie'] ?? ''),
            'ids'          => $ids,
        ];
    }

    /**
     * Carriles de la unidad con sus lotes (incluye id_lote), en la forma que
     * planificar() espera. Solo carriles con producto y numero_carril % 10 <> 0
     * (igual que el resto del abasto por maquina).
     *
     * @param array{id_maestra:int, ids:list<int>} $unidad
     * @return list<array<string,mixed>>
     */
    public static function carrilesUnidad(PDO $pdo, array $unidad): array
    {
        $ids = array_map('intval', $unidad['ids']);
        if ($ids === []) {
            return [];
        }
        $enIds   = implode(',', $ids);
        $maestra = (int) $unidad['id_maestra'];
        $cap     = AbastoMaquinas::CAPACIDAD_CARRIL_DEFAULT;

        $stmtC = $pdo->query(
            "SELECT ca.id_carril, ca.id_maquina, ca.numero_carril, ca.id_lote_actual,
                    COALESCE(ca.cantidad_actual, 0) AS stock,
                    CASE WHEN ca.capacidad_maxima > 0 THEN ca.capacidad_maxima ELSE {$cap} END AS capacidad,
                    ca.id_producto, p.nombre
               FROM vendingm.carriles ca
               INNER JOIN vendingm.productos p ON p.id_producto = ca.id_producto
              WHERE ca.id_maquina IN ({$enIds})
                AND ca.id_producto IS NOT NULL
                AND ca.numero_carril % 10 <> 0"
        );
        $carriles = [];
        $porCarril = [];
        foreach ($stmtC->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $idCarril = (int) $f['id_carril'];
            $carriles[$idCarril] = [
                'id_carril'      => $idCarril,
                'id_maquina'     => (int) $f['id_maquina'],
                'cabina'         => (int) $f['id_maquina'] === $maestra ? 'maestra' : 'esclava',
                'numero_carril'  => (int) $f['numero_carril'],
                'id_producto'    => (int) $f['id_producto'],
                'nombre'         => (string) $f['nombre'],
                'stock'          => (int) $f['stock'],
                'capacidad'      => (int) $f['capacidad'],
                'id_lote_actual' => $f['id_lote_actual'] !== null ? (int) $f['id_lote_actual'] : null,
                'lotes'          => [],
            ];
            $porCarril[] = $idCarril;
        }

        if ($porCarril !== []) {
            foreach (array_chunk($porCarril, 1000) as $trozo) {
                $enCar = implode(',', $trozo);
                $stmtL = $pdo->query(
                    "SELECT id_lote, id_carril, id_producto, numero_lote, fecha_caducidad,
                            COALESCE(cantidad_actual, 0) AS cantidad
                       FROM vendingm.lotes
                      WHERE id_carril IN ({$enCar})
                      ORDER BY fecha_caducidad ASC, id_lote ASC"
                );
                foreach ($stmtL->fetchAll(PDO::FETCH_ASSOC) as $l) {
                    $idCarril = (int) $l['id_carril'];
                    if (!isset($carriles[$idCarril])) {
                        continue;
                    }
                    $carriles[$idCarril]['lotes'][] = [
                        'id_lote'         => (int) $l['id_lote'],
                        'id_producto'     => (int) $l['id_producto'],
                        'numero_lote'     => trim((string) $l['numero_lote']),
                        'fecha_caducidad' => substr((string) $l['fecha_caducidad'], 0, 10),
                        'cantidad'        => (int) $l['cantidad'],
                    ];
                }
            }
        }

        return array_values($carriles);
    }

    /**
     * Vista previa: que carriles se recargarian y con cuantas piezas, sin
     * escribir nada. Para mostrarlo antes de pedir usuario+contrasena.
     *
     * @return array<string,mixed>
     */
    public static function previsualizar(PDO $pdo, int $idMaquina): array
    {
        $unidad   = self::unidad($pdo, $idMaquina);
        $carriles = self::carrilesUnidad($pdo, $unidad);
        $plan     = self::planificar($carriles);

        return self::resumen($unidad, $plan);
    }

    /**
     * Ejecuta la recarga dentro de una transaccion y deja la traza en storage/.
     *
     * @return array<string,mixed>
     */
    public static function ejecutar(PDO $pdo, int $idMaquina, int $idOperador, string $operadorNombre): array
    {
        $unidad   = self::unidad($pdo, $idMaquina);
        $carriles = self::carrilesUnidad($pdo, $unidad);
        $plan     = self::planificar($carriles);

        if ($plan['recargas'] === []) {
            return self::resumen($unidad, $plan) + ['aplicado' => false];
        }

        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            $updLote = $pdo->prepare(
                'UPDATE vendingm.lotes SET cantidad_actual = cantidad_actual + :d WHERE id_lote = :id'
            );
            $updCar = $pdo->prepare(
                'UPDATE vendingm.carriles
                    SET cantidad_actual = cantidad_actual + :d,
                        id_lote_actual = :idLote,
                        fecha_actualizacion = SYSDATETIME()
                  WHERE id_carril = :id'
            );
            foreach ($plan['recargas'] as $r) {
                $updLote->execute(['d' => (int) $r['piezas'], 'id' => (int) $r['id_lote']]);
                $updCar->execute([
                    'd'      => (int) $r['piezas'],
                    'idLote' => (int) $r['id_lote'],
                    'id'     => (int) $r['id_carril'],
                ]);
            }
            if ($propia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $resumen = self::resumen($unidad, $plan) + ['aplicado' => true];
        $resumen['archivo_traza'] = self::anotar($unidad, $plan, $idOperador, $operadorNombre, $resumen);

        return $resumen;
    }

    /**
     * @param array{id_maestra:int,nombre:string,numero_serie:string,ids:list<int>} $unidad
     * @param array{recargas:list<array<string,mixed>>,omitidos:list<array<string,mixed>>} $plan
     * @return array<string,mixed>
     */
    private static function resumen(array $unidad, array $plan): array
    {
        $piezas = 0;
        foreach ($plan['recargas'] as $r) {
            $piezas += (int) $r['piezas'];
        }

        return [
            'id_maestra'         => $unidad['id_maestra'],
            'nombre'             => $unidad['nombre'],
            'numero_serie'       => $unidad['numero_serie'],
            'maquinas_en_unidad' => count($unidad['ids']),
            'carriles_recarga'   => count($plan['recargas']),
            'piezas_total'       => $piezas,
            'recargas'           => $plan['recargas'],
            'omitidos'           => $plan['omitidos'],
        ];
    }

    private static function directorio(): string
    {
        return dirname(__DIR__, 2) . '/' . self::CARPETA;
    }

    /**
     * Traza de la recarga. Nunca lanza: una recarga real ya aplicada no se
     * pierde porque el disco no deje escribir la nota.
     *
     * @param array<string,mixed> $unidad
     * @param array{recargas:list<array<string,mixed>>,omitidos:list<array<string,mixed>>} $plan
     * @param array<string,mixed> $resumen
     */
    private static function anotar(array $unidad, array $plan, int $idOperador, string $operadorNombre, array $resumen): ?string
    {
        $directorio = self::directorio();
        if (!is_dir($directorio) && !mkdir($directorio, 0770, true) && !is_dir($directorio)) {
            return null;
        }

        $registro = [
            'fecha'            => date('Y-m-d H:i:s'),
            'id_maestra'       => $unidad['id_maestra'],
            'nombre'           => $unidad['nombre'],
            'numero_serie'     => $unidad['numero_serie'],
            'operador_id'      => $idOperador,
            'operador'         => $operadorNombre,
            'carriles_recarga' => $resumen['carriles_recarga'],
            'piezas_total'     => $resumen['piezas_total'],
            'recargas'         => $plan['recargas'],
            'omitidos'         => $plan['omitidos'],
        ];

        $nombre = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.json';
        $json   = json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return null;
        }
        if (file_put_contents($directorio . '/' . $nombre, $json, LOCK_EX) === false) {
            return null;
        }

        return self::CARPETA . '/' . $nombre;
    }
}
