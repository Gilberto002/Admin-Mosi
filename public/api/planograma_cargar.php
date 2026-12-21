<?php
// public/api/planograma_cargar.php
// Paso 2 de "Carga para lentos": confirma y ejecuta la carga real.
//
// ESTE SI ESCRIBE: termina en PlanimetriaImportador, que genera traspasos
// reales y descuenta del inventario de la sucursal. De ahi que el paso previo
// en pantalla pida confirmacion expresa.
//
// La estructura NO se toma del navegador: se relee el planograma original
// guardado en el paso 1 y se vuelve a analizar. Del cliente solo se aceptan
// los datos que una persona tecleo -- lote, caducidad y cantidades -- y aun
// esos se validan contra la capacidad real del carril.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Import\ExcelPlanogramaReader;
use App\Import\PlanimetriaImportador;
use App\Import\PlanogramaAnalizador;
use App\Import\PlanogramaExcelBuilder;
use App\Import\PlanimetriaHistorial;

// Igual que maquina_importar_stock.php: una carga completa dispara cientos
// de traspasos y se pasa del limite por defecto de PHP.
set_time_limit(0);
ini_set('max_execution_time', '0');

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');

/** @param array<string,mixed> $extra */
function jsonError(string $mensaje, int $codigo = 400, array $extra = []): never
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Método no permitido.', 405);
}

$cuerpo = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($cuerpo)) {
    jsonError('Cuerpo de la petición inválido (se esperaba JSON).');
}

$token = (string) ($cuerpo['token'] ?? '');
$clave = 'planograma_' . $token;
if ($token === '' || !isset($_SESSION[$clave]) || !is_array($_SESSION[$clave])) {
    jsonError('La sesión del planograma expiró o no existe. Vuelve a subir el archivo.', 410);
}

$guardado = $_SESSION[$clave];
if ((int) ($guardado['expira'] ?? 0) < time()) {
    if (is_file((string) $guardado['ruta'])) {
        @unlink((string) $guardado['ruta']);
    }
    unset($_SESSION[$clave]);
    jsonError('El análisis del planograma caducó. Vuelve a subir el archivo.', 410);
}

$ruta        = (string) $guardado['ruta'];
$numeroSerie = (string) $guardado['numero_serie'];
if (!is_file($ruta)) {
    unset($_SESSION[$clave]);
    jsonError('Ya no está el archivo del planograma. Vuelve a subirlo.', 410);
}

$productosCliente  = is_array($cuerpo['productos'] ?? null) ? $cuerpo['productos'] : [];
$cantidadesCliente = is_array($cuerpo['cantidades'] ?? null) ? $cuerpo['cantidades'] : [];

try {
    $pdo = Connection::get();

    // 1. La verdad estructural sale del archivo, no del navegador.
    $lectura  = (new ExcelPlanogramaReader())->leer($ruta);
    $analisis = (new PlanogramaAnalizador($pdo))->analizar($lectura['carriles'], $numeroSerie);

    // 2. Nada de lo que bloquea puede haberse "resuelto" desde el cliente.
    $sinCatalogo = array_values(array_filter(
        $analisis['productos'],
        static fn(array $p): bool => $p['estado'] !== 'ok'
    ));
    if ($sinCatalogo !== []) {
        jsonError(
            'Hay ' . count($sinCatalogo) . ' producto(s) que no están en el catálogo por código de '
            . 'barras. Dalos de alta en Productos antes de cargar.',
            422,
            ['productos' => array_map(
                static fn(array $p): array => [
                    'codigo_barras' => $p['codigo_barras'],
                    'sustancia'     => $p['sustancia_activa'],
                ],
                $sinCatalogo
            )]
        );
    }

    $carrilesMalos = array_values(array_filter(
        $analisis['carriles'],
        static fn(array $c): bool => $c['estado_carril'] !== 'ok'
    ));
    if ($carrilesMalos !== []) {
        jsonError(
            'Hay ' . count($carrilesMalos) . ' carril(es) que la unidad no puede recibir.',
            422,
            ['carriles' => array_map(
                static fn(array $c): array => [
                    'ubicacion' => $c['ubicacion_carril'],
                    'cabina'    => $c['cabina'],
                    'motivo'    => $c['motivo_carril'],
                ],
                $carrilesMalos
            )]
        );
    }

    // 3. Lote y caducidad: obligatorios por producto (decision del usuario).
    $productosPorCodigo = [];
    $faltantes = [];
    foreach ($analisis['productos'] as $p) {
        $codigo   = (string) $p['codigo_barras'];
        $tecleado = is_array($productosCliente[$codigo] ?? null) ? $productosCliente[$codigo] : [];

        $lote      = trim((string) ($tecleado['numero_lote'] ?? ''));
        $caducidad = trim((string) ($tecleado['fecha_caducidad'] ?? ''));

        if ($lote === '') {
            $faltantes[] = ['codigo_barras' => $codigo, 'campo' => 'numero_lote'];
        }
        // La caducidad de un medicamento se imprime como MES/ANIO, sin dia.
        // La pantalla manda ya "Y-m-01", pero se acepta tambien "Y-m" por si
        // la llamada viene de otro sitio: el dia 1 es el criterio acordado
        // con el usuario (2026-12-21), no una suposicion de este archivo.
        if (preg_match('/^\d{4}-\d{2}$/', $caducidad)) {
            $caducidad .= '-01';
        }

        if ($caducidad === '') {
            $faltantes[] = ['codigo_barras' => $codigo, 'campo' => 'fecha_caducidad'];
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $caducidad)
            || !checkdate((int) substr($caducidad, 5, 2), (int) substr($caducidad, 8, 2), (int) substr($caducidad, 0, 4))) {
            $faltantes[] = ['codigo_barras' => $codigo, 'campo' => 'fecha_caducidad', 'motivo' => 'fecha inválida'];
        }

        $productosPorCodigo[$codigo] = [
            // nombre/clave salen del CATALOGO, no del cliente: son la
            // identidad del producto y no se dejan sobrescribir desde fuera.
            'clave'            => (string) $p['clave'],
            'nombre'           => (string) $p['nombre'],
            'nombre_comercial' => (string) ($p['nombre_comercial'] ?? ''),
            'numero_lote'      => $lote,
            'fecha_caducidad'  => $caducidad,
        ];
    }
    if ($faltantes !== []) {
        jsonError('Faltan lote o fecha de caducidad.', 422, ['faltantes' => $faltantes]);
    }

    // 4. Cantidades: del cliente, pero topadas por la capacidad del carril.
    $carriles = [];
    $ajustadas = [];
    foreach ($analisis['carriles'] as $c) {
        $llave     = $c['cabina'] . ':' . $c['ubicacion_carril'];
        $capacidad = (int) $c['capacidad_slot'];
        $pedida    = array_key_exists($llave, $cantidadesCliente)
            ? (int) $cantidadesCliente[$llave]
            : $capacidad;                       // por omision, el carril va lleno

        $cantidad = max(0, min($pedida, $capacidad));
        if ($cantidad !== $pedida) {
            $ajustadas[] = ['carril' => $llave, 'pedida' => $pedida, 'aplicada' => $cantidad];
        }

        $c['cantidad'] = $cantidad;
        $carriles[] = $c;
    }

    // 5. Mismo Excel que la plantilla, mismo importador que el boton de siempre.
    $rutaExcel = (new PlanogramaExcelBuilder())->construir($carriles, $productosPorCodigo);

    $sesion     = Auth::user();
    $usuario    = $sesion ? (string) $sesion['email'] : 'admin-web';
    $idOperador = Auth::id();

    try {
        // 2026-12-21 -- AJUSTE DE PORT (quitar al devolver el modulo a MDM).
        // En api-mdm-salud el historial es App\Maquinas\PlanimetriaHistorial:
        // estatico, recibe el PDO y escribe en
        // vendingm.planimetrias_historial(_detalle). En Admin-Mosi la clase es
        // App\Import\PlanimetriaHistorial: se instancia con el PDO y escribe
        // en vendingm.planimetria_cargas / planimetria_carga_detalle, y el id
        // que la indexa es 'id_carga_planimetria', no 'id_planimetria'. Traer
        // la clase de MDM habria escrito en dos tablas que esta base de datos
        // no tiene. Esto es el mismo idioma que ya usa api/subir_stock.php.
        $nombreOriginal = (string) ($guardado['nombre'] ?? 'planograma.xlsx');

        $resultado = (new PlanimetriaImportador($pdo))->importar(
            $rutaExcel,
            $numeroSerie,
            $usuario,
            $idOperador,
            $nombreOriginal,
            Auth::id()
        );

        try {
            // $ruta es el planograma que subio el usuario, no el Excel
            // derivado que se le genera al importador: se conserva el original.
            $resultado['archivo_original'] = (new PlanimetriaHistorial($pdo))->guardarArchivo(
                (int) $resultado['id_carga_planimetria'],
                $ruta,
                $nombreOriginal
            );
        } catch (\Throwable $archivoError) {
            error_log('No se pudo conservar el planograma '
                . (int) $resultado['id_carga_planimetria'] . ': ' . $archivoError->getMessage());
            $resultado['advertencia_archivo'] =
                'La carga terminó, pero no se pudo conservar el planograma original.';
        }
    } finally {
        if (is_file($rutaExcel)) {
            @unlink($rutaExcel);
        }
    }

    // El analisis ya se consumio: se cierra para que no se pueda repetir la
    // carga con el mismo token por un doble clic.
    if (is_file($ruta)) {
        @unlink($ruta);
    }
    unset($_SESSION[$clave]);

    if ($ajustadas !== []) {
        $resultado['cantidades_ajustadas'] = $ajustadas;
    }

    echo json_encode(['ok' => true, 'data' => $resultado], JSON_UNESCAPED_UNICODE);
} catch (\PDOException $e) {
    jsonError(\App\Security\Security::publicError($e, 'api'), 500);
} catch (\RuntimeException $e) {
    jsonError($e->getMessage(), 422);
} catch (\Throwable $e) {
    jsonError(\App\Security\Security::publicError($e, 'api'), 500);
}
