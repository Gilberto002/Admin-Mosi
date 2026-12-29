<?php
// public/maquina.php — detalle de una unidad (maestra + esclavas)
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;

Auth::requireLogin();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MDM - Detalle de unidad</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilo.css?v=20260914-2">
    <style>
        /* ================================================================
           Tema oscuro "sala de control" — mismos tokens que dashboard.php
           y admin.php, con animaciones de entrada y microinteracciones.
           ================================================================ */
        body.tema-oscuro {
            --bg: #111820;
            --bg-elevada: #17212B;
            --bg-hover: #22303D;
            --linea: #2C3A47;
            --linea-suave: #24313D;
            --texto: #EDF4F7;
            --texto-suave: #AAB8C2;
            --texto-tenue: #738391;

            --petroleo: #2CB7A5;
            --petroleo-fuerte: #168A7F;
            --petroleo-wash: rgba(44, 183, 165, .14);

            --ambar: #D6A34A;
            --ambar-wash: rgba(214, 163, 74, .15);

            --critico: #E06C78;
            --critico-wash: rgba(224, 108, 120, .15);

            background: var(--bg);
            color: var(--texto);
        }
        body.tema-oscuro .sidebar { background: var(--bg-elevada); border-right: 1px solid var(--linea); }
        body.tema-oscuro .marca .icono-enlace { color: var(--petroleo); }
        body.tema-oscuro .marca .texto small { color: var(--texto-tenue); }
        body.tema-oscuro .nav-lateral a { color: var(--texto-suave); }
        body.tema-oscuro .nav-lateral a:hover { background: var(--bg-hover); color: var(--texto); }
        body.tema-oscuro .nav-lateral a.activa { background: var(--petroleo-wash); color: var(--petroleo); }
        body.tema-oscuro h1, body.tema-oscuro h2, body.tema-oscuro h3 { color: var(--texto); }

        body.tema-oscuro .volver { color: var(--texto-suave); }
        body.tema-oscuro .volver:hover { color: var(--petroleo); }

        body.tema-oscuro .card { background: var(--bg-elevada); border: 1px solid var(--linea); border-radius: var(--radius-lg); box-shadow: none; }
        body.tema-oscuro .card-encabezado { border-bottom: 1px solid var(--linea-suave); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        body.tema-oscuro .card-encabezado h2 { font-size: 14.5px; }
        body.tema-oscuro .vacio, body.tema-oscuro .cargando { color: var(--texto-tenue); font-style: italic; padding: 30px 14px; text-align: center; }

        /* -------- Cabecera de la unidad -------- */
        .cabecera-unidad { animation: aparecer .45s ease both; }
        .cabecera-unidad h1 { font-size: 21px; margin: 0 0 4px; }
        .cabecera-unidad .sub { color: var(--texto-suave); font-size: 13px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .cabecera-unidad .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 14px; }

        .chip-unidad {
            display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px 4px 8px;
            border-radius: 999px; background: var(--bg); border: 1px solid var(--linea); font-size: 12px; color: var(--texto-suave);
        }
        .chip-unidad .rol-punto { width: 6px; height: 6px; border-radius: 50%; background: var(--texto-tenue); }

        body.tema-oscuro .badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        body.tema-oscuro .badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        body.tema-oscuro .badge-ok { background: var(--petroleo-wash); color: var(--petroleo); }
        body.tema-oscuro .badge-warn { background: var(--ambar-wash); color: var(--ambar); }
        body.tema-oscuro .badge-danger { background: var(--critico-wash); color: var(--critico); }
        body.tema-oscuro .badge-neutro { background: var(--bg); color: var(--texto-tenue); border: 1px solid var(--linea); }

        /* -------- Tabs -------- */
        .tabs { display: flex; gap: 4px; padding: 6px 16px; border-bottom: 1px solid var(--linea-suave); overflow-x: auto; }
        .tab {
            border: none; background: none; cursor: pointer; font-family: inherit; font-size: 13px; font-weight: 500;
            padding: 10px 14px; color: var(--texto-suave); border-radius: var(--radius-sm); white-space: nowrap;
            display: flex; align-items: center; gap: 7px; transition: background .15s ease, color .15s ease;
        }
        .tab:hover { color: var(--texto); background: var(--bg-hover); }
        .tab.activa { color: var(--petroleo); background: var(--petroleo-wash); font-weight: 600; }
        .tab .rol-punto { width: 6px; height: 6px; border-radius: 50%; background: var(--texto-tenue); }
        .tab.rol-maestra .rol-punto { background: var(--petroleo); }
        .tab .muted { color: var(--texto-tenue); }

        /* -------- Grid de info -------- */
        .equipo-resumen {
            display: grid; grid-template-columns: 230px minmax(0, 1fr); gap: 18px;
            align-items: stretch; margin-bottom: 22px;
        }
        .equipo-foto {
            position: relative; min-height: 286px; overflow: hidden; border: 1px solid var(--linea);
            border-radius: 7px; background: linear-gradient(145deg, #DCE7EE, #F6F9FB);
            box-shadow: 0 10px 24px rgba(8, 25, 39, .13);
        }
        .equipo-foto img {
            display: block; width: 100%; height: 100%; min-height: 286px; object-fit: contain;
            object-position: center 48%; transition: transform .35s ease, opacity .25s ease;
        }
        body.tema-mdm-oscuro .equipo-foto { background: #0C1720; }
        .equipo-foto:hover img { transform: scale(1.025); }
        .equipo-foto .equipo-tipo {
            position: absolute; top: 12px; left: 12px; display: inline-flex; align-items: center; gap: 7px;
            padding: 6px 9px; border: 1px solid rgba(255,255,255,.72); border-radius: 5px;
            background: rgba(8,25,39,.82); color: #FFFFFF; font-size: 10px; font-weight: 800;
            text-transform: uppercase; backdrop-filter: blur(5px);
        }
        .equipo-foto .equipo-tipo::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: #62C873; }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; }
        .info-grid > div {
            background: var(--bg); border: 1px solid var(--linea-suave); border-radius: var(--radius);
            padding: 12px 14px;
        }
        .info-grid .etiqueta { font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--texto-tenue); margin-bottom: 5px; }
        .info-grid .valor { font-size: 14px; color: var(--texto); }

        /* -------- Bitacora tecnica enviada por Android -------- */
        .lista-logs { max-height: 520px; overflow: auto; }
        .log-maquina { display: grid; grid-template-columns: 84px minmax(0, 1fr) auto; gap: 11px; padding: 11px 13px; border-bottom: 1px solid var(--linea-suave); align-items: start; }
        .log-maquina:last-child { border-bottom: 0; }
        .log-nivel { display: inline-flex; justify-content: center; padding: 3px 7px; border-radius: 999px; background: var(--bg); border: 1px solid var(--linea); color: var(--texto-suave); font: 700 9px/1.2 'JetBrains Mono', monospace; text-transform: uppercase; }
        .log-nivel.warning { color: var(--ambar); background: var(--ambar-wash); border-color: transparent; }
        .log-nivel.error, .log-nivel.critical { color: var(--critico); background: var(--critico-wash); border-color: transparent; }
        .log-nivel.info { color: var(--petroleo); background: var(--petroleo-wash); border-color: transparent; }
        .log-contenido { min-width: 0; }
        .log-contenido b { display: block; color: var(--texto); font-size: 11px; margin-bottom: 3px; }
        .log-contenido p { color: var(--texto-suave); font-size: 11px; line-height: 1.45; margin: 0; overflow-wrap: anywhere; }
        .log-contexto { margin-top: 6px; padding: 7px 8px; border-radius: var(--radius-sm); background: var(--bg); color: var(--texto-tenue); font: 9px/1.45 'JetBrains Mono', monospace; white-space: pre-wrap; overflow-wrap: anywhere; }
        .log-fecha { color: var(--texto-tenue); font-size: 9px; white-space: nowrap; text-align: right; }

        @media (max-width: 760px) {
            .equipo-resumen { grid-template-columns: 1fr; }
            .equipo-foto { min-height: 250px; max-height: 360px; }
            .equipo-foto img { min-height: 250px; }
            .log-maquina { grid-template-columns: 74px minmax(0, 1fr); }
            .log-fecha { grid-column: 2; text-align: left; }
        }

        /* -------- Estado de los carriles: KPIs + donut + panel de alertas -------- */
        .resumen-carriles { display: flex; flex-direction: column; gap: 18px; }

        /* Fila de KPIs clicables (mismo patrón que la tira de stats de admin.php) */
        .stats-carriles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
        .stat-carril {
            background: var(--bg); border: 1px solid var(--linea-suave); border-radius: var(--radius);
            padding: 12px 14px; cursor: pointer; transition: border-color .15s ease, background .15s ease; text-align: left;
        }
        .stat-carril:hover { background: var(--bg-hover); }
        .stat-carril.activo { border-color: var(--stat-color, var(--petroleo)); background: var(--bg-hover); }
        .stat-carril .lbl { display: flex; align-items: center; gap: 6px; font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--texto-tenue); font-weight: 600; margin-bottom: 8px; }
        .stat-carril .lbl .punto { width: 7px; height: 7px; border-radius: 50%; background: var(--stat-color, var(--texto-tenue)); flex-shrink: 0; }
        .stat-carril .num { font-family: 'Space Grotesk', sans-serif; font-size: 24px; font-weight: 700; line-height: 1; color: var(--stat-color, var(--texto)); }

        /* Fila inferior: donut compacto a la izquierda + panel de alertas a la derecha (ocupa todo el ancho restante) */
        .fila-detalle-carriles { display: grid; grid-template-columns: 168px 1fr; gap: 22px; align-items: stretch; }
        .donut-envoltura { position: relative; width: 140px; height: 140px; margin: 0 auto; }
        .donut {
            width: 140px; height: 140px; border-radius: 50%; position: relative;
            transition: background 1.1s cubic-bezier(.16,1,.3,1);
        }
        .donut .centro {
            position: absolute; inset: 22px; background: var(--bg-elevada); border-radius: 50%;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            border: 1px solid var(--linea-suave);
        }
        .donut .centro .n { font-family: 'Space Grotesk', sans-serif; font-size: 21px; font-weight: 700; line-height: 1; color: var(--texto); }
        .donut .centro .l { font-size: 9.5px; color: var(--texto-tenue); margin-top: 3px; }

        .panel-alertas {
            display: grid; grid-template-columns: 1fr 1fr; gap: 14px;
            background: var(--bg); border: 1px solid var(--linea-suave); border-radius: var(--radius);
            padding: 14px 16px;
        }
        .alerta-col { display: flex; flex-direction: column; min-width: 0; }
        .alerta-col:first-child { border-right: 1px solid var(--linea-suave); padding-right: 14px; }
        .alerta-col .titulo {
            font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; font-weight: 700;
            margin-bottom: 9px; display: flex; align-items: center; gap: 6px; flex-shrink: 0;
        }
        .alerta-col .titulo .punto { width: 7px; height: 7px; border-radius: 50%; }
        .alerta-col ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 5px; overflow-y: auto; max-height: 148px; }
        .alerta-col li {
            display: flex; justify-content: space-between; gap: 8px; font-size: 12px;
            background: var(--bg-elevada); border: 1px solid var(--linea-suave); border-radius: var(--radius-sm); padding: 6px 9px;
        }
        .alerta-col li .nombre { color: var(--texto); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .alerta-col li .dias { color: var(--texto-tenue); white-space: nowrap; flex-shrink: 0; font-size: 11px; }
        .alerta-col .vacio-mini {
            flex: 1; display: flex; align-items: center; justify-content: center; text-align: center;
            font-size: 12px; color: var(--texto-tenue); font-style: italic; min-height: 80px;
        }
        .alerta-col .ver-mas { font-size: 11px; color: var(--petroleo); margin-top: 6px; cursor: pointer; }
        .alerta-col .ver-mas:hover { text-decoration: underline; }

        @media (max-width: 760px) {
            .stats-carriles { grid-template-columns: repeat(2, 1fr); }
            .fila-detalle-carriles { grid-template-columns: 1fr; }
            .panel-alertas { grid-template-columns: 1fr; }
            .alerta-col:first-child { border-right: none; border-bottom: 1px solid var(--linea-suave); padding-right: 0; padding-bottom: 14px; }
        }

        /* -------- Buscador de carriles / medicamentos -------- */
        .buscador-carriles {
            display: flex; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--linea-suave); flex-wrap: wrap; align-items: center;
        }
        body.tema-oscuro .buscador-carriles input[type="text"] {
            flex: 1; min-width: 220px; padding: 9px 13px; border: 1px solid var(--linea); border-radius: var(--radius-sm);
            background: var(--bg); color: var(--texto); font-family: inherit; font-size: 13px;
        }
        body.tema-oscuro .buscador-carriles input[type="text"]::placeholder { color: var(--texto-tenue); }
        body.tema-oscuro .buscador-carriles select {
            padding: 9px 12px; border: 1px solid var(--linea); border-radius: var(--radius-sm);
            background: var(--bg); color: var(--texto); font-family: inherit; font-size: 13px;
        }
        .buscador-carriles .contador-mini { font-size: 11.5px; color: var(--texto-tenue); white-space: nowrap; margin-left: auto; }

        /* -------- Formulario de carga -------- */
        body.tema-oscuro .form-row label { color: var(--texto-suave); display: block; font-size: 12px; margin-bottom: 5px; }
        body.tema-oscuro input[type="file"], body.tema-oscuro input[type="text"], body.tema-oscuro input[type="date"], body.tema-oscuro select, body.tema-oscuro textarea {
            background: var(--bg); border: 1px solid var(--linea); color: var(--texto);
        }
        body.tema-oscuro input[type="file"]::file-selector-button {
            background: var(--petroleo-wash); color: var(--petroleo); border: none; border-radius: 6px;
            padding: 6px 12px; font-family: inherit; font-weight: 600; font-size: 12px; margin-right: 10px; cursor: pointer;
        }
        body.tema-oscuro button.primario { background: var(--petroleo); color: #06201F; border: none; }
        body.tema-oscuro button.primario:hover { background: #00B8B8; }
        body.tema-oscuro button.primario:disabled { opacity: .5; }

        .msg-ok { background: var(--petroleo-wash); color: var(--petroleo); padding: 10px 13px; border-radius: var(--radius-sm); font-size: 13px; margin-top: 10px; animation: aparecer .3s ease both; }
        /* Lote de autorizacion de capacidad (ver el manejador de
           .btn-autorizar-todo). Los botones por fila de esta pantalla van sin
           estilo propio; este si lo lleva porque es el que persiste N veces. */
        .resultado-carga .btn-autorizar-todo { font-family: inherit; border: none; border-radius: var(--radius-sm); background: var(--critico); color: #3A0A10; padding: 7px 14px; font-size: 12.5px; font-weight: 700; cursor: pointer; }
        .resultado-carga .btn-autorizar-todo:disabled { opacity: .5; cursor: default; }
        .resultado-carga .lote-mensaje { margin-left: 10px; font-size: 12px; color: var(--texto-suave); }
        /* 2026-12-28: aviso de cuadre (amarillo). No es un error: el resto
           del archivo carga igual, pero ese carril hay que mirarlo. */
        .msg-aviso { background: var(--ambar-wash); color: var(--ambar); padding: 10px 13px; border-radius: var(--radius-sm); font-size: 13px; margin-top: 10px; }
        .msg-aviso table { width: 100%; margin-top: 8px; font-size: 12px; border-collapse: collapse; }
        .msg-aviso th, .msg-aviso td { text-align: left; padding: 3px 8px 3px 0; }
        .msg-aviso th { font-weight: 600; opacity: .8; }
        .form-row-erp { border-left: 3px solid var(--ambar); padding-left: 10px; }
        .etiqueta-erp { display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer; }
        .etiqueta-erp input { width: auto; margin: 0; }
        .nota-erp { margin: 4px 0 0 24px; font-size: 12px; }
        .msg-error { background: var(--critico-wash); color: var(--critico); padding: 10px 13px; border-radius: var(--radius-sm); font-size: 13px; margin-top: 10px; animation: aparecer .3s ease both; }

        /* -------- Tabla de carriles / mantenimiento -------- */
        body.tema-oscuro table { width: 100%; border-collapse: collapse; font-size: 13px; }
        body.tema-oscuro th, body.tema-oscuro td { text-align: left; padding: 11px 14px; border-bottom: 1px solid var(--linea-suave); }
        body.tema-oscuro th { color: var(--texto-tenue); font-weight: 600; text-transform: uppercase; font-size: 10px; letter-spacing: .06em; }
        body.tema-oscuro tbody tr:last-child td { border-bottom: none; }
        body.tema-oscuro tbody tr { transition: background .15s ease; }
        body.tema-oscuro tbody tr:hover { background: var(--bg-hover); }
        body.tema-oscuro .mono { font-family: 'JetBrains Mono', monospace; }
        body.tema-oscuro tr.fila-vencida td { background: var(--critico-wash); }
        body.tema-oscuro tr.fila-por-vencer td { background: var(--ambar-wash); }

        .btn-encabezado {
            border: none; background: var(--petroleo-wash); color: var(--petroleo); border-radius: 6px;
            padding: 7px 13px; font-family: inherit; font-weight: 600; font-size: 12px; cursor: pointer; white-space: nowrap;
        }
        .btn-encabezado:hover { background: var(--petroleo); color: #06201F; }

        /* -------- Modal genérico (mantenimiento) -------- */
        .overlay-modal {
            position: fixed; inset: 0; background: rgba(10, 12, 14, .65); display: none;
            align-items: flex-start; justify-content: center; padding: 40px 16px; overflow-y: auto; z-index: 50;
            backdrop-filter: blur(2px);
        }
        .overlay-modal.abierto { display: flex; }
        .modal {
            background: var(--bg-elevada); border: 1px solid var(--linea); border-radius: var(--radius-lg); width: 100%; max-width: 560px;
            box-shadow: 0 24px 60px rgba(0,0,0,.5);
        }
        .modal-encabezado {
            display: flex; align-items: center; justify-content: space-between;
            padding: 18px 22px; border-bottom: 1px solid var(--linea-suave);
        }
        .modal-encabezado h2 { margin: 0; font-size: 15.5px; }
        .modal-cerrar { border: none; background: none; cursor: pointer; font-size: 18px; color: var(--texto-tenue); line-height: 1; }
        .modal-cerrar:hover { color: var(--texto); }
        .modal-cuerpo { padding: 22px; display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .modal-cuerpo .completo { grid-column: 1 / -1; }
        .modal-cuerpo .form-row input,
        .modal-cuerpo .form-row select,
        .modal-cuerpo .form-row textarea {
            width: 100%; box-sizing: border-box; padding: 9px 11px; border: 1px solid var(--linea);
            border-radius: var(--radius-sm); font-family: inherit; font-size: 13.5px; background: var(--bg); color: var(--texto);
        }
        .modal-cuerpo .form-row textarea { resize: vertical; min-height: 64px; }
        .modal-cuerpo .form-row input:focus, .modal-cuerpo .form-row select:focus, .modal-cuerpo .form-row textarea:focus { outline: none; border-color: var(--petroleo); }
        .modal-pie {
            padding: 16px 22px; border-top: 1px solid var(--linea-suave); display: flex;
            justify-content: flex-end; gap: 10px; align-items: center;
        }
        .modal-mensaje { font-size: 12.5px; margin-right: auto; }
        .modal-mensaje.error { color: var(--critico); }
        .modal-mensaje.ok { color: var(--petroleo); }
        .modal-pie button { font-family: inherit; font-size: 13px; font-weight: 600; padding: 9px 18px; border-radius: var(--radius-sm); cursor: pointer; }
        .modal-pie .btn-cancelar { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); }
        .modal-pie .btn-cancelar:hover { color: var(--texto); }
        .modal-pie .btn-guardar { border: none; background: var(--petroleo); color: #06201F; }
        .modal-pie .btn-guardar:hover { background: #00B8B8; }
        .modal-pie .btn-guardar:disabled { opacity: .5; cursor: default; }

        @media (max-width: 620px) {
            .modal-cuerpo { grid-template-columns: 1fr; }
        }

        /* -------- Animaciones -------- */
        @keyframes aparecer {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .panel-animado { animation: aparecer .4s ease both; }
        .panel-animado:nth-of-type(2) { animation-delay: .04s; }
        .panel-animado:nth-of-type(3) { animation-delay: .08s; }
        .panel-animado:nth-of-type(4) { animation-delay: .12s; }
        .panel-animado:nth-of-type(5) { animation-delay: .16s; }

        /* -------- Expediente operativo de la maquina -------- */
        .expediente-maquina {
            overflow: visible;
            border-top: 4px solid #214F8B !important;
            box-shadow: 0 18px 44px rgba(18, 39, 56, .11) !important;
            perspective: 1500px;
        }
        body.tema-mdm-oscuro .expediente-maquina {
            border-top-color: #62C873 !important;
            box-shadow: 0 24px 54px rgba(0, 0, 0, .28) !important;
        }
        #panel-unidad {
            position: relative;
            transform-style: preserve-3d;
            transform-origin: 50% 42%;
            backface-visibility: hidden;
            will-change: transform, opacity;
        }
        #panel-unidad.flip-salida { animation: voltearSalida .2s cubic-bezier(.4, 0, 1, 1) both; }
        #panel-unidad.flip-entrada { animation: voltearEntrada .3s cubic-bezier(0, 0, .2, 1) both; }
        #panel-unidad.cambiando-unidad { pointer-events: none; }

        .cabecera-unidad {
            position: relative;
            overflow: hidden;
            border-left: 5px solid #62C873 !important;
        }
        .cabecera-unidad::after {
            content: "EXPEDIENTE MDM";
            position: absolute;
            right: 18px;
            top: 15px;
            color: var(--texto-tenue);
            font: 700 10px/1 'JetBrains Mono', monospace;
        }
        .equipo-resumen {
            padding: 18px;
            border: 1px solid var(--linea-suave);
            border-left: 4px solid #214F8B;
            background: color-mix(in srgb, var(--bg-elevada) 93%, #214F8B 7%);
        }
        body.tema-mdm-oscuro .equipo-resumen { border-left-color: #62C873; }
        .info-grid > div {
            position: relative;
            min-height: 66px;
            border-radius: 4px;
            border-left: 3px solid #9FB0BC;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.04);
        }
        .info-grid > div:nth-child(3n + 1) { border-left-color: #214F8B; }
        .info-grid > div:nth-child(3n + 2) { border-left-color: #62C873; }
        .info-grid > div:nth-child(3n) { border-left-color: #C79B4B; }
        .info-grid .valor { font-family: 'Space Grotesk', sans-serif; font-size: 16px; font-weight: 700; }
        #panel-unidad > .card {
            margin-top: 18px;
            border-radius: 4px !important;
            border-left: 4px solid #214F8B !important;
            box-shadow: none !important;
        }
        #panel-unidad > .card:nth-of-type(even) { border-left-color: #62C873 !important; }
        #panel-unidad > .card .card-encabezado {
            min-height: 54px;
            padding: 12px 16px;
            background: color-mix(in srgb, var(--bg) 88%, #214F8B 12%);
        }
        #panel-unidad > .card .card-encabezado h2 { font-size: 16px; }

        .analitica-inventario {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(280px, .8fr);
            gap: 14px;
        }
        .grafica-inventario {
            border: 1px solid var(--linea-suave);
            border-radius: 4px;
            background: var(--bg);
            padding: 15px;
            min-width: 0;
        }
        .grafica-inventario__head { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
        .grafica-inventario__head h3 { margin: 0; font-size: 13px; }
        .grafica-inventario__head span { color: var(--texto-tenue); font-size: 10px; text-transform: uppercase; }
        .barras-existencia { display: grid; grid-template-columns: repeat(10, minmax(18px, 1fr)); gap: 7px; height: 154px; align-items: end; }
        .barra-existencia { display: grid; grid-template-rows: 1fr auto; gap: 7px; height: 100%; min-width: 0; }
        .barra-existencia__pista { position: relative; align-self: stretch; background: var(--linea-suave); overflow: hidden; }
        .barra-existencia__valor {
            position: absolute; inset: auto 0 0; min-height: 4px;
            background: linear-gradient(180deg, #62C873, #214F8B);
            transform: scaleY(0); transform-origin: bottom;
            animation: crecerBarra .7s cubic-bezier(.16,1,.3,1) forwards;
        }
        .barra-existencia__label { overflow: hidden; text-overflow: ellipsis; text-align: center; color: var(--texto-tenue); font: 9px/1 'JetBrains Mono', monospace; }
        .ranking-stock { display: flex; flex-direction: column; gap: 10px; }
        .ranking-stock__fila { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 12px; align-items: center; }
        .ranking-stock__nombre { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--texto); font-size: 11px; font-weight: 700; }
        .ranking-stock__cantidad { color: var(--texto); font: 700 11px/1 'JetBrains Mono', monospace; }
        .ranking-stock__pista { grid-column: 1 / -1; height: 7px; background: var(--linea-suave); overflow: hidden; }
        .ranking-stock__barra {
            display: block; height: 100%; background: #214F8B;
            transform: scaleX(0); transform-origin: left;
            animation: crecerRanking .7s .12s cubic-bezier(.16,1,.3,1) forwards;
        }
        body.tema-mdm-oscuro .ranking-stock__barra { background: #62C873; }

        .surtido-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
        .surtido-kpi { border: 1px solid var(--linea-suave); background: var(--bg); border-radius: 6px; padding: 12px; }
        .surtido-kpi span { display: block; color: var(--texto-tenue); font-size: 10px; text-transform: uppercase; letter-spacing: .05em; }
        .surtido-kpi b { display: block; margin-top: 5px; font: 700 20px/1 'JetBrains Mono', monospace; color: var(--texto); }
        .surtido-grid { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(300px, .75fr); gap: 14px; }
        .surtido-bloque { min-width: 0; border: 1px solid var(--linea-suave); background: var(--bg); border-radius: 6px; overflow: hidden; }
        .surtido-bloque__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 11px 13px; border-bottom: 1px solid var(--linea-suave); }
        .surtido-bloque__head h3 { margin: 0; font-size: 13px; }
        .surtido-lista { max-height: 430px; overflow: auto; }
        .receta-avance { padding: 13px; border-bottom: 1px solid var(--linea-suave); }
        .receta-avance:last-child, .evento-surtido:last-child { border-bottom: 0; }
        .receta-avance__top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
        .receta-avance__top strong { font: 700 12px/1.2 'JetBrains Mono', monospace; }
        .receta-avance__meta { margin-top: 5px; color: var(--texto-tenue); font-size: 10px; }
        .receta-avance__pista { height: 7px; margin-top: 11px; background: var(--linea-suave); overflow: hidden; border-radius: 99px; }
        .receta-avance__barra { display: block; height: 100%; background: linear-gradient(90deg, #214F8B, #62C873); }
        .receta-avance__items { margin-top: 9px; display: flex; flex-wrap: wrap; gap: 5px; }
        .receta-avance__items span { border: 1px solid var(--linea-suave); border-radius: 99px; padding: 4px 7px; color: var(--texto-suave); font-size: 9px; }
        .estado-surtido { border-radius: 99px; padding: 4px 7px; font-size: 9px; font-weight: 700; white-space: nowrap; background: rgba(142,161,176,.14); color: var(--texto-suave); }
        .estado-surtido.e2 { background: rgba(98,200,115,.14); color: #62C873; }
        .estado-surtido.e3 { background: rgba(33,79,139,.20); color: #7fb2f0; }
        .estado-surtido.e4 { background: rgba(214,157,46,.16); color: #e0ad4d; }
        .estado-surtido.e5 { background: rgba(220,80,80,.14); color: #ef7777; }
        .evento-surtido { display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: 9px; padding: 11px 13px; border-bottom: 1px solid var(--linea-suave); }
        .evento-surtido__icono { width: 27px; height: 27px; display: grid; place-items: center; border-radius: 50%; background: rgba(98,200,115,.12); color: #62C873; font-weight: 800; }
        .evento-surtido.error .evento-surtido__icono { background: rgba(220,80,80,.14); color: #ef7777; }
        .evento-surtido b { display: block; font-size: 10px; }
        .evento-surtido p { margin: 3px 0 0; color: var(--texto-tenue); font-size: 9px; line-height: 1.4; }

        @keyframes voltearSalida {
            from { transform: rotateY(0deg) scale(1); opacity: 1; }
            to { transform: rotateY(34deg) translateX(14px) scale(.985); opacity: 0; }
        }
        @keyframes voltearEntrada {
            from { transform: rotateY(-34deg) translateX(-14px) scale(.985); opacity: 0; }
            to { transform: rotateY(0deg) scale(1); opacity: 1; }
        }
        @keyframes crecerBarra { to { transform: scaleY(1); } }
        @keyframes crecerRanking { to { transform: scaleX(1); } }

        /* Refinamiento Fluent: superficies neutras y un solo acento funcional. */
        .expediente-maquina {
            border-top: 1px solid var(--linea) !important;
            border-radius: 7px !important;
            box-shadow: 0 14px 34px rgba(18,39,56,.09) !important;
        }
        .cabecera-unidad { border-left: 1px solid var(--linea) !important; }
        .equipo-resumen {
            border: 1px solid var(--linea-suave);
            border-left: 1px solid var(--linea-suave);
            border-radius: 6px;
            background: var(--bg-elevada);
        }
        .info-grid > div,
        .info-grid > div:nth-child(3n + 1),
        .info-grid > div:nth-child(3n + 2),
        .info-grid > div:nth-child(3n) {
            padding-right: 42px;
            border-left: 1px solid var(--linea-suave);
            border-radius: 6px;
            box-shadow: 0 3px 10px rgba(18,39,56,.04);
        }
        .info-grid > div > svg {
            position: absolute;
            right: 13px;
            top: 13px;
            width: 17px;
            height: 17px;
            color: var(--azul);
        }
        #panel-unidad > .card,
        #panel-unidad > .card:nth-of-type(even) {
            border-left: 1px solid var(--linea) !important;
            border-radius: 6px !important;
            box-shadow: 0 7px 18px rgba(18,39,56,.05) !important;
        }
        #panel-unidad > .card .card-encabezado { background: var(--bg-elevada-2); }

        /* -------- Inicio de la unidad: resumen antes del detalle -------- */
        .resumen-inicio { display: flex; flex-direction: column; gap: 16px; }
        .resumen-inicio__hero {
            display: flex; align-items: flex-start; justify-content: space-between; gap: 18px;
            padding: 4px 2px 2px;
        }
        .resumen-inicio__hero h2 { margin: 0 0 5px; font-size: 19px; }
        .resumen-inicio__hero p { margin: 0; color: var(--texto-suave); font-size: 13px; line-height: 1.55; }
        .resumen-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        .resumen-kpi {
            min-width: 0; padding: 15px; border: 1px solid var(--linea-suave); border-radius: 8px;
            background: var(--bg); position: relative; overflow: hidden;
        }
        .resumen-kpi::before { content: ''; position: absolute; inset: 0 auto 0 0; width: 3px; background: var(--kpi-color, var(--petroleo)); }
        .resumen-kpi span { display: block; color: var(--texto-tenue); font-size: 10px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
        .resumen-kpi b { display: block; margin-top: 8px; color: var(--texto); font: 700 25px 'Space Grotesk', sans-serif; }
        .resumen-kpi small { display: block; margin-top: 5px; color: var(--texto-tenue); font-size: 10.5px; }
        .resumen-graficas { display: grid; grid-template-columns: 220px minmax(280px, .9fr) minmax(320px, 1.25fr); gap: 10px; margin-top: 10px; }
        .resumen-grafica { min-width: 0; padding: 15px; border: 1px solid var(--linea-suave); border-radius: 8px; background: var(--bg); }
        .resumen-grafica__head { display: flex; justify-content: space-between; gap: 10px; align-items: flex-start; margin-bottom: 14px; }
        .resumen-grafica__head h3 { margin: 0 0 3px; font-size: 12.5px; }
        .resumen-grafica__head p { margin: 0; color: var(--texto-tenue); font-size: 10px; }
        .ocupacion-grafica { display: flex; align-items: center; justify-content: center; gap: 14px; }
        .ocupacion-donut {
            --porcentaje: 0; width: 108px; height: 108px; flex: none; border-radius: 50%;
            display: grid; place-items: center;
            background: conic-gradient(var(--petroleo) calc(var(--porcentaje) * 1%), var(--linea-suave) 0);
            position: relative;
        }
        .ocupacion-donut::after { content: ''; position: absolute; inset: 13px; border-radius: 50%; background: var(--bg); border: 1px solid var(--linea-suave); }
        .ocupacion-donut__valor { position: relative; z-index: 1; text-align: center; font: 700 20px 'Space Grotesk',sans-serif; }
        .ocupacion-donut__valor small { display: block; margin-top: 1px; color: var(--texto-tenue); font: 500 8.5px Inter,sans-serif; text-transform: uppercase; }
        .ocupacion-leyenda { color: var(--texto-suave); font-size: 10.5px; line-height: 1.65; }
        .ocupacion-leyenda b { color: var(--texto); font-size: 12px; }
        .estatus-barra { display: flex; height: 12px; overflow: hidden; border-radius: 999px; background: var(--linea-suave); }
        .estatus-barra span { min-width: 0; transition: width .4s ease; }
        .estatus-barra .completas { background: var(--petroleo); }
        .estatus-barra .proceso { background: #4C8FD9; }
        .estatus-barra .parciales { background: var(--ambar); }
        .estatus-barra .pendientes { background: #8899A6; }
        .estatus-barra .fallidas { background: var(--critico); }
        .estatus-leyenda { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 8px 12px; margin-top: 15px; }
        .estatus-leyenda div { display: grid; grid-template-columns: 7px 1fr auto; align-items: center; gap: 6px; color: var(--texto-tenue); font-size: 10px; }
        .estatus-leyenda i { width: 7px; height: 7px; border-radius: 50%; background: var(--color); }
        .estatus-leyenda b { color: var(--texto-suave); font-size: 11px; }
        .actividad-barras { height: 112px; display: flex; align-items: flex-end; gap: 7px; padding-top: 6px; }
        .actividad-dia { flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 5px; }
        .actividad-dia b { color: var(--texto-suave); font-size: 9.5px; line-height: 1; }
        .actividad-dia__pista { width: min(24px, 68%); height: 78px; display: flex; align-items: flex-end; border-radius: 5px; background: var(--bg-elevada); overflow: hidden; }
        .actividad-dia__barra { display: block; width: 100%; min-height: 3px; border-radius: 5px 5px 0 0; background: linear-gradient(180deg, var(--petroleo), var(--petroleo-fuerte)); }
        .actividad-dia small { color: var(--texto-tenue); font-size: 8.5px; text-transform: uppercase; }
        .resumen-columnas { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(300px, .65fr); gap: 14px; }
        .resumen-panel { border: 1px solid var(--linea-suave); border-radius: 8px; background: var(--bg); overflow: hidden; }
        .resumen-panel__head { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 13px 15px; border-bottom: 1px solid var(--linea-suave); }
        .resumen-panel__head h3 { margin: 0; font-size: 13px; }
        .resumen-maquinas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; padding: 12px; }
        .resumen-maquina {
            width: 100%; border: 1px solid var(--linea-suave); border-radius: 8px; background: var(--bg-elevada);
            color: var(--texto); padding: 13px; text-align: left; cursor: pointer; transition: border-color .15s, background .15s, transform .15s;
        }
        .resumen-maquina:hover { border-color: var(--petroleo); background: var(--bg-hover); transform: translateY(-1px); }
        .resumen-maquina__top { display: flex; align-items: center; justify-content: space-between; gap: 9px; margin-bottom: 11px; }
        .resumen-maquina__top strong { font-size: 12px; }
        .resumen-maquina__datos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
        .resumen-maquina__datos span { color: var(--texto-tenue); font-size: 9px; text-transform: uppercase; letter-spacing: .04em; }
        .resumen-maquina__datos b { display: block; margin-top: 3px; color: var(--texto-suave); font-size: 13px; }
        .resumen-recetas { display: flex; flex-direction: column; }
        .resumen-receta { padding: 12px 15px; border-bottom: 1px solid var(--linea-suave); }
        .resumen-receta:last-child { border-bottom: 0; }
        .resumen-receta__top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
        .resumen-receta strong { font-size: 12px; }
        .resumen-receta p { margin: 4px 0 0; color: var(--texto-tenue); font-size: 10.5px; line-height: 1.45; }
        .resumen-receta .receta-avance__pista { margin-top: 8px; }

        @media (max-width: 920px) {
            .analitica-inventario { grid-template-columns: 1fr; }
            .surtido-grid { grid-template-columns: 1fr; }
            .surtido-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .resumen-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .resumen-graficas { grid-template-columns: 1fr 1fr; }
            .resumen-graficas .resumen-grafica:last-child { grid-column: 1 / -1; }
            .resumen-columnas { grid-template-columns: 1fr; }
        }
        @media (max-width: 620px) {
            .resumen-inicio__hero { flex-direction: column; }
            .resumen-graficas { grid-template-columns: 1fr; }
            .resumen-graficas .resumen-grafica:last-child { grid-column: auto; }
            .resumen-maquinas { grid-template-columns: 1fr; }
        }

        @media (prefers-reduced-motion: reduce) {
            .cabecera-unidad, .msg-ok, .msg-error, .panel-animado, #panel-unidad,
            .barra-existencia__valor, .ranking-stock__barra { animation: none !important; transform: none !important; }
            .donut { transition: none !important; }
        }
    </style>
</head>
<body class="tema-oscuro">
<div class="app">
    <aside class="sidebar">
        <div class="marca">
            <img class="marca-logo" src="assets/img/logo.png" alt="MDM">
        </div>
        <?php require __DIR__ . '/partials/menu.php'; ?>
    </aside>

    <main class="principal angosto">
        <a href="admin.php" class="volver">&larr; Volver al listado</a>

        <div class="card cabecera-unidad">
            <div class="card-cuerpo" id="cabecera">
                <p class="cargando">Cargando…</p>
            </div>
        </div>

        <div class="card expediente-maquina">
            <div class="tabs" id="tabs"></div>
            <div class="card-cuerpo" id="panel-unidad">
                <p class="cargando">Cargando…</p>
            </div>
        </div>
    </main>
</div>

<!-- Modal registrar/editar mantenimiento -->
<div class="overlay-modal" id="overlay-mant">
    <div class="modal">
        <div class="modal-encabezado">
            <h2 id="mant-titulo">Registrar mantenimiento</h2>
            <button class="modal-cerrar" id="mant-cerrar">&times;</button>
        </div>
        <form id="form-mant">
            <div class="modal-cuerpo">
                <input type="hidden" id="fm-id_mantenimiento" value="">
                <input type="hidden" id="fm-id_maquina" value="">

                <div class="form-row completo">
                    <label>Tipo de mantenimiento *</label>
                    <select id="fm-tipo_mantenimiento" required></select>
                </div>

                <div class="form-row completo">
                    <label>Descripción</label>
                    <textarea id="fm-descripcion" placeholder="Detalle de la incidencia, pieza reemplazada, etc."></textarea>
                </div>

                <div class="form-row">
                    <label>Técnico</label>
                    <input type="text" id="fm-tecnico">
                </div>
                <div class="form-row">
                    <label>Estatus *</label>
                    <select id="fm-id_estatus" required></select>
                </div>

                <div class="form-row">
                    <label>Fecha programada</label>
                    <input type="date" id="fm-fecha_programada">
                </div>
                <div class="form-row">
                    <label>Fecha realizado</label>
                    <input type="date" id="fm-fecha_realizado">
                </div>
            </div>
            <div class="modal-pie">
                <span class="modal-mensaje" id="mant-mensaje"></span>
                <button type="button" class="btn-cancelar" id="mant-cancelar">Cancelar</button>
                <button type="submit" class="btn-guardar" id="mant-guardar">Guardar</button>
            </div>
        </form>
    </div>
</div>

<script src="assets/js/comun.js?v=20260912-1"></script>
<script>
    const USUARIO_SOLO_MAQUINAS_DASHBOARD = <?= Auth::isUsuarioMaquinasDashboard() ? 'true' : 'false' ?>;
    // 2026-12-28: el interruptor "sin mover el ERP" solo lo ve un admin.
    // El servidor lo vuelve a comprobar en api/subir_stock.php: esto es para
    // no ensenar un control que no se puede usar, no la seguridad.
    const ES_ADMIN = <?= Auth::isAdmin() ? 'true' : 'false' ?>;
    const params = new URLSearchParams(window.location.search);
    const idSolicitado = parseInt(params.get('id'), 10);

    let unidades = [];      // [{ id_maquina, numero_serie, rol_maquina, ... }]
    let pestanaActiva = 'resumen';
    let filasCarrilesCache = {};   // { id_maquina: [filas de detalle_maquina] }
    let filtroCarriles = { texto: '', categoria: '' };
    let catalogoEstatusMant = null; // cache del catálogo de estatus
    let catalogoTiposMant = null;   // cache del catálogo de tipos de mantenimiento
    let refrescoSurtidos = null;

    if (!idSolicitado) {
        document.getElementById('cabecera').innerHTML = '<p class="vacio">Falta el id de la máquina en la URL.</p>';
    } else {
        iniciar();
    }

    async function iniciar() {
        try {
            const json = await obtenerJSON(`api/maquina.php?id_maquina=${idSolicitado}`);
            const m = json.data;

            // Si el id apunta a una esclava, reubicamos la URL en su maestra
            // para que la unidad siempre se muestre completa desde la raíz.
            if (Number(m.rol_maquina) === 2 && m.id_maquina_padre) {
                window.location.replace(`maquina.php?id=${m.id_maquina_padre}`);
                return;
            }

            unidades = [m, ...(m.esclavas || [])].map(u => ({
                ...u,
                id_maquina: Number(u.id_maquina),
                rol_maquina: Number(u.id_maquina) === Number(m.id_maquina) ? 1 : 2,
            }));
            pestanaActiva = 'resumen';

            renderCabecera(m);
            renderTabs();
            renderPanel();
        } catch (e) {
            document.getElementById('cabecera').innerHTML = `<p class="vacio">Error: ${escapeHtml(e.message)}</p>`;
        }
    }

    function renderCabecera(maestra) {
        const dias = unidades.map(u => u.dias_sin_mantenimiento === null || u.dias_sin_mantenimiento === undefined ? null : Number(u.dias_sin_mantenimiento));
        const peor = peorDias(dias);
        const chips = unidades.slice(1).map(e => `<span class="chip-unidad es-esclava"><span class="rol-punto"></span><span class="mono">${escapeHtml(e.numero_serie)}</span></span>`).join('');

        document.getElementById('cabecera').innerHTML = `
            <h1 class="mono">${escapeHtml(maestra.numero_serie)}</h1>
            <p class="sub">${escapeHtml(maestra.nombre_ubicacion) || 'Sin ubicación registrada'} · Estado de la unidad: ${badgeMantenimiento(peor)}</p>
            ${unidades.length > 1 ? `<div class="chips">${chips}</div>` : '<p class="sub" style="margin-top:10px;">Esta unidad no tiene esclavas asociadas.</p>'}
        `;
    }

    function renderTabs() {
        document.getElementById('tabs').innerHTML = `
            <button class="tab rol-maestra ${pestanaActiva === 'resumen' ? 'activa' : ''}" data-vista="resumen">
                <span class="rol-punto"></span>
                <span>Resumen de la unidad</span>
            </button>
        ` + unidades.map(u => `
            <button class="tab ${u.rol_maquina === 1 ? 'rol-maestra' : ''} ${u.id_maquina === pestanaActiva ? 'activa' : ''}" data-id="${u.id_maquina}">
                <span class="rol-punto"></span>
                <span class="mono">${escapeHtml(u.numero_serie)}</span>
                <span class="muted">${u.rol_maquina === 1 ? '· Maestra' : '· Esclava'}</span>
            </button>
        `).join('');

        document.querySelectorAll('.tab').forEach(btn => {
            btn.addEventListener('click', () => {
                cambiarUnidad(btn.dataset.vista === 'resumen' ? 'resumen' : parseInt(btn.dataset.id, 10));
            });
        });
    }

    function cambiarUnidad(idMaquina) {
        if (idMaquina === pestanaActiva) return;
        const panel = document.getElementById('panel-unidad');
        if (panel.classList.contains('cambiando-unidad')) return;

        const dibujarUnidad = () => {
            pestanaActiva = idMaquina;
            filtroCarriles = { texto: '', categoria: '' };
            renderTabs();
            renderPanel();
        };

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            dibujarUnidad();
            return;
        }

        panel.classList.add('cambiando-unidad', 'flip-salida');
        window.setTimeout(() => {
            dibujarUnidad();
            panel.classList.remove('flip-salida');
            panel.classList.add('flip-entrada');
            window.setTimeout(() => panel.classList.remove('flip-entrada', 'cambiando-unidad'), 310);
        }, 195);
    }

    function estadoConexion(u) {
        if (u.estado_conexion === 'online') return '<span class="badge badge-ok">En línea</span>';
        if (u.estado_conexion === 'offline') return '<span class="badge badge-danger">Sin conexión</span>';
        return '<span class="badge badge-neutro">Nunca conectada</span>';
    }

    function ultimaConexion(u) {
        if (u.estado_conexion === 'nunca_conectada') return 'Sin latidos recibidos';
        const segundos = Math.max(0, Number(u.segundos_desde_conexion) || 0);
        if (segundos < 60) return 'Hace menos de 1 min';
        const minutos = Math.floor(segundos / 60);
        if (minutos < 60) return `Hace ${minutos} min`;
        const horas = Math.floor(minutos / 60);
        return horas < 24 ? `Hace ${horas} h` : `Hace ${Math.floor(horas / 24)} d`;
    }

    function renderPanel() {
        if (pestanaActiva === 'resumen') {
            renderResumenUnidad();
            return;
        }
        const u = unidades.find(x => x.id_maquina === pestanaActiva);
        const cont = document.getElementById('panel-unidad');
        if (refrescoSurtidos) clearInterval(refrescoSurtidos);
        const datoUltimaCargaStock = USUARIO_SOLO_MAQUINAS_DASHBOARD ? '' : `
                <div><i data-lucide="history" aria-hidden="true"></i><div class="etiqueta">Última carga de stock</div><div class="valor">${badgeMantenimiento(u.dias_sin_mantenimiento === null || u.dias_sin_mantenimiento === undefined ? null : Number(u.dias_sin_mantenimiento))}</div></div>
        `;
        const seccionCargaStock = USUARIO_SOLO_MAQUINAS_DASHBOARD ? '' : `
            <div class="card panel-animado">
                <div class="card-encabezado">
                    <h2>Cargar stock (Excel)</h2>
                    <a class="btn" href="api/plantilla_stock.php" download>Descargar plantilla vacía</a>
                </div>
                <div class="card-cuerpo">
                    <p class="muted">Llena una fila por producto, lote y carril. Usa cabina 1 para la maestra y cabina 2 para la esclava.</p>
                    <form class="form-stock" data-id="${u.id_maquina}">
                        <div class="form-row">
                            <label>Archivo Excel</label>
                            <input type="file" class="archivo-excel" accept=".xlsx,.xls" required>
                        </div>
                        <div class="form-row">
                            <label>Usuario que carga</label>
                            <input type="text" class="usuario-carga" value="admin">
                        </div>
                        ${ES_ADMIN ? `
                        <div class="form-row form-row-erp">
                            <label class="etiqueta-erp">
                                <input type="checkbox" class="sin-mover-erp">
                                Cargar aunque la sucursal no tenga existencia en el ERP
                            </label>
                            <p class="muted nota-erp">Escribe el carril igual y anota las piezas sin respaldo para regularizarlas despu&eacute;s. &Uacute;salo solo cuando el producto ya est&eacute; f&iacute;sicamente dentro de la m&aacute;quina.</p>
                        </div>` : ''}
                        <button type="submit" class="primario">Cargar stock</button>
                        <div class="resultado-carga"></div>
                    </form>
                </div>
            </div>
        `;
        const seccionMantenimiento = USUARIO_SOLO_MAQUINAS_DASHBOARD ? '' : `
            <div class="card panel-animado">
                <div class="card-encabezado">
                    <h2>Historial de mantenimiento</h2>
                    <button type="button" class="btn-encabezado" id="btn-registrar-mant">+ Registrar</button>
                </div>
                <div class="card-cuerpo" id="mant-${u.id_maquina}"><p class="cargando">Cargando…</p></div>
            </div>
        `;

        cont.innerHTML = `
            <div class="equipo-resumen panel-animado">
                <div class="equipo-foto">
                    <img src="${u.rol_maquina === 1 ? 'assets/img/maquina-principal-mdm.png' : 'assets/img/maquina-esclava-mdm.png'}" alt="Equipo MDM ${u.rol_maquina === 1 ? 'principal' : 'esclavo'}">
                    <span class="equipo-tipo">${u.rol_maquina === 1 ? 'Principal' : 'Esclava'}</span>
                </div>
                <div class="info-grid">
                <div><i data-lucide="cpu" aria-hidden="true"></i><div class="etiqueta">Rol</div><div class="valor">${u.rol_maquina === 1 ? 'Maestra' : 'Esclava'}</div></div>
                <div><i data-lucide="scan-line" aria-hidden="true"></i><div class="etiqueta">Código interno</div><div class="valor mono">${escapeHtml(u.codigo_interno) || '—'}</div></div>
                <div><i data-lucide="panels-top-left" aria-hidden="true"></i><div class="etiqueta">Carriles</div><div class="valor">${u.numero_carriles ?? '—'}</div></div>
                ${datoUltimaCargaStock}
                <div><i data-lucide="wifi" aria-hidden="true"></i><div class="etiqueta">Conexión</div><div class="valor">${estadoConexion(u)}</div></div>
                <div><i data-lucide="heart-pulse" aria-hidden="true"></i><div class="etiqueta">Último latido</div><div class="valor">${escapeHtml(ultimaConexion(u))}</div></div>
                <div><i data-lucide="radio-tower" aria-hidden="true"></i><div class="etiqueta">Red</div><div class="valor">${escapeHtml(u.tipo_conexion) || '—'}</div></div>
                <div><i data-lucide="smartphone" aria-hidden="true"></i><div class="etiqueta">Versión de app</div><div class="valor mono">${escapeHtml(u.version_app) || '—'}</div></div>
                </div>
            </div>

            <div class="card panel-animado">
                <div class="card-encabezado"><h2>Estado de los carriles</h2></div>
                <div class="card-cuerpo" id="grafica-${u.id_maquina}"><p class="cargando">Cargando…</p></div>
            </div>

            <div class="card panel-animado">
                <div class="card-encabezado">
                    <h2>Seguimiento de surtidos</h2>
                    <button type="button" class="btn-encabezado" id="btn-refrescar-surtidos-${u.id_maquina}">Actualizar</button>
                </div>
                <div class="card-cuerpo" id="surtidos-${u.id_maquina}"><p class="cargando">Cargando…</p></div>
            </div>

            <div class="card panel-animado">
                <div class="card-encabezado">
                    <h2>Logs de la máquina</h2>
                    <button type="button" class="btn-encabezado" id="btn-refrescar-logs-${u.id_maquina}">Actualizar</button>
                </div>
                <div class="card-cuerpo lista-logs" id="logs-${u.id_maquina}"><p class="cargando">Cargando…</p></div>
            </div>

            ${seccionCargaStock}

            <div class="card panel-animado">
                <div class="card-encabezado"><h2>Stock actual por carril</h2></div>
                <div class="buscador-carriles">
                    <input type="text" id="buscar-carril-${u.id_maquina}" placeholder="Buscar por medicamento, código de barras o lote…">
                    <select id="filtro-carril-${u.id_maquina}">
                        <option value="">Todas las categorías</option>
                        <option value="vencidos">Vencidos</option>
                        <option value="por_vencer">Por vencer (30d)</option>
                        <option value="vacios">Vacíos</option>
                        <option value="ok">OK</option>
                    </select>
                    <span class="contador-mini" id="contador-carril-${u.id_maquina}"></span>
                </div>
                <div class="card-cuerpo" id="carriles-${u.id_maquina}"><p class="cargando">Cargando…</p></div>
            </div>

            ${seccionMantenimiento}
        `;

        if (window.mlRenderIcons) window.mlRenderIcons();

        cont.querySelector('.form-stock')?.addEventListener('submit', manejarCargaStock);

        const inputBuscar = document.getElementById(`buscar-carril-${u.id_maquina}`);
        const selectFiltro = document.getElementById(`filtro-carril-${u.id_maquina}`);
        let debounceBusqueda = null;
        inputBuscar.addEventListener('input', () => {
            clearTimeout(debounceBusqueda);
            debounceBusqueda = setTimeout(() => {
                filtroCarriles.texto = inputBuscar.value.trim().toLowerCase();
                renderTablaCarriles(u.id_maquina);
            }, 250);
        });
        selectFiltro.addEventListener('change', () => {
            filtroCarriles.categoria = selectFiltro.value;
            renderTablaCarriles(u.id_maquina);
        });

        document.getElementById('btn-registrar-mant')?.addEventListener('click', () => abrirModalMantenimiento(u.id_maquina));
        document.getElementById(`btn-refrescar-surtidos-${u.id_maquina}`)?.addEventListener('click', () => cargarSurtidos(u.id_maquina));
        document.getElementById(`btn-refrescar-logs-${u.id_maquina}`)?.addEventListener('click', () => cargarLogs(u.id_maquina));

        cargarCarrilesYGrafica(u.id_maquina);
        cargarSurtidos(u.id_maquina);
        cargarLogs(u.id_maquina);
        refrescoSurtidos = setInterval(() => {
            if (!document.hidden && pestanaActiva === u.id_maquina) {
                cargarSurtidos(u.id_maquina, true);
                cargarLogs(u.id_maquina, true);
            }
        }, 30000);
        if (!USUARIO_SOLO_MAQUINAS_DASHBOARD) {
            cargarMantenimientos(u.id_maquina);
        }
    }

    function renderResumenUnidad() {
        const cont = document.getElementById('panel-unidad');
        if (refrescoSurtidos) clearInterval(refrescoSurtidos);
        cont.innerHTML = `
            <div class="resumen-inicio panel-animado">
                <div class="resumen-inicio__hero">
                    <div>
                        <h2>Resumen operativo de la unidad</h2>
                        <p>Recetas, dispensaciones, incidencias e inventario de la máquina principal y sus esclavas.</p>
                    </div>
                    <button type="button" class="btn-encabezado" id="btn-actualizar-resumen">Actualizar información</button>
                </div>
                <div id="resumen-unidad-contenido"><p class="cargando">Preparando el resumen de la unidad…</p></div>
            </div>
        `;
        document.getElementById('btn-actualizar-resumen')?.addEventListener('click', () => cargarResumenUnidad());
        cargarResumenUnidad();
        refrescoSurtidos = setInterval(() => {
            if (!document.hidden && pestanaActiva === 'resumen') cargarResumenUnidad(true);
        }, 30000);
    }

    async function cargarResumenUnidad(silencioso = false) {
        const cont = document.getElementById('resumen-unidad-contenido');
        if (!cont) return;
        if (!silencioso) cont.innerHTML = '<p class="cargando">Consultando recetas, carriles y eventos…</p>';

        const idsUnidad = unidades.map(u => u.id_maquina).join(',');
        const [surtidosUnidad, resultados] = await Promise.all([
            obtenerJSON(`api/maquina_surtidos.php?ids_maquina=${encodeURIComponent(idsUnidad)}`).then(x => x.data || {}).catch(() => null),
            Promise.all(unidades.map(async u => {
                const [surtidos, carriles] = await Promise.all([
                    obtenerJSON(`api/maquina_surtidos.php?id_maquina=${u.id_maquina}`).then(x => x.data || {}).catch(() => null),
                    obtenerJSON(`api/detalle_maquina.php?id_maquina=${u.id_maquina}`).then(x => x.data || []).catch(() => null),
                ]);
                return { unidad: u, surtidos, carriles };
            }))
        ]);
        if (document.getElementById('resumen-unidad-contenido') !== cont) return;

        const resumen = {
            recetas: 0, entregadas: 0, solicitadas: 0, pendientes: 0, errores: 0,
            stock: 0, capacidad: 0, vacios: 0, enProceso: 0, parciales: 0,
            recetasPendientes: 0, fallidas: 0
        };
        const resumenUnidad = surtidosUnidad?.resumen || {};
        const recetas = [...(surtidosUnidad?.recetas || [])];
        resumen.recetas = Number(resumenUnidad.total_recetas || 0);
        resumen.entregadas = Number(resumenUnidad.piezas_entregadas || 0);
        resumen.solicitadas = Number(resumenUnidad.piezas_solicitadas || 0);
        resumen.enProceso = Number(resumenUnidad.en_proceso || 0);
        resumen.parciales = Number(resumenUnidad.parciales || 0);
        resumen.recetasPendientes = Number(resumenUnidad.pendientes || 0);
        resumen.fallidas = Number(resumenUnidad.fallidas || 0);
        resumen.errores = (surtidosUnidad?.errores || []).length;
        resultados.forEach(x => {
            (x.carriles || []).forEach(c => {
                resumen.stock += Number(c.cantidad_actual || 0);
                resumen.capacidad += Number(c.capacidad_maxima || 0);
                if (Number(c.cantidad_actual || 0) <= 0) resumen.vacios++;
            });
        });
        resumen.pendientes = Math.max(0, resumen.solicitadas - resumen.entregadas);
        recetas.sort((a, b) => String(b.fecha_creacion || '').localeCompare(String(a.fecha_creacion || '')));
        const enLinea = unidades.filter(u => u.estado_conexion === 'online').length;
        const ocupacion = resumen.capacidad > 0 ? Math.round((resumen.stock / resumen.capacidad) * 100) : 0;
        const completas = Math.max(0, resumen.recetas - resumen.enProceso - resumen.parciales - resumen.recetasPendientes - resumen.fallidas);
        const porcentajeEstatus = valor => resumen.recetas > 0 ? (valor / resumen.recetas) * 100 : 0;

        const claveFecha = fecha => [
            fecha.getFullYear(),
            String(fecha.getMonth() + 1).padStart(2, '0'),
            String(fecha.getDate()).padStart(2, '0')
        ].join('-');
        const actividad = Array.from({ length: 7 }, (_, indice) => {
            const fecha = new Date();
            fecha.setHours(0, 0, 0, 0);
            fecha.setDate(fecha.getDate() - (6 - indice));
            return {
                clave: claveFecha(fecha),
                etiqueta: fecha.toLocaleDateString('es-MX', { weekday: 'short' }).replace('.', ''),
                cantidad: 0
            };
        });
        const actividadPorFecha = Object.fromEntries(actividad.map(dia => [dia.clave, dia]));
        recetas.forEach(receta => {
            if (!receta.fecha_creacion) return;
            const fecha = new Date(String(receta.fecha_creacion).replace(' ', 'T'));
            if (!Number.isNaN(fecha.getTime()) && actividadPorFecha[claveFecha(fecha)]) {
                actividadPorFecha[claveFecha(fecha)].cantidad++;
            }
        });
        const actividadMaxima = Math.max(1, ...actividad.map(dia => dia.cantidad));
        const htmlActividad = actividad.map(dia => `
            <div class="actividad-dia" title="${dia.cantidad} receta(s) el ${dia.clave}">
                <b>${dia.cantidad}</b>
                <span class="actividad-dia__pista"><i class="actividad-dia__barra" style="height:${Math.max(4, Math.round((dia.cantidad / actividadMaxima) * 100))}%"></i></span>
                <small>${escapeHtml(dia.etiqueta)}</small>
            </div>
        `).join('');

        const htmlMaquinas = resultados.map(x => {
            const r = x.surtidos?.resumen || {};
            const stock = (x.carriles || []).reduce((n, c) => n + Number(c.cantidad_actual || 0), 0);
            const capacidad = (x.carriles || []).reduce((n, c) => n + Number(c.capacidad_maxima || 0), 0);
            return `
                <button type="button" class="resumen-maquina" data-maquina="${x.unidad.id_maquina}">
                    <div class="resumen-maquina__top"><strong class="mono">${escapeHtml(x.unidad.numero_serie)}</strong>${estadoConexion(x.unidad)}</div>
                    <div class="resumen-maquina__datos">
                        <div><span>Recetas</span><b>${Number(r.total_recetas || 0)}</b></div>
                        <div><span>Piezas</span><b>${Number(r.piezas_entregadas || 0)}</b></div>
                        <div><span>Inventario</span><b>${stock}/${capacidad}</b></div>
                    </div>
                </button>
            `;
        }).join('');

        const htmlRecetas = recetas.slice(0, 8).map(x => `
            <article class="resumen-receta">
                <div class="resumen-receta__top">
                    <div><strong>${escapeHtml(x.folio)}</strong><p>${escapeHtml(x.nombre_paciente || 'Paciente no registrado')} · Unidad completa<br>${fechaSurtido(x.fecha_creacion)} · ${Number(x.cantidad_entregada)}/${Number(x.cantidad_solicitada)} piezas</p></div>
                    <span class="estado-surtido e${Number(x.id_estatus)}">${escapeHtml(x.estatus_nombre)}</span>
                </div>
                <div class="receta-avance__pista"><i class="receta-avance__barra" style="width:${Math.max(0, Math.min(100, Number(x.porcentaje) || 0))}%"></i></div>
            </article>
        `).join('') || '<p class="vacio">Todavía no hay recetas registradas para esta unidad.</p>';

        cont.innerHTML = `
            <div class="resumen-kpis">
                <div class="resumen-kpi"><span>Recetas registradas</span><b>${resumen.recetas}</b><small>En toda la unidad</small></div>
                <div class="resumen-kpi"><span>Piezas surtidas</span><b>${resumen.entregadas}</b><small>De ${resumen.solicitadas} solicitadas</small></div>
                <div class="resumen-kpi" style="--kpi-color:var(--ambar)"><span>Piezas pendientes</span><b>${resumen.pendientes}</b><small>Requieren completar entrega</small></div>
                <div class="resumen-kpi" style="--kpi-color:var(--critico)"><span>Errores recientes</span><b>${resumen.errores}</b><small>En los últimos eventos consultados</small></div>
                <div class="resumen-kpi"><span>Máquinas en línea</span><b>${enLinea}/${unidades.length}</b><small>Principal y esclavas</small></div>
                <div class="resumen-kpi"><span>Inventario físico</span><b>${resumen.stock}</b><small>${ocupacion}% de ocupación</small></div>
                <div class="resumen-kpi" style="--kpi-color:var(--ambar)"><span>Carriles vacíos</span><b>${resumen.vacios}</b><small>En toda la unidad</small></div>
                <div class="resumen-kpi"><span>Capacidad total</span><b>${resumen.capacidad}</b><small>Piezas configuradas</small></div>
            </div>
            <div class="resumen-graficas">
                <section class="resumen-grafica">
                    <div class="resumen-grafica__head"><div><h3>Ocupación de inventario</h3><p>Existencia contra capacidad configurada</p></div></div>
                    <div class="ocupacion-grafica">
                        <div class="ocupacion-donut" style="--porcentaje:${Math.max(0, Math.min(100, ocupacion))}"><div class="ocupacion-donut__valor">${ocupacion}%<small>ocupado</small></div></div>
                        <div class="ocupacion-leyenda"><b>${resumen.stock}</b> piezas<br>de ${resumen.capacidad} espacios<br>${resumen.vacios} carriles vacíos</div>
                    </div>
                </section>
                <section class="resumen-grafica">
                    <div class="resumen-grafica__head"><div><h3>Estado de las recetas</h3><p>Distribución acumulada de la unidad</p></div><span class="contador-mini">${resumen.recetas} total</span></div>
                    <div class="estatus-barra" aria-label="Distribución de estatus de recetas">
                        <span class="completas" style="width:${porcentajeEstatus(completas)}%" title="Completadas: ${completas}"></span>
                        <span class="proceso" style="width:${porcentajeEstatus(resumen.enProceso)}%" title="En proceso: ${resumen.enProceso}"></span>
                        <span class="parciales" style="width:${porcentajeEstatus(resumen.parciales)}%" title="Parciales: ${resumen.parciales}"></span>
                        <span class="pendientes" style="width:${porcentajeEstatus(resumen.recetasPendientes)}%" title="Pendientes: ${resumen.recetasPendientes}"></span>
                        <span class="fallidas" style="width:${porcentajeEstatus(resumen.fallidas)}%" title="Fallidas: ${resumen.fallidas}"></span>
                    </div>
                    <div class="estatus-leyenda">
                        <div style="--color:var(--petroleo)"><i></i><span>Completadas</span><b>${completas}</b></div>
                        <div style="--color:#4C8FD9"><i></i><span>En proceso</span><b>${resumen.enProceso}</b></div>
                        <div style="--color:var(--ambar)"><i></i><span>Parciales</span><b>${resumen.parciales}</b></div>
                        <div style="--color:#8899A6"><i></i><span>Pendientes</span><b>${resumen.recetasPendientes}</b></div>
                        <div style="--color:var(--critico)"><i></i><span>Fallidas</span><b>${resumen.fallidas}</b></div>
                    </div>
                </section>
                <section class="resumen-grafica">
                    <div class="resumen-grafica__head"><div><h3>Actividad reciente</h3><p>Recetas registradas durante los últimos 7 días</p></div></div>
                    <div class="actividad-barras">${htmlActividad}</div>
                </section>
            </div>
            <div class="resumen-columnas" style="margin-top:14px">
                <section class="resumen-panel">
                    <div class="resumen-panel__head"><h3>Máquinas de la unidad</h3><span class="contador-mini">Selecciona una para ver su detalle</span></div>
                    <div class="resumen-maquinas">${htmlMaquinas}</div>
                </section>
                <section class="resumen-panel">
                    <div class="resumen-panel__head"><h3>Recetas recientes</h3><span class="contador-mini">Últimas ${Math.min(8, recetas.length)}</span></div>
                    <div class="resumen-recetas">${htmlRecetas}</div>
                </section>
            </div>
        `;
        cont.querySelectorAll('[data-maquina]').forEach(btn => btn.addEventListener('click', () => cambiarUnidad(Number(btn.dataset.maquina))));
    }

    function fechaSurtido(valor) {
        if (!valor) return 'Sin fecha';
        const fecha = new Date(String(valor).replace(' ', 'T'));
        return Number.isNaN(fecha.getTime()) ? String(valor) : fecha.toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    }

    async function cargarLogs(idMaquina, silencioso = false) {
        const cont = document.getElementById(`logs-${idMaquina}`);
        if (!cont) return;
        if (!silencioso) cont.innerHTML = '<p class="cargando">Consultando los últimos 50 logs…</p>';
        try {
            const json = await obtenerJSON(`api/maquina_logs.php?id_maquina=${idMaquina}`);
            const logs = Array.isArray(json.data) ? json.data : [];
            if (!logs.length) {
                cont.innerHTML = '<p class="vacio">La app todavía no ha enviado logs para esta máquina.</p>';
                return;
            }

            cont.innerHTML = logs.map(log => {
                const contexto = log.contexto === null || log.contexto === undefined
                    ? ''
                    : `<pre class="log-contexto">${escapeHtml(JSON.stringify(log.contexto, null, 2))}</pre>`;
                return `
                    <article class="log-maquina">
                        <span class="log-nivel ${escapeHtml(log.nivel)}">${escapeHtml(log.nivel)}</span>
                        <div class="log-contenido">
                            <b>${escapeHtml(log.categoria || 'Aplicación')}</b>
                            <p>${escapeHtml(log.mensaje)}</p>
                            ${contexto}
                        </div>
                        <time class="log-fecha">${fechaSurtido(log.fecha_dispositivo || log.fecha_recepcion)}</time>
                    </article>`;
            }).join('');
        } catch (e) {
            cont.innerHTML = `<p class="vacio">No fue posible cargar los logs: ${escapeHtml(e.message)}</p>`;
        }
    }

    function renderSurtidos(data) {
        const r = data.resumen || {};
        const recetas = data.recetas || [];
        const movimientos = data.movimientos || [];
        const errores = data.errores || [];

        const htmlRecetas = recetas.length ? recetas.map(x => `
            <article class="receta-avance">
                <div class="receta-avance__top">
                    <div><strong>${escapeHtml(x.folio)}</strong><div class="receta-avance__meta">${escapeHtml(x.nombre_paciente || 'Paciente no registrado')} · ${fechaSurtido(x.fecha_creacion)} · ${escapeHtml(x.origen || 'administrador')} · ${Number(x.cantidad_entregada)}/${Number(x.cantidad_solicitada)} piezas</div></div>
                    <span class="estado-surtido e${Number(x.id_estatus)}">${escapeHtml(x.estatus_nombre)}</span>
                </div>
                <div class="receta-avance__pista"><i class="receta-avance__barra" style="width:${Math.max(0, Math.min(100, Number(x.porcentaje) || 0))}%"></i></div>
                <div class="receta-avance__items">${(x.items || []).map(it => {
                    const entregada = Number(it.cantidad_entregada) || 0;
                    const solicitada = Number(it.cantidad_solicitada) || 0;
                    const estado = entregada >= solicitada && solicitada > 0 ? 'Entregado' : (entregada > 0 ? 'Parcial' : 'Pendiente');
                    return `<span>C${Number(it.numero_carril)} · ${escapeHtml(it.producto_nombre || it.codigo_barras || 'Producto')} · ${entregada}/${solicitada} · ${estado}</span>`;
                }).join('')}</div>
            </article>`).join('') : '<p class="vacio">Esta máquina aún no tiene recetas registradas.</p>';

        const eventos = [
            ...movimientos.map(x => ({ tipo: 'salida', fecha: x.fecha_movimiento, titulo: `${Number(x.cantidad)} pieza(s) descontada(s)`, detalle: `Carril ${Number(x.numero_carril)} · ${x.producto_nombre || x.codigo_barras || 'Producto'} · ${x.numero_lote ? 'Lote ' + x.numero_lote + ' · ' : ''}${x.observaciones || x.tipo_movimiento || ''}` })),
            ...errores.map(x => ({ tipo: 'error', fecha: x.fecha_creacion, titulo: x.codigo_error || 'Error de surtido', detalle: `${x.folio ? 'Receta ' + x.folio + ' · ' : ''}${x.numero_carril ? 'Carril ' + x.numero_carril + ' · ' : ''}${x.mensaje || 'Sin detalle'}` })),
        ].sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || ''))).slice(0, 50);

        const htmlEventos = eventos.length ? eventos.map(x => `
            <article class="evento-surtido ${x.tipo === 'error' ? 'error' : ''}">
                <span class="evento-surtido__icono">${x.tipo === 'error' ? '!' : '↓'}</span>
                <div><b>${escapeHtml(x.titulo)}</b><p>${escapeHtml(x.detalle)}<br>${fechaSurtido(x.fecha)}</p></div>
            </article>`).join('') : '<p class="vacio">Sin descuentos ni errores reportados.</p>';

        return `
            <div class="surtido-kpis">
                <div class="surtido-kpi"><span>En proceso</span><b>${Number(r.en_proceso || 0)}</b></div>
                <div class="surtido-kpi"><span>Parciales</span><b>${Number(r.parciales || 0)}</b></div>
                <div class="surtido-kpi"><span>Piezas descontadas</span><b>${Number(r.piezas_entregadas || 0)}</b></div>
                <div class="surtido-kpi"><span>Piezas pendientes</span><b>${Math.max(0, Number(r.piezas_solicitadas || 0) - Number(r.piezas_entregadas || 0))}</b></div>
            </div>
            <div class="surtido-grid">
                <section class="surtido-bloque"><div class="surtido-bloque__head"><h3>Avance por receta</h3><span class="contador-mini">Últimas ${recetas.length}</span></div><div class="surtido-lista">${htmlRecetas}</div></section>
                <section class="surtido-bloque"><div class="surtido-bloque__head"><h3>Movimientos y errores</h3><span class="contador-mini">${eventos.length} eventos</span></div><div class="surtido-lista">${htmlEventos}</div></section>
            </div>`;
    }

    async function cargarSurtidos(idMaquina, silencioso = false) {
        const cont = document.getElementById(`surtidos-${idMaquina}`);
        if (!cont) return;
        if (!silencioso) cont.innerHTML = '<p class="cargando">Cargando seguimiento…</p>';
        try {
            const json = await obtenerJSON(`api/maquina_surtidos.php?id_maquina=${idMaquina}`);
            if (document.getElementById(`surtidos-${idMaquina}`) !== cont) return;
            cont.innerHTML = renderSurtidos(json.data || {});
        } catch (e) {
            cont.innerHTML = `<p class="vacio">No se pudo cargar el seguimiento: ${escapeHtml(e.message || 'error de conexión')}.</p>`;
        }
    }

    // ------------------------------------------------------------------
    // Carriles: carga, gráfica, listas rápidas y tabla filtrable
    // ------------------------------------------------------------------
    function categoriaDeFila(f) {
        if (!f.cantidad_actual || f.cantidad_actual <= 0) return 'vacios';
        const d = diasParaCaducar(f.fecha_caducidad);
        if (d === null) return 'ok';
        if (d < 0) return 'vencidos';
        if (d <= 30) return 'por_vencer';
        return 'ok';
    }

    async function cargarCarrilesYGrafica(idMaquina) {
        const contCarriles = document.getElementById(`carriles-${idMaquina}`);
        const contGrafica = document.getElementById(`grafica-${idMaquina}`);
        if (!contCarriles || !contGrafica) return;

        try {
            const json = await obtenerJSON(`api/detalle_maquina.php?id_maquina=${idMaquina}`);
            filasCarrilesCache[idMaquina] = json.data;

            if (json.data.length === 0) {
                contCarriles.innerHTML = '<p class="vacio">Esta máquina no tiene carriles configurados.</p>';
                contGrafica.innerHTML = '<p class="vacio">Sin carriles para graficar.</p>';
                return;
            }

            renderGrafica(contGrafica, json.data, idMaquina);
            renderTablaCarriles(idMaquina);
        } catch (e) {
            contCarriles.innerHTML = '<p class="vacio">No se pudo conectar con el servidor.</p>';
            contGrafica.innerHTML = '<p class="vacio">No se pudo conectar con el servidor.</p>';
        }
    }

    function renderTablaCarriles(idMaquina) {
        const contCarriles = document.getElementById(`carriles-${idMaquina}`);
        const contador = document.getElementById(`contador-carril-${idMaquina}`);
        if (!contCarriles) return;

        let filas = filasCarrilesCache[idMaquina] || [];

        if (filtroCarriles.categoria) {
            filas = filas.filter(f => categoriaDeFila(f) === filtroCarriles.categoria);
        }
        if (filtroCarriles.texto) {
            const t = filtroCarriles.texto;
            filas = filas.filter(f =>
                (f.nombre || '').toLowerCase().includes(t) ||
                (f.codigo_barras || '').toLowerCase().includes(t) ||
                (f.numero_lote || '').toLowerCase().includes(t)
            );
        }

        if (contador) contador.textContent = `${filas.length} carril${filas.length === 1 ? '' : 'es'}`;

        if (filas.length === 0) {
            contCarriles.innerHTML = '<p class="vacio">No hay carriles que coincidan con la búsqueda.</p>';
            return;
        }

        contCarriles.innerHTML = `<table>
            <thead><tr><th>Carril</th><th>Producto</th><th>Código</th><th>Lote</th><th>Caduca</th>${USUARIO_SOLO_MAQUINAS_DASHBOARD ? '' : '<th>Cantidad</th>'}</tr></thead>
            <tbody>${filas.map(f => {
                const cat = categoriaDeFila(f);
                const claseFila = cat === 'vencidos' ? 'fila-vencida' : (cat === 'por_vencer' ? 'fila-por-vencer' : '');
                return `<tr class="${claseFila}">
                    <td>${f.numero_carril}</td>
                    <td>${escapeHtml(f.nombre) || '—'}</td>
                    <td class="mono">${escapeHtml(f.codigo_barras) || '—'}</td>
                    <td class="mono">${escapeHtml(f.numero_lote) || '—'}</td>
                    <td class="mono">${f.fecha_caducidad ?? '—'}</td>
                    ${USUARIO_SOLO_MAQUINAS_DASHBOARD ? '' : `<td>${f.cantidad_actual ?? 0}</td>`}
                </tr>`;
            }).join('')}</tbody>
        </table>`;
    }

    function columnaAlerta(titulo, colorVar, filas, idMaquina, categoria) {
        const LIMITE = 6;
        const items = filas.slice(0, LIMITE).map(f => {
            const d = diasParaCaducar(f.fecha_caducidad);
            const etiquetaDias = d === null ? '—' : (d < 0 ? `venció hace ${Math.abs(d)}d` : `en ${d}d`);
            return `<li><span class="nombre">${escapeHtml(f.nombre) || 'Sin nombre'} <span class="mono" style="color:var(--texto-tenue);">· C${f.numero_carril}</span></span><span class="dias">${etiquetaDias}</span></li>`;
        }).join('');

        const cuerpo = filas.length
            ? `<ul>${items}</ul>${filas.length > LIMITE ? `<div class="ver-mas" data-cat="${categoria}">Ver los ${filas.length} →</div>` : ''}`
            : `<div class="vacio-mini">Nada en esta categoría. Todo en orden. ✓</div>`;

        return `
            <div class="alerta-col">
                <div class="titulo" style="color:${colorVar};"><span class="punto" style="background:${colorVar}"></span>${titulo} (${filas.length})</div>
                ${cuerpo}
            </div>
        `;
    }

    function renderGrafica(cont, filas, idMaquina) {
        let vacios = 0, vencidos = 0, porVencer = 0, ok = 0;
        const filasVencidas = [], filasPorVencer = [];
        for (const f of filas) {
            const cat = categoriaDeFila(f);
            if (cat === 'vacios') { vacios++; continue; }
            if (cat === 'vencidos') { vencidos++; filasVencidas.push(f); continue; }
            if (cat === 'por_vencer') { porVencer++; filasPorVencer.push(f); continue; }
            ok++;
        }
        // Ordenamos por urgencia: más vencido / más próximo primero.
        filasVencidas.sort((a, b) => diasParaCaducar(a.fecha_caducidad) - diasParaCaducar(b.fecha_caducidad));
        filasPorVencer.sort((a, b) => diasParaCaducar(a.fecha_caducidad) - diasParaCaducar(b.fecha_caducidad));

        const totalCarriles = filas.length;
        const segmentos = [
            { etiqueta: 'Vencidos', valor: vencidos, color: 'var(--critico)', clave: 'vencidos' },
            { etiqueta: 'Por vencer (30d)', valor: porVencer, color: 'var(--ambar)', clave: 'por_vencer' },
            { etiqueta: 'Vacíos', valor: vacios, color: 'var(--texto-tenue)', clave: 'vacios' },
            { etiqueta: 'OK', valor: ok, color: 'var(--petroleo)', clave: 'ok' },
        ];

        const carrilesConStock = [...filas]
            .map(f => ({ carril: f.numero_carril, cantidad: Math.max(0, Number(f.cantidad_actual) || 0) }))
            .sort((a, b) => b.cantidad - a.cantidad)
            .slice(0, 10);
        const maxCarril = Math.max(1, ...carrilesConStock.map(f => f.cantidad));

        const stockPorMedicamento = new Map();
        filas.forEach(f => {
            const nombre = String(f.nombre || 'Sin medicamento');
            stockPorMedicamento.set(nombre, (stockPorMedicamento.get(nombre) || 0) + Math.max(0, Number(f.cantidad_actual) || 0));
        });
        const medicamentosTop = [...stockPorMedicamento.entries()]
            .map(([nombre, cantidad]) => ({ nombre, cantidad }))
            .sort((a, b) => b.cantidad - a.cantidad)
            .slice(0, 5);
        const maxMedicamento = Math.max(1, ...medicamentosTop.map(m => m.cantidad));

        cont.innerHTML = `
            <div class="resumen-carriles">
                <div class="stats-carriles">
                    ${segmentos.map(s => `
                        <button type="button" class="stat-carril stat-clic" data-cat="${s.clave}" style="--stat-color:${s.color}">
                            <div class="lbl"><span class="punto"></span>${s.etiqueta}</div>
                            <div class="num">${s.valor}</div>
                        </button>
                    `).join('')}
                </div>

                <div class="fila-detalle-carriles">
                    <div class="donut-envoltura">
                        <div class="donut" id="donut-carriles">
                            <div class="centro"><div class="n">${totalCarriles}</div><div class="l">carriles</div></div>
                        </div>
                    </div>

                    <div class="panel-alertas">
                        ${columnaAlerta('Vencidos', 'var(--critico)', filasVencidas, idMaquina, 'vencidos')}
                        ${columnaAlerta('Por vencer (30d)', 'var(--ambar)', filasPorVencer, idMaquina, 'por_vencer')}
                    </div>
                </div>

                <div class="analitica-inventario">
                    <section class="grafica-inventario">
                        <div class="grafica-inventario__head"><h3>Existencias por carril</h3><span>10 con mayor carga</span></div>
                        <div class="barras-existencia">
                            ${carrilesConStock.map((f, indice) => `
                                <div class="barra-existencia" title="Carril ${escapeHtml(String(f.carril))}: ${f.cantidad} piezas">
                                    <div class="barra-existencia__pista"><span class="barra-existencia__valor" style="height:${Math.max(3, (f.cantidad / maxCarril) * 100)}%;animation-delay:${indice * 45}ms"></span></div>
                                    <span class="barra-existencia__label">C${escapeHtml(String(f.carril))}</span>
                                </div>
                            `).join('')}
                        </div>
                    </section>
                    <section class="grafica-inventario">
                        <div class="grafica-inventario__head"><h3>Concentracion de inventario</h3><span>Por medicamento</span></div>
                        <div class="ranking-stock">
                            ${medicamentosTop.map(m => `
                                <div class="ranking-stock__fila">
                                    <span class="ranking-stock__nombre" title="${escapeHtml(m.nombre)}">${escapeHtml(m.nombre)}</span>
                                    <b class="ranking-stock__cantidad">${m.cantidad} pzas.</b>
                                    <div class="ranking-stock__pista"><span class="ranking-stock__barra" style="width:${(m.cantidad / maxMedicamento) * 100}%"></span></div>
                                </div>
                            `).join('')}
                        </div>
                    </section>
                </div>
            </div>
        `;

        // Clic en un KPI filtra la tabla de abajo por esa categoría (toggle).
        function aplicarFiltroCategoria(cat) {
            filtroCarriles.categoria = filtroCarriles.categoria === cat ? '' : cat;
            const select = document.getElementById(`filtro-carril-${idMaquina}`);
            if (select) select.value = filtroCarriles.categoria;
            cont.querySelectorAll('.stat-clic').forEach(el => el.classList.toggle('activo', el.dataset.cat === filtroCarriles.categoria));
            renderTablaCarriles(idMaquina);
            document.getElementById(`carriles-${idMaquina}`).scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        cont.querySelectorAll('.stat-clic').forEach(el => {
            el.addEventListener('click', () => aplicarFiltroCategoria(el.dataset.cat));
        });
        cont.querySelectorAll('.ver-mas').forEach(el => {
            el.addEventListener('click', () => aplicarFiltroCategoria(el.dataset.cat));
        });

        // Animación: arranca el donut en 0 y lo anima al valor real en el
        // siguiente frame, para que el conic-gradient se transicione.
        const donut = document.getElementById('donut-carriles');
        donut.style.background = `conic-gradient(var(--linea) 0deg 360deg)`;

        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                let acumulado = 0;
                const partesConic = segmentos.filter(s => s.valor > 0).map(s => {
                    const inicio = (acumulado / totalCarriles) * 360;
                    acumulado += s.valor;
                    const fin = (acumulado / totalCarriles) * 360;
                    return `${s.color} ${inicio}deg ${fin}deg`;
                }).join(', ');
                donut.style.background = `conic-gradient(${partesConic || 'var(--linea) 0deg 360deg'})`;
            });
        });
    }

    // Dibuja lo que la carga hizo (o no pudo hacer) con capacidad_maxima.
    // Hasta 2026-11-04 esta pantalla no recibía nada de esto: un carril ya
    // lleno dejaba la carga en cero piezas y el único mensaje visible era
    // "Carga completada". Ahora se avisa y se puede ampliar la capacidad
    // desde aquí, igual que en admin.php, con el valor propuesto editable.
    /**
     * 2026-12-28 -- Carriles donde la suma de los lotes no coincide con el
     * total que el Excel declara en "stock MOSI". Avisa en amarillo; el resto
     * del archivo ya se cargo, esto no bloquea nada.
     */
    function renderDescuadres(data) {
        const filas = data.descuadres || [];
        if (filas.length === 0) return '';
        const cuerpo = filas.map(d => {
            const dif = Number(d.diferencia);
            const nota = d.total_inconsistente
                ? 'el archivo declara dos totales distintos para este carril'
                : (dif > 0 ? `faltan ${dif} pieza(s): seguramente falta un lote en el Excel`
                           : `sobran ${Math.abs(dif)} pieza(s) respecto al total declarado`);
            return `<tr>
                <td class="mono">${escapeHtml(String(d.ubicacion_carril))}${Number(d.cabina) === 2 ? ' (esclava)' : ''}</td>
                <td>${escapeHtml(d.nombre || '')}</td>
                <td class="mono">${escapeHtml(String(d.suma_lotes))} de ${escapeHtml(String(d.total_declarado))}</td>
                <td>${escapeHtml(nota)}</td>
            </tr>`;
        }).join('');
        return `<div class="msg-aviso">
            <strong>${filas.length} carril(es) no cuadran con el total declarado.</strong>
            Se carg&oacute; lo que trae cada lote; revisa estos renglones en el Excel.
            <table><thead><tr><th>Carril</th><th>Producto</th><th>Cargado</th><th>Qu&eacute; pasa</th></tr></thead>
            <tbody>${cuerpo}</tbody></table>
        </div>`;
    }

    /**
     * 2026-12-28 -- Piezas escritas al carril SIN respaldo en el ERP, con el
     * interruptor "sin mover el ERP". Quedan por regularizar en almacen.
     */
    function renderDeudaErp(data) {
        const filas = data.deuda_erp || [];
        if (filas.length === 0) return '';
        const piezas = filas.reduce((s, d) => s + Number(d.cantidad_sin_respaldo || 0), 0);
        const cuerpo = filas.map(d => `<tr>
            <td class="mono">${escapeHtml(String(d.numero_carril))}</td>
            <td class="mono">${escapeHtml(d.numero_lote || '')}</td>
            <td class="mono">${escapeHtml(String(d.fecha_caducidad || ''))}</td>
            <td class="mono">${escapeHtml(String(d.cantidad_sin_respaldo))}</td>
        </tr>`).join('');
        return `<div class="msg-aviso">
            <strong>${piezas} pieza(s) en ${filas.length} carril(es) se cargaron sin respaldo en el ERP.</strong>
            La m&aacute;quina ya las puede dispensar; almac&eacute;n tiene que regularizarlas.
            <table><thead><tr><th>Carril</th><th>Lote</th><th>Caduca</th><th>Sin respaldo</th></tr></thead>
            <tbody>${cuerpo}</tbody></table>
        </div>`;
    }

    function renderCapacidad(data, idMaquina) {
        let html = '';
        const ajustada = data.capacidad_ajustada || [];
        const pendiente = data.capacidad_pendiente || [];
        const llenos = data.carril_lleno || [];

        if (ajustada.length > 0) {
            html += `<p class="msg-ok">${ajustada.length} carril(es) estrenaron capacidad máxima con esta carga: `
                + ajustada.map(a => `${escapeHtml(String(a.numero_carril))}→${escapeHtml(String(a.capacidad_nueva))}`).join(', ')
                + `.</p>`;
        }

        // Todo carril lleno genera además una fila pendiente, así que solo
        // se informa aparte si por algún motivo no la hubiera.
        if (pendiente.length === 0 && llenos.length > 0) {
            html += `<p class="msg-error">${llenos.length} carril(es) ya estaban en su capacidad máxima: no se cargó nada ahí.</p>`;
        }

        if (pendiente.length === 0) return html;

        const filas = pendiente.map(p => {
            const datos = {
                id_carril: p.id_carril,
                id_producto: p.id_producto,
                numero_lote: p.numero_lote || '',
                fecha_caducidad: p.fecha_caducidad || '',
                cantidad_pendiente: p.cantidad_pendiente,
            };
            const attrs = Object.entries(datos)
                .map(([k, v]) => `data-${k.replace(/_/g, '-')}="${escapeHtml(String(v))}"`)
                .join(' ');
            return `<li ${attrs} style="padding:8px 0;border-bottom:1px solid var(--linea,#e4e9e8);">
                <div>carril <strong class="mono">${escapeHtml(String(p.numero_carril))}</strong>
                     · producto <span class="mono">${escapeHtml(String(p.id_producto))}</span>
                     · lote <span class="mono">${escapeHtml(String(p.numero_lote || '-'))}</span></div>
                <div style="margin:6px 0;">capacidad actual <span class="mono">${escapeHtml(String(p.capacidad_actual))}</span>
                     → nueva <input type="number" class="capacidad-nueva mono" style="width:90px;"
                            value="${escapeHtml(String(p.capacidad_propuesta))}"
                            min="${escapeHtml(String(p.capacidad_propuesta))}" step="1">
                     <span class="muted">(${escapeHtml(String(p.cantidad_pendiente))} pieza(s) sin cargar)</span></div>
                <div class="acciones">
                    <button type="button" class="btn-autorizar-capacidad" data-accion="descartar">Descartar</button>
                    <button type="button" class="btn-autorizar-capacidad" data-accion="autorizar">Autorizar y cargar</button>
                </div>
            </li>`;
        }).join('');

        html += `<div class="msg-error" data-id-maquina="${escapeHtml(String(idMaquina))}">
            <p><strong>${pendiente.length} carril(es) no tenían espacio para todo lo que traía el Excel.</strong>
               Autoriza para subir la capacidad máxima y cargar lo que faltó, o descarta para dejar el límite como está.
               Puedes subir el valor propuesto, no bajarlo: cargar menos de lo pendiente se rechaza del lado del servidor.</p>
            ${pendiente.length > 1 ? `<div class="acciones" style="margin:8px 0 0;">
                <button type="button" class="btn-autorizar-todo">Autorizar los ${pendiente.length} y cargar</button>
                <span class="lote-mensaje muted"></span>
            </div>` : ''}
            <ul style="list-style:none;padding:0;margin:8px 0 0;">${filas}</ul>
        </div>`;

        return html;
    }

    // "Autorizar todos" de una caja. Peticion del usuario 2026-12-04: con un
    // Excel grande resolver carril por carril no es practico. Igual que en
    // admin.php: se comprueban TODOS los montos antes de mandar nada, se pide
    // una segunda pulsacion (esto si persiste) y se manda EN SERIE, nunca con
    // Promise.all -- cada autorizacion es un traspaso real que abre su propia
    // transaccion sobre vendingm.carriles y descuenta de la sucursal de
    // origen; varias a la vez sobre la misma maquina se pelean por las mismas
    // filas y el mismo stock podria descontarse dos veces.
    const loteConfirmando = new WeakSet();
    let loteEnMarcha = false;

    document.addEventListener('click', async (ev) => {
        const btnTodo = ev.target.closest('.resultado-carga .btn-autorizar-todo');
        if (!btnTodo) return;
        if (loteEnMarcha) return;
        const caja = btnTodo.closest('[data-id-maquina]');
        if (!caja) return;
        const nota = caja.querySelector('.lote-mensaje');
        const filas = Array.from(caja.querySelectorAll('li'))
            .filter(li => !li.dataset.resuelta && li.querySelector('.btn-autorizar-capacidad'));
        if (!filas.length) return;

        // Solo se verifican montos: el servidor rechaza con 422 una capacidad
        // por debajo de lo pendiente, y en un lote eso serian N fallos a
        // mitad de camino con parte de los carriles ya ampliados.
        const malas = [];
        filas.forEach(li => {
            const input = li.querySelector('.capacidad-nueva');
            if (!input) return;
            li.querySelector('.lote-invalido')?.remove();
            const valor = Number(input.value);
            const minimo = Number(input.min);
            if (!Number.isInteger(valor) || valor < minimo) {
                malas.push(li);
                li.insertAdjacentHTML('beforeend',
                    `<div class="msg-error lote-invalido">Capacidad inválida: tiene que ser un entero de ${escapeHtml(String(minimo))} o más (es lo pendiente de cargar).</div>`);
            }
        });
        if (malas.length) {
            loteConfirmando.delete(btnTodo);
            btnTodo.textContent = `Autorizar los ${filas.length} y cargar`;
            if (nota) nota.textContent = `Corrige ${malas.length} capacidad(es) marcada(s) antes de autorizar en bloque.`;
            malas[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            return;
        }

        const piezas = filas.reduce((suma, li) => suma + (parseInt(li.dataset.cantidadPendiente, 10) || 0), 0);
        if (!loteConfirmando.has(btnTodo)) {
            loteConfirmando.add(btnTodo);
            btnTodo.textContent = `Confirmar: ampliar ${filas.length} y cargar ${piezas} pieza(s)`;
            if (nota) nota.textContent = 'Esto mueve existencia de verdad en cada carril. Pulsa otra vez para confirmar.';
            return;
        }
        loteConfirmando.delete(btnTodo);

        loteEnMarcha = true;
        btnTodo.disabled = true;
        caja.querySelectorAll('li button, li .capacidad-nueva').forEach(el => el.disabled = true);

        let hechos = 0;
        let fallos = 0;
        let seguidos = 0;
        let sinIntentar = 0;
        for (let i = 0; i < filas.length; i++) {
            const li = filas[i];
            const d = li.dataset;
            const input = li.querySelector('.capacidad-nueva');
            if (nota) nota.textContent = `Autorizando y cargando ${i + 1} de ${filas.length}…`;
            li.scrollIntoView({ block: 'nearest' });
            try {
                const res = await fetch('api/autorizar_capacidad_carril.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id_carril: d.idCarril,
                        accion: 'autorizar',
                        id_producto: d.idProducto,
                        numero_lote: d.numeroLote,
                        fecha_caducidad: d.fechaCaducidad,
                        cantidad_pendiente: d.cantidadPendiente,
                        capacidad_propuesta: input ? input.value : null,
                    }),
                });
                const json = await res.json();
                if (!json.ok) throw new Error(json.error || 'No se pudo procesar.');
                // Marca la fila como resuelta para que ni el boton por fila ni
                // otro lote la vuelvan a mandar: repetirla mete un segundo
                // traspaso real sobre el mismo carril.
                li.dataset.resuelta = 'autorizar';
                li.insertAdjacentHTML('beforeend', '<div class="msg-ok">Autorizado y cargado ✓</div>');
                hechos += 1;
                seguidos = 0;
            } catch (e) {
                fallos += 1;
                seguidos += 1;
                li.insertAdjacentHTML('beforeend',
                    `<div class="msg-error">${escapeHtml(e.message || 'No se pudo autorizar.')}</div>`);
                // Tres fallos seguidos no son tres carriles con mala suerte:
                // es la sesion caida, un 403 de maquina o la sucursal sin
                // existencia. Seguir no arregla nada y entierra el motivo.
                if (seguidos >= 3) {
                    sinIntentar = filas.length - i - 1;
                    break;
                }
            }
        }

        loteEnMarcha = false;
        btnTodo.disabled = false;
        // Solo las filas sin resolver recuperan sus controles.
        caja.querySelectorAll('li').forEach(li => {
            if (li.dataset.resuelta) return;
            li.querySelectorAll('button, .capacidad-nueva').forEach(el => el.disabled = false);
        });
        const quedan = Array.from(caja.querySelectorAll('li')).filter(li => !li.dataset.resuelta).length;
        btnTodo.style.display = quedan > 1 ? '' : 'none';
        btnTodo.textContent = `Autorizar los ${quedan} y cargar`;
        if (nota) {
            nota.textContent = sinIntentar > 0
                ? `${hechos} autorizado(s). Detenido tras 3 errores seguidos: ${sinIntentar} sin intentar, revisa el motivo marcado.`
                : (fallos > 0
                    ? `${hechos} autorizado(s), ${fallos} con error: revisa las filas marcadas.`
                    : `${hechos} carril(es) autorizado(s) y cargado(s).`);
        }
        if (hechos > 0) {
            cargarCarrilesYGrafica(parseInt(caja.dataset.idMaquina, 10));
        }
    });

    // Delegado en document porque .resultado-carga se reescribe en cada carga.
    document.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('.resultado-carga .btn-autorizar-capacidad');
        if (!btn) return;
        if (loteEnMarcha) return;
        const li = btn.closest('li');
        const caja = btn.closest('[data-id-maquina]');
        const d = li ? li.dataset : {};
        const accion = btn.dataset.accion;
        const input = li ? li.querySelector('.capacidad-nueva') : null;

        li.querySelectorAll('button').forEach(b => b.disabled = true);
        try {
            const res = await fetch('api/autorizar_capacidad_carril.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id_carril: d.idCarril,
                    accion,
                    id_producto: d.idProducto,
                    numero_lote: d.numeroLote,
                    fecha_caducidad: d.fechaCaducidad,
                    cantidad_pendiente: d.cantidadPendiente,
                    capacidad_propuesta: input ? input.value : null,
                }),
            });
            const json = await res.json();
            if (!json.ok) throw new Error(json.error || 'No se pudo procesar.');
            if (input) input.disabled = true;
            // Ver el comentario del lote: una fila resuelta no se vuelve a
            // mandar, ni desde aqui ni desde "Autorizar los N".
            li.dataset.resuelta = accion;
            li.insertAdjacentHTML('beforeend',
                `<div class="msg-ok">${accion === 'autorizar' ? 'Autorizado y cargado ✓' : 'Descartado'}</div>`);
            if (accion === 'autorizar' && caja) {
                cargarCarrilesYGrafica(parseInt(caja.dataset.idMaquina, 10));
            }
        } catch (e) {
            li.querySelectorAll('button').forEach(b => b.disabled = false);
            li.insertAdjacentHTML('beforeend', `<div class="msg-error">${escapeHtml(e.message)}</div>`);
        }
    });

    async function manejarCargaStock(ev) {
        ev.preventDefault();
        const form = ev.target;
        const idMaquina = form.dataset.id;
        const archivo = form.querySelector('.archivo-excel').files[0];
        const usuario = form.querySelector('.usuario-carga').value;
        const resultadoDiv = form.querySelector('.resultado-carga');
        const boton = form.querySelector('button');
        if (!archivo) return;

        const formData = new FormData();
        formData.append('excel', archivo);
        formData.append('id_maquina', idMaquina);
        formData.append('usuario', usuario);
        const casillaErp = form.querySelector('.sin-mover-erp');
        if (casillaErp && casillaErp.checked) {
            formData.append('sin_mover_erp', '1');
        }

        boton.disabled = true;
        boton.textContent = 'Cargando…';
        resultadoDiv.innerHTML = '';

        try {
            const res = await fetch('api/subir_stock.php', { method: 'POST', body: formData });
            const json = await res.json();
            if (!json.ok) {
                resultadoDiv.innerHTML = `<p class="msg-error">Error: ${escapeHtml(json.error)}</p>`;
            } else {
                let detalle = `<p class="msg-ok">Carga completada. ${json.data.filas_leidas} filas leídas.</p>`;
                if (json.data.sin_carril.length > 0) {
                    detalle += `<p class="msg-error">${json.data.sin_carril.length} lote(s) sin carril configurado en esta máquina.</p>`;
                }
                if (json.data.sin_fecha_caducidad.length > 0) {
                    detalle += `<p class="msg-error">${json.data.sin_fecha_caducidad.length} fila(s) sin fecha de caducidad.</p>`;
                }
                if ((json.data.sin_traspaso || []).length > 0) {
                    detalle += `<p class="msg-error">${json.data.sin_traspaso.length} fila(s) sin traspaso completo desde la sucursal.</p>`;
                }
                detalle += renderDescuadres(json.data);
                detalle += renderDeudaErp(json.data);
                detalle += renderCapacidad(json.data, idMaquina);
                resultadoDiv.innerHTML = detalle;
                cargarCarrilesYGrafica(parseInt(idMaquina, 10));
            }
        } catch (e) {
            resultadoDiv.innerHTML = '<p class="msg-error">No se pudo conectar con el servidor.</p>';
        } finally {
            boton.disabled = false;
            boton.textContent = 'Cargar stock';
        }
    }

    // ------------------------------------------------------------------
    // Mantenimiento: listado + modal registrar/editar
    // ------------------------------------------------------------------
    function badgeEstatusMant(nombre) {
        const n = (nombre || '').toLowerCase();
        if (n.includes('complet') || n.includes('realiz')) return `<span class="badge badge-ok">${escapeHtml(nombre)}</span>`;
        if (n.includes('cancel')) return `<span class="badge badge-neutro">${escapeHtml(nombre)}</span>`;
        if (n.includes('proceso') || n.includes('program')) return `<span class="badge badge-warn">${escapeHtml(nombre)}</span>`;
        return `<span class="badge badge-neutro">${escapeHtml(nombre || '—')}</span>`;
    }

    async function cargarMantenimientos(idMaquina) {
        const cont = document.getElementById(`mant-${idMaquina}`);
        if (!cont) return;
        try {
            const json = await obtenerJSON(`api/mantenimientos.php?id_maquina=${idMaquina}`);
            const filas = json.data;
            if (filas.length === 0) {
                cont.innerHTML = '<p class="vacio">Sin mantenimientos registrados para esta unidad.</p>';
                return;
            }
            cont.innerHTML = `<table>
                <thead><tr><th>Programado</th><th>Realizado</th><th>Tipo</th><th>Técnico</th><th>Estatus</th><th>Descripción</th><th></th></tr></thead>
                <tbody>${filas.map(f => `<tr>
                    <td class="mono">${f.fecha_programada ?? '—'}</td>
                    <td class="mono">${f.fecha_realizado ?? '—'}</td>
                    <td>${escapeHtml(f.tipo_nombre) || `<span class="mono" style="color:var(--texto-tenue);">#${f.tipo_mantenimiento}</span>`}</td>
                    <td>${escapeHtml(f.tecnico) || '—'}</td>
                    <td>${badgeEstatusMant(f.estatus_nombre)}</td>
                    <td>${escapeHtml(f.descripcion) || '—'}</td>
                    <td><button type="button" class="btn-editar-mant" data-json='${JSON.stringify(f).replace(/'/g, "&#39;")}' style="border:1px solid var(--linea);background:var(--bg);color:var(--texto-suave);border-radius:6px;width:26px;height:26px;cursor:pointer;">✎</button></td>
                </tr>`).join('')}</tbody>
            </table>`;

            cont.querySelectorAll('.btn-editar-mant').forEach(btn => {
                btn.addEventListener('click', () => {
                    const datos = JSON.parse(btn.dataset.json);
                    abrirModalMantenimiento(idMaquina, datos);
                });
            });
        } catch (e) {
            cont.innerHTML = '<p class="vacio">No se pudo conectar con el servidor.</p>';
        }
    }

    const overlayMant = document.getElementById('overlay-mant');
    const formMant = document.getElementById('form-mant');
    const mantMensaje = document.getElementById('mant-mensaje');
    const selectEstatusMant = document.getElementById('fm-id_estatus');

    async function poblarCatalogoEstatusMant() {
        if (catalogoEstatusMant) return catalogoEstatusMant;
        try {
            const json = await obtenerJSON('api/estatus_maquina.php');
            catalogoEstatusMant = json.data;
        } catch (e) {
            catalogoEstatusMant = [];
        }
        return catalogoEstatusMant;
    }

    async function poblarCatalogoTiposMant() {
        if (catalogoTiposMant) return catalogoTiposMant;
        try {
            const json = await obtenerJSON('api/tipos_mantenimiento.php');
            catalogoTiposMant = json.data;
        } catch (e) {
            catalogoTiposMant = [];
        }
        return catalogoTiposMant;
    }

    async function abrirModalMantenimiento(idMaquina, datosExistentes) {
        formMant.reset();
        mantMensaje.textContent = '';
        mantMensaje.className = 'modal-mensaje';
        document.getElementById('fm-id_maquina').value = idMaquina;
        document.getElementById('fm-id_mantenimiento').value = '';

        const [catalogoEstatus, catalogoTipos] = await Promise.all([
            poblarCatalogoEstatusMant(),
            poblarCatalogoTiposMant(),
        ]);

        selectEstatusMant.innerHTML = catalogoEstatus.length
            ? catalogoEstatus.map(e => `<option value="${e.id_estatus}">${escapeHtml(e.nombre)}</option>`).join('')
            : '<option value="">Sin catálogo de estatus disponible</option>';

        const selectTipoMant = document.getElementById('fm-tipo_mantenimiento');
        selectTipoMant.innerHTML = catalogoTipos.length
            ? catalogoTipos.map(t => `<option value="${t.id_tipo_mantenimiento}">${escapeHtml(t.nombre)}</option>`).join('')
            : '<option value="">Sin catálogo de tipos disponible</option>';

        document.getElementById('mant-titulo').textContent = datosExistentes ? 'Editar mantenimiento' : 'Registrar mantenimiento';

        if (datosExistentes) {
            document.getElementById('fm-id_mantenimiento').value = datosExistentes.id_mantenimiento;
            document.getElementById('fm-descripcion').value = datosExistentes.descripcion || '';
            document.getElementById('fm-tecnico').value = datosExistentes.tecnico || '';
            document.getElementById('fm-fecha_programada').value = datosExistentes.fecha_programada ? String(datosExistentes.fecha_programada).substring(0, 10) : '';
            document.getElementById('fm-fecha_realizado').value = datosExistentes.fecha_realizado ? String(datosExistentes.fecha_realizado).substring(0, 10) : '';
            if (datosExistentes.id_estatus) selectEstatusMant.value = String(datosExistentes.id_estatus);
            if (datosExistentes.tipo_mantenimiento) selectTipoMant.value = String(datosExistentes.tipo_mantenimiento);
        }

        overlayMant.classList.add('abierto');
    }

    function cerrarModalMantenimiento() { overlayMant.classList.remove('abierto'); }

    document.getElementById('mant-cerrar').addEventListener('click', cerrarModalMantenimiento);
    document.getElementById('mant-cancelar').addEventListener('click', cerrarModalMantenimiento);
    overlayMant.addEventListener('click', (ev) => { if (ev.target === overlayMant) cerrarModalMantenimiento(); });

    formMant.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const btnGuardar = document.getElementById('mant-guardar');
        btnGuardar.disabled = true;
        mantMensaje.textContent = '';
        mantMensaje.className = 'modal-mensaje';

        const idMantenimiento = document.getElementById('fm-id_mantenimiento').value;
        const idMaquina = parseInt(document.getElementById('fm-id_maquina').value, 10);

        const payload = {
            id_mantenimiento: idMantenimiento ? parseInt(idMantenimiento, 10) : null,
            id_maquina: idMaquina,
            tipo_mantenimiento: parseInt(document.getElementById('fm-tipo_mantenimiento').value, 10) || null,
            descripcion: document.getElementById('fm-descripcion').value.trim(),
            tecnico: document.getElementById('fm-tecnico').value.trim(),
            id_estatus: parseInt(selectEstatusMant.value, 10) || null,
            fecha_programada: document.getElementById('fm-fecha_programada').value || null,
            fecha_realizado: document.getElementById('fm-fecha_realizado').value || null,
        };

        try {
            const res = await fetch('api/mantenimientos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!json.ok) {
                mantMensaje.textContent = json.error || 'No se pudo guardar.';
                mantMensaje.className = 'modal-mensaje error';
                return;
            }
            mantMensaje.textContent = `Mantenimiento ${json.data.accion}.`;
            mantMensaje.className = 'modal-mensaje ok';
            await cargarMantenimientos(idMaquina);
            setTimeout(cerrarModalMantenimiento, 700);
        } catch (e) {
            mantMensaje.textContent = 'No se pudo conectar con el servidor.';
            mantMensaje.className = 'modal-mensaje error';
        } finally {
            btnGuardar.disabled = false;
        }
    });
</script>
</body>
</html>
