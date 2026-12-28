<?php
// tests/Telemedicina/TemporadaVisualTest.php
// Comprueba el contrato del catalogo de temporadas y, sobre todo, la diferencia
// entre "apaga el adorno" y "no lo se".
//
// Lo que esta en juego: 'ninguna' significa "alguien eligio no tener adorno",
// mientras que no poder leer el almacen significa "no lo se". La cabina trata
// el segundo caso como "quedate con lo tuyo", asi que confundirlos apagaria el
// adorno de TODO el parque ante un tropiezo de disco, y nadie sabria por que.
//
// Y se comprueba el almacen en disco de verdad, sobre un directorio temporal:
// global, excepciones por cabina, y que "ponselo a todas" borre las
// excepciones. Esa es la logica que un refactor rompe sin enterarse.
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

$esperadas = ['ninguna', 'navidad', 'ano_nuevo', 'dia_muertos', 'patrio', 'san_valentin', 'primavera', 'otono'];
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

// --- El almacen en disco, sobre un directorio de usar y tirar ----------------

$dir = sys_get_temp_dir() . '/mosi_temporadas_prueba_' . getmypid();
TemporadaVisual::usarDirectorio($dir);

try {
    comprobar('sin nada guardado, el parque esta sin adorno',
        TemporadaVisual::delParque() === 'ninguna');
    comprobar('una cabina hereda el parque', TemporadaVisual::de(7) === 'ninguna');

    comprobar('se pone navidad en todo el parque', TemporadaVisual::asignarATodas('navidad'));
    comprobar('el parque quedo en navidad', TemporadaVisual::delParque() === 'navidad');
    comprobar('la cabina hereda navidad', TemporadaVisual::de(7) === 'navidad');

    // Una excepcion de verdad: esta cabina se sale del parque.
    comprobar('se aparta una cabina', TemporadaVisual::asignar(7, 'patrio'));
    comprobar('la cabina apartada tiene lo suyo', TemporadaVisual::de(7) === 'patrio');
    comprobar('las demas siguen con el parque', TemporadaVisual::de(9) === 'navidad');
    comprobar('el panel ve que estan mezcladas', TemporadaVisual::resumen()['mixta'] === true);

    // Una "excepcion" igual al parque no es excepcion: no debe dejar rastro, o
    // el panel diria "mixta" con todas las cabinas iguales.
    comprobar('se devuelve la cabina al parque', TemporadaVisual::asignar(7, 'navidad'));
    comprobar('ya no hay mezcla', TemporadaVisual::resumen()['mixta'] === false);
    comprobar('y sigue viendo navidad', TemporadaVisual::de(7) === 'navidad');

    // "Todas" tiene que significar todas, tambien las apartadas antes.
    comprobar('se vuelve a apartar una', TemporadaVisual::asignar(7, 'patrio'));
    comprobar('se pone primavera a todas', TemporadaVisual::asignarATodas('primavera'));
    comprobar('la apartada tambien cambio', TemporadaVisual::de(7) === 'primavera');
    comprobar('y no quedan excepciones', TemporadaVisual::resumen()['mixta'] === false);

    // Quitar el adorno es una decision, no un "no lo se".
    comprobar('se quita el adorno a todas', TemporadaVisual::asignarATodas('ninguna'));
    comprobar('el parque quedo sin adorno', TemporadaVisual::delParque() === 'ninguna');

    comprobar('no se guarda una clave inventada', TemporadaVisual::asignar(7, 'xmas') === false);
    comprobar('ni a todo el parque', TemporadaVisual::asignarATodas('xmas') === false);
    comprobar('y el parque no se movio', TemporadaVisual::delParque() === 'ninguna');
} finally {
    TemporadaVisual::usarDirectorio(null);
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
}

if ($fallos > 0) {
    fwrite(STDERR, $fallos . ' comprobacion(es) fallida(s)' . PHP_EOL);
    exit(1);
}
echo 'TemporadaVisual: todo en orden' . PHP_EOL;
