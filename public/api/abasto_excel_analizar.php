<?php
// public/api/abasto_excel_analizar.php
// Vista previa de un resurtido por Excel desde "Abasto por maquina".
//
// NO ESCRIBE NADA. Lee el Excel de carga de stock -- la plantilla de 13
// columnas que genera plantilla_stock.php --, lo cruza contra lo que la
// maquina tiene HOY y devuelve, renglon por renglon, cuanto cabe de verdad.
// La cuenta vive en App\Vending\AbastoExcelReparto, que se prueba sola.
//
// La carga la ejecuta el navegador contra api/resurtir_vendingm.php, el
// mismo endpoint que ya usa el surtido manual de esta pantalla: no se
// agrega una segunda via de escritura que mantener.
//
// Por que hacia falta: la columna Stock del Excel son PIEZAS QUE LLEGAN,
// no el nivel al que debe quedar el carril -- asi la lee LoteRegistrador,
// que hace cantidad_actual + cantidad. Cargar sobre una maquina a medias
// nunca estuvo prohibido; lo que faltaba era ver ANTES cuanto de lo que
// traes cabe y cuanto va a sobrar, en vez de descubrirlo entre decenas de
// avisos de "carril lleno" al final de la carga. De ahi la costumbre de
// vaciar la maquina para volver a llenarla, que no era necesaria.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Import\ExcelPlanimetriaReader;
use App\Vending\AbastoExcelReparto;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function abastoError(string $mensaje, int $codigo = 400): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    abastoError('Metodo no permitido.', 405);
}

$idMaquina = filter_var($_POST['id_maquina'] ?? null, FILTER_VALIDATE_INT);
if (!$idMaquina) {
    abastoError('Falta la maquina.', 422);
}

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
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

try {
    $pdo = Connection::get();

    if (!Auth::canAccessMachine($pdo, $idMaquina)) {
        abastoError('No tienes acceso a esta maquina.', 403);
    }

    $filas = (new ExcelPlanimetriaReader())->leer($ruta);
    if ($filas === []) {
        abastoError('El Excel no trae ninguna fila que se pueda leer. '
            . 'Usa la plantilla de carga de stock, con sus encabezados en la primera fila.');
    }

    // Cabina N -> maquina, por orden de alta: mismo criterio que
    // PlanimetriaImportador, el unico estable en vendingm.maquinas. Se
    // resuelve aqui, en el servidor, porque esta pantalla solo distingue
    // "maestra" y "esclava" y ya hay unidades de tres cabinas.
    $stmtSec = $pdo->prepare(
        'SELECT id_maquina FROM vendingm.maquinas
          WHERE id_maquina_padre = :padre AND rol_maquina = 2
          ORDER BY id_maquina'
    );
    $stmtSec->execute(['padre' => $idMaquina]);
    $porCabina = [1 => $idMaquina];
    foreach (array_map('intval', $stmtSec->fetchAll(PDO::FETCH_COLUMN)) as $i => $idSec) {
        $porCabina[$i + 2] = $idSec;
    }

    // Estado de hoy. Se excluyen los multiplos de 10, que no existen en la
    // maquina (misma regla que AbastoMaquinas y que el lector del Excel).
    $marcas  = implode(',', array_fill(0, count($porCabina), '?'));
    $stmtCar = $pdo->prepare(
        "SELECT ca.id_maquina, ca.numero_carril, ca.cantidad_actual,
                CASE WHEN ca.capacidad_maxima > 0 THEN ca.capacidad_maxima ELSE 0 END AS capacidad,
                p.codigo_barras, p.nombre
           FROM vendingm.carriles ca
           INNER JOIN vendingm.productos p ON p.id_producto = ca.id_producto
          WHERE ca.id_maquina IN ({$marcas})
            AND ca.numero_carril % 10 <> 0"
    );
    $stmtCar->execute(array_values($porCabina));

    $hoy = [];
    foreach ($stmtCar->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $hoy[(int) $c['id_maquina'] . ':' . (int) $c['numero_carril']] = [
            'stock'         => (int) $c['cantidad_actual'],
            'capacidad'     => (int) $c['capacidad'],
            'codigo_barras' => trim((string) $c['codigo_barras']),
            'nombre'        => trim((string) $c['nombre']),
        ];
    }

    $reparto = AbastoExcelReparto::repartir($filas, $porCabina, $hoy);

    echo json_encode([
        'ok'   => true,
        'data' => [
            'lineas'  => $reparto['lineas'],
            'resumen' => $reparto['resumen'],
            'cabinas' => count($porCabina),
            'archivo' => (string) $archivo['name'],
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    abastoError($e->getMessage(), 400);
} finally {
    if (is_file($ruta)) {
        @unlink($ruta);
    }
}
