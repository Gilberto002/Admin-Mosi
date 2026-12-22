<?php
// public/api/planograma_editor_previa.php
// Vista previa del editor de planograma por arrastre.
//
// NO ESCRIBE NADA. Recibe los arrastres que se hicieron en la pantalla y
// devuelve que quedaria: que medicamento dispensa cada carril, que piezas
// viajan entre carriles y que vuelve a la sucursal.
//
// El navegador manda los MOVIMIENTOS, no el resultado: el estado se vuelve a
// leer aqui y se deriva con el mismo codigo que usa el paso que aplica
// (PlanogramaEditorAplicador::contexto + PlanogramaEditor::derivar). Si entre
// que alguien mira la pantalla y confirma la maquina cambio, se ve el cambio.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Vending\PlanogramaEditor;
use App\Vending\PlanogramaEditorAplicador;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body       = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
$idMaquina  = filter_var($body['id_maquina'] ?? null, FILTER_VALIDATE_INT);
$movimientos = is_array($body['movimientos'] ?? null) ? $body['movimientos'] : [];

if (!$idMaquina) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Falta la maquina.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Connection::get();
    if (!Auth::canAccessMachine($pdo, $idMaquina)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes acceso a esta maquina.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ctx = PlanogramaEditorAplicador::contexto($pdo, (int) $idMaquina);
    $d   = PlanogramaEditor::derivar($movimientos, $ctx['hoy'], $ctx['catalogo']);

    echo json_encode([
        'ok'   => true,
        'data' => [
            'carriles'  => $d['carriles'],
            'devueltos' => $d['devueltos'],
            // Lo que se surte: un arrastre desde la sucursal ademas carga el
            // carril hasta donde llegue.
            'cargas'    => $d['cargas'],
            'errores'   => $d['errores'],
            'avisos'    => PlanogramaEditor::avisos($d['carriles'], $ctx['hoy']),
            // Sin sucursal vinculada no hay a donde devolver piezas, y el
            // editor tiene que decirlo antes de que alguien arrastre nada.
            'sin_sucursal' => ($ctx['sucursales'][$idMaquina] ?? null) === null,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
