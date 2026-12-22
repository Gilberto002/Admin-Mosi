<?php
// tests/Vending/AbastoSucursalTest.php
// Comprueba el abasto por Excel EN MODO SUCURSAL: la cantidad, el lote y la
// caducidad salen del stock real de la sucursal y el Excel queda solo como
// mapa de que medicamento va en que carril.
//
// Por que importa tanto esta aritmetica: decide cuantas piezas salen del
// inventario de una sucursal y entran al de una cabina, y en que lote quedan
// anotadas. Pasarse carga de mas; quedarse corto deja la cabina a medias sin
// que nada falle. Las dos cosas son silenciosas.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\AbastoExcelReparto;
use App\Vending\AbastoSucursalStock;
use App\Vending\TraspasoService;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

const PARA = '7501111111111';
const IBU  = '7502222222222';

/** Un renglon de Excel. En modo sucursal solo importan cabina y ubicacion. */
function fila(array $campos = []): array
{
    return $campos + [
        'cabina'           => 1,
        'numero_carril'    => 1,
        'ubicacion_carril' => '001',
        'codigo_barras'    => PARA,
        'nombre'           => 'PARACETAMOL 500MG',
        'numero_lote'      => 'L-100',
        'fecha_caducidad'  => '2027-06-01',
        'cantidad'         => 10,
    ];
}

function carril(int $stock, int $capacidad, string $codigo = PARA, string $nombre = 'PARACETAMOL 500MG'): array
{
    return [
        'stock' => $stock, 'capacidad' => $capacidad,
        'codigo_barras' => $codigo, 'nombre' => $nombre, 'lotes' => [],
    ];
}

/**
 * El stock tal como lo devuelve AbastoSucursalStock, con la llave que usa el
 * reparto: SUCURSAL + codigo. Aqui todas las cabinas cuelgan de la sucursal 7.
 */
const SUC = 7;
function enSucursal(array $porCodigo): array
{
    $stock = [];
    foreach ($porCodigo as $codigo => $lotes) {
        $cod = SUC . ':' . $codigo;
        $norm = [];
        $total = 0;
        foreach ($lotes as $l) {
            $norm[] = ['lote' => $l[0], 'caducidad' => $l[1], 'disponibles' => $l[2]];
            $total += $l[2];
        }
        $stock[$cod] = ['total' => $total, 'lotes' => $norm];
    }
    return $stock;
}

function repartir(array $filas, array $hoy, array $stock): array
{
    return AbastoExcelReparto::repartir(
        $filas, [1 => 50, 2 => 51], $hoy, false, null, '', $stock, [50 => SUC, 51 => SUC]
    );
}

// =====================================================================
// La reserva: el traspaso SIEMPRE deja piezas en la sucursal de origen.
// =====================================================================
comprobar('la reserva sigue siendo 1', TraspasoService::RESERVA_MINIMA_CARGA_VENDING === 1,
    (string) TraspasoService::RESERVA_MINIMA_CARGA_VENDING);
comprobar('movibles: de 20 salen 19', AbastoSucursalStock::movibles(20) === 19);
comprobar('movibles: de 1 no sale ninguna', AbastoSucursalStock::movibles(1) === 0);
comprobar('movibles: de 0 no sale ninguna', AbastoSucursalStock::movibles(0) === 0);
comprobar('movibles: nunca negativo', AbastoSucursalStock::movibles(-5) === 0);

// =====================================================================
// El caso de todos los dias.
// =====================================================================
$r = repartir([fila()], ['50:1' => carril(10, 15)], enSucursal([PARA => [['A1', '2027-03-01', 20]]]));
$l = $r['lineas'][0];
comprobar('normal: estado ok', $l['estado'] === 'ok', $l['estado'] . ' / ' . $l['motivo']);
comprobar('normal: traspasa el hueco, 5', $l['traspasar'] === 5, (string) $l['traspasar']);
comprobar('normal: disponible 20', $l['disponible_sucursal'] === 20, (string) $l['disponible_sucursal']);
comprobar('normal: movibles 19', $l['movibles_sucursal'] === 19, (string) $l['movibles_sucursal']);
comprobar('normal: el carril queda lleno', $l['queda'] === 15, (string) $l['queda']);
comprobar('normal: un solo lote', count($l['lotes_sucursal']) === 1, (string) count($l['lotes_sucursal']));
comprobar('normal: el lote es el de la sucursal', ($l['lotes_sucursal'][0]['lote'] ?? '') === 'A1');
comprobar('normal: resumen en modo sucursal', $r['resumen']['modo_sucursal'] === true);

// LA CANTIDAD DEL EXCEL NO SE LEE. Es el punto de todo el cambio.
$r = repartir([fila(['cantidad' => 999])], ['50:1' => carril(10, 15)], enSucursal([PARA => [['A1', '2027-03-01', 20]]]));
comprobar('el Excel pide 999 y se traspasan 5', $r['lineas'][0]['traspasar'] === 5, (string) $r['lineas'][0]['traspasar']);
$r = repartir([fila(['cantidad' => 0])], ['50:1' => carril(10, 15)], enSucursal([PARA => [['A1', '2027-03-01', 20]]]));
comprobar('el Excel pide 0 y se traspasan 5 igual', $r['lineas'][0]['traspasar'] === 5, (string) $r['lineas'][0]['traspasar']);

// EL LOTE Y LA CADUCIDAD DEL EXCEL TAMPOCO. El de Atizapan traia "2028-27".
$r = repartir(
    [fila(['numero_lote' => '', 'fecha_caducidad' => ''])],
    ['50:1' => carril(10, 15)],
    enSucursal([PARA => [['A1', '2027-03-01', 20]]])
);
$l = $r['lineas'][0];
comprobar('sin lote en el Excel: pasa igual', $l['estado'] === 'ok', $l['estado'] . ' / ' . $l['motivo']);
comprobar('sin lote en el Excel: el lote lo pone la sucursal',
    ($l['lotes_sucursal'][0]['lote'] ?? '') === 'A1' && ($l['lotes_sucursal'][0]['caducidad'] ?? '') === '2027-03-01');

// La caducidad imposible de Atizapan, tal cual venia: mes 27. Antes el lector
// la normalizaba a 2030-03-01 -- dos anios mas tarde, perfectamente valida --
// y como la dispensacion ordena por caducidad, ese lote pasaba a ser el
// ultimo en salir cuando deberia ser de los primeros. Ahora ni se lee.
$r = repartir(
    [fila(['fecha_caducidad' => '2028-27', 'numero_lote' => 'AG25002'])],
    ['50:1' => carril(4, 15)],
    enSucursal([PARA => [['REAL', '2027-02-01', 20]]])
);
$l = $r['lineas'][0];
comprobar('caducidad imposible: ya no frena', $l['estado'] === 'ok', $l['estado'] . ' / ' . $l['motivo']);
comprobar('caducidad imposible: no llega al carril',
    ($l['lotes_sucursal'][0]['caducidad'] ?? '') === '2027-02-01',
    json_encode($l['lotes_sucursal']));
comprobar('caducidad imposible: el lote tampoco',
    ($l['lotes_sucursal'][0]['lote'] ?? '') === 'REAL');

// =====================================================================
// La sucursal no alcanza: no es un error del archivo, falta surtir.
// =====================================================================
$r = repartir([fila()], ['50:1' => carril(0, 20)], enSucursal([PARA => [['A1', '2027-03-01', 4]]]));
$l = $r['lineas'][0];
comprobar('sucursal corta: parcial', $l['estado'] === 'parcial', $l['estado']);
comprobar('sucursal corta: traspasa 3 (4 menos la reserva)', $l['traspasar'] === 3, (string) $l['traspasar']);
comprobar('sucursal corta: el motivo nombra la reserva', str_contains($l['motivo'], 'conserva'), $l['motivo']);
comprobar('sucursal corta: faltante 17', $r['resumen']['faltante'] === 17, (string) $r['resumen']['faltante']);

// EL CASO QUE MAS DESCONCIERTA: hay 1 pieza y no se mueve ninguna.
$r = repartir([fila()], ['50:1' => carril(0, 20)], enSucursal([PARA => [['A1', '2027-03-01', 1]]]));
$l = $r['lineas'][0];
comprobar('una sola pieza: sin existencia', $l['estado'] === 'sin_existencia_sucursal', $l['estado']);
comprobar('una sola pieza: no traspasa nada', $l['traspasar'] === 0, (string) $l['traspasar']);
comprobar('una sola pieza: lo explica', str_contains($l['motivo'], '1 pieza(s)'), $l['motivo']);
comprobar('una sola pieza: cuenta como sin stock', $r['resumen']['sin_stock'] === 1);

// Nada en la sucursal.
$r = repartir([fila()], ['50:1' => carril(0, 20)], enSucursal([]));
$l = $r['lineas'][0];
comprobar('sucursal vacia: sin existencia', $l['estado'] === 'sin_existencia_sucursal', $l['estado']);
comprobar('sucursal vacia: disponible 0', $l['disponible_sucursal'] === 0, (string) $l['disponible_sucursal']);
comprobar('sucursal vacia: faltante = el hueco', $r['resumen']['faltante'] === 20, (string) $r['resumen']['faltante']);

// =====================================================================
// El carril lleno: la sucursal tiene, pero no hay donde ponerlo.
// =====================================================================
$r = repartir([fila()], ['50:1' => carril(20, 20)], enSucursal([PARA => [['A1', '2027-03-01', 50]]]));
$l = $r['lineas'][0];
comprobar('carril lleno: estado lleno', $l['estado'] === 'lleno', $l['estado']);
comprobar('carril lleno: no traspasa', $l['traspasar'] === 0, (string) $l['traspasar']);
comprobar('carril lleno: no gasta stock', $r['resumen']['faltante'] === 0, (string) $r['resumen']['faltante']);

// =====================================================================
// LOTES POR CADUCIDAD: lo que decide que sale primero del carril.
// =====================================================================
$r = repartir(
    [fila()],
    ['50:1' => carril(0, 8)],
    enSucursal([PARA => [['VIEJO', '2027-01-01', 5], ['NUEVO', '2028-01-01', 10]]])
);
$l = $r['lineas'][0];
comprobar('fifo: traspasa las 8 que caben', $l['traspasar'] === 8, (string) $l['traspasar']);
comprobar('fifo: parte en dos lotes', count($l['lotes_sucursal']) === 2, (string) count($l['lotes_sucursal']));
comprobar('fifo: primero el que caduca antes',
    $l['lotes_sucursal'][0]['lote'] === 'VIEJO' && $l['lotes_sucursal'][0]['cantidad'] === 5,
    json_encode($l['lotes_sucursal']));
comprobar('fifo: el resto del siguiente',
    $l['lotes_sucursal'][1]['lote'] === 'NUEVO' && $l['lotes_sucursal'][1]['cantidad'] === 3,
    json_encode($l['lotes_sucursal']));
comprobar('fifo: las piezas suman el traspaso',
    array_sum(array_column($l['lotes_sucursal'], 'cantidad')) === 8);

// =====================================================================
// EL MISMO MEDICAMENTO EN DOS CARRILES: la sucursal es una sola.
// =====================================================================
$r = repartir(
    [fila(['numero_carril' => 1]), fila(['numero_carril' => 2])],
    ['50:1' => carril(0, 8), '50:2' => carril(0, 8)],
    enSucursal([PARA => [['A1', '2027-03-01', 10]]])
);
comprobar('dos carriles: el primero toma 8', $r['lineas'][0]['traspasar'] === 8, (string) $r['lineas'][0]['traspasar']);
comprobar('dos carriles: al segundo le queda 1 (10 - 8 - reserva)',
    $r['lineas'][1]['traspasar'] === 1, (string) $r['lineas'][1]['traspasar']);
comprobar('dos carriles: el segundo ve el stock ya descontado',
    $r['lineas'][1]['disponible_sucursal'] === 2, (string) $r['lineas'][1]['disponible_sucursal']);
comprobar('dos carriles: en total salen 9 de 10', $r['resumen']['piezas'] === 9, (string) $r['resumen']['piezas']);

// Medicamentos distintos no se estorban.
$r = repartir(
    [fila(['numero_carril' => 1]), fila(['numero_carril' => 2, 'codigo_barras' => IBU])],
    ['50:1' => carril(0, 5), '50:2' => carril(0, 5, IBU, 'IBUPROFENO 400MG')],
    enSucursal([PARA => [['A1', '2027-03-01', 50]], IBU => [['B1', '2027-05-01', 50]]])
);
comprobar('dos medicamentos: cada uno toma lo suyo',
    $r['lineas'][0]['traspasar'] === 5 && $r['lineas'][1]['traspasar'] === 5);
comprobar('dos medicamentos: cada uno con su lote',
    $r['lineas'][0]['lotes_sucursal'][0]['lote'] === 'A1'
    && $r['lineas'][1]['lotes_sucursal'][0]['lote'] === 'B1');

// =====================================================================
// DOS CABINAS, DOS SUCURSALES: cada una bebe de su propio inventario.
// Poco comun, pero vendingm.maquinas lo permite por cabina, y con el pool
// repartido solo por medicamento la segunda habria descontado piezas de una
// sucursal que no es la suya.
// =====================================================================
$stockDos = [
    '7:' . PARA => ['total' => 10, 'lotes' => [['lote' => 'DE7', 'caducidad' => '2027-03-01', 'disponibles' => 10]]],
    '9:' . PARA => ['total' => 10, 'lotes' => [['lote' => 'DE9', 'caducidad' => '2027-03-01', 'disponibles' => 10]]],
];
$r = AbastoExcelReparto::repartir(
    [fila(['cabina' => 1, 'numero_carril' => 1]), fila(['cabina' => 2, 'numero_carril' => 101])],
    [1 => 50, 2 => 51],
    ['50:1' => carril(0, 8), '51:101' => carril(0, 8)],
    false, null, '', $stockDos, [50 => 7, 51 => 9]
);
comprobar('dos sucursales: la cabina 1 toma 8', $r['lineas'][0]['traspasar'] === 8, (string) $r['lineas'][0]['traspasar']);
comprobar('dos sucursales: la cabina 2 tambien toma 8, no 1',
    $r['lineas'][1]['traspasar'] === 8, (string) $r['lineas'][1]['traspasar']);
comprobar('dos sucursales: cada una con su lote',
    $r['lineas'][0]['lotes_sucursal'][0]['lote'] === 'DE7'
    && $r['lineas'][1]['lotes_sucursal'][0]['lote'] === 'DE9',
    json_encode([$r['lineas'][0]['lotes_sucursal'], $r['lineas'][1]['lotes_sucursal']]));

// Una cabina sin sucursal vinculada no inventa stock.
$r = AbastoExcelReparto::repartir(
    [fila()], [1 => 50], ['50:1' => carril(0, 8)], false, null, '',
    enSucursal([PARA => [['A1', '2027-03-01', 50]]]), [50 => null]
);
comprobar('sin sucursal vinculada: no traspasa', $r['lineas'][0]['traspasar'] === 0, (string) $r['lineas'][0]['traspasar']);

// =====================================================================
// RENGLONES REPETIDOS DEL MISMO CARRIL: ya no aportan nada.
// En Atizapan son 34 carriles con varios lotes. Sin esta regla, cada
// renglon intentaria llenar el carril otra vez.
// =====================================================================
$r = repartir(
    [fila(['numero_lote' => 'L1']), fila(['numero_lote' => 'L2']), fila(['numero_lote' => 'L3'])],
    ['50:1' => carril(0, 15)],
    enSucursal([PARA => [['A1', '2027-03-01', 50]]])
);
comprobar('repetidos: el primero carga', $r['lineas'][0]['traspasar'] === 15, (string) $r['lineas'][0]['traspasar']);
comprobar('repetidos: el segundo es duplicado', $r['lineas'][1]['estado'] === 'duplicado', $r['lineas'][1]['estado']);
comprobar('repetidos: el tercero tambien', $r['lineas'][2]['estado'] === 'duplicado', $r['lineas'][2]['estado']);
comprobar('repetidos: el duplicado no carga', $r['lineas'][1]['traspasar'] === 0);
comprobar('repetidos: el motivo apunta a la fila original',
    str_contains($r['lineas'][1]['motivo'], 'fila ' . $r['lineas'][0]['fila']), $r['lineas'][1]['motivo']);
comprobar('repetidos: no se cargan 45 piezas', $r['resumen']['piezas'] === 15, (string) $r['resumen']['piezas']);
comprobar('repetidos: se cuentan 2 duplicados', $r['resumen']['duplicados'] === 2, (string) $r['resumen']['duplicados']);
comprobar('repetidos: un solo carril', $r['resumen']['carriles'] === 1, (string) $r['resumen']['carriles']);

// =====================================================================
// CARRIL SIN CALIBRAR: antes el tope era la cantidad del Excel.
// =====================================================================
$r = repartir([fila()], ['50:1' => carril(0, 0)], enSucursal([PARA => [['A1', '2027-03-01', 500]]]));
$l = $r['lineas'][0];
comprobar('sin capacidad: se frena', $l['estado'] === 'sin_capacidad', $l['estado']);
comprobar('sin capacidad: no vacia la sucursal', $l['traspasar'] === 0, (string) $l['traspasar']);

// =====================================================================
// EL VEREDICTO DE RESPALDO DEJA DE ESTORBAR: su columna ya no se lee.
// =====================================================================
$r = AbastoExcelReparto::repartir(
    [fila()], [1 => 50], ['50:1' => carril(10, 15)], false, null, 'Stock Actual',
    enSucursal([PARA => [['A1', '2027-03-01', 20]]]), [50 => SUC]
);
comprobar('respaldo: ya no se marca', $r['resumen']['parece_respaldo'] === false);
comprobar('respaldo: carga igual', $r['lineas'][0]['traspasar'] === 5, (string) $r['lineas'][0]['traspasar']);

// =====================================================================
// Lo que el Excel SI sigue mandando: el carril y que el producto coincida.
// =====================================================================
$r = repartir([fila(['codigo_barras' => IBU])], ['50:1' => carril(0, 10)], enSucursal([IBU => [['B1', '2027-05-01', 50]]]));
comprobar('otro producto: se sigue frenando', $r['lineas'][0]['estado'] === 'otro_producto', $r['lineas'][0]['estado']);

$r = repartir([fila(['numero_carril' => 7])], ['50:1' => carril(0, 10)], enSucursal([PARA => [['A1', '2027-03-01', 50]]]));
comprobar('carril inexistente: se sigue frenando', $r['lineas'][0]['estado'] === 'sin_carril', $r['lineas'][0]['estado']);

$r = repartir([fila(['cabina' => 9])], ['50:1' => carril(0, 10)], enSucursal([PARA => [['A1', '2027-03-01', 50]]]));
comprobar('cabina inexistente: se sigue frenando', $r['lineas'][0]['estado'] === 'cabina_inexistente', $r['lineas'][0]['estado']);

// =====================================================================
// EL MAPEO DE ALMACEN, mirado por el codigo DEL CARRIL.
// El Excel puede venir sin codigo, y la carga se ejecuta con el del carril:
// si ese no tiene UPC, el traspaso no se puede hacer. Antes el renglon sin
// codigo pasaba la vista previa y la carga se detenia a mitad.
// =====================================================================
$r = AbastoExcelReparto::repartir(
    [fila(['codigo_barras' => ''])], [1 => 50], ['50:1' => carril(0, 10)],
    false, [], '', enSucursal([PARA => [['A1', '2027-03-01', 50]]]), [50 => SUC]
);
comprobar('sin UPC del carril: se frena antes de cargar',
    $r['lineas'][0]['estado'] === 'sin_upc', $r['lineas'][0]['estado']);
comprobar('sin UPC del carril: el motivo nombra el codigo del carril',
    str_contains($r['lineas'][0]['motivo'], PARA), $r['lineas'][0]['motivo']);

$r = AbastoExcelReparto::repartir(
    [fila(['codigo_barras' => ''])], [1 => 50], ['50:1' => carril(0, 10)],
    false, [PARA => true], '', enSucursal([PARA => [['A1', '2027-03-01', 50]]]), [50 => SUC]
);
comprobar('con UPC del carril: carga aunque el Excel no traiga codigo',
    $r['lineas'][0]['traspasar'] === 10, $r['lineas'][0]['estado'] . ' / ' . $r['lineas'][0]['motivo']);

// =====================================================================
// tomarFifo y descontar, la pareja que tiene que cuadrar siempre.
// =====================================================================
$lotes = [
    ['lote' => 'A', 'caducidad' => '2027-01-01', 'disponibles' => 3],
    ['lote' => 'B', 'caducidad' => '2027-06-01', 'disponibles' => 4],
];
comprobar('tomarFifo: 0 no toma nada', AbastoSucursalStock::tomarFifo($lotes, 0) === []);
comprobar('tomarFifo: mas de lo que hay toma todo',
    array_sum(array_column(AbastoSucursalStock::tomarFifo($lotes, 99), 'cantidad')) === 7);
comprobar('descontar: 3 agota el primero',
    count(AbastoSucursalStock::descontar($lotes, 3)) === 1
    && AbastoSucursalStock::descontar($lotes, 3)[0]['lote'] === 'B');
comprobar('descontar: 5 deja 2 del segundo',
    AbastoSucursalStock::descontar($lotes, 5)[0]['disponibles'] === 2);
comprobar('descontar: todo deja la lista vacia', AbastoSucursalStock::descontar($lotes, 7) === []);
// La invariante: lo tomado mas lo que queda es siempre lo que habia.
foreach ([0, 1, 3, 4, 7, 20] as $n) {
    $tomado = array_sum(array_column(AbastoSucursalStock::tomarFifo($lotes, $n), 'cantidad'));
    $resto  = array_sum(array_column(AbastoSucursalStock::descontar($lotes, $n), 'disponibles'));
    comprobar('cuadra con ' . $n, $tomado + $resto === 7, $tomado . ' + ' . $resto);
}

echo $fallos === 0 ? "OK: todas las comprobaciones pasaron" . PHP_EOL : "{$fallos} FALLO(S)" . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
