<?php
declare(strict_types=1);

/**
 * Le encarga algo a VideoLoop: ponerle un video, o quitarselo.
 *
 * No se le manda nada: se deja escrita la orden y la recoge el que la tenga
 * que ejecutar -- VideoLoop mismo, o la cabina haciendo de puente por la red
 * local cuando ese VideoLoop no sale a internet.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Telemedicina\VideoLoop;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

try {
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    $data = VideoLoop::encargar($pdo, (int) $idMosi, (string) ($body['tipo'] ?? ''), [
        'nombre' => $body['nombre'] ?? null,
        'modo' => $body['modo'] ?? 'add',
        'ejecutor' => $body['ejecutor'] ?? 'videoloop',
    ]);

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_orden_crear: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo dejar la orden'], JSON_UNESCAPED_UNICODE);
}
