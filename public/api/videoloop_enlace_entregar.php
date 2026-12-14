<?php
declare(strict_types=1);

/**
 * Lo que pregunta VideoLoop mientras no esta enlazado.
 *
 * Va sin autenticacion, y tiene que ser asi: un VideoLoop sin enlazar no tiene
 * con que autenticarse. Lo que lo sostiene no es una credencial, sino que no
 * entrega nada mientras un administrador no haya abierto una ventana contra el
 * codigo que ese VideoLoop concreto ensena en su pantalla.
 *
 * Por defecto no entrega nada, y su "no" es el mismo en todos los casos:
 * codigo que no existe, ventana caducada o peticion sin codigo. Distinguirlos
 * convertiria esto en un buscador de codigos validos.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\VideoLoop;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$nada = static function (): void {
    echo json_encode(['ok' => true, 'data' => ['enlazado' => false]], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

$texto = static function ($valor, int $largo): string {
    if (!is_scalar($valor)) {
        return '';
    }
    $limpio = preg_replace('/[\x00-\x1f\x7f]/u', '', trim((string) $valor)) ?? '';
    return mb_substr($limpio, 0, $largo);
};

$codigo = $texto($body['codigo'] ?? null, 32);
if ($codigo === '') {
    $nada();
}

try {
    $entrega = VideoLoop::entregar(
        Connection::get(),
        $codigo,
        ['device_id' => $texto($body['device_id'] ?? null, 100)]
    );
    if ($entrega === null) {
        $nada();
    }
    echo json_encode([
        'ok' => true,
        'data' => ['enlazado' => true, 'id_mosi' => $entrega['id_mosi'], 'clave' => $entrega['clave']],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // 503 y no 401: un fallo nuestro no puede parecerse a un rechazo, o
    // VideoLoop dejaria de preguntar creyendo que no esta autorizado.
    error_log('videoloop_enlace_entregar: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'No disponible'], JSON_UNESCAPED_UNICODE);
}
