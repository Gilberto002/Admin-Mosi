<?php
declare(strict_types=1);

/**
 * Borra un video guardado en el servidor para esa cabina.
 *
 * Solo el del servidor. Lo que tenga puesto VideoLoop no se toca desde aqui:
 * eso es una orden y va por videoloop_orden_crear.php.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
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

    $borrado = VideoLoop::borrarVideoGuardado((int) $idMosi, (string) ($body['nombre'] ?? ''));
    if (!$borrado) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ese video ya no esta guardado en el servidor'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => VideoLoop::estado((int) $idMosi)], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_video_borrar: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo borrar el video'], JSON_UNESCAPED_UNICODE);
}
