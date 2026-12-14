<?php
declare(strict_types=1);

/**
 * Estado en vivo de una cabina, para que la ficha no haya que refrescarla.
 *
 * Solo lee. No autoriza, no cancela, no entrega codigos y no escribe nada --
 * ni en disco ni en la base. Existe porque la ficha pintaba el estado que
 * trajo la carga de la pagina y ahi se quedaba: una cabina podia reactivarse
 * sola delante de quien la estaba mirando y el panel seguia diciendo "Token
 * rechazado" hasta que alguien recargaba.
 *
 * Devuelve dos cosas que cambian solas: la ventana de reactivacion (si sigue
 * abierta, si la cabina ya recogio el codigo) y el estado de conexion que
 * pinta el distintivo de la cabecera.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Telemedicina\Reactivacion;
use App\Telemedicina\Schema;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$idMosi = filter_var($_GET['id_mosi'] ?? null, FILTER_VALIDATE_INT);
if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Connection::get();

    // El mismo CASE que usa mosi.php para el directorio. Repetirlo aqui es
    // feo, pero que la ficha y el directorio digan cosas distintas de la
    // misma cabina lo seria mas. Si uno cambia, el otro tambien.
    $sql = "SELECT CASE WHEN t.ultimo_rechazo_auth IS NOT NULL
                             AND t.ultimo_rechazo_auth >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME())
                        THEN 'rechazada'
                        WHEN t.ultima_conexion IS NULL THEN 'nunca_conectada'
                        WHEN t.ultima_conexion >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()) THEN 'online'
                        ELSE 'offline' END AS estado_conexion,
                   DATEDIFF(second, t.ultimo_rechazo_auth, SYSDATETIME()) AS segundos_desde_rechazo,
                   DATEDIFF(second, t.ultima_conexion, SYSDATETIME()) AS segundos_desde_conexion,
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_api_tokens tk
                     WHERE tk.id_mosi = t.id_mosi AND tk.revocado = 0) AS tokens_activos
            FROM vendingm.telemedicina_mosi t
            WHERE t.id_mosi = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => (int) $idMosi]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($fila === false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Esa cabina no existe'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'data' => [
            'estado_conexion' => $fila['estado_conexion'],
            'segundos_desde_rechazo' => $fila['segundos_desde_rechazo'] === null ? null : (int) $fila['segundos_desde_rechazo'],
            'segundos_desde_conexion' => $fila['segundos_desde_conexion'] === null ? null : (int) $fila['segundos_desde_conexion'],
            'tokens_activos' => (int) $fila['tokens_activos'],
            'reactivacion' => Reactivacion::estado($pdo, (int) $idMosi),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('mosi_reactivacion_estado: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo consultar el estado'], JSON_UNESCAPED_UNICODE);
}
