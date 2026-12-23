<?php
declare(strict_types=1);

/**
 * Fija la temporada visual: de UNA cabina (id_mosi) o de TODAS a la vez
 * (alcance = "todas"). Mandar "ninguna" la quita.
 *
 * El alcance se pide explicito. Dejar que la falta de id_mosi significara
 * "todas" convertiria un fallo de la pantalla -- un id que llega vacio -- en un
 * cambio a todo el parque, y nadie se enteraria hasta verlo en las cabinas.
 *
 * De una sola cabina: el adorno que pinta en su pantalla de
 * inicio y de reposo. Mandar "ninguna" lo quita.
 *
 * Igual que mosi_logo_inicio.php, guardar aqui solo deja escrito cual debe ser.
 * La cabina lo recoge en su siguiente sondeo -- hasta 30 segundos -- y lo aplica
 * ella sola, porque mosi_orden_consultar.php lleva la temporada en cada vuelta.
 *
 * Esa forma declarativa es la que evita llevar aqui la cuenta de que cabina
 * aplico que: una cabina reinstalada o un equipo cambiado se corrigen solos en
 * el siguiente sondeo, sin que nadie tenga que acordarse.
 *
 * No hay rangos de fecha a proposito. La temporada se queda puesta hasta que
 * alguien la cambie, de modo que lo que se ve en el panel es lo que hay en la
 * cabina. Una fecha mal escrita no se descubre hasta que ya paso.
 */

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Telemedicina\TemporadaVisual;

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
    $todas = (($body['alcance'] ?? '') === 'todas');

    $idMosi = null;
    if (!$todas) {
        $idMosi = filter_var($body['id_mosi'] ?? null, FILTER_VALIDATE_INT);
        if ($idMosi === false || $idMosi === null || $idMosi <= 0) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Hace falta el id de la MOSI'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $clave = TemporadaVisual::valida($body['temporada'] ?? null);
    if ($clave === null) {
        http_response_code(422);
        echo json_encode([
            'ok' => false,
            'error' => 'Esa temporada no esta en el catalogo',
            'catalogo' => array_keys(TemporadaVisual::CATALOGO),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo = Connection::get();

    // La columna se crea sola la primera vez. Si el usuario de base no tiene
    // permiso de ALTER, asignar() devuelve false y hay que decirlo claro: el
    // sintoma seria una cabina que nunca cambia de adorno y nadie sabiendo por que.
    if ($todas) {
        $cambiadas = TemporadaVisual::asignarATodas($pdo, $clave);
        if ($cambiadas === null) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'error' => 'No se pudo guardar: falta la columna temporada_visual en '
                    . 'vendingm.telemedicina_mosi y no se pudo crear sola. '
                    . 'Revisa que el usuario de base pueda hacer ALTER TABLE.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok' => true,
            'data' => [
                'alcance' => 'todas',
                'cambiadas' => $cambiadas,
                'temporada' => $clave,
                'nombre' => TemporadaVisual::CATALOGO[$clave]['nombre'],
                'aplica_en_segundos' => 30,
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!TemporadaVisual::asignar($pdo, (int) $idMosi, $clave)) {
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'error' => 'No se pudo guardar: falta la columna temporada_visual en '
                . 'vendingm.telemedicina_mosi y no se pudo crear sola. '
                . 'Revisa que el usuario de base pueda hacer ALTER TABLE.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'data' => [
            'id_mosi' => (int) $idMosi,
            'temporada' => $clave,
            'nombre' => TemporadaVisual::CATALOGO[$clave]['nombre'],
            // Para que la pantalla pueda decir "lo vera en medio minuto" en vez
            // de dar a entender que el cambio ya esta en la cabina.
            'aplica_en_segundos' => 30,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[mosi_temporada] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la temporada'], JSON_UNESCAPED_UNICODE);
}
