<?php
// public/api/sucursal_catalogo.php
// El listado de medicamentos de la sucursal vinculada a una maquina, para
// arrastrarlos a un carril en el editor de planograma.
//
// NO ESCRIBE NADA. Sale del mismo sitio que el traspaso consume
// (cat_TipoProducto + INVENTARIO_Global), no de otra vista: lo que se
// arrastra tiene que ser exactamente lo que se puede mover.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Vending\AbastoExcelAnalisis;
use App\Vending\AbastoSucursalStock;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$idMaquina = filter_var($_GET['id_maquina'] ?? null, FILTER_VALIDATE_INT);
if (!$idMaquina) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Falta la maquina.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Connection::get();
    if (!Auth::canAccessMachine($pdo, $idMaquina)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes acceso a esta maquina.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $porCabina  = AbastoExcelAnalisis::cabinas($pdo, (int) $idMaquina);
    $sucursales = AbastoExcelAnalisis::sucursalesVinculadas($pdo, $porCabina);
    $idSucursal = $sucursales[$idMaquina] ?? null;

    echo json_encode([
        'ok'   => true,
        'data' => [
            'id_sucursal' => $idSucursal,
            'medicamentos' => $idSucursal === null
                ? []
                : AbastoSucursalStock::todo($pdo, (int) $idSucursal),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
