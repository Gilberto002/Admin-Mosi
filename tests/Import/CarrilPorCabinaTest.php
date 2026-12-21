<?php
// tests/Import/CarrilPorCabinaTest.php
// Comprueba que el desplazamiento de carril por cabina funciona para N
// cabinas y no solo para dos.
//
// OJO AL FUSIONAR CON api-mdm-salud: alli existio un archivo con este mismo
// nombre, que NO es este (lo renombraron a CarrilPorCabinaMdmTest.php el
// 21/12/2026 precisamente por esto). Son dos tests distintos del mismo
// concepto: este llama por reflexion al convertirCarril() privado de
// ExcelPlanimetriaReader de Admin-Mosi, que alla no existe igual, y cubre
// ademas el filtro de los multiplos de 10 de este linaje. Si algun dia se
// unifican los linajes, LOS DOS SE QUEDAN; no se elige uno. Un merge que
// los trate como el mismo archivo se come un test entero sin que nada
// falle: el que sobreviva pasa igual. Sin Excel ni base de datos: se llama al metodo
// privado por reflexion, que es lo unico que decide a que carril fisico va
// cada fila del planograma.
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

$metodo = (new ReflectionClass(ExcelPlanimetriaReader::class))->getMethod('convertirCarril');
$metodo->setAccessible(true);
$lector = new ExcelPlanimetriaReader();
$convertir = static fn(string $raw, int $cabina): ?int => $metodo->invoke($lector, $raw, $cabina);

// --- Cabina 1 (principal): la ubicacion ES el carril, con o sin ceros.
foreach ([['001', 1], ['011', 11], ['058', 58], ['069', 69], ['1', 1]] as [$raw, $esperado]) {
    comprobar("cabina 1 {$raw}", $convertir($raw, 1) === $esperado, var_export($convertir($raw, 1), true));
}

// --- Cabina 2 (primera extension): 1xx -> local. Comportamiento que ya
// tenia la regla vieja; estas comprobaciones existen para que no se rompa.
foreach ([['101', 1], ['111', 11], ['158', 58], ['168', 68], ['169', 69]] as [$raw, $esperado]) {
    comprobar("cabina 2 {$raw}", $convertir($raw, 2) === $esperado, var_export($convertir($raw, 2), true));
}

// --- Cabina 3 (segunda extension): 2xx -> local. ESTO es lo que la regla
// vieja no hacia: devolvia 201, un carril que ninguna maquina tiene.
foreach ([['201', 1], ['211', 11], ['258', 58], ['268', 68]] as [$raw, $esperado]) {
    comprobar("cabina 3 {$raw}", $convertir($raw, 3) === $esperado, var_export($convertir($raw, 3), true));
}

// --- Cabina 4, que hoy no existe en el parque pero el sistema debe aguantar.
foreach ([['301', 1], ['368', 68]] as [$raw, $esperado]) {
    comprobar("cabina 4 {$raw}", $convertir($raw, 4) === $esperado, var_export($convertir($raw, 4), true));
}

// --- Nunca un carril negativo. La regla vieja daba -41 para ('059', 2),
// porque restaba 100 a cualquier numero mayor que 58.
foreach ([['059', 2], ['060', 2], ['100', 2], ['099', 3]] as [$raw, $cabina]) {
    $r = $convertir($raw, $cabina);
    comprobar("sin negativos {$raw} cab{$cabina}", $r === null || $r > 0, var_export($r, true));
}

// --- Lo que no es un numero sigue sin carril (el producto ancho "055/056"
// entra por aqui: se reporta como no asignado, no se inventa un carril).
foreach ([['', 1], ['055/056', 1], ['A1', 1], ['  ', 2]] as [$raw, $cabina]) {
    comprobar("no numerico '{$raw}'", $convertir($raw, $cabina) === null, var_export($convertir($raw, $cabina), true));
}

// --- Los multiplos de 10 NO existen en la maquina: las charolas van
// 001-009, 011-019, 021-029... Confirmado por el usuario con foto del
// mueble el 21/12/2026. Antes el lector los dejaba pasar y el producto iba
// a un carril inexistente sin que nada fallara.
foreach ([['010', 1], ['020', 1], ['030', 1], ['040', 1], ['050', 1], ['060', 1]] as [$raw, $cabina]) {
    comprobar("multiplo de 10 {$raw}", $convertir($raw, $cabina) === null, var_export($convertir($raw, $cabina), true));
}
// Y tambien cuando el multiplo aparece tras restar el desplazamiento:
// el 110 de la cabina 2 es el carril local 10, que tampoco existe.
foreach ([['110', 2], ['160', 2], ['210', 3], ['260', 3], ['310', 4]] as [$raw, $cabina]) {
    comprobar("multiplo tras desplazar {$raw} cab{$cabina}", $convertir($raw, $cabina) === null, var_export($convertir($raw, $cabina), true));
}
// Los vecinos inmediatos SI existen: 009 y 011 son carriles reales.
foreach ([['009', 1, 9], ['011', 1, 11], ['019', 1, 19], ['021', 1, 21],
          ['109', 2, 9], ['111', 2, 11], ['209', 3, 9], ['211', 3, 11]] as [$raw, $cabina, $esperado]) {
    comprobar("vecino {$raw} cab{$cabina}", $convertir($raw, $cabina) === $esperado, var_export($convertir($raw, $cabina), true));
}

echo $fallos === 0
    ? 'CarrilPorCabinaTest: todo bien.' . PHP_EOL
    : "CarrilPorCabinaTest: {$fallos} fallos." . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
