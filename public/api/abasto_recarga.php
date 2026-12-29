<?php
// public/api/abasto_recarga.php
// Recarga de emergencia de una vending (maestra + esclavas, N cabinas) desde
// Abasto por maquina. Sube cada carril a su cupo con su propio producto/lote/
// caducidad, SIN traspaso ni existencia de sucursal -- ver App\Vending\
// RecargaEmergencia. Gateado solo admin, y ademas pide usuario+contrasena de
// administrador para confirmar (Auth::verificarAdmin), aunque la sesion ya sea
// admin: es una accion de inventario sensible.
//
// POST JSON { accion: "previsualizar", id_maquina }            -> plan, sin escribir
// POST JSON { accion: "ejecutar", id_maquina, email, password } -> aplica y deja traza
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Http\JsonResponse;
use App\Security\Security;
use App\Vending\RecargaEmergencia;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    JsonResponse::error('Método no permitido, use POST.', 405);
}
Auth::verifyCsrf();

$body = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($body)) {
    $body = $_POST;
}

$idMaquina = filter_var($body['id_maquina'] ?? null, FILTER_VALIDATE_INT);
if (!$idMaquina) {
    JsonResponse::error('Falta id_maquina.', 422);
}
$accion = (string) ($body['accion'] ?? 'previsualizar');

try {
    $pdo = Connection::get();

    if ($accion === 'previsualizar') {
        JsonResponse::ok(RecargaEmergencia::previsualizar($pdo, $idMaquina));
    }

    if ($accion === 'ejecutar') {
        $email = (string) ($body['email'] ?? '');
        $pass  = (string) ($body['password'] ?? '');
        $admin = Auth::verificarAdmin($email, $pass);
        if ($admin === null) {
            JsonResponse::error('Usuario o contraseña de administrador no válidos.', 401);
        }
        $nombre = trim($admin['nombre'] . ' ' . $admin['apellido']);
        JsonResponse::ok(RecargaEmergencia::ejecutar($pdo, $idMaquina, (int) $admin['id_usuario'], $nombre));
    }

    JsonResponse::error('Acción no válida.', 400);
} catch (\Throwable $e) {
    Security::logException($e, 'abasto_recarga');
    JsonResponse::error('No se pudo completar la recarga de emergencia.', 500);
}
