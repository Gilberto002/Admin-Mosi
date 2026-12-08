<?php
// src/Import/ReconciliadorCarriles.php
declare(strict_types=1);

namespace App\Import;

use App\Maquinas\CarrilesFisicos;
use PDO;

/**
 * Ajusta cuántos carriles tiene una máquina según lo que declara la
 * planimetría recién cargada: si el archivo trae más carriles de los que la
 * máquina tiene registrados, se agregan; si trae menos, se retiran.
 *
 * ── Qué es "tener un carril" ───────────────────────────────────────────────
 *
 * Para el quiosco, la lista de carriles NO sale de vendingm.carriles: sale de
 * `maquinas.numero_carriles` pasado por CarrilesFisicos::numerosHasta()
 * (ver android_maquina_config.php y android_estado_sistema.php). Esa columna
 * guarda el ÚLTIMO NÚMERO físico -- 69 en una maestra, 58 en una esclava --,
 * no el conteo; los múltiplos de 10 no existen físicamente, así que 69 son 63
 * carriles reales.
 *
 * Las filas de vendingm.carriles son el inventario de cada carril, no su
 * existencia. Por eso lo que de verdad agrega o quita carriles es mover
 * `numero_carriles`, y las filas se acomodan después.
 *
 * ── Por qué no se deduce nada de los huecos ────────────────────────────────
 *
 * Una planimetría declara los carriles que traen producto, no los que la
 * máquina tiene: un carril vacío no genera fila. Si la regla fuera "lo que no
 * está en el archivo se borra", una carga parcial dejaría media máquina sin
 * carriles. Así que solo se mira el TOPE -- el carril válido más alto -- y
 * nunca los huecos interiores. Físicamente eso es también lo correcto: un
 * rack crece o se recorta por el final, no por en medio.
 *
 * ── Por qué un tope nuevo no se acepta a ciegas ────────────────────────────
 *
 * En los archivos reales aparecen números imposibles: filas de la esclava
 * etiquetadas como cabina 1 que llegan con el prefijo puesto (103, 113 en una
 * maestra de 69). Tomar el máximo a secas convertiría esa errata en 44
 * carriles fantasma. La regla es que el tramo que se agrega o que sobrevive
 * tiene que venir RESPALDADO por el archivo: al menos [COBERTURA_MINIMA] de
 * sus carriles físicos presentes. Un crecimiento real de 69 a 79 trae los
 * carriles 71-79; una errata trae dos números sueltos a 40 de distancia.
 */
final class ReconciliadorCarriles
{
    /**
     * Fracción del tramo que el archivo debe cubrir para que el cambio de
     * tope se aplique. Con menos que esto se reporta y no se toca nada.
     */
    public const COBERTURA_MINIMA = 0.5;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $filas filas normalizadas del
     *        Excel (ExcelPlanimetriaReader::leer()), de TODAS las cabinas
     * @param array<int, int|null> $maquinasPorCabina [1 => idPrincipal, 2 => idEsclava|null]
     *
     * @return array{
     *   cabinas:array<int, array>,
     *   filas_cabina_invalida:array,
     *   carriles_ambiguos:array
     * }
     */
    public function reconciliar(array $filas, array $maquinasPorCabina): array
    {
        $resumen = [
            'cabinas'               => [],
            'filas_cabina_invalida' => $this->filasDeCabinaInvalida($filas, $maquinasPorCabina),
            'carriles_ambiguos'     => $this->carrilesAmbiguos($filas),
        ];

        foreach ($maquinasPorCabina as $cabina => $idMaquina) {
            if ($idMaquina === null) {
                continue;
            }
            $resumen['cabinas'][$cabina] = $this->reconciliarCabina($filas, (int) $cabina, (int) $idMaquina);
        }

        return $resumen;
    }

    /**
     * Filas cuya columna Cabina no corresponde a ninguna máquina de este
     * conjunto: ni 1 ni 2, o 2 en una máquina que no tiene esclava, o vacía.
     *
     * Hoy esas filas desaparecen sin dejar rastro -- el importador solo
     * recorre las cabinas que existen -- y además PlanimetriaHistorial las
     * atribuye a la PRINCIPAL al guardar el snapshot, así que la misma fila
     * acaba con dos dueños distintos. Aquí al menos se reportan.
     */
    private function filasDeCabinaInvalida(array $filas, array $maquinasPorCabina): array
    {
        $validas = [];
        foreach ($maquinasPorCabina as $cabina => $idMaquina) {
            if ($idMaquina !== null) {
                $validas[(int) $cabina] = true;
            }
        }

        $fuera = [];
        foreach ($filas as $f) {
            $cabina = (int) ($f['cabina'] ?? 0);
            if (isset($validas[$cabina])) {
                continue;
            }
            $fuera[] = [
                'cabina'           => $cabina,
                'ubicacion_carril' => (string) ($f['ubicacion_carril'] ?? ''),
                'codigo_barras'    => (string) ($f['codigo_barras'] ?? ''),
                'clave'            => (string) ($f['clave'] ?? ''),
            ];
        }
        return $fuera;
    }

    /**
     * Dos ubicaciones distintas del archivo que acaban en el MISMO carril de
     * la esclava, por la regla "si viene >58, réstale 100": el 32 y el 132
     * son ambos el carril 32. Pasa de verdad en los archivos reales y hace
     * que el segundo producto pise al primero, tanto en la asignación del
     * carril como en la carga de stock.
     *
     * No se corrige -- es dato, no código -- pero deja de ser invisible.
     */
    private function carrilesAmbiguos(array $filas): array
    {
        $porDestino = [];
        foreach ($filas as $f) {
            if ((int) ($f['cabina'] ?? 0) !== 2) {
                continue;
            }
            $destino = $this->numeroNormalizado($f);
            if ($destino === null) {
                continue;
            }
            $origen = trim((string) ($f['ubicacion_carril'] ?? ''));
            $porDestino[$destino][$origen] = true;
        }

        $ambiguos = [];
        foreach ($porDestino as $destino => $origenes) {
            if (count($origenes) > 1) {
                $ambiguos[] = [
                    'cabina'           => 2,
                    'numero_carril'    => $destino,
                    'ubicaciones'      => array_keys($origenes),
                ];
            }
        }
        return $ambiguos;
    }

    /** Número de carril ya normalizado (con el -100 de la esclava aplicado). */
    private function numeroNormalizado(array $fila): ?int
    {
        $n = $fila['numero_carril'] ?? null;
        if ($n === null) {
            return null;
        }
        $n = (int) $n;
        return $n > 0 ? $n : null;
    }

    private function reconciliarCabina(array $filas, int $cabina, int $idMaquina): array
    {
        $topeActual = $this->topeActual($idMaquina);

        // Carriles físicos que el archivo declara para esta cabina. Un mismo
        // carril aparece en varias filas (un carril guarda varios lotes: en
        // los archivos reales el 005, el 012 y el 014 traen tres renglones
        // cada uno), así que se cuentan distintos, no renglones.
        $declarados = [];
        foreach ($filas as $f) {
            if ((int) ($f['cabina'] ?? 0) !== $cabina) {
                continue;
            }
            $n = $this->numeroNormalizado($f);
            // Un múltiplo de 10 no es un carril físico; si viene en el
            // archivo es una errata y no debe mover el tope.
            if ($n === null || $n % 10 === 0) {
                continue;
            }
            $declarados[$n] = true;
        }

        $base = [
            'cabina'                   => $cabina,
            'id_maquina'               => $idMaquina,
            'tope_anterior'            => $topeActual,
            'tope_nuevo'               => $topeActual,
            'carriles_declarados'      => count($declarados),
            'accion'                   => 'sin_cambio',
            'motivo'                   => null,
            'carriles_agregados'       => [],
            'carriles_eliminados'      => [],
            'carriles_pendientes_baja' => [],
        ];

        if ($declarados === []) {
            $base['motivo'] = 'El archivo no trae ningún carril válido para esta cabina.';
            return $base;
        }

        $topeArchivo = max(array_keys($declarados));
        if ($topeArchivo === $topeActual) {
            return $base;
        }

        $cobertura = $this->cobertura($declarados, $topeActual, $topeArchivo);
        if ($cobertura['fraccion'] < self::COBERTURA_MINIMA) {
            $base['accion'] = 'rechazada';
            $base['motivo'] = $topeArchivo > $topeActual
                ? sprintf(
                    'El archivo propone subir el tope de %d a %d, pero del tramo nuevo (%d carriles físicos) '
                    . 'solo trae %d. Suele ser una errata de captura -- filas de la esclava etiquetadas como '
                    . 'cabina %d con el prefijo puesto -- no una ampliación real. No se tocaron los carriles.',
                    $topeActual, $topeArchivo, $cobertura['total'], $cobertura['cubiertos'], $cabina
                )
                : sprintf(
                    'El archivo propone bajar el tope de %d a %d, pero de los %d carriles físicos que quedarían '
                    . 'solo trae %d. Parece una carga parcial, no un recorte de la máquina. No se tocaron los carriles.',
                    $topeActual, $topeArchivo, $cobertura['total'], $cobertura['cubiertos']
                );
            return $base;
        }

        $base['tope_nuevo'] = $topeArchivo;

        if ($topeArchivo > $topeActual) {
            $base['accion'] = 'ampliada';
            $base['carriles_agregados'] = array_values(array_filter(
                CarrilesFisicos::numerosHasta($topeArchivo),
                static fn (int $n): bool => $n > $topeActual
            ));
            CarrilesFisicos::crearFaltantes($this->pdo, $idMaquina, $topeArchivo);
            $this->guardarTope($idMaquina, $topeArchivo);
            return $base;
        }

        // Un recorte con mercancía de por medio NO se aplica solo. La
        // cobertura de arriba descarta el archivo disperso, pero no el que
        // cubre densamente la mitad baja de la máquina: ese pasaría el
        // umbral y partiría el MOSI por la mitad sin que nadie lo pidiera.
        // Si en el tramo que se iría queda existencia, el tope no se mueve y
        // la baja queda pendiente de que un administrador la autorice,
        // igual que una ampliación de capacidad_maxima.
        $sobrantesConExistencia = $this->sobrantesConExistencia($idMaquina, $topeArchivo);
        if ($sobrantesConExistencia !== []) {
            $base['accion'] = 'pendiente';
            $base['tope_nuevo'] = $topeActual;
            $base['carriles_pendientes_baja'] = $sobrantesConExistencia;
            $base['motivo'] = sprintf(
                'El archivo propone bajar el tope de %d a %d, pero %d de los carriles que se retirarían '
                . 'todavía tienen existencia. No se quitó ninguno: hay que retirar esa mercancía con un '
                . 'traspaso y autorizar la baja.',
                $topeActual, $topeArchivo, count($sobrantesConExistencia)
            );
            return $base;
        }

        $base['accion'] = 'reducida';
        [$eliminados, $pendientes] = $this->retirarSobrantes($idMaquina, $topeArchivo);
        $base['carriles_eliminados'] = $eliminados;
        $base['carriles_pendientes_baja'] = $pendientes;
        $this->guardarTope($idMaquina, $topeArchivo);

        return $base;
    }

    /**
     * Carriles por encima del tope propuesto que todavía guardan mercancía.
     *
     * @return list<array{id_carril:int, numero_carril:int, cantidad_actual:int, id_producto:?int, motivo:string}>
     */
    private function sobrantesConExistencia(int $idMaquina, int $topeNuevo): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id_carril, numero_carril, COALESCE(cantidad_actual, 0) AS cantidad_actual,
                    id_producto, id_lote_actual
             FROM vendingm.carriles
             WHERE id_maquina = :id
               AND numero_carril > :tope
               AND (COALESCE(cantidad_actual, 0) > 0 OR id_producto IS NOT NULL OR id_lote_actual IS NOT NULL)
             ORDER BY numero_carril'
        );
        $stmt->execute(['id' => $idMaquina, 'tope' => $topeNuevo]);

        return array_map(static fn (array $c): array => [
            'id_carril'       => (int) $c['id_carril'],
            'numero_carril'   => (int) $c['numero_carril'],
            'cantidad_actual' => (int) $c['cantidad_actual'],
            'id_producto'     => $c['id_producto'] !== null ? (int) $c['id_producto'] : null,
            'motivo'          => 'El carril todavía tiene existencia; hay que retirarla con un traspaso antes de darlo de baja.',
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Qué tan respaldado está el cambio de tope. Al ampliar se mide el tramo
     * que se agrega; al reducir, el tramo que sobrevive.
     *
     * @return array{total:int, cubiertos:int, fraccion:float}
     */
    private function cobertura(array $declarados, int $topeActual, int $topeArchivo): array
    {
        if ($topeArchivo > $topeActual) {
            $tramo = array_filter(
                CarrilesFisicos::numerosHasta($topeArchivo),
                static fn (int $n): bool => $n > $topeActual
            );
        } else {
            $tramo = CarrilesFisicos::numerosHasta($topeArchivo);
        }

        $total = count($tramo);
        if ($total === 0) {
            return ['total' => 0, 'cubiertos' => 0, 'fraccion' => 0.0];
        }

        $cubiertos = 0;
        foreach ($tramo as $n) {
            if (isset($declarados[$n])) {
                $cubiertos++;
            }
        }

        return ['total' => $total, 'cubiertos' => $cubiertos, 'fraccion' => $cubiertos / $total];
    }

    private function topeActual(int $idMaquina): int
    {
        $stmt = $this->pdo->prepare('SELECT numero_carriles FROM vendingm.maquinas WHERE id_maquina = :id');
        $stmt->execute(['id' => $idMaquina]);
        $valor = $stmt->fetchColumn();
        return $valor === false || $valor === null ? 0 : (int) $valor;
    }

    private function guardarTope(int $idMaquina, int $tope): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE vendingm.maquinas SET numero_carriles = :tope, fecha_actualizacion = SYSDATETIME()
             WHERE id_maquina = :id'
        );
        $stmt->execute(['tope' => $tope, 'id' => $idMaquina]);
    }

    /**
     * Quita las filas de vendingm.carriles que quedaron por encima del tope
     * nuevo. Las que no se pueden quitar se devuelven como pendientes.
     *
     * Un carril se borra SOLO si está vacío y no tiene historia. Cuatro
     * tablas apuntan a carriles(id_carril) -- lotes, solicitudes_pedido,
     * reabastecimientos_detalle y movimientos_salida --, así que un DELETE
     * sobre un carril que alguna vez se usó revienta por llave foránea, y
     * como todo esto corre dentro de la transacción del import, se llevaría
     * la carga completa por delante. Mejor dejar la fila y reportarla.
     *
     * Que la fila siga existiendo no significa que el carril siga activo: el
     * quiosco ya no lo ve, porque su lista sale de numero_carriles.
     *
     * @return array{0: array, 1: array} [eliminados, pendientes]
     */
    private function retirarSobrantes(int $idMaquina, int $topeNuevo): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id_carril, c.numero_carril, COALESCE(c.cantidad_actual, 0) AS cantidad_actual,
                    c.id_producto, c.id_lote_actual,
                    (SELECT COUNT(*) FROM vendingm.lotes x WHERE x.id_carril = c.id_carril) AS n_lotes,
                    (SELECT COUNT(*) FROM vendingm.solicitudes_pedido x WHERE x.id_carril = c.id_carril) AS n_solicitudes,
                    (SELECT COUNT(*) FROM vendingm.reabastecimientos_detalle x WHERE x.id_carril = c.id_carril) AS n_reabastos,
                    (SELECT COUNT(*) FROM vendingm.movimientos_salida x WHERE x.id_carril = c.id_carril) AS n_salidas
             FROM vendingm.carriles c
             WHERE c.id_maquina = :id AND c.numero_carril > :tope
             ORDER BY c.numero_carril'
        );
        $stmt->execute(['id' => $idMaquina, 'tope' => $topeNuevo]);
        $sobrantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $del = $this->pdo->prepare('DELETE FROM vendingm.carriles WHERE id_carril = :id');

        $eliminados = [];
        $pendientes = [];

        foreach ($sobrantes as $c) {
            $conExistencia = (int) $c['cantidad_actual'] > 0
                || $c['id_producto'] !== null
                || $c['id_lote_actual'] !== null;
            $historia = (int) $c['n_lotes'] + (int) $c['n_solicitudes']
                + (int) $c['n_reabastos'] + (int) $c['n_salidas'];

            if (!$conExistencia && $historia === 0) {
                $del->execute(['id' => (int) $c['id_carril']]);
                $eliminados[] = ['numero_carril' => (int) $c['numero_carril']];
                continue;
            }

            $pendientes[] = [
                'id_carril'       => (int) $c['id_carril'],
                'numero_carril'   => (int) $c['numero_carril'],
                'cantidad_actual' => (int) $c['cantidad_actual'],
                'id_producto'     => $c['id_producto'] !== null ? (int) $c['id_producto'] : null,
                'motivo'          => $conExistencia
                    ? 'El carril todavía tiene existencia; hay que retirarla con un traspaso antes de darlo de baja.'
                    : 'El carril está vacío pero tiene historial (lotes, pedidos, reabastos o salidas); '
                        . 'la fila se conserva por trazabilidad. El quiosco ya no lo ve.',
            ];
        }

        return [$eliminados, $pendientes];
    }
}
