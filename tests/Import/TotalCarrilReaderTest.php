<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/config/autoload.php';

/**
 * 2026-12-28 -- "stock MOSI" es el TOTAL del carril, no las piezas de la fila.
 * El Excel de Tepeapulco trae las dos columnas y antes el archivo se rechazaba
 * entero por duplicadas; si se hubiera leido fila por fila, el carril 005
 * (tres lotes de 2, total 6) habria cargado 18.
 *
 * Esto NO ejercita leer(): PhpSpreadsheet solo esta en el servidor. Prueba las
 * piezas que van del encabezado al registro, con los encabezados y numeros
 * reales de ese archivo.
 */

use App\Import\EncabezadoAlias;
use App\Import\ExcelPlanimetriaReader;

$clase  = new ReflectionClass(ExcelPlanimetriaReader::class);
$ALIAS  = $clase->getConstant('ALIAS');
$lector = new ExcelPlanimetriaReader();

function m(ReflectionClass $c, string $n): ReflectionMethod {
    $x = $c->getMethod($n); $x->setAccessible(true); return $x;
}
$promover  = m($clase, 'promoverTotalCarrilSiNoHayCantidad');
$normaliza = m($clase, 'normalizarRegistro');
$dup       = m($clase, 'validarSinColumnasDuplicadas');
$req       = m($clase, 'validarColumnasRequeridas');

$ok = 0; $mal = 0;
function p(string $t, $obt, $esp): void {
    global $ok, $mal;
    $b = ($obt === $esp); $b ? $ok++ : $mal++;
    printf("  %-6s %-54s obtuve=%-7s esperaba=%s\n", $b ? 'OK' : '>>MAL', $t,
        var_export($obt, true), var_export($esp, true));
}

/* Encabezados EXACTOS del Excel de Tepeapulco (28-dic-2026) */
$crudos = ['Codigo Barras','Descripcion','Sustancia Activa','EXHIBICION','CABINA',
           'UBICACION','dt_FechaCaducidad','st_Lote','Stock Actual','stock MOSI'];

echo "== 1. El archivo deja de rechazarse por columnas duplicadas ==\n";
try { $dup->invoke($lector, $crudos); p('Stock Actual + stock MOSI juntos', 'acepta', 'acepta'); }
catch (Throwable $e) { p('Stock Actual + stock MOSI juntos', 'RECHAZA: '.$e->getMessage(), 'acepta'); }

echo "\n== 2. Cada columna cae en su clave ==\n";
$res = EncabezadoAlias::resolver($crudos, $ALIAS);
p("'Stock Actual' -> cantidad",     $res[8], 'cantidad');
p("'stock MOSI'   -> total_carril", $res[9], 'total_carril');
$res = $promover->invoke($lector, $res);
p('con las dos, manda Stock Actual', $res[8].'/'.$res[9], 'cantidad/total_carril');
try { $req->invoke($lector, $res); p('columnas requeridas', 'completas', 'completas'); }
catch (Throwable $e) { p('columnas requeridas', 'FALTA: '.$e->getMessage(), 'completas'); }

echo "\n== 3. Carril 005: tres lotes de 2, total 6 (antes cargaba 18) ==\n";
$filas005 = [
  ['cantidad' => '2', 'total_carril' => '6', 'ubicacion_carril' => '005'],
  ['cantidad' => '2', 'total_carril' => '6', 'ubicacion_carril' => '005'],
  ['cantidad' => '2', 'total_carril' => '6', 'ubicacion_carril' => '005'],
];
$suma = 0; $declarado = null;
foreach ($filas005 as $f) {
    $r = $normaliza->invoke($lector, $f, '2028-02-01');
    $suma += $r['cantidad']; $declarado = $r['total_carril'];
}
p('suma de las 3 filas', $suma, 6);
p('total declarado por el Excel', $declarado, 6);

echo "\n== 4. Los demas carriles de la imagen ==\n";
foreach ([['003',[3,1],4], ['012',[2,2,1],5], ['014',[3,2,1],6],
          ['017',[6,3],9],  ['018',[4,1],5]] as [$c, $lotes, $tot]) {
    $s = 0;
    foreach ($lotes as $q) {
        $r = $normaliza->invoke($lector, ['cantidad'=>(string)$q,'total_carril'=>(string)$tot], null);
        $s += $r['cantidad'];
    }
    p("carril $c: ".implode('+', $lotes), $s, $tot);
}

echo "\n== 5. Carril 025: el descuadre real (4 cargadas, 8 declaradas) ==\n";
$r = $normaliza->invoke($lector, ['cantidad'=>'4','total_carril'=>'8'], null);
p('carga lo del lote',        $r['cantidad'], 4);
p('conserva lo declarado',    $r['total_carril'], 8);
p('se puede avisar (4 != 8)', $r['cantidad'] !== $r['total_carril'], true);

echo "\n== 6. Compatibilidad: respaldos de Coroneo (solo 'stock MOSI') ==\n";
$cor = ['Codigo Barras','Descripcion','UBICACION','st_Lote','stock MOSI'];
$rc  = $promover->invoke($lector, EncabezadoAlias::resolver($cor, $ALIAS));
p("'stock MOSI' hace de cantidad", $rc[4], 'cantidad');
$r = $normaliza->invoke($lector, ['cantidad'=>'7'], null);
p('carga sus piezas', $r['cantidad'], 7);
p('sin total declarado -> null', $r['total_carril'], null);

echo "\n== 7. Sin columna de total ==\n";
$r = $normaliza->invoke($lector, ['cantidad'=>'3'], null);
p('total_carril ausente -> null', $r['total_carril'], null);
$r = $normaliza->invoke($lector, ['cantidad'=>'3','total_carril'=>''], null);
p('total_carril vacio   -> null', $r['total_carril'], null);
$r = $normaliza->invoke($lector, ['cantidad'=>'3','total_carril'=>'  9 '], null);
p('total_carril con espacios', $r['total_carril'], 9);

echo "\n  TotalCarrilReaderTest: $ok en orden, $mal mal.\n";
