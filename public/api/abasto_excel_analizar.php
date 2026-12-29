<?php
// public/api/abasto_excel_analizar.php
// Vista previa de un resurtido por Excel desde "Abasto por maquina".
//
// NO ESCRIBE NADA. Lee la plantilla de carga de stock (la de 13 columnas
// que genera plantilla_stock.php), la cruza contra lo que la maquina tiene
// HOY y devuelve dos cosas:
//
//   - cambios: los carriles que cambian de medicamento, y si ese cambio se
//     puede cerrar moviendo las piezas o hay que vaciar el carril primero.
//   - lineas: cuanto de cada renglon cabe de verdad, ya contando esos
//     cambios.
//
// Las cuentas viven en App\Vending (AbastoCambioCarril, AbastoExcelReparto)
// y se derivan desde AbastoExcelAnalisis, el mismo punto que usa el
// endpoint que aplica: asi no pueden divergir.
//
// Acepta el archivo (primera vez) o un token (volver a analizar el mismo
// archivo con otras opciones, como incluir los lotes repetidos). Asi la
// casilla de la pantalla no obliga a subirlo de nuevo.
//
// El archivo se conserva en un temporal y su ruta queda en la sesion bajo
// un token, igual que planograma_analizar.php. El paso que aplica vuelve a
// leer DE ESE ARCHIVO y rederiva todo contra el estado del momento: el
// navegador no manda el plan, solo confirma.
//
// DE DONDE SALEN LAS CANTIDADES (cambio del 22/12/2026).
//
// Del STOCK REAL DE LA SUCURSAL, no del Excel. Estos archivos resultaron no
// ser confiables en ningun numero: unos traian el contenido de la maquina en
// vez de la entrega, otros caducidades imposibles ("2028-27", mes 27), otros
// lotes ya vendidos. Ahora el Excel se lee solo para saber QUE MEDICAMENTO VA
// EN QUE CARRIL, y las piezas, el lote y la caducidad los pone la sucursal,
// que es quien los tiene de verdad.
//
// Cada renglon muestra dos cifras nuevas: lo que la sucursal tiene disponible
// y lo que se va a traspasar (el hueco del carril, o menos si la sucursal no
// alcanza). Ver App\Vending\AbastoSucursalStock.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Vending\AbastoExcelAnalisis;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Minutos que vive un analisis antes de pedir que se vuelva a subir. */
const ABASTO_VIGENCIA_MINUTOS = 60;

function abastoError(string $mensaje, int $codigo = 400): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abastoError('Metodo no permitido.', 405);
}

$apartarRepetidos = !empty($_POST['apartar_repetidos']) && $_POST['apartar_repetidos'] !== '0';
$tokenPrevio      = trim((string) ($_POST['token'] ?? ''));

$nuevoArchivo = isset($_FILES['archivo']) && $_FILES['archivo']['error'] === UPLOAD_ERR_OK;

if ($tokenPrevio !== '' && !$nuevoArchivo) {
    // Volver a analizar el archivo que ya esta en la sesion. La maquina sale
    // de ahi tambien: no se acepta del navegador, que podria apuntar a otra.
    if (!preg_match('/^[a-f0-9]{32}$/', $tokenPrevio)) {
        abastoError('Analisis invalido. Vuelve a subir el archivo.', 422);
    }
    $clavePrevia = 'abasto_excel_' . $tokenPrevio;
    $guardado    = $_SESSION[$clavePrevia] ?? null;
    if (!is_array($guardado) || (int) ($guardado['expira'] ?? 0) < time() || !is_file((string) $guardado['ruta'])) {
        abastoError('El analisis caduco. Vuelve a subir el archivo.', 410);
    }
    $ruta       = (string) $guardado['ruta'];
    $idMaquina  = (int) $guardado['id_maquina'];
    $nombre     = (string) ($guardado['nombre'] ?? 'archivo.xlsx');
    $token      = $tokenPrevio;
    $conservar  = true;
} else {
    $idMaquina = filter_var($_POST['id_maquina'] ?? null, FILTER_VALIDATE_INT);
    if (!$idMaquina) {
        abastoError('Falta la maquina.', 422);
    }
    if (!$nuevoArchivo) {
        abastoError('No se recibio el archivo (o hubo un error al subirlo).');
    }

    $archivo   = $_FILES['archivo'];
    $extension = strtolower((string) pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['xlsx', 'xls'], true)) {
        abastoError('El archivo debe ser .xlsx o .xls.');
    }
    if ($archivo['size'] > 15 * 1024 * 1024) {
        abastoError('El archivo es demasiado grande (max. 15 MB).');
    }

    $ruta = sys_get_temp_dir() . '/abasto_' . bin2hex(random_bytes(8)) . '.' . $extension;
    if (!move_uploaded_file($archivo['tmp_name'], $ruta)) {
        abastoError('No se pudo guardar el archivo subido.', 500);
    }
    $nombre    = (string) $archivo['name'];
    $token     = null;
    $conservar = false;
}
try {
    $pdo = Connection::get();

    if (!Auth::canAccessMachine($pdo, $idMaquina)) {
        abastoError('No tienes acceso a esta maquina.', 403);
    }

    $analisis = AbastoExcelAnalisis::de($pdo, $ruta, $idMaquina, $apartarRepetidos);

    if ($token === null) {
        // Se limpian analisis anteriores de esta misma sesion para no ir
        // dejando temporales sueltos si se suben varios archivos seguidos.
        foreach ($_SESSION as $clave => $valor) {
            if (str_starts_with((string) $clave, 'abasto_excel_') && is_array($valor)) {
                if (isset($valor['ruta']) && is_file((string) $valor['ruta'])) {
                    @unlink((string) $valor['ruta']);
                }
                unset($_SESSION[$clave]);
            }
        }

        $token = bin2hex(random_bytes(16));
        $_SESSION['abasto_excel_' . $token] = [
            'ruta'       => $ruta,
            'id_maquina' => $idMaquina,
            'nombre'     => $nombre,
            'expira'     => time() + ABASTO_VIGENCIA_MINUTOS * 60,
        ];
        $conservar = true;
    }

    echo json_encode([
        'ok'   => true,
        'data' => [
            'token'             => $token,
            'lineas'            => $analisis['lineas'],
            'resumen'           => $analisis['resumen'],
            'cambios'           => $analisis['cambios'],
            'altas_pendientes'  => $analisis['altas'],
            'sin_sucursal'      => array_keys(array_filter(
                $analisis['sucursales'], static fn($s) => $s === null
            )),
            'cabinas'           => count($analisis['porCabina']),
            'archivo'           => $nombre,
            'apartar_repetidos' => $apartarRepetidos,
            // Para que la pantalla sepa que columnas pintar y deje de ofrecer
            // opciones que solo tenian sentido cuando el Excel mandaba.
            'modo_sucursal'     => $analisis['modo_sucursal'],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    abastoError($e->getMessage(), 400);
} finally {
    if (!$conservar && is_file($ruta)) {
        @unlink($ruta);
    }
}
