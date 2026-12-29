<?php
// tests/Vending/RecargaEmergenciaTest.php
// Comprueba la decision pura de la recarga de emergencia: que carril se
// recarga, con que lote y cuantas piezas. No toca BD (planificar() es pura).
//
// Lo que esta en juego: la recarga sube el carril a su cupo reusando SU
// propio lote. Si elige mal el lote (p. ej. el de un producto anterior tras
// un cambio de carril), reviviria existencia de algo que ya no esta ahi; si
// calcula mal el faltante, deja el carril corto o lo pasa de su cupo.
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/autoload.php';

use App\Vending\RecargaEmergencia;

$fallos = 0;
function comprobar(string $caso, bool $ok, string $detalle = ''): void
{
    global $fallos;
    if (!$ok) {
        $fallos++;
        fwrite(STDERR, 'FALLO ' . $caso . ($detalle !== '' ? ': ' . $detalle : '') . PHP_EOL);
    }
}

function carril(array $extra): array
{
    return array_merge([
        'id_carril'      => 1,
        'id_maquina'     => 10,
        'cabina'         => 'maestra',
        'numero_carril'  => 1,
        'id_producto'    => 100,
        'nombre'         => 'PARACETAMOL',
        'stock'          => 0,
        'capacidad'      => 10,
        'id_lote_actual' => null,
        'lotes'          => [],
    ], $extra);
}

function lote(int $id, string $cad, int $cant, int $prod = 100, string $num = 'L1'): array
{
    return ['id_lote' => $id, 'id_producto' => $prod, 'numero_lote' => $num, 'fecha_caducidad' => $cad, 'cantidad' => $cant];
}

// 1) Carril a tope: omitido, no se recarga.
$p = RecargaEmergencia::planificar([carril(['stock' => 10, 'capacidad' => 10, 'lotes' => [lote(5, '2027-01-01', 10)]])]);
comprobar('a tope: 0 recargas', $p['recargas'] === [], (string) count($p['recargas']));
comprobar('a tope: 1 omitido', count($p['omitidos']) === 1);
comprobar('a tope: motivo', isset($p['omitidos'][0]['motivo']) && str_contains($p['omitidos'][0]['motivo'], 'a tope'), $p['omitidos'][0]['motivo'] ?? '');

// 2) Deficit con id_lote_actual valido: recarga ese lote, piezas = cap - stock.
$p = RecargaEmergencia::planificar([carril([
    'stock' => 3, 'capacidad' => 10, 'id_lote_actual' => 7,
    'lotes' => [lote(7, '2027-06-01', 3)],
])]);
comprobar('deficit: 1 recarga', count($p['recargas']) === 1, (string) count($p['recargas']));
comprobar('deficit: lote correcto', ($p['recargas'][0]['id_lote'] ?? 0) === 7, (string) ($p['recargas'][0]['id_lote'] ?? 0));
comprobar('deficit: piezas = 7', ($p['recargas'][0]['piezas'] ?? 0) === 7, (string) ($p['recargas'][0]['piezas'] ?? 0));

// 3) Sin id_lote_actual: toma el de caducidad MAS LEJANA (fisicamente mas fresco) del producto.
$p = RecargaEmergencia::planificar([carril([
    'stock' => 2, 'capacidad' => 10, 'id_lote_actual' => null,
    'lotes' => [lote(1, '2027-01-01', 1), lote(2, '2028-12-01', 1)],
])]);
comprobar('sin actual: toma el mas fresco', ($p['recargas'][0]['id_lote'] ?? 0) === 2, (string) ($p['recargas'][0]['id_lote'] ?? 0));
comprobar('sin actual: piezas = 8', ($p['recargas'][0]['piezas'] ?? 0) === 8, (string) ($p['recargas'][0]['piezas'] ?? 0));

// 4) Carril sin producto: se ignora por completo (ni recarga ni omitido).
$p = RecargaEmergencia::planificar([carril(['id_producto' => null, 'stock' => 0, 'lotes' => []])]);
comprobar('sin producto: ignorado', $p['recargas'] === [] && $p['omitidos'] === [], 'r=' . count($p['recargas']) . ' o=' . count($p['omitidos']));

// 5) Deficit pero sin lotes del producto: omitido "sin lote propio".
$p = RecargaEmergencia::planificar([carril(['stock' => 0, 'capacidad' => 10, 'lotes' => []])]);
comprobar('sin lotes: 0 recargas', $p['recargas'] === []);
comprobar('sin lotes: omitido sin-lote', isset($p['omitidos'][0]['motivo']) && str_contains($p['omitidos'][0]['motivo'], 'sin lote'), $p['omitidos'][0]['motivo'] ?? '');

// 6) id_lote_actual apunta a lote de OTRO producto (cambio de carril viejo):
//    no lo usa; toma el del producto ACTUAL.
$p = RecargaEmergencia::planificar([carril([
    'id_producto' => 100, 'stock' => 1, 'capacidad' => 6, 'id_lote_actual' => 99,
    'lotes' => [lote(99, '2029-01-01', 0, 555), lote(3, '2027-03-01', 1, 100)],
])]);
comprobar('otro producto: ignora el ajeno', ($p['recargas'][0]['id_lote'] ?? 0) === 3, (string) ($p['recargas'][0]['id_lote'] ?? 0));
comprobar('otro producto: piezas = 5', ($p['recargas'][0]['piezas'] ?? 0) === 5, (string) ($p['recargas'][0]['piezas'] ?? 0));

// 7) Esclava con capacidad propia: etiqueta E- y piezas por su cupo.
$p = RecargaEmergencia::planificar([carril([
    'cabina' => 'esclava', 'numero_carril' => 4, 'stock' => 5, 'capacidad' => 12, 'id_lote_actual' => 8,
    'lotes' => [lote(8, '2027-09-01', 5)],
])]);
comprobar('esclava: etiqueta E-4', ($p['recargas'][0]['etiqueta'] ?? '') === 'E-4', $p['recargas'][0]['etiqueta'] ?? '');
comprobar('esclava: piezas = 7', ($p['recargas'][0]['piezas'] ?? 0) === 7, (string) ($p['recargas'][0]['piezas'] ?? 0));

if ($fallos === 0) {
    echo 'RecargaEmergenciaTest: OK (todos los casos)' . PHP_EOL;
    exit(0);
}
fwrite(STDERR, "RecargaEmergenciaTest: {$fallos} fallo(s)" . PHP_EOL);
exit(1);
