<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Http\JsonResponse;
use App\Security\Security;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Metodo no permitido.', 405);
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || strtoupper(trim((string) ($body['confirmacion'] ?? ''))) !== 'LIMPIAR') {
    JsonResponse::error('Escribe LIMPIAR para confirmar.', 422);
}

try {
    $pdo = Connection::get();
    $stockCarrilesAntes = (int) $pdo->query('SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.carriles')->fetchColumn();
    $stockLotesAntes = (int) $pdo->query('SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.lotes')->fetchColumn();
    $pdo->beginTransaction();

    // Solo historial operativo. No modifica carriles, lotes, cantidades,
    // productos, maquinas ni registros de abastecimiento.
    $conteos = [];
    foreach ([
        'movimientos_salida' => 'DELETE FROM vendingm.movimientos_salida',
        'api_errores_surtido' => "IF OBJECT_ID('vendingm.api_errores_surtido', 'U') IS NOT NULL DELETE FROM vendingm.api_errores_surtido",
        'api_eventos_android' => "IF OBJECT_ID('vendingm.api_eventos_android', 'U') IS NOT NULL DELETE FROM vendingm.api_eventos_android WHERE tipo IN ('receta_iniciar', 'receta_finalizar', 'error_surtido', 'dispensacion')",
        'detalle_receta' => 'DELETE FROM vendingm.detalle_receta',
        'recetas' => 'DELETE FROM vendingm.recetas',
    ] as $nombre => $sql) {
        $conteos[$nombre] = $pdo->exec($sql);
    }

    $stockCarrilesDespues = (int) $pdo->query('SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.carriles')->fetchColumn();
    $stockLotesDespues = (int) $pdo->query('SELECT ISNULL(SUM(CAST(cantidad_actual AS BIGINT)), 0) FROM vendingm.lotes')->fetchColumn();
    if ($stockCarrilesAntes !== $stockCarrilesDespues || $stockLotesAntes !== $stockLotesDespues) {
        throw new \RuntimeException('La verificacion de inventario no coincide.');
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'data' => [
        'eliminados' => $conteos,
        'stock_modificado' => false,
        'stock_carriles' => $stockCarrilesDespues,
        'stock_lotes' => $stockLotesDespues,
    ]], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    Security::logException($e, 'estadisticas_limpiar');
    JsonResponse::error('No se pudieron limpiar los registros. No se modifico ningun dato.', 500);
}
