<?php
// tests/Vending/PlanogramaEditorTest.php
// Comprueba las tres reglas del editor de planograma por arrastre.
//
// Sin base de datos: PlanogramaEditor es puro para poder probar justo lo que
// no falla solo. Asignar mal un carril no lanza ningun error -- la cabina
// entrega un medicamento y el inventario cuenta otro, y eso solo se descubre
// contando a mano.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\PlanogramaEditor;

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
const OME  = '7503333333333';

function carril(int $numero, string $codigo, string $nombre, int $stock, int $capacidad = 15): array
{
    return [
        'id_carril'     => 1000 + $numero,
        'numero_carril' => $numero,
        'id_producto'   => crc32($codigo) % 1000,
        'codigo_barras' => $codigo,
        'nombre'        => $nombre,
        'clave'         => 'CLV-' . substr($codigo, -3),
        'stock'         => $stock,
        'capacidad'     => $capacidad,
        'lotes'         => [['numero_lote' => 'L-' . $numero, 'cantidad' => $stock]],
    ];
}

$hoy = [
    '50:1' => carril(1, PARA, 'PARACETAMOL 500MG', 12),
    '50:2' => carril(2, IBU,  'IBUPROFENO 400MG',   0),   // vacio
    '50:3' => carril(3, OME,  'OMEPRAZOL 20MG',     7),
];

$catalogo = [
    PARA => ['nombre' => 'PARACETAMOL 500MG', 'clave' => 'CLV-111', 'id_producto' => 11, 'movibles' => 50],
    IBU  => ['nombre' => 'IBUPROFENO 400MG',  'clave' => 'CLV-222', 'id_producto' => 22, 'movibles' => 50],
    OME  => ['nombre' => 'OMEPRAZOL 20MG',    'clave' => 'CLV-333', 'id_producto' => 33, 'movibles' => 50],
];

// =====================================================================
// REGLA 1: carril vacio -> se carga, sin devolver nada.
// =====================================================================
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:2']], $hoy, $catalogo);
comprobar('regla 1: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('regla 1: un carril cambia', count($r['carriles']) === 1, (string) count($r['carriles']));
comprobar('regla 1: entra el arrastrado', ($r['carriles'][0]['entra']['codigo'] ?? '') === OME);
comprobar('regla 1: sale el que estaba', ($r['carriles'][0]['sale']['codigo'] ?? '') === IBU);
comprobar('regla 1: no devuelve nada', $r['devueltos'] === [], json_encode($r['devueltos']));
// El carril 2 esta vacio y admite 15; la sucursal puede mover 50.
comprobar('regla 1: carga una vez', count($r['cargas']) === 1, (string) count($r['cargas']));
comprobar('regla 1: lo llena hasta su capacidad', ($r['cargas'][0]['piezas'] ?? 0) === 15,
    (string) ($r['cargas'][0]['piezas'] ?? 0));
comprobar('regla 1: la carga sabe su carril', ($r['cargas'][0]['numero_carril'] ?? 0) === 2);

// =====================================================================
// REGLA 2: carril ocupado por otro -> el ocupante vuelve CON SUS PIEZAS.
// =====================================================================
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1']], $hoy, $catalogo);
comprobar('regla 2: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('regla 2: devuelve uno', count($r['devueltos']) === 1, (string) count($r['devueltos']));
comprobar('regla 2: devuelve el que ocupaba', ($r['devueltos'][0]['codigo'] ?? '') === PARA);
comprobar('regla 2: devuelve sus 12 piezas', ($r['devueltos'][0]['piezas'] ?? 0) === 12,
    (string) ($r['devueltos'][0]['piezas'] ?? 0));
comprobar('regla 2: dice de que carril salen', ($r['devueltos'][0]['numero_carril'] ?? 0) === 1);
comprobar('regla 2: el carril queda con el nuevo', ($r['carriles'][0]['entra']['codigo'] ?? '') === IBU);
// El 1 tenia 12 de PARA; se devuelven, el carril queda vacio y entra IBU
// llenandolo: 15, no 3. Las piezas devueltas NO cuentan como hueco ocupado.
comprobar('regla 2: carga el carril entero', ($r['cargas'][0]['piezas'] ?? 0) === 15,
    (string) ($r['cargas'][0]['piezas'] ?? 0));
comprobar('regla 2: carga lo que entro, no lo que salio', ($r['cargas'][0]['codigo'] ?? '') === IBU);

// =====================================================================
// REPOSICION: el carril ya dispensa ese medicamento. No cambia el
// planograma; se le cargan piezas hasta llenarlo.
// =====================================================================
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => PARA, 'carril' => '50:1']], $hoy, $catalogo);
comprobar('reposicion: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('reposicion: no cambia el planograma', $r['carriles'] === [], json_encode($r['carriles']));
comprobar('reposicion: no devuelve nada', $r['devueltos'] === []);
comprobar('reposicion: carga solo el hueco', ($r['cargas'][0]['piezas'] ?? 0) === 3,
    (string) ($r['cargas'][0]['piezas'] ?? 0));

// Carril lleno: la reposicion no mueve nada y lo dice con sus cifras.
$lleno = $hoy;
$lleno['50:1']['stock'] = 15;
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => PARA, 'carril' => '50:1']], $lleno, $catalogo);
comprobar('carril lleno: un error', count($r['errores']) === 1, json_encode($r['errores']));
comprobar('carril lleno: dice que esta lleno',
    str_contains($r['errores'][0]['motivo'] ?? '', 'lleno'), $r['errores'][0]['motivo'] ?? '');
comprobar('carril lleno: no carga nada', $r['cargas'] === []);

// La sucursal sin piezas por mover: tampoco carga, y el motivo es otro.
$sinPz = $catalogo;
$sinPz[PARA]['movibles'] = 0;
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => PARA, 'carril' => '50:1']], $hoy, $sinPz);
comprobar('sin piezas: un error', count($r['errores']) === 1, json_encode($r['errores']));
comprobar('sin piezas: el motivo habla de la sucursal',
    str_contains($r['errores'][0]['motivo'] ?? '', 'sucursal'), $r['errores'][0]['motivo'] ?? '');

// EL POOL: el mismo medicamento a dos carriles no promete dos veces las
// mismas piezas. OME puede mover 10; el 2 esta vacio (15) y el 3 tiene 7
// de 15. El primero se lleva 10 y al segundo no le queda nada.
$pocas = $catalogo;
$pocas[OME]['movibles'] = 10;
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:2'],
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:3'],
], $hoy, $pocas);
comprobar('pool: una sola carga', count($r['cargas']) === 1, json_encode($r['cargas']));
comprobar('pool: se lleva las 10 del primero', ($r['cargas'][0]['piezas'] ?? 0) === 10,
    (string) ($r['cargas'][0]['piezas'] ?? 0));
comprobar('pool: el segundo avisa de que ya se repartieron',
    count($r['errores']) === 1 && str_contains($r['errores'][0]['motivo'] ?? '', 'repartidas'),
    json_encode($r['errores']));

// Dos arrastres al MISMO carril son una sola carga, no dos renglones.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => PARA, 'carril' => '50:1'],
    ['tipo' => 'sucursal', 'codigo' => PARA, 'carril' => '50:1'],
], $hoy, $catalogo);
comprobar('repetido: una sola carga', count($r['cargas']) === 1, json_encode($r['cargas']));
comprobar('repetido: no carga dos veces el hueco', ($r['cargas'][0]['piezas'] ?? 0) === 3,
    (string) ($r['cargas'][0]['piezas'] ?? 0));
comprobar('repetido: el segundo dice que ya esta lleno',
    count($r['errores']) === 1 && str_contains($r['errores'][0]['motivo'] ?? '', 'lleno'),
    json_encode($r['errores']));

// Un intercambio entre carriles NO carga nada de la sucursal.
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3']], $hoy, $catalogo);
comprobar('intercambio: no carga de la sucursal', $r['cargas'] === [], json_encode($r['cargas']));

// Cargar y despues cambiar de idea NO devuelve lo cargado: se cancela. Esas
// piezas siguen en la sucursal, nada se ha aplicado. Devolverlas seria un
// traspaso de ida y una correccion de vuelta por piezas que no se movieron.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1'],   // PARA (12) vuelve, entra IBU y carga 15
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:1'],   // ahora OME: las 15 de IBU se cancelan
], $hoy, $catalogo);
comprobar('cancelar: solo vuelve PARA', count($r['devueltos']) === 1
    && ($r['devueltos'][0]['codigo'] ?? '') === PARA, json_encode($r['devueltos']));
comprobar('cancelar: no se devuelve lo que nunca salio de la sucursal',
    ($r['devueltos'][0]['piezas'] ?? 0) === 12, (string) ($r['devueltos'][0]['piezas'] ?? 0));
comprobar('cancelar: una sola carga, la ultima', count($r['cargas']) === 1
    && ($r['cargas'][0]['codigo'] ?? '') === OME, json_encode($r['cargas']));

// Y lo cancelado vuelve al pool: si solo habia 15 movibles de IBU, el
// siguiente carril se las puede llevar enteras.
$justas = $catalogo;
$justas[IBU]['movibles'] = 15;
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1'],   // se lleva las 15
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:1'],   // y se cancelan
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:2'],   // vuelven a estar libres
], $hoy, $justas);
comprobar('cancelar: lo cancelado vuelve al pool', $r['errores'] === [], json_encode($r['errores']));
$porCod = [];
foreach ($r['cargas'] as $g) { $porCod[$g['codigo']] = $g; }
comprobar('cancelar: el segundo carril se lleva las 15',
    ($porCod[IBU]['piezas'] ?? 0) === 15, json_encode($r['cargas']));

// Lo pendiente de cargar SIGUE a su medicamento si el carril se intercambia
// despues: el aplicador mueve primero los lotes y carga al final, asi que
// la carga tiene que caer donde el medicamento acabo.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1'],   // IBU entra al 1 con 15
    ['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3'],    // y el 1 se intercambia con el 3
], $hoy, $catalogo);
comprobar('pendiente: la carga acaba en el carril 3', count($r['cargas']) === 1
    && ($r['cargas'][0]['numero_carril'] ?? 0) === 3, json_encode($r['cargas']));
comprobar('pendiente: y es la de IBU', ($r['cargas'][0]['codigo'] ?? '') === IBU);

// =====================================================================
// REGLA 3: intercambio entre carriles. Ninguna pieza sale de la maquina.
// =====================================================================
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3']], $hoy, $catalogo);
comprobar('regla 3: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('regla 3: cambian los dos carriles', count($r['carriles']) === 2, (string) count($r['carriles']));
comprobar('regla 3: NO devuelve nada a la sucursal', $r['devueltos'] === [], json_encode($r['devueltos']));
$porNum = [];
foreach ($r['carriles'] as $c) { $porNum[$c['numero_carril']] = $c; }
comprobar('regla 3: el 1 recibe el del 3', ($porNum[1]['entra']['codigo'] ?? '') === OME);
comprobar('regla 3: el 3 recibe el del 1', ($porNum[3]['entra']['codigo'] ?? '') === PARA);
comprobar('regla 3: las piezas del 3 viajan al 1', ($porNum[1]['piezas_viajan'] ?? 0) === 7,
    (string) ($porNum[1]['piezas_viajan'] ?? 0));
comprobar('regla 3: las piezas del 1 viajan al 3', ($porNum[3]['piezas_viajan'] ?? 0) === 12,
    (string) ($porNum[3]['piezas_viajan'] ?? 0));
comprobar('regla 3: cada uno dice de donde viene',
    ($porNum[1]['desde_carril'] ?? 0) === 3 && ($porNum[3]['desde_carril'] ?? 0) === 1);

// Intercambio con un carril vacio: sigue siendo intercambio.
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:2']], $hoy, $catalogo);
foreach ($r['carriles'] as $c) { $porNum[$c['numero_carril']] = $c; }
comprobar('intercambio con vacio: el 2 recibe las 12 piezas',
    ($porNum[2]['piezas_viajan'] ?? -1) === 12, (string) ($porNum[2]['piezas_viajan'] ?? -1));
comprobar('intercambio con vacio: el 1 queda sin piezas',
    ($porNum[1]['piezas_viajan'] ?? -1) === 0, (string) ($porNum[1]['piezas_viajan'] ?? -1));
comprobar('intercambio con vacio: no sale nada de la maquina', $r['devueltos'] === []);

// Dos carriles con el mismo medicamento: intercambiarlos no cambia nada.
$hoyIgual = ['50:1' => carril(1, PARA, 'PARACETAMOL 500MG', 5), '50:2' => carril(2, PARA, 'PARACETAMOL 500MG', 9)];
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:2']], $hoyIgual, $catalogo);
comprobar('mismo medicamento en los dos: se rechaza', count($r['errores']) === 1, json_encode($r['errores']));
comprobar('mismo medicamento en los dos: no cambia nada', $r['carriles'] === []);

// =====================================================================
// VARIOS ARRASTRES SEGUIDOS: el segundo ve lo que hizo el primero.
// =====================================================================
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1'],   // PARA (12 pz) vuelve
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:1'],   // IBU acaba de entrar, 0 pz
], $hoy, $catalogo);
comprobar('encadenado: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('encadenado: un solo carril cambia', count($r['carriles']) === 1, (string) count($r['carriles']));
comprobar('encadenado: queda el ultimo arrastrado', ($r['carriles'][0]['entra']['codigo'] ?? '') === OME);
comprobar('encadenado: sale el original, no el intermedio',
    ($r['carriles'][0]['sale']['codigo'] ?? '') === PARA, $r['carriles'][0]['sale']['codigo'] ?? '');
comprobar('encadenado: solo se devuelven las 12 piezas reales, una vez',
    count($r['devueltos']) === 1 && $r['devueltos'][0]['piezas'] === 12, json_encode($r['devueltos']));

// Volver al punto de partida no deja cambio alguno.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3'],
    ['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3'],
], $hoy, $catalogo);
comprobar('ida y vuelta: no queda ningun cambio', $r['carriles'] === [], json_encode($r['carriles']));

// DEVOLVER Y DESPUES INTERCAMBIAR. El caso que mas facil se cuela: se
// arrastra un medicamento de la sucursal a un carril (sus piezas vuelven) y
// luego ese carril se intercambia con otro. Las piezas devueltas ya no estan
// en la maquina, asi que no pueden viajar a ningun sitio.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => IBU, 'carril' => '50:1'],   // PARA (12 pz) vuelve
    ['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3'],    // y ahora se intercambia
], $hoy, $catalogo);
$porNum = [];
foreach ($r['carriles'] as $c) { $porNum[$c['numero_carril']] = $c; }
comprobar('devolver y luego intercambiar: sin errores', $r['errores'] === [], json_encode($r['errores']));
comprobar('devolver y luego intercambiar: solo vuelven las 12 de PARA',
    count($r['devueltos']) === 1 && $r['devueltos'][0]['piezas'] === 12, json_encode($r['devueltos']));
comprobar('devolver y luego intercambiar: las devueltas NO viajan al 3',
    ($porNum[3]['piezas_viajan'] ?? -1) === 0, (string) ($porNum[3]['piezas_viajan'] ?? -1));
comprobar('devolver y luego intercambiar: el 3 acaba con el IBUPROFENO que entro al 1',
    ($porNum[3]['entra']['codigo'] ?? '') === IBU, $porNum[3]['entra']['codigo'] ?? '');
comprobar('devolver y luego intercambiar: las del 3 si llegan al 1',
    ($porNum[1]['piezas_viajan'] ?? -1) === 7, (string) ($porNum[1]['piezas_viajan'] ?? -1));
comprobar('devolver y luego intercambiar: el 1 acaba con OMEPRAZOL del 3',
    ($porNum[1]['entra']['codigo'] ?? '') === OME, $porNum[1]['entra']['codigo'] ?? '');
comprobar('devolver y luego intercambiar: cada uno dice de donde viene',
    ($porNum[1]['desde_llave'] ?? '') === '50:3' && ($porNum[3]['desde_llave'] ?? '') === '50:1',
    json_encode([$porNum[1]['desde_llave'] ?? null, $porNum[3]['desde_llave'] ?? null]));

// La llave de origen viaja junto al numero: el aplicador busca por llave,
// que distingue cabinas aunque el numero se repitiera.
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3']], $hoy, $catalogo);
foreach ($r['carriles'] as $c) {
    comprobar('cada cambio lleva su llave de origen', $c['desde_llave'] !== null, json_encode($c));
}
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:2']], $hoy, $catalogo);
comprobar('la asignacion desde sucursal no viene de ningun carril',
    $r['carriles'][0]['desde_llave'] === null && $r['carriles'][0]['desde_carril'] === null);

// =====================================================================
// Lo que no se puede hacer.
// =====================================================================
$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:99']], $hoy, $catalogo);
comprobar('carril inexistente: se rechaza', count($r['errores']) === 1);
comprobar('carril inexistente: dice que se calibra antes',
    str_contains($r['errores'][0]['motivo'], 'calibra'), $r['errores'][0]['motivo']);

$r = PlanogramaEditor::derivar([['tipo' => 'sucursal', 'codigo' => '0000', 'carril' => '50:2']], $hoy, $catalogo);
comprobar('medicamento fuera del listado: se rechaza', count($r['errores']) === 1);

$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:1']], $hoy, $catalogo);
comprobar('mismo carril: se rechaza', count($r['errores']) === 1, json_encode($r['errores']));

$r = PlanogramaEditor::derivar([['tipo' => 'loquesea']], $hoy, $catalogo);
comprobar('tipo desconocido: se rechaza', count($r['errores']) === 1);

// Un movimiento malo no tumba los buenos.
$r = PlanogramaEditor::derivar([
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:99'],   // malo
    ['tipo' => 'sucursal', 'codigo' => OME, 'carril' => '50:2'],    // bueno
], $hoy, $catalogo);
comprobar('uno malo: el bueno sigue valiendo',
    count($r['errores']) === 1 && count($r['carriles']) === 1, json_encode([$r['errores'], $r['carriles']]));

// =====================================================================
// AVISOS: un intercambio puede dejar un carril por encima de su capacidad.
// =====================================================================
$hoyDesigual = [
    '50:1' => carril(1, PARA, 'PARACETAMOL 500MG', 20, 20),
    '50:2' => carril(2, IBU,  'IBUPROFENO 400MG',   2, 10),
];
$r = PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:2']], $hoyDesigual, $catalogo);
$av = PlanogramaEditor::avisos($r['carriles'], $hoyDesigual);
comprobar('aviso: se detecta el desborde', count($av) === 1, json_encode($av));
comprobar('aviso: nombra el carril y las cifras',
    str_contains($av[0], '20 pieza(s)') && str_contains($av[0], '10'), $av[0] ?? '');
comprobar('aviso: no impide el cambio', count($r['carriles']) === 2);

$av = PlanogramaEditor::avisos(
    PlanogramaEditor::derivar([['tipo' => 'carril', 'desde' => '50:1', 'hacia' => '50:3']], $hoy, $catalogo)['carriles'],
    $hoy
);
comprobar('aviso: cuando cabe, no avisa', $av === [], json_encode($av));

// =====================================================================
// Nada de esto toca el estado original.
// =====================================================================
comprobar('el estado de partida no se modifica',
    $hoy['50:1']['codigo_barras'] === PARA && $hoy['50:1']['stock'] === 12);

echo $fallos === 0 ? "OK: todas las comprobaciones pasaron" . PHP_EOL : "{$fallos} FALLO(S)" . PHP_EOL;
exit($fallos === 0 ? 0 : 1);
