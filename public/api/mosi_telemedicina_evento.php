<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\MosiApi;

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responderEvento(405, ['ok' => false, 'error' => 'Metodo no permitido']);

$raw = (string) file_get_contents('php://input');
if (strlen($raw) > 32768) responderEvento(413, ['ok' => false, 'error' => 'Solicitud demasiado grande']);
$body = json_decode($raw, true);
if (!is_array($body)) responderEvento(400, ['ok' => false, 'error' => 'JSON invalido']);

$serie = strtoupper(trim((string) ($body['numero_serie'] ?? '')));
$requestId = textoEvento($body['request_id'] ?? null, 120);
$sesionId = textoEvento($body['sesion_id'] ?? null, 120);
$evento = strtolower(trim((string) ($body['evento'] ?? '')));
// 'intermitencia' no es telemedicina: es un corte del servicio de internet
// en la cabina. Entra por aqui porque esta es la bitacora de eventos del
// modulo, la misma que lee la ficha del panel.
// Lo mismo vale para los cinco de ciclo de vida de la app: arranque, paso a
// segundo plano, vuelta al frente, cierre y cierre inesperado. No son
// telemedicina, pero su sitio es esta bitacora.
$permitidos = [
    'inicio', 'fin', 'cancelacion', 'error', 'intermitencia',
    'app_arranque', 'app_primer_plano', 'app_segundo_plano', 'app_cierre', 'app_caida',
    'medicion_parcial', 'ecg_error',
];
if ($serie === '') responderEvento(422, ['ok' => false, 'error' => 'numero_serie es obligatorio']);
if ($requestId === null) responderEvento(422, ['ok' => false, 'error' => 'request_id es obligatorio']);
if ($sesionId === null) responderEvento(422, ['ok' => false, 'error' => 'sesion_id es obligatorio']);
if (!in_array($evento, $permitidos, true)) responderEvento(422, ['ok' => false, 'error' => 'evento no valido']);

try {
    $pdo = Connection::get();
/*
 * El 401 esta reservado a un rechazo real de credenciales, y nada mas.
 *
 * La app, al recibir 401 o 403 en una llamada autenticada, BORRA la activacion
 * de la cabina: token y numero de serie. Es irreversible sin ir fisicamente al
 * equipo. Y hasta ahora cualquier RuntimeException acababa aqui como 401 --
 * incluida PDOException, que en PHP extiende RuntimeException.
 *
 * Es decir: un ALTER TABLE que falle dentro de asegurarTablas(), o cualquier
 * tropiezo de la base, desactivaba todas las cabinas que latieran en ese rato.
 * Un fallo del servidor no es un token invalido, y no debe costarle la
 * identidad a una cabina que no hizo nada mal.
 */
    try {
        $mosi = MosiApi::autenticar($pdo, $serie);
    } catch (PDOException $e) {
        responderEvento(500, ['ok' => false, 'error' => Security::publicError($e, 'mosi_telemedicina_evento_bd')]);
    } catch (RuntimeException $e) {
        responderEvento(401, ['ok' => false, 'error' => $e->getMessage()]);
    }
    $idMosi = (int) $mosi['id_mosi'];
    $pdo->beginTransaction();

    $duplicado = $pdo->prepare('SELECT id_evento,CONVERT(NVARCHAR(33),fecha_evento,126) fecha_evento FROM vendingm.telemedicina_mosi_eventos WITH (UPDLOCK,HOLDLOCK) WHERE id_mosi=:id AND request_id=:request_id');
    $duplicado->execute(['id' => $idMosi, 'request_id' => $requestId]);
    if ($anterior = $duplicado->fetch(PDO::FETCH_ASSOC)) {
        $pdo->commit();
        responderEvento(200, ['ok' => true, 'data' => ['id_evento' => (int) $anterior['id_evento'], 'fecha_evento' => $anterior['fecha_evento'], 'duplicado' => true]]);
    }

    $config = [
        'inicio' => ['info', 'TELEMEDICINA_INICIO', 'La cabina abrio una consulta de telemedicina.'],
        'fin' => ['info', 'TELEMEDICINA_FIN', 'La cabina finalizo una consulta de telemedicina.'],
        'cancelacion' => ['warning', 'TELEMEDICINA_CANCELADA', 'La consulta de telemedicina se cerro sin finalizar normalmente.'],
        'error' => ['error', 'TELEMEDICINA_ERROR', 'La cabina reporto un error al abrir o cerrar telemedicina.'],
        'intermitencia' => ['warning', 'RED_INTERMITENCIA', 'La cabina perdio la conexion a internet y la recupero.'],
        'app_arranque' => ['info', 'APP_ARRANQUE', 'La app del quiosco arranco.'],
        'app_primer_plano' => ['info', 'APP_PRIMER_PLANO', 'La app volvio al primer plano.'],
        'app_segundo_plano' => ['info', 'APP_SEGUNDO_PLANO', 'La app paso a segundo plano.'],
        'app_cierre' => ['info', 'APP_CIERRE', 'La app del quiosco se cerro.'],
        // Este es el unico de los cinco que es mala noticia: la app estaba en
        // primer plano y el proceso desaparecio sin pasar por el cierre. Un
        // fallo, un ANR o un corte de luz.
        'app_caida' => ['warning', 'APP_CAIDA', 'La app se cerro sin avisar: se detecto al volver a arrancar.'],
        // La toma de signos se dejo a medias: se tomaron algunas mediciones de
        // las que la cabina tiene encendidas, pero no todas. El detalle dice
        // cuantas y cuales faltaron.
        'medicion_parcial' => ['warning', 'MEDICION_PARCIAL', 'La toma de signos se quedo a medias.'],
        // El ECG se intento y no genero trazo. El detalle trae el codigo
        // (ECG-01 a ECG-08) que dice cual de los ocho motivos fue.
        'ecg_error' => ['error', 'ECG_ERROR', 'El ECG no genero trazo.'],
    ][$evento];
    $detalle = textoEvento($body['detalle'] ?? null, 300);
    $payloadDatos = [
        'sesion_id' => $sesionId,
        'detalle' => $detalle,
        'version_name' => textoEvento($body['version_name'] ?? null, 60),
        'version_code' => enteroEvento($body['version_code'] ?? null),
    ];
    if ($evento === 'ecg_error') {
        // El detalle llega como "ECG-04 ECG_SIN_IMAGEN: El ECG no genero la
        // imagen del trazo.". Se parte aqui, no en el navegador: asi el panel
        // puede agrupar por codigo y la clave cruda no se imprime en la
        // bitacora. Si el formato no cuadra se deja el detalle tal cual, que es
        // lo que haria una cabina con otra version.
        if ($detalle !== null && preg_match('/^(ECG-\d{2})\s+(ECG_[A-Z_]+)\s*:\s*(.+)$/u', $detalle, $m)) {
            $payloadDatos['codigo_ecg'] = $m[1];
            $payloadDatos['clave_ecg'] = $m[2];
            $payloadDatos['motivo_ecg'] = textoEvento($m[3], 200);
        }
    }
    if ($evento === 'intermitencia') {
        // Las dos horas del corte viajan en el cuerpo y no se deducen de
        // fecha_evento: el evento llega cuando la red vuelve, que puede ser
        // horas despues de que se cayo, y a veces tras un reinicio.
        $payloadDatos['inicio_offline'] = textoEvento($body['inicio_offline'] ?? null, 40);
        $payloadDatos['fin_offline'] = textoEvento($body['fin_offline'] ?? null, 40);
        $payloadDatos['duracion_segundos'] = enteroEvento($body['duracion_segundos'] ?? null);

        // Pero el reloj de la cabina no es de fiar: son equipos sin SIM, sin
        // nadie que les ponga la hora, y se han visto cortes situados en el
        // futuro. Por eso la app manda tambien cuanto hace que paso cada
        // extremo, medido al enviar el reporte. Eso son dos restas sobre el
        // mismo reloj, asi que valen aunque ese reloj este mal puesto, y aqui
        // se anclan al reloj del servidor, que si es de fiar.
        //
        // Las cabinas con el APK anterior no mandan estos dos campos: ahi se
        // queda lo que diga la cabina, que es lo que habia hasta ahora.
        $haceInicio = enteroEvento($body['hace_segundos_inicio'] ?? null);
        $haceFin = enteroEvento($body['hace_segundos_fin'] ?? null);
        $plausible = $haceInicio !== null && $haceFin !== null
            && $haceFin >= 0 && $haceInicio >= $haceFin
            && $haceInicio <= 2592000; // mas de 30 dias es basura, no un corte
        if ($plausible) {
            $ahora = new DateTimeImmutable('now');
            $inicio = $ahora->sub(new DateInterval('PT' . $haceInicio . 'S'));
            $fin = $ahora->sub(new DateInterval('PT' . $haceFin . 'S'));
            // Lo que dijo la cabina se guarda aparte: sirve para medir cuanto
            // se le ha ido el reloj, que es un diagnostico util por si solo.
            $payloadDatos['inicio_cabina'] = $payloadDatos['inicio_offline'];
            $payloadDatos['fin_cabina'] = $payloadDatos['fin_offline'];
            $payloadDatos['inicio_offline'] = $inicio->format('c');
            $payloadDatos['fin_offline'] = $fin->format('c');
            $payloadDatos['reloj'] = 'servidor';
            $payloadDatos['duracion_segundos'] = $haceInicio - $haceFin;
            try {
                if ($payloadDatos['fin_cabina'] !== null && $payloadDatos['fin_cabina'] !== '') {
                    $dicha = new DateTimeImmutable((string) $payloadDatos['fin_cabina']);
                    $payloadDatos['desfase_segundos'] = $dicha->getTimestamp() - $fin->getTimestamp();
                }
            } catch (Exception $e) {
                // Una fecha ilegible de la cabina no vale una peticion fallida.
                $payloadDatos['desfase_segundos'] = null;
            }
        }
    }
    $payload = json_encode($payloadDatos, JSON_UNESCAPED_UNICODE);
    $insertar = $pdo->prepare('INSERT INTO vendingm.telemedicina_mosi_eventos(id_mosi,nivel,codigo,mensaje,payload_json,request_id,sesion_id,tipo_evento) OUTPUT INSERTED.id_evento,CONVERT(NVARCHAR(33),INSERTED.fecha_evento,126) VALUES(:id,:nivel,:codigo,:mensaje,:payload,:request_id,:sesion_id,:tipo)');
    $insertar->execute([
        'id' => $idMosi, 'nivel' => $config[0], 'codigo' => $config[1], 'mensaje' => $config[2],
        'payload' => $payload, 'request_id' => $requestId, 'sesion_id' => $sesionId, 'tipo' => $evento,
    ]);
    $registro = $insertar->fetch(PDO::FETCH_NUM);
    $pdo->prepare('UPDATE vendingm.telemedicina_mosi SET ultima_conexion=SYSDATETIME(),fecha_actualizacion=SYSDATETIME() WHERE id_mosi=:id')->execute(['id' => $idMosi]);
    $pdo->commit();
    responderEvento(201, ['ok' => true, 'data' => ['id_evento' => (int) $registro[0], 'fecha_evento' => $registro[1], 'duplicado' => false]]);
} catch (RuntimeException $e) {
    // La autenticacion ya se resolvio arriba. Lo que llegue hasta aqui es un
    // fallo del servidor, asi que se responde 500: con 401 la cabina se
    // desactivaria sola.
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    responderEvento(500, ['ok' => false, 'error' => Security::publicError($e, 'mosi_telemedicina_evento')]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    responderEvento(500, ['ok' => false, 'error' => Security::publicError($e, 'mosi_telemedicina_evento')]);
}

function responderEvento(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function textoEvento(mixed $valor, int $maximo): ?string
{
    $texto = trim((string) ($valor ?? ''));
    if ($texto === '') return null;
    return function_exists('mb_substr') ? mb_substr($texto, 0, $maximo) : substr($texto, 0, $maximo);
}

function enteroEvento(mixed $valor): ?int
{
    return filter_var($valor, FILTER_VALIDATE_INT) === false ? null : (int) $valor;
}
