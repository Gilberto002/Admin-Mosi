<?php
// public/api/planograma_editor_aplicar.php
// Aplica lo que el editor de planograma derivo.
//
// ESCRIBE: reasigna carriles, mueve lotes entre ellos y devuelve a la
// sucursal las piezas del medicamento que deja un carril. Todo en una
// transaccion (ver PlanogramaEditorAplicador).
//
// El navegador manda los MOVIMIENTOS, igual que la vista previa, no el plan
// ya resuelto: el estado se relee y se deriva aqui. Asi no se puede aplicar
// un plan calculado sobre una maquina que ya cambio, ni fabricar uno a mano
// desde el navegador.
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

$body        = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
$idMaquina   = filter_var($body['id_maquina'] ?? null, FILTER_VALIDATE_INT);
$movimientos = is_array($body['movimientos'] ?? null) ? $body['movimientos'] : [];

if (!$idMaquina) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Falta la maquina.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($movimientos === []) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'No hay ningun cambio que aplicar.'], JSON_UNESCAPED_UNICODE);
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

    // UN MOVIMIENTO QUE YA NO VALE DETIENE TODO. En la vista previa un error
    // es informacion; aqui significa que el estado cambio entre medias, y
    // aplicar "lo que si se puede" dejaria un planograma que nadie reviso.
    if ($d['errores'] !== []) {
        http_response_code(409);
        echo json_encode([
            'ok'      => false,
            'error'   => 'La maquina cambio desde que se armo la vista previa: '
                       . $d['errores'][0]['motivo'] . ' Vuelve a revisar los cambios.',
            'errores' => $d['errores'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Una reposicion no cambia el planograma y aun asi hay algo que hacer:
    // surtir el carril. Mirar solo 'carriles' la habria rechazado.
    if ($d['carriles'] === [] && $d['cargas'] === []) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'No queda ningun cambio por aplicar.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $hecho = PlanogramaEditorAplicador::aplicar(
        $pdo,
        (int) $idMaquina,
        $d['carriles'],
        $d['devueltos'],
        $d['cargas'],
        $ctx['hoy'],
        $ctx['sucursales'],
        (string) (Auth::user()['email'] ?? ''),
        (int) Auth::id()
    );

    echo json_encode(['ok' => true, 'data' => $hecho], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
