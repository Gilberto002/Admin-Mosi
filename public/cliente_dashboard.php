<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;

Auth::requireCliente();
$usuario = Auth::user() ?? [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Centro de monitoreo | Salud Casa por Casa</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --guinda: #691c32;
            --guinda-profundo: #4f1426;
            --guinda-claro: #8f2747;
            --oro: #bc955c;
            --oro-claro: #d8bf91;
            --verde: #0b6b5d;
            --verde-claro: #e5f2ee;
            --fondo: #f4f1ec;
            --papel: #ffffff;
            --texto: #22201f;
            --suave: #625e5b;
            --linea: #ddd7cf;
            --alerta: #a56708;
            --critico: #b3263d;
            --sombra: 0 10px 30px rgba(68, 42, 38, .07);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; background: var(--fondo); color: var(--texto); font-family: Inter, Arial, sans-serif; }
        button, input, select { font: inherit; }
        button { cursor: pointer; }
        .barra-gobierno { height: 5px; background: linear-gradient(90deg, var(--guinda) 0 66%, var(--oro) 66%); }
        .cabecera {
            min-height: 88px; padding: 12px 28px; background: #fff; color: var(--texto);
            display: flex; align-items: center; justify-content: space-between; gap: 24px;
            border-bottom: 1px solid var(--linea);
        }
        .identidad { display: flex; align-items: center; min-width: 0; gap: 20px; }
        .logo-gob { height: 58px; width: 220px; object-fit: contain; object-position: left center; flex: 0 0 auto; }
        .separador-vertical { height: 42px; width: 1px; background: var(--linea); }
        .titulo-producto { min-width: 0; }
        .titulo-producto b { display: block; font-family: Montserrat, sans-serif; font-size: 15px; }
        .titulo-producto span { display: block; color: var(--suave); font-size: 11px; margin-top: 3px; }
        .marcas-salud { display: flex; align-items: center; justify-content: center; gap: 14px; margin-left: auto; height: 58px; flex: 0 0 auto; }
        .marca-institucional { height: 100%; display: flex; align-items: center; justify-content: center; padding: 4px 18px; background: #fff; border: 1px solid #ddd6ce; border-radius: 4px; box-shadow: 0 6px 18px rgba(68,42,38,.08); }
        .marca-blanca { display: block; width: auto; object-fit: contain; object-position: center; background: transparent; padding: 0; border-radius: 0; }
        .marca-institucional.casa .marca-blanca { height: 46px; max-width: 148px; }
        .marca-institucional.imss .marca-blanca { height: 42px; max-width: 174px; }
        .marca-institucional.birmex { width: 86px; padding: 6px 12px; overflow: hidden; background: #fff; color: #6e7170; }
        .marca-institucional.birmex .marca-blanca { height: 40px; max-width: 170px; }
        .birmex-logo-presentacion { display: block; width: 58px; height: 50px; object-fit: contain; object-position: center; }
        .birmex-texto { display: block; text-align: center; line-height: 1; }
        .birmex-texto b { display: block; font: 700 30px Georgia, serif; line-height: .95; color: #6e7170; letter-spacing: .02em; }
        .birmex-texto small { display: block; margin-top: 7px; color: #6e7170; font-size: 7.5px; font-weight: 800; line-height: 1.25; text-transform: uppercase; letter-spacing: .06em; }
        .usuario { display: flex; align-items: center; gap: 10px; padding-left: 0; flex: 0 0 auto; }
        .usuario-icono { width: 34px; height: 34px; display: grid; place-items: center; background: #f6f1f2; color: var(--guinda); border: 1px solid #e5d8dc; border-radius: 50%; }
        .usuario-meta b { display: block; font-size: 12px; }
        .usuario-meta span { display: block; color: var(--suave); font-size: 10px; margin-top: 2px; }
        .salir { border: 0; background: transparent; color: var(--guinda); width: 34px; height: 34px; display: grid; place-items: center; border-radius: 4px; }
        .salir:hover { background: #f6f1f2; }
        .navegacion {
            position: sticky; top: 0; z-index: 900; height: 52px; padding: 0 28px; background: #fff;
            border-bottom: 1px solid var(--linea); display: flex; align-items: stretch; justify-content: space-between;
        }
        .tabs { display: flex; align-items: stretch; gap: 2px; overflow-x: auto; }
        .tab {
            border: 0; background: transparent; color: var(--suave); min-width: 132px; padding: 0 16px;
            display: flex; align-items: center; justify-content: center; gap: 8px; font-weight: 600; font-size: 12px;
            border-bottom: 3px solid transparent;
        }
        .tab:hover { color: var(--guinda); background: #faf8f5; }
        .tab.activo { color: var(--guinda); border-bottom-color: var(--guinda); }
        .actualizacion { display: flex; align-items: center; gap: 10px; color: var(--suave); font-size: 11px; white-space: nowrap; }
        .actualizacion i { width: 7px; height: 7px; border-radius: 50%; background: var(--verde); box-shadow: 0 0 0 4px var(--verde-claro); }
        .btn-icono { width: 34px; height: 34px; border: 1px solid var(--linea); background: #fff; color: var(--guinda); display: grid; place-items: center; border-radius: 4px; }
        .btn-icono:hover { border-color: var(--guinda); background: #fbf5f7; }
        .explorador-global {
            position: sticky; top: 52px; z-index: 850; background: rgba(244,241,236,.97);
            border-bottom: 1px solid var(--linea); backdrop-filter: blur(12px); padding: 11px 28px;
        }
        .explorador-interior { max-width: 1504px; margin: 0 auto; display: grid; grid-template-columns: minmax(270px, .7fr) minmax(0, 1.3fr); gap: 14px; align-items: center; }
        .explorador-filtros { display: grid; grid-template-columns: minmax(150px, 1fr) 128px 128px; gap: 7px; }
        .explorador-busqueda { position: relative; min-width: 0; }
        .explorador-busqueda svg { position: absolute; left: 10px; top: 10px; width: 15px; height: 15px; color: var(--suave); pointer-events: none; }
        .explorador-busqueda .campo { width: 100%; padding-left: 32px; }
        .explorador-lista { display: flex; gap: 7px; overflow-x: auto; scrollbar-width: thin; padding: 1px 1px 5px; min-height: 46px; }
        .maquina-acceso {
            flex: 0 0 196px; height: 42px; border: 1px solid var(--linea); background: #fff; color: var(--texto);
            padding: 6px 9px; border-radius: 4px; display: grid; grid-template-columns: 25px minmax(0,1fr) auto;
            gap: 7px; align-items: center; text-align: left; transition: border-color .16s, background .16s, transform .16s;
        }
        .maquina-acceso:hover { border-color: var(--guinda); background: #fbf5f7; transform: translateY(-1px); }
        .maquina-acceso__icono { width: 25px; height: 29px; object-fit: contain; }
        .maquina-acceso b, .maquina-acceso small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .maquina-acceso b { font-size: 9.5px; color: var(--guinda); }
        .maquina-acceso small { font-size: 8px; color: var(--suave); margin-top: 2px; }
        .maquina-acceso .punto { width: 7px; height: 7px; margin: 0; }
        .explorador-vacio { color: var(--suave); font-size: 10px; padding: 13px 6px; }
        main { max-width: 1560px; margin: 0 auto; padding: 26px 28px 50px; }
        .vista { display: none; }
        .vista.activa { display: block; }
        .vista.animando { animation: entrar .42s cubic-bezier(.2,.7,.2,1) both; }
        .vista.animando > * { animation: revelar-bloque .5s cubic-bezier(.2,.7,.2,1) both; }
        .vista.animando > *:nth-child(2) { animation-delay: .05s; }
        .vista.animando > *:nth-child(3) { animation-delay: .1s; }
        .vista.animando > *:nth-child(4) { animation-delay: .15s; }
        @keyframes entrar { from { opacity: 0; } to { opacity: 1; } }
        @keyframes revelar-bloque { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        .encabezado-vista { display: flex; justify-content: space-between; gap: 18px; align-items: end; margin-bottom: 20px; }
        .eyebrow { color: var(--guinda); font-size: 10px; font-weight: 800; text-transform: uppercase; margin-bottom: 6px; }
        h1, h2, h3 { font-family: Montserrat, sans-serif; margin: 0; }
        h1 { font-size: 25px; letter-spacing: 0; }
        .encabezado-vista p { margin: 6px 0 0; color: var(--suave); font-size: 13px; }
        .filtros { display: flex; gap: 8px; flex-wrap: wrap; }
        .campo { height: 38px; border: 1px solid var(--linea); background: #fff; color: var(--texto); padding: 0 11px; border-radius: 4px; font-size: 12px; }
        .campo:focus { outline: 2px solid rgba(105,28,50,.12); border-color: var(--guinda); }
        .kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); border: 1px solid var(--linea); background: #fff; margin-bottom: 18px; box-shadow: var(--sombra); }
        .kpi { padding: 17px 18px; border-right: 1px solid var(--linea); min-width: 0; }
        .kpi:last-child { border-right: 0; }
        .kpi-cabecera { color: var(--suave); display: flex; justify-content: space-between; gap: 8px; align-items: center; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .kpi-cabecera svg { width: 16px; height: 16px; color: var(--guinda); }
        .kpi strong { display: block; font: 800 27px Montserrat, sans-serif; margin-top: 9px; color: var(--texto); }
        .kpi small { color: var(--suave); font-size: 10px; }
        .correcto strong { color: var(--verde); }
        .advertencia strong { color: var(--alerta); }
        .critico strong { color: var(--critico); }
        .rejilla-general { display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(310px, .75fr); gap: 18px; margin-bottom: 18px; }
        .panel { background: #fff; border: 1px solid var(--linea); box-shadow: var(--sombra); min-width: 0; }
        .panel-cabecera { min-height: 59px; padding: 13px 17px; border-bottom: 1px solid var(--linea); display: flex; align-items: center; justify-content: space-between; gap: 14px; }
        .panel-cabecera h2 { font-size: 14px; }
        .panel-cabecera p { margin: 4px 0 0; color: var(--suave); font-size: 10px; }
        #mapa-maquinas { height: 440px; background: #e8edef; position: relative; overflow: hidden; }
        .mapa-interno { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; background: #e8edef; }
        .mapa-canvas { position: relative; width: min(100%, 677px); aspect-ratio: 1000 / 650; z-index: 2; flex: 0 0 auto; overflow: hidden; cursor: grab; touch-action: none; }
        .mapa-canvas.arrastrando { cursor: grabbing; }
        .mapa-escena { position: absolute; inset: 0; transform-origin: 50% 50%; will-change: transform; }
        .mapa-silueta { position: absolute; inset: 0; width: 100%; height: 100%; }
        .mapa-silueta svg { display: block; width: 100%; height: 100%; overflow: visible; }
        .mapa-estado { stroke: #76543f; stroke-width: 1.45; vector-effect: non-scaling-stroke; transition: fill .15s ease, opacity .15s ease; pointer-events: auto; cursor: pointer; }
        .mapa-estado:hover { fill: #f2dcae !important; }
        .mapa-etiqueta { fill: #523d31; font: 700 10px Inter, Arial, sans-serif; text-anchor: middle; dominant-baseline: middle; pointer-events: none; paint-order: stroke; stroke: rgba(255,255,255,.9); stroke-width: 3px; stroke-linejoin: round; }
        .mapa-puntos { position: absolute; inset: 0; z-index: 4; }
        .mapa-punto { position: absolute; display: block; width: 5px; height: 5px; margin: -2.5px 0 0 -2.5px; border-radius: 50%; border: 1px solid rgba(255,255,255,.82); background: var(--critico); box-shadow: 0 1px 3px rgba(40,49,46,.35); padding: 0; transition: transform .12s ease, box-shadow .12s ease; }
        .mapa-punto.online { background: #16896f; }
        .mapa-punto:hover, .mapa-punto:focus { transform: scale(2.8); z-index: 8; outline: none; box-shadow: 0 0 0 2px rgba(255,255,255,.8), 0 4px 12px rgba(40,49,46,.45); }
        .mapa-punto::after { content: attr(data-etiqueta); position: absolute; bottom: 22px; left: 50%; transform: translateX(-50%); background: var(--guinda-profundo); color: #fff; padding: 6px 8px; border-radius: 3px; font-size: 9px; font-weight: 700; white-space: nowrap; opacity: 0; pointer-events: none; transition: opacity .15s; }
        .mapa-punto:hover::after, .mapa-punto:focus::after { opacity: 1; }
        .mapa-leyenda { position: absolute; right: 14px; bottom: 13px; z-index: 5; background: rgba(255,255,255,.94); border: 1px solid #ccd5d2; padding: 8px 11px; display: flex; gap: 12px; color: #4b5652; font-size: 9px; box-shadow: 0 8px 22px rgba(51,64,59,.12); }
        .mapa-controles { position: absolute; top: 13px; right: 13px; z-index: 7; display: grid; gap: 5px; }
        .mapa-control { width: 34px; height: 34px; display: grid; place-items: center; border: 1px solid #cbd4d0; background: rgba(255,255,255,.96); color: #5b4032; border-radius: 4px; box-shadow: 0 5px 16px rgba(51,64,59,.12); }
        .mapa-control:hover { background: #fff; border-color: #76543f; }
        .mapa-control svg { width: 16px; height: 16px; }
        .mapa-estado-activo { position: absolute; top: 13px; left: 13px; z-index: 7; min-width: 142px; padding: 8px 11px; border-left: 3px solid #76543f; background: rgba(255,255,255,.96); color: #523d31; box-shadow: 0 5px 16px rgba(51,64,59,.12); font-size: 10px; font-weight: 800; }
        .mapa-estado-activo small { display: block; margin-top: 2px; color: #6a746f; font-size: 8px; font-weight: 600; }
        .sin-coordenadas { display: none; padding: 8px 14px; background: #fff8eb; border-top: 1px solid #ead6ad; color: #7a5315; font-size: 11px; }
        .resumen-lateral { padding: 18px; }
        .estado-global { display: flex; align-items: center; gap: 13px; padding-bottom: 17px; border-bottom: 1px solid var(--linea); }
        .estado-anillo { width: 66px; height: 66px; border-radius: 50%; display: grid; place-items: center; background: conic-gradient(var(--verde) var(--online-pct, 0%), #e8e3dc 0); position: relative; flex: 0 0 auto; }
        .estado-anillo::after { content: ''; position: absolute; inset: 8px; border-radius: 50%; background: #fff; }
        .estado-anillo b { position: relative; z-index: 1; font: 800 15px Montserrat; color: var(--verde); }
        .estado-global h3 { font-size: 13px; }
        .estado-global p { margin: 5px 0 0; font-size: 11px; color: var(--suave); line-height: 1.5; }
        .lista-resumen { list-style: none; margin: 14px 0 0; padding: 0; }
        .lista-resumen li { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 11px 0; border-bottom: 1px solid #eeeae5; font-size: 11px; color: var(--suave); }
        .lista-resumen li:last-child { border-bottom: 0; }
        .lista-resumen b { color: var(--texto); font-size: 12px; }
        .punto { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-right: 7px; background: var(--verde); }
        .punto.off { background: var(--critico); }
        .punto.warn { background: var(--alerta); }
        .banda-alertas { display: grid; grid-template-columns: repeat(3, 1fr); border: 1px solid var(--linea); background: #fff; }
        .alerta-operativa { padding: 16px 18px; display: flex; gap: 13px; align-items: flex-start; border-right: 1px solid var(--linea); }
        .alerta-operativa:last-child { border-right: 0; }
        .alerta-icono { width: 34px; height: 34px; display: grid; place-items: center; flex: 0 0 auto; background: #fbf5f7; color: var(--guinda); border-radius: 4px; }
        .alerta-operativa h3 { font-size: 11px; }
        .alerta-operativa p { color: var(--suave); margin: 4px 0 0; font-size: 10px; line-height: 1.5; }
        .rejilla-dos { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(340px, .75fr); gap: 18px; }
        .tabla-wrap { overflow: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th { padding: 11px 13px; text-align: left; background: #f7f4f0; color: #57514d; font-size: 9px; text-transform: uppercase; font-weight: 800; border-bottom: 1px solid var(--linea); white-space: nowrap; }
        td { padding: 12px 13px; border-bottom: 1px solid #eeeae5; color: #383431; vertical-align: middle; }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr[data-id] { cursor: pointer; }
        tbody tr[data-id]:hover { background: #fbf6f7; }
        .principal-serie { display: block; font-weight: 800; color: var(--guinda); }
        .subdato { display: block; margin-top: 3px; font-size: 9px; color: var(--suave); }
        .badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 7px; border-radius: 3px; font-size: 9px; font-weight: 800; white-space: nowrap; }
        .badge.ok { color: #075b4f; background: var(--verde-claro); }
        .badge.warn { color: #81530a; background: #fff0d4; }
        .badge.danger { color: #992238; background: #fbe7eb; }
        .badge.neutro { color: #625e5b; background: #eeeae5; }
        .barra-stock { width: 82px; height: 5px; background: #ebe6df; overflow: hidden; }
        .barra-stock span { display: block; height: 100%; background: var(--verde); }
        .barra-stock span.warn { background: var(--alerta); }
        .barra-stock span.danger { background: var(--critico); }
        .grafica { position: relative; height: 310px; padding: 16px; }
        .maquinas-graficas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; margin-bottom: 18px; }
        .maquinas-graficas .grafica { height: 235px; }
        .analitica-graficas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; margin-bottom: 18px; }
        .analitica-graficas .grafica { height: 250px; padding: 13px; }
        .tabla-maquina-identidad { display: grid; grid-template-columns: 42px minmax(150px, 1fr); gap: 10px; align-items: center; }
        .tabla-maquina-imagen { width: 42px; height: 50px; object-fit: contain; background: #f7f4f0; border: 1px solid var(--linea); cursor: pointer; }
        .ranking { list-style: none; margin: 0; padding: 8px 17px 14px; }
        .ranking li { padding: 11px 0; border-bottom: 1px solid #eeeae5; }
        .ranking li:last-child { border-bottom: 0; }
        .ranking-fila { display: flex; align-items: center; justify-content: space-between; gap: 14px; font-size: 11px; }
        .ranking-fila b { color: var(--texto); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ranking-fila strong { color: var(--guinda); font: 700 12px Montserrat; white-space: nowrap; }
        .ranking-barra { height: 4px; margin-top: 7px; background: #eeeae5; }
        .ranking-barra span { display: block; height: 100%; background: var(--guinda); }
        .recetas-operacion { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(320px, .6fr); gap: 18px; margin-top: 18px; }
        .fila-receta { cursor: pointer; }
        .fila-receta:hover { background: #fbf6f7; }
        .fila-receta td:last-child { width: 44px; text-align: center; color: var(--guinda); }
        .fila-receta svg { width: 15px; height: 15px; transition: transform .18s ease; }
        .fila-receta[aria-expanded="true"] { background: #f8f2f3; }
        .fila-receta[aria-expanded="true"] svg { transform: rotate(180deg); }
        .receta-detalle td { padding: 0; background: #faf8f5; }
        .receta-detalle[hidden] { display: none; }
        .receta-detalle-interior { padding: 13px 16px 16px 30px; border-bottom: 1px solid var(--linea); }
        .receta-detalle-titulo { margin-bottom: 9px; color: var(--guinda); font-size: 9px; font-weight: 800; text-transform: uppercase; }
        .receta-items { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border: 1px solid var(--linea); background: #fff; }
        .receta-item { min-width: 0; padding: 10px 12px; border-right: 1px solid var(--linea); border-bottom: 1px solid var(--linea); }
        .receta-item:nth-child(2n) { border-right: 0; }
        .receta-item b { display: block; overflow: hidden; color: var(--texto); font-size: 10px; text-overflow: ellipsis; white-space: nowrap; }
        .receta-item span { display: block; margin-top: 4px; color: var(--suave); font-size: 9px; line-height: 1.45; }
        .ambiental { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .lectura { border: 1px solid var(--linea); padding: 12px; background: #faf8f5; }
        .lectura .lbl { color: var(--suave); font-size: 9px; text-transform: uppercase; font-weight: 800; }
        .lectura .valor { display: block; font: 800 20px Montserrat; margin-top: 5px; }
        .lectura small { color: var(--suave); font-size: 9px; }
        .vacio { padding: 32px 18px; text-align: center; color: var(--suave); font-size: 11px; }
        .cargando::after { content: ''; display: inline-block; width: 12px; height: 12px; border: 2px solid #d5ccc4; border-top-color: var(--guinda); border-radius: 50%; animation: giro .7s linear infinite; margin-left: 8px; vertical-align: -2px; }
        @keyframes giro { to { transform: rotate(360deg); } }
        .drawer-fondo { position: fixed; inset: 0; background: rgba(32,20,22,.42); z-index: 1200; opacity: 0; pointer-events: none; transition: opacity .2s; }
        .drawer-fondo.abierto { opacity: 1; pointer-events: auto; }
        .drawer { position: absolute; right: 0; top: 0; bottom: 0; width: min(820px, 96vw); background: #fff; overflow: auto; transform: translateX(100%); transition: transform .25s ease; perspective: 1500px; }
        .drawer-fondo.abierto .drawer { transform: none; }
        .drawer-cabecera { position: sticky; top: 0; z-index: 2; background: var(--guinda); color: #fff; padding: 20px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
        .drawer-cabecera h2 { font-size: 17px; }
        .drawer-cabecera p { color: #eadbc8; margin: 4px 0 0; font-size: 10px; }
        .drawer-cerrar { border: 1px solid rgba(255,255,255,.3); background: transparent; color: #fff; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 4px; }
        .drawer-cuerpo { padding: 20px; }
        .expediente-equipo { position: relative; transform-origin: center 90px; transform-style: preserve-3d; backface-visibility: hidden; }
        .expediente-equipo.hoja-salida { pointer-events: none; animation: hoja-salida .24s cubic-bezier(.55,.08,.82,.35) both; }
        .expediente-equipo.hoja-entrada { animation: hoja-entrada .44s cubic-bezier(.18,.78,.26,1) both; }
        @keyframes hoja-salida {
            0% { opacity: 1; transform: perspective(1200px) rotateY(0); filter: brightness(1); }
            55% { opacity: .82; filter: brightness(.88); }
            100% { opacity: 0; transform: perspective(1200px) rotateY(88deg) scale(.97); filter: brightness(.72); }
        }
        @keyframes hoja-entrada {
            0% { opacity: 0; transform: perspective(1200px) rotateY(-88deg) scale(.97); filter: brightness(.72); box-shadow: -24px 5px 34px rgba(68,42,38,.2); }
            48% { opacity: .9; filter: brightness(.92); box-shadow: -12px 3px 22px rgba(68,42,38,.13); }
            82% { transform: perspective(1200px) rotateY(3deg) scale(1); filter: brightness(1); }
            100% { opacity: 1; transform: perspective(1200px) rotateY(0) scale(1); filter: none; box-shadow: none; }
        }
        .detalle-grid { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--linea); margin-bottom: 17px; }
        .detalle-grid > div { padding: 11px; border-right: 1px solid var(--linea); }
        .detalle-grid > div:last-child { border-right: 0; }
        .detalle-grid span { display: block; color: var(--suave); font-size: 8px; text-transform: uppercase; font-weight: 800; }
        .detalle-grid b { display: block; margin-top: 5px; font-size: 11px; }
        .seccion-detalle { margin-top: 19px; }
        .seccion-detalle h3 { font-size: 12px; margin-bottom: 9px; }
        .selector-equipos { display: flex; gap: 7px; margin-bottom: 14px; padding-bottom: 5px; overflow-x: auto; }
        .equipo-selector { flex: 0 0 172px; min-width: 0; height: 48px; padding: 6px 9px; border: 1px solid var(--linea); border-radius: 4px; background: #fff; color: var(--texto); display: grid; grid-template-columns: 28px minmax(0,1fr); align-items: center; gap: 8px; text-align: left; }
        .equipo-selector:hover { border-color: var(--guinda); background: #fbf6f7; }
        .equipo-selector.activo { border-color: var(--guinda); box-shadow: inset 3px 0 var(--guinda); background: #f8f2f3; }
        .equipo-selector img { width: 28px; height: 36px; object-fit: contain; }
        .equipo-selector b, .equipo-selector small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .equipo-selector b { font-size: 9px; color: var(--guinda); }
        .equipo-selector small { margin-top: 3px; color: var(--suave); font-size: 8px; }
        .equipo-visual { margin-bottom: 17px; }
        .equipo-visual__principal, .equipo-visual__esclava { position: relative; min-height: 190px; background: #f8f6f3; border: 1px solid var(--linea); overflow: hidden; }
        .equipo-visual img { width: 100%; height: 220px; object-fit: contain; display: block; mix-blend-mode: multiply; }
        .equipo-visual__esclava img { height: 190px; }
        .equipo-visual__pie { position: absolute; left: 9px; right: 9px; bottom: 9px; min-height: 34px; padding: 7px 9px; background: rgba(255,255,255,.94); border: 1px solid var(--linea); display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .equipo-visual__pie b { color: var(--guinda); font-size: 10px; }
        .equipo-visual__pie span { color: var(--suave); font-size: 8px; }
        .detalle-graficas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-top: 19px; }
        .detalle-panel { border: 1px solid var(--linea); min-width: 0; }
        .detalle-panel h3 { font-size: 11px; padding: 12px 14px 0; }
        .detalle-panel p { margin: 4px 14px 0; color: var(--suave); font-size: 9px; }
        .detalle-panel .grafica { height: 225px; padding: 12px; }

        /* Expediente premium: la maquina seleccionada es el centro operativo. */
        .expediente-equipo {
            padding: 16px;
            background: #eef3f5;
            border: 1px solid #aebdc4;
            border-top: 5px solid var(--guinda);
            box-shadow: 7px 8px 0 rgba(105,28,50,.11);
        }
        .expediente-equipo.hoja-salida { animation-name: tarjeta-salida; animation-duration: .3s; }
        .expediente-equipo.hoja-entrada { animation-name: tarjeta-entrada; animation-duration: .48s; }
        @keyframes tarjeta-salida {
            0% { opacity: 1; transform: perspective(1400px) rotateY(0) translateZ(0); box-shadow: 7px 8px 0 rgba(105,28,50,.11); }
            100% { opacity: 0; transform: perspective(1400px) rotateY(92deg) translateZ(24px) scale(.96); box-shadow: -28px 10px 34px rgba(25,37,43,.24); }
        }
        @keyframes tarjeta-entrada {
            0% { opacity: 0; transform: perspective(1400px) rotateY(-92deg) translateZ(24px) scale(.96); box-shadow: 28px 10px 34px rgba(25,37,43,.24); }
            72% { opacity: 1; transform: perspective(1400px) rotateY(4deg) translateZ(0); }
            100% { opacity: 1; transform: perspective(1400px) rotateY(0) translateZ(0); box-shadow: 7px 8px 0 rgba(105,28,50,.11); }
        }
        .selector-equipos { padding: 7px 3px 11px; gap: 10px; }
        .equipo-selector {
            height: 58px;
            border: 2px solid #b6c2c8;
            border-radius: 2px;
            background: #f7fafb;
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        }
        .equipo-selector:hover { transform: translateY(-2px); box-shadow: 0 6px 14px rgba(28,43,50,.12); }
        .equipo-selector.activo {
            border-color: var(--guinda);
            background: #fff;
            box-shadow: inset 5px 0 var(--guinda), 4px 4px 0 rgba(105,28,50,.12);
        }
        .equipo-visual__principal, .equipo-visual__esclava {
            background: #f8fbfc;
            border: 1px solid #aebdc4;
            border-bottom: 4px solid var(--guinda);
        }
        .equipo-visual__pie {
            border: 1px solid #83959e;
            border-left: 4px solid var(--guinda);
            box-shadow: 0 8px 20px rgba(25,37,43,.12);
        }
        .detalle-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 9px;
            border: 0;
            margin: 18px 0;
        }
        .detalle-grid > div {
            min-height: 68px;
            padding: 12px;
            background: #fff;
            border: 1px solid #b6c2c8;
            border-left: 4px solid var(--guinda);
        }
        .detalle-grid > div:nth-child(2) { border-left-color: var(--verde); }
        .detalle-grid > div:nth-child(3) { border-left-color: var(--dorado); }
        .detalle-grid > div:nth-child(4) { border-left-color: #214f8b; }
        .detalle-grid b { margin-top: 8px; font-size: 12px; }
        .ambiental { gap: 12px; }
        .lectura {
            min-height: 82px;
            padding: 15px;
            background: #fff;
            border: 1px solid #aebdc4;
            border-top: 4px solid var(--guinda);
            box-shadow: 3px 4px 0 rgba(105,28,50,.09);
        }
        .lectura:nth-child(2) { border-top-color: var(--verde); box-shadow: 3px 4px 0 rgba(11,107,93,.10); }
        .lectura .valor { font-size: 25px; }
        .detalle-graficas { gap: 16px; }
        .detalle-panel {
            overflow: hidden;
            background: #fff;
            border: 1px solid #aebdc4;
            border-top: 4px solid var(--guinda);
            box-shadow: 4px 5px 0 rgba(38,55,64,.10);
        }
        .detalle-panel:nth-child(2), .detalle-panel:nth-child(4) { border-top-color: var(--verde); }
        .detalle-panel h3 { padding-top: 15px; color: var(--texto); text-transform: uppercase; }
        .seccion-detalle { padding-top: 17px; border-top: 2px solid #aebdc4; }
        .seccion-detalle h3 { color: var(--guinda); text-transform: uppercase; }

        /* Refinamiento Fluent: una sola familia de superficies y acentos. */
        .expediente-equipo {
            padding: 14px;
            background: #f5f7f9;
            border: 1px solid #d4dde3;
            border-top: 1px solid #d4dde3;
            border-radius: 6px;
            box-shadow: 0 16px 38px rgba(35,51,61,.10);
        }
        .expediente-equipo.hoja-salida { animation-duration: .22s; }
        .expediente-equipo.hoja-entrada { animation-duration: .32s; }
        @keyframes tarjeta-salida {
            from { opacity: 1; transform: perspective(1400px) rotateY(0) translateX(0) scale(1); }
            to { opacity: 0; transform: perspective(1400px) rotateY(34deg) translateX(16px) scale(.985); }
        }
        @keyframes tarjeta-entrada {
            from { opacity: 0; transform: perspective(1400px) rotateY(-34deg) translateX(-16px) scale(.985); }
            to { opacity: 1; transform: perspective(1400px) rotateY(0) translateX(0) scale(1); }
        }
        .equipo-selector {
            border: 1px solid #d1dbe1;
            border-radius: 6px;
            background: #fff;
            box-shadow: none;
        }
        .equipo-selector:hover { border-color: #94a9b6; transform: translateY(-1px); box-shadow: 0 5px 14px rgba(31,48,58,.08); }
        .equipo-selector.activo {
            color: #174e83;
            border-color: #8db5d3;
            background: #edf6fc;
            box-shadow: inset 3px 0 #2878b5;
        }
        .equipo-selector.activo b { color: #174e83; }
        .equipo-visual__principal, .equipo-visual__esclava {
            background: #fff;
            border: 1px solid #d4dde3;
            border-bottom: 1px solid #d4dde3;
            border-radius: 6px;
        }
        .equipo-visual__pie {
            border: 1px solid #d1dbe1;
            border-left: 1px solid #d1dbe1;
            border-radius: 5px;
            box-shadow: 0 8px 22px rgba(28,45,55,.09);
        }
        .detalle-grid { gap: 10px; }
        .detalle-grid > div {
            position: relative;
            min-height: 74px;
            padding: 13px 40px 13px 13px;
            background: #fff;
            border: 1px solid #d4dde3;
            border-left: 1px solid #d4dde3 !important;
            border-radius: 6px;
            box-shadow: 0 3px 10px rgba(31,48,58,.04);
        }
        .detalle-grid > div > svg {
            position: absolute;
            top: 13px;
            right: 13px;
            width: 17px;
            height: 17px;
            color: #4f6f82;
        }
        .lectura {
            position: relative;
            min-height: 88px;
            padding: 15px 46px 15px 15px;
            background: #fff;
            border: 1px solid #d4dde3;
            border-top: 1px solid #d4dde3 !important;
            border-radius: 6px;
            box-shadow: 0 4px 12px rgba(31,48,58,.05) !important;
        }
        .lectura > svg { position: absolute; top: 15px; right: 15px; width: 20px; height: 20px; color: #2878b5; }
        .lectura:nth-child(2) > svg { color: #237b64; }
        .detalle-panel {
            background: #fff;
            border: 1px solid #d4dde3;
            border-top: 1px solid #d4dde3 !important;
            border-radius: 6px;
            box-shadow: 0 5px 15px rgba(31,48,58,.055);
        }
        .detalle-panel h3 {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #203746;
            text-transform: none;
        }
        .detalle-panel h3 svg { width: 15px; height: 15px; color: #2878b5; }
        .detalle-panel:nth-child(2n) h3 svg { color: #237b64; }
        .seccion-detalle { border-top: 1px solid #d4dde3; }
        .seccion-detalle h3 { color: #203746; text-transform: none; }
        @media (max-width: 1380px) {
            .titulo-producto, .separador-vertical { display: none; }
            .cabecera { gap: 14px; }
            .identidad { gap: 0; }
        }
        @media (max-width: 1220px) {
            .marcas-salud { gap: 6px; }
            .marca-institucional { padding-inline: 10px; }
            .marca-institucional.casa .marca-blanca { max-width: 116px; height: 40px; }
            .marca-institucional.imss .marca-blanca { max-width: 132px; height: 36px; }
            .marca-institucional.birmex { width: 70px; padding-inline: 8px; }
            .marca-institucional.birmex .marca-blanca { height: 44px; max-width: 44px; }
            .birmex-logo-presentacion { width: 46px; height: 38px; }
            .birmex-texto b { font-size: 21px; }
            .birmex-texto small { font-size: 5.8px; }
            .kpis { grid-template-columns: repeat(3, 1fr); }
            .kpi:nth-child(3) { border-right: 0; }
            .kpi:nth-child(-n+3) { border-bottom: 1px solid var(--linea); }
            .rejilla-general, .rejilla-dos, .recetas-operacion { grid-template-columns: 1fr; }
            .maquinas-graficas, .analitica-graficas { grid-template-columns: 1fr 1fr; }
            .maquinas-graficas .panel:last-child { grid-column: 1 / -1; }
        }
        @media (max-width: 720px) {
            .cabecera { padding: 10px 15px; min-height: 66px; }
            .logo-gob { width: 142px; height: 42px; }
            .titulo-producto, .separador-vertical, .usuario-meta { display: none; }
            .marcas-salud { display: none; }
            .usuario { padding-left: 10px; margin-left: auto; }
            .navegacion { padding: 0 10px; }
            .explorador-global { padding: 9px 10px; }
            .explorador-interior { grid-template-columns: 1fr; gap: 8px; }
            .explorador-filtros { grid-template-columns: minmax(150px, 1fr) 110px; }
            #explorador-estado { display: none; }
            .tab { min-width: 56px; padding: 0 12px; }
            .tab span { display: none; }
            .actualizacion span, .actualizacion i { display: none; }
            main { padding: 20px 14px 38px; }
            .encabezado-vista { align-items: flex-start; flex-direction: column; }
            h1 { font-size: 21px; }
            .kpis { grid-template-columns: repeat(2, 1fr); }
            .kpi, .kpi:nth-child(3) { border-right: 1px solid var(--linea); border-bottom: 1px solid var(--linea); }
            .kpi:nth-child(even) { border-right: 0; }
            .kpi:last-child { grid-column: 1 / -1; border: 0; }
            #mapa-maquinas { height: 350px; }
            .mapa-canvas { width: min(100%, 538px); }
            .banda-alertas { grid-template-columns: 1fr; }
            .alerta-operativa { border-right: 0; border-bottom: 1px solid var(--linea); }
            .alerta-operativa:last-child { border-bottom: 0; }
            .detalle-grid { grid-template-columns: 1fr; }
            .detalle-grid > div { border-right: 0; border-bottom: 1px solid var(--linea); }
            .equipo-visual { grid-template-columns: 1fr 1fr; }
            .equipo-visual img, .equipo-visual__esclava img { height: 170px; }
            .maquinas-graficas, .detalle-graficas, .analitica-graficas { grid-template-columns: 1fr; }
            .receta-items { grid-template-columns: 1fr; }
            .receta-item { border-right: 0; }
            .maquinas-graficas .panel:last-child { grid-column: auto; }
        }
        @media (prefers-reduced-motion: reduce) {
            .expediente-equipo.hoja-salida, .expediente-equipo.hoja-entrada { animation: none; }
        }
    </style>
</head>
<body>
<div class="barra-gobierno"></div>
<header class="cabecera">
    <div class="identidad">
        <img class="logo-gob" src="assets/img/logo-gobierno-mexico.png" alt="Gobierno de México">
        <span class="separador-vertical"></span>
        <div class="titulo-producto"><b>Centro de monitoreo</b><span>Red de dispensadores de medicamentos</span></div>
    </div>
    <div class="marcas-salud" aria-label="Instituciones participantes">
        <div class="marca-institucional casa"><img class="marca-blanca" src="assets/img/logo-salud-casa-por-casa.svg" alt="Salud Casa por Casa"></div>
        <div class="marca-institucional imss"><img class="marca-blanca" src="assets/img/logo-imss-bienestar.svg" alt="IMSS Bienestar"></div>
        <div class="marca-institucional birmex" role="img" aria-label="Birmex, Laboratorios de Biológicos y Reactivos de México">
            <picture class="birmex-presentacion">
                <source media="(max-width: 1220px)" srcset="assets/img/mini_birmex.png">
                <img class="marca-blanca" src="assets/img/birmex.png" alt="Birmex, Laboratorios de Biológicos y Reactivos de México">
            </picture>
            <img class="birmex-logo-presentacion" src="assets/img/logo-birmex-presentacion.jpeg" alt="BIRMEX" onerror="this.parentElement.querySelector('.birmex-presentacion').style.display='none';this.style.display='none';this.nextElementSibling.style.display='block';">
            <span class="birmex-texto" style="display:none;"><b>BIRMEX</b><small>Laboratorios de Biológicos y Reactivos de México</small></span>
        </div>
    </div>
    <div class="usuario">
        <span class="usuario-icono"><i data-lucide="user-round"></i></span>
        <div class="usuario-meta"><b><?= htmlspecialchars(trim(($usuario['nombre'] ?? '') . ' ' . ($usuario['apellido'] ?? '')), ENT_QUOTES, 'UTF-8') ?></b><span><?= Auth::isAdmin() ? 'Vista administrativa' : 'Perfil cliente' ?></span></div>
        <?php if (Auth::isAdmin()): ?>
            <a class="salir volver-admin" href="dashboard.php" title="Volver al panel MDM" aria-label="Volver al panel MDM"><i data-lucide="panel-left"></i></a>
        <?php endif; ?>
        <a class="salir" href="logout.php" title="Cerrar sesión" aria-label="Cerrar sesión"><i data-lucide="log-out"></i></a>
    </div>
</header>
<nav class="navegacion">
    <div class="tabs" role="tablist">
        <button class="tab activo" data-vista="general" type="button"><i data-lucide="layout-dashboard"></i><span>Vista general</span></button>
        <button class="tab" data-vista="maquinas" type="button"><i data-lucide="server"></i><span>Máquinas</span></button>
        <button class="tab" data-vista="medicamentos" type="button"><i data-lucide="pill"></i><span>Medicamentos</span></button>
        <button class="tab" data-vista="recetas" type="button"><i data-lucide="clipboard-check"></i><span>Recetas</span></button>
    </div>
    <div class="actualizacion"><i></i><span id="ultima-actualizacion">Actualizando información...</span><button class="btn-icono" id="btn-actualizar" type="button" title="Actualizar datos"><i data-lucide="refresh-cw"></i></button></div>
</nav>

<section class="explorador-global" aria-label="Acceso rápido a máquinas">
    <div class="explorador-interior">
        <div class="explorador-filtros">
            <div class="explorador-busqueda"><i data-lucide="search"></i><input class="campo" id="explorador-q" type="search" placeholder="Buscar máquina, CLUES o ubicación"></div>
            <select class="campo" id="explorador-conexion"><option value="">Toda conexión</option><option value="online">En línea</option><option value="offline">Fuera de línea</option><option value="sin_conexion">Sin conexión</option></select>
            <select class="campo" id="explorador-estado"><option value="">Todos los estados</option></select>
        </div>
        <div class="explorador-lista" id="explorador-lista"><span class="explorador-vacio cargando">Cargando máquinas</span></div>
    </div>
</section>

<main>
    <section class="vista activa" id="vista-general">
        <div class="encabezado-vista"><div><div class="eyebrow">Panorama nacional</div><h1>Estado general de la red</h1><p>Ubicación, conectividad y operación de las unidades asignadas.</p></div></div>
        <div class="kpis">
            <div class="kpi"><div class="kpi-cabecera"><span>Unidades</span><i data-lucide="building-2"></i></div><strong id="g-unidades">—</strong><small>principales asignadas</small></div>
            <div class="kpi correcto"><div class="kpi-cabecera"><span>En línea</span><i data-lucide="wifi"></i></div><strong id="g-online">—</strong><small>con conexión reciente</small></div>
            <div class="kpi critico"><div class="kpi-cabecera"><span>Sin conexión</span><i data-lucide="wifi-off"></i></div><strong id="g-offline">—</strong><small>requieren revisión</small></div>
            <div class="kpi"><div class="kpi-cabecera"><span>Extensiones</span><i data-lucide="network"></i></div><strong id="g-esclavas">—</strong><small>máquinas esclavas</small></div>
            <div class="kpi advertencia"><div class="kpi-cabecera"><span>Con alertas</span><i data-lucide="triangle-alert"></i></div><strong id="g-alertas">—</strong><small>por stock o conexión</small></div>
        </div>
        <div class="rejilla-general">
            <section class="panel"><div class="panel-cabecera"><div><h2>Distribución por entidad</h2><p>Usa la rueda, arrastra o selecciona un estado para acercarte</p></div><span class="badge neutro" id="mapa-conteo">1,000 ubicaciones</span></div><div id="mapa-maquinas"><div class="mapa-interno"><div class="mapa-canvas" id="mapa-canvas"><div class="mapa-escena" id="mapa-escena"><div class="mapa-silueta" id="mapa-base" role="img" aria-label="Mapa de México dividido por estados"></div><div class="mapa-puntos" id="mapa-puntos"></div></div></div><div class="mapa-estado-activo" id="mapa-estado-activo">República Mexicana<small>32 entidades federativas</small></div><div class="mapa-controles"><button class="mapa-control" id="mapa-zoom-mas" type="button" title="Acercar" aria-label="Acercar mapa"><i data-lucide="plus"></i></button><button class="mapa-control" id="mapa-zoom-menos" type="button" title="Alejar" aria-label="Alejar mapa"><i data-lucide="minus"></i></button><button class="mapa-control" id="mapa-zoom-restablecer" type="button" title="Restablecer vista" aria-label="Restablecer mapa"><i data-lucide="maximize-2"></i></button></div><div class="mapa-leyenda"><span><i class="punto"></i>Operativa</span><span><i class="punto off"></i>En atención</span></div></div></div></section>
            <section class="panel"><div class="panel-cabecera"><div><h2>Disponibilidad de la red</h2><p>Lectura consolidada en tiempo real</p></div></div><div class="resumen-lateral"><div class="estado-global"><div class="estado-anillo" id="anillo-online"><b id="pct-online">0%</b></div><div><h3>Conectividad operativa</h3><p id="texto-conectividad">Esperando información de las máquinas.</p></div></div><ul class="lista-resumen"><li><span><i class="punto"></i>En línea</span><b id="lista-online">—</b></li><li><span><i class="punto off"></i>Fuera de línea</span><b id="lista-offline">—</b></li><li><span><i class="punto warn"></i>Carriles amarillo / rojo</span><b id="lista-carriles-alerta">—</b></li><li><span>Inventario disponible</span><b id="lista-piezas">— piezas</b></li></ul></div></section>
        </div>
        <section class="banda-alertas"><article class="alerta-operativa"><span class="alerta-icono"><i data-lucide="thermometer"></i></span><div><h3>Control de temperatura</h3><p id="alerta-temperatura">Rango configurado de 15 a 20 °C. Las máquinas sin sensor se identifican claramente.</p></div></article><article class="alerta-operativa"><span class="alerta-icono"><i data-lucide="droplets"></i></span><div><h3>Control de humedad</h3><p id="alerta-humedad">Máximo configurado de 60 % HR para monitoreo preventivo.</p></div></article><article class="alerta-operativa"><span class="alerta-icono"><i data-lucide="package-search"></i></span><div><h3>Semáforo de abasto</h3><p id="alerta-stock">Calculando unidades en verde, amarillo y rojo.</p></div></article></section>
    </section>

    <section class="vista" id="vista-maquinas">
        <div class="encabezado-vista"><div><div class="eyebrow">Infraestructura</div><h1>Máquinas y extensiones</h1><p>Consulta conectividad, ambiente, inventario y detalle de cada unidad.</p></div><div class="filtros"><input class="campo" id="buscar-maquina" type="search" placeholder="Buscar serie o ubicación"><select class="campo" id="filtro-conexion"><option value="">Toda conexión</option><option value="online">En línea</option><option value="offline">Fuera de línea</option><option value="sin_conexion">Sin primera conexión</option></select></div></div>
        <div class="maquinas-graficas">
            <section class="panel"><div class="panel-cabecera"><div><h2>Estado de conexión</h2><p>Unidades visibles con y sin latido reciente</p></div></div><div class="grafica"><canvas id="grafica-maquinas-conexion"></canvas></div></section>
            <section class="panel"><div class="panel-cabecera"><div><h2>Inventario por unidad</h2><p>Porcentaje de abasto según semáforo</p></div></div><div class="grafica"><canvas id="grafica-maquinas-stock"></canvas></div></section>
            <section class="panel"><div class="panel-cabecera"><div><h2>Condición ambiental</h2><p>Últimas lecturas de temperatura y humedad</p></div></div><div class="grafica"><canvas id="grafica-maquinas-ambiente"></canvas></div></section>
        </div>
        <div class="panel"><div class="panel-cabecera"><div><h2>Unidades asignadas</h2><p>Haz clic en una fila para abrir el expediente operativo</p></div><span class="badge neutro" id="conteo-maquinas">0 unidades</span></div><div class="tabla-wrap" id="tabla-maquinas"><div class="vacio cargando">Cargando unidades</div></div></div>
    </section>

    <section class="vista" id="vista-medicamentos">
        <div class="encabezado-vista"><div><div class="eyebrow">Control de abasto</div><h1>Medicamentos</h1><p>Rotación, existencias y necesidades de reposición por carril.</p></div><div class="filtros"><input class="campo" id="buscar-carril" type="search" placeholder="Buscar medicamento o máquina"></div></div>
        <div class="kpis"><div class="kpi"><div class="kpi-cabecera"><span>Piezas disponibles</span><i data-lucide="package"></i></div><strong id="m-piezas">—</strong><small>inventario total</small></div><div class="kpi"><div class="kpi-cabecera"><span>Medicamentos</span><i data-lucide="pill"></i></div><strong id="m-productos">—</strong><small>productos distintos</small></div><div class="kpi"><div class="kpi-cabecera"><span>Carriles</span><i data-lucide="columns-3"></i></div><strong id="m-carriles">—</strong><small>posiciones habilitadas</small></div><div class="kpi advertencia"><div class="kpi-cabecera"><span>Amarillos</span><i data-lucide="package-minus"></i></div><strong id="m-bajos">—</strong><small>por debajo del 50%</small></div><div class="kpi critico"><div class="kpi-cabecera"><span>Rojos</span><i data-lucide="circle-off"></i></div><strong id="m-vacios">—</strong><small>desabasto</small></div></div>
        <div class="analitica-graficas"><section class="panel"><div class="panel-cabecera"><div><h2>Condición del inventario</h2><p>Distribución de carriles por nivel de existencia</p></div></div><div class="grafica"><canvas id="grafica-medicamentos-condicion"></canvas></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Rotación de medicamentos</h2><p>Piezas desplazadas durante los últimos 30 días</p></div></div><div class="grafica"><canvas id="grafica-medicamentos-rotacion"></canvas></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Inventario por máquina</h2><p>Principal y extensiones mostradas por separado</p></div></div><div class="grafica"><canvas id="grafica-medicamentos-maquinas"></canvas></div></section></div>
        <div class="rejilla-dos"><section class="panel"><div class="panel-cabecera"><div><h2>Existencia por carril</h2><p>Ordenada por prioridad de reposición</p></div></div><div class="tabla-wrap" id="tabla-carriles"><div class="vacio cargando">Cargando inventario</div></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Mayor rotación</h2><p>Unidades desplazadas en los últimos 30 días</p></div></div><ol class="ranking" id="ranking-medicamentos"><li class="vacio cargando">Calculando rotación</li></ol></section></div>
    </section>

    <section class="vista" id="vista-recetas">
        <div class="encabezado-vista"><div><div class="eyebrow">Dispensación</div><h1>Recetas</h1><p>Volumen, cumplimiento e incidencias de los últimos 30 días.</p></div></div>
        <div class="kpis"><div class="kpi"><div class="kpi-cabecera"><span>Recetas</span><i data-lucide="clipboard-list"></i></div><strong id="r-total">—</strong><small>últimos 30 días</small></div><div class="kpi correcto"><div class="kpi-cabecera"><span>Entregadas</span><i data-lucide="badge-check"></i></div><strong id="r-entregadas">—</strong><small>dispensación concluida</small></div><div class="kpi advertencia"><div class="kpi-cabecera"><span>Pendientes</span><i data-lucide="clock-3"></i></div><strong id="r-pendientes">—</strong><small>por atender</small></div><div class="kpi"><div class="kpi-cabecera"><span>En proceso</span><i data-lucide="loader-circle"></i></div><strong id="r-proceso">—</strong><small>en dispensación</small></div><div class="kpi critico"><div class="kpi-cabecera"><span>Incidencias</span><i data-lucide="triangle-alert"></i></div><strong id="r-incidencias">—</strong><small>parciales o fallidas</small></div></div>
        <div class="analitica-graficas"><section class="panel"><div class="panel-cabecera"><div><h2>Estado de las recetas</h2><p>Resultado operativo de los últimos 30 días</p></div></div><div class="grafica"><canvas id="grafica-recetas-estados"></canvas></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Actividad por máquina</h2><p>Cada principal y extensión se contabiliza por separado</p></div></div><div class="grafica"><canvas id="grafica-recetas-maquinas"></canvas></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Medicamentos dispensados</h2><p>Productos con mayor salida mediante receta</p></div></div><div class="grafica"><canvas id="grafica-recetas-medicamentos"></canvas></div></section></div>
        <div class="rejilla-dos"><section class="panel"><div class="panel-cabecera"><div><h2>Comportamiento diario</h2><p>Recetas creadas y entregadas durante 14 días</p></div></div><div class="grafica"><canvas id="grafica-recetas"></canvas></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Desplazamiento por máquina</h2><p>Unidades con mayor actividad en 30 días</p></div></div><ol class="ranking" id="ranking-recetas"><li class="vacio cargando">Calculando actividad</li></ol></section></div>
        <div class="recetas-operacion"><section class="panel"><div class="panel-cabecera"><div><h2>Últimas recetas entregadas</h2><p>Selecciona una receta para consultar los medicamentos dispensados</p></div><span class="badge ok" id="conteo-recetas-recientes">0 entregas</span></div><div class="tabla-wrap" id="tabla-recetas-recientes"><div class="vacio cargando">Consultando entregas</div></div></section><section class="panel"><div class="panel-cabecera"><div><h2>Medicamentos más dispensados</h2><p>Piezas entregadas mediante receta en los últimos 30 días</p></div></div><ol class="ranking" id="ranking-medicamentos-recetas"><li class="vacio cargando">Calculando dispensación</li></ol></section></div>
    </section>
</main>

<div class="drawer-fondo" id="drawer-fondo" aria-hidden="true"><aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="drawer-titulo"><header class="drawer-cabecera"><div><h2 id="drawer-titulo">Detalle de unidad</h2><p id="drawer-subtitulo"></p></div><button class="drawer-cerrar" id="drawer-cerrar" type="button" aria-label="Cerrar"><i data-lucide="x"></i></button></header><div class="drawer-cuerpo" id="drawer-cuerpo"></div></aside></div>

<script src="assets/vendor/lucide/lucide.min.js"></script>
<script src="assets/js/vendor/chart.min.js"></script>
<script src="assets/js/comun.js?v=20260912-1"></script>
<script>
const estado = { data: null, graficasMaquinas: [], graficasMedicamentos: [], graficasRecetas: [], graficasDetalle: [], entidadesMapa: [] };
const fmt = new Intl.NumberFormat('es-MX');
const esc = valor => String(valor ?? '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
const numero = valor => Number(valor || 0);
const etiquetaCorta = valor => String(valor || 'Sin nombre').length > 22 ? String(valor).slice(0, 20) + '…' : String(valor || 'Sin nombre');
const CAPACIDAD_CARRIL = 10;
const animacionGrafica = {duration: 850, easing: 'easeOutQuart', delay: contexto => contexto.type === 'data' ? contexto.dataIndex * 38 + contexto.datasetIndex * 70 : 0};
const paletaMaquinas = {
    azul: '#3978A8',
    verde: '#3D8B74',
    humedad: '#4E8FA5',
    temperatura: '#B56B5C',
    ambar: '#D0A04F',
    error: '#C45B67',
    texto: '#53646E',
    rejilla: 'rgba(76, 95, 106, .14)',
    borde: '#FFFFFF'
};

function iconos() { if (window.lucide) lucide.createIcons({attrs:{'stroke-width':1.8}}); }
function badgeConexion(valor) {
    if (valor === 'online') return '<span class="badge ok">En línea</span>';
    if (valor === 'offline') return '<span class="badge danger">Fuera de línea</span>';
    return '<span class="badge neutro">Sin conexión</span>';
}
function estadoAmbiental(valor, minimo, maximo, unidad, demo = false) {
    if (valor === null || valor === undefined) return `<span class="badge neutro">Sin lectura</span>`;
    const clase = valor >= minimo && valor <= maximo ? 'ok' : 'danger';
    return `<span class="badge ${clase}">${esc(valor)} ${unidad}</span>${demo ? '<span class="subdato">Dato de presentación</span>' : ''}`;
}
function porcentajeAbasto(piezas, carriles) {
    const capacidad = numero(carriles) * CAPACIDAD_CARRIL;
    return capacidad ? Math.max(0, Math.min(100, numero(piezas) * 100 / capacidad)) : 0;
}
function semaforoAbasto(piezas, carriles) {
    const pct = porcentajeAbasto(piezas, carriles);
    if (numero(piezas) <= 0) return {clase: 'danger', texto: 'Rojo', detalle: 'Desabasto', pct};
    if (pct < 50) return {clase: 'warn', texto: 'Amarillo', detalle: 'Abasto menor al 50%', pct};
    return {clase: 'ok', texto: 'Verde', detalle: 'Abasto de 50% o más', pct};
}
function paletaColorSemaforo(clase) {
    return clase === 'danger' ? paletaMaquinas.error : (clase === 'warn' ? paletaMaquinas.ambar : paletaMaquinas.verde);
}
function badgeAbasto(piezas, carriles) {
    const s = semaforoAbasto(piezas, carriles);
    return `<span class="badge ${s.clase}">${s.texto}</span><span class="subdato">${s.detalle} · ${Math.round(s.pct)}%</span>`;
}
function nombreMaquina(m) { return m.nombre_maquina || m.numero_serie || 'Unidad'; }
function fechaHora(valor) {
    if (!valor) return 'Sin fecha';
    const fecha = new Date(String(valor).replace(' ', 'T'));
    return Number.isNaN(fecha.getTime()) ? String(valor) : fecha.toLocaleString('es-MX', {day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit'});
}

async function cargar() {
    const boton = document.getElementById('btn-actualizar');
    boton.disabled = true;
    boton.querySelector('svg')?.classList.add('cargando');
    try {
        const res = await fetch('gobierno_api/centro_monitoreo.php', {headers:{'Accept':'application/json'}});
        const json = await res.json();
        if (!res.ok || !json.ok) throw new Error(json.error || 'No se pudo cargar la información.');
        estado.data = json.data;
        renderTodo();
        document.getElementById('ultima-actualizacion').textContent = 'Actualizado ' + new Date(json.data.generado_en).toLocaleTimeString('es-MX', {hour:'2-digit', minute:'2-digit'});
    } catch (error) {
        document.getElementById('ultima-actualizacion').textContent = error.message;
        ['tabla-maquinas','tabla-carriles'].forEach(id => document.getElementById(id).innerHTML = `<div class="vacio">${esc(error.message)}</div>`);
    } finally {
        boton.disabled = false;
        boton.querySelector('svg')?.classList.remove('cargando');
        iconos();
    }
}

function renderTodo() {
    prepararFiltrosGlobales(); renderExplorador(); renderGeneral(); renderMaquinas(); renderMedicamentos(); renderRecetas(); iconos();
}

function prepararFiltrosGlobales() {
    const select = document.getElementById('explorador-estado');
    const actual = select.value;
    const estados = [...new Set(estado.data.maquinas.items.map(m => String(m.estado_geo || '').trim()).filter(Boolean))].sort((a,b) => a.localeCompare(b, 'es'));
    select.innerHTML = '<option value="">Todos los estados</option>' + estados.map(x => `<option value="${esc(x)}">${esc(x)}</option>`).join('');
    if (estados.includes(actual)) select.value = actual;
}

function renderExplorador() {
    if (!estado.data) return;
    const q = document.getElementById('explorador-q').value.trim().toLowerCase();
    const conexion = document.getElementById('explorador-conexion').value;
    const estadoGeo = document.getElementById('explorador-estado').value;
    const items = estado.data.maquinas.items.filter(m => {
        const texto = [m.numero_serie,m.codigo_interno,m.nombre_maquina,m.nombre_ubicacion,m.clues,m.municipio,m.localidad,m.estado_geo].join(' ').toLowerCase();
        return (!q || texto.includes(q)) && (!conexion || m.estado_conexion === conexion) && (!estadoGeo || m.estado_geo === estadoGeo);
    });
    const cont = document.getElementById('explorador-lista');
    if (!items.length) {
        cont.innerHTML = '<span class="explorador-vacio">No se encontraron máquinas con estos filtros.</span>';
        return;
    }
    cont.innerHTML = items.map(m => `<button class="maquina-acceso" type="button" data-id="${m.id_maquina}" title="Abrir detalle de ${esc(nombreMaquina(m))}"><img class="maquina-acceso__icono" src="assets/img/maquina-principal-cliente.png" alt=""><span><b>${esc(nombreMaquina(m))}</b><small>${esc(m.numero_serie)} · ${esc(m.municipio || m.nombre_ubicacion || 'Sin ubicación')}</small></span><i class="punto ${m.estado_conexion === 'online' ? '' : 'off'}"></i></button>`).join('');
    cont.querySelectorAll('[data-id]').forEach(btn => btn.addEventListener('click', () => abrirDetalle(Number(btn.dataset.id))));
}

function renderGeneral() {
    const m = estado.data.maquinas;
    const r = m.resumen;
    document.getElementById('g-unidades').textContent = fmt.format(r.unidades);
    document.getElementById('g-online').textContent = fmt.format(r.online);
    document.getElementById('g-offline').textContent = fmt.format(r.offline);
    document.getElementById('g-esclavas').textContent = fmt.format(r.esclavas);
    const unidadesConAlerta = m.items.filter(x => x.estado_conexion !== 'online' || semaforoAbasto(x.stock.piezas, x.stock.carriles).clase !== 'ok').length;
    document.getElementById('g-alertas').textContent = fmt.format(unidadesConAlerta);
    document.getElementById('lista-online').textContent = fmt.format(r.online);
    document.getElementById('lista-offline').textContent = fmt.format(r.offline);
    const carrilesAtencion = m.items.reduce((s, x) => s + numero(x.stock.vacios) + numero(x.stock.bajos), 0);
    const piezas = m.items.reduce((s, x) => s + numero(x.stock.piezas), 0);
    const rojas = m.items.filter(x => semaforoAbasto(x.stock.piezas, x.stock.carriles).clase === 'danger').length;
    const amarillas = m.items.filter(x => semaforoAbasto(x.stock.piezas, x.stock.carriles).clase === 'warn').length;
    const verdes = m.items.filter(x => semaforoAbasto(x.stock.piezas, x.stock.carriles).clase === 'ok').length;
    document.getElementById('lista-carriles-alerta').textContent = fmt.format(carrilesAtencion);
    document.getElementById('lista-piezas').textContent = fmt.format(piezas) + ' piezas';
    document.getElementById('alerta-stock').textContent = `${fmt.format(verdes)} verde(s), ${fmt.format(amarillas)} amarilla(s) y ${fmt.format(rojas)} roja(s) por nivel de abasto.`;
    const rangos = estado.data.rangos_ambientales;
    const lecturasTemp = m.items.map(x => x.telemetria.temperatura).filter(x => x !== null);
    const tempFuera = lecturasTemp.filter(x => x < rangos.temperatura_min || x > rangos.temperatura_max).length;
    const lecturasHum = m.items.map(x => x.telemetria.humedad).filter(x => x !== null);
    const humFuera = lecturasHum.filter(x => x > rangos.humedad_max).length;
    document.getElementById('alerta-temperatura').textContent = lecturasTemp.length ? (tempFuera ? `${tempFuera} unidad(es) fuera del rango configurado de ${rangos.temperatura_min} a ${rangos.temperatura_max} °C.` : `${lecturasTemp.length} unidad(es) con lectura, todas dentro del rango configurado.`) : `Todavía no hay sensores reportando temperatura; rango preparado de ${rangos.temperatura_min} a ${rangos.temperatura_max} °C.`;
    document.getElementById('alerta-humedad').textContent = lecturasHum.length ? (humFuera ? `${humFuera} unidad(es) fuera del máximo configurado de ${rangos.humedad_max} % HR.` : `${lecturasHum.length} unidad(es) con lectura, todas dentro del máximo configurado.`) : `Todavía no hay sensores reportando humedad; máximo preparado de ${rangos.humedad_max} % HR.`;
    const pct = r.unidades ? Math.round(r.online * 100 / r.unidades) : 0;
    document.getElementById('pct-online').textContent = pct + '%';
    document.getElementById('anillo-online').style.setProperty('--online-pct', pct + '%');
    document.getElementById('texto-conectividad').textContent = `${r.online} de ${r.unidades} unidades principales reportan conexión reciente.`;
}

const mapaVista = {zoom: 1, x: 0, y: 0, arrastrando: false, inicioX: 0, inicioY: 0};
const proyectarMapa = ([lng, lat]) => [50 + (lng + 118.5) * 900 / 32.8, 55 + (33.2 - lat) * 540 / 19.5];
const anilloContiene = (punto, anillo) => {
    let dentro = false;
    for (let i = 0, j = anillo.length - 1; i < anillo.length; j = i++) {
        const cruza = ((anillo[i][1] > punto[1]) !== (anillo[j][1] > punto[1])) &&
            (punto[0] < (anillo[j][0] - anillo[i][0]) * (punto[1] - anillo[i][1]) / (anillo[j][1] - anillo[i][1]) + anillo[i][0]);
        if (cruza) dentro = !dentro;
    }
    return dentro;
};
const puntoEnEntidad = (punto, geometria) => {
    const poligonos = geometria.type === 'Polygon' ? [geometria.coordinates] : geometria.coordinates;
    return poligonos.some(poligono => anilloContiene(punto, poligono[0]) && !poligono.slice(1).some(hueco => anilloContiene(punto, hueco)));
};
const coordenadasEntidad = geometria => (geometria.type === 'Polygon' ? geometria.coordinates : geometria.coordinates.flat()).flat();
const rutaEntidad = geometria => {
    const poligonos = geometria.type === 'Polygon' ? [geometria.coordinates] : geometria.coordinates;
    return poligonos.map(poligono => poligono.map(anillo => anillo.map((p, i) => {
        const [x, y] = proyectarMapa(p);
        return `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`;
    }).join('') + 'Z').join('')).join('');
};
const centroEntidad = geometria => {
    const puntos = coordenadasEntidad(geometria).map(proyectarMapa);
    return [(Math.min(...puntos.map(p => p[0])) + Math.max(...puntos.map(p => p[0]))) / 2, (Math.min(...puntos.map(p => p[1])) + Math.max(...puntos.map(p => p[1]))) / 2];
};

function aplicarVistaMapa() {
    document.getElementById('mapa-escena').style.transform = `translate(${mapaVista.x}px, ${mapaVista.y}px) scale(${mapaVista.zoom})`;
}
function cambiarZoom(nuevo, focoX, focoY) {
    const canvas = document.getElementById('mapa-canvas');
    const zoom = Math.max(1, Math.min(5, nuevo));
    const fx = focoX ?? canvas.clientWidth / 2, fy = focoY ?? canvas.clientHeight / 2;
    const proporcion = zoom / mapaVista.zoom;
    mapaVista.x = fx - (fx - mapaVista.x) * proporcion;
    mapaVista.y = fy - (fy - mapaVista.y) * proporcion;
    mapaVista.zoom = zoom;
    aplicarVistaMapa();
}
function enfocarEntidad(geometria) {
    const canvas = document.getElementById('mapa-canvas');
    const puntos = coordenadasEntidad(geometria).map(proyectarMapa);
    const minX = Math.min(...puntos.map(p => p[0])), maxX = Math.max(...puntos.map(p => p[0]));
    const minY = Math.min(...puntos.map(p => p[1])), maxY = Math.max(...puntos.map(p => p[1]));
    const zoom = Math.max(1, Math.min(4.5, Math.min(820 / Math.max(1, maxX - minX), 500 / Math.max(1, maxY - minY))));
    mapaVista.zoom = zoom;
    mapaVista.x = canvas.clientWidth / 2 - ((minX + maxX) / 2 / 1000 * canvas.clientWidth) * zoom;
    mapaVista.y = canvas.clientHeight / 2 - ((minY + maxY) / 2 / 650 * canvas.clientHeight) * zoom;
    aplicarVistaMapa();
}

function renderMapa(entidades) {
    const colores = ['#d9e7e1', '#e8d8d5', '#ddd8e8', '#d9e2ed', '#e7dfc8'];
    document.getElementById('mapa-base').innerHTML = `<svg viewBox="0 0 1000 650" aria-hidden="true"><defs><filter id="sombra-estados" x="-15%" y="-15%" width="140%" height="145%"><feDropShadow dx="8" dy="12" stdDeviation="9" flood-color="#604a3d" flood-opacity=".24"/></filter></defs><g filter="url(#sombra-estados)">${entidades.map((e, i) => `<path class="mapa-estado" tabindex="0" role="button" aria-label="Acercar a ${esc(e.properties.nomgeo)}" data-estado="${i}" d="${rutaEntidad(e.geometry)}" fill="${colores[i % colores.length]}" fill-rule="evenodd"><title>${esc(e.properties.nomgeo)}</title></path>`).join('')}</g>${entidades.map(e => { const [x,y] = centroEntidad(e.geometry); return `<text class="mapa-etiqueta" x="${x.toFixed(1)}" y="${y.toFixed(1)}">${esc(e.properties.nom_abrev || e.properties.nomgeo)}</text>`; }).join('')}</svg>`;
    let semilla = 74219;
    const aleatorio = () => ((semilla = (semilla * 1664525 + 1013904223) >>> 0) / 4294967296);
    const demos = [];
    entidades.forEach((entidad, indice) => {
        const coords = coordenadasEntidad(entidad.geometry);
        const minLng = Math.min(...coords.map(p => p[0])), maxLng = Math.max(...coords.map(p => p[0]));
        const minLat = Math.min(...coords.map(p => p[1])), maxLat = Math.max(...coords.map(p => p[1]));
        const cantidad = 31 + (indice < 8 ? 1 : 0);
        let creados = 0;
        while (creados < cantidad) {
            const lng = minLng + aleatorio() * (maxLng - minLng), lat = minLat + aleatorio() * (maxLat - minLat);
            if (!puntoEnEntidad([lng, lat], entidad.geometry)) continue;
            const [x, y] = proyectarMapa([lng, lat]);
            const i = demos.length;
            demos.push({nombre: entidad.properties.nomgeo, x, y, lat, lng, online: (i * 37) % 100 < 84});
            creados++;
        }
    });
    document.getElementById('mapa-puntos').innerHTML = demos.map((m, i) => {
        const etiqueta = `${m.nombre} · Unidad demo ${String(i + 1).padStart(4, '0')}`;
        return `<a class="mapa-punto ${m.online ? 'online' : ''}" href="https://www.google.com/maps?q=${m.lat.toFixed(5)},${m.lng.toFixed(5)}" target="_blank" rel="noopener" data-etiqueta="${esc(etiqueta)}" aria-label="Ver ubicación de ${esc(etiqueta)}" style="left:${(m.x / 10).toFixed(2)}%;top:${(m.y / 6.5).toFixed(2)}%"></a>`;
    }).join('');
    const etiquetaEstado = document.getElementById('mapa-estado-activo');
    const mostrarEstado = entidad => { etiquetaEstado.innerHTML = `${esc(entidad.properties.nomgeo)}<small>Selecciona para acercar</small>`; };
    const limpiarEstado = () => { etiquetaEstado.innerHTML = 'República Mexicana<small>32 entidades federativas</small>'; };
    document.querySelectorAll('.mapa-estado').forEach(path => {
        const entidad = entidades[Number(path.dataset.estado)];
        path.addEventListener('mouseenter', () => mostrarEstado(entidad));
        path.addEventListener('mouseleave', limpiarEstado);
        path.addEventListener('focus', () => mostrarEstado(entidad));
        path.addEventListener('blur', limpiarEstado);
        path.addEventListener('click', () => { mostrarEstado(entidad); enfocarEntidad(entidad.geometry); });
        path.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); path.click(); } });
    });
    document.getElementById('mapa-conteo').textContent = `${fmt.format(demos.length)} ubicaciones · 32 entidades`;
}

async function cargarMapaBase() {
    try {
        const geojson = await fetch('assets/data/mexico-estados.json').then(r => {
            if (!r.ok) throw new Error('No se pudo cargar el mapa');
            return r.json();
        });
        estado.entidadesMapa = geojson.features || [];
        renderMapa(estado.entidadesMapa);
    } catch (error) {
        document.getElementById('mapa-base').innerHTML = '<span class="vacio">Mapa temporalmente no disponible.</span>';
    }
}

function maquinasFiltradas() {
    if (!estado.data) return [];
    const q = document.getElementById('buscar-maquina').value.trim().toLowerCase();
    const conexion = document.getElementById('filtro-conexion').value;
    return estado.data.maquinas.items.filter(m => {
        const texto = [m.numero_serie,m.codigo_interno,m.nombre_maquina,m.nombre_ubicacion,m.municipio,m.estado_geo].join(' ').toLowerCase();
        return (!q || texto.includes(q)) && (!conexion || m.estado_conexion === conexion);
    });
}

function renderGraficasMaquinas(items) {
    estado.graficasMaquinas.forEach(g => g.destroy());
    estado.graficasMaquinas = [];
    const etiquetas = items.slice(0, 12).map(m => m.numero_serie || nombreMaquina(m));
    estado.graficasMaquinas.push(new Chart(document.getElementById('grafica-maquinas-conexion'), {
        type: 'doughnut',
        data: {labels: ['En línea', 'Sin conexión'], datasets: [{data: [items.filter(m => m.estado_conexion === 'online').length, items.filter(m => m.estado_conexion !== 'online').length], backgroundColor: [paletaMaquinas.verde, paletaMaquinas.error], hoverBackgroundColor: ['#327762', '#AC4D59'], borderColor: paletaMaquinas.borde, borderWidth: 3, hoverOffset: 5}]},
        options: {responsive: true, maintainAspectRatio: false, cutout: '68%', animation: animacionGrafica, plugins: {legend: {position: 'bottom', labels: {usePointStyle: true, boxWidth: 7, color: paletaMaquinas.texto, font: {size: 9}}}}}
    }));
    const visibles = items.slice(0, 12);
    estado.graficasMaquinas.push(new Chart(document.getElementById('grafica-maquinas-stock'), {
        type: 'bar',
        data: {labels: etiquetas, datasets: [{label: 'Abasto %', data: visibles.map(m => Math.round(porcentajeAbasto(m.stock.piezas, m.stock.carriles))), backgroundColor: visibles.map(m => paletaColorSemaforo(semaforoAbasto(m.stock.piezas, m.stock.carriles).clase)), hoverBackgroundColor: visibles.map(m => paletaColorSemaforo(semaforoAbasto(m.stock.piezas, m.stock.carriles).clase)), borderRadius: 4}]},
        options: {responsive: true, maintainAspectRatio: false, animation: animacionGrafica, plugins: {legend: {display: false}}, scales: {x: {grid: {display: false}, ticks: {color: paletaMaquinas.texto, font: {size: 8}}}, y: {beginAtZero: true, suggestedMax: 100, max: 100, grid: {color: paletaMaquinas.rejilla}, ticks: {precision: 0, callback: v => v + '%', color: paletaMaquinas.texto, font: {size: 8}}}}}
    }));
    estado.graficasMaquinas.push(new Chart(document.getElementById('grafica-maquinas-ambiente'), {
        type: 'bar',
        data: {labels: etiquetas, datasets: [{label: 'Temperatura °C', data: visibles.map(m => m.telemetria.temperatura), backgroundColor: paletaMaquinas.temperatura, hoverBackgroundColor: '#9F5C4F', borderRadius: 4, yAxisID: 'y'}, {label: 'Humedad %', data: visibles.map(m => m.telemetria.humedad), backgroundColor: paletaMaquinas.humedad, hoverBackgroundColor: '#407C90', borderRadius: 4, yAxisID: 'y1'}]},
        options: {responsive: true, maintainAspectRatio: false, animation: animacionGrafica, plugins: {legend: {position: 'bottom', labels: {usePointStyle: true, boxWidth: 7, color: paletaMaquinas.texto, font: {size: 9}}}}, scales: {x: {grid: {display: false}, ticks: {color: paletaMaquinas.texto, font: {size: 8}}}, y: {beginAtZero: false, suggestedMin: 15, suggestedMax: 20, position: 'left', grid: {color: paletaMaquinas.rejilla}, ticks: {color: paletaMaquinas.temperatura, font: {size: 8}}}, y1: {beginAtZero: true, suggestedMax: 60, position: 'right', grid: {display: false}, ticks: {color: paletaMaquinas.humedad, font: {size: 8}}}}}
    }));
}

function renderMaquinas() {
    const items = maquinasFiltradas();
    document.getElementById('conteo-maquinas').textContent = `${items.length} unidades`;
    renderGraficasMaquinas(items);
    if (!items.length) { document.getElementById('tabla-maquinas').innerHTML = '<div class="vacio">No hay unidades que coincidan con la búsqueda.</div>'; return; }
    const rangos = estado.data.rangos_ambientales;
    document.getElementById('tabla-maquinas').innerHTML = `<table><thead><tr><th>Unidad principal</th><th>Conexión</th><th>Extensiones</th><th>Temperatura</th><th>Humedad</th><th>Stock</th><th>Semáforo</th><th></th></tr></thead><tbody>${items.map(m => {
        const pct = Math.round(porcentajeAbasto(m.stock.piezas, m.stock.carriles));
        return `<tr data-id="${m.id_maquina}"><td><div class="tabla-maquina-identidad"><img class="tabla-maquina-imagen" src="assets/img/maquina-principal-cliente.png" alt="Abrir detalle de ${esc(nombreMaquina(m))}"><span><span class="principal-serie">${esc(nombreMaquina(m))}</span><span class="subdato">${esc(m.numero_serie)} · ${esc(m.nombre_ubicacion || m.municipio || 'Sin ubicación')}</span></span></div></td><td>${badgeConexion(m.estado_conexion)}<span class="subdato">Último latido: ${esc(m.ultima_conexion || 'Sin reporte')}</span></td><td><b>${m.esclavas.length}</b><span class="subdato">vinculadas</span></td><td>${estadoAmbiental(m.telemetria.temperatura, rangos.temperatura_min, rangos.temperatura_max, '°C', m.telemetria.demo)}</td><td>${estadoAmbiental(m.telemetria.humedad, 0, rangos.humedad_max, '%', m.telemetria.demo)}</td><td><b>${fmt.format(numero(m.stock.piezas))}</b><span class="subdato">${m.stock.carriles} carriles · ${pct}%</span></td><td>${badgeAbasto(m.stock.piezas, m.stock.carriles)}</td><td><i data-lucide="chevron-right"></i></td></tr>`;
    }).join('')}</tbody></table>`;
    document.querySelectorAll('#tabla-maquinas tr[data-id]').forEach(tr => tr.addEventListener('click', () => abrirDetalle(Number(tr.dataset.id))));
    iconos();
}

function renderMedicamentos() {
    const d = estado.data.medicamentos, r = d.resumen;
    ['piezas','productos','carriles','bajos','vacios'].forEach(k => document.getElementById('m-' + k).textContent = fmt.format(numero(r[k])));
    renderCarriles();
    const max = Math.max(1, ...d.rotacion.map(x => numero(x.unidades_30d)));
    document.getElementById('ranking-medicamentos').innerHTML = d.rotacion.length ? d.rotacion.map((x,i) => `<li><div class="ranking-fila"><b>${String(i+1).padStart(2,'0')} · ${esc(x.nombre)}</b><strong>${fmt.format(numero(x.unidades_30d))} pzas.</strong></div><div class="ranking-barra"><span style="width:${numero(x.unidades_30d)*100/max}%"></span></div><span class="subdato">${esc(x.codigo_barras || 'Sin código')} · ${x.maquinas} máquina(s)</span></li>`).join('') : '<li class="vacio">Aún no hay movimientos registrados.</li>';

    estado.graficasMedicamentos.forEach(g => g.destroy());
    estado.graficasMedicamentos = [];
    const disponibles = Math.max(0, numero(r.carriles) - numero(r.bajos) - numero(r.vacios));
    estado.graficasMedicamentos.push(new Chart(document.getElementById('grafica-medicamentos-condicion'), {
        type: 'doughnut',
        data: {labels:['Verde','Amarillo','Rojo'], datasets:[{data:[disponibles,numero(r.bajos),numero(r.vacios)], backgroundColor:['#0b6b5d','#bc955c','#b3263d'], borderWidth:0}]},
        options: {responsive:true, maintainAspectRatio:false, cutout:'66%', animation:animacionGrafica, plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,font:{size:9}}}}}
    }));
    const rotacion = (d.rotacion || []).slice(0, 7);
    estado.graficasMedicamentos.push(new Chart(document.getElementById('grafica-medicamentos-rotacion'), {
        type:'bar', data:{labels:rotacion.map(x=>etiquetaCorta(x.nombre)),datasets:[{label:'Piezas',data:rotacion.map(x=>numero(x.unidades_30d)),backgroundColor:'#691c32',borderRadius:2}]},
        options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,animation:animacionGrafica,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,grid:{color:'#eee9e3'},ticks:{precision:0,font:{size:8}}},y:{grid:{display:false},ticks:{font:{size:8}}}}}
    }));
    const porMaquina = (d.por_maquina || []).slice(0, 10);
    estado.graficasMedicamentos.push(new Chart(document.getElementById('grafica-medicamentos-maquinas'), {
        type:'bar', data:{labels:porMaquina.map(x=>`${x.rol_maquina == 1 ? 'P' : 'E'} · ${x.numero_serie}`),datasets:[{label:'Piezas',data:porMaquina.map(x=>numero(x.piezas)),backgroundColor:'#257f72',yAxisID:'y'},{label:'Amarillo / rojo',data:porMaquina.map(x=>numero(x.bajos)+numero(x.vacios)),backgroundColor:'#bc955c',yAxisID:'y1'}]},
        options:{responsive:true,maintainAspectRatio:false,animation:animacionGrafica,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,font:{size:8}}}},scales:{x:{grid:{display:false},ticks:{font:{size:7},maxRotation:45,minRotation:45}},y:{beginAtZero:true,position:'left',grid:{color:'#eee9e3'},ticks:{precision:0,font:{size:8}}},y1:{beginAtZero:true,position:'right',grid:{display:false},ticks:{precision:0,font:{size:8}}}}}
    }));
}

function renderCarriles() {
    if (!estado.data) return;
    const q = document.getElementById('buscar-carril').value.trim().toLowerCase();
    const items = estado.data.medicamentos.carriles.filter(x => [x.producto,x.numero_serie,x.nombre_ubicacion,x.codigo_barras].join(' ').toLowerCase().includes(q));
    document.getElementById('tabla-carriles').innerHTML = items.length ? `<table><thead><tr><th>Máquina / carril</th><th>Medicamento</th><th>Existencia</th><th>Lote / caducidad</th><th>Semáforo</th></tr></thead><tbody>${items.map(x => {
        const cant = numero(x.cantidad_actual), semaforo = semaforoAbasto(cant, 1);
        return `<tr><td><b>${esc(x.numero_serie)}</b><span class="subdato">Carril ${esc(x.numero_carril)}</span></td><td>${esc(x.producto || 'Sin producto')}<span class="subdato">${esc(x.codigo_barras || '')}</span></td><td><b>${fmt.format(cant)} piezas</b><div class="barra-stock"><span class="${semaforo.clase}" style="width:${Math.round(semaforo.pct)}%"></span></div></td><td>${esc(x.numero_lote || 'Sin lote')}<span class="subdato">${esc(x.fecha_caducidad || 'Sin fecha')}</span></td><td>${badgeAbasto(cant, 1)}</td></tr>`;
    }).join('')}</tbody></table>` : '<div class="vacio">No hay carriles que coincidan con la búsqueda.</div>';
}

function renderRecetas() {
    const d = estado.data.recetas, r = d.resumen;
    estado.graficasRecetas.forEach(g => g.destroy());
    estado.graficasRecetas = [];
    document.getElementById('r-total').textContent = fmt.format(numero(r.total_30d));
    document.getElementById('r-entregadas').textContent = fmt.format(numero(r.entregadas));
    document.getElementById('r-pendientes').textContent = fmt.format(numero(r.pendientes));
    document.getElementById('r-proceso').textContent = fmt.format(numero(r.en_proceso));
    document.getElementById('r-incidencias').textContent = fmt.format(numero(r.incidencias));
    const max = Math.max(1, ...d.maquinas.map(x => numero(x.recetas)));
    document.getElementById('ranking-recetas').innerHTML = d.maquinas.length ? d.maquinas.map((x,i) => `<li><div class="ranking-fila"><b>${String(i+1).padStart(2,'0')} · ${esc(x.numero_serie)}</b><strong>${fmt.format(numero(x.recetas))} recetas</strong></div><div class="ranking-barra"><span style="width:${numero(x.recetas)*100/max}%"></span></div><span class="subdato">${esc(x.nombre_ubicacion || 'Sin ubicación')} · ${fmt.format(numero(x.piezas))} piezas</span></li>`).join('') : '<li class="vacio">Aún no hay recetas en el periodo.</li>';

    const recientes = d.recientes || [];
    document.getElementById('conteo-recetas-recientes').textContent = `${recientes.length} ${recientes.length === 1 ? 'entrega' : 'entregas'}`;
    document.getElementById('tabla-recetas-recientes').innerHTML = recientes.length ? `<table><thead><tr><th>Receta</th><th>Paciente</th><th>Unidad</th><th>Entrega</th><th>Dispensación</th><th></th></tr></thead><tbody>${recientes.map(receta => {
        const items = receta.items || [];
        const folio = String(receta.folio || receta.id_receta || 'Sin folio');
        return `<tr class="fila-receta" tabindex="0" role="button" aria-expanded="false" aria-controls="receta-detalle-${receta.id_receta}" data-receta="${receta.id_receta}"><td><span class="principal-serie">${esc(folio.slice(0, 8).toUpperCase())}</span><span class="subdato">Folio de entrega</span></td><td><b>${esc(receta.nombre_paciente || 'No especificado')}</b><span class="subdato">${esc(receta.medico_solicita || 'Médico no registrado')}</span></td><td><b>${esc(receta.numero_serie)}</b><span class="subdato">${esc(receta.nombre_ubicacion || 'Sin ubicación')}</span></td><td>${esc(fechaHora(receta.fecha_entregada || receta.fecha_creacion))}</td><td><span class="badge ok">${fmt.format(numero(receta.piezas))} piezas</span><span class="subdato">${fmt.format(numero(receta.medicamentos))} renglones</span></td><td><i data-lucide="chevron-down"></i></td></tr><tr class="receta-detalle" id="receta-detalle-${receta.id_receta}" hidden><td colspan="6"><div class="receta-detalle-interior"><div class="receta-detalle-titulo">Medicamentos entregados</div>${items.length ? `<div class="receta-items">${items.map(item => `<div class="receta-item"><b>${esc(item.nombre || 'Medicamento sin nombre')}</b><span>${fmt.format(numero(item.cantidad_entregada))} entregadas de ${fmt.format(numero(item.cantidad_solicitada))} solicitadas<br>${esc(item.numero_serie || receta.numero_serie)} · Carril ${esc(item.numero_carril || '—')} · ${esc(item.codigo_barras || 'Sin código')}</span></div>`).join('')}</div>` : '<div class="vacio">La receta no tiene renglones de medicamento disponibles.</div>'}</div></td></tr>`;
    }).join('')}</tbody></table>` : '<div class="vacio">Todavía no hay recetas entregadas para las unidades asignadas.</div>';
    document.querySelectorAll('.fila-receta').forEach(fila => {
        const alternar = () => {
            const detalle = document.getElementById(`receta-detalle-${fila.dataset.receta}`);
            const abrir = fila.getAttribute('aria-expanded') !== 'true';
            fila.setAttribute('aria-expanded', String(abrir));
            detalle.hidden = !abrir;
        };
        fila.addEventListener('click', alternar);
        fila.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); alternar(); } });
    });

    const medicamentosTop = d.medicamentos_top || [];
    const maxMedicamento = Math.max(1, ...medicamentosTop.map(x => numero(x.unidades)));
    document.getElementById('ranking-medicamentos-recetas').innerHTML = medicamentosTop.length ? medicamentosTop.map((x,i) => `<li><div class="ranking-fila"><b>${String(i+1).padStart(2,'0')} · ${esc(x.nombre)}</b><strong>${fmt.format(numero(x.unidades))} pzas.</strong></div><div class="ranking-barra"><span style="width:${numero(x.unidades)*100/maxMedicamento}%"></span></div><span class="subdato">${fmt.format(numero(x.recetas))} receta(s) · ${esc(x.codigo_barras || 'Sin código')}</span></li>`).join('') : '<li class="vacio">Aún no hay medicamentos dispensados en recetas entregadas.</li>';
    estado.graficasRecetas.push(new Chart(document.getElementById('grafica-recetas-estados'), {
        type:'doughnut', data:{labels:['Entregadas','Pendientes','En proceso','Incidencias'],datasets:[{data:[numero(r.entregadas),numero(r.pendientes),numero(r.en_proceso),numero(r.incidencias)],backgroundColor:['#0b6b5d','#bc955c','#48708f','#b3263d'],borderWidth:0}]},
        options:{responsive:true,maintainAspectRatio:false,cutout:'66%',animation:animacionGrafica,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,font:{size:8}}}}}
    }));
    const maquinasGrafica = (d.maquinas || []).slice(0, 9);
    estado.graficasRecetas.push(new Chart(document.getElementById('grafica-recetas-maquinas'), {
        type:'bar', data:{labels:maquinasGrafica.map(x=>x.numero_serie),datasets:[{label:'Entregadas',data:maquinasGrafica.map(x=>numero(x.entregadas)),backgroundColor:'#257f72'},{label:'Pendientes / proceso',data:maquinasGrafica.map(x=>Math.max(0,numero(x.recetas)-numero(x.entregadas)-numero(x.incidencias))),backgroundColor:'#bc955c'},{label:'Incidencias',data:maquinasGrafica.map(x=>numero(x.incidencias)),backgroundColor:'#b3263d'}]},
        options:{responsive:true,maintainAspectRatio:false,animation:animacionGrafica,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,font:{size:8}}}},scales:{x:{stacked:true,grid:{display:false},ticks:{font:{size:7},maxRotation:45,minRotation:45}},y:{stacked:true,beginAtZero:true,grid:{color:'#eee9e3'},ticks:{precision:0,font:{size:8}}}}}
    }));
    estado.graficasRecetas.push(new Chart(document.getElementById('grafica-recetas-medicamentos'), {
        type:'bar', data:{labels:medicamentosTop.slice(0,7).map(x=>etiquetaCorta(x.nombre)),datasets:[{label:'Piezas entregadas',data:medicamentosTop.slice(0,7).map(x=>numero(x.unidades)),backgroundColor:'#691c32',borderRadius:2}]},
        options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,animation:animacionGrafica,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,grid:{color:'#eee9e3'},ticks:{precision:0,font:{size:8}}},y:{grid:{display:false},ticks:{font:{size:8}}}}}
    }));
    estado.graficasRecetas.push(new Chart(document.getElementById('grafica-recetas'), {type:'line',data:{labels:d.tendencia.map(x => x.dia.slice(5)),datasets:[{label:'Creadas',data:d.tendencia.map(x=>numero(x.recetas)),borderColor:'#691c32',backgroundColor:'rgba(105,28,50,.08)',fill:true,tension:.35,borderWidth:2,pointRadius:2},{label:'Entregadas',data:d.tendencia.map(x=>numero(x.entregadas)),borderColor:'#0b6b5d',backgroundColor:'transparent',tension:.35,borderWidth:2,pointRadius:2}]},options:{responsive:true,maintainAspectRatio:false,animation:animacionGrafica,plugins:{legend:{position:'bottom',labels:{usePointStyle:true,boxWidth:7,color:'#625e5b',font:{size:10}}}},scales:{x:{grid:{display:false},ticks:{color:'#766f69',font:{size:9}}},y:{beginAtZero:true,grid:{color:'#eee9e3'},ticks:{precision:0,color:'#766f69',font:{size:9}}}}}}));
}

async function abrirDetalle(id) {
    const principal = estado.data.maquinas.items.find(x => Number(x.id_maquina) === Number(id));
    if (!principal) return;
    const fondo = document.getElementById('drawer-fondo');
    fondo.classList.add('abierto');
    fondo.setAttribute('aria-hidden','false');
    document.body.style.overflow='hidden';
    estado.detalleEquipoActual = null;
    await mostrarDetalleEquipo(principal, principal.id_maquina, false);
}

function cambiarDetalleEquipo(principal, idEquipo) {
    if (Number(estado.detalleEquipoActual) === Number(idEquipo)) return;
    clearTimeout(estado.detalleCambioTimer);
    estado.detalleSolicitud = numero(estado.detalleSolicitud) + 1;
    const expediente = document.getElementById('expediente-equipo');
    if (!expediente || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        mostrarDetalleEquipo(principal, idEquipo, false);
        return;
    }
    expediente.classList.add('hoja-salida');
    estado.detalleCambioTimer = setTimeout(() => mostrarDetalleEquipo(principal, idEquipo, true), 215);
}

async function mostrarDetalleEquipo(principal, idEquipo, animarEntrada = true) {
    const equipos = [principal, ...(principal.esclavas || [])];
    const equipo = equipos.find(x => Number(x.id_maquina) === Number(idEquipo));
    if (!equipo) return;
    const esPrincipal = Number(equipo.id_maquina) === Number(principal.id_maquina);
    const rol = esPrincipal ? 'Máquina principal' : 'Máquina esclava';
    const imagen = esPrincipal ? 'assets/img/maquina-principal-cliente.png' : 'assets/img/maquina-esclava-cliente.png';
    estado.detalleEquipoActual = Number(equipo.id_maquina);
    document.getElementById('drawer-titulo').textContent = nombreMaquina(equipo);
    document.getElementById('drawer-subtitulo').textContent = `${rol} · ${equipo.numero_serie} · ${principal.nombre_ubicacion || principal.municipio || 'Ubicación sin registrar'}`;
    const r = estado.data.rangos_ambientales;
    estado.graficasDetalle.forEach(g => g.destroy());
    estado.graficasDetalle = [];
    document.getElementById('drawer-cuerpo').innerHTML = `<div class="selector-equipos" aria-label="Seleccionar equipo de la unidad">${equipos.map(x => { const principalOEsclava = Number(x.id_maquina) === Number(principal.id_maquina); return `<button class="equipo-selector ${Number(x.id_maquina) === Number(equipo.id_maquina) ? 'activo' : ''}" type="button" data-equipo="${x.id_maquina}"><img src="${principalOEsclava ? 'assets/img/maquina-principal-cliente.png' : 'assets/img/maquina-esclava-cliente.png'}" alt=""><span><b>${principalOEsclava ? 'Principal' : 'Esclava'}</b><small>${esc(x.numero_serie)}</small></span></button>`; }).join('')}</div><div class="expediente-equipo" id="expediente-equipo"><div class="equipo-visual"><div class="${esPrincipal ? 'equipo-visual__principal' : 'equipo-visual__esclava'}"><img src="${imagen}" alt="${rol}"><div class="equipo-visual__pie"><b>${rol}</b><span>${esc(equipo.numero_serie)}</span></div></div></div><div class="detalle-grid"><div><span>Conectividad</span><b>${equipo.estado_conexion === 'online' ? 'En línea' : 'Sin conexión reciente'}</b></div><div><span>Último latido</span><b id="detalle-ultimo-latido">Consultando</b></div><div><span>Inventario del equipo</span><b id="detalle-total-stock">Consultando</b></div><div><span>Tipo de equipo</span><b>${rol}</b></div></div><div class="ambiental"><div class="lectura"><span class="lbl">Temperatura actual</span><span class="valor" id="detalle-temperatura">Consultando</span><small>Rango ${r.temperatura_min}–${r.temperatura_max} °C</small></div><div class="lectura"><span class="lbl">Humedad relativa</span><span class="valor" id="detalle-humedad">Consultando</span><small>Máximo ${r.humedad_max} % HR</small></div></div><div class="detalle-graficas"><section class="detalle-panel"><h3>Temperatura</h3><p>Histórico exclusivo de este equipo</p><div class="grafica"><canvas id="grafica-detalle-temperatura"></canvas></div></section><section class="detalle-panel"><h3>Humedad relativa</h3><p>Comportamiento exclusivo de este equipo</p><div class="grafica"><canvas id="grafica-detalle-humedad"></canvas></div></section><section class="detalle-panel"><h3>Condición del inventario</h3><p>Carriles de la máquina seleccionada</p><div class="grafica"><canvas id="grafica-detalle-stock"></canvas></div></section><section class="detalle-panel"><h3>Medicamentos con mayor salida</h3><p>Salidas de esta máquina en los últimos 30 días</p><div class="grafica"><canvas id="grafica-detalle-salidas"></canvas></div></section></div><section class="seccion-detalle"><h3>Stock por carril de ${esc(equipo.numero_serie)}</h3><div class="tabla-wrap" id="detalle-stock"><div class="vacio cargando">Consultando inventario</div></div></section><section class="seccion-detalle"><h3>Especificaciones del equipo</h3><div class="tabla-wrap"><table><tbody><tr><th>Número de serie</th><td><b>${esc(equipo.numero_serie)}</b></td></tr><tr><th>Código interno</th><td>${esc(equipo.codigo_interno || '—')}</td></tr><tr><th>Versión instalada</th><td>${esc(equipo.version_app || '—')}</td></tr><tr><th>Tipo de conexión</th><td>${esc(equipo.tipo_conexion || '—')}</td></tr><tr><th>Carriles configurados</th><td>${fmt.format(numero(equipo.numero_carriles))}</td></tr></tbody></table></div></section><section class="seccion-detalle"><h3>Ubicación</h3><p style="font-size:11px;color:var(--suave);line-height:1.6">${esc([principal.direccion,principal.localidad,principal.municipio,principal.estado_geo].filter(Boolean).join(', ') || 'Sin domicilio registrado')}<br>CLUES: ${esc(principal.clues || 'No registrada')} · Nivel: ${esc(principal.nivel_atencion || 'No registrado')}</p></section></div>`;
    [
        ['.detalle-grid > div:nth-child(1)', 'wifi'],
        ['.detalle-grid > div:nth-child(2)', 'heart-pulse'],
        ['.detalle-grid > div:nth-child(3)', 'package-open'],
        ['.detalle-grid > div:nth-child(4)', 'cpu'],
        ['.lectura:nth-child(1)', 'thermometer'],
        ['.lectura:nth-child(2)', 'droplets'],
    ].forEach(([selector, icono]) => document.querySelector(selector)?.insertAdjacentHTML('afterbegin', `<i data-lucide="${icono}" aria-hidden="true"></i>`));
    ['thermometer', 'droplets', 'chart-no-axes-column-increasing', 'pill'].forEach((icono, indice) => {
        document.querySelector(`.detalle-panel:nth-child(${indice + 1}) h3`)?.insertAdjacentHTML('afterbegin', `<i data-lucide="${icono}" aria-hidden="true"></i>`);
    });
    document.querySelectorAll('.equipo-selector').forEach(btn => btn.addEventListener('click', () => cambiarDetalleEquipo(principal, Number(btn.dataset.equipo))));
    const expediente = document.getElementById('expediente-equipo');
    if (animarEntrada && expediente) {
        expediente.classList.add('hoja-entrada');
        setTimeout(() => expediente.classList.remove('hoja-entrada'), 340);
    }
    iconos();
    estado.detalleSolicitud = numero(estado.detalleSolicitud) + 1;
    const solicitud = estado.detalleSolicitud;
    try {
        const res = await fetch(`gobierno_api/detalle_equipo.php?id_maquina=${equipo.id_maquina}`);
        const json = await res.json();
        if (!res.ok || !json.ok) throw new Error(json.error || 'No se pudo consultar el equipo.');
        if (solicitud !== estado.detalleSolicitud) return;
        renderDetalleOperativo(json.data);
    } catch (e) {
        if (solicitud !== estado.detalleSolicitud) return;
        renderDetalleOperativo({historial_ambiental: [], stock: [], medicamentos_salida: [], ultimo_latido: null, ambiental_demo: false});
    }
}

function renderDetalleOperativo(data) {
    const historial = data.historial_ambiental || [];
    const etiquetas = historial.map(x => new Date(String(x.fecha).replace(' ', 'T')).toLocaleString('es-MX', {day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit'}));
    const crearLinea = (id, etiqueta, valores, color, sugerido) => {
        const canvas = document.getElementById(id);
        const utiles = valores.filter(v => v !== null && v !== undefined);
        if (!canvas || !utiles.length) {
            if (canvas) canvas.parentElement.innerHTML = '<div class="vacio">Sin lecturas reportadas.</div>';
            return;
        }
        estado.graficasDetalle.push(new Chart(canvas, {type:'line', data:{labels:etiquetas, datasets:[{label:etiqueta, data:valores, borderColor:color, backgroundColor:color + '1F', fill:true, tension:.36, spanGaps:true, borderWidth:2.5, pointRadius:1.5, pointHoverRadius:5, pointBackgroundColor:paletaMaquinas.borde, pointBorderColor:color, pointBorderWidth:2}]}, options:{responsive:true, maintainAspectRatio:false, animation:animacionGrafica, interaction:{intersect:false,mode:'index'}, plugins:{legend:{display:false}}, scales:{x:{display:false}, y:{beginAtZero:false, suggestedMax:sugerido, grid:{color:paletaMaquinas.rejilla}, ticks:{color:paletaMaquinas.texto,font:{size:8}}}}}}));
    };
    crearLinea('grafica-detalle-temperatura', 'Temperatura °C', historial.map(x => x.temperatura), paletaMaquinas.temperatura, 20);
    crearLinea('grafica-detalle-humedad', 'Humedad %', historial.map(x => x.humedad), paletaMaquinas.humedad, 60);
    const ultimaLectura = historial[historial.length - 1] || {};
    document.getElementById('detalle-temperatura').textContent = ultimaLectura.temperatura == null ? 'Sin lectura' : `${ultimaLectura.temperatura} °C`;
    document.getElementById('detalle-humedad').textContent = ultimaLectura.humedad == null ? 'Sin lectura' : `${ultimaLectura.humedad} %`;

    const stock = data.stock || [];
    const disponibles = stock.filter(x => numero(x.cantidad_actual) >= 5).length;
    const bajos = stock.filter(x => numero(x.cantidad_actual) > 0 && numero(x.cantidad_actual) < 5).length;
    const vacios = stock.filter(x => numero(x.cantidad_actual) === 0).length;
    const canvasStock = document.getElementById('grafica-detalle-stock');
    if (stock.length) {
        estado.graficasDetalle.push(new Chart(canvasStock, {type:'doughnut', data:{labels:['Verde','Amarillo','Rojo'], datasets:[{data:[disponibles,bajos,vacios], backgroundColor:[paletaMaquinas.verde,paletaMaquinas.ambar,paletaMaquinas.error], borderColor:paletaMaquinas.borde, borderWidth:3, hoverOffset:5}]}, options:{responsive:true, maintainAspectRatio:false, cutout:'64%', animation:animacionGrafica, plugins:{legend:{position:'bottom', labels:{usePointStyle:true, boxWidth:7, color:paletaMaquinas.texto, font:{size:8}}}}}}));
    } else {
        canvasStock.parentElement.innerHTML = '<div class="vacio">Sin carriles configurados en este equipo.</div>';
    }

    const salidas = data.medicamentos_salida || [];
    const canvasSalidas = document.getElementById('grafica-detalle-salidas');
    if (salidas.length) {
        estado.graficasDetalle.push(new Chart(canvasSalidas, {type:'bar', data:{labels:salidas.slice(0,7).map(x=>x.nombre), datasets:[{label:'Unidades', data:salidas.slice(0,7).map(x=>numero(x.unidades)), backgroundColor:paletaMaquinas.azul, hoverBackgroundColor:'#2F6995', borderRadius:4}]}, options:{indexAxis:'y', responsive:true, maintainAspectRatio:false, animation:animacionGrafica, plugins:{legend:{display:false}}, scales:{x:{beginAtZero:true, grid:{color:paletaMaquinas.rejilla}, ticks:{precision:0,color:paletaMaquinas.texto,font:{size:8}}}, y:{grid:{display:false}, ticks:{color:paletaMaquinas.texto,font:{size:8}}}}}}));
    } else {
        canvasSalidas.parentElement.innerHTML = '<div class="vacio">Sin salidas registradas en 30 días.</div>';
    }

    document.getElementById('detalle-ultimo-latido').textContent = data.ultimo_latido || 'Sin reporte';
    document.getElementById('detalle-total-stock').textContent = `${fmt.format(stock.reduce((total, x) => total + numero(x.cantidad_actual), 0))} piezas`;
    document.getElementById('detalle-stock').innerHTML = stock.length ? `<table><thead><tr><th>Equipo</th><th>Carril</th><th>Medicamento</th><th>Existencia</th><th>Semáforo</th><th>Lote / caducidad</th></tr></thead><tbody>${stock.map(x => `<tr><td><b>${esc(x.numero_serie)}</b></td><td>${esc(x.numero_carril)}</td><td>${esc(x.producto || 'Sin producto')}<span class="subdato">${esc(x.codigo_barras || '')}</span></td><td><b>${fmt.format(numero(x.cantidad_actual))} piezas</b></td><td>${badgeAbasto(x.cantidad_actual, 1)}</td><td>${esc(x.numero_lote || 'Sin lote')}<span class="subdato">${esc(x.fecha_caducidad || 'Sin fecha')}</span></td></tr>`).join('')}</tbody></table>` : '<div class="vacio">Esta unidad todavía no tiene carriles configurados.</div>';
}

function cerrarDetalle() { clearTimeout(estado.detalleCambioTimer); estado.detalleSolicitud = numero(estado.detalleSolicitud) + 1; estado.detalleEquipoActual = null; const f=document.getElementById('drawer-fondo'); f.classList.remove('abierto'); f.setAttribute('aria-hidden','true'); document.body.style.overflow=''; }
document.querySelectorAll('.tab').forEach(btn => btn.addEventListener('click', () => {
    document.querySelectorAll('.tab').forEach(x => x.classList.toggle('activo', x === btn));
    const vista = document.getElementById('vista-' + btn.dataset.vista);
    document.querySelectorAll('.vista').forEach(x => x.classList.toggle('activa', x === vista));
    vista.classList.remove('animando');
    void vista.offsetWidth;
    vista.classList.add('animando');
    const graficas = btn.dataset.vista === 'maquinas' ? estado.graficasMaquinas : (btn.dataset.vista === 'medicamentos' ? estado.graficasMedicamentos : (btn.dataset.vista === 'recetas' ? estado.graficasRecetas : []));
    requestAnimationFrame(() => graficas.filter(Boolean).forEach(g => { g.resize(); g.reset(); g.update(); }));
}));
document.getElementById('btn-actualizar').addEventListener('click', cargar);
document.getElementById('buscar-maquina').addEventListener('input', renderMaquinas);
document.getElementById('filtro-conexion').addEventListener('change', renderMaquinas);
document.getElementById('buscar-carril').addEventListener('input', renderCarriles);
document.getElementById('explorador-q').addEventListener('input', renderExplorador);
document.getElementById('explorador-conexion').addEventListener('change', renderExplorador);
document.getElementById('explorador-estado').addEventListener('change', renderExplorador);
document.getElementById('drawer-cerrar').addEventListener('click', cerrarDetalle);
document.getElementById('drawer-fondo').addEventListener('click', e => { if(e.target===e.currentTarget) cerrarDetalle(); });
document.addEventListener('keydown', e => { if(e.key==='Escape') cerrarDetalle(); });
const mapaCanvas = document.getElementById('mapa-canvas');
document.getElementById('mapa-zoom-mas').addEventListener('click', () => cambiarZoom(mapaVista.zoom + .6));
document.getElementById('mapa-zoom-menos').addEventListener('click', () => cambiarZoom(mapaVista.zoom - .6));
document.getElementById('mapa-zoom-restablecer').addEventListener('click', () => { mapaVista.zoom = 1; mapaVista.x = 0; mapaVista.y = 0; aplicarVistaMapa(); });
mapaCanvas.addEventListener('wheel', e => {
    e.preventDefault();
    const caja = mapaCanvas.getBoundingClientRect();
    cambiarZoom(mapaVista.zoom + (e.deltaY < 0 ? .35 : -.35), e.clientX - caja.left, e.clientY - caja.top);
}, {passive:false});
mapaCanvas.addEventListener('pointerdown', e => {
    if (e.button !== 0 || e.target.closest('.mapa-punto')) return;
    mapaVista.arrastrando = true; mapaVista.movido = false;
    mapaVista.inicioX = e.clientX - mapaVista.x; mapaVista.inicioY = e.clientY - mapaVista.y;
    mapaCanvas.classList.add('arrastrando'); mapaCanvas.setPointerCapture(e.pointerId);
});
mapaCanvas.addEventListener('pointermove', e => {
    if (!mapaVista.arrastrando) return;
    const x = e.clientX - mapaVista.inicioX, y = e.clientY - mapaVista.inicioY;
    if (Math.abs(x - mapaVista.x) + Math.abs(y - mapaVista.y) > 3) mapaVista.movido = true;
    mapaVista.x = x; mapaVista.y = y; aplicarVistaMapa();
});
const terminarArrastreMapa = () => { mapaVista.arrastrando = false; mapaCanvas.classList.remove('arrastrando'); };
mapaCanvas.addEventListener('pointerup', terminarArrastreMapa);
mapaCanvas.addEventListener('pointercancel', terminarArrastreMapa);
mapaCanvas.addEventListener('click', e => {
    if (!mapaVista.movido) return;
    e.preventDefault(); e.stopPropagation(); mapaVista.movido = false;
}, true);
iconos(); cargarMapaBase(); cargar();
</script>
</body>
</html>

