<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Import\PlanimetriaHistorial;

Auth::requireLogin();
header('Content-Type: application/json; charset=utf-8');

$serie = trim((string) ($_GET['numero_serie'] ?? ''));
if ($serie === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Falta el numero de serie.']);
    exit;
}

try {
    $pdo = Connection::get();
    (new PlanimetriaHistorial($pdo))->asegurarEsquema();
    $stmt = $pdo->prepare(
        'SELECT id_maquina, rol_maquina, id_maquina_padre FROM vendingm.maquinas WHERE numero_serie = :serie'
    );
    $stmt->execute(['serie' => $serie]);
    $maquina = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$maquina) throw new RuntimeException('Maquina no encontrada.');
    $idPrincipal = (int) $maquina['rol_maquina'] === 2
        ? (int) $maquina['id_maquina_padre']
        : (int) $maquina['id_maquina'];
    if (!Auth::canAccessMachine($pdo, $idPrincipal)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes acceso a esta maquina.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT TOP 1 pc.*, u.nombre, u.apellido
         FROM vendingm.planimetria_cargas pc
         LEFT JOIN vendingm.usuarios u ON u.id_usuario = pc.id_usuario
         WHERE pc.id_maquina_principal = :id
         ORDER BY pc.fecha_carga DESC, pc.id_carga DESC'
    );
    $stmt->execute(['id' => $idPrincipal]);
    $carga = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$carga) {
        echo json_encode(['ok' => true, 'data' => ['carga' => null, 'resumen' => null, 'detalle' => []]], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT d.*, m.numero_serie
         FROM vendingm.planimetria_carga_detalle d
         INNER JOIN vendingm.maquinas m ON m.id_maquina = d.id_maquina
         WHERE d.id_carga = :id
         ORDER BY m.numero_serie, d.numero_carril'
    );
    $stmt->execute(['id' => (int) $carga['id_carga']]);
    $esperado = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $key = $fila['id_maquina'] . ':' . $fila['numero_carril'];
        if (!isset($esperado[$key])) {
            $esperado[$key] = [
                'id_maquina' => (int) $fila['id_maquina'],
                'numero_serie' => $fila['numero_serie'],
                'numero_carril' => (int) $fila['numero_carril'],
                'cantidad_esperada' => 0,
                'productos' => [],
                'lotes' => [],
            ];
        }
        $esperado[$key]['cantidad_esperada'] += (int) $fila['cantidad_esperada'];
        $productoId = $fila['id_producto'] !== null ? (int) $fila['id_producto'] : 0;
        $esperado[$key]['productos'][$productoId] = $fila['producto'] ?: ($fila['clave'] ?: $fila['codigo_barras']);
        if ($fila['numero_lote']) $esperado[$key]['lotes'][] = $fila['numero_lote'];
    }

    $stmt = $pdo->prepare(
        'SELECT m.id_maquina, m.numero_serie, ca.numero_carril, ISNULL(ca.cantidad_actual, 0) cantidad_actual,
                COALESCE(ca.id_producto, l.id_producto) id_producto, p.nombre producto_actual
         FROM vendingm.maquinas m
         INNER JOIN vendingm.carriles ca ON ca.id_maquina = m.id_maquina
         LEFT JOIN vendingm.lotes l ON l.id_lote = ca.id_lote_actual
         LEFT JOIN vendingm.productos p ON p.id_producto = COALESCE(ca.id_producto, l.id_producto)
         WHERE (m.id_maquina = :id OR m.id_maquina_padre = :id2) AND ca.numero_carril % 10 <> 0'
    );
    $stmt->execute(['id' => $idPrincipal, 'id2' => $idPrincipal]);
    $actual = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $actual[$fila['id_maquina'] . ':' . $fila['numero_carril']] = [
            'id_maquina' => (int) $fila['id_maquina'],
            'numero_serie' => $fila['numero_serie'],
            'numero_carril' => (int) $fila['numero_carril'],
            'cantidad_actual' => (int) $fila['cantidad_actual'],
            'id_producto_actual' => $fila['id_producto'] !== null ? (int) $fila['id_producto'] : null,
            'producto_actual' => $fila['producto_actual'],
        ];
    }

    $detalle = [];
    $resumen = ['sin_cambio' => 0, 'faltante' => 0, 'sobrante' => 0, 'producto_distinto' => 0, 'fuera_planimetria' => 0];
    foreach (array_unique(array_merge(array_keys($esperado), array_keys($actual))) as $key) {
        $e = $esperado[$key] ?? null;
        $a = $actual[$key] ?? null;
        if (!$e && (!$a || ($a['cantidad_actual'] <= 0 && $a['id_producto_actual'] === null))) continue;
        $cantidadEsperada = (int) ($e['cantidad_esperada'] ?? 0);
        $cantidadActual = (int) ($a['cantidad_actual'] ?? 0);
        $productosEsperados = $e ? array_keys($e['productos']) : [];
        $productoActualId = $a['id_producto_actual'] ?? null;

        if (!$e) $estado = 'fuera_planimetria';
        elseif ($productoActualId !== null && !in_array($productoActualId, $productosEsperados, true)) $estado = 'producto_distinto';
        elseif ($cantidadActual < $cantidadEsperada) $estado = 'faltante';
        elseif ($cantidadActual > $cantidadEsperada) $estado = 'sobrante';
        else $estado = 'sin_cambio';
        $resumen[$estado]++;

        $detalle[] = [
            'numero_serie' => $e['numero_serie'] ?? $a['numero_serie'],
            'numero_carril' => $e['numero_carril'] ?? $a['numero_carril'],
            'producto_esperado' => $e ? implode(' / ', array_filter($e['productos'])) : null,
            'producto_actual' => $a['producto_actual'] ?? null,
            'lotes_esperados' => $e ? array_values(array_unique($e['lotes'])) : [],
            'cantidad_esperada' => $cantidadEsperada,
            'cantidad_actual' => $cantidadActual,
            'diferencia' => $cantidadActual - $cantidadEsperada,
            'estado' => $estado,
        ];
    }
    usort($detalle, static fn(array $x, array $y): int => [$x['numero_serie'], $x['numero_carril']] <=> [$y['numero_serie'], $y['numero_carril']]);

    $carga['id_carga'] = (int) $carga['id_carga'];
    $carga['filas_leidas'] = (int) $carga['filas_leidas'];
    $carga['cantidad_esperada'] = (int) $carga['cantidad_esperada'];
    $carga['cargado_por'] = trim((string) (($carga['nombre'] ?? '') . ' ' . ($carga['apellido'] ?? ''))) ?: $carga['usuario_operador'];
    $carga['archivo_disponible'] = !empty($carga['ruta_archivo']);
    unset($carga['ruta_archivo'], $carga['nombre'], $carga['apellido']);
    echo json_encode(['ok' => true, 'data' => ['carga' => $carga, 'resumen' => $resumen, 'detalle' => $detalle]], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'planimetria_comparacion')], JSON_UNESCAPED_UNICODE);
}

