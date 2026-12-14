<?php
declare(strict_types=1);

/**
 * La cabina entrega la medicion de red que se le pidio.
 *
 * NADA DE ESTO SE GUARDA EN LA BASE DE DATOS. Ni ahora ni con un campo nuevo
 * ni "por si acaso". La IP publica, la MAC y los anchos de banda son ciertos
 * durante unos minutos; archivarlos solo produce tablas enormes de datos que
 * ya no describen nada. Van a un archivo que se borra solo en cinco minutos,
 * el tiempo de que el tecnico los vea en pantalla.
 *
 * Como mosi_orden_consultar.php: nunca responde 401 ni 403, porque las
 * cabinas en campo se desactivan solas al recibirlos.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\MosiApi;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = (string) file_get_contents('php://input');
if (strlen($raw) > 65536) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'Reporte demasiado grande'], JSON_UNESCAPED_UNICODE);
    exit;
}
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];

$serie = DiagnosticoRed::serieValida($body['numero_serie'] ?? null);
$nonce = preg_replace('/[^a-f0-9]/', '', strtolower(trim((string) ($body['nonce'] ?? '')))) ?? '';

if ($serie === null || $nonce === '') {
    echo json_encode(['ok' => true, 'data' => ['aceptado' => false, 'motivo' => 'peticion incompleta']], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $mosi = MosiApi::autenticarLigero(Connection::get(), $serie);
    if ($mosi === null) {
        echo json_encode(['ok' => true, 'data' => ['aceptado' => false, 'motivo' => 'credencial no valida']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $error = DiagnosticoRed::texto($body['error'] ?? null, 300);
    $datos = $error !== null ? null : DiagnosticoRed::medicionNormalizada($body['datos'] ?? $body['medicion'] ?? null);
    if ($error === null && $datos === null) {
        $error = 'La cabina no devolvio ninguna medicion.';
    }

    $aceptado = DiagnosticoRed::reportar($serie, $nonce, $datos, $error);
    echo json_encode(['ok' => true, 'data' => [
        'aceptado' => $aceptado,
        // Si no se acepto es que el tecnico ya pidio otro diagnostico o el
        // plazo vencio. La cabina no tiene que reintentar.
        'motivo' => $aceptado ? null : 'la peticion ya no estaba vigente',
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio de diagnostico no disponible'], JSON_UNESCAPED_UNICODE);
}
