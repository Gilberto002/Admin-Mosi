<?php
declare(strict_types=1);

/**
 * El panel le lanza una actualizacion a UNA cabina concreta.
 *
 * Hace dos cosas, y las dos hacen falta:
 *
 *   1. Anota el destino en app_actualizaciones_destinos. Eso es lo que hace que
 *      la cabina pueda llevarsela aunque la actualizacion sea dirigida y no
 *      salga en el canal general. El registro es durable: si la cabina esta
 *      apagada hoy, se la lleva cuando vuelva.
 *   2. Deja un encargo 'actualizar_app' para que la consulte YA, en su siguiente
 *      sondeo -- hasta 30 segundos -- en vez de esperar al proximo arranque.
 *
 * El encargo es el acelerador, no el canal: el APK sigue viajando por
 * mosi_actualizacion_descargar.php. Si el encargo caduca sin recogerse, el
 * destino sigue en pie y la cabina se la llevara igual, solo que mas tarde.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Actualizaciones\AppActualizaciones;
use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\TareaCabina;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    salidaLanzar(['ok' => false, 'error' => 'Metodo no permitido'], 405);
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];

try {
    $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
    if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
        salidaLanzar(['ok' => false, 'error' => 'Hace falta saber a que MOSI'], 422);
    }
    $idMosi = (int) $idMosi;

    $pdo = Connection::get();
    $stmt = $pdo->prepare(
        'SELECT numero_serie, nombre, version_code FROM vendingm.telemedicina_mosi WHERE id_mosi = :id'
    );
    $stmt->execute(['id' => $idMosi]);
    $cabina = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cabina) {
        salidaLanzar(['ok' => false, 'error' => 'Esa MOSI no existe'], 404);
    }
    $serie = DiagnosticoRed::serieValida($cabina['numero_serie'] ?? null);
    if ($serie === null) {
        salidaLanzar(['ok' => false, 'error' => 'Esa MOSI no tiene numero de serie'], 422);
    }
    // Sin version reportada se trata como 0: nunca ha dicho que tiene, asi que
    // cualquier publicacion del canal es mas nueva que lo que sea que lleve.
    $versionCabina = $cabina['version_code'] === null ? 0 : (int) $cabina['version_code'];

    AppActualizaciones::asegurarTablas($pdo);

    // La version a lanzar: la que pidan, o la mas alta publicada en el canal MOSI
    // que supere a la de la cabina. Se admiten dirigidas y abiertas: el boton del
    // panel sirve para empujar cualquiera de las dos a una cabina concreta.
    $idActualizacion = filter_var($body['id_actualizacion'] ?? null, FILTER_VALIDATE_INT);
    if ($idActualizacion) {
        $q = $pdo->prepare(
            "SELECT TOP 1 id_actualizacion, version_code, version_name, COALESCE(dirigida, 0) AS dirigida, activa
               FROM vendingm.app_actualizaciones
              WHERE id_actualizacion = :id AND canal_app = :canal"
        );
        $q->execute(['id' => (int) $idActualizacion, 'canal' => AppActualizaciones::CANAL_MOSI]);
    } else {
        $q = $pdo->prepare(
            "SELECT TOP 1 id_actualizacion, version_code, version_name, COALESCE(dirigida, 0) AS dirigida, activa
               FROM vendingm.app_actualizaciones
              WHERE canal_app = :canal
                AND activa = 1
                AND (fecha_publicacion IS NULL OR fecha_publicacion <= SYSDATETIME())
                AND version_code > :version_cabina
              ORDER BY version_code DESC, fecha DESC"
        );
        $q->execute(['canal' => AppActualizaciones::CANAL_MOSI, 'version_cabina' => $versionCabina]);
    }
    $destino = $q->fetch(PDO::FETCH_ASSOC);

    if (!$destino) {
        salidaLanzar(['ok' => false, 'error' => 'No hay ninguna version publicada mas nueva que la de esta MOSI'], 409);
    }
    if (empty($destino['activa'])) {
        salidaLanzar(['ok' => false, 'error' => 'Esa version esta desactivada'], 409);
    }
    $versionObjetivo = (int) $destino['version_code'];
    if ($versionObjetivo <= $versionCabina) {
        // Que la comprobacion este tambien aqui y no solo en el boton importa:
        // el listado del panel puede llevar minutos abierto y la cabina haberse
        // actualizado sola mientras tanto. Reinstalar la misma version no es
        // grave, pero reinstalar una ANTERIOR si: Android la rechaza y la cabina
        // se queda reportando un error que nadie pidio.
        salidaLanzar(['ok' => false, 'error' => 'Esta MOSI ya tiene esa version o una mas nueva'], 409);
    }

    $pdo->beginTransaction();
    AppActualizaciones::asignarDestino($pdo, (int) $destino['id_actualizacion'], $idMosi, $serie, Auth::id());
    AppActualizaciones::registrarEvento($pdo, [
        'id_actualizacion' => (int) $destino['id_actualizacion'],
        'canal_app' => AppActualizaciones::CANAL_MOSI,
        'id_mosi' => $idMosi,
        'numero_serie' => $serie,
        'tipo_evento' => AppActualizaciones::EVENTO_CONSULTA,
        'version_code_actual' => $versionCabina,
        'version_code_objetivo' => $versionObjetivo,
        'mensaje' => 'Lanzada desde el panel a esta cabina',
    ]);
    $pdo->commit();

    // El encargo va fuera de la transaccion: vive en un archivo, no en la base,
    // y si fallara no debe tumbar el destino, que es lo que de verdad entrega la
    // actualizacion.
    $registro = TareaCabina::solicitar($serie, TareaCabina::ACTUALIZAR_APP, Auth::id(), [
        'id_actualizacion' => (int) $destino['id_actualizacion'],
        'version_code' => $versionObjetivo,
        'version_name' => (string) ($destino['version_name'] ?? ''),
    ]);

    salidaLanzar(['ok' => true, 'data' => [
        'id_mosi' => $idMosi,
        'serie' => $serie,
        'id_actualizacion' => (int) $destino['id_actualizacion'],
        'version_code' => $versionObjetivo,
        'version_name' => (string) ($destino['version_name'] ?? ''),
        'dirigida' => (bool) $destino['dirigida'],
        'nonce' => $registro['nonce'] ?? null,
        'estado' => $registro['estado'] ?? TareaCabina::PENDIENTE,
        'espera_maxima_segundos' => TareaCabina::ESPERA_RECOGIDA_SEGUNDOS,
    ]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    salidaLanzar(['ok' => false, 'error' => Security::publicError($e, 'mosi_actualizacion_lanzar')], 500);
}

function salidaLanzar(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
