<?php
declare(strict_types=1);

/**
 * Sube un video al servidor, guardado por cabina.
 *
 * Aqui solo se guarda. Mandarselo a VideoLoop es otra cosa y va aparte, en
 * videoloop_orden_crear.php: separarlo permite subir una vez y mandarlo las
 * veces que haga falta, y sobre todo que una subida de cientos de megas no se
 * pierda porque el equipo estaba apagado.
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

/**
 * Un POST que supera post_max_size llega con $_POST y $_FILES vacios y sin
 * ningun codigo de error: PHP descarta el cuerpo antes de que este archivo
 * exista. Sin este aviso, el navegador veria "hace falta el id de la MOSI" y
 * nadie relacionaria eso con el tamanio del archivo.
 */
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    http_response_code(413);
    echo json_encode([
        'ok' => false,
        'error' => 'El archivo supera lo que acepta el servidor. Hay que subir upload_max_filesize y post_max_size en el PHP de produccion.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $idMosi = filter_var($_POST['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $archivo = $_FILES['video'] ?? null;
    if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $codigo = is_array($archivo) ? (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        $porQue = match ($codigo) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                'El archivo supera lo que acepta el servidor. Hay que subir upload_max_filesize y post_max_size en el PHP de produccion.',
            UPLOAD_ERR_PARTIAL => 'La subida se corto a medias. Hay que volver a intentarlo.',
            UPLOAD_ERR_NO_FILE => 'No llego ningun archivo.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir el archivo temporal.',
            default => 'No se pudo recibir el archivo.',
        };
        http_response_code($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE ? 413 : 422);
        echo json_encode(['ok' => false, 'error' => $porQue], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ((int) ($archivo['size'] ?? 0) > VideoLoop::BYTES_MAXIMOS) {
        http_response_code(413);
        echo json_encode([
            'ok' => false,
            'error' => sprintf('El video pasa de %d MB.', (int) (VideoLoop::BYTES_MAXIMOS / 1048576)),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    $nombre = VideoLoop::guardarVideo($pdo, (int) $idMosi, (string) $archivo['tmp_name'], (string) ($archivo['name'] ?? ''));

    echo json_encode([
        'ok' => true,
        'data' => ['nombre' => $nombre] + VideoLoop::estado((int) $idMosi),
    ], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('videoloop_video_subir: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo guardar el video'], JSON_UNESCAPED_UNICODE);
}
