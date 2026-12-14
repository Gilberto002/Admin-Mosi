<?php
declare(strict_types=1);

/**
 * El latido de VideoLoop: que esta reproduciendo, volumen y que videos tiene.
 *
 * Lo que llega es estado para mirar, no ordenes: nada de esto cambia la base
 * ni decide nada. Se guarda en disco, se muestra en la ficha y caduca solo.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Telemedicina\VideoLoop;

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
        // 200 y no 422: VideoLoop no puede hacer nada distinto con este error,
        // y un codigo de fallo lo haria reintentar en bucle.
        echo json_encode(['ok' => true, 'data' => ['recibido' => false]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    VideoLoop::reportar((int) $idMosi, $body);
    echo json_encode(['ok' => true, 'data' => ['recibido' => true]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_reportar: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'No disponible'], JSON_UNESCAPED_UNICODE);
}
