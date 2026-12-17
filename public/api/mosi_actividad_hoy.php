<?php
declare(strict_types=1);

/**
 * Actividad de HOY de una cabina, para los contadores de la vista de nodos.
 *
 * El directorio ya trae los tres numeros (telemetria, teleconsultas y cortes);
 * esto es lo que hay detras de cada uno, y solo se pide cuando alguien toca la
 * esfera. Asi el listado del parque sigue siendo una consulta y no se arrastran
 * cientos de filas que casi nunca se miran.
 *
 * El corte del dia es la medianoche del servidor, el mismo CAST(... AS DATE) que
 * usa el conteo del directorio: si fueran criterios distintos, la esfera diria
 * una cosa y su listado otra.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\MosiApi;

Auth::requireLogin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const TOPE_FILAS = 60;

try {
    $idMosi = filter_input(INPUT_GET, 'id_mosi', FILTER_VALIDATE_INT) ?: 0;
    $tipo = strtolower(trim((string) ($_GET['tipo'] ?? '')));
    if ($idMosi <= 0 || !in_array($tipo, ['telemetria', 'consultas', 'cortes'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Falta la cabina o el tipo de actividad.']);
        exit;
    }

    $pdo = Connection::get();
    MosiApi::asegurarTablas($pdo);

    if ($tipo === 'telemetria') {
        $sql = 'SELECT TOP ' . TOPE_FILAS . ' CONVERT(NVARCHAR(33), fecha_recepcion, 126) AS cuando,
                       version_name, tipo_conexion, internet_disponible
                FROM vendingm.telemedicina_mosi_telemetria
                WHERE id_mosi = :id AND fecha_recepcion >= CAST(SYSDATETIME() AS DATE)
                ORDER BY fecha_recepcion DESC, id_telemetria DESC';
    } else {
        $codigo = $tipo === 'consultas' ? 'TELEMEDICINA_INICIO' : 'RED_INTERMITENCIA';
        $sql = 'SELECT TOP ' . TOPE_FILAS . " CONVERT(NVARCHAR(33), fecha_evento, 126) AS cuando,
                       sesion_id, payload_json, mensaje
                FROM vendingm.telemedicina_mosi_eventos
                WHERE id_mosi = :id AND codigo = '{$codigo}'
                  AND fecha_evento >= CAST(SYSDATETIME() AS DATE)
                ORDER BY fecha_evento DESC, id_evento DESC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $idMosi]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'tipo' => $tipo,
        'tope' => TOPE_FILAS,
        'data' => $filas,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_actividad_hoy')]);
}
