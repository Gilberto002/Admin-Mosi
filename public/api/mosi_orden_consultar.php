<?php
declare(strict_types=1);

/**
 * La cabina pregunta: "¿hay algo para mi?". Cada 30 segundos.
 *
 * Es la unica via por la que el panel puede pedirle algo a una MOSI: la cabina
 * esta detras del NAT de la clinica y nadie la puede llamar desde fuera.
 *
 * Por eso es deliberadamente barato: ni escribe en la base, ni recorre el
 * esquema, ni abre transaccion. Un SELECT por indice para identificar la
 * cabina y mirar si existe un archivo.
 *
 * Y nunca, bajo ninguna circunstancia, responde 401 o 403. Las cabinas que hay
 * instaladas borran su activacion al recibir cualquiera de los dos, y hay que
 * ir fisicamente al equipo a reactivarlo. Un token que no cuadra aqui recibe
 * "no hay ordenes para ti", que ademas es la verdad: sin credencial valida no
 * hay nada que entregar.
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

$sinOrden = ['ok' => true, 'data' => ['orden' => null]];
$body = json_decode((string) file_get_contents('php://input'), true);
$serie = DiagnosticoRed::serieValida(is_array($body) ? ($body['numero_serie'] ?? null) : null);

if ($serie === null) {
    echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (MosiApi::autenticarLigero(Connection::get(), $serie) === null) {
        // Token invalido o revocado. Se contesta 200 a proposito: ver cabecera.
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!DiagnosticoRed::tomar($serie)) {
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => true, 'data' => ['orden' => ['tipo' => 'log_red']]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // Un fallo del servidor es 503: reintentable, y sobre todo no 401.
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio de ordenes no disponible'], JSON_UNESCAPED_UNICODE);
}
