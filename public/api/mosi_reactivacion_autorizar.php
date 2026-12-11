<?php
declare(strict_types=1);

/**
 * Autoriza (o cancela) la reactivacion de una cabina que perdio su token.
 *
 * Esto no manda nada a la cabina: deja escrito un permiso con caducidad. La
 * MOSI vive detras del NAT de la clinica y no se la puede llamar desde fuera,
 * asi que es ella la que pregunta -- en mosi_reactivacion_entregar.php -- y solo
 * entonces recibe un codigo de activacion recien hecho.
 *
 * Pide numero de serie y cliente aunque ya tenga el id_mosi, y los compara con
 * la ficha. El id llega del navegador: si la pantalla estuviera mostrando una
 * cabina distinta de la que el administrador cree, sin esa comprobacion se
 * autorizaria la equivocada y el token bueno de otra cabina quedaria revocado.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Telemedicina\Reactivacion;
use App\Telemedicina\Schema;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    $body = [];
}

try {
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    Schema::ensure($pdo);

    if (!Reactivacion::disponible($pdo)) {
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'error' => 'Falta subir la migracion de reactivacion en este servidor. '
                . 'Sube src/Telemedicina/Schema.php y vuelve a cargar el tablero.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cancelar = ($body['cancelar'] ?? false) === true;
    if ($cancelar) {
        echo json_encode(['ok' => true, 'data' => Reactivacion::cancelar($pdo, (int) $idMosi)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $serie = trim((string) ($body['numero_serie'] ?? ''));
    if ($serie === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta confirmar el numero de serie'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $cliente = isset($body['id_cliente']) ? trim((string) $body['id_cliente']) : null;

    $minutos = filter_var($body['minutos'] ?? Reactivacion::MINUTOS_POR_DEFECTO, FILTER_VALIDATE_INT);
    if ($minutos === false || $minutos === null) {
        $minutos = Reactivacion::MINUTOS_POR_DEFECTO;
    }

    $data = Reactivacion::autorizar(
        $pdo,
        (int) $idMosi,
        $serie,
        $cliente,
        (int) $minutos,
        Auth::id() ?? 0
    );
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('mosi_reactivacion_autorizar: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo autorizar la reactivacion'], JSON_UNESCAPED_UNICODE);
}
