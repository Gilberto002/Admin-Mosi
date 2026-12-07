<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Api\AndroidApi;
use App\Catalogo\ProductoCatalogo;
use App\Database\Connection;
use App\Gobierno\RecetasGobiernoClient;
use App\Maquinas\SegmentoMaquina;

AndroidApi::requirePost();
$body = AndroidApi::body();

function uuidGobierno(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

try {
    $pdo = Connection::get();
    ProductoCatalogo::asegurarColumnas($pdo);
    RecetasGobiernoClient::asegurarTablas($pdo);

    $maquina = AndroidApi::autenticar($pdo, $body);
    SegmentoMaquina::requerir($maquina, SegmentoMaquina::GOBIERNO);
    $idMaquina = (int) ($maquina['id_maquina'] ?? 0);

    $folio = trim((string) ($body['folio'] ?? ''));
    $fechaNacimiento = trim((string) ($body['fecha_nacimiento'] ?? ''));
    $requestId = trim((string) ($body['request_id'] ?? ''));
    $idempotencyKey = trim((string) ($body['idempotency_key'] ?? $requestId)) ?: uuidGobierno();
    $correlationId = trim((string) ($body['correlation_id'] ?? '')) ?: uuidGobierno();
    $maquinaGobierno = $body['maquina_gobierno'] ?? ($_ENV['GOBIERNO_RECETAS_MAQUINA_ID'] ?? ($maquina['codigo_interno'] ?? $idMaquina));

    if ($folio === '' || $fechaNacimiento === '') {
        AndroidApi::responder(['ok' => false, 'error' => 'Falta folio o fecha_nacimiento'], 422);
    }
    if (!preg_match('/^\d{2}\/\d{2}\/\d{2}$/', $fechaNacimiento)) {
        AndroidApi::responder(['ok' => false, 'error' => 'fecha_nacimiento debe venir en formato dd/mm/aa'], 422);
    }

    $client = new RecetasGobiernoClient($pdo);
    $previo = $client->eventoPrevio($requestId);
    if ($previo) {
        AndroidApi::responder($previo);
    }

    $gobierno = $client->consultar($maquinaGobierno, $folio, $fechaNacimiento, $idempotencyKey, $correlationId);
    $httpStatus = (int) $gobierno['status'];
    $gobBody = $gobierno['body'];

    if ($httpStatus < 200 || $httpStatus >= 300 || isset($gobBody['error'])) {
        $payloadError = [
            'ok' => false,
            'error' => $gobBody['error']['message'] ?? 'Gobierno rechazo la consulta',
            'data' => ['gobierno' => $gobBody],
            'meta' => [
                'request_id' => $requestId ?: null,
                'idempotency_key' => $idempotencyKey,
                'correlation_id' => $correlationId,
                'http_status_gobierno' => $httpStatus,
                'duplicado' => false,
            ],
        ];
        if (!(bool) ($gobBody['error']['retryable'] ?? false)) {
            $client->guardarEvento($requestId, 'consulta', $folio, $gobBody['receta_id'] ?? null, $idMaquina ?: null, $idempotencyKey, $correlationId, $body, $payloadError);
        }
        AndroidApi::responder($payloadError, $httpStatus >= 400 && $httpStatus < 600 ? $httpStatus : 502);
    }

    $idUnidad = $idMaquina;
    if ($maquina) {
        $idUnidad = ((int) $maquina['rol_maquina'] === 2 && $maquina['id_maquina_padre'] !== null)
            ? (int) $maquina['id_maquina_padre']
            : (int) $maquina['id_maquina'];
    }

    $stmtStock = $pdo->prepare(
        "SELECT m.id_maquina, m.numero_serie AS numero_serie_maquina, m.rol_maquina,
                ca.numero_carril, p.id_producto, p.clave AS cve_medicamento, p.nombre,
                ca.cantidad_actual AS stock, l.numero_lote, l.fecha_caducidad
         FROM vendingm.carriles ca
         INNER JOIN vendingm.maquinas m ON m.id_maquina = ca.id_maquina
         INNER JOIN vendingm.lotes l ON l.id_lote = ca.id_lote_actual
         INNER JOIN vendingm.productos p ON p.id_producto = l.id_producto
         WHERE (m.id_maquina = :id_unidad OR m.id_maquina_padre = :id_unidad_padre)
           AND p.clave = :clave
           AND ca.numero_carril % 10 <> 0
           AND ca.cantidad_actual > 0
           AND ISNULL(p.activo, 1) = 1
         ORDER BY l.fecha_caducidad ASC, ca.cantidad_actual DESC"
    );

    $items = [];
    $opcionesStockCompat = [];
    foreach (($gobBody['medicamentos_surtir'] ?? []) as $med) {
        $clave = trim((string) ($med['cve_medicamento'] ?? ''));
        $stmtStock->execute([
            'id_unidad' => $idUnidad,
            'id_unidad_padre' => $idUnidad,
            'clave' => $clave,
        ]);
        $opciones = array_map(static function (array $fila): array {
            return [
                'id_maquina' => (int) $fila['id_maquina'],
                'numero_serie_maquina' => (string) $fila['numero_serie_maquina'],
                'rol_maquina' => (int) $fila['rol_maquina'],
                'id_producto' => (int) $fila['id_producto'],
                'numero_carril' => (int) $fila['numero_carril'],
                'stock' => (int) $fila['stock'],
                'numero_lote' => $fila['numero_lote'] ?: null,
                'fecha_caducidad' => $fila['fecha_caducidad'] ?: null,
            ];
        }, $stmtStock->fetchAll(PDO::FETCH_ASSOC));

        $cantidad = (int) ($med['cantidad'] ?? 0);
        $stockTotal = array_sum(array_column($opciones, 'stock'));
        foreach ($opciones as $opcion) {
            $opcionCompat = $opcion;
            $opcionCompat['cve_medicamento'] = $clave;
            $opcionCompat['lote'] = $opcion['numero_lote'] ?? null;
            $opcionesStockCompat[] = $opcionCompat;
        }
        $items[] = [
            'cve_medicamento' => $clave,
            'nombre_medicamento' => (string) ($med['nombre_medicamento'] ?? ''),
            'cantidad' => $cantidad,
            'cantidad_solicitada' => $cantidad,
            'stock_total' => $stockTotal,
            'stock_suficiente' => $stockTotal >= $cantidad,
            'opciones_stock' => $opciones,
        ];
    }

    $payload = [
        'ok' => true,
        'data' => [
            'receta_id' => (string) ($gobBody['receta_id'] ?? ''),
            'folio' => $folio,
            'id_maquina' => $idMaquina ?: null,
            'receta_estatus' => (string) ($gobBody['receta_estatus'] ?? ''),
            'medicamentos_surtir' => $items,
            'opciones_stock' => $opcionesStockCompat,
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

    $client->guardarEvento($requestId, 'consulta', $folio, $payload['data']['receta_id'], $idMaquina ?: null, $idempotencyKey, $correlationId, $body, $payload);
    AndroidApi::responder($payload);
} catch (\Throwable $e) {
    AndroidApi::responder(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')], 500);
}
