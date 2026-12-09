<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Api\AndroidApi;
use App\Database\Connection;
use App\Maquinas\LogMaquina;

AndroidApi::requirePost();
$body = AndroidApi::body();

try {
    $pdo = Connection::get();
    $maquina = AndroidApi::autenticar($pdo, $body);
    if (!$maquina) {
        AndroidApi::responder(['ok' => false, 'error' => 'Falta id_maquina o numero_serie'], 422);
    }

    $logs = $body['logs'] ?? null;
    if (!is_array($logs) || $logs === []) {
        AndroidApi::responder(['ok' => false, 'error' => 'Falta logs o esta vacio'], 422);
    }
    if (count($logs) > LogMaquina::LIMITE_POR_MAQUINA) {
        AndroidApi::responder(['ok' => false, 'error' => 'Se aceptan maximo 50 logs por envio'], 422);
    }

    $permitidos = ['debug', 'info', 'warning', 'error', 'critical'];
    $normalizados = [];
    foreach ($logs as $indice => $log) {
        if (!is_array($log)) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice] debe ser un objeto"], 422);
        }

        $eventoId = trim((string) ($log['evento_id'] ?? ''));
        $nivel = strtolower(trim((string) ($log['nivel'] ?? 'info')));
        $mensaje = trim((string) ($log['mensaje'] ?? ''));
        $categoria = trim((string) ($log['categoria'] ?? ''));
        $fecha = trim((string) ($log['fecha'] ?? ''));

        if ($eventoId === '' || strlen($eventoId) > 120) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].evento_id es obligatorio y admite hasta 120 caracteres"], 422);
        }
        if (!in_array($nivel, $permitidos, true)) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].nivel no es valido"], 422);
        }
        if ($mensaje === '' || longitudTexto($mensaje) > 1000) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].mensaje es obligatorio y admite hasta 1000 caracteres"], 422);
        }
        if (longitudTexto($categoria) > 80) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].categoria admite hasta 80 caracteres"], 422);
        }

        $fechaSql = null;
        if ($fecha !== '') {
            try {
                $fechaSql = (new DateTimeImmutable($fecha))->format('Y-m-d H:i:s.vP');
            } catch (Throwable) {
                AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].fecha debe usar formato ISO 8601"], 422);
            }
        }

        $contexto = $log['contexto'] ?? null;
        $contextoJson = $contexto === null ? null : json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($contextoJson === false || ($contextoJson !== null && strlen($contextoJson) > 8000)) {
            AndroidApi::responder(['ok' => false, 'error' => "logs[$indice].contexto excede el limite de 8000 bytes"], 422);
        }

        $normalizados[] = [
            'evento_id' => $eventoId,
            'nivel' => $nivel,
            'categoria' => $categoria !== '' ? $categoria : null,
            'mensaje' => $mensaje,
            'contexto_json' => $contextoJson,
            'fecha_dispositivo' => $fechaSql,
        ];
    }

    LogMaquina::asegurarTabla($pdo);
    $pdo->beginTransaction();
    $insertar = $pdo->prepare(
        "INSERT INTO vendingm.maquina_logs
         (id_maquina, evento_id, nivel, categoria, mensaje, contexto_json, fecha_dispositivo)
         SELECT :id_maquina, :evento_id, :nivel, :categoria, :mensaje, :contexto_json, :fecha_dispositivo
         WHERE NOT EXISTS (
             SELECT 1 FROM vendingm.maquina_logs WITH (UPDLOCK, HOLDLOCK)
             WHERE id_maquina = :id_maquina_busqueda AND evento_id = :evento_id_busqueda
         )"
    );

    $guardados = 0;
    foreach ($normalizados as $log) {
        $insertar->execute([
            'id_maquina' => (int) $maquina['id_maquina'],
            'evento_id' => $log['evento_id'],
            'nivel' => $log['nivel'],
            'categoria' => $log['categoria'],
            'mensaje' => $log['mensaje'],
            'contexto_json' => $log['contexto_json'],
            'fecha_dispositivo' => $log['fecha_dispositivo'],
            'id_maquina_busqueda' => (int) $maquina['id_maquina'],
            'evento_id_busqueda' => $log['evento_id'],
        ]);
        $guardados += $insertar->rowCount();
    }

    LogMaquina::depurar($pdo, (int) $maquina['id_maquina']);
    $pdo->commit();

    AndroidApi::responder([
        'ok' => true,
        'data' => [
            'recibidos' => count($normalizados),
            'guardados' => $guardados,
            'duplicados' => count($normalizados) - $guardados,
            'limite_por_maquina' => LogMaquina::LIMITE_POR_MAQUINA,
        ],
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    AndroidApi::responder(['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')], 500);
}

function longitudTexto(string $texto): int
{
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
}
