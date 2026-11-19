<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Maquinas\ConexionMaquina;
use App\Dispensacion\SalidaRegistrador;

Auth::requireLogin();
header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Connection::get();
    ConexionMaquina::asegurarColumnas($pdo);
    SalidaRegistrador::asegurarTablas($pdo);

    $paramsMaquinas = [];
    $scopeMaquinas = Auth::machineScope('m', $paramsMaquinas);
    $stmtMaquinas = $pdo->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN m.ultima_conexion >= DATEADD(minute, -10, SYSDATETIME()) THEN 1 ELSE 0 END) AS online,
            SUM(CASE WHEN m.ultima_conexion IS NOT NULL AND m.ultima_conexion < DATEADD(minute, -10, SYSDATETIME()) THEN 1 ELSE 0 END) AS offline,
            SUM(CASE WHEN m.ultima_conexion IS NULL THEN 1 ELSE 0 END) AS nunca_conectadas
         FROM vendingm.maquinas m
         WHERE m.id_estatus <> 3 {$scopeMaquinas}"
    );
    $stmtMaquinas->execute($paramsMaquinas);
    $maquinas = $stmtMaquinas->fetch(PDO::FETCH_ASSOC) ?: [];

    $paramsDesconectadas = [];
    $scopeDesconectadas = Auth::machineScope('m', $paramsDesconectadas);
    $stmtDesconectadas = $pdo->prepare(
        "SELECT TOP 6 m.id_maquina, m.numero_serie, m.nombre_maquina, m.nombre_ubicacion,
                m.ultima_conexion, m.tipo_conexion, m.version_app,
                CASE WHEN m.ultima_conexion IS NULL THEN 'nunca_conectada' ELSE 'offline' END AS estado_conexion,
                DATEDIFF(minute, m.ultima_conexion, SYSDATETIME()) AS minutos_desde_conexion
         FROM vendingm.maquinas m
         WHERE m.id_estatus <> 3
           AND (m.ultima_conexion IS NULL OR m.ultima_conexion < DATEADD(minute, -10, SYSDATETIME()))
           {$scopeDesconectadas}
         ORDER BY CASE WHEN m.ultima_conexion IS NULL THEN 0 ELSE 1 END, m.ultima_conexion ASC"
    );
    $stmtDesconectadas->execute($paramsDesconectadas);

    $paramsRecetas = [];
    $scopeRecetas = Auth::machineScope('m', $paramsRecetas);
    $stmtRecetas = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN r.fecha_creacion >= CAST(SYSDATETIME() AS date) THEN 1 ELSE 0 END) AS creadas_hoy,
            SUM(CASE WHEN r.id_estatus = 1 THEN 1 ELSE 0 END) AS pendientes,
            SUM(CASE WHEN r.id_estatus = 3 THEN 1 ELSE 0 END) AS en_proceso,
            SUM(CASE WHEN r.id_estatus = 2 AND r.fecha_entregada >= CAST(SYSDATETIME() AS date) THEN 1 ELSE 0 END) AS entregadas_hoy,
            SUM(CASE WHEN r.id_estatus IN (4, 5) AND r.fecha_creacion >= CAST(SYSDATETIME() AS date) THEN 1 ELSE 0 END) AS incidencias_hoy
         FROM vendingm.recetas r
         INNER JOIN vendingm.maquinas m ON m.id_maquina = r.id_maquina
         WHERE 1 = 1 {$scopeRecetas}"
    );
    $stmtRecetas->execute($paramsRecetas);
    $recetas = $stmtRecetas->fetch(PDO::FETCH_ASSOC) ?: [];

    $paramsSalidas = [];
    $scopeSalidas = Auth::machineScope('m', $paramsSalidas);
    $stmtSalidas = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN ms.id_tipo_movimiento = 1 AND ms.fecha_movimiento >= CAST(SYSDATETIME() AS date) THEN ms.cantidad ELSE 0 END) AS piezas_hoy,
            SUM(CASE WHEN ms.id_tipo_movimiento = 1 AND ms.fecha_movimiento >= DATEADD(day, -7, SYSDATETIME()) THEN ms.cantidad ELSE 0 END) AS piezas_7d,
            SUM(CASE WHEN ms.id_tipo_movimiento IN (2, 3, 5) AND ms.fecha_movimiento >= CAST(SYSDATETIME() AS date) THEN ms.cantidad ELSE 0 END) AS mermas_hoy
         FROM vendingm.movimientos_salida ms
         INNER JOIN vendingm.maquinas m ON m.id_maquina = ms.id_maquina
         WHERE 1 = 1 {$scopeSalidas}"
    );
    $stmtSalidas->execute($paramsSalidas);
    $salidas = $stmtSalidas->fetch(PDO::FETCH_ASSOC) ?: [];

    $paramsTendencia = [];
    $scopeTendencia = Auth::machineScope('m', $paramsTendencia);
    $stmtTendencia = $pdo->prepare(
        "SELECT CONVERT(varchar(10), ms.fecha_movimiento, 23) AS dia,
                SUM(ms.cantidad) AS piezas,
                COUNT(DISTINCT ms.id_receta) AS recetas
         FROM vendingm.movimientos_salida ms
         INNER JOIN vendingm.maquinas m ON m.id_maquina = ms.id_maquina
         WHERE ms.id_tipo_movimiento = 1
           AND ms.fecha_movimiento >= DATEADD(day, -13, CAST(SYSDATETIME() AS date)) {$scopeTendencia}
         GROUP BY CONVERT(varchar(10), ms.fecha_movimiento, 23)
         ORDER BY dia"
    );
    $stmtTendencia->execute($paramsTendencia);

    $paramsTop = [];
    $scopeTop = Auth::machineScope('m', $paramsTop);
    $stmtTop = $pdo->prepare(
        "SELECT TOP 8 p.nombre, SUM(ms.cantidad) AS piezas
         FROM vendingm.movimientos_salida ms
         INNER JOIN vendingm.maquinas m ON m.id_maquina = ms.id_maquina
         INNER JOIN vendingm.productos p ON p.id_producto = ms.id_producto
         WHERE ms.id_tipo_movimiento = 1
           AND ms.fecha_movimiento >= DATEADD(day, -30, SYSDATETIME()) {$scopeTop}
         GROUP BY p.id_producto, p.nombre
         ORDER BY piezas DESC, p.nombre"
    );
    $stmtTop->execute($paramsTop);

    $paramsEstatus = [];
    $scopeEstatus = Auth::machineScope('m', $paramsEstatus);
    $stmtEstatus = $pdo->prepare(
        "SELECT COALESCE(er.nombre, 'Sin estatus') AS nombre, COUNT(*) AS total
         FROM vendingm.recetas r
         INNER JOIN vendingm.maquinas m ON m.id_maquina = r.id_maquina
         LEFT JOIN vendingm.estatus_receta er ON er.id_estatus = r.id_estatus
         WHERE r.fecha_creacion >= DATEADD(day, -30, SYSDATETIME()) {$scopeEstatus}
         GROUP BY r.id_estatus, er.nombre
         ORDER BY total DESC"
    );
    $stmtEstatus->execute($paramsEstatus);

    $paramsRecientes = [];
    $scopeRecientes = Auth::machineScope('m', $paramsRecientes);
    $stmtRecientes = $pdo->prepare(
        "SELECT TOP 8 ms.fecha_movimiento, ms.cantidad, p.nombre AS medicamento,
                COALESCE(r.codigo_receta, CONVERT(varchar(36), r.folio)) AS folio,
                r.nombre_paciente, m.numero_serie
         FROM vendingm.movimientos_salida ms
         INNER JOIN vendingm.maquinas m ON m.id_maquina = ms.id_maquina
         INNER JOIN vendingm.productos p ON p.id_producto = ms.id_producto
         LEFT JOIN vendingm.recetas r ON r.id_receta = ms.id_receta
         WHERE ms.id_tipo_movimiento = 1 {$scopeRecientes}
         ORDER BY ms.fecha_movimiento DESC, ms.id_movimiento DESC"
    );
    $stmtRecientes->execute($paramsRecientes);

    echo json_encode([
        'ok' => true,
        'data' => [
            'maquinas' => normalizarEnteros($maquinas),
            'maquinas_desconectadas' => $stmtDesconectadas->fetchAll(PDO::FETCH_ASSOC),
            'recetas' => normalizarEnteros($recetas),
            'salidas' => normalizarNumeros($salidas),
            'analitica' => [
                'tendencia_14d' => $stmtTendencia->fetchAll(PDO::FETCH_ASSOC),
                'medicamentos_top_30d' => $stmtTop->fetchAll(PDO::FETCH_ASSOC),
                'estatus_recetas_30d' => $stmtEstatus->fetchAll(PDO::FETCH_ASSOC),
                'entregas_recientes' => $stmtRecientes->fetchAll(PDO::FETCH_ASSOC),
            ],
            'generado_en' => date(DATE_ATOM),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')], JSON_UNESCAPED_UNICODE);
}

function normalizarEnteros(array $datos): array
{
    foreach ($datos as $clave => $valor) {
        $datos[$clave] = (int) ($valor ?? 0);
    }
    return $datos;
}

function normalizarNumeros(array $datos): array
{
    foreach ($datos as $clave => $valor) {
        if (is_array($valor)) {
            continue;
        }
        $datos[$clave] = (float) ($valor ?? 0);
    }
    return $datos;
}
