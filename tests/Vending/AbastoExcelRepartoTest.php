<?php
// tests/Vending/AbastoExcelRepartoTest.php
// Comprueba la cuenta del resurtido por Excel de "Abasto por maquina":
// cuanto de cada renglon cabe de verdad en el carril y cuanto sobra.
//
// Sin Excel ni base de datos: AbastoExcelReparto es pura a proposito, para
// que esta aritmetica se pueda probar. Equivocarse aqui infla existencias
// (si se carga de mas) o las pierde en silencio (si se carga de menos),
// que es justo lo que nadie quiere al surtir sin vaciar la maquina.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\AbastoExcelReparto;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

/** Un renglon de Excel ya normalizado por ExcelPlanimetriaReader. */
function fila(array $campos = []): array
{
    return $campos + [
        'cabina'           => 1,
        'numero_carril'    => 1,
        'ubicacion_carril' => '001',
        'codigo_barras'    => '7501111111111',
        'nombre'           => 'PARACETAMOL 500MG',
        'numero_lote'      => 'L-100',
        'fecha_caducidad'  => '2027-06-01',
        'cantidad'         => 10,
    ];
}

/** Un carril como lo tiene la maquina hoy. */
function carril(int $stock, int $capacidad, string $codigo = '7501111111111', string $nombre = 'PARACETAMOL 500MG'): array
{
    return ['stock' => $stock, 'capacidad' => $capacidad, 'codigo_barras' => $codigo, 'nombre' => $nombre];
}

$porCabina = [1 => 50, 2 => 51, 3 => 52];

// --- El caso de todos los dias: el carril tiene hueco de sobra.
$r = AbastoExcelReparto::repartir([fila()], $porCabina, ['50:1' => carril(2, 20)]);
$l = $r['lineas'][0];
comprobar('cabe todo: estado', $l['estado'] === 'ok', $l['estado']);
comprobar('cabe todo: carga 10', $l['cargar'] === 10, (string) $l['cargar']);
comprobar('cabe todo: no sobra', $l['sobra'] === 0, (string) $l['sobra']);
comprobar('cabe todo: queda 12', $l['queda'] === 12, (string) $l['queda']);
comprobar('cabe todo: resumen piezas', $r['resumen']['piezas'] === 10, (string) $r['resumen']['piezas']);
comprobar('cabe todo: sin problemas', $r['resumen']['con_problema'] === 0, (string) $r['resumen']['con_problema']);

// --- Cabe solo una parte: lo que no entra se reporta, no se inventa.
$r = AbastoExcelReparto::repartir([fila()], $porCabina, ['50:1' => carril(15, 20)]);
$l = $r['lineas'][0];
comprobar('cabe parte: estado', $l['estado'] === 'parcial', $l['estado']);
comprobar('cabe parte: carga 5', $l['cargar'] === 5, (string) $l['cargar']);
comprobar('cabe parte: sobran 5', $l['sobra'] === 5, (string) $l['sobra']);
comprobar('cabe parte: queda lleno', $l['queda'] === 20, (string) $l['queda']);
comprobar('cabe parte: resumen sobran', $r['resumen']['sobran'] === 5, (string) $r['resumen']['sobran']);

// --- Carril lleno: ni una pieza, y cuenta como problema para que se vea.
$r = AbastoExcelReparto::repartir([fila()], $porCabina, ['50:1' => carril(20, 20)]);
$l = $r['lineas'][0];
comprobar('lleno: estado', $l['estado'] === 'lleno', $l['estado']);
comprobar('lleno: no carga', $l['cargar'] === 0, (string) $l['cargar']);
comprobar('lleno: sobran las 10', $l['sobra'] === 10, (string) $l['sobra']);
comprobar('lleno: cuenta como problema', $r['resumen']['con_problema'] === 1, (string) $r['resumen']['con_problema']);
comprobar('lleno: no suma carriles', $r['resumen']['carriles'] === 0, (string) $r['resumen']['carriles']);

// --- Carril por encima de su capacidad (pasa tras recalibrar): no resta.
$r = AbastoExcelReparto::repartir([fila()], $porCabina, ['50:1' => carril(25, 20)]);
comprobar('sobrepasado: no carga', $r['lineas'][0]['cargar'] === 0, (string) $r['lineas'][0]['cargar']);
comprobar('sobrepasado: no da negativo', $r['lineas'][0]['sobra'] === 10, (string) $r['lineas'][0]['sobra']);

// --- EL CASO QUE MOTIVA ESTA CLASE: dos lotes al mismo carril.
// El hueco se reparte entre los dos renglones, no se cuenta dos veces.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'L-1', 'cantidad' => 10]), fila(['numero_lote' => 'L-2', 'cantidad' => 10])],
    $porCabina,
    ['50:1' => carril(8, 20)]   // 12 libres entre los dos renglones
);
comprobar('dos lotes: el primero toma 10', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);
comprobar('dos lotes: al segundo le quedan 2', $r['lineas'][1]['cargar'] === 2, (string) $r['lineas'][1]['cargar']);
comprobar('dos lotes: sobran 8 del segundo', $r['lineas'][1]['sobra'] === 8, (string) $r['lineas'][1]['sobra']);
comprobar('dos lotes: total = hueco', $r['resumen']['piezas'] === 12, (string) $r['resumen']['piezas']);
comprobar('dos lotes: un solo carril', $r['resumen']['carriles'] === 1, (string) $r['resumen']['carriles']);

// --- Tres lotes sobre un carril que solo admite el primero.
$r = AbastoExcelReparto::repartir(
    [fila(['cantidad' => 5]), fila(['cantidad' => 5]), fila(['cantidad' => 5])],
    $porCabina,
    ['50:1' => carril(15, 20)]
);
comprobar('tres lotes: 5 + 0 + 0', $r['resumen']['piezas'] === 5, (string) $r['resumen']['piezas']);
comprobar('tres lotes: el segundo ya no entra', $r['lineas'][1]['estado'] === 'lleno', $r['lineas'][1]['estado']);
comprobar('tres lotes: el tercero tampoco', $r['lineas'][2]['estado'] === 'lleno', $r['lineas'][2]['estado']);

// --- Carriles distintos no se estorban entre si.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_carril' => 1]), fila(['numero_carril' => 2])],
    $porCabina,
    ['50:1' => carril(0, 20), '50:2' => carril(0, 20)]
);
comprobar('dos carriles: cada uno sus 10', $r['resumen']['piezas'] === 20, (string) $r['resumen']['piezas']);
comprobar('dos carriles: cuenta dos', $r['resumen']['carriles'] === 2, (string) $r['resumen']['carriles']);

// --- N cabinas: la 3 va a su maquina, no a la principal ni al vacio.
$r = AbastoExcelReparto::repartir(
    [fila(['cabina' => 3, 'numero_carril' => 7])],
    $porCabina,
    ['52:7' => carril(0, 15)]
);
comprobar('cabina 3: resuelve maquina', $r['lineas'][0]['id_maquina'] === 52, var_export($r['lineas'][0]['id_maquina'], true));
comprobar('cabina 3: carga', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);

// --- Cabina que esta unidad no tiene: se avisa, no se carga a ciegas.
$r = AbastoExcelReparto::repartir([fila(['cabina' => 4])], $porCabina, ['50:1' => carril(0, 20)]);
comprobar('cabina 4: avisa', $r['lineas'][0]['estado'] === 'cabina_inexistente', $r['lineas'][0]['estado']);
comprobar('cabina 4: no carga', $r['resumen']['piezas'] === 0, (string) $r['resumen']['piezas']);

// --- Capacidad sin calibrar (0): se acepta lo que traiga el Excel, que es
// lo que hara LoteRegistrador al fijar la capacidad con lo que entra.
$r = AbastoExcelReparto::repartir([fila(['cantidad' => 7])], $porCabina, ['50:1' => carril(0, 0)]);
comprobar('sin calibrar: carga las 7', $r['lineas'][0]['cargar'] === 7, (string) $r['lineas'][0]['cargar']);
comprobar('sin calibrar: no sobra', $r['lineas'][0]['sobra'] === 0, (string) $r['lineas'][0]['sobra']);

// --- Renglones que no se pueden usar. Ninguno debe cargar nada.
$malos = [
    ['sin_carril',    fila(['numero_carril' => null])],
    ['sin_carril',    fila(['numero_carril' => 0])],
    ['sin_carril',    fila(['numero_carril' => 99])],          // la maquina no lo tiene
    ['sin_cantidad',  fila(['cantidad' => 0])],
    ['sin_cantidad',  fila(['cantidad' => -3])],
    ['sin_lote',      fila(['numero_lote' => ''])],
    ['sin_lote',      fila(['numero_lote' => '   '])],
    ['sin_caducidad', fila(['fecha_caducidad' => ''])],
    ['sin_caducidad', fila(['fecha_caducidad' => '06/2027'])],
    ['sin_caducidad', fila(['fecha_caducidad' => '2027-06'])],
];
foreach ($malos as [$esperado, $f]) {
    $r = AbastoExcelReparto::repartir([$f], $porCabina, ['50:1' => carril(0, 20)]);
    comprobar("descarte {$esperado}", $r['lineas'][0]['estado'] === $esperado, $r['lineas'][0]['estado']);
    comprobar("descarte {$esperado} no carga", $r['resumen']['piezas'] === 0, (string) $r['resumen']['piezas']);
}

// --- Otro producto en el carril: el resurtido no cambia planograma.
$r = AbastoExcelReparto::repartir(
    [fila(['codigo_barras' => '7502222222222'])],
    $porCabina,
    ['50:1' => carril(5, 20, '7501111111111', 'PARACETAMOL 500MG')]
);
comprobar('otro producto: avisa', $r['lineas'][0]['estado'] === 'otro_producto', $r['lineas'][0]['estado']);
comprobar('otro producto: no carga', $r['resumen']['piezas'] === 0, (string) $r['resumen']['piezas']);
comprobar('otro producto: nombra el que hay', str_contains($r['lineas'][0]['motivo'], 'PARACETAMOL'), $r['lineas'][0]['motivo']);

// --- La carga se ejecuta con el codigo del CARRIL, no con el del Excel.
$r = AbastoExcelReparto::repartir([fila(['codigo_barras' => ''])], $porCabina,
    ['50:1' => carril(0, 20, '7509999999999', 'IBUPROFENO 400MG')]);
comprobar('codigo: sale el del carril', $r['lineas'][0]['codigo_carril'] === '7509999999999',
    var_export($r['lineas'][0]['codigo_carril'], true));
comprobar('codigo: descartada no lo trae',
    AbastoExcelReparto::repartir([fila(['numero_lote' => ''])], $porCabina, ['50:1' => carril(0, 20)])['lineas'][0]['codigo_carril'] === null,
    'una linea descartada traia codigo_carril');

// --- Excel sin codigo de barras: se acepta, el carril manda.
$r = AbastoExcelReparto::repartir([fila(['codigo_barras' => ''])], $porCabina, ['50:1' => carril(0, 20)]);
comprobar('sin codigo: carga igual', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);

// --- El numero de fila apunta al renglon real del Excel (hay encabezado).
$r = AbastoExcelReparto::repartir([fila(), fila()], $porCabina, ['50:1' => carril(0, 40)]);
comprobar('fila 1 es la 2 del Excel', $r['lineas'][0]['fila'] === 2, (string) $r['lineas'][0]['fila']);
comprobar('fila 2 es la 3 del Excel', $r['lineas'][1]['fila'] === 3, (string) $r['lineas'][1]['fila']);

// --- Un renglon bueno y uno malo: el malo no arrastra al bueno.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => '']), fila(['numero_carril' => 2])],
    $porCabina,
    ['50:1' => carril(0, 20), '50:2' => carril(0, 20)]
);
comprobar('mezcla: el bueno carga', $r['resumen']['piezas'] === 10, (string) $r['resumen']['piezas']);
comprobar('mezcla: un problema', $r['resumen']['con_problema'] === 1, (string) $r['resumen']['con_problema']);
comprobar('mezcla: dos renglones', $r['resumen']['filas'] === 2, (string) $r['resumen']['filas']);

// --- Excel vacio: no truena.
$r = AbastoExcelReparto::repartir([], $porCabina, []);
comprobar('vacio: sin lineas', $r['lineas'] === [], 'habia lineas');
comprobar('vacio: resumen en cero', $r['resumen']['piezas'] === 0, (string) $r['resumen']['piezas']);

// --- Lo cargado nunca pasa de lo que cabia: invariante sobre todo el lote.
$r = AbastoExcelReparto::repartir(
    [fila(['cantidad' => 100]), fila(['cantidad' => 100]), fila(['numero_carril' => 2, 'cantidad' => 100])],
    $porCabina,
    ['50:1' => carril(3, 20), '50:2' => carril(19, 20)]
);
comprobar('invariante: carril 1 recibe 17', $r['lineas'][0]['cargar'] + $r['lineas'][1]['cargar'] === 17,
    (string) ($r['lineas'][0]['cargar'] + $r['lineas'][1]['cargar']));
comprobar('invariante: carril 2 recibe 1', $r['lineas'][2]['cargar'] === 1, (string) $r['lineas'][2]['cargar']);
comprobar('invariante: ningun carril se pasa',
    $r['lineas'][0]['queda'] <= 20 && $r['lineas'][1]['queda'] <= 20 && $r['lineas'][2]['queda'] <= 20,
    'algun carril quedo por encima de su capacidad');

// ===================================================================
// LOTES REPETIDOS: el carril ya tiene ese lote con esa caducidad.
// Medido con un respaldo real (Tepeapulco, 21/12/2026): cargarlo habria
// sumado 330 piezas que ya estaban dentro, sin que nada lo objetara.
// Por defecto esos renglones NO se cargan; con la casilla, si.
// ===================================================================

/** Un carril con lotes vivos dentro. */
function carrilConLotes(int $stock, int $capacidad, array $lotes): array
{
    return carril($stock, $capacidad) + ['lotes' => $lotes];
}

$loteAG = ['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 12];

// --- EL CASO QUE MANDA: a la sucursal le dejan 50 piezas de un lote y en el
// carril caben 15. Se cargan las que quepan y el resto se queda alli para las
// vueltas siguientes, TODAS con el mismo lote. Si repetir lote apartara el
// renglon, la segunda vuelta seria imposible -- y es la razon de ser de esta
// pantalla. Por defecto, entonces, el lote repetido CARGA.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01'])],
    $porCabina,
    ['50:1' => carrilConLotes(12, 30, [$loteAG])]
);
$l = $r['lineas'][0];
comprobar('repetido: por defecto carga', $l['cargar'] === 10, (string) $l['cargar']);
comprobar('repetido: estado normal', $l['estado'] === 'ok', $l['estado']);
comprobar('repetido: marcado igual', $l['repetido'] === true, var_export($l['repetido'], true));
comprobar('repetido: lo cuenta', $r['resumen']['repetidos'] === 1, (string) $r['resumen']['repetidos']);
comprobar('repetido: suma sus piezas', $r['resumen']['piezas'] === 10, (string) $r['resumen']['piezas']);

// La segunda vuelta del mismo lote, con el carril ya a la mitad: tiene que
// entrar lo que quepa, sin que nada lo estorbe.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 35])],
    $porCabina,
    ['50:1' => carrilConLotes(3, 15, [['numero_lote' => 'AG25002',
                                       'fecha_caducidad' => '2027-06-01', 'cantidad' => 3]])]
);
$l = $r['lineas'][0];
comprobar('segunda vuelta: entra lo que cabe', $l['cargar'] === 12, (string) $l['cargar']);
comprobar('segunda vuelta: el resto regresa', $l['sobra'] === 23, (string) $l['sobra']);
comprobar('segunda vuelta: el carril queda lleno', $l['queda'] === 15, (string) $l['queda']);

// --- Con la casilla marcada se aparta, que es para lo que esta.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01'])],
    $porCabina,
    ['50:1' => carrilConLotes(12, 30, [$loteAG])],
    true
);
$l = $r['lineas'][0];
comprobar('repetido apartado: no carga', $l['cargar'] === 0, (string) $l['cargar']);
comprobar('repetido apartado: estado', $l['estado'] === 'repetido', $l['estado']);
comprobar('repetido apartado: nombra el lote', str_contains($l['motivo'], 'AG25002'), $l['motivo']);
comprobar('repetido apartado: se sigue contando', $r['resumen']['repetidos'] === 1, (string) $r['resumen']['repetidos']);

// --- Mismo numero de lote pero OTRA caducidad: no es el mismo lote.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2028-01-01'])],
    $porCabina,
    ['50:1' => carrilConLotes(12, 30, [$loteAG])]
);
comprobar('otra caducidad: no es repetido', $r['lineas'][0]['repetido'] === false, 'lo marco');
comprobar('otra caducidad: carga', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);

// --- Otro numero de lote, misma caducidad: tampoco.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'XX999', 'fecha_caducidad' => '2027-06-01'])],
    $porCabina,
    ['50:1' => carrilConLotes(12, 30, [$loteAG])]
);
comprobar('otro lote: no es repetido', $r['lineas'][0]['repetido'] === false, 'lo marco');

// --- Mayusculas y espacios no deberian decidir esto.
foreach (['ag25002', '  AG25002  ', 'Ag25002'] as $variante) {
    $r = AbastoExcelReparto::repartir(
        [fila(['numero_lote' => $variante, 'fecha_caducidad' => '2027-06-01'])],
        $porCabina,
        ['50:1' => carrilConLotes(12, 30, [$loteAG])]
    );
    comprobar("repetido pese a '{$variante}'", $r['lineas'][0]['repetido'] === true, 'no lo marco');
}

// --- Lote agotado en el carril: es historia, no estorba una entrada nueva.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01'])],
    $porCabina,
    ['50:1' => carrilConLotes(0, 30, [['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 0]])]
);
comprobar('lote agotado: no es repetido', $r['lineas'][0]['repetido'] === false, 'lo marco');
comprobar('lote agotado: carga', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);

// --- Repetido y nuevo sobre el mismo carril: los dos cargan y SE REPARTEN el
// hueco. Con 18 libres y 10+10 pedidos, el segundo entra con 8.
$dosLotes = [
    fila(['numero_lote' => 'AG25002', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 10]),
    fila(['numero_lote' => 'NUEVO-1', 'fecha_caducidad' => '2028-03-01', 'cantidad' => 10]),
];
$r = AbastoExcelReparto::repartir(
    $dosLotes, $porCabina, ['50:1' => carrilConLotes(12, 30, [$loteAG])]   // 18 libres
);
comprobar('hueco: el repetido entra', $r['lineas'][0]['cargar'] === 10, (string) $r['lineas'][0]['cargar']);
comprobar('hueco: el nuevo entra con lo que queda', $r['lineas'][1]['cargar'] === 8, (string) $r['lineas'][1]['cargar']);
comprobar('hueco: total 18', $r['resumen']['piezas'] === 18, (string) $r['resumen']['piezas']);
comprobar('hueco: un solo carril', $r['resumen']['carriles'] === 1, (string) $r['resumen']['carriles']);

// Y apartando el repetido, el nuevo entra entero: el apartado no gasta hueco.
$r = AbastoExcelReparto::repartir(
    $dosLotes, $porCabina, ['50:1' => carrilConLotes(12, 30, [$loteAG])], true
);
comprobar('apartado no gasta hueco', $r['lineas'][1]['cargar'] === 10, (string) $r['lineas'][1]['cargar']);
comprobar('apartado: total 10', $r['resumen']['piezas'] === 10, (string) $r['resumen']['piezas']);

// --- Carril sin lotes conocidos: nada se marca como repetido.
$r = AbastoExcelReparto::repartir([fila()], $porCabina, ['50:1' => carril(5, 30)]);
comprobar('sin lotes: no es repetido', $r['lineas'][0]['repetido'] === false, 'lo marco');

// --- Un renglon descartado antes (sin lote) no se marca como repetido.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_lote' => ''])],
    $porCabina,
    ['50:1' => carrilConLotes(12, 30, [$loteAG])]
);
comprobar('sin lote: estado sin_lote', $r['lineas'][0]['estado'] === 'sin_lote', $r['lineas'][0]['estado']);
comprobar('sin lote: no marcado como repetido', $r['lineas'][0]['repetido'] === false, 'lo marco');

// --- Todos los renglones repiten lo que hay: se cuenta y se avisa, pero el
// hueco que quede se llena igual. Aqui los dos carriles tienen sitio (12 de 15
// y 5 de 15). El primero pide 12 y solo caben 3; el segundo pide 5 y caben
// 10, asi que entran sus 5. Total 8.
$respaldoCompleto = AbastoExcelReparto::repartir(
    [
        fila(['numero_carril' => 1, 'numero_lote' => 'A1', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 12]),
        fila(['numero_carril' => 2, 'numero_lote' => 'B1', 'fecha_caducidad' => '2027-07-01', 'cantidad' => 5]),
    ],
    $porCabina,
    [
        '50:1' => carrilConLotes(12, 15, [['numero_lote' => 'A1', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 12]]),
        '50:2' => carrilConLotes(5, 15, [['numero_lote' => 'B1', 'fecha_caducidad' => '2027-07-01', 'cantidad' => 5]]),
    ]
);
$r = $respaldoCompleto;
comprobar('repite todo: los dos repetidos', $r['resumen']['repetidos'] === 2, (string) $r['resumen']['repetidos']);
comprobar('repite todo: aun asi llena el hueco', $r['resumen']['piezas'] === 8, (string) $r['resumen']['piezas']);
comprobar('repite todo: y el primero sobra 9', $r['lineas'][0]['sobra'] === 9, (string) $r['lineas'][0]['sobra']);


// ---------------------------------------------------------------------------
// Mapeo al catalogo de almacen (UPC).
//
// Cargar un carril es un traspaso real, y el traspaso necesita el id_UPC de
// cat_ProductosAlmacenMaster -- otro catalogo, distinto de vendingm.productos.
// Un codigo puede estar impecable en el catalogo de la vending y no tener
// mapeo de almacen: entonces LoteRegistrador no lo traspasa, resurtir_vendingm
// lanza, y el bucle de la pantalla se detiene en ese lote. Comprobarlo en la
// vista previa es la diferencia entre saberlo antes de empezar o en el lote 40.

$dosCodigos = [
    fila(['numero_carril' => 1, 'codigo_barras' => 'AAA', 'cantidad' => 5]),
    fila(['numero_carril' => 2, 'codigo_barras' => 'BBB', 'cantidad' => 5]),
];
$dosCarriles = [
    '50:1' => carril(0, 20, 'AAA', 'PARACETAMOL'),
    '50:2' => carril(0, 20, 'BBB', 'IBUPROFENO'),
];

// Sin mapa (null) no se comprueba: es lo que hace la clase pura por si sola, y
// lo que mantiene en pie a quien la llame sin la consulta de almacen.
$r = AbastoExcelReparto::repartir($dosCodigos, $porCabina, $dosCarriles, false, null);
comprobar('sin mapa de UPC no se filtra nada', $r['resumen']['carriles'] === 2,
    'carriles=' . $r['resumen']['carriles']);

// Con mapa, solo pasa lo mapeado.
$r = AbastoExcelReparto::repartir($dosCodigos, $porCabina, $dosCarriles, false, ['AAA' => true]);
comprobar('con mapa: solo carga el mapeado', $r['resumen']['carriles'] === 1,
    'carriles=' . $r['resumen']['carriles']);
comprobar('con mapa: el mapeado va completo', $r['lineas'][0]['cargar'] === 5,
    'cargar=' . $r['lineas'][0]['cargar']);
comprobar('con mapa: el otro no carga', $r['lineas'][1]['cargar'] === 0,
    'cargar=' . $r['lineas'][1]['cargar']);
comprobar('con mapa: y dice por que', $r['lineas'][1]['estado'] === 'sin_upc',
    'estado=' . $r['lineas'][1]['estado']);
comprobar('el motivo nombra el codigo', str_contains($r['lineas'][1]['motivo'], 'BBB'));
comprobar('el motivo nombra el catalogo', str_contains($r['lineas'][1]['motivo'], 'almacen'));

// Mapa vacio: nada se puede traspasar.
$r = AbastoExcelReparto::repartir($dosCodigos, $porCabina, $dosCarriles, false, []);
comprobar('mapa vacio: no carga ninguna pieza', $r['resumen']['piezas'] === 0,
    'piezas=' . $r['resumen']['piezas']);
comprobar('mapa vacio: los dos con problema', $r['resumen']['con_problema'] === 2,
    'con_problema=' . $r['resumen']['con_problema']);

// Un renglon sin UPC NO consume hueco: si manana se da de alta el codigo y se
// vuelve a subir el archivo, el carril debe tener su espacio intacto.
$dosAlMismo = [
    fila(['numero_carril' => 1, 'codigo_barras' => 'AAA', 'numero_lote' => 'L1', 'cantidad' => 5]),
    fila(['numero_carril' => 1, 'codigo_barras' => 'AAA', 'numero_lote' => 'L2', 'cantidad' => 5]),
];
$r = AbastoExcelReparto::repartir($dosAlMismo, $porCabina, ['50:1' => carril(0, 8, 'AAA')], false, []);
comprobar('sin UPC no gasta hueco (1)', $r['lineas'][0]['cargar'] === 0);
comprobar('sin UPC no gasta hueco (2)', $r['lineas'][1]['cargar'] === 0);

// Y con el mapa puesto, ese mismo par entra repartiendose el hueco de 8.
$r = AbastoExcelReparto::repartir($dosAlMismo, $porCabina, ['50:1' => carril(0, 8, 'AAA')], false, ['AAA' => true]);
comprobar('con UPC el par se reparte el hueco',
    $r['lineas'][0]['cargar'] === 5 && $r['lineas'][1]['cargar'] === 3,
    $r['lineas'][0]['cargar'] . '+' . $r['lineas'][1]['cargar']);

// El orden importa: un renglon ya descartado por otra razon conserva SU motivo,
// no el del UPC. Decirle "falta el UPC" a quien dejo la cantidad en blanco lo
// manda a arreglar el catalogo de almacen en vez del Excel.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_carril' => 1, 'codigo_barras' => 'AAA', 'cantidad' => 0])],
    $porCabina, ['50:1' => carril(0, 20, 'AAA')], false, []
);
comprobar('el motivo mas util gana', $r['lineas'][0]['estado'] === 'sin_cantidad',
    'estado=' . $r['lineas'][0]['estado']);

// Y un carril que cambia de medicamento tambien conserva el suyo: el UPC del
// codigo nuevo se comprueba, pero lo que hay que arreglar primero es otro.
$r = AbastoExcelReparto::repartir(
    [fila(['numero_carril' => 1, 'codigo_barras' => 'ZZZ'])],
    $porCabina, ['50:1' => carril(0, 20, 'AAA')], false, []
);
comprobar('otro_producto gana al UPC', $r['lineas'][0]['estado'] === 'otro_producto',
    'estado=' . $r['lineas'][0]['estado']);

// ---------------------------------------------------------------------------
// VEREDICTO SOBRE EL ARCHIVO ENTERO: respaldo viejo.
//
// La regla por renglon aparta los lotes que siguen dentro. No ve el caso peor:
// un respaldo tomado hace dias. Lo que se vendio desde entonces ya no coincide
// con nada y entra como entrega nueva -- piezas despachadas volviendo al
// inventario. Ningun renglon lo delata; el conjunto si.

/** Un carril con sus lotes vivos. */
function carrilCon(int $stock, int $capacidad, array $lotes, string $codigo = 'AAA'): array
{
    return ['id_carril' => 1, 'id_producto' => 7, 'stock' => $stock, 'capacidad' => $capacidad,
            'codigo_barras' => $codigo, 'nombre' => 'JARABE', 'lotes' => $lotes];
}

// Un respaldo de 20 carriles del que se vendieron 4 lotes enteros.
$respaldo = [];
$maquina  = [];
for ($i = 1; $i <= 20; $i++) {
    $respaldo[] = fila(['numero_carril' => $i, 'codigo_barras' => 'AAA',
                        'numero_lote' => 'L' . $i, 'fecha_caducidad' => '2027-06-01', 'cantidad' => 3]);
    // Los carriles 1 a 4 ya vendieron su lote: sigue en la tabla, pero en cero.
    $vivo = $i <= 4 ? 0 : 3;
    $maquina['50:' . $i] = carrilCon($vivo, 10,
        [['numero_lote' => 'L' . $i, 'fecha_caducidad' => '2027-06-01', 'cantidad' => $vivo]]);
}

$r = AbastoExcelReparto::repartir($respaldo, $porCabina, $maquina, false, null);
comprobar('respaldo: el archivo se juzga respaldo', $r['resumen']['parece_respaldo'] === true);
comprobar('respaldo: cuenta las coincidencias', $r['resumen']['coincidencias'] === 16,
    'coincidencias=' . $r['resumen']['coincidencias']);
comprobar('respaldo: y los evaluables', $r['resumen']['evaluables'] === 20,
    'evaluables=' . $r['resumen']['evaluables']);
// El veredicto AVISA; no decide. Por defecto el archivo carga entero: puede
// ser el resurtido normal del mismo lote, vuelta tras vuelta.
comprobar('respaldo: por defecto carga', $r['resumen']['piezas'] === 60,
    'piezas=' . $r['resumen']['piezas']);
comprobar('respaldo: por defecto no aparta a nadie',
    count(array_filter($r['lineas'], fn($l) => $l['estado'] === 'respaldo')) === 0);

// Pidiendo apartar, el archivo entero queda fuera: los 16 que coinciden como
// repetidos y los 4 vendidos con SU motivo, que no es el mismo.
$r = AbastoExcelReparto::repartir($respaldo, $porCabina, $maquina, true, null);
comprobar('respaldo apartado: no entra ni una pieza', $r['resumen']['piezas'] === 0,
    'piezas=' . $r['resumen']['piezas']);
$vendidos = array_values(array_filter($r['lineas'], fn($l) => $l['estado'] === 'respaldo'));
comprobar('respaldo apartado: los vendidos van aparte', count($vendidos) === 4,
    'son ' . count($vendidos));
comprobar('respaldo apartado: su motivo describe el contenido',
    str_contains($vendidos[0]['motivo'], 'ya tiene'), $vendidos[0]['motivo']);
comprobar('respaldo apartado: su motivo dice que se vendio',
    str_contains($vendidos[0]['motivo'], 'vendido'));

// Una ENTREGA no debe disparar el veredicto: lotes nuevos sobre la misma
// maquina. Ni una coincidencia.
$entrega = [];
for ($i = 1; $i <= 20; $i++) {
    $entrega[] = fila(['numero_carril' => $i, 'codigo_barras' => 'AAA',
                       'numero_lote' => 'NUEVO' . $i, 'fecha_caducidad' => '2028-06-01', 'cantidad' => 3]);
}
$r = AbastoExcelReparto::repartir($entrega, $porCabina, $maquina, false, null);
comprobar('entrega: no se juzga respaldo', $r['resumen']['parece_respaldo'] === false);
comprobar('entrega: carga normal', $r['resumen']['piezas'] === 60,
    'piezas=' . $r['resumen']['piezas']);

// Una entrega CHICA con un par de lotes repetidos no debe disparar el
// veredicto por mucho que la proporcion salga alta: 2 de 6 es 33%, pero dos
// coincidencias no son un retrato de la maquina. Por eso el minimo absoluto.
$chica = [];
$maqChica = [];
for ($i = 1; $i <= 6; $i++) {
    $mismo = $i <= 2;
    $chica[] = fila(['numero_carril' => $i, 'codigo_barras' => 'AAA',
                     'numero_lote' => $mismo ? 'VIEJO' . $i : 'NUEVO' . $i,
                     'fecha_caducidad' => '2027-06-01', 'cantidad' => 3]);
    $maqChica['50:' . $i] = carrilCon(3, 10,
        [['numero_lote' => 'VIEJO' . $i, 'fecha_caducidad' => '2027-06-01', 'cantidad' => 3]]);
}
$r = AbastoExcelReparto::repartir($chica, $porCabina, $maqChica, false, null);
comprobar('entrega chica: no se juzga respaldo', $r['resumen']['parece_respaldo'] === false,
    'coincidencias=' . $r['resumen']['coincidencias'] . '/' . $r['resumen']['evaluables']);
comprobar('entrega chica: los 2 repetidos se cuentan', $r['resumen']['repetidos'] === 2,
    'repetidos=' . $r['resumen']['repetidos']);
comprobar('entrega chica: cargan los seis', $r['resumen']['piezas'] === 18,
    'piezas=' . $r['resumen']['piezas']);

// Un renglon ya descartado por otra razon conserva SU motivo, tambien aqui.
$conMala = $respaldo;
$conMala[] = fila(['numero_carril' => 99, 'codigo_barras' => 'AAA',
                   'numero_lote' => 'X', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 3]);
$r = AbastoExcelReparto::repartir($conMala, $porCabina, $maquina, false, null);
$ultima = end($r['lineas']);
comprobar('el carril inexistente conserva su motivo', $ultima['estado'] === 'sin_carril',
    'estado=' . $ultima['estado']);

// ---------------------------------------------------------------------------
// LA COLUMNA DE DONDE SALIO EL NUMERO.
//
// Medido el 21/12/2026 sobre los archivos reales de la carpeta de descargas:
//
//   plantilla_carga_stock.xlsx   hoja "Stock"                 col M "Stock"
//   MOSI <sitio> - PLANIMETRIA   hoja "STOCK-MOSI <sitio>-<f>" col J "Stock Actual"
//   PLANIMETRIA TEPEAPULCO-R     hoja "STOCK-MOSI ...-21-12-26" col J "Stock Actual"
//
// Los dos ultimos son la MISMA familia: el segundo no es un respaldo que
// alguien agarro por error, es el archivo de planimetria del sitio. Lo que
// pasa es que su columna de cantidad dice lo que la maquina TIENE. La
// practica establecida era vaciar la maquina y volver a llenarla, y sobre una
// maquina en cero la suma da el resultado correcto. Sin vaciar, no.
//
// ExcelPlanimetriaReader acepta las dos como alias de 'cantidad' porque para
// LEER el numero da igual. Para cargarlo, no.

$entregaNueva = [];
$maqVacia     = [];
for ($i = 1; $i <= 5; $i++) {
    $entregaNueva[] = fila(['numero_carril' => $i, 'codigo_barras' => 'AAA',
                            'numero_lote' => 'N' . $i, 'fecha_caducidad' => '2028-06-01', 'cantidad' => 4]);
    $maqVacia['50:' . $i] = carrilCon(0, 10, []);
}

// Con "Stock" se carga: es una entrega.
$r = AbastoExcelReparto::repartir($entregaNueva, $porCabina, $maqVacia, false, null, 'Stock');
comprobar('columna Stock: carga normal', $r['resumen']['piezas'] === 20,
    'piezas=' . $r['resumen']['piezas']);
comprobar('columna Stock: no se juzga contenido', $r['resumen']['dice_contenido'] === false);

// Con "Stock Actual" se AVISA, aunque no coincida ni un lote y la maquina este
// vacia: el aviso no depende de las coincidencias, que es lo que la
// estadistica no podia ver -- ahi no habria ni una que contar. Pero carga,
// porque sobre una maquina recien vaciada ese archivo es exactamente lo que
// hay que cargar.
$r = AbastoExcelReparto::repartir($entregaNueva, $porCabina, $maqVacia, false, null, 'Stock Actual');
comprobar('columna Stock Actual: avisa', $r['resumen']['dice_contenido'] === true);
comprobar('columna Stock Actual: y el veredicto', $r['resumen']['parece_respaldo'] === true);
comprobar('columna Stock Actual: cero coincidencias y aun asi avisa',
    $r['resumen']['coincidencias'] === 0, 'coincidencias=' . $r['resumen']['coincidencias']);
comprobar('columna Stock Actual: por defecto carga', $r['resumen']['piezas'] === 20,
    'piezas=' . $r['resumen']['piezas']);

// Pidiendo apartar, el aviso se vuelve accion y el motivo nombra la columna.
$r = AbastoExcelReparto::repartir($entregaNueva, $porCabina, $maqVacia, true, null, 'Stock Actual');
comprobar('columna Stock Actual: apartado no carga', $r['resumen']['piezas'] === 0,
    'piezas=' . $r['resumen']['piezas']);
$apartados = array_values(array_filter($r['lineas'], fn($l) => $l['estado'] === 'respaldo'));
comprobar('columna Stock Actual: los aparta todos', count($apartados) === 5,
    'son ' . count($apartados));
comprobar('el motivo nombra la columna', str_contains($apartados[0]['motivo'], 'Stock Actual'),
    $apartados[0]['motivo']);

// Los demas alias de contenido, y los que no lo son.
foreach (['Stock Actual', 'STOCK ACTUAL', 'stock actual', 'stock_actual',
          'Stock MOSI', 'stock actual MOSI', 'Existencia'] as $enc) {
    $r = AbastoExcelReparto::repartir($entregaNueva, $porCabina, $maqVacia, false, null, $enc);
    comprobar("'{$enc}' dice contenido", $r['resumen']['dice_contenido'] === true);
}
foreach (['Stock', 'Cantidad', 'Cant', '', 'Stock de entrada'] as $enc) {
    $r = AbastoExcelReparto::repartir($entregaNueva, $porCabina, $maqVacia, false, null, $enc);
    comprobar("'{$enc}' NO dice contenido", $r['resumen']['dice_contenido'] === false);
}

// --- Un carril con VARIOS LOTES: lo normal en un planograma real.
//
// "Se cargo el resto del medicamento pero con otro lote": el Excel trae la
// misma ubicacion varias veces, con lotes distintos. Sus piezas se suman
// sobre el mismo hueco. Lo que esto comprueba es que la pantalla cuente la
// historia bien -- nada de esto falla al cargar, solo miente al leerse.

// Caso de la captura: carril con 10 de 15 y tres lotes de 1, 5 y 9.
$r = AbastoExcelReparto::repartir([
    fila(['numero_carril' => 2, 'numero_lote' => 'FD260751', 'cantidad' => 1]),
    fila(['numero_carril' => 2, 'numero_lote' => 'FD260750', 'cantidad' => 5]),
    fila(['numero_carril' => 2, 'numero_lote' => 'FD263486', 'cantidad' => 9]),
], $porCabina, ['50:2' => carril(10, 15)]);
$l = $r['lineas'];
comprobar('multilote: el hueco se reparte', [$l[0]['cargar'], $l[1]['cargar'], $l[2]['cargar']] === [1, 4, 0],
    implode(',', array_column($l, 'cargar')));
// "queda" tiene que AVANZAR. Antes decia 11, 14 y luego 10: el tercer
// renglon ignoraba lo que los dos de arriba ya habian metido, y retroceder
// de 14 a 10 manda a buscar un error que no existe.
comprobar('multilote: "queda" avanza y no retrocede', [$l[0]['queda'], $l[1]['queda'], $l[2]['queda']] === [11, 15, 15],
    implode(',', array_column($l, 'queda')));
comprobar('multilote: el ultimo queda en la capacidad', $l[2]['queda'] === 15, (string) $l[2]['queda']);
comprobar('multilote: el primero no se marca como continuacion', $l[0]['con_lotes'] === false);
comprobar('multilote: el segundo y el tercero si', $l[1]['con_lotes'] === true && $l[2]['con_lotes'] === true);

// El motivo tiene que distinguir "lo llenaron los lotes de arriba" de
// "estaba lleno". Antes decia "ya esta lleno (10 de 15)", una frase que se
// contradice sola.
comprobar('multilote: el motivo culpa a los lotes de arriba',
    str_contains($l[2]['motivo'], 'lotes anteriores de este Excel'), $l[2]['motivo']);
comprobar('multilote: y NO dice que ya estaba lleno',
    !str_contains($l[2]['motivo'], 'ya esta lleno'), $l[2]['motivo']);
comprobar('multilote: el parcial avisa del hueco ya usado',
    str_contains($l[1]['motivo'], 'lotes de arriba'), $l[1]['motivo']);
comprobar('multilote: cuenta 1 carril con varios lotes', $r['resumen']['carriles_multilote'] === 1,
    (string) $r['resumen']['carriles_multilote']);
comprobar('multilote: un solo carril surtido', $r['resumen']['carriles'] === 1, (string) $r['resumen']['carriles']);
comprobar('multilote: 5 piezas en total', $r['resumen']['piezas'] === 5, (string) $r['resumen']['piezas']);

// Un carril que SI estaba lleno de antes conserva su mensaje: el primer
// renglon no tiene lotes arriba a los que culpar.
$r = AbastoExcelReparto::repartir([
    fila(['numero_carril' => 3, 'cantidad' => 4]),
    fila(['numero_carril' => 3, 'numero_lote' => 'L-200', 'cantidad' => 6]),
], $porCabina, ['50:3' => carril(15, 15)]);
comprobar('lleno de antes: el primero dice que estaba lleno',
    str_contains($r['lineas'][0]['motivo'], 'ya esta lleno'), $r['lineas'][0]['motivo']);
comprobar('lleno de antes: el segundo tambien, no culpa a los de arriba',
    str_contains($r['lineas'][1]['motivo'], 'ya esta lleno'), $r['lineas'][1]['motivo']);

// Un carril con un solo renglon no se cuenta como multilote, ni se marca.
$r = AbastoExcelReparto::repartir([
    fila(['numero_carril' => 4, 'cantidad' => 3]),
    fila(['numero_carril' => 5, 'cantidad' => 3]),
], $porCabina, ['50:4' => carril(0, 20), '50:5' => carril(0, 20)]);
comprobar('un lote por carril: ningun multilote', $r['resumen']['carriles_multilote'] === 0,
    (string) $r['resumen']['carriles_multilote']);
comprobar('un lote por carril: ninguno marcado',
    $r['lineas'][0]['con_lotes'] === false && $r['lineas'][1]['con_lotes'] === false);

// Dos carriles con tres lotes cada uno: se cuentan los dos.
$r = AbastoExcelReparto::repartir([
    fila(['numero_carril' => 6, 'cantidad' => 1]), fila(['numero_carril' => 6, 'numero_lote' => 'B', 'cantidad' => 1]),
    fila(['numero_carril' => 7, 'cantidad' => 1]), fila(['numero_carril' => 7, 'numero_lote' => 'B', 'cantidad' => 1]),
], $porCabina, ['50:6' => carril(0, 20), '50:7' => carril(0, 20)]);
comprobar('dos carriles multilote se cuentan los dos', $r['resumen']['carriles_multilote'] === 2,
    (string) $r['resumen']['carriles_multilote']);

// Los renglones del MISMO carril pueden venir separados en el Excel, no
// pegados. La cuenta sigue siendo por carril, no por renglones contiguos.
$r = AbastoExcelReparto::repartir([
    fila(['numero_carril' => 8, 'cantidad' => 4]),
    fila(['numero_carril' => 9, 'cantidad' => 4]),
    fila(['numero_carril' => 8, 'numero_lote' => 'L-999', 'cantidad' => 4]),
], $porCabina, ['50:8' => carril(0, 6), '50:9' => carril(0, 20)]);
comprobar('renglones separados: siguen siendo el mismo carril',
    $r['lineas'][2]['con_lotes'] === true, 'no se marco');
comprobar('renglones separados: el hueco ya estaba usado',
    $r['lineas'][2]['cargar'] === 2 && $r['lineas'][2]['queda'] === 6,
    'carga=' . $r['lineas'][2]['cargar'] . ' queda=' . $r['lineas'][2]['queda']);

if ($fallos > 0) {
    fwrite(STDERR, PHP_EOL . $fallos . ' comprobacion(es) fallaron.' . PHP_EOL);
    exit(1);
}
echo 'AbastoExcelRepartoTest: todo en orden.' . PHP_EOL;
