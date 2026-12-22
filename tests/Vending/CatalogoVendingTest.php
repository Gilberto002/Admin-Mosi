<?php
// tests/Vending/CatalogoVendingTest.php
//
// Comprueba el alta de medicamentos que llega desde el Excel de abasto,
// en las dos partes que se pueden romper sin que nada falle:
//
//   - etiquetar(): con que nombre entra al catalogo. Un alta sin nombre no
//     da error, solo deja un producto que nadie reconoce despues.
//   - altasPendientes(): a quien se le anuncia el alta en la vista previa.
//     Prometer un alta que no va a ocurrir -- o callarse una que si -- es
//     justo lo que el usuario pidio evitar.
//
// Sin base de datos: las dos son funciones puras.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\CatalogoVending;
use App\Vending\AbastoExcelAnalisis;

$fallos = 0;

function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if ($ok) {
        echo "  ok   {$caso}\n";
        return;
    }
    $fallos++;
    echo "  FALLO {$caso}" . ($detalle !== '' ? "  -> {$detalle}" : '') . "\n";
}

/** Atajo para llamar a un metodo privado estatico. */
function privado(string $clase, string $metodo, array $args): mixed
{
    $m = new ReflectionMethod($clase, $metodo);
    $m->setAccessible(true);
    return $m->invokeArgs(null, $args);
}

/** Un cambio de carril, con lo minimo que miran los dos metodos. */
function cambio(
    string $tipo,
    string $codigo,
    string $nombre = '',
    string $comercial = '',
    bool $alta = true,
    int $carril = 1,
    int $cabina = 1
): array {
    return [
        'tipo'          => $tipo,
        'cabina'        => $cabina,
        'numero_carril' => $carril,
        'alta'          => $alta,
        'entra'         => [
            'codigo'    => $codigo,
            'nombre'    => $nombre,
            'comercial' => $comercial,
            'clave'     => '',
            'sustancia' => '',
        ],
    ];
}

echo "\n--- etiquetar(): con que nombre entra al catalogo\n";

// El Excel real trae las dos columnas: manda el comercial, como en
// CatalogoUpserter, y el generico queda en presentacion.
[$n, $p] = CatalogoVending::etiquetar(
    ['nombre' => 'METAMIZOL SODICO 500MG', 'comercial' => 'NEOMELUBRINA', 'sustancia' => 'metamizol'],
    '7503004908813'
);
comprobar('manda el nombre comercial', $n === 'NEOMELUBRINA', "nombre={$n}");
comprobar('el generico queda en presentacion', $p === 'METAMIZOL SODICO 500MG', "pres={$p}");

// Layout sin columna de comercial: el generico sube a nombre, y la
// presentacion NO lo repite.
[$n, $p] = CatalogoVending::etiquetar(
    ['nombre' => 'OMEPRAZOL 20MG CAPSULAS', 'comercial' => '', 'sustancia' => 'omeprazol'],
    '606014A'
);
comprobar('sin comercial, sube el generico', $n === 'OMEPRAZOL 20MG CAPSULAS', "nombre={$n}");
comprobar('la presentacion no repite el nombre', $p === 'omeprazol', "pres={$p}");

// Solo sustancia activa.
[$n, $p] = CatalogoVending::etiquetar(['sustancia' => 'paracetamol'], '123');
comprobar('cae a la sustancia activa', $n === 'paracetamol', "nombre={$n}");
comprobar('no la duplica en presentacion', $p === '', "pres={$p}");

// Nada: el codigo es mejor etiqueta que una celda vacia.
[$n, $p] = CatalogoVending::etiquetar([], '7503004908813');
comprobar('sin ningun nombre, cae al codigo', $n === '7503004908813', "nombre={$n}");
comprobar('presentacion vacia, no el codigo otra vez', $p === '', "pres={$p}");

// Espacios de un Excel copiado a mano.
[$n, $p] = CatalogoVending::etiquetar(['comercial' => '  NEOMELUBRINA  ', 'nombre' => '   '], '123');
comprobar('recorta espacios del comercial', $n === 'NEOMELUBRINA', "nombre={$n}");
comprobar('un nombre de solo espacios no cuenta', $p === '', "pres={$p}");

echo "\n--- altasPendientes(): a quien se le anuncia el alta\n";

$lista = privado(AbastoExcelAnalisis::class, 'altasPendientes', [[
    cambio('vacio', '111', 'METAMIZOL', 'NEOMELUBRINA', true, 12),
    cambio('reubicacion', '222', 'OMEPRAZOL', '', true, 3),
]]);
comprobar('anuncia los dos', count($lista) === 2, 'son ' . count($lista));
comprobar('usa el comercial si viene', ($lista[0]['nombre'] ?? '') === 'NEOMELUBRINA', $lista[0]['nombre'] ?? '');
comprobar('cae al generico si no hay comercial', ($lista[1]['nombre'] ?? '') === 'OMEPRAZOL', $lista[1]['nombre'] ?? '');
comprobar('lleva el carril para ubicarlo', ($lista[0]['carril'] ?? 0) === 12, (string) ($lista[0]['carril'] ?? 0));

// Un cambio bloqueado no se aplica: anunciar su alta seria prometer algo
// que no va a pasar.
$lista = privado(AbastoExcelAnalisis::class, 'altasPendientes', [[
    cambio('bloqueado', '333', 'AMOXICILINA', '', false, 7),
]]);
comprobar('el bloqueado no anuncia alta', $lista === [], 'devolvio ' . count($lista));

// Ya esta en el catalogo: marcado alta=false, no se anuncia.
$lista = privado(AbastoExcelAnalisis::class, 'altasPendientes', [[
    cambio('vacio', '444', 'LOSARTAN', '', false, 2),
]]);
comprobar('el que ya existe no se anuncia', $lista === [], 'devolvio ' . count($lista));

// El MISMO medicamento en dos carriles se anuncia una sola vez: si no, la
// cuenta de la pantalla diria "2 medicamentos" para un solo producto.
$lista = privado(AbastoExcelAnalisis::class, 'altasPendientes', [[
    cambio('vacio', '555', 'IBUPROFENO', '', true, 4),
    cambio('vacio', '555', 'IBUPROFENO', '', true, 9),
]]);
comprobar('un codigo repetido se anuncia una vez', count($lista) === 1, 'son ' . count($lista));
comprobar('se queda con el primer carril', ($lista[0]['carril'] ?? 0) === 4, (string) ($lista[0]['carril'] ?? 0));

// Sin ningun nombre, la pantalla muestra el codigo y no un hueco.
$lista = privado(AbastoExcelAnalisis::class, 'altasPendientes', [[
    cambio('vacio', '666', '', '', true, 5),
]]);
comprobar('sin nombre, muestra el codigo', ($lista[0]['nombre'] ?? '') === '666', $lista[0]['nombre'] ?? '');

echo "\n";
if ($fallos > 0) {
    echo "CatalogoVendingTest: {$fallos} fallo(s).\n";
    exit(1);
}
echo "CatalogoVendingTest: todo en orden.\n";
exit(0);
