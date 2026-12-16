<?php
declare(strict_types=1);

/**
 * El panel mira como va el encargo que hizo. Lo llama cada pocos segundos
 * mientras la ficha espera, igual que el diagnostico de red.
 *
 * Nunca devuelve los datos de ida: ahi es donde viaja la contrasena del
 * correo, y regresarsela al navegador que la mando no aporta nada.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Security\Security;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\TareaCabina;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $serie = DiagnosticoRed::serieValida($_GET['numero_serie'] ?? null);
    if ($serie === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el numero de serie de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $tipo = TareaCabina::tipoValido($_GET['tipo'] ?? null);
    $nonce = trim((string) ($_GET['nonce'] ?? ''));
    $registro = TareaCabina::leer($serie, $tipo, $nonce === '' ? null : $nonce);
    echo json_encode(['ok' => true, 'data' => $registro], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_tarea_estado')], JSON_UNESCAPED_UNICODE);
}
