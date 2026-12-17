<?php
declare(strict_types=1);

/**
 * La cabina dice como le fue con el encargo del panel.
 *
 * Como mosi_orden_consultar.php: nunca responde 401 ni 403, porque las cabinas
 * en campo reaccionan mal a esos codigos. Lo que no se puede aceptar se
 * contesta con 200 y 'aceptado: false'.
 *
 * Lo que llega acaba pintado en el navegador de un tecnico, asi que no se
 * reenvia tal cual: campo por campo, con tipo y con tope.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\MosiApi;
use App\Telemedicina\TareaCabina;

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
$tipo = TareaCabina::tipoValido($body['tipo'] ?? null);

if ($serie === null || $nonce === '' || $tipo === null) {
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
    $crudo = is_array($body['datos'] ?? null) ? $body['datos'] : [];

    $datos = null;
    if ($error === null) {
        if ($tipo === TareaCabina::VIDEOLOOP_RESCATE) {
            $datos = [
                'encontrado' => !empty($crudo['encontrado']),
                'host' => DiagnosticoRed::texto($crudo['host'] ?? null, 45),
                'puerto' => DiagnosticoRed::entero($crudo['puerto'] ?? null, 1, 65535),
                // Como se encontro: la direccion que ya tenia, la que sugirio el
                // panel o la busqueda por difusion. Dice si la red deja pasar los
                // broadcast, que es justo lo que uno quiere saber la proxima vez.
                'via' => DiagnosticoRed::texto($crudo['via'] ?? null, 20),
                'detalle' => DiagnosticoRed::texto($crudo['detalle'] ?? null, 200),
            ];
        } else {
            // correo_estado y correo_configurar contestan lo mismo: si quedo
            // configurado y con que cuenta. La contrasena no vuelve nunca.
            $datos = [
                'configurado' => !empty($crudo['configurado']),
                'usuario' => DiagnosticoRed::texto($crudo['usuario'] ?? null, 160),
                'servidor' => DiagnosticoRed::texto($crudo['servidor'] ?? null, 120),
                'detalle' => DiagnosticoRed::texto($crudo['detalle'] ?? null, 200),
            ];
        }
    }

    $aceptado = TareaCabina::reportar($serie, $nonce, $datos, $error);
    echo json_encode(['ok' => true, 'data' => ['aceptado' => $aceptado]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio de tareas no disponible'], JSON_UNESCAPED_UNICODE);
}
