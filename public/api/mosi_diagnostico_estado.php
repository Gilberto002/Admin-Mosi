<?php
declare(strict_types=1);

/**
 * El panel pregunta como va el diagnostico que pidio. Lo llama cada 2 s
 * mientras el modal esta abierto.
 *
 * Solo lee el archivo efimero. Cero base de datos.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Security\Security;
use App\Telemedicina\DiagnosticoRed;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $serie = DiagnosticoRed::serieValida($_GET['serie'] ?? null);
    if ($serie === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el numero de serie'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $nonce = trim((string) ($_GET['nonce'] ?? ''));
    $nonce = $nonce === '' ? null : (preg_replace('/[^a-f0-9]/', '', strtolower($nonce)) ?: null);

    $registro = DiagnosticoRed::leer($serie, $nonce);
    echo json_encode(['ok' => true, 'data' => [
        'serie' => $serie,
        'estado' => $registro['estado'] ?? DiagnosticoRed::VENCIDA,
        'solicitado_en' => $registro['solicitado_en'] ?? null,
        'tomada_en' => $registro['tomada_en'] ?? null,
        'respondido_en' => $registro['respondido_en'] ?? null,
        'datos' => $registro['datos'] ?? null,
        'error' => $registro['error'] ?? null,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_diagnostico_estado')], JSON_UNESCAPED_UNICODE);
}
