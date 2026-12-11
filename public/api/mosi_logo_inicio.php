<?php
declare(strict_types=1);

/**
 * Fija cual de los logotipos del cliente usa ESTA cabina en su pantalla de
 * inicio. Mandar archivo = null quita la seleccion.
 *
 * Guardar aqui no cambia nada en la cabina todavia: solo deja escrito cual
 * debe ser. La cabina lo aplicara cuando se le mande, por el mismo canal de
 * ordenes que usa el diagnostico de red. Mientras tanto el panel muestra la
 * seleccion como "pendiente de aplicar", que es la verdad y no una promesa.
 *
 * El archivo tiene que existir hoy en la carpeta del cliente. Dejar guardado un
 * nombre que no esta solo produce una cabina con la pantalla en blanco y nadie
 * sabiendo por que.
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
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $quitar = ($body['archivo'] ?? null) === null;
    $archivo = $quitar ? null : LogosCliente::archivoValido($body['archivo']);
    if (!$quitar && $archivo === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Nombre de archivo no valido'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();
    if (!LogosCliente::columnaInicioDisponible($pdo)) {
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'error' => 'Falta aplicar la migracion: la columna logo_inicio_archivo no existe todavia. '
                . 'Sube src/Telemedicina/Schema.php y vuelve a abrir el tablero.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($archivo !== null) {
        $stmt = $pdo->prepare('SELECT id_cliente_externo FROM vendingm.telemedicina_mosi WHERE id_mosi = :id');
        $stmt->execute(['id' => (int) $idMosi]);
        $idCliente = LogosCliente::idClienteValido($stmt->fetchColumn());
        if ($idCliente === null) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Esa MOSI no tiene cliente asignado'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existe = false;
        foreach (LogosCliente::listar($idCliente) as $a) {
            if (($a['archivo'] ?? null) === $archivo) { $existe = true; break; }
        }
        if (!$existe) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Ese logotipo ya no esta en la carpeta del cliente'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $up = $pdo->prepare(
        'UPDATE vendingm.telemedicina_mosi
         SET logo_inicio_archivo = :archivo, fecha_actualizacion = SYSDATETIME()
         WHERE id_mosi = :id'
    );
    $up->execute(['archivo' => $archivo, 'id' => (int) $idMosi]);

    echo json_encode(['ok' => true, 'data' => ['logo_inicio' => $archivo]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_logo_inicio')], JSON_UNESCAPED_UNICODE);
}
