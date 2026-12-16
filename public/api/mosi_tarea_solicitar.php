<?php
declare(strict_types=1);

/**
 * El panel le encarga algo a una MOSI: volver a buscar su VideoLoop, decir si
 * tiene configurado el correo, o recibir una cuenta de correo nueva.
 *
 * No devuelve el resultado: deja el encargo escrito y devuelve un nonce. La
 * cabina lo recoge en su siguiente sondeo -- hasta 30 segundos -- y el panel
 * lo lee despues con mosi_tarea_estado.php. Es el mismo trato que el
 * diagnostico de red, por el mismo motivo: nadie puede llamar a la cabina.
 *
 * La contrasena de correo, cuando viene, no se guarda en la base de datos ni
 * se devuelve nunca al navegador. Va al archivo de la tarea, viaja a la cabina
 * en el siguiente sondeo y se borra del archivo en cuanto se entrega.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\TareaCabina;
use App\Telemedicina\VideoLoop;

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
    $tipo = TareaCabina::tipoValido($body['tipo'] ?? null);
    if ($tipo === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ese encargo no existe'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $serie = DiagnosticoRed::serieValida($body['numero_serie'] ?? null);
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($serie === null && $idMosi !== false && $idMosi !== null) {
        $stmt = Connection::get()->prepare('SELECT numero_serie FROM vendingm.telemedicina_mosi WHERE id_mosi=:id');
        $stmt->execute(['id' => (int) $idMosi]);
        $serie = DiagnosticoRed::serieValida($stmt->fetchColumn());
    }
    if ($serie === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Hace falta el numero de serie de la MOSI'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $datos = [];

    if ($tipo === TareaCabina::VIDEOLOOP_RESCATE && $idMosi) {
        // La ayuda que el panel puede dar: la IP que el propio VideoLoop
        // reporto hace poco. La cabina la prueba antes de recurrir a la
        // busqueda por difusion, que en redes con los clientes aislados no
        // llega a ninguna parte.
        try {
            $estado = VideoLoop::estado((int) $idMosi);
            $ip = DiagnosticoRed::texto($estado['ip_local'] ?? null, 45);
            if (!empty($estado['reportando']) && $ip !== null) {
                $datos['ip_sugerida'] = $ip;
            }
        } catch (Throwable $e) {
            // Sin pista tambien se puede buscar; es una ayuda, no un requisito.
        }
    }

    if ($tipo === TareaCabina::CORREO_CONFIGURAR) {
        $usuario = DiagnosticoRed::texto($body['usuario'] ?? null, 160);
        $password = is_string($body['password'] ?? null) ? trim($body['password']) : '';
        if ($usuario === null || !filter_var($usuario, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'El correo no es valido'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($password === '' || strlen($password) > 200) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Hace falta la contrasena de ese correo'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $datos['usuario'] = $usuario;
        $datos['password'] = $password;
    }

    $registro = TareaCabina::solicitar($serie, $tipo, Auth::id(), $datos);
    echo json_encode(['ok' => true, 'data' => [
        'serie' => $serie,
        'tipo' => $tipo,
        'nonce' => $registro['nonce'] ?? null,
        'estado' => $registro['estado'] ?? TareaCabina::PENDIENTE,
        'espera_maxima_segundos' => TareaCabina::ESPERA_RECOGIDA_SEGUNDOS,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_tarea_solicitar')], JSON_UNESCAPED_UNICODE);
}
