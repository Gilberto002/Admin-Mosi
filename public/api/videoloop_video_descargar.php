<?php
declare(strict_types=1);

/**
 * Entrega el archivo de un video guardado.
 *
 * Existe porque storage/ no se sirve por web -- tiene su web.config que lo
 * deniega todo -- y eso es deliberado: si la carpeta fuera descargable,
 * cualquiera con la URL se llevaria lo que hay ahi dentro. Asi que el archivo
 * sale por aqui, y solo para quien tiene derecho a el:
 *
 *   - VideoLoop, con la clave con la que quedo enlazado a esa cabina.
 *   - La cabina, con su token, cuando hace de puente por la red local.
 *   - Un administrador con sesion abierta, para verlo o bajarselo.
 *
 * Las credenciales van en cabeceras y nunca en la URL: IIS escribe la query
 * string en sus registros, y una clave en el log de accesos es una clave
 * filtrada.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Telemedicina\MosiApi;
use App\Telemedicina\VideoLoop;

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

function noAutorizado(): never
{
    // 404 y no 403: quien no tiene derecho a este archivo tampoco tiene por
    // que enterarse de que existe.
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'No encontrado'], JSON_UNESCAPED_UNICODE);
    exit;
}

$idMosi = filter_var($_GET['id_mosi'] ?? null, FILTER_VALIDATE_INT);
if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
    noAutorizado();
}
$idMosi = (int) $idMosi;

try {
    $autorizado = false;

    $clave = trim((string) ($_SERVER['HTTP_X_VIDEOLOOP_KEY'] ?? ''));
    if ($clave !== '' && VideoLoop::autenticar($idMosi, $clave)) {
        $autorizado = true;
    }

    if (!$autorizado && trim((string) ($_SERVER['HTTP_X_MOSI_TOKEN'] ?? '')) !== '') {
        $mosi = MosiApi::autenticarLigero(Connection::get());
        $autorizado = is_array($mosi) && (int) $mosi['id_mosi'] === $idMosi;
    }

    // Mismo criterio que requireAdmin(): isAdmin() a secas dejaria pasar al
    // usuario del tablero de maquinas, que alli no entra.
    if (!$autorizado && Auth::isAdmin() && !Auth::isUsuarioMaquinasDashboard()) {
        $autorizado = true;
    }

    if (!$autorizado) {
        noAutorizado();
    }

    $ruta = VideoLoop::rutaVideo($idMosi, (string) ($_GET['nombre'] ?? ''));
    if ($ruta === null) {
        noAutorizado();
    }

    $nombre = basename($ruta);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($ruta));
    // El nombre va entre comillas y escapado: lleva espacios, y sin escapar
    // unas comillas en el nombre partirian la cabecera.
    header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $nombre) . '"');
    header('X-Content-Type-Options: nosniff');

    // Sin buffer: son cientos de megas y meterlos en memoria tumbaria el PHP.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    readfile($ruta);
} catch (Throwable $e) {
    error_log('videoloop_video_descargar: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'No disponible'], JSON_UNESCAPED_UNICODE);
}
