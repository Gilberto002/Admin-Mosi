<?php
declare(strict_types=1);

/**
 * La cabina pregunta: "¿hay algo para mi?". Cada 30 segundos.
 *
 * Esta es la unica via por la que el panel puede pedirle algo a una MOSI: la
 * cabina esta detras del NAT de la clinica y nadie la puede llamar desde
 * fuera. Asi que ella pregunta, y casi siempre la respuesta es que no.
 *
 * Por eso este endpoint es deliberadamente barato: ni escribe en la base, ni
 * recorre el esquema, ni abre transaccion. Un SELECT por indice para
 * identificar la cabina y una lectura de un archivo pequenio.
 *
 * Y nunca, bajo ninguna circunstancia, responde 401 o 403. Las cabinas que
 * hay instaladas hoy borran su activacion al recibir cualquiera de los dos, y
 * hay que ir fisicamente al equipo a reactivarlo. Un token que no cuadra aqui
 * se traduce en "no hay ordenes para ti", que es la verdad: sin credencial
 * valida no hay nada que entregar.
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

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];
$serie = DiagnosticoRed::serieValida($body['numero_serie'] ?? null);

$sinOrden = ['ok' => true, 'data' => ['orden' => null]];

if ($serie === null) {
    echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $mosi = MosiApi::autenticarLigero(Connection::get(), $serie);
    if ($mosi === null) {
        // Token invalido o revocado. Se contesta 200 a proposito: ver cabecera.
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $orden = DiagnosticoRed::tomar($serie);
    if ($orden === null) {
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => ['orden' => [
        'tipo' => 'diagnostico_red',
        'nonce' => (string) $orden['nonce'],
        'solicitado_en' => (int) $orden['solicitado_en'],
        // Cuanto tiempo tiene la cabina para medir y reportar antes de que a
        // nadie le sirva ya la respuesta.
        'vence_en_segundos' => DiagnosticoRed::ESPERA_RESPUESTA_SEGUNDOS,
    ]]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // Un fallo del servidor es 503: reintentable, y sobre todo no 401.
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio de ordenes no disponible'], JSON_UNESCAPED_UNICODE);
}
