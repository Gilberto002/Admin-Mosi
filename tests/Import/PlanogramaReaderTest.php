<?php
// tests/Import/PlanogramaReaderTest.php
// Prueba la transformacion rejilla -> carriles de ExcelPlanogramaReader con
// rejillas fijas, sin Excel ni base de datos: el objetivo es que el formato
// del planograma se pueda cambiar con red de seguridad.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Import\ExcelPlanogramaReader;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

/**
 * Arma un bloque de charola como el del planograma real: capacidad,
 * sustancia, codigo de barras, presentacion y numero de carril, apilados.
 *
 * @param list<array{int,string,string}> $carriles [capacidad, sustancia, barras]
 * @return list<list<string>>
 */
function bloqueCharola(array $carriles, int $colInicial, int $primerNumero): array
{
    $filas = [[], [], [], [], []];
    foreach ($carriles as $i => [$cap, $sus, $bar]) {
        $col = $colInicial + $i;
        $filas[0][$col] = (string) $cap;
        $filas[1][$col] = $sus;
        $filas[2][$col] = $bar;
        $filas[3][$col] = 'TABLETAS';
        $filas[4][$col] = str_pad((string) ($primerNumero + $i), 3, '0', STR_PAD_LEFT);
    }
    // Rellena los huecos para que todas las filas tengan la misma forma.
    $ancho = $colInicial + count($carriles);
    foreach ($filas as &$f) {
        for ($c = 0; $c < $ancho; $c++) {
            $f[$c] = $f[$c] ?? '';
        }
        ksort($f);
        $f = array_values($f);
    }

    return $filas;
}

// --- 1. Caso base: una charola de tres carriles en la cabina 1 -------------
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[15, 'FUROSEMIDA', '7501563380187'],
                   [11, 'METFORMINA', '7502274790784'],
                   [7,  'OMEPRAZOL',  '799192523991']], 7, 1)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('caso base lee 3 carriles', count($r['carriles']) === 3, 'leyo ' . count($r['carriles']));
comprobar('caso base sin avisos', $r['avisos'] === [], implode(' | ', $r['avisos']));
comprobar('caso base conserva el cero inicial',
    ($r['carriles'][0]['ubicacion_carril'] ?? '') === '001',
    var_export($r['carriles'][0]['ubicacion_carril'] ?? null, true));
comprobar('caso base asigna cabina 1', ($r['carriles'][0]['cabina'] ?? 0) === 1);
comprobar('caso base lee la capacidad', ($r['carriles'][2]['capacidad_slot'] ?? 0) === 7);

// --- 2. La cabina sale del numero de carril (101+ -> cabina 2) -------------
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 2']],
    bloqueCharola([[11, 'LINAGLIPTINA', '7501037925579'],
                   [11, 'LINAGLIPTINA', '7501037925579'],
                   [11, 'LINAGLIPTINA', '7501037925579']], 7, 101)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('cabina 2 por numero de carril',
    ($r['carriles'][0]['cabina'] ?? 0) === 2 && ($r['carriles'][0]['numero_carril'] ?? 0) === 101);

// --- 3. Espacio duro en el codigo de barras (el defecto real del archivo) --
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[15, 'FUROSEMIDA', "7501563380187\xC2\xA0"],
                   [15, 'IBUPROFENO', '7501842900099'],
                   [15, 'ENALAPRIL',  '7501563380217']], 7, 1)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('el espacio duro no tira el carril', count($r['carriles']) === 3, 'leyo ' . count($r['carriles']));
comprobar('el codigo queda limpio',
    ($r['carriles'][0]['codigo_barras'] ?? '') === '7501563380187',
    var_export($r['carriles'][0]['codigo_barras'] ?? null, true));

// --- 4. Una fila de capacidades no se confunde con una de carriles ---------
// "15 16 17" son numeros consecutivos de 2 digitos: si el lector se guiara
// solo por el aspecto, los tomaria por carriles. Lo que lo salva es que
// encima no hay ni codigo de barras ni sustancia.
$rejilla = [
    ['', '', '', '', '', '', '', 'CABINA 1'],
    ['', '', '', '', '', '', '15', '16', '17'],
];
$huboError = false;
try {
    ExcelPlanogramaReader::aplanar($rejilla);
} catch (\RuntimeException $e) {
    $huboError = true;
}
comprobar('rejilla sin datos reales no inventa carriles', $huboError);

// --- 5. Carril con capacidad imposible: se omite y se avisa ----------------
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[999, 'FUROSEMIDA', '7501563380187'],
                   [15,  'IBUPROFENO', '7501842900099'],
                   [15,  'ENALAPRIL',  '7501563380217']], 7, 1)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('capacidad fuera de rango se omite', count($r['carriles']) === 2, 'leyo ' . count($r['carriles']));
comprobar('capacidad fuera de rango avisa', count($r['avisos']) === 1, implode(' | ', $r['avisos']));

// --- 6. Carril repetido: se conserva el primero y se avisa -----------------
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[15, 'FUROSEMIDA', '7501563380187'],
                   [15, 'IBUPROFENO', '7501842900099'],
                   [15, 'ENALAPRIL',  '7501563380217']], 7, 1),
    bloqueCharola([[15, 'OTRA COSA',  '7501563380262'],
                   [15, 'IBUPROFENO', '7501842900099'],
                   [15, 'ENALAPRIL',  '7501563380217']], 7, 1)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('carril repetido se descarta', count($r['carriles']) === 3, 'leyo ' . count($r['carriles']));
comprobar('carril repetido avisa', count($r['avisos']) === 3, implode(' | ', $r['avisos']));
comprobar('carril repetido conserva el primero',
    ($r['carriles'][0]['sustancia_activa'] ?? '') === 'FUROSEMIDA');

// --- 7. Salida ordenada por cabina y carril -------------------------------
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[15, 'A', '7501563380187'], [15, 'B', '7501842900099'], [15, 'C', '7501563380217']], 7, 11),
    bloqueCharola([[15, 'D', '7506494600168'], [15, 'E', '7506494600335'], [15, 'F', '7506494600410']], 7, 1)
);
$r = ExcelPlanogramaReader::aplanar($rejilla);
$orden = array_column($r['carriles'], 'numero_carril');
$esperado = $orden;
sort($esperado);
comprobar('la salida va ordenada', $orden === $esperado, implode(',', $orden));

// --- 8. Celda de carril ilegible: se avisa, no se pierde en silencio ------
// "055/056" es la notacion de algunos planogramas para un producto ancho que
// ocupa dos carriles. No es un numero interpretable, pero tiene codigo de
// barras encima: antes desaparecia sin dejar rastro.
$rejilla = array_merge(
    [['', '', '', '', '', '', '', 'CABINA 1']],
    bloqueCharola([[15, 'FUROSEMIDA', '7501563380187'],
                   [15, 'IBUPROFENO', '7501842900099'],
                   [15, 'ENALAPRIL',  '7501563380217'],
                   [15, 'PARACETAMOL','7506494600168']], 7, 1)
);
// se rompe el cuarto numero de carril a proposito
$rejilla[5][10] = '055/056';
$r = ExcelPlanogramaReader::aplanar($rejilla);
comprobar('la celda ilegible no se cuenta como carril', count($r['carriles']) === 3,
    'leyo ' . count($r['carriles']));
comprobar('la celda ilegible deja aviso', count($r['avisos']) === 1, implode(' | ', $r['avisos']));
comprobar('el aviso nombra la celda',
    isset($r['avisos'][0]) && str_contains($r['avisos'][0], '055/056'),
    $r['avisos'][0] ?? '(sin aviso)');

if ($fallos > 0) {
    fwrite(STDERR, PHP_EOL . $fallos . ' comprobacion(es) fallaron.' . PHP_EOL);
    exit(1);
}
echo 'PlanogramaReaderTest: todo bien.' . PHP_EOL;
