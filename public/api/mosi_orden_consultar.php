<?php
declare(strict_types=1);

/**
 * La cabina pregunta: "¿hay algo para mi?". Cada 30 segundos.
 *
 * Esta es la unica via por la que el panel puede pedirle algo a una MOSI: la
 * cabina esta detras del NAT de la clinica y nadie la puede llamar desde
 * fuera. Asi que ella pregunta, y casi siempre la respuesta es que no.
 *
 * Por eso este endpoint es deliberadamente barato: ni escribe en la base, ni
 * recorre el esquema, ni abre transaccion. Un SELECT por indice para
 * identificar la cabina y una lectura de un archivo pequenio.
 *
 * Y nunca, bajo ninguna circunstancia, responde 401 o 403. Las cabinas que
 * hay instaladas hoy borran su activacion al recibir cualquiera de los dos, y
 * hay que ir fisicamente al equipo a reactivarlo. Un token que no cuadra aqui
 * se traduce en "no hay ordenes para ti", que es la verdad: sin credencial
 * valida no hay nada que entregar.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Telemedicina\DiagnosticoRed;
use App\Telemedicina\TemporadaVisual;
use App\Telemedicina\LogosCliente;
use App\Telemedicina\MosiApi;
use App\Telemedicina\VideoLoop;
use App\Telemedicina\TareaCabina;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metodo no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) $body = [];
$serie = DiagnosticoRed::serieValida($body['numero_serie'] ?? null);

/**
 * Dos cosas distintas viajan en esta respuesta y conviene no confundirlas:
 *
 *  - 'orden' es imperativo y de un solo uso. Se entrega una vez y se consume.
 *  - 'logo_inicio' es declarativo: dice cual DEBE ser el logo de la pantalla
 *    de inicio, y va en cada respuesta. La cabina lo compara con el que ya
 *    tiene y actua solo si cambio. Asi no hace falta llevar en el servidor la
 *    cuenta de que cabina aplico que, ni que la cabina confirme nada: si se
 *    reinstala la app o se cambia el equipo, el siguiente sondeo lo corrige
 *    solo.
 */
$sinOrden = ['ok' => true, 'data' => ['orden' => null, 'logo_inicio' => null, 'videoloop_clave' => null, 'videoloop_tarea' => null, 'tarea' => null, 'temporada' => null]];

if ($serie === null) {
    echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Que logotipo debe tener esta cabina en su pantalla de inicio, si es que se
 * le marco alguno. Devuelve null cuando no hay seleccion, cuando la MOSI no
 * tiene cliente, o cuando el archivo ya no esta en la carpeta.
 *
 * Todo lo que pueda fallar aqui se traga a proposito: esto es un extra del
 * sondeo, y que la cabina no pueda preguntar por sus ordenes porque la
 * consulta del logo tropezo seria desproporcionado.
 *
 * @return array{archivo:string, url:string}|null
 */
function logoInicioDe(PDO $pdo, int $idMosi): ?array
{
    try {
        if (!LogosCliente::columnaInicioDisponible($pdo)) return null;

        $stmt = $pdo->prepare(
            'SELECT id_cliente_externo, logo_inicio_archivo FROM vendingm.telemedicina_mosi WHERE id_mosi = :id'
        );
        $stmt->execute(['id' => $idMosi]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fila)) return null;

        $archivo = LogosCliente::archivoValido($fila['logo_inicio_archivo'] ?? null);
        $idCliente = LogosCliente::idClienteValido($fila['id_cliente_externo'] ?? null);
        if ($archivo === null || $idCliente === null) return null;

        $url = LogosCliente::urlAbsoluta($idCliente, $archivo);
        return $url === null ? null : ['archivo' => $archivo, 'url' => $url];
    } catch (Throwable $e) {
        error_log('[mosi_orden_consultar] No se pudo resolver el logo de inicio: ' . $e->getMessage());
        return null;
    }
}

try {
    $pdo = Connection::get();
    $mosi = MosiApi::autenticarLigero($pdo, $serie);
    if ($mosi === null) {
        // Token invalido o revocado. Se contesta 200 a proposito: ver cabecera.
        echo json_encode($sinOrden, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $logoInicio = logoInicioDe($pdo, (int) $mosi['id_mosi']);
    /* Declarativa, como el logo: se manda en CADA latido para que la cabina
       pueda tanto encender el adorno como apagarlo.
       'ninguna' es una decision y la cabina la obedece. null es "no lo se"
       -- el almacen de temporadas no se pudo leer -- y entonces la cabina se
       queda con lo que ya tiene guardado: quien manda es su memoria, no este
       campo.
       Esto NO toca la base: la temporada vive en storage/temporadas. */
    $temporada = null;
    try {
        $temporada = TemporadaVisual::de((int) $mosi['id_mosi']);
    } catch (Throwable $e) {
        error_log('[mosi_orden_consultar] temporada: ' . $e->getMessage());
    }

    // Si el panel acaba de enlazar un VideoLoop, aqui viaja su clave nueva.
    // Es un recado de un solo uso: se entrega una vez y desaparece. La cabina
    // la necesita para seguir controlandolo por la red local -- sin ella, ni
    // sus ordenes pasan ni lo encuentra al buscarlo.
    $videoloopClave = null;
    try {
        $videoloopClave = VideoLoop::tomarClaveParaCabina((int) $mosi['id_mosi']);
    } catch (Throwable $e) {
        // Un extra del sondeo. Que tropiece no puede dejar a la cabina sin
        // poder preguntar por sus ordenes.
    }

    /**
     * Si hay un video que llevarle al VideoLoop de esta cabina por la red
     * local. Va aparte de 'orden' a proposito: 'orden' es de un solo uso y se
     * consume al entregarla, asi que meter aqui una segunda cosa haria que
     * pedir un diagnostico cancelara una carga a medias, y al reves.
     */
    $videoloopTarea = null;
    try {
        $tarea = VideoLoop::ordenPendiente((int) $mosi['id_mosi'], 'cabina');
        if ($tarea !== null) {
            $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $base = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            if ($host !== '') {
                $videoloopTarea = [
                    'tipo' => (string) $tarea['tipo'],
                    'nonce' => (string) $tarea['nonce'],
                    'nombre' => (string) $tarea['nombre'],
                    'modo' => (string) ($tarea['modo'] ?? 'add'),
                    'url' => $esquema . '://' . $host . $base
                        . '/videoloop_video_descargar.php?id_mosi=' . (int) $mosi['id_mosi']
                        . '&nombre=' . rawurlencode((string) $tarea['nombre']),
                ];
            }
        }
    } catch (Throwable $e) {
        // Otro extra del sondeo: que tropiece no deja a la cabina sin ordenes.
    }

    /**
     * Encargos del panel que se miran al momento: volver a buscar su VideoLoop,
     * decir si tiene configurado el correo, recibir una cuenta nueva.
     *
     * Carril propio, por lo mismo que 'videoloop_tarea': 'orden' se consume al
     * entregarse, asi que si compartieran sitio, pedir un diagnostico
     * cancelaria un rescate a medias.
     */
    $tarea = null;
    try {
        $encargo = TareaCabina::tomar($serie);
        if ($encargo !== null) {
            $tarea = [
                'tipo' => (string) $encargo['tipo'],
                'nonce' => (string) $encargo['nonce'],
                'vence_en_segundos' => TareaCabina::ESPERA_RESPUESTA_SEGUNDOS,
                'datos' => is_array($encargo['datos_ida'] ?? null) ? $encargo['datos_ida'] : [],
            ];
        }
    } catch (Throwable $e) {
        // Un extra mas del sondeo: que tropiece no deja a la cabina sin ordenes.
    }

    $orden = DiagnosticoRed::tomar($serie);
    if ($orden === null) {
        echo json_encode(['ok' => true, 'data' => ['orden' => null, 'logo_inicio' => $logoInicio, 'videoloop_clave' => $videoloopClave, 'videoloop_tarea' => $videoloopTarea, 'tarea' => $tarea, 'temporada' => $temporada]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => ['logo_inicio' => $logoInicio, 'videoloop_clave' => $videoloopClave, 'videoloop_tarea' => $videoloopTarea, 'tarea' => $tarea, 'temporada' => $temporada, 'orden' => [
        'tipo' => 'diagnostico_red',
        'nonce' => (string) $orden['nonce'],
        'solicitado_en' => (int) $orden['solicitado_en'],
        // Cuanto tiempo tiene la cabina para medir y reportar antes de que a
        // nadie le sirva ya la respuesta.
        'vence_en_segundos' => DiagnosticoRed::ESPERA_RESPUESTA_SEGUNDOS,
    ]]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // Un fallo del servidor es 503: reintentable, y sobre todo no 401.
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Servicio de ordenes no disponible'], JSON_UNESCAPED_UNICODE);
}
