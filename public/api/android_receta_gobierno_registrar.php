<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Api\AndroidApi;
use App\Database\Connection;
use App\Gobierno\RecetasGobiernoClient;
use App\Maquinas\SegmentoMaquina;

AndroidApi::requirePost();
$body = AndroidApi::body();

function uuidGobiernoRegistro(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

try {
    $pdo = Connection::get();
    RecetasGobiernoClient::asegurarTablas($pdo);

    $maquina = AndroidApi::autenticar($pdo, $body);
    SegmentoMaquina::requerir($maquina, SegmentoMaquina::GOBIERNO);
    $idMaquina = (int) ($maquina['id_maquina'] ?? 0);

    $folio = trim((string) ($body['folio'] ?? ''));
    $recetaId = trim((string) ($body['receta_id'] ?? ''));
    $requestId = trim((string) ($body['request_id'] ?? ''));
    $idempotencyKey = trim((string) ($body['idempotency_key'] ?? $requestId)) ?: uuidGobiernoRegistro();
    $correlationId = trim((string) ($body['correlation_id'] ?? '')) ?: uuidGobiernoRegistro();
    $fechaRegistro = trim((string) ($body['fecha_registro_maquina'] ?? '')) ?: null;
    $maquinaGobierno = $body['maquina_gobierno'] ?? ($_ENV['GOBIERNO_RECETAS_MAQUINA_ID'] ?? ($maquina['codigo_interno'] ?? $idMaquina));
    $medicamentos = is_array($body['medicamentos_surtidos'] ?? null) ? $body['medicamentos_surtidos'] : [];

    if ($recetaId === '' || !$medicamentos) {
        AndroidApi::responder(['ok' => false, 'error' => 'Falta receta_id o medicamentos_surtidos'], 422);
    }

    $normalizados = [];
    foreach ($medicamentos as $idx => $med) {
        if (!is_array($med)) {
            AndroidApi::responder(['ok' => false, 'error' => "Medicamento invalido en posicion {$idx}"], 422);
        }
        $clave = trim((string) ($med['cve_medicamento'] ?? ''));
        $nombre = trim((string) ($med['nombre_medicamento'] ?? ''));
        $solicitada = filter_var($med['cantidad_solicitada'] ?? null, FILTER_VALIDATE_INT);
        $entregada = filter_var($med['cantidad_entregada'] ?? null, FILTER_VALIDATE_INT);
        $lote = trim((string) ($med['lote'] ?? ''));
        $resultado = trim((string) ($med['resultado'] ?? ''));

        if ($clave === '' || $nombre === '' || $solicitada === false || $entregada === false || $lote === '' || $resultado === '') {
            AndroidApi::responder(['ok' => false, 'error' => "Faltan campos en medicamentos_surtidos.{$idx}"], 422);
        }
        if (!in_array($resultado, ['Entregado', 'No disponible', 'Parcial', 'Rechazado'], true)) {
            AndroidApi::responder(['ok' => false, 'error' => "resultado invalido en medicamentos_surtidos.{$idx}"], 422);
        }
        if ($solicitada < 0 || $entregada < 0 || $entregada > $solicitada) {
            AndroidApi::responder(['ok' => false, 'error' => "Cantidades invalidas en medicamentos_surtidos.{$idx}"], 422);
        }

        $normalizados[] = [
            'cve_medicamento' => $clave,
            'nombre_medicamento' => $nombre,
            'cantidad_solicitada' => (int) $solicitada,
            'cantidad_entregada' => (int) $entregada,
            'lote' => $lote,
            'resultado' => $resultado,
        ];
    }

    $client = new RecetasGobiernoClient($pdo);
    $previo = $client->eventoPrevio($requestId);
    if ($previo) {
        AndroidApi::responder($previo);
    }

    $gobierno = $client->registrar($maquinaGobierno, $recetaId, $normalizados, $idempotencyKey, $correlationId, $fechaRegistro);
    $httpStatus = (int) $gobierno['status'];
    $gobBody = $gobierno['body'];

    $ok = $httpStatus >= 200 && $httpStatus < 300 && !isset($gobBody['error']);
    $payload = [
        'ok' => $ok,
        'error' => $ok ? null : ($gobBody['error']['message'] ?? 'Gobierno rechazo el registro'),
        'data' => [
            'folio' => $folio ?: null,
            'receta_id' => $recetaId,
            'gobierno' => $gobBody,
        ],
        'meta' => [
            'request_id' => $requestId ?: null,
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $correlationId,
            'http_status_gobierno' => $httpStatus,
            'duplicado' => false,
        ],
    ];
    if ($ok) {
        unset($payload['error']);
    }

    if ($ok || !(bool) ($gobBody['error']['retryable'] ?? false)) {
        $client->guardarEvento($requestId, 'registro', $folio ?: null, $recetaId, $idMaquina ?: null, $idempotencyKey, $correlationId, $body, $payload);
    }
    AndroidApi::responder($payload, $ok ? 200 : ($httpStatus >= 400 && $httpStatus < 600 ? $httpStatus : 502));
} catch (\Throwable $e) {
    AndroidApi::responder(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')], 500);
}
