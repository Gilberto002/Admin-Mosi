<?php
// public/api/planograma_analizar.php
// Paso 1 de "Carga para lentos": recibe el planograma visual, lo aplana a
// carriles, lo cruza contra el catalogo y devuelve lo que falta.
//
// NO escribe nada en la base: es solo lectura. La carga real ocurre en
// planograma_cargar.php, despues de que la persona confirme.
//
// El archivo subido se conserva en un temporal y su ruta queda en la sesion
// bajo un token. El paso 2 vuelve a leer DE ESE ARCHIVO, no de lo que mande
// el navegador: asi la estructura (carriles, codigos, capacidades) siempre
// sale del Excel original y el cliente solo puede aportar los campos que la
// persona tecleo.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Import\ExcelPlanogramaReader;
use App\Import\PlanogramaAnalizador;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');

/** Minutos que vive un analisis antes de pedir que se vuelva a subir. */
const PLANOGRAMA_VIGENCIA_MINUTOS = 60;

function jsonError(string $mensaje, int $codigo = 400): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Método no permitido.', 405);
}

$numeroSerie = trim((string) ($_POST['numero_serie'] ?? ''));
if ($numeroSerie === '') {
    jsonError('Falta el número de serie de la máquina principal.');
}

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    jsonError('No se recibió el archivo del planograma (o hubo un error al subirlo).');
}

$archivo   = $_FILES['archivo'];
$extension = strtolower((string) pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
if (!in_array($extension, ['xlsx', 'xls'], true)) {
    jsonError('El archivo debe ser .xlsx o .xls.');
}
if ($archivo['size'] > 15 * 1024 * 1024) {
    jsonError('El archivo es demasiado grande (máx. 15 MB).');
}

$ruta = sys_get_temp_dir() . '/planograma_' . bin2hex(random_bytes(8)) . '.' . $extension;
if (!move_uploaded_file($archivo['tmp_name'], $ruta)) {
    jsonError('No se pudo guardar el archivo subido.', 500);
}

try {
    $lectura  = (new ExcelPlanogramaReader())->leer($ruta);
    $analisis = (new PlanogramaAnalizador(Connection::get()))
        ->analizar($lectura['carriles'], $numeroSerie);

    // Se limpia cualquier analisis anterior de esta misma sesion para no ir
    // dejando temporales sueltos si la persona sube varios archivos seguidos.
    foreach ($_SESSION as $clave => $valor) {
        if (str_starts_with((string) $clave, 'planograma_') && is_array($valor)) {
            if (isset($valor['ruta']) && is_file((string) $valor['ruta'])) {
                @unlink((string) $valor['ruta']);
            }
            unset($_SESSION[$clave]);
        }
    }

    $token = bin2hex(random_bytes(16));
    $_SESSION['planograma_' . $token] = [
        'ruta'         => $ruta,
        'numero_serie' => $numeroSerie,
        'nombre'       => (string) $archivo['name'],
        'expira'       => time() + PLANOGRAMA_VIGENCIA_MINUTOS * 60,
    ];

    echo json_encode([
        'ok'   => true,
        'data' => $analisis + [
            'token'           => $token,
            'archivo'         => (string) $archivo['name'],
            'avisos_lectura'  => $lectura['avisos'],
            'vigencia_minutos' => PLANOGRAMA_VIGENCIA_MINUTOS,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\PDOException $e) {
    @unlink($ruta);
    jsonError(\App\Security\Security::publicError($e, 'api'), 500);
} catch (\RuntimeException $e) {
    // Validacion de negocio: planograma ilegible, serial inexistente,
    // maquina sin sucursal. Mensaje claro, no el generico.
    @unlink($ruta);
    jsonError($e->getMessage(), 422);
} catch (\Throwable $e) {
    @unlink($ruta);
    jsonError(\App\Security\Security::publicError($e, 'api'), 500);
}
