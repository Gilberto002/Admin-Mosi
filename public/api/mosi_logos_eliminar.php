<?php
declare(strict_types=1);

/**
 * Borra un logotipo de la carpeta del cliente.
 *
 * Borra de verdad: el archivo desaparece de medical-life y lo pierden todos
 * los que lo usaran, no solo esta MOSI. El panel ya avisa de donde se usa
 * antes de llegar aqui -- el listado trae 'usos' justo para eso -- y la
 * decision es de quien lo pulsa.
 *
 * Si ademas era el logo de inicio de alguna cabina, se limpia esa columna: una
 * cabina apuntando a un archivo que ya no existe no se arregla sola.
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

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];

try {
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    $archivo = LogosCliente::archivoValido($body['archivo'] ?? null);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0 || $archivo === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hacen falta la MOSI y el archivo'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    $stmt = $pdo->prepare('SELECT id_cliente_externo FROM vendingm.telemedicina_mosi WHERE id_mosi = :id');
    $stmt->execute(['id' => (int) $idMosi]);
    $idCliente = LogosCliente::idClienteValido($stmt->fetchColumn());
    if ($idCliente === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Esa MOSI no tiene cliente asignado'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ranuras = LogosCliente::eliminar($idCliente, $archivo);

    // Las cabinas de ESE cliente que lo tuvieran como logo de inicio se quedan
    // sin seleccion, que es la verdad.
    $cabinas = 0;
    if (LogosCliente::columnaInicioDisponible($pdo)) {
        $limpiar = $pdo->prepare(
            'UPDATE vendingm.telemedicina_mosi SET logo_inicio_archivo = NULL, fecha_actualizacion = SYSDATETIME()
             WHERE id_cliente_externo = :cliente AND logo_inicio_archivo = :archivo'
        );
        $limpiar->execute(['cliente' => (string) $idCliente, 'archivo' => $archivo]);
        $cabinas = $limpiar->rowCount();
    }

    echo json_encode(['ok' => true, 'data' => [
        'archivo' => $archivo,
        'ranuras_limpiadas' => $ranuras,
        'cabinas_sin_logo_inicio' => $cabinas,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_logos_eliminar')], JSON_UNESCAPED_UNICODE);
}
