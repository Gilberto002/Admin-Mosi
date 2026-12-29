<?php

declare(strict_types=1);

namespace App\Auth;

use App\Database\Connection;
use App\Security\Security;
use PDO;

final class Auth
{
    /** @var array<string, bool> */
    private static array $menuPermissionCache = [];

    /**
     * Catalogo unico de opciones configurables del menu.
     * La clave se persiste; el grupo y la etiqueta son solo de presentacion.
     */
    public static function menuCatalog(): array
    {
        return [
            ['clave' => 'dashboard', 'grupo' => 'General', 'etiqueta' => 'Dashboard'],
            ['clave' => 'maquinas_alta', 'grupo' => 'Maquinas', 'etiqueta' => 'Alta de maquinas'],
            ['clave' => 'maquinas_stock', 'grupo' => 'Maquinas', 'etiqueta' => 'Stock maquinas'],
            ['clave' => 'maquinas_abasto', 'grupo' => 'Maquinas', 'etiqueta' => 'Abasto por maquina'],
            ['clave' => 'maquinas_concentrado', 'grupo' => 'Maquinas', 'etiqueta' => 'Concentrado general'],
            ['clave' => 'maquinas_planeacion', 'grupo' => 'Maquinas', 'etiqueta' => 'Planeacion'],
            ['clave' => 'maquinas_reportes', 'grupo' => 'Maquinas', 'etiqueta' => 'Reportes'],
            ['clave' => 'mosi_operacion', 'grupo' => 'MOSI', 'etiqueta' => 'Operacion y llamadas'],
            ['clave' => 'mosi_colaboradores', 'grupo' => 'MOSI', 'etiqueta' => 'Colaboradores SYBI'],
            ['clave' => 'mosi_modulos', 'grupo' => 'MOSI', 'etiqueta' => 'Modulos MOSI'],
            ['clave' => 'mosi_actualizaciones', 'grupo' => 'MOSI', 'etiqueta' => 'Actualizaciones MOSI'],
            ['clave' => 'logistica_abastecimiento', 'grupo' => 'Logistica', 'etiqueta' => 'Abastecimiento'],
            ['clave' => 'logistica_distribucion', 'grupo' => 'Logistica', 'etiqueta' => 'Distribucion maquinas'],
            ['clave' => 'mantenimiento', 'grupo' => 'Mantenimiento', 'etiqueta' => 'Mantenimientos'],
            ['clave' => 'inventario', 'grupo' => 'Mantenimiento', 'etiqueta' => 'Inventario'],
            ['clave' => 'farmacia_recetas', 'grupo' => 'Farmacia', 'etiqueta' => 'Recetas'],
            ['clave' => 'farmacia_pruebas', 'grupo' => 'Farmacia', 'etiqueta' => 'Pruebas recetas'],
            ['clave' => 'farmacia_carrito', 'grupo' => 'Farmacia', 'etiqueta' => 'Carrito'],
            ['clave' => 'farmacia_productos', 'grupo' => 'Farmacia', 'etiqueta' => 'Productos'],
            ['clave' => 'farmacia_caducos', 'grupo' => 'Farmacia', 'etiqueta' => 'Caducos'],
            ['clave' => 'farmacia_resurtir', 'grupo' => 'Farmacia', 'etiqueta' => 'Resurtir'],
            ['clave' => 'farmacia_pedidos', 'grupo' => 'Farmacia', 'etiqueta' => 'Pedidos'],
            ['clave' => 'admin_estadisticas', 'grupo' => 'Administracion', 'etiqueta' => 'Estadisticas'],
            ['clave' => 'admin_actualizaciones', 'grupo' => 'Administracion', 'etiqueta' => 'Actualizaciones vending'],
            ['clave' => 'admin_tecnicos', 'grupo' => 'Administracion', 'etiqueta' => 'Tecnicos app'],
            ['clave' => 'admin_usuarios', 'grupo' => 'Administracion', 'etiqueta' => 'Usuarios y permisos'],
        ];
    }

    public static function canViewMenu(string $clave): bool
    {
        $usuario = self::user();
        if (!$usuario) return false;
        if (self::isAdmin()) return true;

        if (array_key_exists($clave, self::$menuPermissionCache)) {
            return self::$menuPermissionCache[$clave];
        }

        try {
            $stmt = Connection::get()->prepare(
                'SELECT permitido FROM vendingm.usuarios_permisos_menu WHERE id_usuario = :id AND clave_menu = :clave'
            );
            $stmt->execute(['id' => (int) $usuario['id_usuario'], 'clave' => $clave]);
            $valor = $stmt->fetchColumn();
            if ($valor !== false) {
                return self::$menuPermissionCache[$clave] = (bool) $valor;
            }
        } catch (\Throwable) {
            // Instalaciones aun no migradas conservan el comportamiento anterior.
        }

        return self::$menuPermissionCache[$clave] = self::legacyMenuPermission($clave);
    }

    public static function defaultMenuPermissions(string $rol, ?int $idUsuario = null): array
    {
        $todas = array_column(self::menuCatalog(), 'clave');
        if ($rol === 'admin') return $todas;
        if (in_array($rol, ['medico', 'psicologo', 'nutriologo'], true)) {
            return ['mosi_operacion', 'mosi_modulos'];
        }
        if ($idUsuario === 3) return ['dashboard', 'maquinas_alta'];

        return [
            'dashboard', 'maquinas_alta', 'maquinas_stock', 'maquinas_concentrado',
            'maquinas_planeacion', 'maquinas_reportes', 'mosi_operacion',
            'mosi_modulos', 'logistica_abastecimiento',
            'logistica_distribucion', 'mantenimiento', 'inventario', 'farmacia_recetas',
        ];
    }

    private static function legacyMenuPermission(string $clave): bool
    {
        $usuario = self::user();
        return in_array($clave, self::defaultMenuPermissions(
            (string) ($usuario['rol'] ?? ''),
            isset($usuario['id_usuario']) ? (int) $usuario['id_usuario'] : null
        ), true);
    }

    /** Impide abrir por URL una pantalla que fue retirada del menu del usuario. */
    public static function enforceCurrentPageMenuPermission(): void
    {
        if (!self::user() || self::isAdmin()) return;

        $pagina = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $mapa = [
            'dashboard.php' => 'dashboard',
            'admin.php' => 'maquinas_alta',
            'stock_maquinas.php' => 'maquinas_stock',
            'abasto_maquinas.php' => 'maquinas_abasto',
            'concentrado_general.php' => 'maquinas_concentrado',
            'planeacion.php' => 'maquinas_planeacion',
            'reportes.php' => 'maquinas_reportes',
            'mosi_operacion.php' => 'mosi_operacion',
            'mosi_colaboradores.php' => 'mosi_colaboradores',
            'telemedicina.php' => 'mosi_modulos',
            'abastecimiento.php' => 'logistica_abastecimiento',
            'distribucion.php' => 'logistica_distribucion',
            'mantenimiento.php' => 'mantenimiento',
            'inventario.php' => 'inventario',
            'receta_nueva.php' => 'farmacia_recetas',
            'recetas_pruebas.php' => 'farmacia_pruebas',
            'carrito.php' => 'farmacia_carrito',
            'productos.php' => 'farmacia_productos',
            'vencimientos.php' => 'farmacia_caducos',
            'resurtir.php' => 'farmacia_resurtir',
            'pedidos.php' => 'farmacia_pedidos',
            'estadisticas.php' => 'admin_estadisticas',
            'tecnicos_android.php' => 'admin_tecnicos',
            'usuarios.php' => 'admin_usuarios',
        ];
        if ($pagina === 'actualizaciones_app.php' || $pagina === 'actualizaciones_app_bitacora.php') {
            $mapa[$pagina] = (string) ($_GET['canal_app'] ?? '') === 'mosi'
                ? 'mosi_actualizaciones'
                : 'admin_actualizaciones';
        }

        $clave = $mapa[$pagina] ?? null;
        if ($clave === null || self::canViewMenu($clave)) return;

        http_response_code(403);
        echo 'No tienes permiso para ver esta seccion.';
        exit;
    }

    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function user(): ?array
    {
        self::start();
        return $_SESSION['usuario'] ?? null;
    }

    public static function id(): ?int
    {
        $usuario = self::user();
        return $usuario ? (int) $usuario['id_usuario'] : null;
    }

    public static function isAdmin(): bool
    {
        $usuario = self::user();
        return $usuario && ($usuario['rol'] ?? '') === 'admin';
    }

    public static function isCliente(): bool
    {
        $usuario = self::user();
        return $usuario && ($usuario['rol'] ?? '') === 'cliente';
    }

    public static function isClinico(): bool
    {
        $rol = (string) (self::user()['rol'] ?? '');
        return in_array($rol, ['medico', 'psicologo', 'nutriologo'], true);
    }

    public static function homePage(): string
    {
        if (self::isCliente()) return 'cliente_dashboard.php';
        if (self::isClinico()) return 'personal_clinico.php';
        if (self::isAdmin()) return 'dashboard.php';

        $rutas = [
            'dashboard' => 'dashboard.php',
            'maquinas_alta' => 'admin.php',
            'maquinas_stock' => 'stock_maquinas.php',
            'maquinas_concentrado' => 'concentrado_general.php',
            'maquinas_planeacion' => 'planeacion.php',
            'maquinas_reportes' => 'reportes.php',
            'mosi_operacion' => 'mosi_operacion.php',
            'mosi_modulos' => 'telemedicina.php',
            'logistica_abastecimiento' => 'abastecimiento.php',
            'logistica_distribucion' => 'distribucion.php',
            'mantenimiento' => 'mantenimiento.php',
            'inventario' => 'inventario.php',
            'farmacia_recetas' => 'receta_nueva.php',
        ];
        foreach ($rutas as $clave => $ruta) {
            if (self::canViewMenu($clave)) return $ruta;
        }
        return 'ayuda.php';
    }

    public static function requireCliente(): void
    {
        self::requireLogin();
        if (self::isCliente() || self::isAdmin()) {
            return;
        }

        if (self::isApiRequest()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Acceso exclusivo para clientes'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: dashboard.php');
        exit;
    }

    public static function isUsuarioMaquinasDashboard(): bool
    {
        return self::id() === 3;
    }

    public static function login(string $email, string $password): bool
    {
        // Bloqueo tras 5 intentos fallidos (15 min), por email+IP -- ver
        // src/Security/Security.php. login.php ya trata cualquier `false`
        // como "credenciales inválidas", así que no hace falta que distinga
        // el caso throttled.
        $throttleKey = Security::loginThrottleKey($email);
        if (Security::isLoginThrottled($throttleKey)) {
            return false;
        }

        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            "SELECT id_usuario, nombre, apellido, email, password_hash, rol, activo
             FROM vendingm.usuarios
             WHERE email = :email"
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        $rol = (string) ($usuario['rol'] ?? '');
        $rolSoloAppTecnica = in_array($rol, ['tecnico_instalador', 'tecnico_soporte'], true);
        if (!$usuario
            || !(bool) $usuario['activo']
            || $rolSoloAppTecnica
            || !password_verify($password, (string) $usuario['password_hash'])
        ) {
            Security::recordFailedLogin($throttleKey);
            return false;
        }

        Security::clearLoginThrottle($throttleKey);
        self::start();
        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id_usuario' => (int) $usuario['id_usuario'],
            'nombre' => (string) $usuario['nombre'],
            'apellido' => (string) $usuario['apellido'],
            'email' => (string) $usuario['email'],
            'rol' => (string) $usuario['rol'],
        ];

        $upd = $pdo->prepare('UPDATE vendingm.usuarios SET ultimo_acceso = SYSDATETIME() WHERE id_usuario = :id');
        $upd->execute(['id' => (int) $usuario['id_usuario']]);

        return true;
    }

    /**
     * Verifica unas credenciales de administrador SIN tocar la sesion activa.
     * Pensado para confirmar una accion sensible (p. ej. la recarga de
     * emergencia de una vending) con usuario+contrasena, cuando quien autoriza
     * puede no ser quien tiene la sesion abierta. No regenera la sesion, no
     * actualiza ultimo_acceso ni cuenta para el throttle de login: el endpoint
     * que lo llama ya esta detras de requireAdmin(), asi que no es una puerta
     * de entrada nueva, solo una confirmacion.
     *
     * @return array{id_usuario:int,nombre:string,apellido:string,email:string,rol:string}|null
     */
    public static function verificarAdmin(string $email, string $password): ?array
    {
        if (trim($email) === '' || $password === '') {
            return null;
        }
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            "SELECT id_usuario, nombre, apellido, email, password_hash, rol, activo
             FROM vendingm.usuarios
             WHERE email = :email"
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario
            || !(bool) $usuario['activo']
            || (string) ($usuario['rol'] ?? '') !== 'admin'
            || !password_verify($password, (string) $usuario['password_hash'])
        ) {
            return null;
        }

        return [
            'id_usuario' => (int) $usuario['id_usuario'],
            'nombre'     => (string) $usuario['nombre'],
            'apellido'   => (string) $usuario['apellido'],
            'email'      => (string) $usuario['email'],
            'rol'        => (string) $usuario['rol'],
        ];
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }

    public static function requireLogin(): void
    {
        if (self::user() !== null) {
            if (self::isApiRequest()) {
                self::verifyCsrf();
            }
            return;
        }

        if (self::isApiRequest()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Sesion requerida'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: login.php');
        exit;
    }

    /**
     * Token de sesión (synchronizer token pattern) para proteger contra CSRF
     * las páginas y endpoints que pasan por requireLogin()/requireAdmin().
     * Se emite en el <head> de cada página (meta[name=csrf-token]) y el
     * frontend lo reenvía en el header X-CSRF-Token de cada fetch de escritura.
     */
    public static function csrfToken(): string
    {
        return Security::ensureCsrfToken();
    }

    public static function verifyCsrf(): void
    {
        Security::requireCsrfForUnsafeMethods();
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (self::isAdmin() && !self::isUsuarioMaquinasDashboard()) {
            return;
        }

        if (self::isApiRequest()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos de administrador'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(403);
        echo 'No tienes permisos de administrador.';
        exit;
    }

    public static function canAccessMachine(PDO $pdo, int $idMaquina): bool
    {
        if (self::isAdmin()) {
            return true;
        }

        $idUsuario = self::id();
        if (!$idUsuario) {
            return false;
        }

        if (self::isClinico()) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM vendingm.telemedicina_personal p
                 INNER JOIN vendingm.telemedicina_personal_mosi pm ON pm.id_personal = p.id_personal
                 INNER JOIN vendingm.telemedicina_mosi_maquinas mm ON mm.id_mosi = pm.id_mosi
                 WHERE p.id_usuario = :id_usuario AND mm.id_maquina = :id_maquina AND p.activo = 1"
            );
            $stmt->execute(['id_usuario' => $idUsuario, 'id_maquina' => $idMaquina]);
            return (int) $stmt->fetchColumn() > 0;
        }

        $sinAsignaciones = self::isCliente()
            ? "OR NOT EXISTS (
                SELECT 1 FROM vendingm.usuarios_maquinas ua
                WHERE ua.id_usuario = :id_usuario_sin_asignaciones
              )"
            : '';
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM vendingm.maquinas m
             WHERE m.id_maquina = :id_maquina
               AND (
                    EXISTS (
                        SELECT 1 FROM vendingm.usuarios_maquinas um
                        WHERE um.id_usuario = :id_usuario
                          AND um.id_maquina = CASE WHEN m.rol_maquina = 2 THEN m.id_maquina_padre ELSE m.id_maquina END
                    )
                    {$sinAsignaciones}
               )"
        );
        $params = ['id_maquina' => $idMaquina, 'id_usuario' => $idUsuario];
        if (self::isCliente()) {
            $params['id_usuario_sin_asignaciones'] = $idUsuario;
        }
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public static function machineScope(string $alias, array &$params, string $column = 'id_maquina'): string
    {
        if (self::isAdmin()) {
            return '';
        }

        $idUsuario = self::id();
        $params['auth_id_usuario'] = $idUsuario ?? 0;
        $expr = "{$alias}.{$column}";

        if (self::isClinico()) {
            return " AND EXISTS (
                SELECT 1
                FROM vendingm.telemedicina_personal tp
                INNER JOIN vendingm.telemedicina_personal_mosi tpm ON tpm.id_personal = tp.id_personal
                INNER JOIN vendingm.telemedicina_mosi_maquinas tmm ON tmm.id_mosi = tpm.id_mosi
                WHERE tp.id_usuario = :auth_id_usuario
                  AND tp.activo = 1
                  AND tmm.id_maquina = {$expr}
            )";
        }

        $asignada = "EXISTS (
            SELECT 1
            FROM vendingm.usuarios_maquinas um
            INNER JOIN vendingm.maquinas ms ON ms.id_maquina = {$expr}
            WHERE um.id_usuario = :auth_id_usuario
              AND um.id_maquina = CASE WHEN ms.rol_maquina = 2 THEN ms.id_maquina_padre ELSE ms.id_maquina END
        )";

        if (!self::isCliente()) {
            return " AND {$asignada}";
        }

        $params['auth_id_usuario_fallback'] = $idUsuario ?? 0;
        // Un cliente nuevo puede consultar la red activa hasta que el administrador
        // delimite su alcance asignándole una o más máquinas principales.
        return " AND (
            {$asignada}
            OR NOT EXISTS (
                SELECT 1 FROM vendingm.usuarios_maquinas ua
                WHERE ua.id_usuario = :auth_id_usuario_fallback
            )
        )";
    }

    public static function machineCondition(string $alias, array &$params, string $column = 'id_maquina'): ?string
    {
        $scope = self::machineScope($alias, $params, $column);
        return $scope === '' ? null : preg_replace('/^\s*AND\s+/i', '', trim($scope));
    }

    private static function isApiRequest(): bool
    {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        return str_contains($script, '/api/')
            || str_contains($script, '/android_clientes/');
    }
}
