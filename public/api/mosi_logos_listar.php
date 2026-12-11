<?php
declare(strict_types=1);

/**
 * Los logotipos que tiene cargados el cliente de esta MOSI.
 *
 * El navegador manda el id_mosi, que es lo que la ficha tiene a mano; aqui se
 * traduce a id_cliente_externo y se le pregunta a medical-life. La clave de esa
 * API no baja al navegador: por eso esto es un intermediario y no un fetch
 * directo desde telemedicina.php.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\LogosCliente;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $idMosi = filter_var($_GET['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    // La columna puede no existir todavia: el despliegue es por archivos
    // sueltos y la migracion corre cuando alguien entra al panel.
    $hayColumna = LogosCliente::columnaInicioDisponible($pdo);

    $stmt = $pdo->prepare(
        'SELECT id_cliente_externo, cliente_nombre'
        . ($hayColumna ? ', logo_inicio_archivo' : '')
        . ' FROM vendingm.telemedicina_mosi WHERE id_mosi = :id'
    );
    $stmt->execute(['id' => (int) $idMosi]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($fila)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Esa MOSI no existe'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $idCliente = LogosCliente::idClienteValido($fila['id_cliente_externo'] ?? null);
    if ($idCliente === null) {
        // No es un fallo: hay MOSI sin cliente asignado todavia. El panel lo
        // dice en lugar de mostrar una lista vacia que parezca un error.
        echo json_encode(['ok' => true, 'data' => [
            'sin_cliente' => true,
            'cliente_nombre' => $fila['cliente_nombre'] ?? null,
            'archivos' => [],
            'logo_inicio' => null,
            'migracion_pendiente' => !$hayColumna,
        ]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => [
        'sin_cliente' => false,
        'id_cliente' => $idCliente,
        'cliente_nombre' => $fila['cliente_nombre'] ?? null,
        'archivos' => LogosCliente::listar($idCliente),
        'logo_inicio' => $hayColumna ? ($fila['logo_inicio_archivo'] ?? null) : null,
        // El panel lo dice en vez de mostrar "ninguno seleccionado", que seria
        // mentira: no es que no haya seleccion, es que no se puede guardar aun.
        'migracion_pendiente' => !$hayColumna,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_logos_listar')], JSON_UNESCAPED_UNICODE);
}
