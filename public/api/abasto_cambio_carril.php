<?php
// public/api/abasto_cambio_carril.php
// Aplica los cambios de carril que la persona confirmo en la vista previa
// del resurtido por Excel.
//
// MUEVE PIEZAS, NO LAS DA DE BAJA. Cuando un medicamento se muda de carril
// -- lo normal cuando dos carriles se intercambian --, sus lotes viajan
// con el. Nada sale de la maquina, asi que no hay merma. Esa es toda la
// diferencia con vaciar la unidad para volver a llenarla, que registra
// cada pieza como perdida aunque siga fisicamente dentro.
//
// El navegador NO manda el plan: manda el token del archivo que ya subio y
// la confirmacion. Aqui se vuelve a leer ese Excel y se rederiva todo
// contra el estado del momento (AbastoExcelAnalisis, el mismo punto que
// uso la vista previa). Si entre la vista previa y la confirmacion alguien
// mas movio la maquina, se aplica lo que corresponde AHORA, no lo que se
// vio hace diez minutos.
//
// Al terminar se devuelve el analisis ya rehecho, para que la pantalla
// siga con la carga sobre el estado nuevo sin volver a subir el archivo.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Vending\AbastoCambioCarrilAplicador;
use App\Vending\AbastoExcelAnalisis;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function cambioError(string $mensaje, int $codigo = 400): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cambioError('Metodo no permitido.', 405);
}

$cuerpo = json_decode(file_get_contents('php://input'), true);
if (!is_array($cuerpo)) {
    $cuerpo = $_POST;
}

$token = trim((string) ($cuerpo['token'] ?? ''));
// Solo afecta a la vista previa que se devuelve al final: los cambios de
// carril no dependen de esta casilla.
$apartarRepetidos = !empty($cuerpo['apartar_repetidos']);
if ($token === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    cambioError('Falta el analisis del Excel. Vuelve a subir el archivo.', 422);
}

$clave = 'abasto_excel_' . $token;
if (!isset($_SESSION[$clave]) || !is_array($_SESSION[$clave])) {
    cambioError('El analisis caduco o no existe. Vuelve a subir el archivo.', 410);
}

$guardado = $_SESSION[$clave];
$ruta     = (string) ($guardado['ruta'] ?? '');
if ((int) ($guardado['expira'] ?? 0) < time() || !is_file($ruta)) {
    if (is_file($ruta)) {
        @unlink($ruta);
    }
    unset($_SESSION[$clave]);
    cambioError('El analisis caduco. Vuelve a subir el archivo.', 410);
}

$idMaquina = (int) ($guardado['id_maquina'] ?? 0);

try {
    $pdo = Connection::get();

    if (!Auth::canAccessMachine($pdo, $idMaquina)) {
        cambioError('No tienes acceso a esta maquina.', 403);
    }

    $analisis = AbastoExcelAnalisis::de($pdo, $ruta, $idMaquina);

    $porAplicar = array_values(array_filter(
        $analisis['cambios'],
        static fn(array $c): bool => $c['tipo'] !== 'bloqueado'
    ));
    if ($porAplicar === []) {
        cambioError(
            'Ya no queda ningun cambio de carril que aplicar. Si antes los habia, '
            . 'revisa la vista previa: la maquina pudo haberse movido.',
            409
        );
    }

    $sesion  = Auth::user();
    $usuario = $sesion ? (string) ($sesion['email'] ?? '') : '';

    $hecho = AbastoCambioCarrilAplicador::aplicar(
        $pdo,
        $idMaquina,
        $analisis['cambios'],
        $analisis['hoy'],
        $usuario,
        (string) ($guardado['nombre'] ?? '')
    );

    // El estado cambio: se rederiva para que la pantalla siga con la carga
    // sobre lo que la maquina tiene AHORA, sin volver a subir el archivo.
    $despues = AbastoExcelAnalisis::de($pdo, $ruta, $idMaquina, $apartarRepetidos);

    echo json_encode([
        'ok'   => true,
        'data' => [
            'aplicados'  => $hecho['aplicados'],
            'reubicados' => $hecho['reubicados'],
            'piezas'     => $hecho['piezas'],
            'detalle'    => $hecho['detalle'],
            'altas'      => $hecho['altas'],
            'altas_pendientes' => $despues['altas'],
            'token'      => $token,
            'lineas'     => $despues['lineas'],
            'resumen'    => $despues['resumen'],
            'cambios'    => $despues['cambios'],
            'sin_sucursal' => array_keys(array_filter(
                $despues['sucursales'], static fn($s) => $s === null
            )),
            'archivo'    => (string) ($guardado['nombre'] ?? ''),
            'apartar_repetidos' => $apartarRepetidos,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\PDOException $e) {
    Security::logException($e, 'abasto_cambio_carril');
    cambioError('No se pudieron aplicar los cambios de carril.', 500);
} catch (\Throwable $e) {
    cambioError($e->getMessage(), 400);
}
