<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Maquinas\LogMaquina;

Auth::requireLogin();
header('Content-Type: application/json; charset=utf-8');

$idMaquina = filter_input(INPUT_GET, 'id_maquina', FILTER_VALIDATE_INT);
if (!$idMaquina) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Falta id_maquina']);
    exit;
}

try {
    $pdo = Connection::get();
    if (!Auth::canAccessMachine($pdo, (int) $idMaquina)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes acceso a esta maquina']);
        exit;
    }

    LogMaquina::asegurarTabla($pdo);
    $stmt = $pdo->prepare(
        "SELECT TOP 50 id_log, evento_id, nivel, categoria, mensaje, contexto_json,
                CONVERT(NVARCHAR(40), fecha_dispositivo, 127) AS fecha_dispositivo,
                CONVERT(NVARCHAR(33), fecha_recepcion, 126) AS fecha_recepcion
         FROM vendingm.maquina_logs
         WHERE id_maquina = :id_maquina
         ORDER BY fecha_recepcion DESC, id_log DESC"
    );
    $stmt->execute(['id_maquina' => (int) $idMaquina]);

    $logs = array_map(static function (array $fila): array {
        $fila['id_log'] = (int) $fila['id_log'];
        $fila['contexto'] = $fila['contexto_json'] !== null
            ? json_decode((string) $fila['contexto_json'], true)
            : null;
        unset($fila['contexto_json']);
        return $fila;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    echo json_encode(['ok' => true, 'data' => $logs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')]);
}
