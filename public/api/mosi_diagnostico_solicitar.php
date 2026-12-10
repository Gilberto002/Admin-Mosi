<?php
declare(strict_types=1);

/**
 * El tecnico pide, desde el panel, el diagnostico de red de una MOSI.
 *
 * No devuelve la medicion: deja la orden escrita y devuelve un nonce. La
 * cabina la recogera en su siguiente sondeo -- hasta 30 segundos -- medira, y
 * el panel la lee despues con mosi_diagnostico_estado.php.
 *
 * Nada de esto pasa por la base de datos. Lo unico que se consulta ahi es a
 * que numero de serie corresponde el id_mosi que mando el navegador.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\DiagnosticoRed;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];

try {
    $serie = DiagnosticoRed::serieValida($body['numero_serie'] ?? null);
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);

    if ($serie === null && $idMosi !== false && $idMosi !== null) {
        $stmt = Connection::get()->prepare('SELECT numero_serie FROM vendingm.telemedicina_mosi WHERE id_mosi=:id');
        $stmt->execute(['id' => (int) $idMosi]);
        $serie = DiagnosticoRed::serieValida($stmt->fetchColumn());
    }
    if ($serie === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el numero de serie de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $registro = DiagnosticoRed::solicitar($serie, Auth::id());
    echo json_encode(['ok' => true, 'data' => [
        'serie' => $serie,
        'nonce' => $registro['nonce'] ?? null,
        'estado' => $registro['estado'] ?? DiagnosticoRed::PENDIENTE,
        'espera_maxima_segundos' => DiagnosticoRed::ESPERA_RECOGIDA_SEGUNDOS,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_diagnostico_solicitar')], JSON_UNESCAPED_UNICODE);
}
