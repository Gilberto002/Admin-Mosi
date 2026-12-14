<?php
declare(strict_types=1);

/**
 * Lo que la ficha pregunta cada pocos segundos: como va el enlace y que esta
 * reproduciendo VideoLoop. Solo lee.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Telemedicina\VideoLoop;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$idMosi = filter_var($_GET['id_mosi'] ?? null, FILTER_VALIDATE_INT);
if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    echo json_encode(['ok' => true, 'data' => VideoLoop::estado((int) $idMosi)], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_estado: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo consultar VideoLoop'], JSON_UNESCAPED_UNICODE);
}
