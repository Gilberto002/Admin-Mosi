<?php
declare(strict_types=1);

/**
 * Quien ejecuto la orden dice como le fue.
 *
 * Lo escribe en el mismo archivo de la orden, contra el nonce: si entretanto
 * se encargo otra cosa, este resultado es el final de una tarea que ya no
 * interesa y se descarta en vez de pisar el estado de la que si.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\MosiApi;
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
    $nonce = trim((string) ($body['nonce'] ?? ''));
    if ($nonce === '') {
        echo json_encode(['ok' => true, 'data' => ['recibido' => false]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pedido = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    $pedido = ($pedido === false || $pedido === null || $pedido <= 0) ? null : (int) $pedido;

    $quien = null;
    $idMosi = null;

    $clave = trim((string) ($_SERVER['HTTP_X_VIDEOLOOP_KEY'] ?? ''));
    if ($clave !== '' && $pedido !== null && VideoLoop::autenticar($pedido, $clave)) {
        // VideoLoop si sabe con que cabina esta enlazado: lo guarda al enlazarse.
        $quien = 'videoloop';
        $idMosi = $pedido;
    } elseif (trim((string) ($_SERVER['HTTP_X_MOSI_TOKEN'] ?? '')) !== '') {
        // La cabina no conoce su id_mosi, solo su numero de serie. Se saca del
        // token, que es ademas la unica forma de que no pueda resolver la
        // orden de otra cabina diciendo un id cualquiera.
        $mosi = MosiApi::autenticarLigero(Connection::get());
        if (is_array($mosi) && ($pedido === null || (int) $mosi['id_mosi'] === $pedido)) {
            $quien = 'cabina';
            $idMosi = (int) $mosi['id_mosi'];
        }
    }

    if ($quien === null || $idMosi === null) {
        echo json_encode(['ok' => true, 'data' => ['recibido' => false]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    VideoLoop::resolverOrden(
        $idMosi,
        $nonce,
        (bool) ($body['ok'] ?? false),
        isset($body['detalle']) ? (string) $body['detalle'] : null,
        $quien
    );

    echo json_encode(['ok' => true, 'data' => ['recibido' => true]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_orden_resultado: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'No disponible'], JSON_UNESCAPED_UNICODE);
}
