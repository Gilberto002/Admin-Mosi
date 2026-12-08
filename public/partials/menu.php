<?php
declare(strict_types=1);

use App\Auth\Auth;

$paginaActual = basename($_SERVER['SCRIPT_NAME'] ?? '');
$usuarioSoloMaquinasDashboard = Auth::isUsuarioMaquinasDashboard();
$usuarioClinico = Auth::isClinico();
$esPaginaActualizaciones = in_array($paginaActual, ['actualizaciones_app.php', 'actualizaciones_app_bitacora.php'], true);
$esActualizacionMosi = $esPaginaActualizaciones && (string) ($_GET['canal_app'] ?? '') === 'mosi';
$puedeMenu = static fn(string $clave): bool => Auth::canViewMenu($clave);
$puedeGrupo = static function (array $claves) use ($puedeMenu): bool {
    foreach ($claves as $clave) {
        if ($puedeMenu($clave)) return true;
    }
    return false;
};

$activo = static function (string $href) use ($paginaActual): string {
    return $paginaActual === $href ? ' class="activa"' : '';
};

$grupoAbierto = static function (array $paginas) use ($paginaActual): string {
    return in_array($paginaActual, $paginas, true) ? ' open' : '';
};

$linkResurtir = static function () use ($paginaActual): void {
    $claseAttr = $paginaActual === 'resurtir.php' ? ' class="activa"' : '';
    echo '<a href="resurtir.php"' . $claseAttr . '>'
        . '<i data-lucide="package-plus" class="nav-icon"></i>'
        . 'Resurtir'
        . '</a>';
};
?>
<script>document.body.classList.add('mdm-modern-sidebar');</script>
<style id="mdm-top-navigation">
    body.mdm-top-nav .app {
        display: block !important;
        grid-template-columns: none !important;
        min-height: 100vh;
    }
    body.mdm-top-nav .sidebar {
        position: sticky !important;
        inset: 0 0 auto !important;
        z-index: 900 !important;
        width: 100% !important;
        height: auto !important;
        min-height: 76px;
        overflow: visible !important;
        padding: 10px 24px !important;
        display: grid !important;
        grid-template-columns: 210px minmax(0, 1fr) auto !important;
        align-items: center;
        gap: 18px !important;
        border-right: 0 !important;
        border-bottom: 1px solid #DCE4E9 !important;
        background: rgba(248, 250, 251, .96) !important;
        box-shadow: 0 8px 28px rgba(31, 55, 70, .08) !important;
        backdrop-filter: blur(16px);
    }
    body.mdm-top-nav.tema-mdm-oscuro .sidebar {
        border-bottom-color: #263640 !important;
        background: rgba(13, 22, 28, .96) !important;
        box-shadow: 0 10px 30px rgba(0, 0, 0, .24) !important;
    }
    body.mdm-top-nav .sidebar .marca {
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        gap: 9px !important;
    }
    body.mdm-top-nav .sidebar .marca-logo {
        width: 42px !important;
        height: 42px !important;
        flex-basis: 42px !important;
    }
    body.mdm-top-nav .mdm-marca-texto strong { font-size: 17px !important; }
    body.mdm-top-nav .mdm-marca-texto small { margin-top: 1px !important; font-size: 7.5px !important; line-height: 1.2; }
    body.mdm-top-nav .nav-lateral {
        display: flex !important;
        flex-direction: row !important;
        align-items: center;
        justify-content: center;
        gap: 4px !important;
        min-width: 0;
        padding: 0 !important;
    }
    body.mdm-top-nav .nav-lateral::before { display: none !important; }
    body.mdm-top-nav .nav-lateral > a,
    body.mdm-top-nav .nav-grupo > summary {
        min-height: 40px !important;
        padding: 7px 9px !important;
        border-radius: 9px !important;
        white-space: nowrap;
    }
    body.mdm-top-nav .nav-lateral > a::after { inset: auto 11px 2px !important; width: auto !important; height: 3px; }
    body.mdm-top-nav .nav-grupo { position: relative; flex: 0 0 auto; }
    body.mdm-top-nav .nav-grupo > summary span { flex: 0 1 auto; }
    body.mdm-top-nav .nav-submenu {
        position: absolute;
        top: calc(100% + 12px);
        left: 0;
        z-index: 920;
        width: max-content;
        min-width: 238px;
        max-width: 310px;
        margin: 0 !important;
        padding: 8px !important;
        gap: 2px !important;
        border: 1px solid #D8E1E6 !important;
        border-radius: 12px;
        background: #FFFFFF;
        box-shadow: 0 20px 48px rgba(24, 48, 62, .18);
    }
    body.mdm-top-nav.tema-mdm-oscuro .nav-submenu {
        border-color: #30414B !important;
        background: #162129;
        box-shadow: 0 22px 50px rgba(0, 0, 0, .42);
    }
    body.mdm-top-nav .nav-submenu::before {
        content: "";
        position: absolute;
        top: -7px;
        left: 22px;
        width: 12px;
        height: 12px;
        border-top: 1px solid #D8E1E6;
        border-left: 1px solid #D8E1E6;
        background: inherit;
        transform: rotate(45deg);
    }
    body.mdm-top-nav.tema-mdm-oscuro .nav-submenu::before { border-color: #30414B; }
    body.mdm-top-nav .nav-submenu a { min-height: 38px !important; padding: 7px 9px !important; }
    body.mdm-top-nav .mdm-sidebar-footer {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 0 !important;
        border: 0 !important;
    }
    body.mdm-top-nav .mdm-tema-toggle {
        width: 42px;
        min-height: 42px !important;
        padding: 8px !important;
        justify-content: center;
        border-radius: 10px !important;
    }
    body.mdm-top-nav .mdm-tema-toggle span,
    body.mdm-top-nav .mdm-version { display: none !important; }
    body.mdm-top-nav .principal {
        width: min(100%, 1480px);
        max-width: 1480px !important;
        margin: 0 auto;
        padding: 30px clamp(20px, 3.3vw, 52px) 60px !important;
    }
    @media (max-width: 1260px) {
        body.mdm-top-nav .sidebar {
            grid-template-columns: 1fr auto !important;
            gap: 8px 16px !important;
            padding: 9px 18px 10px !important;
        }
        body.mdm-top-nav .nav-lateral {
            grid-column: 1 / -1;
            justify-content: flex-start;
            flex-wrap: wrap;
        }
    }
    @media (max-width: 720px) {
        body.mdm-top-nav .sidebar { position: relative !important; padding: 9px 12px 12px !important; }
        body.mdm-top-nav .mdm-marca-texto small { display: none; }
        body.mdm-top-nav .nav-lateral { display: grid !important; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        body.mdm-top-nav .nav-lateral > a,
        body.mdm-top-nav .nav-grupo > summary { justify-content: center; min-width: 0; font-size: 11px !important; }
        body.mdm-top-nav .nav-grupo { position: static; }
        body.mdm-top-nav .nav-submenu { top: calc(100% - 8px); left: 12px; right: 12px; width: auto; max-width: none; }
        body.mdm-top-nav .nav-submenu::before { display: none; }
        body.mdm-top-nav .principal { padding: 22px 14px 48px !important; }
    }
</style>
<style id="mdm-modern-sidebar">
    body.mdm-modern-sidebar .app {
        grid-template-columns: 264px minmax(0, 1fr) !important;
    }
    body.mdm-modern-sidebar .sidebar {
        width: auto !important;
        padding: 14px 12px 12px !important;
        gap: 10px !important;
        border-right: 1px solid #DCE5E9 !important;
        background: linear-gradient(180deg, #F9FBFC 0%, #F3F7F8 100%) !important;
        box-shadow: 8px 0 28px rgba(32, 60, 72, .055) !important;
    }
    body.mdm-modern-sidebar.tema-mdm-oscuro .sidebar {
        border-right-color: #263740 !important;
        background: linear-gradient(180deg, #111A20 0%, #0D151A 100%) !important;
        box-shadow: 10px 0 30px rgba(0, 0, 0, .20) !important;
    }
    body.mdm-modern-sidebar .sidebar .marca {
        min-height: 68px !important;
        margin: 0 2px 3px !important;
        padding: 7px 8px 15px !important;
    }
    body.mdm-modern-sidebar .sidebar .marca-logo {
        width: 44px !important;
        height: 44px !important;
        flex-basis: 44px !important;
        border-radius: 12px !important;
    }
    body.mdm-modern-sidebar .nav-lateral { gap: 3px !important; }
    body.mdm-modern-sidebar .nav-lateral > a,
    body.mdm-modern-sidebar .nav-grupo > summary {
        min-height: 44px !important;
        padding: 8px 10px !important;
        border-radius: 10px !important;
        transition: background .16s ease, color .16s ease, transform .16s ease !important;
    }
    body.mdm-modern-sidebar .nav-lateral > a:hover,
    body.mdm-modern-sidebar .nav-grupo > summary:hover {
        transform: translateX(2px);
    }
    body.mdm-modern-sidebar .nav-lateral a svg.nav-icon,
    body.mdm-modern-sidebar .nav-grupo summary svg.nav-icon {
        border-radius: 8px !important;
    }
    body.mdm-modern-sidebar .nav-lateral a.activa {
        border-radius: 10px !important;
        box-shadow: inset 0 0 0 1px rgba(40, 120, 181, .10) !important;
    }
    body.mdm-modern-sidebar .nav-lateral a.activa::after {
        top: 9px !important;
        bottom: 9px !important;
        width: 3px !important;
        border-radius: 0 4px 4px 0 !important;
    }
    body.mdm-modern-sidebar .nav-submenu {
        margin: 4px 0 7px 21px !important;
        padding: 4px 0 4px 10px !important;
    }
    body.mdm-modern-sidebar .nav-submenu a {
        min-height: 37px !important;
        border-radius: 8px !important;
    }
    body.mdm-modern-sidebar .mdm-tema-toggle {
        border-radius: 10px !important;
    }
    /* ----------------------------------------------------------------
       Riel de iconos. Al estrechar la ventana la barra se colapsa A LO ANCHO
       y deja solo los iconos, en lugar de tumbarse encima del contenido: sigue
       siendo una columna a la izquierda, ocupa 72px y no empuja nada.
       Al pasar el ratón (o al enfocar con el teclado) se despliega por encima
       del contenido, sin mover el layout, para poder leer las etiquetas y
       entrar a los submenús.

       Corta en 1280 y no en 900: a media pantalla de un monitor normal (1920 al
       50% son 960, y 2560 al 50% son 1280) la barra completa de 264px ya deja el
       contenido estrujado, que es justo cuando hace falta el riel. Un portátil
       de 1366 a pantalla completa se queda con el menú entero.
       ---------------------------------------------------------------- */
    @media (max-width: 1280px) {
        body.mdm-modern-sidebar .app { grid-template-columns: 72px minmax(0, 1fr) !important; }

        body.mdm-modern-sidebar .sidebar {
            /* Explícito y con !important porque el bloque de 900px de estilo.css
               la deja estática y con alto limitado: sin esto, por debajo de 900
               el riel perdía la adherencia y se le añadía un borde inferior. */
            position: sticky !important;
            top: 0 !important;
            width: 72px !important;
            height: 100vh !important;
            max-height: 100vh !important;
            padding: 12px 8px !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            border-bottom: 0 !important;
            transition: width .16s ease !important;
        }
        body.mdm-modern-sidebar .sidebar:hover,
        body.mdm-modern-sidebar .sidebar:focus-within {
            width: 246px !important;
            z-index: 930 !important;
            box-shadow: 14px 0 34px rgba(32, 60, 72, .18) !important;
        }

        /* Las etiquetas de los enlaces de primer nivel son nodos de texto sueltos
           dentro del <a>, sin span que seleccionar, así que se apagan con
           font-size y se le devuelve el suyo al icono. */
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-lateral > a,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-grupo > summary {
            justify-content: center !important;
            gap: 0 !important;
            padding: 10px 0 !important;
            font-size: 0 !important;
        }
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-grupo > summary span,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-grupo > summary .nav-chevron,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-lateral::before,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .mdm-marca-texto,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .mdm-tema-toggle span,
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .mdm-version {
            display: none !important;
        }
        /* Un submenú abierto dentro de 72px no se puede leer: mientras está
           colapsada se ocultan, y vuelven al desplegar. */
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .nav-submenu {
            display: none !important;
        }
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .marca {
            justify-content: center !important;
            padding: 6px 0 12px !important;
        }
        body.mdm-modern-sidebar .sidebar:not(:hover):not(:focus-within) .mdm-tema-toggle {
            justify-content: center !important;
            padding: 10px 0 !important;
        }
        /* El icono mantiene su tamaño pese al font-size: 0 del contenedor. */
        body.mdm-modern-sidebar .nav-lateral a svg.nav-icon,
        body.mdm-modern-sidebar .nav-grupo summary svg.nav-icon,
        body.mdm-modern-sidebar .mdm-tema-toggle svg.nav-icon {
            width: 20px !important;
            height: 20px !important;
            flex: 0 0 20px !important;
        }
        /* Sin desplazamiento lateral al pasar el ratón: en 72px saca el icono del riel. */
        body.mdm-modern-sidebar .nav-lateral > a:hover,
        body.mdm-modern-sidebar .nav-grupo > summary:hover {
            transform: none !important;
        }
    }
</style>
<nav class="nav-lateral">
    <?php if ($usuarioClinico): ?>
        <?php if ($puedeMenu('mosi_operacion')): ?><a href="mosi_operacion.php"<?= $activo('mosi_operacion.php') ?>><i data-lucide="chart-no-axes-combined" class="nav-icon"></i>Operación MOSI</a><?php endif; ?>
        <?php if ($puedeMenu('mosi_modulos')): ?><a href="telemedicina.php"<?= $activo('telemedicina.php') ?>><i data-lucide="stethoscope" class="nav-icon"></i>Mis MOSI</a><?php endif; ?>
        <a href="logout.php"><i data-lucide="log-out" class="nav-icon"></i>Salir</a>
    <?php elseif ($usuarioSoloMaquinasDashboard): ?>
        <?php if ($puedeMenu('dashboard')): ?>
        <a href="dashboard.php"<?= $activo('dashboard.php') ?>>
            <i data-lucide="layout-dashboard" class="nav-icon"></i>
            Dashboard
        </a>
        <?php endif; ?>
        <?php if ($puedeMenu('maquinas_alta')): ?>
        <a href="admin.php"<?= $activo('admin.php') ?>>
            <i data-lucide="server" class="nav-icon"></i>
            Maquinas
        </a>
        <?php endif; ?>
        <a href="logout.php">
            <i data-lucide="log-out" class="nav-icon"></i>
            Salir
        </a>
    <?php else: ?>
        <?php if ($puedeMenu('dashboard')): ?>
        <a href="dashboard.php"<?= $activo('dashboard.php') ?>>
            <i data-lucide="layout-dashboard" class="nav-icon"></i>
            Dashboard
        </a>
        <?php endif; ?>
        <?php if ($puedeGrupo(['maquinas_alta', 'maquinas_stock', 'maquinas_concentrado', 'maquinas_planeacion', 'maquinas_reportes'])): ?>
        <details class="nav-grupo"<?= $grupoAbierto(['admin.php', 'stock_maquinas.php', 'abasto_maquinas.php', 'concentrado_general.php', 'planeacion.php', 'reportes.php']) ?>>
            <summary>
                <i data-lucide="monitor-cog" class="nav-icon"></i>
                <span>Maquinas</span>
                <i data-lucide="chevron-down" class="nav-chevron"></i>
            </summary>
            <div class="nav-submenu">
                <?php if ($puedeMenu('maquinas_alta')): ?><a href="admin.php"<?= $activo('admin.php') ?>><i data-lucide="circle-plus" class="nav-icon"></i>Alta de máquinas</a><?php endif; ?>
                <?php if ($puedeMenu('maquinas_stock')): ?><a href="stock_maquinas.php"<?= $activo('stock_maquinas.php') ?>><i data-lucide="package-search" class="nav-icon"></i>Stock maquinas</a><?php endif; ?>
                <?php if (Auth::isAdmin() && $puedeMenu('maquinas_abasto')): ?>
                    <a href="abasto_maquinas.php"<?= $activo('abasto_maquinas.php') ?>><i data-lucide="gauge" class="nav-icon"></i>Abasto por maquina</a>
                <?php endif; ?>
                <?php if ($puedeMenu('maquinas_concentrado')): ?><a href="concentrado_general.php"<?= $activo('concentrado_general.php') ?>><i data-lucide="layers" class="nav-icon"></i>Concentrado general</a><?php endif; ?>
                <?php if ($puedeMenu('maquinas_planeacion')): ?><a href="planeacion.php"<?= $activo('planeacion.php') ?>><i data-lucide="clipboard-list" class="nav-icon"></i>Planeacion</a><?php endif; ?>
                <?php if ($puedeMenu('maquinas_reportes')): ?><a href="reportes.php"<?= $activo('reportes.php') ?>><i data-lucide="file-chart-column" class="nav-icon"></i>Reportes</a><?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($puedeGrupo(['mosi_operacion', 'mosi_modulos'])): ?>
        <details class="nav-grupo"<?= ($grupoAbierto(['mosi_operacion.php', 'mosi_colaboradores.php', 'telemedicina.php']) || $esActualizacionMosi) ? ' open' : '' ?>>
            <summary>
                <i data-lucide="heart-pulse" class="nav-icon"></i>
                <span>MOSI</span>
                <i data-lucide="chevron-down" class="nav-chevron"></i>
            </summary>
            <div class="nav-submenu">
                <?php if ($puedeMenu('mosi_operacion')): ?><a href="mosi_operacion.php"<?= $activo('mosi_operacion.php') ?>><i data-lucide="chart-no-axes-combined" class="nav-icon"></i>Operación y llamadas</a><?php endif; ?>
                <?php if (Auth::isAdmin() && $puedeMenu('mosi_colaboradores')): ?><a href="mosi_colaboradores.php"<?= $activo('mosi_colaboradores.php') ?>><i data-lucide="user-cog" class="nav-icon"></i>Colaboradores SYBI</a><?php endif; ?>
                <?php if ($puedeMenu('mosi_modulos')): ?><a href="telemedicina.php"<?= $activo('telemedicina.php') ?>><i data-lucide="monitor-cog" class="nav-icon"></i>Módulos MOSI</a><?php endif; ?>
                <?php if (Auth::isAdmin() && $puedeMenu('mosi_actualizaciones')): ?>
                    <a href="actualizaciones_app.php?canal_app=mosi"<?= $esActualizacionMosi ? ' class="activa"' : '' ?>><i data-lucide="cloud-download" class="nav-icon"></i>Actualizaciones MOSI</a>
                <?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($puedeGrupo(['logistica_abastecimiento', 'logistica_distribucion'])): ?>
        <details class="nav-grupo"<?= $grupoAbierto(['abastecimiento.php', 'distribucion.php']) ?>>
            <summary>
                <i data-lucide="truck" class="nav-icon"></i>
                <span>Logistica</span>
                <i data-lucide="chevron-down" class="nav-chevron"></i>
            </summary>
            <div class="nav-submenu">
                <?php if ($puedeMenu('logistica_abastecimiento')): ?><a href="abastecimiento.php"<?= $activo('abastecimiento.php') ?>><i data-lucide="package-open" class="nav-icon"></i>Abastecimiento</a><?php endif; ?>
                <?php if ($puedeMenu('logistica_distribucion')): ?><a href="distribucion.php"<?= $activo('distribucion.php') ?>><i data-lucide="map-pinned" class="nav-icon"></i>Distribucion maquinas</a><?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($puedeGrupo(['mantenimiento', 'inventario'])): ?>
        <details class="nav-grupo"<?= $grupoAbierto(['mantenimiento.php', 'inventario.php']) ?>>
            <summary>
                <i data-lucide="wrench" class="nav-icon"></i>
                <span>Mantenimiento</span>
                <i data-lucide="chevron-down" class="nav-chevron"></i>
            </summary>
            <div class="nav-submenu">
                <?php if ($puedeMenu('mantenimiento')): ?><a href="mantenimiento.php"<?= $activo('mantenimiento.php') ?>><i data-lucide="wrench" class="nav-icon"></i>Mantenimientos</a><?php endif; ?>
                <?php if ($puedeMenu('inventario')): ?><a href="inventario.php"<?= $activo('inventario.php') ?>><i data-lucide="boxes" class="nav-icon"></i>Inventario</a><?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($puedeMenu('farmacia_recetas') || Auth::isAdmin()): ?>
        <details class="nav-grupo"<?= $grupoAbierto(['receta_nueva.php', 'recetas_pruebas.php', 'carrito.php', 'productos.php', 'vencimientos.php', 'resurtir.php', 'pedidos.php']) ?>>
            <summary>
                <i data-lucide="pill" class="nav-icon"></i>
                <span>Farmacia</span>
                <i data-lucide="chevron-down" class="nav-chevron"></i>
            </summary>
            <div class="nav-submenu">
                <?php if ($puedeMenu('farmacia_recetas')): ?><a href="receta_nueva.php"<?= $activo('receta_nueva.php') ?>><i data-lucide="clipboard-plus" class="nav-icon"></i>Recetas</a><?php endif; ?>
                <?php if (Auth::isAdmin()): ?>
                    <?php if ($puedeMenu('farmacia_pruebas')): ?><a href="recetas_pruebas.php"<?= $activo('recetas_pruebas.php') ?>><i data-lucide="scan-line" class="nav-icon"></i>Pruebas recetas</a><?php endif; ?>
                    <?php if ($puedeMenu('farmacia_carrito') && \App\Config\Features::enabled('carrito_compras')): ?>
                        <a href="carrito.php"<?= $activo('carrito.php') ?>><i data-lucide="shopping-cart" class="nav-icon"></i>Carrito</a>
                    <?php endif; ?>
                    <?php if ($puedeMenu('farmacia_productos')): ?><a href="productos.php"<?= $activo('productos.php') ?>><i data-lucide="pill" class="nav-icon"></i>Productos</a><?php endif; ?>
                    <?php if ($puedeMenu('farmacia_caducos')): ?><a href="vencimientos.php"<?= $activo('vencimientos.php') ?>><i data-lucide="calendar-clock" class="nav-icon"></i>Caducos</a><?php endif; ?>
                    <?php if ($puedeMenu('farmacia_resurtir')) $linkResurtir(); ?>
                    <?php if ($puedeMenu('farmacia_pedidos')): ?><a href="pedidos.php"<?= $activo('pedidos.php') ?>><i data-lucide="package-check" class="nav-icon"></i>Pedidos</a><?php endif; ?>
                <?php endif; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if (Auth::isAdmin()): ?>
            <details class="nav-grupo"<?= ($grupoAbierto(['estadisticas.php', 'tecnicos_android.php', 'usuarios.php']) || ($esPaginaActualizaciones && !$esActualizacionMosi)) ? ' open' : '' ?>>
                <summary>
                    <i data-lucide="settings" class="nav-icon"></i>
                    <span>Administracion</span>
                    <i data-lucide="chevron-down" class="nav-chevron"></i>
                </summary>
                <div class="nav-submenu">
                    <a href="estadisticas.php"<?= $activo('estadisticas.php') ?>><i data-lucide="chart-no-axes-column" class="nav-icon"></i>Estadisticas</a>
                    <a href="actualizaciones_app.php?canal_app=cliente"<?= ($esPaginaActualizaciones && !$esActualizacionMosi) ? ' class="activa"' : '' ?>><i data-lucide="smartphone" class="nav-icon"></i>Actualizaciones vending</a>
                    <a href="tecnicos_android.php"<?= $activo('tecnicos_android.php') ?>><i data-lucide="clipboard-check" class="nav-icon"></i>Tecnicos app</a>
                    <a href="usuarios.php"<?= $activo('usuarios.php') ?>><i data-lucide="users" class="nav-icon"></i>Usuarios y permisos</a>
                </div>
            </details>
        <?php endif; ?>

        <a href="logout.php">
            <i data-lucide="log-out" class="nav-icon"></i>
            Salir
        </a>
    <?php endif; ?>
</nav>
<div class="mdm-sidebar-footer">
    <button class="mdm-tema-toggle" id="mdm-tema-toggle" type="button" aria-label="Cambiar tema" title="Cambiar tema">
        <i data-lucide="moon" class="nav-icon mdm-tema-icono"></i>
        <span><b>Modo oscuro</b><small>Preferencia de visualización</small></span>
    </button>
    <div class="mdm-version"><span></span> Plataforma MDM</div>
</div>
<script>
    (function configurarTemaMdm() {
        var claveTema = 'mdm-tema';
        var temaGuardado = null;
        var temaForzado = document.body.dataset.mdmThemeLock === 'oscuro' ? 'oscuro' : null;
        if (!document.querySelector('link[data-mdm-favicon]')) {
            var favicon = document.createElement('link');
            favicon.rel = 'icon';
            favicon.href = 'assets/img/logo.png';
            favicon.dataset.mdmFavicon = 'true';
            document.head.appendChild(favicon);
        }
        try { temaGuardado = localStorage.getItem(claveTema); } catch (_) {}
        var tema = temaForzado || (temaGuardado === 'oscuro' ? 'oscuro' : 'claro');

        function aplicarTema(nuevoTema) {
            tema = temaForzado || (nuevoTema === 'oscuro' ? 'oscuro' : 'claro');
            document.body.classList.toggle('tema-oscuro', tema === 'oscuro');
            document.body.classList.toggle('tema-mdm-oscuro', tema === 'oscuro');
            document.body.classList.toggle('tema-mdm-claro', tema === 'claro');
            document.documentElement.style.colorScheme = tema === 'oscuro' ? 'dark' : 'light';
            var boton = document.getElementById('mdm-tema-toggle');
            if (boton) {
                boton.style.display = temaForzado ? 'none' : '';
                boton.setAttribute('aria-pressed', tema === 'oscuro' ? 'true' : 'false');
                boton.setAttribute('title', tema === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
                boton.innerHTML = '<i data-lucide="' + (tema === 'oscuro' ? 'sun' : 'moon') + '" class="nav-icon mdm-tema-icono"></i><span><b>' + (tema === 'oscuro' ? 'Modo claro' : 'Modo oscuro') + '</b><small>Preferencia de visualización</small></span>';
            }
            if (!temaForzado) {
                try { localStorage.setItem(claveTema, tema); } catch (_) {}
            }
            if (window.Chart) {
                window.Chart.defaults.color = tema === 'oscuro' ? '#C0CDD4' : '#29404F';
                window.Chart.defaults.borderColor = tema === 'oscuro' ? 'rgba(185,203,213,.16)' : 'rgba(74,94,107,.16)';
                var instancias = window.Chart.instances ? Object.values(window.Chart.instances) : [];
                instancias.forEach(function (grafica) { if (grafica && grafica.update) grafica.update('none'); });
            }
            if (window.mlRenderIcons) window.mlRenderIcons();
            window.dispatchEvent(new CustomEvent('mdmthemechange', { detail: { tema: tema } }));
        }

        var marca = document.querySelector('.marca');
        if (marca && !marca.querySelector('.mdm-marca-texto')) {
            var identidad = document.createElement('div');
            identidad.className = 'mdm-marca-texto';
            identidad.innerHTML = '<strong>MDM</strong><small>Máquinas dispensadoras<br>de medicamentos</small>';
            marca.appendChild(identidad);
            var logo = marca.querySelector('img');
            if (logo) logo.alt = 'MDM';
        }

        aplicarTema(tema);
        document.getElementById('mdm-tema-toggle')?.addEventListener('click', function () {
            if (temaForzado) return;
            aplicarTema(tema === 'oscuro' ? 'claro' : 'oscuro');
        });
    })();

    document.body.classList.add('nav-icons-lucide');
    window.mlRenderIcons = function () {
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    };
    if (!window.lucide) {
        var mlLucideScript = document.createElement('script');
        mlLucideScript.src = 'assets/vendor/lucide/lucide.min.js';
        mlLucideScript.onload = window.mlRenderIcons;
        document.head.appendChild(mlLucideScript);
    }
    document.addEventListener('DOMContentLoaded', window.mlRenderIcons);

</script>
