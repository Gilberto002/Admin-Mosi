<?php
declare(strict_types=1);

/**
 * 2026-12-28 -- Fases 2 y 3 de la carga de planimetria.
 *
 * Fase 2: "stock MOSI" declara el total del carril; si la suma de los lotes no
 * llega, al Excel le falta un lote y el carril quedara corto en sistema con
 * producto dentro de la maquina. Se avisa, NO se bloquea.
 *
 * Fase 3: interruptor "sin mover el ERP" -- carga el carril aunque la sucursal
 * no tenga existencia, y anota la deuda (DeudaErp, JSON en storage/).
 */

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Import\DeudaErp;
use App\Import\LoteRegistrador;
use App\Import\PlanimetriaImportador;

$ok = 0; $mal = 0;
function p(string $t, $obt, $esp): void {
    global $ok, $mal;
    $b = ($obt === $esp); $b ? $ok++ : $mal++;
    printf("  %-6s %-50s obtuve=%-9s esperaba=%s\n", $b ? 'OK' : '>>MAL', $t,
        var_export($obt, true), var_export($esp, true));
}
function fila(string $carril, int $cant, ?int $total, string $nom = 'X'): array {
    return ['ubicacion_carril' => $carril, 'cabina' => 1, 'cantidad' => $cant,
            'total_carril' => $total, 'nombre' => $nom, 'codigo_barras' => '750'];
}

$m = (new ReflectionClass(PlanimetriaImportador::class))->getMethod('detectarDescuadres');
$m->setAccessible(true);
$detectar = static fn (array $f): array => $m->invoke(null, $f);

echo "== Fase 2: cuadre por carril ==\n";
// Carril 005 de Tepeapulco: tres lotes de 2, declara 6. Cuadra.
p('005 (2+2+2 = 6) no se reporta',
  count($detectar([fila('005',2,6), fila('005',2,6), fila('005',2,6)])), 0);

// Carril 025: un lote de 4, declara 8. Falta un lote.
$d = $detectar([fila('025', 4, 8, 'CELECOXIB 200MG')]);
p('025 (4 de 8) se reporta',        count($d), 1);
p('025: diferencia',                $d[0]['diferencia'], 4);
p('025: suma de lotes',             $d[0]['suma_lotes'], 4);
p('025: total declarado',           $d[0]['total_declarado'], 8);
p('025: lleva el nombre',           $d[0]['nombre'], 'CELECOXIB 200MG');

// El archivo entero de la imagen: solo el 025 descuadra.
$imagen = array_merge(
    [fila('003',3,4), fila('003',1,4)],
    [fila('005',2,6), fila('005',2,6), fila('005',2,6)],
    [fila('012',2,5), fila('012',2,5), fila('012',1,5)],
    [fila('014',3,6), fila('014',2,6), fila('014',1,6)],
    [fila('017',6,9), fila('017',3,9)],
    [fila('018',4,5), fila('018',1,5)],
    [fila('025',4,8)]
);
$d = $detectar($imagen);
p('archivo completo: 1 solo descuadre', count($d), 1);
p('y es el 025',                        $d[0]['ubicacion_carril'], '025');

echo "\n== Fase 2: casos borde ==\n";
p('sin columna de total: nada que comparar', count($detectar([fila('007',5,null)])), 0);
p('carril sin ubicacion se ignora',          count($detectar([['cabina'=>1,'cantidad'=>5,'total_carril'=>9,'ubicacion_carril'=>'']])), 0);
p('archivo vacio',                           count($detectar([])), 0);
$d = $detectar([fila('030',5,5), fila('030',0,9)]);
p('totales contradictorios se reportan',     count($d), 1);
p('y quedan marcados',                       $d[0]['total_inconsistente'], true);
// Mismo carril en cabinas distintas: son carriles distintos.
$d = $detectar([fila('010',4,4), ['ubicacion_carril'=>'010','cabina'=>2,'cantidad'=>1,'total_carril'=>3]]);
p('cabina 2 no se mezcla con la 1',          count($d), 1);
p('y es la de la cabina 2',                  $d[0]['cabina'], 2);
// Carril con MAS piezas que el total declarado.
p('sobran piezas: tambien se reporta',       $detectar([fila('040',9,6)])[0]['diferencia'], -3);

echo "\n== Fase 3: el interruptor arranca apagado ==\n";
$r = new ReflectionClass(LoteRegistrador::class);
$prop = $r->getProperty('sinMoverErp'); $prop->setAccessible(true);
$reg = $r->newInstanceWithoutConstructor();
p('apagado por defecto',  $prop->getValue($reg), false);
$reg->cargarSinMoverErp(true);
p('se puede encender',    $prop->getValue($reg), true);
$reg->cargarSinMoverErp(false);
p('y volver a apagar',    $prop->getValue($reg), false);
p('sin deuda al empezar', $reg->obtenerDeudaErp(), []);

echo "\n== Fase 3: la deuda queda anotada ==\n";
p('sin piezas no escribe nada', DeudaErp::registrar([], ['usuario' => 'x']), null);

$piezas = [
    ['numero_carril'=>12,'id_producto'=>7,'codigo_barras'=>'750','numero_lote'=>'FD263612',
     'fecha_caducidad'=>'2028-02-01','cantidad_cargada'=>8,'cantidad_traspasada'=>0,'cantidad_sin_respaldo'=>8],
    ['numero_carril'=>25,'id_producto'=>9,'codigo_barras'=>'751','numero_lote'=>'AB1',
     'fecha_caducidad'=>'2027-05-01','cantidad_cargada'=>5,'cantidad_traspasada'=>2,'cantidad_sin_respaldo'=>3],
];
$ruta = DeudaErp::registrar($piezas, ['usuario'=>'ramses','id_usuario'=>1,'archivo'=>'tepeapulco.xlsx','origen'=>'test']);
p('devuelve una ruta', is_string($ruta) && str_starts_with((string)$ruta, 'storage/deuda_erp/'), true);

$abs = dirname(__DIR__, 2) . '/' . $ruta;
$g = json_decode((string) file_get_contents($abs), true);
p('cuenta los carriles',        $g['carriles'], 2);
p('suma las piezas sin respaldo', $g['piezas_sin_respaldo'], 11);
p('nace pendiente',             $g['pendiente'], true);
p('conserva el contexto',       $g['archivo'], 'tepeapulco.xlsx');
p('conserva lote y caducidad',  $g['detalle'][0]['numero_lote'] . '/' . $g['detalle'][0]['fecha_caducidad'], 'FD263612/2028-02-01');

$antes = count(DeudaErp::pendientes());
p('aparece en pendientes',      $antes >= 1, true);
p('se puede regularizar',       DeudaErp::regularizar($ruta, 'ramses'), true);
p('y deja de estar pendiente',  count(DeudaErp::pendientes()), $antes - 1);
$g = json_decode((string) file_get_contents($abs), true);
p('queda quien lo regularizo',  $g['regularizado_por'], 'ramses');
p('regularizar lo inexistente', DeudaErp::regularizar('storage/deuda_erp/noexiste.json'), false);

unlink($abs); // el test no deja basura
p('limpieza', is_file($abs), false);

echo "\n  DescuadreYDeudaTest: $ok en orden, $mal mal.\n";
