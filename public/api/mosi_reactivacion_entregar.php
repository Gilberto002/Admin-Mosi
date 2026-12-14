<?php
declare(strict_types=1);

/**
 * Lo que pregunta una cabina que se quedo sin token: "¿me autorizaron a volver?"
 *
 * No lleva autenticacion, y no es un descuido: una MOSI sin token no puede
 * autenticarse: es justo lo que vino a arreglar. Lo que sostiene la seguridad
 * aqui no es una credencial de la cabina, sino que por defecto esto no entrega
 * nada. Hace falta que un administrador haya abierto antes una ventana para esa
 * cabina concreta, desde mosi_reactivacion_autorizar.php, comprobando numero de
 * serie y cliente. Sin ventana abierta, la respuesta es siempre la misma.
 *
 * Y es la misma de verdad: da igual que el numero de serie exista, que no exista
 * o que este dado de baja. Si se diferenciaran esos casos, este endpoint seria
 * un buscador de numeros de serie validos para cualquiera que lo encuentre.
 *
 * Nunca devuelve 401 ni 403. Un 401 en la app es el error que ya costo una
 * flota: la version vieja borraba la activacion al verlo. Que este endpoint
 * jamas pueda provocarlo es parte del arreglo, no una casualidad.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\Reactivacion;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** La respuesta de "no hay nada para ti", identica en todos los casos. */
$sinAutorizacion = ['ok' => true, 'data' => ['autorizada' => false, 'codigo_activacion' => null]];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = (string) file_get_contents('php://input');
if (strlen($raw) > 8192) {
    echo json_encode($sinAutorizacion, JSON_UNESCAPED_UNICODE);
    exit;
}
$body = json_decode($raw, true);
if (!is_array($body)) {
    echo json_encode($sinAutorizacion, JSON_UNESCAPED_UNICODE);
    exit;
}

$texto = static function ($valor): string {
    return is_scalar($valor) ? trim((string) $valor) : '';
};

$serie = $texto($body['numero_serie'] ?? null);
$deviceId = $texto($body['device_id'] ?? null);
$androidId = $texto($body['android_id'] ?? null);

// Una cabina reinstalada desde cero no sabe su propia serie y pregunta con la
// serie vacia. Eso ya no la descarta: el identificador del dispositivo tambien
// sirve para reconocerla. Lo que si se descarta es una peticion que no trae
// ninguna de las tres cosas, porque no hay nada que buscar.
if ($serie === '' && $deviceId === '' && $androidId === '') {
    echo json_encode($sinAutorizacion, JSON_UNESCAPED_UNICODE);
    exit;
}
if (strlen($serie) > 100 || strlen($deviceId) > 100 || strlen($androidId) > 100) {
    echo json_encode($sinAutorizacion, JSON_UNESCAPED_UNICODE);
    exit;
}

/** La IP del cliente, para que quede escrito desde donde se recogio. */
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

try {
    $entrega = Reactivacion::entregar(
        Connection::get(),
        $serie,
        [
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'android_id' => $androidId !== '' ? $androidId : null,
        ],
        $ip !== '' ? $ip : null
    );

    if ($entrega === null) {
        echo json_encode($sinAutorizacion, JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'data' => [
            'autorizada' => true,
            'codigo_activacion' => $entrega['codigo_activacion'],
            'numero_serie' => $entrega['numero_serie'],
            'expira_en' => $entrega['expira_en'],
            'activar_url' => '/api/mosi_activar.php',
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // 503 y no 500: le dice a la cabina "vuelve a preguntar", que es lo
    // correcto. La ventana sigue abierta y el siguiente sondeo lo reintenta.
    error_log('mosi_reactivacion_entregar: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio no disponible'], JSON_UNESCAPED_UNICODE);
}
