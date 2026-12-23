<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;
use App\Security\Security;
use App\Telemedicina\Schema;
use App\Telemedicina\MosiApi;
use App\Telemedicina\TemporadaVisual;

Auth::requireLogin();
header('Content-Type: application/json; charset=utf-8');
// Esta respuesta lleva el parque entero: IPs, versiones y estado de cada cabina.
// Era la unica de la familia MOSI sin esta cabecera, asi que podia quedarse en el
// disco del navegador o en un proxy de la red. Las demas ya la mandaban.
header('Cache-Control: no-store');

try {
    $pdo = Connection::get();
    /* La columna de la temporada se crea sola la primera vez. Va aqui y no en
       el latido porque este es el sitio donde una persona abre el tablero: el
       latido corre miles de veces al dia y no debe cargar con un ALTER. */
    TemporadaVisual::asegurarColumna($pdo);
    /* Y se pide CONDICIONALMENTE. Si el usuario de base no pudo hacer el ALTER,
       nombrar la columna en el SELECT tumbaria el directorio entero -- o sea el
       panel -- por un adorno. Asi, a lo sumo, no se ve la temporada. */
    $colTemporada = TemporadaVisual::columnaDisponible($pdo)
        ? 't.temporada_visual'
        : 'CAST(NULL AS NVARCHAR(32)) AS temporada_visual';
    MosiApi::asegurarTablas($pdo);

    $idMosi = filter_input(INPUT_GET, 'id_mosi', FILTER_VALIDATE_INT) ?: null;
    $q = trim((string) ($_GET['q'] ?? ''));
    $conexion = trim((string) ($_GET['conexion'] ?? ''));
    $idGrupo = filter_input(INPUT_GET, 'id_grupo', FILTER_VALIDATE_INT) ?: null;
    $page = max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1);
    $pageSize = min(100, max(1, filter_input(INPUT_GET, 'page_size', FILTER_VALIDATE_INT) ?: 24));
    $offset = ($page - 1) * $pageSize;

    // Versiones publicadas en el canal MOSI. Se consultan aqui arriba -- y no junto
    // a las pastillas de version, que es donde se usaban -- porque el filtro por
    // semaforo necesita saber cual es la del servidor dentro de la propia consulta.
    // Si la tabla no existe, $publicadas queda vacio y el filtro simplemente deja de
    // mirar la version: el listado sigue funcionando, que es lo que importa.
    $publicadas = [];
    try {
        // Solo las ABIERTAS. Una dirigida no cuenta para el semaforo: no se le
        // ofrece a nadie que no este en sus destinos, asi que marcar en ambar a
        // todo el parque por una version que la mayoria nunca va a recibir seria
        // mentir. Para el boton de actualizar se consulta aparte, mas abajo.
        $publicadas = $pdo->query(
            "SELECT version_code, version_name FROM vendingm.app_actualizaciones
             WHERE canal_app = 'mosi' AND activa = 1
               AND COALESCE(dirigida, 0) = 0
               AND (fecha_publicacion IS NULL OR fecha_publicacion <= SYSDATETIME())
             ORDER BY version_code DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $publicadas = [];
    }
    $versionServidor = $publicadas ? (int) $publicadas[0]['version_code'] : null;

    // La mas alta que se PUEDE lanzar a mano, dirigidas incluidas. Es la que
    // decide si en la tarjeta aparece el boton de actualizar, y por eso es una
    // consulta distinta de la de arriba.
    $disponible = null;
    try {
        $disponible = $pdo->query(
            "SELECT TOP 1 id_actualizacion, version_code, version_name, COALESCE(dirigida, 0) AS dirigida
               FROM vendingm.app_actualizaciones
              WHERE canal_app = 'mosi' AND activa = 1
                AND (fecha_publicacion IS NULL OR fecha_publicacion <= SYSDATETIME())
              ORDER BY version_code DESC, fecha DESC"
        )->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $disponible = null;
    }

    $params = [];
    $condiciones = ["t.estatus <> 'baja'"];
    if ($idMosi) {
        $condiciones[] = 't.id_mosi = :id_mosi';
        $params['id_mosi'] = $idMosi;
    }
    if ($q !== '') {
        $condiciones[] = '(t.numero_serie LIKE :q1 OR t.nombre LIKE :q2 OR t.ubicacion LIKE :q3 OR g.nombre LIKE :q4 OR EXISTS (
            SELECT 1 FROM vendingm.telemedicina_mosi_maquinas bx
            INNER JOIN vendingm.maquinas mx ON mx.id_maquina = bx.id_maquina
            WHERE bx.id_mosi = t.id_mosi AND (mx.numero_serie LIKE :q5 OR mx.nombre_maquina LIKE :q6)
        ))';
        for ($i = 1; $i <= 6; $i++) {
            $params['q' . $i] = "%{$q}%";
        }
    }
    if ($idGrupo) {
        $condiciones[] = 't.id_grupo = :id_grupo';
        $params['id_grupo'] = $idGrupo;
    }
    if ($conexion === 'online') {
        $condiciones[] = 't.ultima_conexion >= DATEADD(minute, -' . Schema::MINUTOS_ONLINE . ', SYSDATETIME())';
    } elseif ($conexion === 'offline') {
        $condiciones[] = 't.ultima_conexion IS NOT NULL AND t.ultima_conexion < DATEADD(minute, -' . Schema::MINUTOS_ONLINE . ', SYSDATETIME())';
    } elseif ($conexion === 'nunca') {
        $condiciones[] = 't.ultima_conexion IS NULL';
    }

    // Pastillas del directorio. Es el mismo semaforo que pinta las tarjetas, pero
    // resuelto en SQL: hacerlo en el navegador filtraria solo la pagina cargada y
    // el contador mentiria en cuanto haya mas de una.
    $semaforo = trim((string) ($_GET['semaforo'] ?? ''));
    if (in_array($semaforo, ['verde', 'pendiente', 'rojo'], true)) {
        $min = Schema::MINUTOS_ONLINE;
        // "En linea de verdad": con latido reciente y sin que le esten rechazando el
        // token. Una cabina con el token rechazado llama, pero no esta operando.
        $enLinea = "(t.ultima_conexion >= DATEADD(minute, -{$min}, SYSDATETIME())
                     AND (t.ultimo_rechazo_auth IS NULL
                          OR t.ultimo_rechazo_auth < DATEADD(minute, -{$min}, SYSDATETIME())))";
        $conCortes = "EXISTS (SELECT 1 FROM vendingm.telemedicina_mosi_eventos ev
                               WHERE ev.id_mosi = t.id_mosi
                                 AND ev.codigo = 'RED_INTERMITENCIA'
                                 AND ev.fecha_evento >= DATEADD(hour, -24, SYSDATETIME()))";
        // Sin tabla de actualizaciones no se puede comparar la version: queda solo la
        // marca que ya trae la fila.
        $atrasada = $versionServidor === null
            ? "ISNULL(t.actualizacion_disponible, 0) = 1"
            : "(ISNULL(t.actualizacion_disponible, 0) = 1
                 OR t.version_code IS NULL
                 OR t.version_code <> :version_servidor)";

        if ($semaforo === 'rojo') {
            // Ojo: esta rama no mira versiones, asi que no puede quedar aqui el
            // parametro de la version. Declarar uno que la consulta no contiene
            // hace que el driver de SQL Server intente ligarlo a una posicion
            // inexistente y reviente con "Tried to bind parameter number 65536".
            $condiciones[] = "NOT {$enLinea}";
        } elseif ($semaforo === 'pendiente') {
            $condiciones[] = "{$enLinea} AND ({$conCortes} OR {$atrasada})";
            if ($versionServidor !== null) $params['version_servidor'] = $versionServidor;
        } else {
            $condiciones[] = "{$enLinea} AND NOT {$conCortes} AND NOT {$atrasada}";
            if ($versionServidor !== null) $params['version_servidor'] = $versionServidor;
        }
    }

    $scopeParams = [];
    $machineCondition = Auth::machineCondition('ma', $scopeParams);
    if ($machineCondition) {
        $condiciones[] = "EXISTS (
            SELECT 1 FROM vendingm.telemedicina_mosi_maquinas am
            INNER JOIN vendingm.maquinas ma ON ma.id_maquina = am.id_maquina
            WHERE am.id_mosi = t.id_mosi AND {$machineCondition}
        )";
        $params += $scopeParams;
    }
    $where = 'WHERE ' . implode(' AND ', $condiciones);

    $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM vendingm.telemedicina_mosi t LEFT JOIN vendingm.telemedicina_grupos g ON g.id_grupo = t.id_grupo {$where}");
    $stmtTotal->execute($params);
    $total = (int) $stmtTotal->fetchColumn();

    $sql = "SELECT {$colTemporada},
                   t.id_mosi, t.id_grupo, t.numero_serie, t.nombre, t.modelo, t.fabricante,
                   t.ubicacion, t.consultorio, t.ip_local, t.mac_address, t.version_software,
                   t.tipo_conexion, t.ultima_conexion, t.estatus, t.notas,
                   t.identificador_dispositivo, t.internet_disponible, t.wifi_conectado,
                   t.ethernet_conectado, t.nombre_red, t.sensores_json,
                   t.pendientes_sincronizacion, t.errores_recientes, t.ultima_medicion,
                   t.actualizacion_disponible, t.version_disponible,
                   t.version_code, t.ultima_sincronizacion, t.device_owner,
                   t.id_cliente_externo, t.cliente_nombre, t.id_sucursal_externa, t.sucursal_nombre,
                   t.id_sucursal_clinica, t.videoloop_host, t.videoloop_port, t.videoloop_email,
                   CASE WHEN t.videoloop_clave_sha256 IS NULL THEN 0 ELSE 1 END AS videoloop_clave_configurada,
                   t.impresora_ip, t.impresora_puerto, t.instalada_por, t.fecha_instalacion,
                   (SELECT TOP 1 LTRIM(RTRIM(CONCAT(u.nombre, ' ', u.apellido)))
                    FROM vendingm.usuarios u WHERE u.id_usuario=t.instalada_por) AS instalador_nombre,
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_api_tokens tk WHERE tk.id_mosi=t.id_mosi AND tk.revocado=0) AS tokens_activos,
                   (SELECT MAX(tk.ultimo_uso) FROM vendingm.telemedicina_mosi_api_tokens tk WHERE tk.id_mosi=t.id_mosi AND tk.revocado=0) AS ultimo_uso_token,
                   g.nombre AS grupo_nombre, g.clave AS grupo_clave,
                   t.ultimo_rechazo_auth, t.rechazo_auth_motivo, t.rechazos_auth,
                   CASE WHEN t.ultimo_rechazo_auth IS NOT NULL
                             AND t.ultimo_rechazo_auth >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME())
                        THEN 'rechazada'
                        WHEN t.ultima_conexion IS NULL THEN 'nunca_conectada'
                        WHEN t.ultima_conexion >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()) THEN 'online'
                        ELSE 'offline' END AS estado_conexion,
                   DATEDIFF(second, t.ultimo_rechazo_auth, SYSDATETIME()) AS segundos_desde_rechazo,
                   DATEDIFF(second, t.ultima_conexion, SYSDATETIME()) AS segundos_desde_conexion,
                   -- Cortes de internet que la cabina reporto en las ultimas 24 h. El
                   -- listado no trae eventos (eso es solo de la ficha), pero si el numero:
                   -- una MOSI que entra y sale de linea no es una MOSI sana aunque ahora
                   -- mismo conteste, y eso tiene que verse sin abrirla.
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_eventos ev
                     WHERE ev.id_mosi = t.id_mosi
                       AND ev.codigo = 'RED_INTERMITENCIA'
                       AND ev.fecha_evento >= DATEADD(hour, -24, SYSDATETIME())) AS intermitencias_recientes,
                   -- Actividad del dia, para los contadores de la vista de nodos.
                   -- El corte es la medianoche de HOY (CAST ... AS DATE), no las
                   -- ultimas 24 h: lo que se pidio es que se reinicien al cambiar
                   -- de dia. La hora es la del servidor de base de datos.
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_eventos ev
                     WHERE ev.id_mosi = t.id_mosi
                       AND ev.fecha_evento >= CAST(SYSDATETIME() AS DATE)) AS eventos_hoy,
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_eventos ev
                     WHERE ev.id_mosi = t.id_mosi
                       AND ev.codigo = 'TELEMEDICINA_INICIO'
                       AND ev.fecha_evento >= CAST(SYSDATETIME() AS DATE)) AS teleconsultas_hoy,
                   -- Version que ya se le lanzo a esta cabina y sigue sin instalar.
                   -- Con esto el boton de la tarjeta puede avisar de que ya esta en camino,
                   -- en vez de invitar a pulsarlo otra vez mientras la anterior viaja.
                   (SELECT TOP 1 a.version_code FROM vendingm.app_actualizaciones_destinos d
                      JOIN vendingm.app_actualizaciones a ON a.id_actualizacion = d.id_actualizacion
                     WHERE d.id_mosi = t.id_mosi AND d.estado = 'pendiente'
                     ORDER BY a.version_code DESC) AS version_lanzada,
                   (SELECT COUNT(*) FROM vendingm.telemedicina_mosi_eventos ev
                     WHERE ev.id_mosi = t.id_mosi
                       AND ev.codigo = 'RED_INTERMITENCIA'
                       AND ev.fecha_evento >= CAST(SYSDATETIME() AS DATE)) AS intermitencias_hoy,
                   -- Lo que decide el orden del directorio: primero lo que esta roto.
                   CASE WHEN t.ultimo_rechazo_auth IS NOT NULL
                             AND t.ultimo_rechazo_auth >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME())
                        THEN 0
                        WHEN t.ultima_conexion IS NULL THEN 2
                        WHEN t.ultima_conexion >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()) THEN 3
                        ELSE 1 END AS orden_estado
            FROM vendingm.telemedicina_mosi t
            LEFT JOIN vendingm.telemedicina_grupos g ON g.id_grupo = t.id_grupo
            {$where}
            ORDER BY orden_estado, t.nombre, t.numero_serie
            OFFSET :offset ROWS FETCH NEXT :page_size ROWS ONLY";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue('offset', $offset, \PDO::PARAM_INT);
    $stmt->bindValue('page_size', $pageSize, \PDO::PARAM_INT);
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $porMosi = [];
    $ids = array_map('intval', array_column($data, 'id_mosi'));
    if ($ids) {
        $marks = implode(',', $ids);
        $linkScopeParams = [];
        $linkMachineCondition = Auth::machineCondition('m', $linkScopeParams);
        $linkScope = $linkMachineCondition ? " AND {$linkMachineCondition}" : '';
        $stmtLinks = $pdo->prepare(
            "SELECT mm.id_mosi, m.id_maquina, m.numero_serie, m.nombre_maquina, m.nombre_ubicacion,
                    m.rol_maquina, m.id_maquina_padre,
                    (SELECT p.numero_serie FROM vendingm.maquinas p
                      WHERE p.id_maquina = m.id_maquina_padre) AS serie_maestra
             FROM vendingm.telemedicina_mosi_maquinas mm
             INNER JOIN vendingm.maquinas m ON m.id_maquina = mm.id_maquina
             WHERE mm.id_mosi IN ({$marks}) {$linkScope}
             ORDER BY m.rol_maquina, m.numero_serie"
        );
        $stmtLinks->execute($linkScopeParams);
        foreach ($stmtLinks->fetchAll(\PDO::FETCH_ASSOC) as $link) {
            $porMosi[(int) $link['id_mosi']][] = $link;
        }
    }
    foreach ($data as &$item) {
        $item['maquinas'] = $porMosi[(int) $item['id_mosi']] ?? [];
        $sensores = json_decode((string) ($item['sensores_json'] ?? ''), true);
        $item['sensores'] = is_array($sensores) ? $sensores : [];
        unset($item['sensores_json']);
        $item['eventos'] = [];
    }
    unset($item);

    if ($idMosi && $data) {
        $eventos = $pdo->prepare(
            'SELECT TOP 40 id_evento, nivel, codigo, mensaje, fecha_evento, sesion_id, tipo_evento, payload_json
             FROM vendingm.telemedicina_mosi_eventos
             WHERE id_mosi = :id ORDER BY fecha_evento DESC, id_evento DESC'
        );
        $eventos->execute(['id' => $idMosi]);
        $data[0]['eventos'] = $eventos->fetchAll(PDO::FETCH_ASSOC);

        // Totales de verdad. La bitacora de arriba viene recortada (TOP 40),
        // asi que contar sus filas daba 40 fijo en la pestana de cualquier
        // cabina con historia. Esto cuenta sobre la tabla entera.
        $totales = $pdo->prepare(
            'SELECT COUNT(*) AS eventos,
                    SUM(CASE WHEN codigo = \'TELEMEDICINA_INICIO\' THEN 1 ELSE 0 END) AS inicio,
                    SUM(CASE WHEN codigo = \'TELEMEDICINA_FIN\' THEN 1 ELSE 0 END) AS fin,
                    SUM(CASE WHEN codigo = \'RED_INTERMITENCIA\' THEN 1 ELSE 0 END) AS intermitencia,
                    SUM(CASE WHEN codigo LIKE \'APP[_]%\' THEN 1 ELSE 0 END) AS app,
                    SUM(CASE WHEN codigo = \'MEDICION_PARCIAL\' THEN 1 ELSE 0 END) AS parcial,
                    SUM(CASE WHEN codigo = \'ECG_ERROR\' THEN 1 ELSE 0 END) AS ecg
             FROM vendingm.telemedicina_mosi_eventos WHERE id_mosi = :id'
        );
        $totales->execute(['id' => $idMosi]);
        $fila = $totales->fetch(PDO::FETCH_ASSOC) ?: [];
        $data[0]['totales'] = [
            'eventos' => (int) ($fila['eventos'] ?? 0),
            'eventos_inicio' => (int) ($fila['inicio'] ?? 0),
            'eventos_fin' => (int) ($fila['fin'] ?? 0),
            'eventos_intermitencia' => (int) ($fila['intermitencia'] ?? 0),
            'eventos_app' => (int) ($fila['app'] ?? 0),
            'eventos_parcial' => (int) ($fila['parcial'] ?? 0),
            'eventos_ecg' => (int) ($fila['ecg'] ?? 0),
        ];

        // Estado de la reactivacion. Va dentro de un try a proposito: si esto
        // falla, lo unico que se pierde es un apartado de la ficha. Que una
        // columna que falta tumbe la pantalla entera ya paso una vez.
        try {
            $data[0]['reactivacion'] = \App\Telemedicina\Reactivacion::estado($pdo, (int) $idMosi);
        } catch (\Throwable $e) {
            $data[0]['reactivacion'] = ['escribible' => false, 'autorizada' => false];
        }
    }

    $grupos = $pdo->query("SELECT id_grupo, clave, nombre, descripcion, responsable FROM vendingm.telemedicina_grupos WHERE activo = 1 ORDER BY nombre")
        ->fetchAll(PDO::FETCH_ASSOC);

    $maquinas = [];
    if (Auth::isAdmin() && !Auth::isUsuarioMaquinasDashboard()) {
        $maquinas = $pdo->query(
            "SELECT id_maquina, numero_serie, nombre_maquina, nombre_ubicacion, rol_maquina
             FROM vendingm.maquinas
             WHERE id_estatus <> 3 AND ISNULL(rol_maquina, 1) = 1
             ORDER BY numero_serie"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    $statsWhere = $machineCondition
        ? "WHERE EXISTS (SELECT 1 FROM vendingm.telemedicina_mosi_maquinas am INNER JOIN vendingm.maquinas ma ON ma.id_maquina = am.id_maquina WHERE am.id_mosi = t.id_mosi AND {$machineCondition})"
        : '';
    $stmtStats = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN t.ultimo_rechazo_auth >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()) THEN 1 ELSE 0 END) AS rechazadas,
                SUM(CASE WHEN t.ultima_conexion >= DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME())
                              AND (t.ultimo_rechazo_auth IS NULL OR t.ultimo_rechazo_auth < DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()))
                         THEN 1 ELSE 0 END) AS online,
                SUM(CASE WHEN t.ultima_conexion IS NOT NULL AND t.ultima_conexion < DATEADD(minute, -" . Schema::MINUTOS_ONLINE . ", SYSDATETIME()) THEN 1 ELSE 0 END) AS offline,
                SUM(CASE WHEN t.ultima_conexion IS NULL THEN 1 ELSE 0 END) AS nunca,
                SUM(CASE WHEN t.estatus = 'mantenimiento' THEN 1 ELSE 0 END) AS mantenimiento,
                SUM(CASE WHEN t.pendientes_sincronizacion > 0 THEN t.pendientes_sincronizacion ELSE 0 END) AS pendientes_sync,
                SUM(CASE WHEN t.errores_recientes > 0 THEN t.errores_recientes ELSE 0 END) AS errores,
                SUM(CASE WHEN t.actualizacion_disponible = 1 THEN 1 ELSE 0 END) AS actualizaciones
         FROM vendingm.telemedicina_mosi t {$statsWhere} " . ($statsWhere ? "AND t.estatus <> 'baja'" : "WHERE t.estatus <> 'baja'")
    );
    $stmtStats->execute($scopeParams);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC) ?: [];

    // Resumen de la temporada visual del parque, para la ficha de arriba.
    //
    // Va en stats y no en data a proposito: data es la pagina que se esta viendo,
    // ya filtrada, y la ficha tiene que hablar del parque entero. Calcularla con
    // lo que hay en pantalla diria "Navidad" solo porque el filtro dejo fuera a
    // las que no la tienen.
    //
    // null = no se sabe (falta la columna); 'ninguna' = nadie tiene adorno.
    $stats['temporada'] = null;
    $stats['temporada_mixta'] = false;
    if (TemporadaVisual::columnaDisponible($pdo)) {
        $stmtTemp = $pdo->prepare(
            "SELECT t.temporada_visual AS clave, COUNT(*) AS cuantas
             FROM vendingm.telemedicina_mosi t {$statsWhere} "
            . ($statsWhere ? 'AND' : 'WHERE') . " t.estatus <> 'baja'
             GROUP BY t.temporada_visual"
        );
        $stmtTemp->execute($scopeParams);
        $filas = $stmtTemp->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($filas) {
            usort($filas, static fn($a, $b) => (int) $b['cuantas'] <=> (int) $a['cuantas']);
            $stats['temporada'] = TemporadaVisual::valida($filas[0]['clave'])
                ?? TemporadaVisual::NINGUNA;
            $stats['temporada_mixta'] = count($filas) > 1;
        }
    }

    if ($idMosi && !$data) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'MOSI no encontrada'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Version publicada en el canal MOSI, para contrastarla con la que reporta cada modulo.
    // Se envia tambien cuantas versiones de atraso lleva cada uno: no basta restar
    // version_code, porque esos numeros no son consecutivos; lo que importa es cuantas
    // publicaciones del canal se ha saltado.
    $servidorMosi = null;
    try {
        if ($publicadas) {
            $servidorMosi = [
                'version_code' => (int) $publicadas[0]['version_code'],
                'version_name' => (string) $publicadas[0]['version_name'],
            ];
            $codigos = array_map(static fn($v) => (int) $v['version_code'], $publicadas);
            foreach ($data as &$fila) {
                $suyo = $fila['version_code'] === null ? null : (int) $fila['version_code'];
                $fila['versiones_atras'] = $suyo === null
                    ? null
                    : count(array_filter($codigos, static fn($c) => $c > $suyo));
            }
            unset($fila);
        }
    } catch (Throwable $e) {
        // Sin tabla de actualizaciones el listado sigue siendo util: solo no habra pastillas.
        $servidorMosi = null;
    }

    // Lo que el boton de actualizar necesita saber, para todo el listado de una
    // vez: cual es la version mas alta que se puede lanzar. Si la tabla no
    // existe queda null y el boton simplemente no aparece.
    $appDisponible = $disponible ? [
        'id_actualizacion' => (int) $disponible['id_actualizacion'],
        'version_code' => (int) $disponible['version_code'],
        'version_name' => (string) $disponible['version_name'],
        'dirigida' => (bool) $disponible['dirigida'],
    ] : null;

    echo json_encode([
        'ok' => true,
        'data' => $idMosi ? $data[0] : $data,
        'servidor_app' => $servidorMosi,
        'app_disponible' => $appDisponible,
        'meta' => ['total' => $total, 'page' => $page, 'page_size' => $pageSize],
        'catalogos' => ['grupos' => $grupos, 'maquinas' => $maquinas],
        'stats' => $stats,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => Security::publicError($e, 'mosi_listado')], JSON_UNESCAPED_UNICODE);
}
