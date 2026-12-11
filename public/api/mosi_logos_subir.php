<?php
declare(strict_types=1);

/**
 * Sube un logotipo nuevo a la carpeta del cliente de esta MOSI.
 *
 * Reenvia el archivo a medical-life, que es quien lo valida de verdad: tipo por
 * magic bytes, 2 MB de tope y rechazo de SVG con scripts. Aqui se cortan antes
 * los casos obvios para no gastar una llamada de red en algo que va a volver
 * rechazado igual.
 *
 * El POST de medical-life siempre guarda en una ranura (izquierdo, derecho o
 * firma): no existe la subida suelta. Asi que subir tambien reasigna esa ranura
 * del PDF del cliente, y el panel lo dice antes.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\LogosCliente;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $idMosi = filter_var($_POST['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    $slot = strtolower(trim((string) ($_POST['slot'] ?? '')));
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!in_array($slot, ['izquierdo', 'derecho', 'firma'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ranura invalida'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $archivo = $_FILES['archivo'] ?? null;
    if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'No llego ningun archivo'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $tam = (int) ($archivo['size'] ?? 0);
    if ($tam <= 0 || $tam > LogosCliente::MAX_BYTES_SUBIDA) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'El archivo debe pesar menos de 2 MB'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!is_uploaded_file((string) ($archivo['tmp_name'] ?? ''))) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Archivo no valido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = Connection::get()->prepare('SELECT id_cliente_externo FROM vendingm.telemedicina_mosi WHERE id_mosi = :id');
    $stmt->execute(['id' => (int) $idMosi]);
    $idCliente = LogosCliente::idClienteValido($stmt->fetchColumn());
    if ($idCliente === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Esa MOSI no tiene cliente asignado'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $nombre = LogosCliente::archivoValido($archivo['name'] ?? null) ?? 'logo';
    $tipo = (string) ($archivo['type'] ?? 'application/octet-stream');

    LogosCliente::subir($idCliente, $slot, (string) $archivo['tmp_name'], $nombre, $tipo);

    echo json_encode(['ok' => true, 'data' => ['slot' => $slot]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_logos_subir')], JSON_UNESCAPED_UNICODE);
}
