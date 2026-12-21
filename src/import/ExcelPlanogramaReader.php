<?php
// src/Import/ExcelPlanogramaReader.php
// Lee un planograma "visual" (el layout de PLANOGRAMA CXC) y lo aplana a
// carriles.
//
// A diferencia de plantilla_carga_stock, que es una tabla con un renglon por
// carril, el planograma es un DIBUJO de la maquina: cada cabina ocupa un
// bloque de columnas, cada charola un bloque de filas, y cada carril es una
// columna dentro de ese bloque. Los datos de un carril vienen apilados en
// vertical:
//
//        ...  CABINA 1  ...                 (encabezado de cabina)
//   charola    15   15   15   ...           capacidad del carril
//              FUROSEMIDA  SITAGLIPTINA     sustancia activa
//              7501...187  7506...880       codigo de barras
//              TABLETAS    TABLETAS         presentacion
//              001         002              numero de carril  <-- ancla
//
// La deteccion NO va por coordenadas fijas: se ancla en la fila de numeros
// de carril (la unica que es inequivoca) y lee hacia arriba en posiciones
// relativas, validando cada pieza. Si una pieza no cuadra, el carril se
// reporta como ilegible en vez de inventar un dato -- cargar un carril con
// el codigo de barras equivocado es peor que no cargarlo.
declare(strict_types=1);

namespace App\Import;

use App\Maquinas\CarrilesFisicos;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class ExcelPlanogramaReader
{
    /** Filas por encima del numero de carril donde vive cada dato. */
    private const OFFSET_CAPACIDAD    = 4;
    private const OFFSET_SUSTANCIA    = 3;
    private const OFFSET_BARRAS       = 2;
    private const OFFSET_PRESENTACION = 1;

    /** Una fila se considera "de carriles" si trae al menos esta cantidad. */
    private const MIN_CARRILES_POR_FILA = 3;

    /** Capacidad fisica plausible de un carril; fuera de esto es otra cosa. */
    private const CAPACIDAD_MAXIMA = 60;

    /**
     * @return array{carriles: list<array<string,mixed>>, avisos: list<string>}
     */
    public function leer(string $rutaArchivo): array
    {
        if (!is_file($rutaArchivo)) {
            throw new \RuntimeException("Archivo no encontrado: {$rutaArchivo}");
        }

        $hoja = IOFactory::load($rutaArchivo)->getActiveSheet();
        // false en el ultimo parametro: indices numericos, no letras de
        // columna -- aplanar() trabaja con posiciones, no con "A"/"B".
        $rejilla = $hoja->toArray(null, true, false, false);

        return self::aplanar($rejilla);
    }

    /**
     * El corazon del lector, separado del Excel a proposito para poder
     * probarlo con una rejilla fija (ver tests/Import/PlanogramaReaderTest.php).
     *
     * @param array<int, array<int, mixed>> $rejilla
     * @return array{carriles: list<array<string,mixed>>, avisos: list<string>}
     */
    public static function aplanar(array $rejilla): array
    {
        $rejilla = array_values($rejilla);
        $cabinasPorColumna = self::columnasDeCabina($rejilla);

        $carriles = [];
        $avisos   = [];
        $vistos   = [];

        foreach ($rejilla as $y => $fila) {
            $columnas = self::columnasConNumeroDeCarril($fila);
            if (count($columnas) < self::MIN_CARRILES_POR_FILA) {
                continue;
            }

            // Una celda de la fila de carriles que NO se reconoce como numero
            // (p. ej. "055/056", que algunos planogramas usan para un producto
            // ancho que ocupa dos carriles) no entra en $columnas y, hasta
            // 2026-12-21, desaparecia SIN AVISO: no es un carril invalido, es un
            // carril que ni siquiera se intento leer. Se detectan por tener un
            // codigo de barras encima, que es lo que delata que ahi habia algo.
            foreach (self::columnasIlegibles($rejilla, $y, $columnas) as $x => $texto) {
                $avisos[] = sprintf(
                    'La celda "%s" (fila %d, columna %d) tiene un codigo de barras encima '
                    . 'pero no es un numero de carril que se pueda interpretar; se omitio.',
                    $texto,
                    $y + 1,
                    $x + 1
                );
            }

            foreach ($columnas as $x => $numeroCarril) {
                $capacidad    = self::celda($rejilla, $y - self::OFFSET_CAPACIDAD, $x);
                $sustancia    = self::celda($rejilla, $y - self::OFFSET_SUSTANCIA, $x);
                $barras       = self::celda($rejilla, $y - self::OFFSET_BARRAS, $x);
                $presentacion = self::celda($rejilla, $y - self::OFFSET_PRESENTACION, $x);

                $cabinaPorNumero  = $numeroCarril >= 100 ? intdiv($numeroCarril, 100) + 1 : 1;
                $cabinaPorColumna = self::cabinaDeColumna($cabinasPorColumna, $x);

                $fallas = [];
                if (!preg_match('/^\d{8,14}$/', $barras)) {
                    $fallas[] = 'codigo de barras ilegible';
                }
                if ($sustancia === '') {
                    $fallas[] = 'sin sustancia';
                }
                if (!ctype_digit($capacidad)
                    || (int) $capacidad < 1
                    || (int) $capacidad > self::CAPACIDAD_MAXIMA) {
                    $fallas[] = 'capacidad fuera de rango';
                }

                if ($fallas !== []) {
                    $avisos[] = sprintf(
                        'Carril %s (fila %d, columna %d) se omitio: %s.',
                        $numeroCarril,
                        $y + 1,
                        $x + 1,
                        implode(', ', $fallas)
                    );
                    continue;
                }

                // El numero ya dice de que cabina es (101-169 -> cabina 2).
                // El encabezado "CABINA n" solo sirve de contraste: si no
                // coinciden, se avisa y manda el numero, que es el dato que
                // la maquina entiende.
                if ($cabinaPorColumna !== null && $cabinaPorColumna !== $cabinaPorNumero) {
                    $avisos[] = sprintf(
                        'El carril %d esta bajo el encabezado de la cabina %d pero su numero '
                        . 'corresponde a la cabina %d; se tomo la cabina %d.',
                        $numeroCarril,
                        $cabinaPorColumna,
                        $cabinaPorNumero,
                        $cabinaPorNumero
                    );
                }

                $llave = $cabinaPorNumero . ':' . $numeroCarril;
                if (isset($vistos[$llave])) {
                    $avisos[] = sprintf(
                        'El carril %d de la cabina %d aparece mas de una vez; se conservo el primero.',
                        $numeroCarril,
                        $cabinaPorNumero
                    );
                    continue;
                }
                $vistos[$llave] = true;

                $carriles[] = [
                    'cabina'           => $cabinaPorNumero,
                    // Tal cual lo escribe el planograma ("001", no "1"): asi
                    // se conserva para la trazabilidad y ademas
                    // ExcelPlanimetriaReader::resolverCabina() puede deducir
                    // la cabina 1 por el cero inicial aunque falte la columna
                    // "Cabina".
                    'ubicacion_carril' => self::celda($rejilla, $y, $x),
                    'numero_carril'    => $numeroCarril,
                    'capacidad_slot'   => (int) $capacidad,
                    'sustancia_activa' => $sustancia,
                    'codigo_barras'    => $barras,
                    'presentacion'     => $presentacion,
                    'fila_excel'       => $y + 1,
                ];
            }
        }

        if ($carriles === []) {
            throw new \RuntimeException(
                'No se reconocio ningun carril en el archivo. Se esperaba un planograma con '
                . 'una fila de numeros de carril (001, 002, ...) y, encima de cada uno, su '
                . 'capacidad, sustancia, codigo de barras y presentacion.'
            );
        }

        usort($carriles, static fn(array $a, array $b): int
            => [$a['cabina'], $a['numero_carril']] <=> [$b['cabina'], $b['numero_carril']]);

        return ['carriles' => $carriles, 'avisos' => $avisos];
    }

    /**
     * Columnas donde arranca cada "CABINA n", para poder contrastar el numero
     * de carril contra el bloque en el que esta dibujado.
     *
     * @param array<int, array<int, mixed>> $rejilla
     * @return array<int, int> columna => numero de cabina
     */
    private static function columnasDeCabina(array $rejilla): array
    {
        $mapa = [];
        foreach ($rejilla as $fila) {
            foreach ((array) $fila as $x => $valor) {
                $texto = trim((string) $valor);
                if (preg_match('/^cabina\s*(\d+)$/i', $texto, $m)) {
                    $mapa[(int) $x] = (int) $m[1];
                }
            }
        }
        ksort($mapa);

        return $mapa;
    }

    /** @param array<int, int> $cabinasPorColumna */
    private static function cabinaDeColumna(array $cabinasPorColumna, int $x): ?int
    {
        $cabina = null;
        foreach ($cabinasPorColumna as $columna => $numero) {
            if ($columna <= $x) {
                $cabina = $numero;
            }
        }

        return $cabina;
    }

    /**
     * Numeros de carril de una fila. Se aceptan 1-69 y 101-169 (cabina 2) y
     * 201-269 (cabina 3), con o sin ceros a la izquierda. Se exige longitud
     * 2-3 para no confundir una capacidad suelta ("15") con un carril: una
     * fila de capacidades no llega a MIN_CARRILES_POR_FILA numeros DISTINTOS
     * y consecutivos, pero por si acaso tambien se descarta la fila donde
     * todos los valores son iguales (ver abajo).
     *
     * @param array<int, mixed> $fila
     * @return array<int, int> columna => numero
     */
    private static function columnasConNumeroDeCarril(array $fila): array
    {
        $encontrados = [];
        foreach ((array) $fila as $x => $valor) {
            $texto = trim((string) $valor);
            if (!preg_match('/^\d{2,3}$/', $texto)) {
                continue;
            }
            $numero = (int) $texto;
            $local  = $numero % 100;
            // El tope sale de la numeracion, no de un numero de cabinas fijo:
            // la cabina N se escribe (N-1)*100 + local. Antes estaba en 299
            // (tres cabinas); 2026-12-21 se abrio a N maquinas asociadas.
            $maximo = (CarrilesFisicos::MAX_CABINAS - 1) * 100 + 99;
            if ($numero < 1 || $numero > $maximo
                || $local < 1 || $local > CarrilesFisicos::ULTIMO_PRINCIPAL) {
                continue;
            }
            $encontrados[(int) $x] = $numero;
        }

        // Hace falta distinguir esta fila de la de capacidades, que tambien
        // son numeros de 2 digitos ("15 15 15 ..." o "11 11 11 11 11 11 7 15
        // 15"). El discriminante es la CONSECUTIVIDAD: los carriles de una
        // charola van 001, 002, 003... de uno en uno, y las capacidades no.
        // Se exige una corrida de al menos MIN_CARRILES_POR_FILA numeros
        // consecutivos; asi una charola con un hueco sigue reconociendose,
        // pero una fila de capacidades no pasa.
        if (!self::tieneCorridaConsecutiva($encontrados)) {
            return [];
        }

        return $encontrados;
    }

    /**
     * True si entre los valores (en orden de columna) hay al menos
     * MIN_CARRILES_POR_FILA que avanzan de uno en uno.
     *
     * @param array<int, int> $porColumna
     */
    private static function tieneCorridaConsecutiva(array $porColumna): bool
    {
        ksort($porColumna);
        $valores = array_values($porColumna);
        $corrida = 1;
        for ($i = 1, $n = count($valores); $i < $n; $i++) {
            $corrida = ($valores[$i] === $valores[$i - 1] + 1) ? $corrida + 1 : 1;
            if ($corrida >= self::MIN_CARRILES_POR_FILA) {
                return true;
            }
        }

        return false;
    }

    /**
     * Columnas de la fila $y que llevan algo escrito, tienen un codigo de barras
     * dos filas arriba, y aun asi no dieron un numero de carril. Son carriles
     * que se habrian perdido en silencio.
     *
     * @param array<int, array<int, mixed>> $rejilla
     * @param array<int, int> $reconocidas columna => numero ya interpretado
     * @return array<int, string> columna => texto de la celda
     */
    private static function columnasIlegibles(array $rejilla, int $y, array $reconocidas): array
    {
        $fuera = [];
        foreach ((array) ($rejilla[$y] ?? []) as $x => $valor) {
            $x = (int) $x;
            if (isset($reconocidas[$x])) {
                continue;
            }
            $texto = self::limpiar((string) $valor);
            if ($texto === '') {
                continue;
            }
            if (!preg_match('/^\d{8,14}$/', self::celda($rejilla, $y - self::OFFSET_BARRAS, $x))) {
                continue;
            }
            $fuera[$x] = $texto;
        }

        return $fuera;
    }

    /** @param array<int, array<int, mixed>> $rejilla */
    private static function celda(array $rejilla, int $y, int $x): string
    {
        if ($y < 0 || !isset($rejilla[$y])) {
            return '';
        }
        $fila = (array) $rejilla[$y];

        return self::limpiar((string) ($fila[$x] ?? ''));
    }

    /**
     * trim() a secas NO basta con este archivo: el planograma real trae
     * codigos de barras terminados en espacio duro (U+00A0, bytes C2 A0),
     * que trim() no toca. Sin esto, el carril 001 y el 011 se perdian en
     * silencio por "codigo de barras ilegible" (detectado 2026-12-21 con el
     * archivo PLANOGRAMA CXC). Se limpian tambien el espacio de ancho cero
     * y la marca BOM, que viajan igual de invisibles al copiar y pegar.
     */
    public static function limpiar(string $texto): string
    {
        $texto = str_replace(
            ["\xC2\xA0", "\xE2\x80\x8B", "\xEF\xBB\xBF"],
            [' ', '', ''],
            $texto
        );

        return trim($texto);
    }
}
