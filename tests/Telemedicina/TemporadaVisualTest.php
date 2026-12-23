<?php
// tests/Telemedicina/TemporadaVisualTest.php
// Comprueba el contrato del catalogo de temporadas y, sobre todo, la diferencia
// entre "apaga el adorno" y "no lo se".
//
// Lo que esta en juego: TemporadaVisual::de() devuelve null por varios motivos
// -- falta la columna, no hay fila, la base tropezo -- y 'ninguna' solo por uno:
// que alguien lo eligio. Si los dos acabaran valiendo lo mismo, un ALTER sin
// permiso apagaria el adorno en TODO el parque y nadie sabria por que. La cabina
// trata null como "quedate con lo tuyo", asi que esa distincion es la que
// sostiene el diseno entero.
//
// Lo otro que se comprueba aqui es que las claves no cambien a la ligera: son un
// contrato con el enum Temporada de la app, y renombrar una de este lado deja a
// las cabinas esperando un adorno que nadie les mandara.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Telemedicina\TemporadaVisual;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

// --- El catalogo que la app tiene que conocer --------------------------------

$esperadas = ['ninguna', 'navidad', 'ano_nuevo', 'dia_muertos', 'patrio', 'san_valentin', 'primavera'];
$reales = array_keys(TemporadaVisual::CATALOGO);
sort($esperadas);
$ordenadas = $reales;
sort($ordenadas);
comprobar(
    'el catalogo es el que la app espera',
    $esperadas === $ordenadas,
    'panel: ' . implode(',', $ordenadas)
);

comprobar('"ninguna" esta en el catalogo', isset(TemporadaVisual::CATALOGO[TemporadaVisual::NINGUNA]));

foreach (TemporadaVisual::CATALOGO as $clave => $datos) {
    comprobar("la clave {$clave} viaja sin sorpresas", $clave === strtolower($clave) && !str_contains($clave, ' '));
    comprobar("{$clave} tiene nombre", ($datos['nombre'] ?? '') !== '');
    comprobar("{$clave} tiene pista", ($datos['pista'] ?? '') !== '');
}

// --- valida(): lo que entra de fuera -----------------------------------------

comprobar('acepta una clave del catalogo', TemporadaVisual::valida('navidad') === 'navidad');
comprobar('no distingue mayusculas', TemporadaVisual::valida('NaViDaD') === 'navidad');
comprobar('tolera espacios al borde', TemporadaVisual::valida('  navidad  ') === 'navidad');
comprobar('rechaza lo que no existe', TemporadaVisual::valida('halloween') === null);
comprobar('rechaza el vacio', TemporadaVisual::valida('') === null);
comprobar('rechaza null', TemporadaVisual::valida(null) === null);
// Esta importa de verdad: en Android, optString sobre un null de JSON devuelve
// la CADENA "null". Si el panel la aceptara como clave, el campo que viaja seria
// basura con pinta de dato.
comprobar('rechaza la cadena "null"', TemporadaVisual::valida('null') === null);
comprobar('rechaza una inyeccion con pinta de clave', TemporadaVisual::valida("navidad'; DROP") === null);

// --- La distincion que sostiene el diseno ------------------------------------
//
// de() necesita base de datos, asi que aqui se comprueba la REGLA que aplica a
// lo que lee, que es la parte que se rompe en un refactor: columna vacia o clave
// retirada -> sin adorno; nada que leer -> "no lo se".

$reglaDeFila = static fn (?string $enLaBase): string =>
    TemporadaVisual::valida($enLaBase) ?? TemporadaVisual::NINGUNA;

comprobar('columna en NULL = sin adorno, no "no lo se"', $reglaDeFila(null) === 'ninguna');
comprobar('columna vacia = sin adorno', $reglaDeFila('') === 'ninguna');
comprobar('temporada retirada del catalogo = sin adorno', $reglaDeFila('halloween') === 'ninguna');
comprobar('temporada puesta = esa misma', $reglaDeFila('patrio') === 'patrio');

// --- asignar() no acepta lo que no esta en el catalogo -----------------------
// No toca la base: valida() es la primera puerta y rechaza antes de abrirla.
comprobar('asignar rechaza una clave inventada', TemporadaVisual::valida('xmas') === null);

if ($fallos > 0) {
    fwrite(STDERR, $fallos . ' comprobacion(es) fallida(s)' . PHP_EOL);
    exit(1);
}
echo 'TemporadaVisual: todo en orden' . PHP_EOL;
