<?php
// tests/Import/CaducidadReaderTest.php
// Comprueba que una caducidad imposible se RECHAZA en vez de desbordarse.
//
// El caso real: el respaldo de Tepeapulco del 21/12/2026 trae un
// "2028-27" (mes 27, tecleado mal). createFromFormat() no valida: lo
// desbordaba a 2030-03-01 y entraba como una caducidad perfectamente
// normal dos anios mas tarde. Eso mueve el FEFO -- ese lote pasaba a ser
// el ultimo en salir cuando debia ser de los primeros --, y nada fallaba.
//
// Sin Excel ni base de datos: se llama al metodo privado por reflexion,
// que es el unico que decide que fecha entra al sistema.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Import\ExcelPlanimetriaReader;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

$metodo = (new ReflectionClass(ExcelPlanimetriaReader::class))->getMethod('normalizarFecha');
$metodo->setAccessible(true);
$lector = new ExcelPlanimetriaReader();
$leer = static fn($v): ?string => $metodo->invoke($lector, $v);

// --- Anio-mes, que es como viene impresa la caja. Dia 1.
foreach ([
    ['2027-02', '2027-02-01'],
    ['2027-12', '2027-12-01'],
    ['2027-01', '2027-01-01'],
    ['2030-06', '2030-06-01'],
] as [$entra, $espera]) {
    comprobar("anio-mes {$entra}", $leer($entra) === $espera, var_export($leer($entra), true));
}

// --- Meses imposibles: se rechazan, NO se desbordan.
foreach (['2028-27', '2027-13', '2027-00', '2027-99'] as $malo) {
    comprobar("mes imposible {$malo}", $leer($malo) === null, var_export($leer($malo), true));
}

// --- Fecha completa valida.
foreach ([
    ['2027-06-15', '2027-06-15'],
    ['15/06/2027', '2027-06-15'],
    ['01/01/2028', '2028-01-01'],
] as [$entra, $espera]) {
    comprobar("fecha {$entra}", $leer($entra) === $espera, var_export($leer($entra), true));
}

// --- Dias y meses imposibles en fecha completa: tampoco se desbordan.
foreach (['2027-02-30', '2027-13-01', '2027-06-31', '2027-00-10'] as $malo) {
    comprobar("fecha imposible {$malo}", $leer($malo) === null, var_export($leer($malo), true));
}

// --- Vacio y basura.
foreach ([null, '', 'proximamente', 'N/A', '--'] as $nada) {
    comprobar('sin fecha ' . var_export($nada, true), $leer($nada) === null, var_export($leer($nada), true));
}

// El numero serial de Excel (una celda con formato de fecha llega como
// 45000, no como texto) NO se prueba aqui: esa rama llama a
// PhpSpreadsheet\Shared\Date, y en local no hay vendor/. Es tambien la
// unica rama que este arreglo no toca.

// --- Anio bisiesto: el 29 de febrero existe en 2028 y no en 2027.
comprobar('29-feb de bisiesto', $leer('2028-02-29') === '2028-02-29', var_export($leer('2028-02-29'), true));
comprobar('29-feb de no bisiesto', $leer('2027-02-29') === null, var_export($leer('2027-02-29'), true));

if ($fallos > 0) {
    fwrite(STDERR, PHP_EOL . $fallos . ' comprobacion(es) fallaron.' . PHP_EOL);
    exit(1);
}
echo 'CaducidadReaderTest: todo en orden.' . PHP_EOL;
