<?php
// tests/Vending/AbastoCambioCarrilTest.php
// Comprueba quien decide si un cambio de medicamento en un carril se puede
// cerrar sin dar de baja nada.
//
// Lo que esta en juego: si se equivoca hacia el lado permisivo, unas
// piezas reales se mueven a donde no van o se pierden de la cuenta; si se
// equivoca hacia el lado estricto, vuelve la costumbre de vaciar la
// maquina, que registra CADA PIEZA COMO MERMA. Por eso cada caso dudoso
// se comprueba aqui explicitamente: lo que no se sabe con certeza, se
// bloquea.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\AbastoCambioCarril;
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

const PARA = '7501000000001';
const IBU  = '7501000000002';
const OME  = '7501000000003';

function renglon(int $carril, string $codigo, string $nombre, int $cabina = 1): array
{
    return [
        'cabina' => $cabina, 'numero_carril' => $carril, 'ubicacion_carril' => (string) $carril,
        'codigo_barras' => $codigo, 'nombre' => $nombre,
        'numero_lote' => 'L-1', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 5,
    ];
}

function enCarril(int $stock, int $capacidad, string $codigo, string $nombre): array
{
    return ['stock' => $stock, 'capacidad' => $capacidad, 'codigo_barras' => $codigo, 'nombre' => $nombre];
}

/** @return array<string,array<string,mixed>> el cambio de cada carril, por llave */
function porLlave(array $r): array
{
    $m = [];
    foreach ($r['cambios'] as $c) {
        $m[$c['llave']] = $c;
    }

    return $m;
}

$porCabina = [1 => 50, 2 => 51];

// --- Sin cambios: el Excel repite el mismo medicamento.
$r = AbastoCambioCarril::analizar(
    [renglon(1, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL')]
);
comprobar('mismo medicamento: ningun cambio', $r['cambios'] === [], count($r['cambios']) . ' cambios');
comprobar('mismo medicamento: estado intacto', $r['estado']['50:1']['stock'] === 5, (string) $r['estado']['50:1']['stock']);

// --- Carril del que el Excel no habla: no se toca.
$r = AbastoCambioCarril::analizar([], $porCabina, ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL')]);
comprobar('carril fuera del Excel: sin cambio', $r['cambios'] === [], 'hubo cambios');

// --- Carril VACIO que cambia de medicamento: se reasigna sin mas.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO')],
    $porCabina,
    ['50:1' => enCarril(0, 20, PARA, 'PARACETAMOL')]
);
$c = $r['cambios'][0];
comprobar('vacio: tipo', $c['tipo'] === 'vacio', $c['tipo']);
comprobar('vacio: dice que sale', $c['sale']['nombre'] === 'PARACETAMOL', $c['sale']['nombre']);
comprobar('vacio: dice que entra', $c['entra']['nombre'] === 'IBUPROFENO', $c['entra']['nombre']);
comprobar('vacio: cero piezas', $c['sale']['piezas'] === 0, (string) $c['sale']['piezas']);
comprobar('vacio: estado toma el nuevo', $r['estado']['50:1']['codigo_barras'] === IBU, $r['estado']['50:1']['codigo_barras']);

// --- EL CASO QUE MOTIVA TODO: intercambio mutuo entre dos carriles.
// M-1 tenia PARACETAMOL (5) y M-2 IBUPROFENO (8); el Excel los invierte.
// Ninguna pieza se merma: cada medicamento viaja con las suyas.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(8, 20, IBU, 'IBUPROFENO')]
);
$m = porLlave($r);
comprobar('swap: dos cambios', count($r['cambios']) === 2, (string) count($r['cambios']));
comprobar('swap: M-1 se reubica', $m['50:1']['tipo'] === 'reubicacion', $m['50:1']['tipo']);
comprobar('swap: M-2 se reubica', $m['50:2']['tipo'] === 'reubicacion', $m['50:2']['tipo']);
comprobar('swap: PARACETAMOL va a M-2', $m['50:1']['destino']['llave'] === '50:2', var_export($m['50:1']['destino'], true));
comprobar('swap: IBUPROFENO va a M-1', $m['50:2']['destino']['llave'] === '50:1', var_export($m['50:2']['destino'], true));
comprobar('swap: etiqueta legible', $m['50:1']['destino']['etiqueta'] === 'M-2', $m['50:1']['destino']['etiqueta']);
comprobar('swap: M-1 queda con las 8', $r['estado']['50:1']['stock'] === 8, (string) $r['estado']['50:1']['stock']);
comprobar('swap: M-2 queda con las 5', $r['estado']['50:2']['stock'] === 5, (string) $r['estado']['50:2']['stock']);
comprobar('swap: M-1 queda con IBUPROFENO', $r['estado']['50:1']['codigo_barras'] === IBU, $r['estado']['50:1']['codigo_barras']);
comprobar('swap: M-2 queda con PARACETAMOL', $r['estado']['50:2']['codigo_barras'] === PARA, $r['estado']['50:2']['codigo_barras']);
comprobar('swap: no se pierden piezas',
    $r['estado']['50:1']['stock'] + $r['estado']['50:2']['stock'] === 13,
    (string) ($r['estado']['50:1']['stock'] + $r['estado']['50:2']['stock']));

// --- Mudanza en un solo sentido: M-1 se vacia hacia M-2, que estaba vacio.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(0, 20, OME, 'OMEPRAZOL')]
);
$m = porLlave($r);
comprobar('mudanza: M-1 se reubica', $m['50:1']['tipo'] === 'reubicacion', $m['50:1']['tipo']);
comprobar('mudanza: M-2 estaba vacio', $m['50:2']['tipo'] === 'vacio', $m['50:2']['tipo']);
comprobar('mudanza: M-1 queda en cero', $r['estado']['50:1']['stock'] === 0, (string) $r['estado']['50:1']['stock']);
comprobar('mudanza: M-2 recibe las 5', $r['estado']['50:2']['stock'] === 5, (string) $r['estado']['50:2']['stock']);

// --- EL MEDICAMENTO SE VA DE LA MAQUINA CON PIEZAS DENTRO: se bloquea.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL')]
);
$c = $r['cambios'][0];
comprobar('se va: bloqueado', $c['tipo'] === 'bloqueado', $c['tipo']);
comprobar('se va: sin destino', $c['destino'] === null, var_export($c['destino'], true));
comprobar('se va: nombra el medicamento', str_contains($c['motivo'], 'PARACETAMOL'), $c['motivo']);
comprobar('se va: dice cuantas piezas', str_contains($c['motivo'], '5 pieza'), $c['motivo']);
comprobar('se va: el estado NO toma el nuevo', $r['estado']['50:1']['codigo_barras'] === PARA, $r['estado']['50:1']['codigo_barras']);
comprobar('se va: no se mueven piezas', $r['estado']['50:1']['stock'] === 5, (string) $r['estado']['50:1']['stock']);

// --- Destino ambiguo: el Excel pone el medicamento en dos carriles nuevos.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL'), renglon(3, PARA, 'PARACETAMOL')],
    $porCabina,
    [
        '50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'),
        '50:2' => enCarril(0, 20, OME, 'OMEPRAZOL'),
        '50:3' => enCarril(0, 20, OME, 'OMEPRAZOL'),
    ]
);
$m = porLlave($r);
comprobar('ambiguo: bloqueado', $m['50:1']['tipo'] === 'bloqueado', $m['50:1']['tipo']);
comprobar('ambiguo: lo explica', str_contains($m['50:1']['motivo'], 'mas de un carril'), $m['50:1']['motivo']);
comprobar('ambiguo: no mueve nada', $r['estado']['50:1']['stock'] === 5, (string) $r['estado']['50:1']['stock']);

// --- Dos destinos pero uno ya tiene el medicamento: se elige el que de
// verdad se esta liberando, no el que ya lo tenia.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL'), renglon(3, PARA, 'PARACETAMOL')],
    $porCabina,
    [
        '50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'),
        '50:2' => enCarril(4, 20, PARA, 'PARACETAMOL'),   // ya lo tiene, lo conserva
        '50:3' => enCarril(0, 20, OME, 'OMEPRAZOL'),      // este se libera para el
    ]
);
$m = porLlave($r);
comprobar('dos destinos: se elige el liberado', $m['50:1']['destino']['llave'] === '50:3', var_export($m['50:1']['destino'], true));
comprobar('dos destinos: el que ya lo tenia no cambia', !isset($m['50:2']), 'M-2 aparecio como cambio');
comprobar('dos destinos: M-3 recibe las 5', $r['estado']['50:3']['stock'] === 5, (string) $r['estado']['50:3']['stock']);
comprobar('dos destinos: M-2 intacto', $r['estado']['50:2']['stock'] === 4, (string) $r['estado']['50:2']['stock']);

// --- Lo que se muda no cabe en el destino: se bloquea en vez de desbordar.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(20, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(0, 8, OME, 'OMEPRAZOL')]
);
$m = porLlave($r);
comprobar('no cabe: bloqueado', $m['50:1']['tipo'] === 'bloqueado', $m['50:1']['tipo']);
comprobar('no cabe: lo explica', str_contains($m['50:1']['motivo'], 'no caben'), $m['50:1']['motivo']);
comprobar('no cabe: deshace el movimiento', $r['estado']['50:1']['stock'] === 20, (string) $r['estado']['50:1']['stock']);
comprobar('no cabe: el destino queda como estaba', $r['estado']['50:2']['stock'] === 0, (string) $r['estado']['50:2']['stock']);
comprobar('no cabe: el origen NO toma el nuevo', $r['estado']['50:1']['codigo_barras'] === PARA, $r['estado']['50:1']['codigo_barras']);

// --- Intercambio al limite: cada uno cabe justo donde va el otro.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(10, 10, PARA, 'PARACETAMOL'), '50:2' => enCarril(10, 10, IBU, 'IBUPROFENO')]
);
$m = porLlave($r);
comprobar('swap justo: M-1 se reubica', $m['50:1']['tipo'] === 'reubicacion', $m['50:1']['tipo']);
comprobar('swap justo: M-2 se reubica', $m['50:2']['tipo'] === 'reubicacion', $m['50:2']['tipo']);
comprobar('swap justo: M-1 queda en 10', $r['estado']['50:1']['stock'] === 10, (string) $r['estado']['50:1']['stock']);
comprobar('swap justo: M-2 queda en 10', $r['estado']['50:2']['stock'] === 10, (string) $r['estado']['50:2']['stock']);

// --- Rotacion de tres: A->B->C->A. Ninguna pieza se pierde.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, OME, 'OMEPRAZOL'), renglon(3, PARA, 'PARACETAMOL')],
    $porCabina,
    [
        '50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'),
        '50:2' => enCarril(8, 20, IBU, 'IBUPROFENO'),
        '50:3' => enCarril(3, 20, OME, 'OMEPRAZOL'),
    ]
);
$m = porLlave($r);
comprobar('rotacion: tres cambios', count($r['cambios']) === 3, (string) count($r['cambios']));
foreach (['50:1', '50:2', '50:3'] as $l) {
    comprobar("rotacion: {$l} se reubica", $m[$l]['tipo'] === 'reubicacion', $m[$l]['tipo']);
}
comprobar('rotacion: PARACETAMOL a M-3', $m['50:1']['destino']['llave'] === '50:3', var_export($m['50:1']['destino'], true));
comprobar('rotacion: IBUPROFENO a M-1', $m['50:2']['destino']['llave'] === '50:1', var_export($m['50:2']['destino'], true));
comprobar('rotacion: OMEPRAZOL a M-2', $m['50:3']['destino']['llave'] === '50:2', var_export($m['50:3']['destino'], true));
comprobar('rotacion: total intacto',
    $r['estado']['50:1']['stock'] + $r['estado']['50:2']['stock'] + $r['estado']['50:3']['stock'] === 16,
    (string) ($r['estado']['50:1']['stock'] + $r['estado']['50:2']['stock'] + $r['estado']['50:3']['stock']));

// --- Intercambio entre cabinas distintas: la maquina es una sola.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO', 1), renglon(1, PARA, 'PARACETAMOL', 2)],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'), '51:1' => enCarril(8, 20, IBU, 'IBUPROFENO')]
);
$m = porLlave($r);
comprobar('entre cabinas: se reubica', $m['50:1']['tipo'] === 'reubicacion', $m['50:1']['tipo']);
comprobar('entre cabinas: destino en la esclava', $m['50:1']['destino']['llave'] === '51:1', var_export($m['50:1']['destino'], true));
comprobar('entre cabinas: etiqueta E-', $m['50:1']['destino']['etiqueta'] === 'E-1', $m['50:1']['destino']['etiqueta']);

// --- El Excel sin codigo de barras no puede declarar un cambio.
$r = AbastoCambioCarril::analizar(
    [renglon(1, '', 'LO QUE SEA')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL')]
);
comprobar('sin codigo: ningun cambio', $r['cambios'] === [], 'hubo cambios');

// --- Un carril en varios renglones (un lote por renglon): un solo cambio.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(1, IBU, 'IBUPROFENO')],
    $porCabina,
    ['50:1' => enCarril(0, 20, PARA, 'PARACETAMOL')]
);
comprobar('varios lotes: un solo cambio', count($r['cambios']) === 1, (string) count($r['cambios']));

// --- Un bloqueado no arrastra al resto: lo demas sigue su curso.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, OME, 'OMEPRAZOL')],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(0, 20, IBU, 'IBUPROFENO')]
);
$m = porLlave($r);
comprobar('mezcla: M-1 bloqueado', $m['50:1']['tipo'] === 'bloqueado', $m['50:1']['tipo']);
comprobar('mezcla: M-2 sigue', $m['50:2']['tipo'] === 'vacio', $m['50:2']['tipo']);
comprobar('mezcla: M-2 toma el nuevo', $r['estado']['50:2']['codigo_barras'] === OME, $r['estado']['50:2']['codigo_barras']);

// --- Capacidad sin calibrar en el destino (0): no se usa como tope.
$r = AbastoCambioCarril::analizar(
    [renglon(1, IBU, 'IBUPROFENO'), renglon(2, PARA, 'PARACETAMOL')],
    $porCabina,
    ['50:1' => enCarril(30, 40, PARA, 'PARACETAMOL'), '50:2' => enCarril(0, 0, OME, 'OMEPRAZOL')]
);
comprobar('destino sin calibrar: se reubica', porLlave($r)['50:1']['tipo'] === 'reubicacion', porLlave($r)['50:1']['tipo']);

// ===================================================================
// COMPOSICION: cambios + reparto, que es lo que hace de verdad
// AbastoExcelAnalisis::de(). Aqui se comprueba que el reparto cae sobre
// el estado YA movido y no sobre el de antes, que es donde esto se
// rompe sin que nada falle: cargar sobre el carril equivocado no da
// error, solo deja el stock mal.
// ===================================================================

/** Lo mismo que AbastoExcelAnalisis::de(), sin la parte de base de datos. */
function derivar(array $filas, array $porCabina, array $hoy): array
{
    $cambio  = AbastoCambioCarril::analizar($filas, $porCabina, $hoy);
    $reparto = AbastoExcelReparto::repartir($filas, $porCabina, $cambio['estado']);

    return ['cambios' => $cambio['cambios'], 'estado' => $cambio['estado']] + $reparto;
}

/** Renglon con piezas que llegan, para la parte de reparto. */
function conPiezas(int $carril, string $codigo, string $nombre, int $cantidad, int $cabina = 1): array
{
    return array_replace(renglon($carril, $codigo, $nombre, $cabina), ['cantidad' => $cantidad]);
}

// --- Intercambio y ademas carga: las piezas que llegan se suman a las que
// se mudaron, y el hueco se mide sobre el carril YA intercambiado.
$r = derivar(
    [conPiezas(1, IBU, 'IBUPROFENO', 5), conPiezas(2, PARA, 'PARACETAMOL', 5)],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(8, 20, IBU, 'IBUPROFENO')]
);
comprobar('composicion: ningun renglon descartado', $r['resumen']['con_problema'] === 0,
    $r['lineas'][0]['motivo'] . ' | ' . $r['lineas'][1]['motivo']);
comprobar('composicion: M-1 carga sobre las 8 que recibio',
    $r['lineas'][0]['stock_hoy'] === 8, (string) $r['lineas'][0]['stock_hoy']);
comprobar('composicion: M-1 queda en 13', $r['lineas'][0]['queda'] === 13, (string) $r['lineas'][0]['queda']);
comprobar('composicion: M-2 carga sobre las 5 que recibio',
    $r['lineas'][1]['stock_hoy'] === 5, (string) $r['lineas'][1]['stock_hoy']);
comprobar('composicion: M-2 queda en 10', $r['lineas'][1]['queda'] === 10, (string) $r['lineas'][1]['queda']);
comprobar('composicion: entran las 10', $r['resumen']['piezas'] === 10, (string) $r['resumen']['piezas']);

// --- Un carril BLOQUEADO se descarta solo en el reparto, sin que haya que
// repetir alli la comprobacion: su estado proyectado conserva el
// medicamento de hoy y el chequeo de producto lo atrapa.
$r = derivar(
    [conPiezas(1, IBU, 'IBUPROFENO', 5)],
    $porCabina,
    ['50:1' => enCarril(5, 20, PARA, 'PARACETAMOL')]
);
comprobar('bloqueado: el reparto lo descarta', $r['lineas'][0]['estado'] === 'otro_producto', $r['lineas'][0]['estado']);
comprobar('bloqueado: no carga nada', $r['resumen']['piezas'] === 0, (string) $r['resumen']['piezas']);
comprobar('bloqueado: el cambio lo explica', porLlave($r)['50:1']['tipo'] === 'bloqueado', porLlave($r)['50:1']['tipo']);

// --- Carril vacio que cambia y ademas recibe piezas: entra todo.
$r = derivar(
    [conPiezas(1, IBU, 'IBUPROFENO', 12)],
    $porCabina,
    ['50:1' => enCarril(0, 20, PARA, 'PARACETAMOL')]
);
comprobar('vacio + carga: entra todo', $r['lineas'][0]['cargar'] === 12, (string) $r['lineas'][0]['cargar']);
comprobar('vacio + carga: sin problemas', $r['resumen']['con_problema'] === 0, $r['lineas'][0]['motivo']);

// --- El destino de una mudanza se queda sin hueco para lo que trae el
// Excel: se carga lo que cabe, no se desborda por haber recibido piezas.
$r = derivar(
    [conPiezas(1, IBU, 'IBUPROFENO', 5), conPiezas(2, PARA, 'PARACETAMOL', 10)],
    $porCabina,
    ['50:1' => enCarril(15, 20, PARA, 'PARACETAMOL'), '50:2' => enCarril(2, 20, IBU, 'IBUPROFENO')]
);
comprobar('destino apretado: M-2 recibio 15', $r['lineas'][1]['stock_hoy'] === 15, (string) $r['lineas'][1]['stock_hoy']);
comprobar('destino apretado: solo caben 5', $r['lineas'][1]['cargar'] === 5, (string) $r['lineas'][1]['cargar']);
comprobar('destino apretado: sobran 5', $r['lineas'][1]['sobra'] === 5, (string) $r['lineas'][1]['sobra']);
comprobar('destino apretado: nadie se pasa',
    $r['lineas'][0]['queda'] <= 20 && $r['lineas'][1]['queda'] <= 20,
    $r['lineas'][0]['queda'] . ' / ' . $r['lineas'][1]['queda']);

// --- Rotacion de tres con carga encima: ni una pieza de mas ni de menos.
$r = derivar(
    [conPiezas(1, IBU, 'IBUPROFENO', 2), conPiezas(2, OME, 'OMEPRAZOL', 2), conPiezas(3, PARA, 'PARACETAMOL', 2)],
    $porCabina,
    [
        '50:1' => enCarril(5, 20, PARA, 'PARACETAMOL'),
        '50:2' => enCarril(8, 20, IBU, 'IBUPROFENO'),
        '50:3' => enCarril(3, 20, OME, 'OMEPRAZOL'),
    ]
);
comprobar('rotacion + carga: sin descartes', $r['resumen']['con_problema'] === 0, (string) $r['resumen']['con_problema']);
comprobar('rotacion + carga: entran las 6', $r['resumen']['piezas'] === 6, (string) $r['resumen']['piezas']);
$total = $r['lineas'][0]['queda'] + $r['lineas'][1]['queda'] + $r['lineas'][2]['queda'];
comprobar('rotacion + carga: 16 que habia + 6 que llegan', $total === 22, (string) $total);

// --- Los datos de catalogo viajan con el cambio.
//
// Si un carril cambia a un medicamento que el catalogo no tiene, el alta se
// hace con lo que trae ESTA fila. Que falten aqui no rompe nada visible: el
// producto se crea igual, pero sin nombre ni clave, y aparece en la pantalla
// de catalogo como un codigo suelto que nadie reconoce.
$filas = [[
    'cabina' => 1, 'numero_carril' => 1, 'ubicacion_carril' => '1',
    'codigo_barras' => '999', 'nombre' => 'METAMIZOL SODICO 500MG',
    'nombre_comercial' => 'NEOMELUBRINA', 'clave' => '010.000.0104',
    'sustancia_activa' => 'metamizol',
    'numero_lote' => 'L-1', 'fecha_caducidad' => '2027-06-01', 'cantidad' => 5,
]];
$r = AbastoCambioCarril::analizar($filas, $porCabina, ['50:1' => enCarril(0, 10, PARA, 'PARACETAMOL')]);
$entra = $r['cambios'][0]['entra'] ?? [];
comprobar('el cambio lleva el nombre comercial', ($entra['comercial'] ?? '') === 'NEOMELUBRINA', $entra['comercial'] ?? '(falta)');
comprobar('el cambio lleva la clave', ($entra['clave'] ?? '') === '010.000.0104', $entra['clave'] ?? '(falta)');
comprobar('el cambio lleva la sustancia', ($entra['sustancia'] ?? '') === 'metamizol', $entra['sustancia'] ?? '(falta)');
comprobar('y sigue llevando el generico', ($entra['nombre'] ?? '') === 'METAMIZOL SODICO 500MG', $entra['nombre'] ?? '(falta)');

// Un layout que no trae esas columnas no debe tronar: el alta cae al codigo.
$r = AbastoCambioCarril::analizar(
    [renglon(1, '999', 'OMEPRAZOL 20MG')],
    $porCabina,
    ['50:1' => enCarril(0, 10, PARA, 'PARACETAMOL')]
);
$entra = $r['cambios'][0]['entra'] ?? [];
comprobar('sin columnas de catalogo, campos vacios y no null',
    ($entra['comercial'] ?? null) === '' && ($entra['clave'] ?? null) === '' && ($entra['sustancia'] ?? null) === '',
    json_encode($entra));

if ($fallos > 0) {
    fwrite(STDERR, PHP_EOL . $fallos . ' comprobacion(es) fallaron.' . PHP_EOL);
    exit(1);
}
echo 'AbastoCambioCarrilTest: todo en orden.' . PHP_EOL;
