<?php
declare(strict_types=1);

/**
 * Abre (o cancela) la ventana para enlazar un VideoLoop con una cabina.
 *
 * No manda nada a VideoLoop: deja escrito un permiso con caducidad contra el
 * codigo que VideoLoop ensena en su pantalla. Es VideoLoop quien pregunta, en
 * videoloop_enlace_entregar.php, y solo entonces recibe su cabina y su clave.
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

    if (($body['cancelar'] ?? false) === true) {
        echo json_encode(['ok' => true, 'data' => VideoLoop::cancelar($pdo, (int) $idMosi)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $minutos = filter_var($body['minutos'] ?? VideoLoop::MINUTOS_POR_DEFECTO, FILTER_VALIDATE_INT);
    if ($minutos === false || $minutos === null) {
        $minutos = VideoLoop::MINUTOS_POR_DEFECTO;
    }

    $data = VideoLoop::autorizar(
        $pdo,
        (int) $idMosi,
        (string) ($body['codigo'] ?? ''),
        (int) $minutos,
        Auth::id() ?? 0
    );
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_enlace_autorizar: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo abrir el enlace'], JSON_UNESCAPED_UNICODE);
}
