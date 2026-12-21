<?php
// public/api/maquina_sucursal_virtual.php
// Pre-chequeo de la pantalla "Carga para lentos": dice si una maquina tiene
// lista su ruta de inventario ANTES de que la persona suba el planograma.
//
// Es la version de SOLO LECTURA de TraspasoService::resolverSucursalVirtual().
// Repite su diagnostico (existe / existe pero apagada / no existe) para que la
// pantalla avise al elegir la maquina, en vez de reventar a mitad de la carga,
// cuando el Excel ya se subio y se analizo.
//
// NO escribe nada: ni crea la sucursal virtual, ni la reactiva, ni toca el
// esquema. Eso lo sigue haciendo el guardado de la maquina (que es donde el
// admin ya espera que pasen cosas) y la carga real. Un chequeo que repara por
// su cuenta esconde justo lo que se queria ver.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Database\Connection;

Auth::requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/** Respuesta de "la ruta no esta lista". No es un error HTTP: es un estado. */
function rutaNoLista(string $mensaje, array $extra = []): never
{
    echo json_encode([
        'ok' => true,
        'data' => array_merge(['estado' => 'incompleta', 'mensaje' => $mensaje], $extra),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$numeroSerie = trim((string) ($_GET['numero_serie'] ?? ''));
if ($numeroSerie === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Falta el numero de serie.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = Connection::get();

    // 1. La maquina: tiene que existir, ser la principal y tener sucursal.
    //    Mismas tres condiciones que exige PlanimetriaImportador::importar(),
    //    para que lo que aquí diga "lista" sea lo que allí no falle.
    $params = ['serial' => $numeroSerie];
    $condicionAcceso = Auth::machineCondition('m', $params);
    $stmt = $pdo->prepare(
        'SELECT m.id_maquina, m.rol_maquina, m.id_sucursal_clinica, m.numero_serie
           FROM vendingm.maquinas m
          WHERE m.numero_serie = :serial'
        . ($condicionAcceso ? " AND {$condicionAcceso}" : '')
    );
    $stmt->execute($params);
    $maquina = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$maquina) {
        rutaNoLista("La maquina '{$numeroSerie}' no existe en el parque, o no la tienes asignada.");
    }
    if ((int) $maquina['rol_maquina'] !== 1) {
        rutaNoLista(
            'Ese numero de serie es de una cabina SECUNDARIA. El planograma se carga '
            . 'contra la PRINCIPAL de la unidad, que es la que reparte a las demas.'
        );
    }

    $idSucursalReal = (int) ($maquina['id_sucursal_clinica'] ?? 0);
    if ($idSucursalReal <= 0) {
        rutaNoLista(
            'La maquina no tiene sucursal vinculada. Entra en Maquinas, editala, asignale '
            . 'su sucursal y guarda: al guardar se prepara tambien su ruta de inventario.'
        );
    }

    // 2. El esquema de traspaso. Si la columna no esta, se prepara al guardar
    //    una maquina; aqui solo se mira, no se altera la tabla.
    $hayColumna = $pdo->query(
        "SELECT COL_LENGTH('cat_SucursalClinica', 'id_SucursalOrigenVending')"
    )->fetchColumn();
    if ($hayColumna === null || $hayColumna === false) {
        rutaNoLista(
            'Este ambiente todavia no tiene preparada la tabla de sucursales para vending. '
            . 'Se prepara sola la primera vez que se guarda una maquina con su sucursal.',
            ['id_sucursal_real' => $idSucursalReal]
        );
    }

    // 3. La sucursal virtual: es como el ERP representa a la maquina. Los dos
    //    fallos son opuestos y se arreglan distinto, asi que se distinguen.
    $stmtVirtual = $pdo->prepare(
        'SELECT id_SucursalClinica, i_Activo, st_Nombre FROM cat_SucursalClinica
          WHERE id_SucursalOrigenVending = :id'
    );
    $stmtVirtual->execute(['id' => $idSucursalReal]);
    $virtual = $stmtVirtual->fetch(PDO::FETCH_ASSOC);

    if (!$virtual) {
        rutaNoLista(
            "La sucursal {$idSucursalReal} no tiene aun su sucursal virtual de vending. "
            . 'Se crea sola al guardar la maquina con su sucursal asignada '
            . '(Maquinas -> editar -> Guardar).',
            ['id_sucursal_real' => $idSucursalReal]
        );
    }
    if ((int) $virtual['i_Activo'] !== 1) {
        rutaNoLista(
            "La sucursal virtual de vending existe (id {$virtual['id_SucursalClinica']}, "
            . "\"{$virtual['st_Nombre']}\") pero esta APAGADA. No es una sucursal de negocio: "
            . 'es el destino contable del traspaso de esta maquina. Vuelve a guardar la maquina '
            . 'y se reactiva sola.',
            [
                'id_sucursal_real' => $idSucursalReal,
                'id_sucursal_virtual' => (int) $virtual['id_SucursalClinica'],
            ]
        );
    }

    // 4. Nombre y cliente de las dos sucursales, para que la pantalla pueda
    //    pintar de donde sale el stock y a donde entra. El cliente se resuelve
    //    igual que en ActivacionMaquina::clientes(): si la ficha no tiene
    //    nombre, se cae a "Cliente <id>" en vez de dejar el hueco vacio.
    $idVirtual = (int) $virtual['id_SucursalClinica'];
    $stmtFichas = $pdo->prepare(
        'SELECT s.id_SucursalClinica,
                s.st_Nombre,
                CONVERT(NVARCHAR(100), s.id_cliente) AS id_cliente,
                COALESCE(NULLIF(LTRIM(RTRIM(c.st_Nombre)), \'\'),
                         CONCAT(\'Cliente \', CONVERT(NVARCHAR(100), s.id_cliente))) AS cliente_nombre
           FROM cat_SucursalClinica s
           LEFT JOIN dbo.cat_Clientes c ON c.id_Cliente = s.id_cliente
          WHERE s.id_SucursalClinica IN (:real, :virtual)'
    );
    $stmtFichas->execute(['real' => $idSucursalReal, 'virtual' => $idVirtual]);

    $fichas = [];
    foreach ($stmtFichas->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $fichas[(int) $fila['id_SucursalClinica']] = [
            'id' => (int) $fila['id_SucursalClinica'],
            'nombre' => trim((string) $fila['st_Nombre']),
            'id_cliente' => trim((string) ($fila['id_cliente'] ?? '')),
            'cliente' => trim((string) ($fila['cliente_nombre'] ?? '')),
        ];
    }

    $vacia = static fn(int $id): array => [
        'id' => $id, 'nombre' => '', 'id_cliente' => '', 'cliente' => '',
    ];

    echo json_encode([
        'ok' => true,
        'data' => [
            'estado' => 'lista',
            'id_maquina' => (int) $maquina['id_maquina'],
            'numero_serie' => (string) $maquina['numero_serie'],
            // Planas: las lee la pantalla vieja y el mensaje de una linea.
            'id_sucursal_real' => $idSucursalReal,
            'sucursal_real_nombre' => $fichas[$idSucursalReal]['nombre'] ?? '',
            'id_sucursal_virtual' => $idVirtual,
            'sucursal_virtual_nombre' => $fichas[$idVirtual]['nombre'] ?? '',
            // Agrupadas: de aqui sale el stock y aqui entra.
            'origen' => $fichas[$idSucursalReal] ?? $vacia($idSucursalReal),
            'destino' => $fichas[$idVirtual] ?? $vacia($idVirtual),
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(
        ['ok' => false, 'error' => \App\Security\Security::publicError($e, 'api')],
        JSON_UNESCAPED_UNICODE
    );
}
