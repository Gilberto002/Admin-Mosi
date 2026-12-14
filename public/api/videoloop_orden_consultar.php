<?php
declare(strict_types=1);

/**
 * VideoLoop pregunta si hay algo para el.
 *
 * Aqui si se autentica, al contrario que en el enlace y el reporte: lo que se
 * entrega es una orden sobre sus archivos. Sin credencial, este endpoint le
 * contaria a cualquiera que video tiene puesto esta cabina y le aceptaria
 * borrarselo. La clave va en cabecera, como en el propio servidor de
 * VideoLoop, y nunca en la URL.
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

// Sin orden: la respuesta normal, muchas veces al dia.
$sinOrden = ['ok' => true, 'data' => ['orden' => null]];

try {
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    $clave = trim((string) ($_SERVER['HTTP_X_VIDEOLOOP_KEY'] ?? ''));

    if ($idMosi === false || $idMosi === null || $idMosi <= 0 || !VideoLoop::autenticar((int) $idMosi, $clave)) {
        // 200 y "no hay nada", nunca 401: VideoLoop no puede hacer nada
        // distinto con un 401 salvo reintentar en bucle, y un codigo de fallo
        // distinguiria una cabina enlazada de una que no lo esta.
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }
    $idMosi = (int) $idMosi;

    $orden = VideoLoop::ordenPendiente($idMosi, 'videoloop');
    if ($orden === null) {
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $data = [
        'tipo' => (string) $orden['tipo'],
        'nonce' => (string) $orden['nonce'],
        'nombre' => (string) $orden['nombre'],
        'modo' => (string) ($orden['modo'] ?? 'add'),
        'url' => null,
    ];

    if ($orden['tipo'] === 'cargar_video') {
        // La URL absoluta, porque VideoLoop no sabe donde vive el panel mas
        // alla de la direccion que trae configurada.
        $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $base = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($host !== '') {
            $data['url'] = $esquema . '://' . $host . rtrim($base, '/')
                . '/videoloop_video_descargar.php?id_mosi=' . $idMosi
                . '&nombre=' . rawurlencode((string) $orden['nombre']);
        }
    }

    echo json_encode(['ok' => true, 'data' => ['orden' => $data]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_orden_consultar: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'No disponible'], JSON_UNESCAPED_UNICODE);
}
