<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Telemedicina\TemporadaVisual;

Auth::requireLogin();
$esAdmin = Auth::isAdmin() && !Auth::isUsuarioMaquinasDashboard();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <title>MDM - Telemedicina / MOSI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilo.css?v=20260914-2">
    <style>
        body.tema-oscuro { --bg:#0A0F14; --bg-elevada:#121A21; --bg-elevada-2:#18222B; --bg-hover:#1E2830; --linea:#243039; --linea-suave:#1C2630; --texto:#EEF4F7; --texto-suave:#9FB2BC; --texto-tenue:#617581; --petroleo:#2CD9BE; --petroleo-fuerte:#159485; --petroleo-wash:rgba(44,217,190,.13); --ambar:#E4AC4F; --ambar-wash:rgba(228,172,79,.15); --critico:#F1707E; --critico-wash:rgba(241,112,126,.15); --lapis:#2F5E8C; --lapis-hondo:#1C3C5C; --lapis-wash:rgba(47,94,140,.20); --lapis-texto:#BBD6EE; background:radial-gradient(900px 480px at 12% -10%,rgba(44,217,190,.07),transparent 60%),var(--bg); color:var(--texto); }
        body.tema-oscuro .sidebar { background:var(--bg-elevada); border-right:1px solid var(--linea); }
        body.tema-mdm-claro { --lapis:#3A6EA5; --lapis-hondo:#234A72; --lapis-wash:#E3EDF7; --lapis-texto:#1D3E5C; }
        .cabecera { display:flex; justify-content:space-between; align-items:flex-start; gap:18px; flex-wrap:wrap; margin-bottom:22px; }
        .eyebrow { color:var(--petroleo); font-size:11px; font-weight:700; letter-spacing:.09em; text-transform:uppercase; display:flex; gap:8px; align-items:center; margin-bottom:8px; }
        .eyebrow::before { content:""; width:7px; height:7px; border-radius:50%; background:var(--petroleo); box-shadow:0 0 0 5px var(--petroleo-wash); }
        .cabecera h1 { margin:0 0 5px; font:700 25px 'Space Grotesk',sans-serif; }
        .cabecera p { margin:0; color:var(--texto-suave); font-size:13.5px; max-width:640px; }
        .acciones { display:flex; gap:9px; flex-wrap:wrap; }
        button { font-family:inherit; }
        .btn { border:1px solid var(--linea); border-radius:8px; padding:10px 15px; cursor:pointer; background:var(--bg-elevada); color:var(--texto); display:inline-flex; align-items:center; gap:7px; font-size:13px; font-weight:650; text-decoration:none; }
        .btn:hover { border-color:var(--petroleo); color:var(--petroleo); }
        .btn.primario { background:var(--petroleo); border-color:var(--petroleo); color:#06201F; }
        .btn.primario:hover { background:#49E8D0; color:#06201F; }
        .stats { display:grid; grid-template-columns:repeat(4,1fr); margin-bottom:18px; background:var(--bg-elevada); border:1px solid var(--linea); border-radius:12px; overflow:hidden; }
        .stat { min-width:0; padding:15px 17px; display:flex; align-items:center; gap:12px; border-right:1px solid var(--linea-suave); border-bottom:1px solid var(--linea-suave); }
        .stat:nth-child(4n) { border-right:0; }
        .stat:nth-child(n+5) { border-bottom:0; }
        .stat-icon { width:34px; height:34px; border-radius:9px; display:grid; place-items:center; flex:none; background:var(--bg); color:var(--texto-tenue); }
        .stat-icon svg { width:16px; height:16px; }
        .stat small { display:block; color:var(--texto-tenue); font-size:10.5px; font-weight:650; margin-bottom:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .stat strong { display:block; font:700 22px 'Space Grotesk',sans-serif; line-height:1; }
        .stat.online .stat-icon,.stat.online strong { color:var(--petroleo); } .stat.offline .stat-icon,.stat.offline strong { color:var(--critico); } .stat.mant .stat-icon,.stat.mant strong { color:var(--ambar); }
        .toolbar { background:var(--bg-elevada); border:1px solid var(--linea); border-radius:13px; padding:13px; display:grid; grid-template-columns:minmax(240px,1fr) 190px 175px 175px auto; gap:10px; margin-bottom:15px; }
        input, select, textarea { box-sizing:border-box; width:100%; background:var(--bg); border:1px solid var(--linea); border-radius:8px; color:var(--texto); padding:10px 12px; font:13px Inter,sans-serif; }
        input:focus, select:focus, textarea:focus { outline:none; border-color:var(--petroleo-fuerte); box-shadow:0 0 0 3px var(--petroleo-wash); }
        .contador { color:var(--texto-tenue); font-size:12px; display:flex; align-items:center; justify-content:flex-end; }
        .grid-mosi { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .mosi { position:relative; overflow:hidden; background:var(--bg-elevada); border:1px solid var(--linea); border-radius:12px; cursor:pointer; transition:border-color .15s,box-shadow .15s; min-width:0; }
        .mosi::before { content:""; position:absolute; inset:0 auto 0 0; width:3px; background:var(--texto-tenue); }
        .mosi.estado-online::before { background:var(--petroleo); }
        .mosi.estado-offline::before { background:var(--critico); }

        /* ─── Pastillas del directorio ────────────────────────────────────────
           Filtran por el mismo semaforo que pinta las tarjetas. La activa se
           enciende: toma su color, se rellena y suelta un halo del mismo tono.
           Cada una lleva su color en --pastilla y el resto de la regla es comun. */
        .filtros-sem { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 15px; }
        .filtros-sem button {
            display:inline-flex; align-items:center; gap:7px; cursor:pointer;
            border:1px solid var(--linea); border-radius:999px; padding:7px 15px;
            background:var(--bg-elevada); color:var(--texto-suave);
            font-family:inherit; font-size:12px; font-weight:600; letter-spacing:.2px;
            transition:color .15s, border-color .15s, background .15s, box-shadow .15s, transform .15s;
        }
        /* El punto de color dice de que estado habla la pastilla aun apagada. */
        .filtros-sem button::before {
            content:""; width:8px; height:8px; border-radius:50%;
            background:var(--pastilla); opacity:.55; transition:opacity .15s, box-shadow .15s;
        }
        .filtros-sem button:hover { color:var(--texto); border-color:var(--pastilla); }
        .filtros-sem button[aria-pressed="true"] {
            color:var(--pastilla); border-color:var(--pastilla);
            background:color-mix(in srgb, var(--pastilla) 14%, transparent);
            box-shadow:0 0 0 3px color-mix(in srgb, var(--pastilla) 18%, transparent);
        }
        .filtros-sem button[aria-pressed="true"]::before {
            opacity:1; box-shadow:0 0 7px var(--pastilla);
        }
        .filtros-sem button:focus-visible { outline:2px solid var(--pastilla); outline-offset:2px; }
        .filtros-sem .p-todas     { --pastilla:var(--azul, #5B8DEF); }
        .filtros-sem .p-verde     { --pastilla:var(--petroleo); }
        .filtros-sem .p-pendiente { --pastilla:var(--ambar); }
        .filtros-sem .p-rojo      { --pastilla:var(--critico); }
        /* Navegadores sin color-mix: el relleno se pierde, el borde y el color no. */
        @supports not (background:color-mix(in srgb, red 10%, transparent)) {
            .filtros-sem button[aria-pressed="true"] { background:var(--bg-hover); }
        }

        /* ─── Semaforo de la tarjeta ──────────────────────────────────────────
           Verde: en linea y con la app del servidor. Ambar: contesta, pero algo
           pide atencion -- le falta actualizacion o estuvo entrando y saliendo de
           linea. Rojo: no contesta, o su token ya no sirve.
           El color manda sobre la franja del borde y sobre el pulso que sale de
           ella, para que la tarjeta diga lo mismo por dos vias. */
        .mosi.sem-verde { --onda:var(--petroleo); }
        .mosi.sem-ambar { --onda:var(--ambar); }
        .mosi.sem-rojo  { --onda:var(--critico); }
        .mosi.sem-verde::before, .mosi.sem-ambar::before, .mosi.sem-rojo::before { background:var(--onda); }

        /* El pulso. Nace en la franja de color del borde izquierdo y avanza hacia
           dentro de la tarjeta: el color va a plena saturacion pegado al borde y se
           apaga conforme se aleja, porque el degradado vive en el gradiente y no en
           la animacion. Al llegar al otro extremo se repliega sobre el borde, que es
           de donde salio.
           Se animan transform y opacity y nada mas -- las dos las resuelve el
           compositor --, asi que 7 tarjetas o 80 cuestan lo mismo. El recorte lo pone
           el overflow:hidden que .mosi ya tenia. */
        .mosi::after {
            content:""; position:absolute; inset:0; pointer-events:none;
            opacity:0; transform:scaleX(.04); transform-origin:left center;
            will-change:transform,opacity;
            background:linear-gradient(90deg, var(--onda) 0%, transparent 64%);
            animation:mosi-pulso var(--onda-tiempo,4s) linear var(--onda-retraso,0s) infinite;
        }
        /* Cuanto peor esta la cabina, mas seguido late. */
        .mosi.sem-rojo::after  { --onda-tiempo:2.2s; --onda-pico:.30; }
        .mosi.sem-ambar::after { --onda-tiempo:4s;   --onda-pico:.26; }
        .mosi.sem-verde::after { --onda-tiempo:6.5s; --onda-pico:.22; }
        @keyframes mosi-pulso {
            /* Sale deprisa del borde... */
            0%   { transform:scaleX(.04); opacity:0; animation-timing-function:cubic-bezier(.2,.85,.35,1); }
            14%  { opacity:var(--onda-pico,.26); animation-timing-function:cubic-bezier(.2,.85,.35,1); }
            52%  { transform:scaleX(1); opacity:calc(var(--onda-pico,.26) * .40);
                   /* ...y vuelve mas despacio, que es lo que lo hace respirar. */
                   animation-timing-function:cubic-bezier(.55,0,.45,1); }
            86%, 100% { transform:scaleX(.04); opacity:0; }
        }
        /* Quien pidio menos movimiento se queda con el color y sin el pulso. */
        @media (prefers-reduced-motion: reduce) { .mosi::after { animation:none; display:none; } }
        .mosi:hover,.mosi:focus-visible { border-color:var(--petroleo-fuerte); box-shadow:0 8px 24px rgba(2,12,18,.12); outline:none; }
        .mosi-top { display:flex; gap:12px; align-items:center; padding:16px 17px 13px 19px; }
        .mosi-icon { width:40px; height:40px; display:grid; place-items:center; border-radius:10px; background:var(--petroleo-wash); color:var(--petroleo); flex:none; }
        .mosi-icon svg { width:19px; height:19px; }
        .mosi-titulo { min-width:0; flex:1; }
        .mosi h3 { margin:0 0 3px; font:700 15px 'Space Grotesk',sans-serif; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .mono { font-family:'JetBrains Mono',monospace; }
        .serie { color:var(--texto-tenue); font-size:11px; }
        .badge { display:inline-flex; align-items:center; gap:6px; border-radius:999px; padding:4px 8px; white-space:nowrap; font-size:10.5px; font-weight:700; }
        .badge::before { content:""; width:6px; height:6px; border-radius:50%; background:currentColor; }
        .badge.online { color:var(--petroleo); background:var(--petroleo-wash); }
        .badge.offline { color:var(--critico); background:var(--critico-wash); }
        .badge.rechazada { color:var(--ambar); background:var(--ambar-wash); }
        .badge.nunca { color:var(--texto-tenue); background:var(--bg); border:1px solid var(--linea); }
        .mosi-ubicacion { margin:0 17px 0 19px; padding:11px 12px; border:1px solid var(--linea-suave); border-radius:9px; background:var(--bg); display:flex; align-items:center; gap:9px; color:var(--texto-suave); font-size:12px; min-width:0; }
        .mosi-ubicacion svg { width:14px; height:14px; color:var(--texto-tenue); flex:none; }
        .mosi-ubicacion span { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .mosi-meta { display:grid; grid-template-columns:repeat(3,1fr); gap:0; margin:13px 17px 0 19px; border-top:1px solid var(--linea-suave); border-bottom:1px solid var(--linea-suave); }
        .mosi-meta .dato { padding:11px 10px; border-right:1px solid var(--linea-suave); min-width:0; }
        .mosi-meta .dato:first-child { padding-left:0; }
        .mosi-meta .dato:last-child { border-right:0; padding-right:0; }
        .dato small { display:block; color:var(--texto-tenue); text-transform:uppercase; font-size:9px; letter-spacing:.05em; margin-bottom:4px; }
        .dato span { color:var(--texto-suave); font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; display:block; }
        .mosi-footer { padding:12px 17px 13px 19px; }
        .mosi-footer-label { display:block; color:var(--texto-tenue); font-size:9px; font-weight:750; text-transform:uppercase; letter-spacing:.06em; margin-bottom:7px; }
        .links { display:flex; align-items:center; gap:6px; min-height:25px; flex-wrap:wrap; }
        /* Pastillas de version de APK. Azules cuando el modulo ya tiene la del servidor;
           si no, la del servidor se marca en verde y la del modulo en ambar hasta 5 versiones
           de atraso, o en rojo si pasa de ahi. */
        .ver-pill { display:inline-flex; align-items:center; gap:5px; border:1px solid; border-radius:999px; padding:3px 9px; font-size:10.5px; font-weight:600; letter-spacing:.2px; }
        .ver-pill small { font-weight:500; opacity:.72; text-transform:uppercase; font-size:8.5px; letter-spacing:.5px; }
        .ver-pill.igual     { color:var(--azul);      border-color:rgba(91,141,239,.40); background:var(--azul-wash); }
        .ver-pill.servidor  { color:var(--petroleo);  border-color:rgba(44,183,165,.40); background:rgba(44,183,165,.12); }
        .ver-pill.atrasada  { color:var(--ambar);     border-color:rgba(214,163,74,.40); background:rgba(214,163,74,.12); }
        .ver-pill.obsoleta  { color:var(--critico);   border-color:rgba(224,108,120,.40);background:rgba(224,108,120,.12); }
        .ver-pill.sinreporte{ color:var(--texto-suave); border-color:var(--linea); background:var(--bg); }
        .mosi-versiones { display:flex; flex-wrap:wrap; gap:6px; padding:0 0 2px; }
        .vending-chip { border:1px solid var(--linea); background:var(--bg); border-radius:7px; padding:4px 8px; color:var(--texto-suave); font-size:10.5px; }
        .vending-chip b { color:var(--petroleo); }
        .vending-chip.alerta { color:var(--critico); border-color:rgba(241,112,126,.35); }
        .vending-chip.pendiente { color:var(--ambar); border-color:rgba(228,172,79,.35); }
        .vacio { grid-column:1/-1; padding:50px 20px; border:1px dashed var(--linea); border-radius:14px; text-align:center; color:var(--texto-tenue); }
        .paginacion { display:flex; justify-content:flex-end; align-items:center; gap:10px; margin-top:18px; color:var(--texto-tenue); font-size:12px; }
        .overlay { display:none; position:fixed; inset:0; z-index:1000; background:rgba(2,8,12,.78); backdrop-filter:blur(3px); align-items:center; justify-content:center; padding:20px; }
        .overlay.abierto { display:flex; }
        .modal { width:min(760px,100%); max-height:92vh; overflow:auto; background:var(--bg-elevada); border:1px solid var(--linea); border-radius:16px; box-shadow:0 28px 80px rgba(0,0,0,.5); }
        .modal.chico { width:min(520px,100%); }
        .modal-head { display:flex; justify-content:space-between; align-items:center; padding:17px 20px; border-bottom:1px solid var(--linea); }
        .modal-head h2 { margin:0; font-size:17px; }
        .cerrar { border:0; background:transparent; color:var(--texto-tenue); font-size:24px; cursor:pointer; }
        .modal-body { padding:19px 20px; }
        .form-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
        .campo.completo { grid-column:1/-1; }
        .campo label { display:block; color:var(--texto-suave); font-size:11.5px; font-weight:600; margin-bottom:6px; }
        textarea { min-height:74px; resize:vertical; }
        .maquinas-box { border:1px solid var(--linea); border-radius:9px; padding:10px; max-height:190px; overflow:auto; background:var(--bg); }
        .maquina-check { display:flex; gap:9px; align-items:flex-start; padding:8px; border-radius:7px; cursor:pointer; }
        .maquina-check:hover { background:var(--bg-hover); }
        .maquina-check input { width:auto; margin-top:2px; }
        .maquina-check span { font-size:12px; } .maquina-check small { display:block; color:var(--texto-tenue); margin-top:2px; }
        .modal-foot { display:flex; align-items:center; justify-content:flex-end; gap:9px; padding:14px 20px; border-top:1px solid var(--linea); }
        .mensaje { margin-right:auto; color:var(--critico); font-size:12px; }
        .detalle-hero { display:grid; grid-template-columns:54px 1fr auto; align-items:center; gap:14px; padding-bottom:17px; border-bottom:1px solid var(--linea); }
        .detalle-hero .mosi-icon { width:54px; height:54px; }
        .detalle-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-top:16px; }
        .detalle-grid .dato { background:var(--bg); border:1px solid var(--linea-suave); border-radius:9px; padding:11px; }
        .vinculos-detalle { margin-top:18px; }

        /* ─── Ficha tecnica: pestanias tipo carpeta ───────────────────────────
           Antes era un unico bloque con 35 campos planos y cuatro secciones
           apiladas debajo: para ver las vendings enlazadas habia que recorrer la
           ficha entera. Ahora cada apartado es una carpeta y solo el panel de
           contenido se desplaza; cabecera, identificacion y pestanias se quedan
           fijas. */
        /* Tamanio fijo: el contenido se adapta a la modal, no al reves. Sin alto
           fijo, una MOSI con 40 eventos estiraba la modal hasta el tope de la
           pantalla y otra con dos la dejaba en un palmo. */
        .modal.ficha {
            width:min(1180px,100%); max-width:none;
            height:min(860px,92vh); max-height:92vh;
            display:flex; flex-direction:column; overflow:hidden;
        }
        .modal.ficha .modal-body { flex:1; min-height:0; display:flex; flex-direction:column; overflow:hidden; padding:0; }
        /* flex:0 0 auto en las dos: sin esto el flex las ENCOGE cuando el panel no
           cabe, y la tira de pestanias quedaba recortada por la mitad, tapada por
           el contenido. Era el fallo de la captura. */
        .ficha-cabecera { flex:0 0 auto; padding:19px 20px 0; }
        .carpetas { flex:0 0 auto; display:flex; gap:3px; padding:14px 20px 1px; border-bottom:1px solid var(--linea); overflow-x:auto; scrollbar-width:none; }
        .carpetas::-webkit-scrollbar { display:none; }
        .carpetas button {
            position:relative; bottom:-1px; flex:0 0 auto;
            border:1px solid var(--linea); border-bottom-color:var(--linea);
            border-radius:9px 9px 0 0; background:var(--bg); color:var(--texto-suave);
            font:inherit; font-size:12.5px; font-weight:700; padding:9px 14px; cursor:pointer; white-space:nowrap;
            transition:color .14s ease, background .14s ease, border-color .14s ease;
        }
        .carpetas button:hover { color:var(--texto); border-color:var(--lapis); }
        /* La carpeta activa se "abre" sobre el panel: comparte su fondo y le borra
           la linea inferior, que es lo que la hace parecer una pestania fisica. */
        .carpetas button.activa {
            background:var(--lapis-wash); color:var(--lapis-texto);
            border-color:var(--lapis); border-bottom-color:var(--bg-elevada);
            /* Al activarse se hunde al lapislazuli y vuelve: un parpadeo corto que
               dice "estas aqui" sin quedarse llamando la atencion. */
            animation:carpeta-activa .55s ease-out;
        }
        @keyframes carpeta-activa {
            0%   { background:var(--lapis-wash); }
            45%  { background:var(--lapis-hondo); color:#FFFFFF; }
            100% { background:var(--lapis-wash); }
        }
        @media (prefers-reduced-motion: reduce) { .carpetas button.activa { animation:none; } }
        .carpetas button .n { margin-left:6px; font-family:'JetBrains Mono',monospace; font-weight:500; opacity:.75; }
        .ficha-panel { flex:1; min-height:0; overflow-y:auto; padding:18px 20px 20px; }
        /* Con la modal ancha, la rejilla se reparte sola en lugar de quedarse en 3. */
        .ficha-panel .detalle-grid { grid-template-columns:repeat(auto-fill,minmax(196px,1fr)); }
        .ficha-panel > section { display:none; }
        .ficha-panel > section.activa { display:block; }
        .ficha-panel .detalle-grid { margin-top:0; }
        .ficha-panel .vinculos-detalle:first-child { margin-top:0; }
        .vinculo { display:grid; grid-template-columns:1fr auto auto; gap:10px; padding:11px 0; border-bottom:1px solid var(--linea-suave); color:inherit; text-decoration:none; align-items:center; }
        .vl-videos { display:flex; flex-wrap:wrap; gap:6px; margin-top:9px; }
        .vl-aspa { margin-left:6px; border:0; background:none; color:inherit; font-size:14px; line-height:1; cursor:pointer; opacity:.55; padding:0 1px; }
        .vl-aspa:hover { opacity:1; color:var(--rojo,#c0392b); }
        .vl-guardados { margin-top:14px; padding-top:12px; border-top:1px solid var(--linea-suave); }
        .vl-subcabecera { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:8px; }
        .vl-fila { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:8px 0; border-bottom:1px solid var(--linea-suave); }
        .vl-fila:last-of-type { border-bottom:0; }
        .vl-fila.puesto .vl-nombre > span { color:var(--petroleo); font-weight:700; }
        .vl-nombre { display:flex; flex-direction:column; gap:2px; min-width:0; }
        .vl-nombre > span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .vl-nombre small { color:var(--texto-tenue); font-size:11.5px; }
        .vl-botones { display:flex; gap:6px; flex:0 0 auto; }
        .btn.vl-btn { padding:5px 9px; font-size:12px; }
        .btn.vl-btn-malo:hover { color:var(--rojo,#c0392b); border-color:var(--rojo,#c0392b); }
        .vending-rol { display:flex; align-items:center; gap:6px; flex-wrap:wrap; justify-content:flex-end; }
        .vending-chip.rol-maestra { color:var(--petroleo); background:var(--petroleo-wash); border-color:transparent; font-weight:700; }
        .vending-chip.rol-esclava { color:var(--texto-tenue); background:var(--bg-elevada-2); border-color:transparent; }
        .vinculo:hover strong { color:var(--petroleo); }
        .vinculo small { color:var(--texto-tenue); display:block; margin-top:3px; }
        .sensor-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:8px; }
        .sensor { display:flex; justify-content:space-between; gap:10px; padding:10px 11px; border:1px solid var(--linea-suave); border-radius:9px; background:var(--bg); font-size:12px; }
        .sensor em { color:var(--texto-tenue); font-style:normal; }
        .evento { border-left:3px solid var(--linea); padding:8px 11px; margin-bottom:8px; background:var(--bg); border-radius:0 8px 8px 0; }
        .evento.error { border-color:var(--critico); } .evento.warning { border-color:var(--ambar); }
        .evento small { display:block; color:var(--texto-tenue); margin-top:3px; }
        /* Filtro de la carpeta Eventos. La bitacora mezcla teleconsultas y cortes
           de internet; estas pastillas dejan ver una cosa a la vez. */
        .ev-filtros { display:flex; flex-wrap:wrap; gap:6px; margin:0 0 12px; }
        /* Aviso de que las horas de un corte no salen del reloj del servidor, o
           de que el de la cabina va desfasado. Va en linea con el resto del
           detalle, en ambar, para que se lea sin convertirse en una alarma. */
        .ev-reloj { color:var(--ambar); font-weight:700; }
        /* Codigo del fallo de ECG (ECG-04). Es lo que se le dice a soporte, asi
           que va destacado y se puede leer de un vistazo en una lista larga.
           Sin color-mix se queda en texto rojo en negrita, que sigue sirviendo. */
        .ev-codigo { display:inline-block; margin-left:4px; padding:1px 5px; border-radius:4px;
                     font-size:11px; font-weight:700; letter-spacing:.02em; color:var(--critico);
                     background:color-mix(in srgb, var(--critico) 14%, transparent);
                     border:1px solid color-mix(in srgb, var(--critico) 32%, transparent); }
        /* La bitacora llega recortada a los 40 ultimos; las pastillas cuentan
           sobre la tabla entera. Esta linea explica la diferencia. */
        .ev-recorte { margin-top:10px; padding-top:10px; border-top:1px dashed var(--linea);
                      color:var(--texto-tenue); font-size:11.5px; text-align:center; }
        .ev-filtros button {
            display:inline-flex; align-items:center; gap:6px; cursor:pointer;
            border:1px solid var(--linea); border-radius:999px; padding:5px 12px;
            background:var(--bg); color:var(--texto-suave);
            font-family:inherit; font-size:11.5px; font-weight:600; letter-spacing:.2px;
            transition:color .12s, border-color .12s, background .12s;
        }
        .ev-filtros button:hover { color:var(--texto); border-color:var(--lapis); }
        .ev-filtros button.activa { color:var(--lapis-texto); border-color:var(--lapis); background:var(--lapis-wash); }
        .ev-filtros button .n { font-family:'JetBrains Mono',monospace; font-weight:500; opacity:.75; }
        /* Diagnostico de red en vivo. Nada de esto se guarda: es una lectura
           de este instante y el aviso del pie lo dice en voz alta, para que
           nadie espere encontrarlo despues en un informe. */
        .diag-cabecera { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; }
        .diag-cabecera small { color:var(--texto-tenue); font-size:11px; line-height:1.5; max-width:56ch; }
        .diag-cabecera .btn { flex:none; }
        .diag-espera { display:flex; align-items:center; gap:11px; margin-top:14px; padding:13px 14px; border:1px solid var(--linea-suave); border-radius:9px; background:var(--bg); font-size:12px; }
        .diag-espera small { display:block; color:var(--texto-tenue); margin-top:3px; }
        .diag-giro { flex:none; width:15px; height:15px; border:2px solid var(--linea); border-top-color:var(--petroleo); border-radius:50%; animation:diag-girar .8s linear infinite; }
        @keyframes diag-girar { to { transform:rotate(360deg); } }
        @media (prefers-reduced-motion:reduce) { .diag-giro { animation-duration:2.4s; } }
        /* Cajas de encargo a la cabina: recuperar VideoLoop y configurar el correo.
           Comparten el aire del diagnostico de red, que es el mismo gesto: se
           pulsa, se espera a que la cabina pregunte, y aparece la respuesta. */
        .encargo { display:flex; flex-wrap:wrap; gap:9px; align-items:flex-end; }
        .encargo .campo-enc { display:flex; flex-direction:column; gap:5px; min-width:0; flex:1 1 210px; }
        .encargo .campo-enc span { color:var(--texto-tenue); font-size:9px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
        .encargo input {
            width:100%; box-sizing:border-box; padding:9px 11px; border-radius:9px;
            border:1px solid var(--linea); background:var(--bg); color:var(--texto);
            font-family:inherit; font-size:12.5px;
        }
        .encargo input:focus { outline:none; border-color:var(--petroleo-fuerte); }
        .encargo-nota { margin-top:10px; color:var(--texto-tenue); font-size:11px; line-height:1.55; }
        .encargo-estado { display:inline-flex; align-items:center; gap:7px; font-size:12px; font-weight:600; }
        .encargo-estado::before { content:""; width:8px; height:8px; border-radius:50%; background:var(--texto-tenue); }
        .encargo-estado.si { color:var(--petroleo); } .encargo-estado.si::before { background:var(--petroleo); }
        .encargo-estado.no { color:var(--ambar); } .encargo-estado.no::before { background:var(--ambar); }

        .diag-aviso { margin-top:14px; padding:12px 14px; border-radius:9px; font-size:12px; line-height:1.55; border:1px solid var(--linea-suave); background:var(--bg); }
        .diag-aviso.malo { border-left:3px solid var(--critico); }
        .diag-aviso.tibio { border-left:3px solid var(--ambar); }
        .diag-aviso.bien { border-left:3px solid var(--petroleo); }
        .diag-pie { margin-top:11px; color:var(--texto-tenue); font-size:10px; letter-spacing:.02em; }

        /* Reactivacion: la ventana que se le abre a una cabina que perdio su
           token. Se parece al diagnostico a proposito -- las dos cosas son
           "pedirle algo a la cabina y esperar" -- pero esta deja huella, asi
           que lleva su propio reloj y el detalle de quien recogio el codigo. */
        .react-reloj { font-variant-numeric:tabular-nums; font-weight:600; }
        .react-detalle { margin-top:10px; display:grid; gap:4px; }
        .react-detalle span { color:var(--texto-tenue); font-size:11px; line-height:1.5; }
        .react-acciones { display:flex; gap:9px; flex-wrap:wrap; margin-top:13px; }

        /* Galeria de logotipos del cliente: lista a la izquierda, preview a la derecha. */
        .logos { margin-top:4px; }
        .logos-cabecera { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:12px; }
        .logos-cabecera small { color:var(--texto-tenue); font-size:11px; line-height:1.5; max-width:60ch; }
        .logos-cuerpo { display:grid; grid-template-columns:minmax(200px,260px) 1fr; gap:14px; align-items:start; }
        @media (max-width:760px) { .logos-cuerpo { grid-template-columns:1fr; } }
        .logos-lista { border:1px solid var(--linea-suave); border-radius:9px; overflow:hidden; max-height:320px; overflow-y:auto; }
        .logos-item { display:block; width:100%; text-align:left; border:0; border-bottom:1px solid var(--linea-suave); background:transparent; color:inherit; padding:9px 11px; cursor:pointer; font:inherit; font-size:12px; }
        .logos-item:last-child { border-bottom:0; }
        .logos-item:hover, .logos-item:focus-visible { background:var(--bg); }
        .logos-item[aria-selected="true"] { background:var(--bg); box-shadow:inset 3px 0 0 var(--petroleo); }
        .logos-item strong { display:block; font-weight:600; overflow-wrap:anywhere; }
        .logos-item small { display:block; color:var(--texto-tenue); font-size:10px; margin-top:2px; }
        .logos-inicio { display:inline-block; width:7px; height:7px; border-radius:50%; background:var(--petroleo); margin-right:6px; vertical-align:middle; }
        .logos-preview { border:1px solid var(--linea-suave); border-radius:9px; padding:14px; min-height:200px; display:flex; flex-direction:column; gap:12px; }
        .logos-lienzo { flex:1; min-height:130px; display:flex; align-items:center; justify-content:center; border-radius:7px; padding:12px;
            /* Tablero: un logo blanco sobre fondo blanco es invisible, y casi todos lo son. */
            background-color:#fff; background-image:linear-gradient(45deg,#e9edf1 25%,transparent 25%,transparent 75%,#e9edf1 75%),linear-gradient(45deg,#e9edf1 25%,transparent 25%,transparent 75%,#e9edf1 75%); background-size:16px 16px; background-position:0 0,8px 8px; }
        .logos-lienzo img { max-width:100%; max-height:180px; object-fit:contain; }
        .logos-datos { font-size:11px; color:var(--texto-tenue); line-height:1.6; }
        .logos-datos b { color:var(--texto); font-weight:600; }
        .logos-acciones { display:flex; gap:8px; flex-wrap:wrap; }
        .logos-vacio { color:var(--texto-tenue); font-size:12px; padding:18px 4px; }
        @media(max-width:1050px){.stats{grid-template-columns:repeat(2,1fr)}.stat:nth-child(4n){border-right:1px solid var(--linea-suave)}.stat:nth-child(2n){border-right:0}.stat:nth-child(n+5){border-bottom:1px solid var(--linea-suave)}.stat:nth-child(n+7){border-bottom:0}}
        @media(max-width:780px){.grid-mosi{grid-template-columns:1fr}}
        @media(max-width:700px){.stats{grid-template-columns:1fr}.stat,.stat:nth-child(2n),.stat:nth-child(4n),.stat:nth-child(n+7){border-right:0;border-bottom:1px solid var(--linea-suave)}.stat:last-child{border-bottom:0}.toolbar{grid-template-columns:1fr}.contador{justify-content:flex-start}.form-grid,.detalle-grid{grid-template-columns:1fr}.campo.completo{grid-column:auto}.detalle-hero{grid-template-columns:48px 1fr}.detalle-hero>.badge{grid-column:1/-1}.mosi-meta{grid-template-columns:1fr}.mosi-meta .dato,.mosi-meta .dato:first-child,.mosi-meta .dato:last-child{padding:9px 0;border-right:0;border-bottom:1px solid var(--linea-suave)}.mosi-meta .dato:last-child{border-bottom:0}}

        /* Consola MOSI: jerarquía clínica, lectura rápida y superficies limpias. */
        body.telemedicina-page { --bg:#F3F7F6;--bg-elevada:#FFF;--bg-elevada-2:#F7FAF9;--bg-hover:#EEF5F3;--linea:#D9E5E2;--linea-suave:#E8EFED;--texto:#16312F;--texto-suave:#607471;--texto-tenue:#849591;--petroleo:#128577;--petroleo-fuerte:#0D6D62;--petroleo-wash:#E3F4F0;--ambar:#B7791F;--ambar-wash:#FFF4DA;--critico:#C94F61;--critico-wash:#FCEAED;color:var(--texto);background:radial-gradient(circle at 8% 0,rgba(31,151,134,.1),transparent 28%),var(--bg); }
        body.telemedicina-page.tema-mdm-oscuro { --bg:#091411;--bg-elevada:#101E1B;--bg-elevada-2:#142521;--bg-hover:#1A2D29;--linea:#273C37;--linea-suave:#20332E;--texto:#F0F8F6;--texto-suave:#A9BDB8;--texto-tenue:#708781;--petroleo:#45D6C0;--petroleo-fuerte:#2AB9A5;--petroleo-wash:rgba(69,214,192,.13);--ambar:#F0BC5E;--ambar-wash:rgba(240,188,94,.13);--critico:#F17D8D;--critico-wash:rgba(241,125,141,.14);background:radial-gradient(circle at 8% 0,rgba(42,185,165,.1),transparent 30%),var(--bg)!important; }
        .telemedicina-page .principal { width:min(100%,1480px); }
        .tele-hero { position:relative;overflow:hidden;display:grid;grid-template-columns:minmax(0,1.35fr) minmax(300px,.65fr);min-height:260px;margin-bottom:20px;border:1px solid rgba(119,219,203,.18);border-radius:24px;color:#F5FFFD;background:linear-gradient(125deg,#0A3733 0%,#0D5A51 58%,#147D70 100%);box-shadow:0 24px 55px rgba(13,76,69,.18); }
        .tele-hero::after { content:"";position:absolute;width:330px;height:330px;right:-85px;top:-150px;border:1px solid rgba(255,255,255,.13);border-radius:50%;box-shadow:0 0 0 55px rgba(255,255,255,.035),0 0 0 110px rgba(255,255,255,.025); }
        .tele-hero__copy { position:relative;z-index:2;display:flex;flex-direction:column;justify-content:center;padding:38px 42px; }
        .tele-hero .eyebrow { color:#9AF0E2;margin-bottom:13px; }.tele-hero .eyebrow::before { background:#69E6D2;box-shadow:0 0 0 5px rgba(105,230,210,.15); }
        .tele-hero h1 { max-width:720px;margin:0 0 10px;color:#FFF;font:700 clamp(29px,3vw,43px)/1.04 'Space Grotesk',sans-serif;letter-spacing:-.035em; }
        .tele-hero p { max-width:690px;margin:0;color:#CBE9E4;font-size:14px;line-height:1.65; }.tele-hero .acciones { margin-top:24px; }
        .tele-hero .btn { border-color:rgba(255,255,255,.24);color:#F5FFFD;background:rgba(255,255,255,.09);backdrop-filter:blur(8px); }.tele-hero .btn:hover { border-color:#8CE9DA;color:#FFF;background:rgba(255,255,255,.15); }.tele-hero .btn.primario { border-color:#FFF;color:#0A5149;background:#FFF; }
        .tele-hero__visual { position:relative;z-index:2;display:grid;place-items:center;padding:28px;background:linear-gradient(90deg,rgba(4,35,32,.12),rgba(4,35,32,.38)); }
        .network-console { width:min(280px,100%);padding:22px;border:1px solid rgba(255,255,255,.16);border-radius:20px;background:rgba(4,37,34,.38);box-shadow:inset 0 1px 0 rgba(255,255,255,.08);backdrop-filter:blur(12px); }
        .network-live { display:flex;align-items:center;gap:8px;color:#BDF7ED;font-size:10px;font-weight:800;letter-spacing:.09em;text-transform:uppercase; }.network-live i { width:8px;height:8px;border-radius:50%;background:#62E5C8;box-shadow:0 0 0 5px rgba(98,229,200,.13);animation:networkPulse 2s ease-in-out infinite; }
        .network-symbol { display:flex;align-items:center;justify-content:center;gap:13px;margin:26px 0 20px; }.network-symbol span { width:48px;height:48px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.15);border-radius:14px;background:rgba(255,255,255,.08); }.network-symbol span.central { width:64px;height:64px;color:#7AF0DC;background:rgba(122,240,220,.13); }.network-symbol svg { width:22px;height:22px; }.network-symbol .central svg { width:29px;height:29px; }
        .network-console strong { display:block;color:#FFF;font:700 16px 'Space Grotesk',sans-serif; }.network-console small { display:block;margin-top:5px;color:#A9D3CC;line-height:1.45; } @keyframes networkPulse { 50% { opacity:.45;transform:scale(.82); } }
        .telemedicina-page .stats { display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:11px;margin-bottom:20px;border:0;border-radius:0;overflow:visible;background:transparent; }
        .telemedicina-page .stat,.telemedicina-page .stat:nth-child(2n),.telemedicina-page .stat:nth-child(4n),.telemedicina-page .stat:nth-child(n+5),.telemedicina-page .stat:nth-child(n+7) { position:relative;min-height:92px;padding:17px;border:1px solid var(--linea);border-radius:15px;background:var(--bg-elevada);box-shadow:0 8px 24px rgba(23,65,59,.055); }
        .telemedicina-page .stat::after { content:"";position:absolute;inset:auto 16px 0;height:3px;border-radius:4px 4px 0 0;background:var(--linea); }.telemedicina-page .stat.online::after { background:var(--petroleo); }.telemedicina-page .stat.offline::after { background:var(--critico); }.telemedicina-page .stat.mant::after { background:var(--ambar); }
        .telemedicina-page .stat-icon { width:42px;height:42px;border-radius:12px;background:var(--bg-elevada-2); }.telemedicina-page .stat-icon svg { width:19px;height:19px; }.telemedicina-page .stat small { margin-bottom:5px;color:var(--texto-suave);font-size:10px;text-transform:uppercase;letter-spacing:.055em; }.telemedicina-page .stat strong { color:var(--texto);font-size:25px; }.telemedicina-page .stat.online strong { color:var(--petroleo-fuerte); }.telemedicina-page .stat.offline strong { color:var(--critico); }.telemedicina-page .stat.mant strong { color:var(--ambar); }
        .telemedicina-page .toolbar { grid-template-columns:minmax(260px,1.25fr) minmax(165px,.6fr) minmax(165px,.6fr) minmax(165px,.6fr) auto;align-items:end;padding:16px;border-radius:16px;box-shadow:0 8px 28px rgba(23,65,59,.05); }.filter-field { min-width:0; }.filter-field>span { display:block;margin:0 0 7px 2px;color:var(--texto-tenue);font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase; }.search-field { position:relative; }.search-field svg { position:absolute;left:13px;bottom:12px;width:17px;height:17px;color:var(--texto-tenue);pointer-events:none; }.search-field input { padding-left:40px; }
        .telemedicina-page input,.telemedicina-page select,.telemedicina-page textarea { min-height:42px;border-radius:10px;background:var(--bg-elevada-2); }.telemedicina-page .contador { min-height:42px;padding:0 13px;justify-content:center;border-radius:10px;color:var(--petroleo-fuerte);background:var(--petroleo-wash);font-weight:750;white-space:nowrap; }
        .telemedicina-page .grid-mosi { grid-template-columns:repeat(3,minmax(0,1fr));gap:16px; }.telemedicina-page .mosi { border-radius:17px;box-shadow:0 10px 26px rgba(23,65,59,.055);transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease; }.telemedicina-page .mosi::before { inset:0 0 auto;width:auto;height:4px; }.telemedicina-page .mosi:hover,.telemedicina-page .mosi:focus-visible { transform:translateY(-3px);box-shadow:0 18px 40px rgba(23,65,59,.12); }.telemedicina-page .mosi-top { padding:20px 18px 14px; }.telemedicina-page .mosi-icon { width:46px;height:46px;border-radius:14px; }.telemedicina-page .mosi h3 { font-size:16px; }.telemedicina-page .mosi-ubicacion { margin:0 18px;border:0;background:var(--bg-elevada-2); }.telemedicina-page .mosi-meta { margin:15px 18px 0; }.telemedicina-page .mosi-footer { padding:14px 18px 17px; }.telemedicina-page .badge { padding:5px 9px; }.telemedicina-page .modal { border-radius:20px; }
        @media(max-width:1180px){.telemedicina-page .grid-mosi{grid-template-columns:repeat(2,minmax(0,1fr))}.telemedicina-page .stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:820px){.tele-hero{grid-template-columns:1fr}.tele-hero__copy{padding:30px 26px}.tele-hero__visual{display:none}.telemedicina-page .toolbar{grid-template-columns:1fr 1fr}.search-field,.telemedicina-page .contador{grid-column:1/-1}}
        @media(max-width:650px){.telemedicina-page .stats,.telemedicina-page .grid-mosi,.telemedicina-page .toolbar{grid-template-columns:1fr}.search-field,.telemedicina-page .contador{grid-column:auto}.telemedicina-page .stat{min-height:80px}.tele-hero{border-radius:18px}.tele-hero h1{font-size:29px}}

        /* Ajuste minimalista: superficies planas y color únicamente como acento. */
        body.telemedicina-page { background:#F5F7F7; }
        body.telemedicina-page.tema-mdm-oscuro { background:#0D1416 !important; }
        .telemedicina-page .tele-hero {
            display:block; min-height:0; margin:0 0 28px; overflow:visible;
            border:0; border-radius:0; color:var(--texto); background:transparent; box-shadow:none;
        }
        .telemedicina-page .tele-hero::after,
        .telemedicina-page .tele-hero__visual { display:none; }
        .telemedicina-page .tele-hero__copy { display:block; padding:4px 0 0; }
        .telemedicina-page .tele-hero .eyebrow { margin-bottom:9px; color:var(--petroleo-fuerte); }
        .telemedicina-page .tele-hero .eyebrow::before { width:6px; height:6px; background:var(--petroleo); box-shadow:none; }
        .telemedicina-page .tele-hero h1 { margin-bottom:8px; color:var(--texto); font-size:clamp(27px,3vw,36px); line-height:1.12; letter-spacing:-.025em; }
        .telemedicina-page .tele-hero p { max-width:760px; color:var(--texto-suave); font-size:13.5px; line-height:1.6; }
        .telemedicina-page .tele-hero .acciones { position:absolute; top:30px; right:clamp(20px,3.3vw,52px); margin:0; }
        .telemedicina-page .tele-hero .btn { border-color:var(--linea); color:var(--texto); background:var(--bg-elevada); backdrop-filter:none; }
        .telemedicina-page .tele-hero .btn:hover { border-color:var(--petroleo); color:var(--petroleo-fuerte); background:var(--bg-elevada); }
        .telemedicina-page .tele-hero .btn.primario { border-color:var(--petroleo-fuerte); color:#FFF; background:var(--petroleo-fuerte); }
        .telemedicina-page .stats { gap:10px; }
        .telemedicina-page .stat,
        .telemedicina-page .stat:nth-child(n+2) {
            min-height:82px; padding:14px 15px; border-radius:11px; box-shadow:none;
        }
        .telemedicina-page .stat::after { display:none; }
        .telemedicina-page .stat-icon { width:36px; height:36px; border-radius:9px; }
        .telemedicina-page .stat strong { font-size:22px; }
        /* Esta ficha dice un nombre, no un numero: con 22px se sale de la ficha. */
        .telemedicina-page .stat strong.stat-texto { font-size:14px; line-height:1.25; overflow:hidden; text-overflow:ellipsis; }
        .telemedicina-page .toolbar { padding:14px; border-radius:12px; box-shadow:none; }
        .telemedicina-page .grid-mosi { grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
        .telemedicina-page .mosi { border-radius:12px; box-shadow:none; }
        .telemedicina-page .mosi::before { width:3px; height:auto; inset:0 auto 0 0; }
        .telemedicina-page .mosi:hover,.telemedicina-page .mosi:focus-visible { transform:none; border-color:var(--petroleo-fuerte); box-shadow:0 8px 24px rgba(23,65,59,.07); }
        .telemedicina-page .mosi-top { padding:17px 17px 13px 19px; }
        .telemedicina-page .mosi-icon { width:40px; height:40px; border-radius:10px; }
        .telemedicina-page .mosi-ubicacion { margin:0 17px 0 19px; }
        .telemedicina-page .mosi-meta { margin:13px 17px 0 19px; }
        .telemedicina-page .mosi-footer { padding:12px 17px 14px 19px; }
        @media(max-width:900px){.telemedicina-page .tele-hero .acciones{position:static;margin-top:18px}.telemedicina-page .grid-mosi{grid-template-columns:1fr}}

        /* Directorio operativo: presentación compacta, sin mosaico de cards. */
        .telemedicina-page .principal { width:min(100%,1360px); }
        .telemedicina-page .tele-hero {
            margin-bottom:18px; padding:24px 26px; border:1px solid var(--linea);
            border-radius:14px; background:var(--bg-elevada); box-shadow:none;
        }
        .telemedicina-page .tele-hero__copy { padding:0; }
        .telemedicina-page .tele-hero h1 { font-size:clamp(24px,2.6vw,32px); }
        .telemedicina-page .tele-hero .acciones { top:24px; right:26px; }
        .telemedicina-page .stats {
            /* 10 fichas desde que existe "Temporada". Este numero hay que tocarlo a mano
               cada vez que se anade una: si no, la ultima cae sola a una segunda fila.
               Ya paso al pasar de 8 a 9. */
            grid-template-columns:repeat(10,minmax(0,1fr)); gap:0; margin-bottom:16px;
            border:1px solid var(--linea); border-radius:12px; overflow:hidden; background:var(--bg-elevada);
        }
        .telemedicina-page .stat,
        .telemedicina-page .stat:nth-child(n+2) {
            min-height:76px; padding:13px 12px; border:0; border-right:1px solid var(--linea-suave);
            border-radius:0; background:transparent;
        }
        .telemedicina-page .stat:last-child { border-right:0; }
        .telemedicina-page .stat-icon { width:31px; height:31px; border-radius:8px; }
        .telemedicina-page .stat-icon svg { width:15px; height:15px; }
        .telemedicina-page .stat small { font-size:8.5px; }
        .telemedicina-page .stat strong { font-size:20px; }
        @media(max-width:1250px){
            .telemedicina-page .stats { grid-template-columns:repeat(3,minmax(0,1fr)); }
            .telemedicina-page .stat { border-bottom:1px solid var(--linea-suave); }
            .telemedicina-page .stat:nth-child(3n) { border-right:0; }
            .telemedicina-page .stat:nth-child(n+10) { border-bottom:0; }
        }
        .telemedicina-page .toolbar {
            margin-bottom:18px; padding:12px; border-radius:11px; background:var(--bg-elevada);
        }
        .directorio-head { display:flex; align-items:flex-end; justify-content:space-between; gap:16px; margin:4px 1px 10px; }
        .directorio-head h2 { margin:0 0 3px; color:var(--texto); font:700 15px 'Space Grotesk',sans-serif; }
        .directorio-head p { margin:0; color:var(--texto-tenue); font-size:11.5px; }
        .directorio-leyenda { color:var(--texto-tenue); font-size:10.5px; white-space:nowrap; }
        .telemedicina-page .grid-mosi { display:flex; flex-direction:column; gap:8px; }
        .telemedicina-page .mosi {
            display:grid; grid-template-columns:minmax(245px,.85fr) minmax(210px,.7fr) minmax(320px,1.1fr);
            align-items:center; border-radius:10px; box-shadow:none; overflow:hidden;
        }
        .telemedicina-page .mosi::before { inset:0 auto 0 0; width:3px; height:auto; }
        .telemedicina-page .mosi:hover,.telemedicina-page .mosi:focus-visible { transform:none; box-shadow:none; background:var(--bg-elevada-2); }
        .telemedicina-page .mosi-top { min-width:0; padding:15px 15px 15px 18px; }
        .telemedicina-page .mosi-icon { width:36px; height:36px; border-radius:9px; }
        .telemedicina-page .mosi h3 { font-size:14px; }
        .telemedicina-page .mosi-ubicacion {
            min-width:0; margin:0; padding:10px 14px; border:0; border-left:1px solid var(--linea-suave);
            border-right:1px solid var(--linea-suave); border-radius:0; background:transparent;
        }
        .telemedicina-page .mosi-meta { min-width:0; margin:0; padding:0 12px; border:0; }
        .telemedicina-page .mosi-meta .dato { padding:8px 10px; }
        .telemedicina-page .mosi-footer {
            grid-column:1/-1; display:grid; grid-template-columns:155px 1fr; align-items:center;
            gap:12px; padding:9px 15px 9px 18px; border-top:1px solid var(--linea-suave); background:var(--bg-elevada-2);
        }
        .telemedicina-page .mosi-footer-label { margin:0; }
        .telemedicina-page .links { min-height:22px; }
        @media(max-width:1180px){
            .telemedicina-page .stats{grid-template-columns:repeat(4,minmax(0,1fr))}
            .telemedicina-page .stat:nth-child(4n){border-right:0}
            .telemedicina-page .stat:nth-child(-n+8){border-bottom:1px solid var(--linea-suave)}
            .telemedicina-page .mosi{grid-template-columns:minmax(230px,.8fr) minmax(0,1.2fr)}
            .telemedicina-page .mosi-ubicacion{display:none}
        }
        @media(max-width:760px){
            .telemedicina-page .stats{grid-template-columns:repeat(2,minmax(0,1fr))}
            .telemedicina-page .stat:nth-child(2n){border-right:0}
            .telemedicina-page .stat:nth-child(-n+8){border-bottom:1px solid var(--linea-suave)}
            .telemedicina-page .mosi{display:block}
            .telemedicina-page .mosi-meta{margin:0 16px 12px;padding:0;border-top:1px solid var(--linea-suave);border-bottom:1px solid var(--linea-suave)}
            .telemedicina-page .mosi-footer{display:block;padding:11px 16px 12px 18px}
            .telemedicina-page .mosi-footer-label{margin-bottom:7px}
            .directorio-leyenda{display:none}
        }
        /* Los dos botones del encabezado van en position:absolute sobre el hero,
           anclados arriba a la derecha. Solo volvían al flujo a 900px, así que
           durante todo el tramo intermedio -- justo el de media pantalla --
           quedaban encima del título y del texto. Vuelven al flujo mucho antes,
           en el mismo punto en el que la barra lateral pasa a ser riel de
           iconos, para que el encabezado cambie de forma una sola vez. */
        @media(max-width:1280px){
            .telemedicina-page .tele-hero .acciones{ position:static; margin-top:18px; }
        }

        /* ─── Vista de nodos ──────────────────────────────────────────────────
           La misma informacion en cuadrados pequenios, cuatro por fila. Sirve
           para otra pregunta distinta: la vista de lista responde "como esta
           esta cabina", y esta responde "como esta el parque" de un vistazo,
           sin tener que bajar.
           Solo cambia la forma. El filtro, el orden y la paginacion son los
           mismos, porque los decide el servidor. */
        .directorio-barra { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin:0 0 15px; }
        .directorio-barra .filtros-sem { margin:0; }

        .vista-switch { display:inline-flex; gap:2px; padding:3px; border:1px solid var(--linea); border-radius:10px; background:var(--bg-elevada-2); }
        .vista-switch button {
            display:inline-flex; align-items:center; gap:6px; padding:6px 11px; border:0; border-radius:7px;
            background:transparent; color:var(--texto-tenue); font:700 11px 'Space Grotesk',sans-serif;
            cursor:pointer; transition:background .16s ease, color .16s ease;
        }
        .vista-switch button i, .vista-switch button svg { width:14px; height:14px; }
        .vista-switch button:hover { color:var(--texto); }
        .vista-switch button[aria-pressed="true"] { background:var(--bg-elevada); color:var(--petroleo); box-shadow:0 1px 3px rgba(2,12,18,.12); }
        .vista-switch button:focus-visible { outline:2px solid var(--petroleo); outline-offset:2px; }

        /* Los nodos llenan todo el ancho disponible con un minimo de 196 px: en
           una pantalla de escritorio salen seis o siete por fila, y en una muy
           ancha ocho. Se puso un minimo en lugar de un numero fijo de columnas
           porque con ocho fijas el cuadrado bajaba de 160 px y el contenido no
           cabia: la hora de la ultima conexion salia cortada.
           Va con una clase de mas que la regla de la lista, asi que gana sin
           necesidad de !important. */
        .telemedicina-page .grid-mosi.vista-nodos {
            display:grid; grid-template-columns:repeat(auto-fill,minmax(196px,1fr)); gap:1rem;
        }

        .nodo {
            position:relative; display:flex; flex-direction:column; gap:3px;
            aspect-ratio:1/1; padding:14px 14px 12px; border:1px solid var(--linea); border-radius:14px;
            background:var(--bg-elevada); color:inherit; cursor:pointer; overflow:visible;
            transition:border-color .18s ease, transform .18s ease, box-shadow .18s ease;
        }
        .nodo:hover, .nodo:focus-visible { transform:translateY(-2px); border-color:var(--onda); box-shadow:0 10px 24px rgba(2,12,18,.14); outline:none; }
        .nodo.sem-verde { --onda:var(--petroleo); }
        .nodo.sem-ambar { --onda:var(--ambar); }
        .nodo.sem-rojo  { --onda:var(--critico); }

        .nodo-cabeza { display:flex; align-items:center; gap:7px; }
        /* El corazon es ahora lo unico que dice el estado sin depender del
           latido -- se quito el punto de la esquina --, asi que lleva ademas un
           aro de su color para que se lea tambien en una captura o con el
           movimiento desactivado. */
        .nodo-icono { width:32px; height:32px; display:grid; place-items:center; border-radius:10px;
                      background:var(--petroleo-wash); color:var(--petroleo); flex:none;
                      box-shadow:inset 0 0 0 1.5px var(--onda); }
        .nodo-icono i, .nodo-icono svg { width:16px; height:16px; }
        .nodo.sem-ambar .nodo-icono { background:var(--ambar-wash); color:var(--ambar); }
        .nodo.sem-rojo  .nodo-icono { background:var(--critico-wash); color:var(--critico); }
        .nodo h3 { margin:8px 0 0; font:700 12.5px 'Space Grotesk',sans-serif; line-height:1.24; color:var(--texto);
                   display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
        .nodo-serie { color:var(--texto-tenue); font-size:10px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .nodo-pie { margin-top:auto; display:flex; align-items:center; justify-content:space-between; gap:6px;
                    padding-top:8px; border-top:1px solid var(--linea-suave); color:var(--texto-tenue); font-size:9.5px; }
        .nodo-pie b { color:var(--texto-suave); font-weight:700; }
        .nodo-ver { color:var(--texto-suave); font-size:9.5px; white-space:nowrap; }
        /* El porque del color. Un renglon y basta: si se parte en dos, las
           esferas y el pie bailan de una tarjeta a otra. */
        .nodo-motivo { margin-top:5px; font-size:9.5px; font-weight:700; line-height:1.2;
            white-space:nowrap; overflow:hidden; text-overflow:ellipsis; color:var(--ambar); }
        .nodo.sem-rojo .nodo-motivo { color:var(--critico); }
        /* Boton de actualizar: solo existe cuando el servidor tiene una version
           mas alta que la que reporta esta cabina. Va al pie y ocupa el ancho
           entero para que se lea como una accion sobre la tarjeta y no como un
           dato mas del pie. */
        .nodo-upd {
            margin-top:7px; width:100%; display:flex; align-items:center; justify-content:center; gap:5px;
            padding:5px 6px; border-radius:7px; cursor:pointer;
            background:color-mix(in srgb, var(--azul, #5B8DEF) 12%, transparent);
            border:1px solid color-mix(in srgb, var(--azul, #5B8DEF) 34%, transparent);
            color:var(--azul, #5B8DEF); font:800 9.5px 'Space Grotesk',sans-serif; letter-spacing:.03em;
            transition:background .15s ease, border-color .15s ease, color .15s ease;
        }
        .nodo-upd i, .nodo-upd svg { width:11px; height:11px; }
        .nodo-upd:hover:not(:disabled) { background:color-mix(in srgb, var(--azul, #5B8DEF) 22%, transparent);
                                         border-color:var(--azul, #5B8DEF); }
        .nodo-upd:focus-visible { outline:2px solid var(--azul, #5B8DEF); outline-offset:1px; }
        .nodo-upd:disabled { cursor:default; opacity:.85; }
        /* En camino + reintentar: el aviso ocupa el ancho y el reintento es un
           cuadrado al lado, para que no compita con el. */
        .nodo-upd-par { display:flex; gap:5px; align-items:stretch; }
        .nodo-upd-par .nodo-upd { margin-top:7px; }
        .nodo-upd-par .nodo-upd:first-child { flex:1 1 auto; width:auto; }
        .nodo-upd-re { flex:0 0 auto; width:28px; padding:5px 0; }
        /* En camino: ya se lanzo y la cabina aun no ha reportado la instalacion. */
        .nodo-upd.en-camino { background:color-mix(in srgb, var(--ambar) 12%, transparent);
                              border-color:color-mix(in srgb, var(--ambar) 34%, transparent);
                              color:var(--ambar); }
        .nodo-upd.malo { background:color-mix(in srgb, var(--critico) 12%, transparent);
                         border-color:color-mix(in srgb, var(--critico) 34%, transparent);
                         color:var(--critico); }
        .nodo-upd.bien { background:color-mix(in srgb, var(--petroleo) 12%, transparent);
                         border-color:color-mix(in srgb, var(--petroleo) 34%, transparent);
                         color:var(--petroleo); }
        /* En la esquina solo quedan los errores recientes. Los pendientes de
           sincronizar se quitaron: estaban casi siempre, y un numero que se ve
           siempre deja de leerse. Siguen en la ficha. */
        .nodo-alertas { position:absolute; top:-6px; right:-6px; display:flex; gap:4px; }
        .nodo-alertas span {
            min-width:19px; height:19px; padding:0 5px; display:grid; place-items:center; border-radius:999px;
            font:800 9.5px 'Space Grotesk',sans-serif; border:2px solid var(--bg);
        }
        .nodo-alertas .err  { background:var(--critico-wash); color:var(--critico); }

        /* Actividad del dia. Van las tres siempre, aunque esten a cero, para que
           la fila ocupe el mismo sitio en todos los nodos y el ojo pueda comparar
           en vertical. Lo que esta a cero se apaga en gris: sigue ahi, pero deja
           de competir por la atencion. Cada esfera abre su listado. */
        .nodo-conts { display:flex; align-items:center; gap:6px; margin-top:8px; }
        .nodo-conts .cont {
            min-width:22px; height:22px; padding:0 6px; display:grid; place-items:center;
            border:0; border-radius:999px; font:800 10px 'Space Grotesk',sans-serif; letter-spacing:-.2px;
            cursor:pointer; transition:transform .14s ease, box-shadow .14s ease;
        }
        .nodo-conts .cont:hover { transform:scale(1.12); }
        .nodo-conts .cont:focus-visible { outline:2px solid var(--petroleo); outline-offset:2px; }
        .nodo-conts .tel { background:var(--azul-wash); color:var(--azul); }
        .nodo-conts .con { background:var(--petroleo-wash); color:var(--petroleo); }
        .nodo-conts .int { background:var(--critico-wash); color:var(--critico); }
        .nodo-conts .cero { background:var(--linea-suave); color:var(--texto-tenue); }

        /* Los dos paneles que se abren dentro del cuadrado: los datos generales
           y el listado de una esfera. No son modales a proposito: se pueden
           tener varios abiertos y compararlos sin perder la rejilla de vista. */
        .nodo-info-btn {
            width:22px; height:22px; display:grid; place-items:center; flex:none; padding:0; margin-left:auto;
            border:1px solid var(--linea); border-radius:7px; background:transparent;
            color:var(--texto-tenue); cursor:pointer; transition:color .15s ease, border-color .15s ease, background .15s ease;
        }
        .nodo-info-btn i, .nodo-info-btn svg { width:13px; height:13px; }
        .nodo-info-btn:hover { color:var(--texto); border-color:var(--texto-tenue); }
        .nodo-info-btn:focus-visible { outline:2px solid var(--petroleo); outline-offset:1px; }
        .nodo.info-abierta .nodo-info-btn { background:var(--onda); border-color:var(--onda); color:#fff; }
        .nodo-panel {
            position:absolute; inset:0; z-index:3; display:flex; flex-direction:column;
            padding:12px; border-radius:inherit; background:var(--bg-elevada);
            opacity:0; pointer-events:none; transition:opacity .16s ease;
        }
        .nodo.info-abierta .nodo-info, .nodo.lista-abierta .nodo-lista { opacity:1; pointer-events:auto; }
        .nodo-panel h4 { margin:0 0 8px; font:800 9px 'Space Grotesk',sans-serif; letter-spacing:.09em;
                         text-transform:uppercase; color:var(--texto-tenue); flex:none; }
        .nodo-panel h4 .n { color:var(--texto); }
        .nodo-cuerpo { flex:1; min-height:0; overflow:auto; }
        .nodo-info dl { margin:0; display:flex; flex-direction:column; gap:6px; }
        .nodo-info dl div { display:flex; align-items:baseline; justify-content:space-between; gap:6px; }
        .nodo-info dt { font-size:9.5px; color:var(--texto-tenue); flex:none; }
        /* El selector de temporada vive dentro de la ficha de datos y no en la
           cara de la tarjeta: es un ajuste que se toca de vez en cuando, no un
           dato que haya que leer de un vistazo. */
        .nodo-temp { margin-top:8px; padding-top:8px; border-top:1px solid var(--borde, #ffffff1a); }
        .nodo-temp label { display:block; font-size:9.5px; color:var(--texto-tenue); margin-bottom:4px; }
        .nodo-temp select { width:100%; font:700 10px 'Space Grotesk',sans-serif; color:var(--texto);
            background:var(--fondo-hundido, #0003); border:1px solid var(--borde, #ffffff1a);
            border-radius:6px; padding:5px 6px; cursor:pointer; }
        .nodo-temp select:focus-visible { outline:2px solid var(--azul, #5B8DEF); outline-offset:1px; }
        .nodo-temp select:disabled { opacity:.55; cursor:progress; }
        .nodo-temp .pista { display:block; margin-top:4px; font-size:9px; color:var(--texto-tenue); min-height:11px; }
        .nodo-info dd { margin:0; font-size:10px; font-weight:700; color:var(--texto); text-align:right;
                        white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .nodo-info .si { color:var(--petroleo); }
        .nodo-info .no { color:var(--critico); }
        .nodo-fila { display:flex; align-items:baseline; justify-content:space-between; gap:6px;
                     padding:4px 0; border-bottom:1px solid var(--linea-suave); font-size:9.5px; }
        .nodo-fila:last-child { border-bottom:0; }
        .nodo-fila b { color:var(--texto); font-weight:700; flex:none; }
        .nodo-fila span { color:var(--texto-tenue); text-align:right; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .nodo-vacio { color:var(--texto-tenue); font-size:9.5px; padding:6px 0; }
        .nodo-volver {
            flex:none; margin-top:8px; display:flex; align-items:center; justify-content:center; gap:5px;
            padding:5px 0; border:1px solid var(--linea); border-radius:8px; background:transparent;
            color:var(--texto-suave); font:700 9.5px 'Space Grotesk',sans-serif; cursor:pointer;
            transition:color .15s ease, border-color .15s ease;
        }
        .nodo-volver i, .nodo-volver svg { width:12px; height:12px; }
        .nodo-volver:hover { color:var(--texto); border-color:var(--texto-tenue); }
        .nodo-volver:focus-visible { outline:2px solid var(--petroleo); outline-offset:1px; }
        /* El anillo del latido se mantiene encima del panel: es un borde de 1.5 px,
           no tapa texto, y asi el nodo sigue diciendo como esta con el panel abierto. */
        .nodo::after { z-index:4; }

        /* El latido. Un anillo que sale del borde del nodo con su color y se
           abre hacia fuera perdiendo fuerza, mas un lavado interno que respira
           con el. A diferencia del barrido de la lista, aqui el pulso no cruza
           el nodo: nace en todo su contorno a la vez, que es lo que hace que
           una rejilla de cuadrados lata en lugar de desfilar.
           Se animan transform y opacity y nada mas, asi que el coste no cambia
           con el numero de nodos. */
        .nodo::after {
            content:""; position:absolute; inset:0; border-radius:inherit; pointer-events:none;
            border:1.5px solid var(--onda); opacity:0; transform:scale(1); will-change:transform,opacity;
            animation:mosi-latido var(--latido-tiempo,3.2s) ease-out var(--onda-retraso,0s) infinite;
        }
        .nodo::before {
            content:""; position:absolute; inset:0; border-radius:inherit; pointer-events:none;
            background:radial-gradient(circle at 50% 120%, var(--onda) 0%, transparent 70%);
            opacity:0; will-change:opacity;
            animation:mosi-respiro var(--latido-tiempo,3.2s) ease-in-out var(--onda-retraso,0s) infinite;
        }
        /* Cuanto peor esta la cabina, mas seguido late. */
        .nodo.sem-rojo  { --latido-tiempo:1.8s; --latido-pico:.55; --respiro-pico:.14; }
        .nodo.sem-ambar { --latido-tiempo:3.2s; --latido-pico:.45; --respiro-pico:.11; }
        .nodo.sem-verde { --latido-tiempo:5.5s; --latido-pico:.38; --respiro-pico:.09; }
        @keyframes mosi-latido {
            0%        { opacity:var(--latido-pico,.45); transform:scale(.985); }
            60%, 100% { opacity:0; transform:scale(1.055); }
        }
        @keyframes mosi-respiro {
            0%, 100% { opacity:0; }
            22%      { opacity:var(--respiro-pico,.11); }
        }
        @media (prefers-reduced-motion: reduce) { .nodo::after, .nodo::before { animation:none; display:none; } }

        @media(max-width:420px){ .nodo { aspect-ratio:auto; } }
    </style>
</head>
<body class="tema-oscuro telemedicina-page">
<div class="app">
    <aside class="sidebar">
        <div class="marca"><img class="marca-logo" src="assets/img/logo.png" alt="MDM"></div>
        <?php require __DIR__ . '/partials/menu.php'; ?>
    </aside>
    <main class="principal">
        <header class="tele-hero">
            <div class="tele-hero__copy">
                <div class="eyebrow">Centro de control clínico</div>
                <h1>Módulos MOSI y telemedicina</h1>
                <p>Supervisa la conectividad de cada consultorio, identifica incidencias y administra las máquinas dispensadoras vinculadas desde una sola vista.</p>
                <div class="acciones"><?php if ($esAdmin): ?><button class="btn" id="nuevo-grupo"><i data-lucide="folder-plus"></i>Crear grupo</button><button class="btn primario" id="nuevo-mosi"><i data-lucide="plus"></i>Registrar módulo MOSI</button><?php endif; ?></div>
            </div>
            <div class="tele-hero__visual" aria-hidden="true">
                <div class="network-console">
                    <div class="network-live"><i></i>Supervisión activa</div>
                    <div class="network-symbol"><span><i data-lucide="pill"></i></span><span class="central"><i data-lucide="heart-pulse"></i></span><span><i data-lucide="stethoscope"></i></span></div>
                    <strong>Red clínica MOSI</strong><small>Telemedicina, módulos y dispensación conectados.</small>
                </div>
            </div>
        </header>

        <section class="stats">
            <article class="stat"><span class="stat-icon"><i data-lucide="monitor-smartphone"></i></span><div><small>Total MOSI</small><strong id="s-total">—</strong></div></article>
            <article class="stat online"><span class="stat-icon"><i data-lucide="wifi"></i></span><div><small>En línea</small><strong id="s-online">—</strong></div></article>
            <article class="stat offline"><span class="stat-icon"><i data-lucide="wifi-off"></i></span><div><small>Sin conexión</small><strong id="s-offline">—</strong></div></article>
            <article class="stat"><span class="stat-icon"><i data-lucide="circle-dashed"></i></span><div><small>Sin primer latido</small><strong id="s-nunca">—</strong></div></article>
            <article class="stat warn"><span class="stat-icon"><i data-lucide="shield-alert"></i></span><div><small>Token rechazado</small><strong id="s-rechazadas">—</strong></div></article>
            <article class="stat mant"><span class="stat-icon"><i data-lucide="wrench"></i></span><div><small>Mantenimiento</small><strong id="s-mant">—</strong></div></article>
            <article class="stat mant"><span class="stat-icon"><i data-lucide="refresh-cw"></i></span><div><small>Por sincronizar</small><strong id="s-pendientes">—</strong></div></article>
            <article class="stat offline"><span class="stat-icon"><i data-lucide="triangle-alert"></i></span><div><small>Errores recientes</small><strong id="s-errores">—</strong></div></article>
            <article class="stat"><span class="stat-icon"><i data-lucide="download"></i></span><div><small>Actualizaciones</small><strong id="s-actualizaciones">—</strong></div></article>
            <article class="stat"><span class="stat-icon"><i data-lucide="sparkles"></i></span><div><small>Temporada</small><strong id="s-temporada" class="stat-texto">—</strong></div></article>
        </section>

        <section class="toolbar" aria-label="Filtros de módulos MOSI">
            <label class="filter-field search-field"><span>Buscar módulo</span><i data-lucide="search"></i><input type="search" id="buscar" placeholder="Nombre, serie, ubicación o vending…"></label>
            <label class="filter-field"><span>Temporada (todas)</span><select id="f-temporada" title="Cambia el adorno de TODAS las cabinas a la vez"></select></label>
            <label class="filter-field"><span>Grupo operativo</span><select id="f-grupo"><option value="">Todos los grupos</option></select></label>
            <label class="filter-field"><span>Conectividad</span><select id="f-conexion"><option value="">Todos los estados</option><option value="online">En línea</option><option value="offline">Sin conexión</option><option value="nunca">Nunca conectada</option></select></label>
            <div class="contador" id="contador">Cargando…</div>
        </section>
        <div class="directorio-head">
            <div><h2>Directorio de módulos</h2><p>Selecciona un equipo para consultar su estado, sensores, eventos y vendings asociadas.</p></div>
            <span class="directorio-leyenda">Estado · ubicación · conectividad · operación</span>
        </div>
        <div class="directorio-barra">
            <div class="filtros-sem" id="filtros-sem" role="group" aria-label="Filtrar módulos por estado">
                <button type="button" class="p-todas" data-sem="todas" aria-pressed="true">Todas</button>
                <button type="button" class="p-verde" data-sem="verde" aria-pressed="false">En línea</button>
                <button type="button" class="p-pendiente" data-sem="pendiente" aria-pressed="false">Pendiente</button>
                <button type="button" class="p-rojo" data-sem="rojo" aria-pressed="false">Sin conexión</button>
            </div>
            <div class="vista-switch" id="vista-switch" role="group" aria-label="Modo de vista del directorio">
                <button type="button" data-vista="lista" aria-pressed="true"><i data-lucide="rows-3"></i>Lista</button>
                <button type="button" data-vista="nodos" aria-pressed="false"><i data-lucide="grid-2x2"></i>Nodos</button>
            </div>
        </div>
        <section class="grid-mosi" id="lista"><div class="vacio">Cargando módulos MOSI…</div></section>
        <div class="paginacion" id="paginacion" hidden><button class="btn" id="anterior">Anterior</button><span id="pag-texto"></span><button class="btn" id="siguiente">Siguiente</button></div>
    </main>
</div>

<div class="overlay" id="modal-mosi"><form class="modal" id="form-mosi">
    <div class="modal-head"><h2 id="form-titulo">Dar de alta MOSI</h2><button type="button" class="cerrar" data-cerrar>&times;</button></div>
    <div class="modal-body"><div class="form-grid">
        <input type="hidden" id="m-id">
        <div class="campo"><label>Nombre del módulo *</label><input id="m-nombre" maxlength="140" required></div>
        <div class="campo"><label>Número de serie *</label><input id="m-serie" maxlength="100" required></div>
        <div class="campo"><label>Grupo</label><select id="m-grupo"><option value="">Sin grupo</option></select></div>
        <div class="campo"><label>Estatus</label><select id="m-estatus"><option value="activo">Activo</option><option value="mantenimiento">Mantenimiento</option><option value="baja">Baja</option></select></div>
        <div class="campo"><label>Fabricante</label><input id="m-fabricante" maxlength="100"></div>
        <div class="campo"><label>Modelo</label><input id="m-modelo" maxlength="100"></div>
        <div class="campo"><label>Ubicación</label><input id="m-ubicacion" maxlength="180"></div>
        <div class="campo"><label>Consultorio</label><input id="m-consultorio" maxlength="100"></div>
        <div class="campo"><label>IP local</label><input id="m-ip" maxlength="64" placeholder="192.168.1.20"></div>
        <div class="campo"><label>MAC address</label><input id="m-mac" maxlength="32"></div>
        <div class="campo"><label>Tipo de conexión</label><select id="m-conexion"><option value="">Sin especificar</option><option>Ethernet</option><option>WiFi</option><option>4G</option><option>5G</option></select></div>
        <div class="campo"><label>Versión de software</label><input id="m-version" maxlength="60"></div>
        <div class="campo completo"><label>Vending enlazada</label><input type="search" id="buscar-maquina" placeholder="Filtrar por serie o nombre" style="margin-bottom:8px"><div class="maquinas-box" id="maquinas-box"></div><small>Selecciona una sola vending principal. Las esclavas forman parte de su misma unidad.</small></div>
        <div class="campo completo"><label>Notas técnicas</label><textarea id="m-notas" maxlength="700"></textarea></div>
    </div></div>
    <div class="modal-foot"><span class="mensaje" id="m-mensaje"></span><button type="button" class="btn" data-cerrar>Cancelar</button><button class="btn primario" type="submit">Guardar MOSI</button></div>
</form></div>

<div class="overlay" id="modal-grupo"><form class="modal chico" id="form-grupo">
    <div class="modal-head"><h2>Nuevo grupo MOSI</h2><button type="button" class="cerrar" data-cerrar>&times;</button></div>
    <div class="modal-body"><div class="form-grid">
        <div class="campo"><label>Clave *</label><input id="g-clave" maxlength="30" required placeholder="NORTE-01"></div>
        <div class="campo"><label>Nombre *</label><input id="g-nombre" maxlength="120" required></div>
        <div class="campo completo"><label>Responsable</label><input id="g-responsable" maxlength="120"></div>
        <div class="campo completo"><label>Descripción</label><textarea id="g-descripcion" maxlength="400"></textarea></div>
    </div></div>
    <div class="modal-foot"><span class="mensaje" id="g-mensaje"></span><button type="button" class="btn" data-cerrar>Cancelar</button><button class="btn primario" type="submit">Guardar grupo</button></div>
</form></div>

<div class="overlay" id="modal-detalle"><div class="modal ficha">
    <div class="modal-head"><h2>Ficha técnica MOSI</h2><button type="button" class="cerrar" data-cerrar>&times;</button></div>
    <div class="modal-body" id="detalle"></div>
    <div class="modal-foot"><?php if ($esAdmin): ?><button class="btn" id="activar-mosi"><i data-lucide="key-round"></i>Generar activación</button><button class="btn" id="editar-mosi"><i data-lucide="pencil"></i>Editar</button><?php endif; ?><button class="btn primario" data-cerrar>Cerrar</button></div>
</div></div>

<script src="assets/js/comun.js?v=20261013-1"></script>
<script>
    /* El catalogo lo manda PHP para que no haya dos listas que mantener: si
       alguien anade una temporada en TemporadaVisual::CATALOGO, aparece aqui
       sola. La cabina tiene su gemela, y esa si hay que tocarla a mano. */
    const TEMPORADAS = <?= json_encode(TemporadaVisual::CATALOGO, JSON_UNESCAPED_UNICODE) ?>;
    const TEMPORADA_NINGUNA = <?= json_encode(TemporadaVisual::NINGUNA) ?>;
const ES_ADMIN = <?= $esAdmin ? 'true' : 'false' ?>;
const PAGE_SIZE = 24;
let pagina = 1, total = 0, catalogos = {grupos:[], maquinas:[]}, seleccionada = null, debounce;
const $ = id => document.getElementById(id);
const valor = id => $(id).value.trim();

function estadoBadge(m) {
    // 'rechazada' va primero: la cabina esta encendida y llamando, y su token es lo que
    // no sirve. Mostrarla como "sin conexion" manda al tecnico a revisar la red de una
    // cabina que tiene red de sobra.
    if (m.estado_conexion === 'rechazada') return '<span class="badge rechazada" title="La cabina sigue llamando, pero el servidor rechaza su token">Token rechazado</span>';
    if (m.estado_conexion === 'online') return '<span class="badge online">En línea</span>';
    if (m.estado_conexion === 'offline') return '<span class="badge offline">Sin conexión</span>';
    return '<span class="badge nunca">Nunca conectada</span>';
}
function tiempoConexion(m) {
    if (m.estado_conexion === 'rechazada') {
        const r = Math.max(0, Number(m.segundos_desde_rechazo) || 0);
        const hace = r < 60 ? 'hace menos de 1 min' : (r < 3600 ? `hace ${Math.floor(r/60)} min` : `hace ${Math.floor(r/3600)} h`);
        return `Rechazada ${hace}`;
    }
    if (m.estado_conexion === 'nunca_conectada') return 'Sin primer latido';
    const s = Math.max(0, Number(m.segundos_desde_conexion)||0);
    if (s < 60) return 'Hace menos de 1 min';
    if (s < 3600) return `Hace ${Math.floor(s/60)} min`;
    if (s < 86400) return `Hace ${Math.floor(s/3600)} h`;
    return `Hace ${Math.floor(s/86400)} d`;
}
let servidorApp = null;
/**
 * La version mas alta publicada en el canal MOSI que se puede lanzar a mano,
 * dirigidas incluidas. No es lo mismo que servidorApp, que solo cuenta las
 * abiertas porque es la que decide el semaforo.
 */
let appDisponible = null;

/**
 * Dos pastillas: version instalada en el modulo y version publicada en el servidor.
 * El atraso se mide en NUMERO DE PUBLICACIONES saltadas (versiones_atras, que calcula
 * el backend), no restando version_code, porque esos numeros no son consecutivos.
 */
function pillsVersion(m) {
    if (!servidorApp) return '';
    const srv = servidorApp.version_name || ('v' + servidorApp.version_code);
    const codigo = m.version_code === null || m.version_code === undefined ? null : Number(m.version_code);
    const suyo = m.version_software || (codigo !== null ? 'v' + codigo : null);
    const iguales = codigo !== null && codigo === Number(servidorApp.version_code);
    const atras = m.versiones_atras === null || m.versiones_atras === undefined ? null : Number(m.versiones_atras);

    let claseModulo, titulo;
    if (codigo === null) {
        claseModulo = 'sinreporte';
        titulo = 'El modulo aun no ha reportado su version';
    } else if (iguales) {
        claseModulo = 'igual';
        titulo = 'Al dia con el servidor';
    } else if (atras !== null && atras <= 5) {
        claseModulo = 'atrasada';
        titulo = atras + ' version' + (atras === 1 ? '' : 'es') + ' por detras del servidor';
    } else {
        claseModulo = 'obsoleta';
        titulo = (atras === null ? 'Version distinta a la del servidor' : atras + ' versiones por detras del servidor');
    }

    return `<div class="mosi-versiones">
        <span class="ver-pill ${claseModulo}" title="${escapeHtml(titulo)}"><small>App</small>${escapeHtml(suyo || 'Sin reporte')}</span>
        <span class="ver-pill ${iguales ? 'igual' : 'servidor'}" title="Version publicada en el canal MOSI"><small>Servidor</small>${escapeHtml(srv)}</span>
    </div>`;
}

/**
 * El color de la tarjeta, con las tres reglas del directorio:
 *
 *   rojo  -- no contesta (sin conexion, nunca conectada) o su token esta siendo
 *            rechazado: la cabina llama, pero para el servidor no es nadie.
 *   ambar -- contesta, pero algo pide atencion: no trae la version publicada en
 *            el canal, o reporto cortes de internet en las ultimas 24 h.
 *   verde -- en linea, con la app del servidor y sin cortes recientes.
 *
 * Una cabina que no ha reportado version cae en ambar y no en verde: no saber
 * que version corre no es lo mismo que saber que esta al dia.
 */
function semaforoMosi(m) {
    const estado = m.estado_conexion;
    if (estado !== 'online') return 'rojo';

    if (Number(m.intermitencias_recientes) > 0) return 'ambar';
    if (Number(m.actualizacion_disponible)) return 'ambar';
    if (servidorApp) {
        const codigo = m.version_code === null || m.version_code === undefined ? null : Number(m.version_code);
        if (codigo === null || codigo !== Number(servidorApp.version_code)) return 'ambar';
    }
    return 'verde';
}

/**
 * Por que esta cabina no esta en verde. Devuelve [] si lo esta.
 *
 * Es el gemelo de semaforoMosi: mismas condiciones, en el mismo orden, pero
 * dichas con palabras. Van juntas a proposito -- si alguien cambia una regla
 * alli y no aqui, el color y el motivo se contradicen, y eso es peor que no
 * dar motivo.
 *
 * Devuelve lista porque las causas de ambar se acumulan: una cabina puede tener
 * cortes de red Y una actualizacion pendiente, y quedarse solo con la primera
 * esconderia trabajo pendiente.
 */
function motivosSemaforo(m) {
    const estado = m.estado_conexion;
    if (estado !== 'online') {
        if (estado === 'rechazada') return ['Token rechazado'];
        if (estado === 'nunca_conectada') return ['Nunca ha conectado'];
        return ['Sin conexión'];
    }

    const motivos = [];
    if (Number(m.intermitencias_recientes) > 0) motivos.push('Cortes de red recientes');
    if (Number(m.actualizacion_disponible)) motivos.push('Actualización pendiente');
    if (servidorApp) {
        const codigo = m.version_code === null || m.version_code === undefined ? null : Number(m.version_code);
        if (codigo === null) motivos.push('No reporta su versión');
        else if (codigo !== Number(servidorApp.version_code)) motivos.push('Versión distinta a la del servidor');
    }
    return motivos;
}

/**
 * Pastilla activa del directorio: 'todas' | 'verde' | 'pendiente' | 'rojo'.
 * Quien filtra de verdad es el servidor -- va en la consulta --; aqui solo se
 * guarda cual esta encendida.
 */
let filtroSemaforo = 'todas';

/**
 * Forma del directorio: 'lista' o 'nodos'. Es lo unico de esta pantalla que se
 * recuerda entre visitas -- el filtro no, porque empezar siempre en "todas"
 * evita creer que faltan cabinas cuando lo que quedo puesto era un filtro --.
 * Quien trabaja mirando el parque entero deja los nodos puestos y los encuentra
 * al volver.
 */
let vistaDirectorio = (() => {
    try { return localStorage.getItem('mosi_vista') === 'nodos' ? 'nodos' : 'lista'; }
    catch (e) { return 'lista'; }  // navegador con el almacenamiento bloqueado
})();

/** Para afinar el orden dentro de la pagina: primero lo rojo, al final lo verde. */
const SEMAFORO_ORDEN = { rojo:0, ambar:1, verde:2 };

function tarjeta(m, indice = 0) {
    const chips = m.maquinas.length ? m.maquinas.slice(0,3).map(v=>`<span class="vending-chip" title="${Number(v.rol_maquina)===2?'Esclava':'Maestra'}"><b>${Number(v.rol_maquina)===2?'E':'M'}</b> ${escapeHtml(v.numero_serie)}</span>`).join('') : '<span class="serie">Sin vending enlazada</span>';
    const operacion = `${Number(m.pendientes_sincronizacion)>0?`<span class="vending-chip pendiente">${Number(m.pendientes_sincronizacion)} por sincronizar</span>`:''}${Number(m.errores_recientes)>0?`<span class="vending-chip alerta">${Number(m.errores_recientes)} error${Number(m.errores_recientes)===1?'':'es'}</span>`:''}`;
    const estadoClase = m.estado_conexion === 'online' ? 'online' : (m.estado_conexion === 'offline' ? 'offline' : 'nunca');
    const sem = semaforoMosi(m);
    // El retraso escalona la onda tarjeta a tarjeta y se reinicia cada 7: mas
    // alla de eso el desfase se nota como desorden, no como ola.
    const retraso = ((indice % 7) * 0.22).toFixed(2);
    const porques = motivosSemaforo(m);
    const porque = porques.length ? escapeHtml(porques.join('. ')) : 'En línea y al día';
    return `<article class="mosi estado-${estadoClase} sem-${sem}" data-id="${m.id_mosi}" style="--onda-retraso:${retraso}s" tabindex="0" role="button" aria-label="Ver ${escapeHtml(m.nombre)}. ${porque}">
        <div class="mosi-top"><div class="mosi-icon" title="${porque}"><i data-lucide="heart-pulse"></i></div><div class="mosi-titulo"><h3>${escapeHtml(m.nombre)}</h3><div class="serie mono">${escapeHtml(m.numero_serie)}</div></div>${estadoBadge(m)}</div>
        ${pillsVersion(m)}
        <div class="mosi-ubicacion"><i data-lucide="map-pin"></i><span>${escapeHtml(m.ubicacion)||'Ubicación no registrada'}</span></div>
        <div class="mosi-meta"><div class="dato"><small>Grupo</small><span>${escapeHtml(m.grupo_nombre)||'Sin grupo'}</span></div><div class="dato"><small>Última señal</small><span>${tiempoConexion(m)}</span></div><div class="dato"><small>Red</small><span>${escapeHtml(m.tipo_conexion)||'No indicada'}</span></div></div>
        <div class="mosi-footer"><span class="mosi-footer-label">Vendings y operación</span><div class="links">${chips}${m.maquinas.length>3?`<span class="serie">+${m.maquinas.length-3}</span>`:''}${operacion}</div></div>
    </article>`;
}
/**
 * Fecha corta para el panel de datos del nodo: "17 dic, 14:32". El formato largo
 * de fechaEventoMosi() no cabe en 140 px.
 */
function fechaCortaMosi(valor) {
    if (!valor) return 'Nunca';
    const f = new Date(String(valor).replace(' ', 'T'));
    return Number.isNaN(f.getTime())
        ? String(valor)
        : f.toLocaleString('es-MX', { day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit' });
}

/**
 * El mismo modulo en cuadrado. Se queda con lo que se puede leer sin acercarse:
 * color, nombre, serie, la actividad de hoy, cuanto hace que hablo y que version
 * lleva. Lo que exige leer con detenimiento -- la ubicacion, el grupo, las
 * vendings -- se queda en la vista de lista y en la ficha.
 *
 * El boton de la lista destapa, sin salir del nodo, los cuatro datos generales
 * que mas se preguntan. Se abre dentro del cuadrado a proposito: asi se pueden
 * tener varios abiertos y compararlos, que con un modal no se puede.
 *
 * Lo que si sube a la esquina son los numeros de pendientes y errores: en una
 * rejilla densa esos dos son el motivo por el que alguien se para en un nodo.
 */
/**
 * El boton de actualizar de una tarjeta, o cadena vacia si no toca.
 *
 * Solo aparece cuando el servidor tiene una version MAS ALTA que la que reporta
 * la cabina. Una cabina que nunca ha reportado version (version_code null) se
 * trata como candidata: no se sabe que lleva, y lanzarle la actualizacion es
 * inofensivo porque la propia cabina compara su versionCode antes de instalar
 * nada.
 *
 * Si ya se le lanzo una y sigue sin instalar, el boton lo dice en vez de invitar
 * a pulsarlo otra vez: volver a lanzar la misma version no adelanta nada.
 */
/**
 * Selector de temporada visual de ESTA cabina.
 *
 * Por cabina y no por parque: asi se decidio. Guardar solo deja escrito cual
 * debe ser; la cabina lo recoge en su siguiente latido, hasta 30 segundos
 * despues. Por eso el texto de abajo dice "lo tomara en ~30 s" y no "listo":
 * decir que ya esta puesto cuando la cabina aun no lo sabe es lo que hace que
 * alguien vaya a mirar la pantalla y crea que no funciona.
 */
function selectorTemporada(m) {
    const actual = m.temporada_visual || TEMPORADA_NINGUNA;
    const opciones = Object.entries(TEMPORADAS).map(([clave, t]) =>
        `<option value="${escapeHtml(clave)}"${clave === actual ? ' selected' : ''}>${escapeHtml(t.nombre)}</option>`
    ).join('');
    const pista = (TEMPORADAS[actual] || {}).pista || '';
    return `<div class="nodo-temp">
        <label for="temp-${m.id_mosi}">Temporada visual</label>
        <select id="temp-${m.id_mosi}" data-temp="${m.id_mosi}">${opciones}</select>
        <span class="pista">${escapeHtml(pista)}</span>
    </div>`;
}

/**
 * Deja el selector de arriba y su ficha diciendo lo que hay en el parque.
 *
 * clave null = el servidor no lo sabe (falta la columna); entonces no se
 * inventa nada: se deja el guion y el selector apagado, porque ofrecer un
 * cambio que no se puede guardar es peor que no ofrecerlo.
 */
function reflejarTemporadaDelParque(clave, mixta) {
    const ficha = $('s-temporada');
    const sel = $('f-temporada');
    if (!ficha || !sel) return;

    if (!clave) {
        ficha.textContent = '—';
        sel.innerHTML = '<option value="">No disponible</option>';
        sel.disabled = true;
        return;
    }

    sel.disabled = false;
    const nombre = (TEMPORADAS[clave] || {}).nombre || clave;
    ficha.textContent = mixta ? `Mixta · ${nombre}` : nombre;
    ficha.title = mixta
        ? `No todas las cabinas tienen la misma. La mas repetida es «${nombre}».`
        : `Todas las cabinas tienen «${nombre}».`;

    const opciones = Object.entries(TEMPORADAS).map(([c, tt]) =>
        `<option value="${escapeHtml(c)}">${escapeHtml(tt.nombre)}</option>`
    ).join('');
    // Cuando estan mezcladas no se preselecciona ninguna: dejar una marcada
    // afirmaria algo falso del parque.
    sel.innerHTML = (mixta ? '<option value="">— mezcladas —</option>' : '') + opciones;
    sel.value = mixta ? '' : clave;
    sel.dataset.previo = sel.value;
}

/**
 * Pone la misma temporada en TODAS las cabinas.
 *
 * Se pregunta antes a proposito. Es el unico control de esta pantalla que toca
 * el parque entero de un golpe, y esta en una barra que por lo demas solo
 * filtra: alguien puede llegar aqui creyendo que acota la lista.
 */
async function aplicarTemporadaATodas(sel) {
    const elegida = sel.value;
    if (!elegida) return;
    const previo = sel.dataset.previo || '';
    const nombre = (TEMPORADAS[elegida] || {}).nombre || elegida;

    if (!confirm(`Se va a poner «${nombre}» en TODAS las cabinas MOSI.\n\nLo tomaran en unos 30 segundos. ¿Seguir?`)) {
        sel.value = previo;
        return;
    }

    sel.disabled = true;
    try {
        const r = await fetch('api/mosi_temporada.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ alcance: 'todas', temporada: elegida })
        });
        const j = await r.json().catch(() => null);
        if (!r.ok || !j || j.ok !== true) throw new Error((j && j.error) || 'No se pudo guardar');
        // Esta pantalla no tiene avisos flotantes, y abrir un alert por un
        // cambio que salio bien estorba. Se dice en la ficha, que es donde se
        // va a mirar, y se corrige al recargar.
        //
        // No se dice "en N cabinas": el ajuste es uno solo para el parque, asi
        // que no hay un recuento que dar sin inventarlo.
        const ficha = $('s-temporada');
        if (ficha) {
            ficha.textContent = nombre;
            ficha.title = `«${nombre}» en todas las cabinas. Lo tomaran en ~30 s.`;
        }
        // Se recarga para que la ficha, el selector y cada tarjeta digan lo mismo.
        cargar();
    } catch (e) {
        sel.value = previo;
        alert(e.message || 'No se pudo guardar la temporada');
    } finally {
        sel.disabled = false;
    }
}

/**
 * Guarda la temporada elegida. Si falla, el selector VUELVE a lo que estaba:
 * dejarlo en la opcion nueva daria a entender que se guardo.
 */
async function guardarTemporadaNodo(sel) {
    const pista = sel.parentElement.querySelector('.pista');
    const previo = sel.dataset.previo || TEMPORADA_NINGUNA;
    const elegida = sel.value;
    sel.disabled = true;
    pista.textContent = 'Guardando…';
    try {
        const r = await fetch('api/mosi_temporada.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(sel.dataset.temp), temporada: elegida })
        });
        const j = await r.json().catch(() => null);
        if (!r.ok || !j || j.ok !== true) throw new Error((j && j.error) || 'No se pudo guardar');
        sel.dataset.previo = elegida;
        pista.textContent = elegida === TEMPORADA_NINGUNA
            ? 'Sin adorno. La cabina lo quitara en ~30 s.'
            : `${(TEMPORADAS[elegida] || {}).pista || ''} La cabina lo tomara en ~30 s.`;
    } catch (e) {
        sel.value = previo;
        pista.textContent = e.message || 'No se pudo guardar';
    } finally {
        sel.disabled = false;
    }
}

function botonActualizarNodo(m) {
    if (!appDisponible) return '';
    const disponible = Number(appDisponible.version_code) || 0;
    if (disponible <= 0) return '';
    const suyo = (m.version_code === null || m.version_code === undefined || m.version_code === '')
        ? null
        : Number(m.version_code);
    if (suyo !== null && !(disponible > suyo)) return '';

    const nombre = appDisponible.version_name ? String(appDisponible.version_name) : ('v' + disponible);

    /* En camino SOLO si lo pendiente es ESTA actualización, no otra cualquiera.
       Antes bastaba con que la cabina tuviera algún encargo abierto: uno viejo que
       nunca se cerró -- porque la MOSI instaló la versión sin reportarlo -- dejaba
       el botón en "En camino" para siempre, y daba a entender que se había lanzado
       algo que nadie lanzó. 2026-12-28. */
    const lanzadaId = (m.lanzada_id === null || m.lanzada_id === undefined || m.lanzada_id === '')
        ? null
        : String(m.lanzada_id);
    const vaEsta = lanzadaId !== null && lanzadaId === String(appDisponible.id_actualizacion);

    if (vaEsta) {
        const lanzada = Number(m.version_lanzada) || disponible;
        /* El de reintentar al lado: reabre el encargo y vuelve a avisar a la
           cabina. Es seguro repetirlo -- el destino se reabre en vez de
           duplicarse y el encargo del archivo se sustituye -- y es la única
           salida cuando la MOSI se quedó sin recoger el aviso. */
        return `<div class="nodo-upd-par">
                    <button type="button" class="nodo-upd en-camino" disabled
                        title="Ya se le lanzó la versión ${escapeHtml(String(lanzada))}. Sigue sin reportar la instalación."
                        aria-label="Actualización en camino para ${escapeHtml(m.nombre)}">
                        <i data-lucide="loader"></i>En camino</button>
                    <button type="button" class="nodo-upd nodo-upd-re" data-reupd="${escapeHtml(String(appDisponible.id_actualizacion))}"
                        title="Volver a lanzarla a esta MOSI. Reabre el encargo y la vuelve a avisar."
                        aria-label="Reintentar la actualización de ${escapeHtml(m.nombre)}">
                        <i data-lucide="rotate-ccw"></i></button>
                </div>`;
    }
    return `<button type="button" class="nodo-upd" data-upd="${escapeHtml(String(appDisponible.id_actualizacion))}"
                title="Lanzar ${escapeHtml(nombre)} a esta MOSI. La cabina la recoge en su siguiente consulta."
                aria-label="Lanzar la actualización ${escapeHtml(nombre)} a ${escapeHtml(m.nombre)}">
                <i data-lucide="download"></i>Actualizar ${escapeHtml(nombre)}</button>`;
}

function nodo(m, indice = 0) {
    const sem = semaforoMosi(m);
    const retraso = ((indice % 7) * 0.22).toFixed(2);
    const errores = Number(m.errores_recientes) || 0;
    const version = m.version_software || (m.version_code ? 'v' + m.version_code : 'Sin reporte');
    // En la esquina solo los errores recientes. Los pendientes de sincronizar
    // estaban casi siempre, y un numero que se ve siempre deja de leerse; se
    // consultan en la ficha.
    const alertas = errores > 0
        ? `<div class="nodo-alertas"><span class="err" title="${errores} error${errores === 1 ? '' : 'es'} reciente${errores === 1 ? '' : 's'}">${errores > 99 ? '99+' : errores}</span></div>`
        : '';
    // Actividad de hoy. El servidor cuenta desde la medianoche, asi que estos tres
    // vuelven a cero solos al cambiar el dia. Cada esfera abre su listado dentro
    // del propio nodo.
    const eventos = Number(m.eventos_hoy) || 0;
    const consultas = Number(m.teleconsultas_hoy) || 0;
    const cortes = Number(m.intermitencias_hoy) || 0;
    const esfera = (clase, tipo, n, que) =>
        `<button type="button" class="cont ${clase}${n === 0 ? ' cero' : ''}" data-actividad="${tipo}" data-titulo="${escapeHtml(que)}" title="${n} ${escapeHtml(que)} hoy. Pulsa para ver el detalle." aria-label="${n} ${escapeHtml(que)} hoy">${n > 99 ? '99+' : n}</button>`;
    const contadores = `<div class="nodo-conts">
        ${esfera('tel', 'eventos', eventos, eventos === 1 ? 'evento' : 'eventos')}
        ${esfera('con', 'consultas', consultas, consultas === 1 ? 'teleconsulta' : 'teleconsultas')}
        ${esfera('int', 'cortes', cortes, cortes === 1 ? 'corte de conexión' : 'cortes de conexión')}
    </div>`;
    // El aria-label dice el estado con palabras: el color y el latido no llegan a
    // quien navega con lector de pantalla.
    const comoEsta = m.estado_conexion === 'online' ? 'en línea' : (m.estado_conexion === 'rechazada' ? 'con el token rechazado' : (m.estado_conexion === 'offline' ? 'sin conexión' : 'sin primer latido'));
    // Un color sin explicacion obliga a abrir la ficha para saber que mirar. Se
    // ve el primer motivo y el resto va en el title: en 190 px no caben dos
    // renglones sin desarmar la tarjeta.
    const porques = motivosSemaforo(m);
    const motivo = porques.length
        ? `<div class="nodo-motivo" title="${escapeHtml(porques.join('. '))}">${escapeHtml(porques[0])}${porques.length > 1 ? ` +${porques.length - 1}` : ''}</div>`
        : '';
    const activada = Number(m.tokens_activos) > 0;
    const volver = '<button type="button" class="nodo-volver"><i data-lucide="corner-down-left"></i>Volver</button>';
    const datos = `<div class="nodo-panel nodo-info" aria-hidden="true">
        <h4>Datos generales</h4>
        <div class="nodo-cuerpo"><dl>
            <div><dt>Software</dt><dd>${escapeHtml(m.version_software || '—')}</dd></div>
            <div><dt>Version code</dt><dd class="mono">${m.version_code ? escapeHtml(String(m.version_code)) : '—'}</dd></div>
            <div><dt>App activada</dt><dd class="${activada ? 'si' : 'no'}">${activada ? 'Sí' : 'No'}</dd></div>
            <div><dt>Últ. conexión</dt><dd>${escapeHtml(fechaCortaMosi(m.ultima_conexion))}</dd></div>
        </dl>
        ${selectorTemporada(m)}</div>
        ${volver}
    </div>`;
    const listado = `<div class="nodo-panel nodo-lista" aria-hidden="true">
        <h4></h4>
        <div class="nodo-cuerpo"></div>
        ${volver}
    </div>`;
    return `<article class="nodo sem-${sem}" data-id="${m.id_mosi}" style="--onda-retraso:${retraso}s" tabindex="0" role="button" aria-label="Ver ${escapeHtml(m.nombre)}, ${comoEsta}${porques.length ? '. ' + escapeHtml(porques.join('. ')) : ''}">
        ${alertas}
        <div class="nodo-cabeza">
            <div class="nodo-icono" title="${escapeHtml(comoEsta)}"><i data-lucide="heart-pulse"></i></div>
            <button type="button" class="nodo-info-btn" aria-expanded="false" title="Datos generales" aria-label="Datos generales de ${escapeHtml(m.nombre)}"><i data-lucide="list"></i></button>
        </div>
        <h3>${escapeHtml(m.nombre)}</h3>
        <div class="nodo-serie mono">${escapeHtml(m.numero_serie)}</div>
        ${motivo}
        ${contadores}
        <div class="nodo-pie"><b>${tiempoConexion(m)}</b><span class="nodo-ver mono">${escapeHtml(version)}</span></div>
        ${botonActualizarNodo(m)}
        ${datos}
        ${listado}
    </article>`;
}

/**
 * Pinta, dentro del nodo, el listado que hay detras de una esfera. Las filas se
 * piden al abrir y se quedan en el nodo: cerrar y volver a abrir no vuelve al
 * servidor.
 */
function filasActividadNodo(tipo, filas, tope) {
    if (!filas.length) return '<div class="nodo-vacio">Nada de esto hoy todavía.</div>';
    const html = filas.map(f => {
        const hora = horaCortaMosi(f.cuando);
        if (tipo === 'eventos') {
            return `<div class="nodo-fila"><b>${escapeHtml(hora)}</b><span title="${escapeHtml(f.mensaje || '')}">${escapeHtml(nombreEventoMosi(f.codigo))}</span></div>`;
        }
        if (tipo === 'consultas') {
            return `<div class="nodo-fila"><b>${escapeHtml(hora)}</b><span>${f.sesion_id ? escapeHtml(String(f.sesion_id).slice(0, 14)) : 'sesión sin id'}</span></div>`;
        }
        let carga = null;
        try { carga = f.payload_json ? JSON.parse(f.payload_json) : null; } catch (_) { carga = null; }
        const dur = duracionEventoMosi(carga?.duracion_segundos);
        const desde = carga?.inicio_offline ? horaCortaMosi(carga.inicio_offline) : null;
        return `<div class="nodo-fila"><b>${escapeHtml(desde || hora)}</b><span>${dur ? escapeHtml(dur) + ' sin red' : 'duración desconocida'}</span></div>`;
    }).join('');
    // El endpoint corta en 60 filas. Decirlo cuesta una linea y evita que alguien
    // de por hecho que ahi esta todo el dia.
    return html + (filas.length >= tope ? `<div class="nodo-vacio">Solo las ${tope} más recientes.</div>` : '');
}

/**
 * Nombre corto de un evento para el listado del nodo. Los codigos crudos
 * (TELEMEDICINA_INICIO, VIDEOLOOP_ENLACE_ABIERTO...) no caben ni se leen en una
 * columna de 90 px; lo que no este aqui se muestra en minusculas y sin guiones
 * bajos, que ya es mas legible que el codigo.
 */
function nombreEventoMosi(codigo) {
    const c = String(codigo || '').toUpperCase();
    const nombres = {
        TELEMEDICINA_INICIO: 'Inicio de consulta',
        TELEMEDICINA_FIN: 'Fin de consulta',
        TELEMEDICINA_CANCELADA: 'Consulta cancelada',
        TELEMEDICINA_ERROR: 'Error de consulta',
        RED_INTERMITENCIA: 'Corte de conexión',
        APP_ARRANQUE: 'La app arrancó',
        APP_PRIMER_PLANO: 'La app volvió al frente',
        APP_SEGUNDO_PLANO: 'La app pasó a segundo plano',
        APP_CIERRE: 'La app se cerró',
        APP_CAIDA: 'La app se cerró sola',
        MEDICION_PARCIAL: 'Medición a medias',
        ECG_ERROR: 'ECG sin trazo',
        REACTIVACION_AUTORIZADA: 'Reactivación autorizada',
        REACTIVACION_ENTREGADA: 'Reactivación entregada',
        VIDEOLOOP_RESCATE: 'Rescate de VideoLoop',
    };
    if (nombres[c]) return nombres[c];
    return c ? c.toLowerCase().replace(/_/g, ' ') : 'evento';
}

/** Solo la hora: dentro del nodo el dia se da por supuesto, es el de hoy. */
function horaCortaMosi(valor) {
    if (!valor) return '—';
    const f = new Date(String(valor).replace(' ', 'T'));
    return Number.isNaN(f.getTime()) ? String(valor) : f.toLocaleTimeString('es-MX', { hour:'2-digit', minute:'2-digit' });
}

function llenarCatalogos() {
    const opts = catalogos.grupos.map(g=>`<option value="${g.id_grupo}">${escapeHtml(g.nombre)} (${escapeHtml(g.clave)})</option>`).join('');
    const filtroActual = $('f-grupo').value, formActual = $('m-grupo').value;
    $('f-grupo').innerHTML = '<option value="">Todos los grupos</option>'+opts;
    $('m-grupo').innerHTML = '<option value="">Sin grupo</option>'+opts;
    $('f-grupo').value = filtroActual; $('m-grupo').value = formActual;
    renderMaquinas('');
}
function renderMaquinas(q, elegidas = null) {
    if (!ES_ADMIN) return;
    const caja = $('maquinas-box');
    const marcada = caja.querySelector('input:checked');
    if (elegidas !== null) {
        caja.dataset.seleccionada = String([...elegidas][0] || '');
    } else if (marcada) {
        caja.dataset.seleccionada = marcada.value;
    }
    const seleccionada = caja.dataset.seleccionada || '';
    const term = q.toLowerCase();
    const lista = catalogos.maquinas.filter(m => `${m.numero_serie} ${m.nombre_maquina||''} ${m.nombre_ubicacion||''}`.toLowerCase().includes(term));
    const sinEnlace = `<label class="maquina-check"><input type="radio" name="maquina-enlazada" value="" ${seleccionada===''?'checked':''}><span><b>Sin vending enlazada</b><small>Guardar la MOSI sin relación a una vending</small></span></label>`;
    const opciones = lista.map(m=>`<label class="maquina-check"><input type="radio" name="maquina-enlazada" value="${m.id_maquina}" ${seleccionada===String(m.id_maquina)?'checked':''}><span><b class="mono">${escapeHtml(m.numero_serie)}</b><small>${escapeHtml(m.nombre_maquina)||'Sin nombre'} · Principal</small></span></label>`).join('');
    caja.innerHTML = sinEnlace + (opciones || '<div class="serie">No hay coincidencias.</div>');
    caja.querySelectorAll('input[name="maquina-enlazada"]').forEach(input => {
        input.addEventListener('change', () => { caja.dataset.seleccionada = input.value; });
    });
}
/**
 * Deja listo un nodo: el boton de datos generales, las tres esferas y los dos
 * botones de volver.
 *
 * Todo esto vive dentro de un nodo que entero abre la ficha, asi que cada boton
 * corta la propagacion del clic y del teclado; sin eso, pulsarlos haria las dos
 * cosas a la vez.
 */
/**
 * Lanza la actualizacion a UNA cabina y sigue el encargo hasta saber si lo
 * acepto.
 *
 * Lo que se espera aqui NO es la instalacion: eso puede tardar minutos y la
 * cabina lo reporta por el carril de eventos de actualizacion. Lo que se espera
 * es la respuesta de la cabina a la pregunta - puedes ahora? -, que es lo unico
 * que quien pulso el boton necesita saber en el momento.
 *
 * Tres finales posibles, y los tres se dicen con palabras en el propio boton:
 * aceptada, aplazada porque el quiosco esta ocupado, o sin respuesta.
 */
async function lanzarActualizacionNodo(nodoEl, boton) {
    const idMosi = nodoEl.dataset.id;
    const idAct = boton.dataset.upd;
    const original = boton.innerHTML;
    const pintar = (clase, texto, titulo) => {
        boton.className = 'nodo-upd' + (clase ? ' ' + clase : '');
        boton.innerHTML = escapeHtml(texto);
        if (titulo) boton.title = titulo;
    };

    boton.disabled = true;
    pintar('', 'Lanzando…');

    let serie = null, nonce = null;
    try {
        const r = await fetch('api/mosi_actualizacion_lanzar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(idMosi), id_actualizacion: Number(idAct) }),
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo lanzar.');
        serie = j.data.serie;
        nonce = j.data.nonce;
    } catch (err) {
        pintar('malo', 'No se pudo', err.message || 'No se pudo lanzar.');
        boton.disabled = false;
        // Se devuelve el boton a su sitio para que se pueda reintentar: el fallo
        // puede ser de red del panel, no de la cabina.
        setTimeout(() => { if (boton.isConnected) { boton.className = 'nodo-upd'; boton.innerHTML = original; } }, 6000);
        return;
    }

    // La asignacion ya quedo escrita en el servidor aunque la cabina no conteste,
    // asi que a partir de aqui el boton no vuelve: la actualizacion esta en
    // camino pase lo que pase.
    pintar('en-camino', 'Esperando…', 'Lanzada. La MOSI consulta cada 30 segundos.');
    if (!nonce || !serie) return;

    const limite = Date.now() + 180000;
    const timer = setInterval(async () => {
        if (!boton.isConnected) { clearInterval(timer); return; }
        if (Date.now() > limite) {
            clearInterval(timer);
            pintar('en-camino', 'En camino', 'Quedó lanzada. La cabina se la llevará cuando vuelva a consultar.');
            return;
        }
        try {
            const r = await fetch(`api/mosi_tarea_estado.php?numero_serie=${encodeURIComponent(serie)}`
                + `&tipo=actualizar_app&nonce=${encodeURIComponent(nonce)}`);
            const j = await r.json();
            if (!j.ok) return;
            const d = j.data || {};
            if (d.estado === 'pendiente' || d.estado === 'tomada') return;
            clearInterval(timer);
            if (d.estado === 'lista' && d.datos && d.datos.aplazada) {
                pintar('en-camino', 'Aplazada', 'La cabina está ocupada (' + (d.datos.motivo || 'en uso') + '). Se aplicará al quedar libre.');
            } else if (d.estado === 'lista') {
                pintar('bien', 'Aceptada', 'La cabina la está descargando.');
            } else if (d.estado === 'error') {
                pintar('malo', 'La cabina no pudo', d.error || 'La cabina no pudo.');
            } else {
                pintar('en-camino', 'En camino', 'La cabina no respondió todavía. Quedó lanzada.');
            }
        } catch (err) {
            // Una vuelta fallida no cambia nada: se reintenta en la siguiente.
        }
    }, 2500);
}

function cablearNodo(nodoEl) {
    const panelLista = nodoEl.querySelector('.nodo-lista');
    const panelInfo = nodoEl.querySelector('.nodo-info');
    const botonInfo = nodoEl.querySelector('.nodo-info-btn');

    const cerrar = () => {
        nodoEl.classList.remove('info-abierta', 'lista-abierta');
        botonInfo?.setAttribute('aria-expanded', 'false');
        panelInfo?.setAttribute('aria-hidden', 'true');
        panelLista?.setAttribute('aria-hidden', 'true');
    };

    if (botonInfo) {
        botonInfo.onclick = e => {
            e.stopPropagation();
            const abierta = !nodoEl.classList.contains('info-abierta');
            cerrar();
            if (abierta) {
                nodoEl.classList.add('info-abierta');
                botonInfo.setAttribute('aria-expanded', 'true');
                panelInfo?.setAttribute('aria-hidden', 'false');
            }
        };
        botonInfo.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') e.stopPropagation(); };
    }

    nodoEl.querySelectorAll('.nodo-conts .cont').forEach(esfera => {
        esfera.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') e.stopPropagation(); };
        esfera.onclick = async e => {
            e.stopPropagation();
            if (!panelLista) return;
            const tipo = esfera.dataset.actividad;
            cerrar();
            nodoEl.classList.add('lista-abierta');
            panelLista.setAttribute('aria-hidden', 'false');
            panelLista.querySelector('h4').innerHTML = `${escapeHtml(esfera.dataset.titulo)} <span class="n">hoy</span>`;
            // Lo ya traido se queda en el nodo: cerrar y volver a abrir no vuelve
            // al servidor. Se guarda por tipo, que son tres listados distintos.
            if (panelLista.dataset.cargado === tipo) return;
            const cuerpo = panelLista.querySelector('.nodo-cuerpo');
            cuerpo.innerHTML = '<div class="nodo-vacio">Cargando…</div>';
            try {
                const j = await obtenerJSON(`api/mosi_actividad_hoy.php?id_mosi=${nodoEl.dataset.id}&tipo=${encodeURIComponent(tipo)}`);
                cuerpo.innerHTML = filasActividadNodo(tipo, j.data || [], Number(j.tope) || 60);
                panelLista.dataset.cargado = tipo;
            } catch (err) {
                cuerpo.innerHTML = `<div class="nodo-vacio">${escapeHtml(err.message || 'No se pudo cargar.')}</div>`;
                panelLista.dataset.cargado = '';
            }
        };
    });

    nodoEl.querySelectorAll('.nodo-volver').forEach(btn => {
        btn.onclick = e => { e.stopPropagation(); cerrar(); };
        btn.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') e.stopPropagation(); };
    });

    // El selector esta DENTRO de la tarjeta, que entera es un boton: sin frenar
    // la propagacion, abrirlo cerraria el panel donde vive.
    const selTemp = nodoEl.querySelector('select[data-temp]');
    if (selTemp) {
        selTemp.dataset.previo = selTemp.value;
        selTemp.onclick = e => e.stopPropagation();
        selTemp.onkeydown = e => e.stopPropagation();
        selTemp.onchange = e => { e.stopPropagation(); guardarTemporadaNodo(selTemp); };
    }

    const botonRe = nodoEl.querySelector('.nodo-upd[data-reupd]');
    if (botonRe) {
        // Comparte toda la maquinaria del botón normal: lanzarActualizacionNodo
        // lee data-upd, así que se le pone aquí en vez de duplicar la función.
        botonRe.dataset.upd = botonRe.dataset.reupd;
        botonRe.onclick = e => {
            e.stopPropagation();
            // Al pulsarlo se retira el aviso de "En camino" y el reintento pasa a
            // ser el botón de la tarjeta: lanzarActualizacionNodo le escribe texto
            // dentro, y en un cuadrado de 28 px no cabría. Al quedarse solo hereda
            // el ancho completo por el :first-child de la regla.
            const aviso = botonRe.parentElement && botonRe.parentElement.querySelector('.en-camino');
            if (aviso) aviso.remove();
            botonRe.classList.remove('nodo-upd-re');
            lanzarActualizacionNodo(nodoEl, botonRe);
        };
    }
    const botonUpd = nodoEl.querySelector('.nodo-upd[data-upd]:not([data-reupd])');
    if (botonUpd) {
        botonUpd.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') e.stopPropagation(); };
        botonUpd.onclick = e => { e.stopPropagation(); lanzarActualizacionNodo(nodoEl, botonUpd); };
    }

    // Escape cierra el panel abierto sin salir del nodo.
    nodoEl.addEventListener('keydown', e => {
        if (e.key === 'Escape' && (nodoEl.classList.contains('info-abierta') || nodoEl.classList.contains('lista-abierta'))) {
            e.stopPropagation();
            cerrar();
        }
    });
}

async function cargar() {
    const params = new URLSearchParams({page:pagina,page_size:PAGE_SIZE});
    if (valor('buscar')) params.set('q',valor('buscar'));
    if (valor('f-grupo')) params.set('id_grupo',valor('f-grupo'));
    if (valor('f-conexion')) params.set('conexion',valor('f-conexion'));
    if (filtroSemaforo !== 'todas') params.set('semaforo', filtroSemaforo);
    try {
        const j = await obtenerJSON(`api/mosi.php?${params}`);
        catalogos=j.catalogos; total=Number(j.meta.total)||0; servidorApp=j.servidor_app||null; appDisponible=j.app_disponible||null;
        llenarCatalogos();
        $('contador').textContent=`${total} módulo${total===1?'':'s'} MOSI`;
        $('s-total').textContent=j.stats.total||0; $('s-online').textContent=j.stats.online||0; $('s-offline').textContent=j.stats.offline||0; $('s-nunca').textContent=j.stats.nunca||0; $('s-rechazadas').textContent=j.stats.rechazadas||0; $('s-mant').textContent=j.stats.mantenimiento||0; $('s-pendientes').textContent=j.stats.pendientes_sync||0; $('s-errores').textContent=j.stats.errores||0; $('s-actualizaciones').textContent=j.stats.actualizaciones||0;
        reflejarTemporadaDelParque(j.stats.temporada, j.stats.temporada_mixta);
        // El servidor ya trajo primero lo que no contesta (ORDER BY orden_estado);
        // esto solo afina el resto de la pagina: lo ambar por delante de lo verde.
        // Array.sort es estable, asi que dentro de cada color se conserva el orden
        // por nombre que puso la consulta.
        const ordenadas = [...j.data].sort((a, b) => SEMAFORO_ORDEN[semaforoMosi(a)] - SEMAFORO_ORDEN[semaforoMosi(b)]);
        const pintar = vistaDirectorio === 'nodos' ? nodo : tarjeta;
        $('lista').classList.toggle('vista-nodos', vistaDirectorio === 'nodos');
        $('lista').innerHTML=ordenadas.length?ordenadas.map((m, i) => pintar(m, i)).join(''):(filtroSemaforo === 'todas'
                ? '<div class="vacio">No hay módulos MOSI que coincidan con los filtros.</div>'
                : `<div class="vacio">Ningún módulo MOSI está ahora mismo en «${escapeHtml(ETIQUETA_SEMAFORO[filtroSemaforo])}».</div>`);
        const paginas=Math.max(1,Math.ceil(total/PAGE_SIZE)); $('paginacion').hidden=total<=PAGE_SIZE; $('pag-texto').textContent=`${pagina} / ${paginas}`; $('anterior').disabled=pagina<=1; $('siguiente').disabled=pagina>=paginas;
        $('lista').querySelectorAll('.mosi, .nodo').forEach(card=>{ const abrir=()=>verDetalle(Number(card.dataset.id)); card.onclick=abrir; card.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();abrir();}}; });
        $('lista').querySelectorAll('.nodo').forEach(cablearNodo);
        window.mlRenderIcons?.();
    } catch(e) { $('lista').innerHTML=`<div class="vacio">${escapeHtml(e.message||'No se pudo cargar el módulo.')}</div>`; }
}
async function verDetalle(id) {
    try { const j=await obtenerJSON(`api/mosi.php?id_mosi=${id}`); seleccionada=j.data; fichaCarpeta='general'; fichaEventoFiltro='todos'; renderDetalle(seleccionada); abrir('modal-detalle'); }
    catch(e){ mlAlert(e.message||'No se pudo abrir la ficha.'); }
}
function fechaEventoMosi(valor) {
    if (!valor) return 'Sin fecha';
    const fecha = new Date(String(valor).replace(' ', 'T'));
    return Number.isNaN(fecha.getTime())
        ? String(valor)
        : fecha.toLocaleString('es-MX', { dateStyle:'medium', timeStyle:'short' });
}
// Filtro abierto en la carpeta Eventos. Vive fuera de la funcion porque la
// ficha se repinta sola mientras hay un diagnostico o un enlace en curso, y lo
// que el tecnico eligio no se puede perder en cada repintado.
let fichaEventoFiltro = 'todos';

const EVENTO_FILTROS = [
    { id:'todos',         titulo:'Todos' },
    { id:'app',           titulo:'Ciclo de la app' },
    { id:'parcial',       titulo:'Medición a medias' },
    { id:'ecg',           titulo:'Fallo de ECG' },
    { id:'inicio',        titulo:'Inicio de teleconsulta' },
    { id:'fin',           titulo:'Fin de teleconsulta' },
    { id:'intermitencia', titulo:'Intermitencia en servicio' },
];

function duracionEventoMosi(segundos) {
    if (segundos === null || segundos === undefined || Number.isNaN(Number(segundos))) return '';
    const s = Math.max(0, Math.round(Number(segundos)));
    if (s < 60) return s + ' s';
    const m = Math.floor(s / 60);
    if (m < 60) return s % 60 ? m + ' min ' + (s % 60) + ' s' : m + ' min';
    return (m % 60) ? Math.floor(m / 60) + ' h ' + (m % 60) + ' min' : Math.floor(m / 60) + ' h';
}

/**
 * Clasifica un evento de la bitacora en una de las categorias del filtro.
 * Mira tipo_evento y, como respaldo, el codigo: los eventos viejos se guardaron
 * antes de que existiera tipo_evento y solo traen el codigo.
 */
function claseEventoMosi(e) {
    const tipo = String(e.tipo_evento || '').toLowerCase();
    const codigo = String(e.codigo || '');
    if (tipo === 'intermitencia' || codigo === 'RED_INTERMITENCIA') return 'intermitencia';
    // Los cinco momentos de la app van juntos: por separado serian cinco
    // pastillas para una sola cosa, que es si la app se mantiene en pie.
    if (codigo.startsWith('APP_') || tipo.startsWith('app_')) return 'app';
    if (codigo === 'MEDICION_PARCIAL' || tipo === 'medicion_parcial') return 'parcial';
    if (codigo === 'ECG_ERROR' || tipo === 'ecg_error') return 'ecg';
    if (tipo === 'inicio' || codigo === 'TELEMEDICINA_INICIO') return 'inicio';
    if (tipo === 'fin' || codigo === 'TELEMEDICINA_FIN') return 'fin';
    return 'otros';
}

function renderEventosMosi(lista, totales = null) {
    if (!lista?.length) return '<div class="serie">Sin eventos recientes.</div>';

    // Hora de inicio de cada sesion, para poder poner la duracion en el evento
    // de fin: el de fin por si solo no sabe cuanto duro la consulta.
    const inicioSesion = new Map();
    lista.forEach(e => {
        if (e.sesion_id && claseEventoMosi(e) === 'inicio') inicioSesion.set(e.sesion_id, e.fecha_evento);
    });

    const filas = lista.map(e => {
        const clase = claseEventoMosi(e);
        let carga = null;
        try { carga = e.payload_json ? JSON.parse(e.payload_json) : null; } catch (_) { carga = null; }

        if (clase === 'intermitencia') {
            const desde = carga?.inicio_offline ? fechaEventoMosi(carga.inicio_offline) : null;
            const hasta = carga?.fin_offline ? fechaEventoMosi(carga.fin_offline) : fechaEventoMosi(e.fecha_evento);
            const dur = duracionEventoMosi(carga?.duracion_segundos);
            const detalle = desde
                ? `Se perdió a las ${escapeHtml(desde)} · Se restableció a las ${escapeHtml(hasta)}`
                : `Se restableció a las ${escapeHtml(hasta)}`;
            // Dos avisos distintos. El primero: de que reloj salen estas horas.
            // Las de una cabina sin hora puesta pueden caer hasta en el futuro,
            // y conviene que quien lea la bitacora sepa cual esta mirando.
            const delServidor = carga?.reloj === 'servidor';
            const desfase = Number(carga?.desfase_segundos);
            const avisoReloj = (delServidor && Number.isFinite(desfase) && Math.abs(desfase) >= 120)
                ? ` · <span class="ev-reloj" title="Las horas de arriba las calculó el servidor; el reloj de la cabina marca otra cosa">Reloj de la cabina ${desfase > 0 ? 'adelantado' : 'atrasado'} ${escapeHtml(duracionEventoMosi(Math.abs(desfase)) || '')}</span>`
                : '';
            const avisoCabina = (!delServidor && desde)
                ? ' · <span class="ev-reloj" title="Este corte lo reportó una cabina con el APK anterior: las horas son las de su propio reloj, que puede estar mal puesto">Hora según la cabina</span>'
                : '';
            return { clase, nivel:e.nivel || 'warning',
                html:`<div class="evento ${escapeHtml(e.nivel) || 'warning'}"><strong>Intermitencia en servicio</strong><small>${detalle}${dur ? ' · Sin internet ' + escapeHtml(dur) : ''}${avisoReloj}${avisoCabina}</small></div>` };
        }

        // El fallo de ECG lleva su codigo delante del motivo: ECG-04 es lo que
        // se le dice a soporte, y agrupa los ocho motivos posibles. La clave
        // cruda (ECG_SIN_IMAGEN) no se imprime: no la lee nadie.
        if (clase === 'ecg') {
            const cod = carga?.codigo_ecg ? String(carga.codigo_ecg) : '';
            // Sin codigo partido -- cabina con otra version -- se cae al
            // detalle completo, que al menos dice algo.
            // Se recorta antes de elegir: un motivo que sea solo espacios es
            // truthy en JS y dejaria un " · " colgando sin texto detras.
            const texto = v => String(v ?? '').trim();
            const motivo = texto(carga?.motivo_ecg) || texto(carga?.detalle) || texto(e.mensaje);
            return { clase, nivel:e.nivel || 'error',
                html:`<div class="evento ${escapeHtml(e.nivel) || 'error'}"><strong>ECG sin trazo</strong>`
                   + `${cod ? ' · <span class="ev-codigo">' + escapeHtml(cod) + '</span>' : ''}`
                   + `<small>${escapeHtml(fechaEventoMosi(e.fecha_evento))}${motivo ? ' · ' + escapeHtml(motivo) : ''}</small></div>` };
        }

        // Los eventos de la app y la medicion a medias comparten forma: un
        // titulo legible y, debajo, la hora y lo que la cabina conto. Sin esto
        // caerian en la rama de abajo y se verian como APP_SEGUNDO_PLANO.
        if (clase === 'app' || clase === 'parcial') {
            const detalle = carga?.detalle ? ' · ' + escapeHtml(carga.detalle) : '';
            return { clase, nivel:e.nivel,
                html:`<div class="evento ${escapeHtml(e.nivel)}"><strong>${escapeHtml(nombreEventoMosi(e.codigo))}</strong><small>${escapeHtml(fechaEventoMosi(e.fecha_evento))}${detalle}</small></div>` };
        }

        if (clase === 'inicio') {
            return { clase, nivel:e.nivel,
                html:`<div class="evento ${escapeHtml(e.nivel)}"><strong>Inicio de teleconsulta</strong><small>${escapeHtml(fechaEventoMosi(e.fecha_evento))}${e.sesion_id ? ' · Sesión ' + escapeHtml(String(e.sesion_id).slice(0, 24)) : ''}</small></div>` };
        }

        if (clase === 'fin') {
            const ini = e.sesion_id ? inicioSesion.get(e.sesion_id) : null;
            const a = ini ? new Date(String(ini).replace(' ', 'T')) : null;
            const b = new Date(String(e.fecha_evento || '').replace(' ', 'T'));
            const segundos = a && !Number.isNaN(a.getTime()) && !Number.isNaN(b.getTime())
                ? Math.max(0, Math.round((b - a) / 1000)) : null;
            const dur = duracionEventoMosi(segundos);
            return { clase, nivel:e.nivel,
                html:`<div class="evento ${escapeHtml(e.nivel)}"><strong>Fin de teleconsulta</strong><small>${escapeHtml(fechaEventoMosi(e.fecha_evento))}${dur ? ' · Duración ' + escapeHtml(dur) : ''}</small></div>` };
        }

        return { clase, nivel:e.nivel,
            html:`<div class="evento ${escapeHtml(e.nivel)}"><strong>${escapeHtml(e.codigo) || escapeHtml(e.nivel)}</strong> · ${escapeHtml(e.mensaje)}<small>${escapeHtml(fechaEventoMosi(e.fecha_evento))}</small></div>` };
    });

    // Los numeros de las pastillas salen de la cuenta que hace el servidor sobre
    // la tabla entera, no de estas filas: la bitacora llega recortada a los 40
    // ultimos, asi que contarlas daba 40 fijo en cualquier cabina con historia.
    // Si el servidor no los manda -- una version anterior -- se cuenta lo que hay.
    const TOTAL_POR_FILTRO = {
        todos: 'eventos', app: 'eventos_app', parcial: 'eventos_parcial',
        ecg: 'eventos_ecg',
        inicio: 'eventos_inicio', fin: 'eventos_fin', intermitencia: 'eventos_intermitencia',
    };
    const enLista = id => id === 'todos' ? filas.length : filas.filter(f => f.clase === id).length;
    const cuenta = id => {
        const real = totales?.[TOTAL_POR_FILTRO[id]];
        return Number.isFinite(Number(real)) ? Number(real) : enLista(id);
    };
    if (!EVENTO_FILTROS.some(f => f.id === fichaEventoFiltro)) fichaEventoFiltro = 'todos';

    const pastillas = EVENTO_FILTROS.map(f =>
        `<button type="button" data-evfiltro="${f.id}" class="${f.id === fichaEventoFiltro ? 'activa' : ''}">${escapeHtml(f.titulo)}<span class="n">${cuenta(f.id)}</span></button>`
    ).join('');

    const visibles = fichaEventoFiltro === 'todos' ? filas : filas.filter(f => f.clase === fichaEventoFiltro);
    // Con los numeros reales en las pastillas hay que decir que la lista no los
    // trae todos; si no, un «Todos 1284» sobre cuarenta filas parece un error.
    const hay = cuenta(fichaEventoFiltro), mostrados = enLista(fichaEventoFiltro);
    const recorte = hay > mostrados
        ? `<div class="ev-recorte">Se muestran los ${mostrados} más recientes de ${hay}.</div>`
        : '';
    const cuerpo = visibles.length
        ? visibles.map(f => f.html).join('') + recorte
        : `<div class="serie">${hay > 0
            ? 'Hay ' + hay + ' de este tipo, pero ninguno entre los 40 eventos más recientes.'
            : 'No hay eventos de este tipo.'}</div>`;

    return `<div class="ev-filtros">${pastillas}</div>${cuerpo}`;
}

// Carpeta abierta de la ficha. Se reinicia en cada apertura: al abrir otra MOSI
// interesa su identificacion, no la pestania donde quedo la anterior.
let fichaCarpeta = 'general';

/* ------------------------------------------------------------------
   Diagnostico de red en vivo

   Estos datos -- IP publica, MAC, latencia, bajada y subida -- NO se guardan
   en ningun sitio. Ni aqui ni en la base. Existen mientras el modal este
   abierto y se van con el. Son ciertos en el momento de medirlos y a la hora
   ya no dicen nada; archivarlos solo llenaria tablas de ruido.

   La cabina esta detras del NAT de la clinica, asi que no se la puede llamar:
   el panel deja la orden en el servidor y la MOSI la recoge en su siguiente
   sondeo, que es cada 30 s.
   ------------------------------------------------------------------ */
let diagTimer = null;      // el intervalo que pregunta como va
let diagSerie = null;      // de que MOSI es el diagnostico en curso
let diagNonce = null;      // que peticion concreta se esta esperando

function diagDetener() {
    if (diagTimer !== null) { clearInterval(diagTimer); diagTimer = null; }
    diagSerie = null; diagNonce = null;
}

function cajaDiagnostico(m) {
    return `<div class="diag" data-serie="${escapeHtml(m.numero_serie)}">
        <div class="diag-cabecera">
          <small>IP pública, MAC, latencia y velocidad medidas por la cabina en este momento.
          No se guardan en la base de datos: se van al cerrar la ficha.</small>
          <button type="button" class="btn primario" id="diag-pedir"><i data-lucide="activity"></i>Medir ahora</button>
        </div>
        <div id="diag-salida"></div>
      </div>`;
}

/** Pinta el estado actual dentro de la caja, si la caja sigue en pantalla. */
function diagPintar(html) {
    const salida = document.getElementById('diag-salida');
    if (salida) { salida.innerHTML = html; window.mlRenderIcons?.(); }
}

function diagEsperando(texto, detalle) {
    return `<div class="diag-espera"><span class="diag-giro"></span><div><strong>${escapeHtml(texto)}</strong>${detalle ? `<small>${escapeHtml(detalle)}</small>` : ''}</div></div>`;
}

function diagAviso(texto, clase) {
    return `<div class="diag-aviso ${clase}">${escapeHtml(texto)}</div>`;
}

/** Unidades legibles. Un null es "no se pudo medir", que no es lo mismo que cero. */
function diagMbps(v)  { return v === null || v === undefined ? 'No se pudo medir' : Number(v).toFixed(2) + ' Mbps'; }
function diagMs(v)    { return v === null || v === undefined ? 'No se pudo medir' : Number(v) + ' ms'; }
function diagKbps(v)  { return v === null || v === undefined ? 'No reportado' : (Number(v) / 1000).toFixed(1) + ' Mbps'; }

/**
 * dBm a palabras. El null NO se convierte: Number(null) es 0, y un 0 aqui se
 * leeria como una senial perfecta cuando lo que pasa es que no hay dato.
 */
function diagSenal(dbm) {
    if (dbm === null || dbm === undefined) return 'No reportada';
    const n = Number(dbm);
    const etiqueta = n >= -55 ? 'excelente' : n >= -67 ? 'buena' : n >= -75 ? 'regular' : n >= -85 ? 'débil' : 'muy débil';
    return `${n} dBm · ${etiqueta}`;
}

function diagResultado(d, respondidoEn) {
    const pares = [
        ['IP pública', d.ip_publica || 'No se pudo consultar'],
        ['IP local', d.ip_local || 'No reportada'],
        ['MAC', d.mac || 'No reportada'],
        ['Interfaz', d.interfaz || 'No reportada'],
        ['Tipo de red', d.tipo_conexion || 'No reportado'],
        ['Nombre de red', d.nombre_red || 'No reportado'],
        ['Señal', diagSenal(d.senal_dbm)],
        ['Latencia', diagMs(d.latencia_ms)],
        ['Bajada medida', diagMbps(d.bajada_mbps)],
        ['Subida medida', diagMbps(d.subida_mbps)],
        ['Enlace que declara el sistema', `${diagKbps(d.enlace_bajada_kbps)} / ${diagKbps(d.enlace_subida_kbps)}`],
    ];
    const tardo = d.duracion_ms === null || d.duracion_ms === undefined
        ? ''
        : ` · la medición tardó ${(Number(d.duracion_ms) / 1000).toFixed(1)} s`;
    const cuando = respondidoEn ? new Date(Number(respondidoEn) * 1000).toLocaleTimeString('es-MX', { hour:'2-digit', minute:'2-digit', second:'2-digit' }) : '';
    return `<div class="detalle-grid">${pares
        .map(d2 => `<div class="dato"><small>${escapeHtml(d2[0])}</small><span>${escapeHtml(d2[1])}</span></div>`)
        .join('')}</div>
      <div class="diag-pie">Medido por la cabina${cuando ? ' a las ' + escapeHtml(cuando) : ''}${escapeHtml(tardo)}. Este resultado no queda guardado.</div>`;
}

async function diagPedir(serie) {
    diagDetener();
    diagSerie = serie;
    const boton = document.getElementById('diag-pedir');
    if (boton) boton.disabled = true;
    diagPintar(diagEsperando('Enviando la orden…'));

    try {
        const r = await fetch('api/mosi_diagnostico_solicitar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ numero_serie: serie }),
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo pedir el diagnóstico.');
        diagNonce = j.data.nonce;
    } catch (e) {
        if (boton) boton.disabled = false;
        diagPintar(diagAviso(e.message || 'No se pudo pedir el diagnóstico.', 'malo'));
        return;
    }

    diagPintar(diagEsperando('Esperando a que la cabina pregunte…', 'La MOSI consulta cada 30 segundos.'));

    const nonceDeEstaVuelta = diagNonce;
    diagTimer = setInterval(async () => {
        // Si entretanto se cerro la ficha o se pidio otro diagnostico, esta
        // vuelta ya no le interesa a nadie.
        if (diagNonce !== nonceDeEstaVuelta) { return; }
        if (!document.getElementById('diag-salida')) { diagDetener(); return; }
        try {
            const r = await fetch(`api/mosi_diagnostico_estado.php?serie=${encodeURIComponent(serie)}&nonce=${encodeURIComponent(nonceDeEstaVuelta)}`);
            const j = await r.json();
            if (!j.ok) throw new Error(j.error || 'No se pudo consultar el diagnóstico.');
            const d = j.data;

            if (d.estado === 'pendiente') {
                diagPintar(diagEsperando('Esperando a que la cabina pregunte…', 'La MOSI consulta cada 30 segundos.'));
                return;
            }
            if (d.estado === 'tomada') {
                diagPintar(diagEsperando('La cabina está midiendo…', 'El test de velocidad descarga unos megas: tarda entre 10 y 30 segundos.'));
                return;
            }

            diagDetener();
            if (boton) boton.disabled = false;
            if (d.estado === 'lista' && d.datos) {
                diagPintar(diagResultado(d.datos, d.respondido_en));
            } else if (d.estado === 'error') {
                diagPintar(diagAviso(d.error || 'La cabina no pudo medir su red.', 'malo'));
            } else {
                diagPintar(diagAviso('La cabina no respondió. Puede estar apagada, sin internet, o con una versión de la app que todavía no sabe atender esta petición.', 'tibio'));
            }
        } catch (e) {
            diagDetener();
            if (boton) boton.disabled = false;
            diagPintar(diagAviso(e.message || 'Se perdió la consulta del diagnóstico.', 'malo'));
        }
    }, 2000);
}

// ─── Encargos a la cabina ────────────────────────────────────────────────────
//
// Mismo trato que el diagnostico de red, porque es el mismo problema: la MOSI
// esta detras del NAT de la clinica y nadie la puede llamar. Se deja el encargo
// escrito, ella lo recoge en su siguiente sondeo -- hasta 30 segundos -- y aqui
// se pregunta cada 2 s hasta que conteste o caduque.

let tareaTimer = null, tareaNonce = null;

function tareaDetener() {
    if (tareaTimer !== null) { clearInterval(tareaTimer); tareaTimer = null; }
    tareaNonce = null;
}

function tareaPintar(salidaId, html) {
    const salida = document.getElementById(salidaId);
    if (salida) { salida.innerHTML = html; window.mlRenderIcons?.(); }
}

/**
 * Encarga algo y espera la respuesta.
 *
 * @param pintar  como mostrar los datos que devuelva la cabina
 * @param cuerpo  lo que viaja de ida (la cuenta de correo, por ejemplo)
 */
async function tareaPedir(serie, tipo, { salidaId, botonId, esperando, pintar, cuerpo = {} }) {
    tareaDetener();
    const boton = document.getElementById(botonId);
    if (boton) boton.disabled = true;
    tareaPintar(salidaId, diagEsperando('Enviando el encargo…'));

    try {
        const r = await fetch('api/mosi_tarea_solicitar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ numero_serie: serie, tipo, ...cuerpo }),
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo encargar.');
        tareaNonce = j.data.nonce;
    } catch (e) {
        if (boton) boton.disabled = false;
        tareaPintar(salidaId, diagAviso(e.message || 'No se pudo encargar.', 'malo'));
        return;
    }

    tareaPintar(salidaId, diagEsperando('Esperando a que la cabina pregunte…', 'La MOSI consulta cada 30 segundos.'));

    const nonceDeEstaVuelta = tareaNonce;
    tareaTimer = setInterval(async () => {
        // Si entretanto se cerro la ficha o se encargo otra cosa, esta vuelta ya
        // no le interesa a nadie.
        if (tareaNonce !== nonceDeEstaVuelta) return;
        if (!document.getElementById(salidaId)) { tareaDetener(); return; }
        try {
            const r = await fetch(`api/mosi_tarea_estado.php?numero_serie=${encodeURIComponent(serie)}`
                + `&tipo=${encodeURIComponent(tipo)}&nonce=${encodeURIComponent(nonceDeEstaVuelta)}`);
            const j = await r.json();
            if (!j.ok) throw new Error(j.error || 'No se pudo consultar el encargo.');
            const d = j.data;

            if (d.estado === 'pendiente') {
                tareaPintar(salidaId, diagEsperando('Esperando a que la cabina pregunte…', 'La MOSI consulta cada 30 segundos.'));
                return;
            }
            if (d.estado === 'tomada') {
                tareaPintar(salidaId, diagEsperando(esperando || 'La cabina está trabajando…'));
                return;
            }

            tareaDetener();
            if (boton) boton.disabled = false;
            if (d.estado === 'lista' && d.datos) {
                tareaPintar(salidaId, pintar(d.datos));
            } else if (d.estado === 'error') {
                tareaPintar(salidaId, diagAviso(d.error || 'La cabina no pudo.', 'malo'));
            } else {
                tareaPintar(salidaId, diagAviso('La cabina no respondió. Puede estar apagada, sin internet, o con una versión de la app que todavía no sabe atender esta petición.', 'tibio'));
            }
        } catch (e) {
            tareaDetener();
            if (boton) boton.disabled = false;
            tareaPintar(salidaId, diagAviso(e.message || 'Se perdió la consulta del encargo.', 'malo'));
        }
    }, 2000);
}

/** Por donde apareció VideoLoop, dicho para quien lo lee, no para quien lo programó. */
const VIA_RESCATE = {
    guardada: 'seguía en la dirección que la cabina tenía guardada',
    sugerida: 'apareció en la dirección que este panel conocía',
    difusion: 'se encontró buscándolo en la red local',
};

function vlRescatePedir(serie) {
    tareaPedir(serie, 'videoloop_rescate', {
        salidaId: 'vl-rescate-salida',
        botonId: 'vl-recuperar',
        esperando: 'La cabina está buscando su VideoLoop…',
        pintar: d => {
            if (!d.encontrado) {
                return diagAviso(d.detalle || 'La cabina no encontró su VideoLoop.', 'tibio');
            }
            const donde = `${escapeHtml(d.host)}${d.puerto ? ':' + escapeHtml(d.puerto) : ''}`;
            const via = VIA_RESCATE[String(d.via || '')] || 'quedó enlazado';
            return diagAviso(`VideoLoop enlazado en ${donde} — ${via}.`, 'bien');
        },
    });
}

function correoComprobar(serie) {
    tareaPedir(serie, 'correo_estado', {
        salidaId: 'correo-salida',
        botonId: 'correo-comprobar',
        esperando: 'Preguntando a la cabina…',
        pintar: correoPintarEstado,
    });
}

function correoEnviar(serie) {
    const usuario = (document.getElementById('correo-usuario')?.value || '').trim();
    const password = document.getElementById('correo-password')?.value || '';
    if (!usuario || !password) {
        tareaPintar('correo-salida', diagAviso('Hacen falta el correo y su contraseña.', 'tibio'));
        return;
    }
    tareaPedir(serie, 'correo_configurar', {
        salidaId: 'correo-salida',
        botonId: 'correo-enviar',
        esperando: 'La cabina está guardando la cuenta…',
        cuerpo: { usuario, password },
        pintar: d => {
            // La contrasena no se queda en pantalla despues de viajar.
            const campo = document.getElementById('correo-password');
            if (campo) campo.value = '';
            return correoPintarEstado(d);
        },
    });
}

function correoPintarEstado(d) {
    const cuenta = d.usuario ? ` · ${escapeHtml(d.usuario)}` : '';
    const servidor = d.servidor ? `<small>Servidor: ${escapeHtml(d.servidor)}</small>` : '';
    const estado = d.configurado
        ? `<span class="encargo-estado si">Correo configurado${cuenta}</span>`
        : `<span class="encargo-estado no">Sin configurar${cuenta}</span>`;
    return `<div class="diag-aviso ${d.configurado ? 'bien' : 'tibio'}">${estado}${servidor}</div>`;
}

// ─── Logotipos del cliente ───────────────────────────────────────────────────
//
// Los archivos no son de este panel: viven en medical-life, en la carpeta del
// cliente. Aqui solo se listan, se suben, se borran y se marca cual usa esta
// cabina en su pantalla de inicio. Todo pasa por public/api/mosi_logos_*.php,
// porque la clave de esa API no tiene nada que hacer en el navegador.

/* ------------------------------------------------------------------
   Reactivacion de una cabina que perdio su token.

   Lo que este boton hace NO es mandarle nada a la cabina: la MOSI esta
   detras del NAT de la clinica y no se la puede llamar. Lo que hace es
   abrir un permiso con caducidad en el servidor. La cabina pregunta cada
   dos minutos mientras no tiene token; cuando encuentra el permiso abierto
   recoge un codigo de activacion recien hecho y se activa sola.

   Por eso la pantalla no puede prometer que ya quedo: solo que la ventana
   esta abierta y hasta cuando. Lo que confirma el final es que la ficha
   vuelva a decir "activa".
   ------------------------------------------------------------------ */
let reactTimer = null;   // el reloj que descuenta la ventana
let reactMosi  = null;   // la ficha abierta, para repintar sin volver a pedir
let reactSondeo = null;  // el que pregunta al servidor si algo cambio solo

// Cada 5 s. La cabina pregunta cada 2 min mientras no tiene token, asi que
// bajar de aqui no hace que se entere antes: solo gasta peticiones.
const REACT_SONDEO_MS = 5000;

function reactDetener() {
    if (reactTimer !== null) { clearInterval(reactTimer); reactTimer = null; }
    if (reactSondeo !== null) { clearInterval(reactSondeo); reactSondeo = null; }
    reactMosi = null;
}

/**
 * Trae del servidor lo que puede haber cambiado solo y repinta lo que dependa.
 *
 * Hace falta porque la ficha pintaba lo que vino con la carga de la pagina y
 * ahi se quedaba: una cabina se reactivaba delante de quien la estaba mirando
 * y el panel seguia diciendo "Token rechazado" hasta que alguien recargaba.
 *
 * Solo toca tres sitios -- el distintivo, la ultima conexion y el apartado de
 * activacion -- en vez de redibujar la ficha entera: redibujarla cerraria la
 * pestana que estuviera abierta y tiraria la galeria de logotipos a medio
 * cargar.
 */
async function reactSincronizar() {
    const m = reactMosi;
    if (!m || reactSincronizar.enCurso) return;
    reactSincronizar.enCurso = true;
    try {
        const r = await fetch('api/mosi_reactivacion_estado.php?id_mosi=' + encodeURIComponent(Number(m.id_mosi) || 0), {
            headers: { 'Accept': 'application/json' },
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok || !j.data) return;
        // Si entre la peticion y la respuesta se cerro la ficha, o se abrio
        // otra cabina, lo que llega ya no es de quien se esta mirando.
        if (!reactMosi || Number(reactMosi.id_mosi) !== Number(m.id_mosi)) return;

        const d = j.data;
        m.estado_conexion = d.estado_conexion;
        m.segundos_desde_rechazo = d.segundos_desde_rechazo;
        m.segundos_desde_conexion = d.segundos_desde_conexion;
        m.tokens_activos = d.tokens_activos;

        const badge = document.getElementById('ficha-badge');
        if (badge) badge.innerHTML = estadoBadge(m);
        const conexion = document.getElementById('ficha-ultima-conexion');
        if (conexion) conexion.textContent = tiempoConexion(m);

        // El reloj lo lleva el navegador entre sondeos; cuando llega uno nuevo
        // se vuelve a poner en hora con lo que dice el servidor.
        const habia = (m.reactivacion || {}).autorizada === true;
        m.reactivacion = d.reactivacion;
        reactRender.transcurrido = 0;
        reactRender();

        // La ventana se cerro sola: o la cabina se activo, o caduco. En los dos
        // casos ya no hay reloj que bajar.
        if (habia && !(d.reactivacion && d.reactivacion.autorizada === true)) {
            reactRelojDetener();
        }
    } catch (e) {
        // Un sondeo perdido no es noticia: lo repite el siguiente. Pintar un
        // error aqui taparia el estado bueno que ya esta en pantalla.
    } finally {
        reactSincronizar.enCurso = false;
    }
}
reactSincronizar.enCurso = false;

/** Para el reloj del segundero y deja el sondeo en marcha. */
function reactRelojDetener() {
    if (reactTimer !== null) { clearInterval(reactTimer); reactTimer = null; }
}

function reactReloj(segundos) {
    const s = Math.max(0, Math.floor(segundos));
    const m = Math.floor(s / 60);
    return m > 0 ? `${m} min ${String(s % 60).padStart(2, '0')} s` : `${s} s`;
}

function reactFecha(iso) {
    if (!iso) return null;
    const d = new Date(iso);
    return isNaN(d) ? null : d.toLocaleString('es-MX');
}

function cajaReactivacion(m) {
    return `<div class="diag react" data-id="${escapeHtml(String(m.id_mosi))}">
        <div id="react-salida"></div>
      </div>`;
}

function reactPintar(html) {
    const salida = document.getElementById('react-salida');
    if (salida) { salida.innerHTML = html; window.mlRenderIcons?.(); }
}

/**
 * Dibuja el apartado a partir del estado que vino con la ficha.
 *
 * Se llama tambien cada segundo mientras hay ventana abierta, para que el
 * reloj baje de verdad. Sin eso habria que creerse una hora de caducidad
 * escrita hace rato, que es justo lo que nadie mira.
 */
function reactRender() {
    const m = reactMosi;
    if (!m) return;
    const r = m.reactivacion || {};

    if (r.escribible === false) {
        reactPintar(`<div class="diag-aviso tibio">El servidor no puede escribir en
            <code>storage/reactivacion/</code> ni en el temporal del sistema, así que no hay dónde
            anotar la autorización. Es un problema de permisos del despliegue.</div>`);
        return;
    }

    const serie = m.numero_serie || '';
    const cliente = m.cliente_nombre || m.id_cliente_externo || null;

    // Ventana abierta: reloj y, si ya paso, de donde se recogio el codigo.
    if (r.autorizada) {
        const restantes = Math.max(0, (r.segundos_restantes || 0) - reactRender.transcurrido);
        if (restantes <= 0) {
            // Caduco mirandola. Se repinta como cerrada en vez de dejar un
            // reloj en cero que no significa nada.
            r.autorizada = false;
            reactRender();
            return;
        }
        const entregada = reactFecha(r.entregada);
        reactPintar(
            `<div class="diag-espera"><span class="diag-giro"></span><div>
                <strong>Ventana abierta: <span class="react-reloj">${escapeHtml(reactReloj(restantes))}</span></strong>
                <small>${entregada
                    ? 'La cabina ya recogió su código. Si se activó, esta ficha dirá «activa» en cuanto vuelva a reportar.'
                    : 'Esperando a que la cabina pregunte. Lo hace cada 2 minutos mientras no tiene token.'}</small>
             </div></div>` +
            (entregada ? `<div class="react-detalle">
                <span>Código entregado el ${escapeHtml(entregada)}</span>
                ${r.dispositivo ? `<span>Dispositivo que lo recogió: ${escapeHtml(r.dispositivo)}</span>` : ''}
                ${r.origen_ip ? `<span>Desde la IP ${escapeHtml(r.origen_ip)}</span>` : ''}
            </div>` : '') +
            `<div class="react-acciones">
                <button type="button" class="btn" id="react-cancelar"><i data-lucide="x"></i>Cancelar autorización</button>
             </div>`
        );
        return;
    }

    // Sin ventana. El texto cambia segun si la cabina tiene token o no,
    // porque reactivar una cabina que si responde es una decision distinta:
    // le revoca el token que ahora mismo le funciona.
    const activa = r.activada === true;
    reactPintar(
        `<div class="diag-cabecera">
            <small>${activa
                ? 'Esta cabina tiene token y responde. Autorizar la reactivación le revoca el token actual, '
                  + 'y dejará de reportar hasta que recoja el nuevo.'
                : 'Esta cabina no tiene token: no puede llamar al servidor, y por eso el panel la ve sin conexión. '
                  + 'Autorizar la reactivación le permite pedir uno nuevo sin que nadie vaya a teclear un código.'}</small>
            <button type="button" class="btn ${activa ? '' : 'primario'}" id="react-autorizar">
                <i data-lucide="key-round"></i>Autorizar reactivación</button>
         </div>
         <div class="react-detalle">
            <span>Número de serie: ${escapeHtml(serie) || 'sin registrar'}</span>
            <span>Cliente: ${cliente ? escapeHtml(cliente) : 'sin asignar'}</span>
            ${r.entregada ? `<span>Última entrega de código: ${escapeHtml(reactFecha(r.entregada) || '')}</span>` : ''}
         </div>`
    );
}
reactRender.transcurrido = 0;

/** Arranca el apartado con la ficha recien abierta. */
function reactIniciar(m) {
    reactDetener();
    reactMosi = m;
    reactRender.transcurrido = 0;
    reactRender();
    const r = m.reactivacion || {};
    if (r.autorizada) {
        reactTimer = setInterval(() => { reactRender.transcurrido += 1; reactRender(); }, 1000);
    }
    // El sondeo corre mientras la ficha este abierta, haya ventana o no.
    // Tambien sin ventana cambia lo que importa: una cabina recien activada
    // tarda hasta dos minutos en volver a reportar, y ese es justo el rato en
    // que alguien se queda mirando la pantalla a ver si vuelve.
    reactSondeo = setInterval(reactSincronizar, REACT_SONDEO_MS);
}

async function reactAutorizar() {
    const m = reactMosi;
    if (!m) return;
    const serie = m.numero_serie || '';
    const cliente = m.cliente_nombre || m.id_cliente_externo || 'sin asignar';
    const activa = (m.reactivacion || {}).activada === true;

    // Se le ponen delante los dos datos que el servidor va a comprobar. Si lo
    // que lee aqui no es la cabina que tiene en la cabeza, este es el momento
    // de darse cuenta -- despues ya estaria el token revocado.
    const seguir = confirm(
        'Autorizar la reactivación de esta cabina:\n\n' +
        '  Número de serie: ' + serie + '\n' +
        '  Cliente: ' + cliente + '\n\n' +
        (activa
            ? 'ATENCIÓN: esta cabina tiene un token que funciona. Se le revoca ahora y dejará de reportar hasta que recoja el nuevo.\n\n'
            : '') +
        'Durante los próximos 30 minutos, la cabina con ese número de serie podrá pedir un token nuevo ' +
        'sin que nadie teclee un código en el equipo. Pasado ese plazo la autorización caduca sola.\n\n' +
        '¿Continuar?'
    );
    if (!seguir) return;

    try {
        const r = await fetch('api/mosi_reactivacion_autorizar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(m.id_mosi) || 0, numero_serie: serie, id_cliente: m.id_cliente_externo || '', minutos: 30 }),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.error || 'No se pudo autorizar');
        m.reactivacion = j.data;
        reactIniciar(m);
    } catch (e) {
        reactPintar(`<div class="diag-aviso malo">${escapeHtml(e.message || 'No se pudo autorizar la reactivación')}</div>`);
    }
}

async function reactCancelar() {
    const m = reactMosi;
    if (!m) return;
    try {
        const r = await fetch('api/mosi_reactivacion_autorizar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(m.id_mosi) || 0, cancelar: true }),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.error || 'No se pudo cancelar');
        m.reactivacion = j.data;
        reactIniciar(m);
    } catch (e) {
        reactPintar(`<div class="diag-aviso malo">${escapeHtml(e.message || 'No se pudo cancelar')}</div>`);
    }
}

// ══════════════════════════════════════════════════════════════════
//  VIDEOLOOP
//
//  VideoLoop es la app de la pantalla secundaria. Hasta ahora se
//  generaba su clave de seis digitos al instalarse, alguien la leia de
//  su pantalla y la tecleaba en la cabina; desde aqui no se sabia que
//  VideoLoop iba con que cabina ni que estaba poniendo.
//
//  Ahora el panel abre una ventana de enlace contra ese codigo, y
//  cuando VideoLoop pregunta recibe su cabina y una clave nueva hecha
//  aqui. A partir de ese momento reporta que esta reproduciendo.
// ══════════════════════════════════════════════════════════════════
let vlMosi = null;
let vlTimer = null;    // el reloj que descuenta la ventana
let vlSondeo = null;   // el que pregunta al servidor
const VL_SONDEO_MS = 5000;

/**
 * Recuperar el enlace con VideoLoop sin ir a la clinica.
 *
 * La cabina guarda la clave de su VideoLoop, asi que puede volver a
 * encontrarlo sola: prueba la direccion que tiene, luego la que este panel
 * sabe -- la que el propio VideoLoop reporto -- y por ultimo lo busca por
 * difusion en la red local. Lo unico que no arregla es que la clave ya no
 * coincida; entonces no contesta nadie y hay que volver a enlazarlo.
 */
function cajaRescateVideoLoop(m) {
    return `<div class="diag" data-serie="${escapeHtml(m.numero_serie)}">
        <button type="button" class="btn" id="vl-recuperar"><i data-lucide="radar"></i> Recuperar enlace</button>
        <div class="encargo-nota">La cabina prueba la dirección que tiene guardada, la que este panel conoce y, si hace falta, busca en la red local.</div>
        <div id="vl-rescate-salida"></div>
      </div>`;
}

/**
 * La cuenta de correo con la que la cabina manda los informes.
 *
 * El panel no sabe si esta puesta: hay que preguntarselo a la cabina, porque
 * es ella quien la guarda. Y la contrasena viaja de aqui hasta alli sin
 * quedarse por el camino -- el servidor la borra en cuanto la cabina la
 * recoge, y no vuelve nunca a esta pantalla.
 */
function cajaCorreo(m) {
    return `<div class="diag" data-serie="${escapeHtml(m.numero_serie)}">
        <button type="button" class="btn" id="correo-comprobar"><i data-lucide="mail-search"></i> Comprobar configuración</button>
        <div id="correo-salida"></div>
        <div class="encargo" style="margin-top:14px">
            <label class="campo-enc"><span>Correo</span>
                <input type="email" id="correo-usuario" autocomplete="off" placeholder="cuenta@dominio.com" maxlength="160"></label>
            <label class="campo-enc"><span>Contraseña</span>
                <input type="password" id="correo-password" autocomplete="new-password" placeholder="Contraseña de la cuenta" maxlength="200"></label>
            <button type="button" class="btn" id="correo-enviar"><i data-lucide="send"></i> Enviar a la cabina</button>
        </div>
        <div class="encargo-nota">Se guardan solo en la cabina, cifrados. Este panel no los almacena ni vuelve a mostrarlos.</div>
      </div>`;
}

function cajaVideoLoop(m) {
    return `<div class="diag videoloop" data-id="${escapeHtml(String(m.id_mosi))}">
        <div id="vl-salida"></div>
        <input type="file" id="vl-archivo" accept="video/*" hidden>
      </div>`;
}

/** Megas, para que un numero de bytes se lea de un vistazo. */
function vlPeso(bytes) {
    const b = Number(bytes) || 0;
    if (b < 1048576) return `${Math.max(1, Math.round(b / 1024))} KB`;
    return `${(b / 1048576).toFixed(b < 10485760 ? 1 : 0)} MB`;
}

/**
 * Los videos que hay guardados en el servidor para esta cabina.
 *
 * Lo guardado y lo que VideoLoop tiene puesto son dos listas distintas y se
 * pintan aparte a proposito: confundirlas haria creer que borrar aqui lo quita
 * de la pantalla, y no es asi -- aqui se borra la copia del servidor, y quitar
 * lo que esta puesto es una orden que viaja hasta el equipo.
 */
function vlGuardados(v) {
    const g = v.guardados || [];
    const enVideoLoop = new Set((v.videos || []).map(x => x.nombre));
    const filas = g.map(x => {
        const puesto = x.nombre === v.reproduciendo;
        const alla = enVideoLoop.has(x.nombre);
        return `<div class="vl-fila${puesto ? ' puesto' : ''}">
            <div class="vl-nombre">
                <span>${escapeHtml(x.nombre)}</span>
                <small>${escapeHtml(vlPeso(x.bytes))}${alla ? ' · ya está en VideoLoop' : ''}${puesto ? ' · es el que se está viendo' : ''}</small>
            </div>
            <div class="vl-botones">
                <button type="button" class="btn vl-btn" data-vl-mandar="${escapeHtml(x.nombre)}"
                        title="Mandárselo a VideoLoop"><i data-lucide="upload"></i>Mandar</button>
                <button type="button" class="btn vl-btn" data-vl-bajar="${escapeHtml(x.nombre)}"
                        title="Descargar una copia"><i data-lucide="download"></i></button>
                <button type="button" class="btn vl-btn vl-btn-malo" data-vl-quitar="${escapeHtml(x.nombre)}"
                        title="Borrar del servidor"><i data-lucide="trash-2"></i></button>
            </div>
         </div>`;
    }).join('');

    return `<div class="vl-guardados">
        <div class="vl-subcabecera">
            <strong>Videos guardados en el servidor</strong>
            <button type="button" class="btn vl-btn" id="vl-subir"><i data-lucide="plus"></i>Subir un video</button>
        </div>
        ${filas || '<span class="serie">Todavía no hay ninguno. Súbelo aquí y luego mándaselo a VideoLoop.</span>'}
        <div id="vl-progreso"></div>
      </div>`;
}

/** Como va lo ultimo que se le encargo. */
function vlOrden(v) {
    const o = v.orden;
    if (!o) return '';
    const que = o.tipo === 'borrar_video'
        ? `quitarle <b>${escapeHtml(o.nombre || '')}</b>`
        : `ponerle <b>${escapeHtml(o.nombre || '')}</b>${o.modo === 'replace' ? ' (en lugar de los demás)' : ''}`;
    const via = o.ejecutor === 'cabina' ? ' a través de la MOSI' : '';

    if (!o.resultado) {
        return `<div class="diag-espera"><span class="diag-giro"></span><div>
            <strong>Encargado: ${que}${via}</strong>
            <small>Lo recoge en su siguiente consulta. ${escapeHtml(vlHace(o.segundos))}.</small>
         </div></div>`;
    }
    const clase = o.resultado.ok ? 'bueno' : 'malo';
    const quien = o.resultado.quien === 'cabina' ? 'la MOSI' : 'VideoLoop';
    return `<div class="diag-aviso ${clase}">
        ${o.resultado.ok ? 'Hecho' : 'No se pudo'}: ${que}. Lo reportó ${escapeHtml(quien)}${
            o.resultado.detalle ? ' — ' + escapeHtml(o.resultado.detalle) : ''}.
      </div>`;
}

function vlPintar(html) {
    const salida = document.getElementById('vl-salida');
    if (salida) { salida.innerHTML = html; window.mlRenderIcons?.(); }
}

function vlReloj(segundos) {
    const s = Math.max(0, Math.floor(segundos));
    return s >= 60 ? `${Math.floor(s / 60)} min ${String(s % 60).padStart(2, '0')} s` : `${s} s`;
}

function vlHace(segundos) {
    const s = Math.max(0, Number(segundos) || 0);
    if (s < 60) return 'hace menos de 1 min';
    if (s < 3600) return `hace ${Math.floor(s / 60)} min`;
    return `hace ${Math.floor(s / 3600)} h`;
}

function vlRender() {
    const m = vlMosi;
    if (!m) return;
    const v = m.videoloop || {};

    if (v.escribible === false) {
        vlPintar(`<div class="diag-aviso tibio">El servidor no puede escribir en
            <code>storage/videoloop/</code> ni en el temporal del sistema. Es un problema de permisos
            del despliegue.</div>`);
        return;
    }

    // Lo que esta poniendo, si ha reportado hace poco. Va primero porque es
    // lo que se viene a ver; el enlace solo se mira cuando algo falla.
    let vivo = '';
    if (v.reportando) {
        // Lo que VideoLoop tiene cargado ahora mismo, cada uno con su aspa
        // para quitarselo. El que se esta viendo va marcado.
        const cuantos = (v.videos || []).length;
        const lista = cuantos
            ? `<div class="vl-videos">${v.videos.map(x => `<span class="vending-chip${x.nombre === v.reproduciendo ? ' rol-maestra' : ''}">${escapeHtml(x.nombre)}<button
                    type="button" class="vl-aspa" title="Quitárselo a VideoLoop"
                    data-vl-quitar-alla="${escapeHtml(x.nombre)}">×</button></span>`).join('')}</div>`
            : '<span class="serie">No tiene videos cargados.</span>';
        vivo = `<div class="react-detalle">
            <span><b>Reproduciendo:</b> ${v.reproduciendo ? escapeHtml(v.reproduciendo) : 'nada ahora mismo'}</span>
            <span>Volumen ${v.volumen === null || v.volumen === undefined ? '—' : escapeHtml(String(v.volumen))}${v.silenciado === true ? ' · silenciado' : ''}</span>
            ${v.ip_local ? `<span>En ${escapeHtml(v.ip_local)}</span>` : ''}
            ${v.version ? `<span>Versión ${escapeHtml(v.version)}</span>` : ''}
            <span>Reportó ${escapeHtml(vlHace(v.segundos_desde_reporte))}</span>
         </div>${lista}`;
    }

    // Lo que hay guardado aqui y como va lo ultimo que se encargo. Se muestra
    // siempre, tambien sin enlace: se puede dejar el video subido y mandarlo
    // cuando el equipo este listo.
    const extra = vlOrden(v) + vlGuardados(v);

    // Ventana abierta: se espera a que VideoLoop pregunte.
    if (v.enlazando) {
        const restantes = Math.max(0, (v.segundos_restantes || 0) - vlRender.transcurrido);
        if (restantes <= 0) { v.enlazando = false; vlRender(); return; }
        vlPintar(
            `<div class="diag-espera"><span class="diag-giro"></span><div>
                <strong>Esperando a VideoLoop: <span class="vl-reloj">${escapeHtml(vlReloj(restantes))}</span></strong>
                <small>${v.entregada
                    ? 'Ya recogió su clave. En cuanto empiece a reportar aparecerá aquí lo que está poniendo.'
                    : 'Pregunta cada 30 s mientras no está enlazado. Déjalo encendido y con internet.'}</small>
             </div></div>` + vivo +
            `<div class="react-acciones">
                <button type="button" class="btn" id="vl-cancelar"><i data-lucide="x"></i>Cancelar enlace</button>
             </div>` + extra
        );
        return;
    }

    // Sin ventana. Si reporta, esta enlazado y funcionando.
    vlPintar(
        `<div class="diag-cabecera">
            <small>${v.reportando
                ? 'VideoLoop está enlazado con esta cabina y reportando. Volver a enlazar le cambia la clave.'
                : 'Esta cabina no tiene ningún VideoLoop reportando. Para enlazarlo, teclea el código que VideoLoop '
                  + 'muestra en su pantalla: durante los próximos minutos recibirá su clave sin que nadie la copie a mano.'}</small>
            <button type="button" class="btn ${v.reportando ? '' : 'primario'}" id="vl-enlazar">
                <i data-lucide="link"></i>${v.reportando ? 'Volver a enlazar' : 'Enlazar VideoLoop'}</button>
         </div>` + (vivo ||
         `<div class="react-detalle">
            <span>${v.visto ? `Última vez que reportó: ${escapeHtml(vlHace(v.segundos_desde_reporte))}` : 'Nunca ha reportado.'}</span>
         </div>`) + extra
    );
}
vlRender.transcurrido = 0;

function vlDetener() {
    if (vlTimer !== null) { clearInterval(vlTimer); vlTimer = null; }
    if (vlSondeo !== null) { clearInterval(vlSondeo); vlSondeo = null; }
    vlMosi = null;
}

function vlIniciar(m) {
    vlDetener();
    vlMosi = m;
    vlRender.transcurrido = 0;
    vlRender();
    vlSondeo = setInterval(vlSincronizar, VL_SONDEO_MS);
    vlSincronizar();
}

async function vlSincronizar() {
    const m = vlMosi;
    if (!m || vlSincronizar.enCurso) return;
    vlSincronizar.enCurso = true;
    try {
        const r = await fetch('api/videoloop_estado.php?id_mosi=' + encodeURIComponent(Number(m.id_mosi) || 0), {
            headers: { 'Accept': 'application/json' },
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok || !j.data) return;
        if (!vlMosi || Number(vlMosi.id_mosi) !== Number(m.id_mosi)) return;

        const habia = (m.videoloop || {}).enlazando === true;
        m.videoloop = j.data;
        vlRender.transcurrido = 0;
        vlRender();
        if (j.data.enlazando && vlTimer === null) {
            vlTimer = setInterval(() => { vlRender.transcurrido += 1; vlRender(); }, 1000);
        }
        if (habia && !j.data.enlazando && vlTimer !== null) { clearInterval(vlTimer); vlTimer = null; }
    } catch (e) {
        // Un sondeo perdido lo repite el siguiente.
    } finally {
        vlSincronizar.enCurso = false;
    }
}
vlSincronizar.enCurso = false;

async function vlEnlazar() {
    const m = vlMosi;
    if (!m) return;
    const codigo = prompt(
        'Enlazar VideoLoop con esta cabina:\n\n' +
        '  Cabina: ' + (m.nombre || '') + '\n' +
        '  Número de serie: ' + (m.numero_serie || '') + '\n\n' +
        'Teclea el código que VideoLoop muestra en su pantalla. Durante los próximos ' +
        '10 minutos, el VideoLoop que enseñe ese código recibirá una clave nueva y quedará ' +
        'enlazado con esta cabina.'
    );
    if (codigo === null) return;
    try {
        const r = await fetch('api/videoloop_enlace_autorizar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(m.id_mosi) || 0, codigo: codigo, minutos: 10 }),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.error || 'No se pudo abrir el enlace');
        m.videoloop = j.data;
        vlIniciar(m);
    } catch (e) {
        vlPintar(`<div class="diag-aviso malo">${escapeHtml(e.message || 'No se pudo abrir el enlace')}</div>`);
    }
}

async function vlCancelar() {
    const m = vlMosi;
    if (!m) return;
    try {
        const r = await fetch('api/videoloop_enlace_autorizar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: Number(m.id_mosi) || 0, cancelar: true }),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.error || 'No se pudo cancelar');
        m.videoloop = j.data;
        vlIniciar(m);
    } catch (e) {
        vlPintar(`<div class="diag-aviso malo">${escapeHtml(e.message || 'No se pudo cancelar')}</div>`);
    }
}

/**
 * Sube el archivo elegido.
 *
 * Con XMLHttpRequest y no fetch porque hace falta la barra de progreso: son
 * hasta 500 MB y una subida sin ningun indicio parece colgada, y alguien la
 * cancelaria a medias.
 */
function vlSubirArchivo(archivo) {
    const m = vlMosi;
    if (!m || !archivo) return;
    const MAX = 500 * 1024 * 1024;
    const progreso = document.getElementById('vl-progreso');
    const aviso = (clase, texto) => { if (progreso) progreso.innerHTML = `<div class="diag-aviso ${clase}">${escapeHtml(texto)}</div>`; };

    if (archivo.size > MAX) {
        aviso('malo', `Ese archivo pesa ${vlPeso(archivo.size)} y el límite son 500 MB.`);
        return;
    }

    const datos = new FormData();
    datos.append('id_mosi', String(Number(m.id_mosi) || 0));
    datos.append('video', archivo, archivo.name);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/videoloop_video_subir.php');
    xhr.upload.addEventListener('progress', ev => {
        if (!progreso || !ev.lengthComputable) return;
        const pct = Math.round((ev.loaded / ev.total) * 100);
        progreso.innerHTML = `<div class="diag-espera"><span class="diag-giro"></span><div>
            <strong>Subiendo ${escapeHtml(archivo.name)}: ${pct}%</strong>
            <small>${escapeHtml(vlPeso(ev.loaded))} de ${escapeHtml(vlPeso(ev.total))}. No cierres esta ficha.</small>
         </div></div>`;
        window.mlRenderIcons?.();
    });
    xhr.addEventListener('load', () => {
        let j = {};
        try { j = JSON.parse(xhr.responseText || '{}'); } catch (e) { /* respuesta no-JSON */ }
        if (xhr.status >= 200 && xhr.status < 300 && j.ok) {
            if (vlMosi && Number(vlMosi.id_mosi) === Number(m.id_mosi)) { vlMosi.videoloop = j.data; vlRender(); }
            return;
        }
        aviso('malo', j.error || `No se pudo subir el video (HTTP ${xhr.status}).`);
    });
    xhr.addEventListener('error', () => aviso('malo', 'Se cortó la conexión durante la subida.'));
    xhr.send(datos);
}

/** Pide al servidor algo sobre un video y repinta con lo que devuelva. */
async function vlAccion(url, cuerpo, siFalla) {
    const m = vlMosi;
    if (!m) return;
    try {
        const r = await fetch(url, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ id_mosi: Number(m.id_mosi) || 0 }, cuerpo)),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.error || siFalla);
        if (vlMosi && Number(vlMosi.id_mosi) === Number(m.id_mosi)) { vlMosi.videoloop = j.data; vlRender(); }
    } catch (e) {
        const progreso = document.getElementById('vl-progreso');
        if (progreso) progreso.innerHTML = `<div class="diag-aviso malo">${escapeHtml(e.message || siFalla)}</div>`;
    }
}

/**
 * Mandarle un video a VideoLoop.
 *
 * Dos caminos, y hay que elegir: VideoLoop se lo baja solo si tiene internet,
 * o lo lleva la MOSI por la red local si no lo tiene. No se puede adivinar
 * cual desde aqui, y mandarlo por los dos haria viajar el archivo dos veces.
 */
function vlMandar(nombre) {
    const m = vlMosi;
    if (!m) return;
    const v = m.videoloop || {};
    const reemplazar = confirm(
        'Mandarle "' + nombre + '" a VideoLoop.\n\n' +
        'Aceptar: dejarlo como único video, quitando los que ya tiene.\n' +
        'Cancelar aquí y volver a intentarlo no cambia nada; para solo añadirlo, usa el aviso siguiente.\n\n' +
        '¿Quitar los demás y dejar solo este?'
    );
    const porLaMosi = !v.reportando && confirm(
        'Este VideoLoop no está reportando, así que puede que no tenga internet.\n\n' +
        'Aceptar: que la MOSI se lo baje y se lo pase por la red local de la clínica.\n' +
        'Cancelar: dejarlo encargado para que VideoLoop se lo baje él mismo cuando pueda.'
    );
    vlAccion('api/videoloop_orden_crear.php', {
        tipo: 'cargar_video',
        nombre: nombre,
        modo: reemplazar ? 'replace' : 'add',
        ejecutor: porLaMosi ? 'cabina' : 'videoloop',
    }, 'No se pudo dejar la orden');
}

/** Quitarle a VideoLoop un video que tiene puesto. */
function vlQuitarDeVideoLoop(nombre, esElQueSeVe, cuantos) {
    let aviso = 'Quitarle "' + nombre + '" a VideoLoop.\n\n';
    if (esElQueSeVe) aviso += 'Es el que se está viendo ahora mismo: la pantalla cambiará al siguiente.\n';
    if (cuantos <= 1) aviso += 'Es el único que tiene: la pantalla se quedará en negro hasta que se le ponga otro.\n';
    aviso += '\nEsto borra el archivo del equipo. ¿Continuar?';
    if (!confirm(aviso)) return;
    vlAccion('api/videoloop_orden_crear.php', { tipo: 'borrar_video', nombre: nombre }, 'No se pudo dejar la orden');
}

/** Borrar la copia del servidor. No toca lo que VideoLoop tenga puesto. */
function vlBorrarDelServidor(nombre) {
    if (!confirm(
        'Borrar "' + nombre + '" del servidor.\n\n' +
        'Solo se borra la copia de aquí. Si VideoLoop ya lo tiene cargado, lo sigue reproduciendo; ' +
        'lo que se pierde es poder volver a mandárselo sin subirlo otra vez.\n\n¿Continuar?'
    )) return;
    vlAccion('api/videoloop_video_borrar.php', { nombre: nombre }, 'No se pudo borrar el video');
}

let logosEstado = { idMosi: null, archivos: [], seleccion: null, inicio: null, cargando: false, migracionPendiente: false };

function cajaLogos(m) {
    return `<div class="logos" data-id-mosi="${Number(m.id_mosi) || 0}">
        <div class="logos-cabecera">
          <small>Los que tiene cargados <b>${escapeHtml(m.cliente_nombre || m.id_cliente_externo || 'el cliente')}</b>.
          Se comparten con todas sus cabinas y con el encabezado del PDF de resultados.</small>
          <button type="button" class="btn primario" id="logos-subir-btn"><i data-lucide="upload"></i>Subir</button>
        </div>
        <input type="file" id="logos-archivo" accept=".svg,.png,.jpg,.jpeg,image/svg+xml,image/png,image/jpeg" hidden>
        <div id="logos-salida"><div class="logos-vacio">Cargando…</div></div>
      </div>`;
}

function logosPintar(html) {
    const salida = document.getElementById('logos-salida');
    if (salida) { salida.innerHTML = html; window.mlRenderIcons?.(); }
}

function logosPeso(bytes) {
    const n = Number(bytes);
    if (!Number.isFinite(n) || n <= 0) return 'tamaño desconocido';
    return n < 1024 ? `${n} B` : (n < 1048576 ? `${(n / 1024).toFixed(0)} KB` : `${(n / 1048576).toFixed(1)} MB`);
}

function logosFecha(iso) {
    if (!iso) return 'sin fecha';
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? 'sin fecha' : d.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
}

async function logosCargar(idMosi) {
    logosEstado = { idMosi, archivos: [], seleccion: null, inicio: null, cargando: true, migracionPendiente: false };
    logosPintar('<div class="logos-vacio">Cargando…</div>');
    try {
        const r = await fetch(`api/mosi_logos_listar.php?id_mosi=${encodeURIComponent(idMosi)}`);
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudieron cargar los logotipos.');
        if (logosEstado.idMosi !== idMosi) return;   // se cambio de ficha mientras tanto
        logosEstado.migracionPendiente = j.data.migracion_pendiente === true;
        if (j.data.sin_cliente) {
            logosPintar('<div class="logos-vacio">Esta MOSI todavía no tiene cliente asignado, así que no hay carpeta de logotipos que mostrar.</div>');
            return;
        }
        logosEstado.archivos = Array.isArray(j.data.archivos) ? j.data.archivos : [];
        logosEstado.inicio = j.data.logo_inicio || null;
        logosEstado.seleccion = logosEstado.inicio
            || (logosEstado.archivos[0] ? logosEstado.archivos[0].archivo : null);
        logosRender();
    } catch (e) {
        logosPintar(`<div class="diag-aviso malo">${escapeHtml(e.message || 'No se pudieron cargar los logotipos.')}</div>`);
    } finally {
        logosEstado.cargando = false;
    }
}

function logosRender() {
    const { archivos, seleccion, inicio, migracionPendiente } = logosEstado;
    // Si falta la columna se puede mirar y subir, pero no guardar cual va en el
    // inicio. Decirlo es mejor que un boton que falla sin explicar por que.
    const avisoMigracion = migracionPendiente
        ? '<div class="diag-aviso tibio">La selección de pantalla de inicio no se puede guardar todavía: falta aplicar la migración de la base (sube <b>src/Telemedicina/Schema.php</b> y vuelve a abrir el tablero). Ver y subir logotipos sí funciona.</div>'
        : '';
    if (!archivos.length) {
        logosPintar('<div class="logos-vacio">Este cliente no tiene ningún logotipo cargado. Usa <b>Subir</b> para agregar el primero.</div>');
        return;
    }

    const lista = archivos.map(a => {
        const esInicio = a.archivo === inicio;
        const usos = (a.usos || []).join(' · ');
        return `<button type="button" class="logos-item" role="option" data-archivo="${escapeHtml(a.archivo)}"
                  aria-selected="${a.archivo === seleccion ? 'true' : 'false'}">
            <strong>${esInicio ? '<span class="logos-inicio" title="Pantalla de inicio"></span>' : ''}${escapeHtml(a.archivo)}</strong>
            <small>${escapeHtml((a.tipo || '?').toUpperCase())} · ${escapeHtml(logosPeso(a.bytes))}${usos ? ' · ' + escapeHtml(usos) : ''}</small>
          </button>`;
    }).join('');

    const act = archivos.find(a => a.archivo === seleccion) || archivos[0];
    const usos = (act.usos || []);
    const esInicio = act.archivo === inicio;

    const preview = `<div class="logos-preview">
        <div class="logos-lienzo">${act.url
            ? `<img src="${escapeHtml(act.url)}" alt="${escapeHtml(act.archivo)}" loading="lazy">`
            : '<span class="logos-datos">Sin vista previa</span>'}</div>
        <div class="logos-datos">
          <b>${escapeHtml(act.archivo)}</b><br>
          ${escapeHtml((act.tipo || '?').toUpperCase())} · ${escapeHtml(logosPeso(act.bytes))} · ${escapeHtml(logosFecha(act.modificado))}<br>
          ${usos.length ? 'En uso: ' + escapeHtml(usos.join(' · ')) : 'No está asignado a ninguna ranura del PDF'}<br>
          ${esInicio ? 'Pantalla de inicio de esta cabina: <b>sí</b><br><small>La cabina lo aplica en menos de 30 s, si está encendida y con internet.</small>' : ''}
        </div>
        <div class="logos-acciones">
          <button type="button" class="btn" id="logos-inicio-btn"${migracionPendiente ? ' disabled' : ''}>${esInicio ? 'Quitar de la pantalla de inicio' : 'Usar en la pantalla de inicio'}</button>
          <button type="button" class="btn" id="logos-eliminar-btn"><i data-lucide="trash-2"></i>Eliminar</button>
        </div>
      </div>`;

    logosPintar(`${avisoMigracion}<div class="logos-cuerpo"><div class="logos-lista" role="listbox">${lista}</div>${preview}</div>`);
}

async function logosFijarInicio() {
    const { idMosi, seleccion, inicio } = logosEstado;
    if (!idMosi || !seleccion) return;
    const quitar = seleccion === inicio;

    if (!quitar) {
        // El panel gana sobre lo que alguien haya puesto a mano en la cabina.
        // Se dice antes, porque desde aqui no hay forma de saber que hay puesto
        // en el equipo ni de deshacerlo a distancia.
        const seguir = confirm(
            'Se va a cambiar el logotipo de la pantalla de inicio de esta cabina a:\n\n' +
            seleccion + '\n\n' +
            'La cabina lo aplicará en menos de 30 segundos y pisará el logotipo que alguien ' +
            'haya seleccionado a mano en el equipo. ¿Continuar?'
        );
        if (!seguir) return;
    }

    try {
        const r = await fetch('api/mosi_logo_inicio.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: idMosi, archivo: quitar ? null : seleccion }),
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo guardar la selección.');
        logosEstado.inicio = j.data.logo_inicio || null;
        logosRender();
    } catch (e) {
        alert(e.message || 'No se pudo guardar la selección.');
    }
}

async function logosEliminar() {
    const { idMosi, seleccion, archivos } = logosEstado;
    if (!idMosi || !seleccion) return;
    const act = archivos.find(a => a.archivo === seleccion);
    const usos = act && act.usos ? act.usos : [];

    let aviso = `Se va a borrar «${seleccion}» del servidor.\n\nEl archivo desaparece para TODAS las cabinas de este cliente, no solo para esta.`;
    if (usos.length) {
        aviso += `\n\nAhora mismo se usa en:\n  · ${usos.join('\n  · ')}\n\nEsa parte del PDF se quedará sin imagen hasta que se asigne otra.`;
    }
    if (!confirm(aviso + '\n\n¿Continuar?')) return;

    try {
        const r = await fetch('api/mosi_logos_eliminar.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_mosi: idMosi, archivo: seleccion }),
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo eliminar el logotipo.');
        const cabinas = Number(j.data.cabinas_sin_logo_inicio) || 0;
        if (cabinas > 0) {
            alert(`Eliminado. ${cabinas === 1 ? 'Una cabina se queda' : cabinas + ' cabinas se quedan'} sin logotipo de inicio.`);
        }
        await logosCargar(idMosi);
    } catch (e) {
        alert(e.message || 'No se pudo eliminar el logotipo.');
    }
}

async function logosSubir(archivo) {
    const idMosi = logosEstado.idMosi;
    if (!idMosi || !archivo) return;
    if (archivo.size > 2 * 1024 * 1024) { alert('El archivo debe pesar menos de 2 MB.'); return; }

    // La subida de medical-life siempre guarda en una ranura: no existe la
    // subida suelta. Hay que decir en cual, porque reasigna el PDF del cliente.
    const respuesta = prompt(
        'El servidor guarda cada logotipo en una ranura, y al subirlo pasa a ser ' +
        'esa parte del PDF de resultados del cliente.\n\n' +
        'Escribe la ranura:  izquierdo  ·  derecho  ·  firma',
        'izquierdo'
    );
    if (respuesta === null) return;
    const slot = respuesta.trim().toLowerCase();
    if (!['izquierdo', 'derecho', 'firma'].includes(slot)) { alert('Ranura no válida.'); return; }

    const cuerpo = new FormData();
    cuerpo.append('id_mosi', String(idMosi));
    cuerpo.append('slot', slot);
    cuerpo.append('archivo', archivo);

    try {
        const r = await fetch('api/mosi_logos_subir.php', { method: 'POST', body: cuerpo });
        const j = await r.json();
        if (!j.ok) throw new Error(j.error || 'No se pudo subir el logotipo.');
        await logosCargar(idMosi);
    } catch (e) {
        alert(e.message || 'No se pudo subir el logotipo.');
    }
}

function renderDetalle(m) {
    const siNo = v => v === null || v === '' ? 'Sin reporte' : (Number(v) ? 'Sí' : 'No');
    const campos = pares => `<div class="detalle-grid">${pares
        .map(d => `<div class="dato"><small>${escapeHtml(d[0])}</small><span${d[2] ? ` id="${d[2]}"` : ''}>${escapeHtml(d[1])}</span></div>`)
        .join('')}</div>`;
    const bloque = (titulo, cuerpo) =>
        `<div class="vinculos-detalle"><h3 style="font-size:14px">${escapeHtml(titulo)}</h3>${cuerpo}</div>`;

    // El rol ya venia en los datos y no se pintaba: quien abria esta pestana
    // veia dos series iguales sin saber cual manda. Una esclava sin maestra
    // registrada se dice tal cual en vez de callarselo, porque es un enlace
    // incompleto que alguien tiene que arreglar.
    const rolVending = v => {
        const rol = Number(v.rol_maquina);
        if (rol === 1) return '<span class="vending-chip rol-maestra">Maestra</span>';
        if (rol === 2) {
            return '<span class="vending-chip rol-esclava">Esclava</span>'
                + (v.serie_maestra
                    ? `<span class="serie">de ${escapeHtml(v.serie_maestra)}</span>`
                    : '<span class="serie">sin maestra registrada</span>');
        }
        return '<span class="serie">Rol sin definir</span>';
    };
    const enlaces = m.maquinas.length
        ? m.maquinas.map(v => `<a class="vinculo" href="maquina.php?id=${v.id_maquina}"><div><strong class="mono">${escapeHtml(v.numero_serie)}</strong><small>${escapeHtml(v.nombre_maquina) || 'Vending'} · ${escapeHtml(v.nombre_ubicacion) || 'Sin ubicación'}</small></div><div class="vending-rol">${rolVending(v)}</div><i data-lucide="chevron-right"></i></a>`).join('')
        : '<div class="vacio" style="padding:22px">Esta MOSI todavía no tiene vendings enlazadas.</div>';
    const sensores = m.sensores?.length
        ? `<div class="sensor-grid">${m.sensores.map(sn => `<div class="sensor"><span>${escapeHtml(sn.nombre)}</span><em>${sn.conectado === null ? (escapeHtml(sn.estado) || 'Sin estado') : (Number(sn.conectado) ? 'Conectado' : 'Desconectado')}</em></div>`).join('')}</div>`
        : '<div class="serie">La cabina aún no ha reportado sensores.</div>';
    // Los 35 campos que estaban en una sola rejilla, repartidos por lo que
    // responde cada uno: quien es, como se conecta, que software trae.
    const carpetas = [
        { id: 'general', titulo: 'General', cuerpo:
            campos([
                ['Grupo', m.grupo_nombre || 'Sin grupo'],
                ['Estatus', m.estatus],
                ['Cliente', m.cliente_nombre || m.id_cliente_externo || 'No indicado'],
                ['Sucursal', m.sucursal_nombre || m.id_sucursal_externa || 'No indicada'],
                ['Ubicación', m.ubicacion || 'No indicada'],
                ['Consultorio', m.consultorio || 'No indicado'],
                ['Fabricante', m.fabricante || 'No indicado'],
                ['Modelo', m.modelo || 'No indicado'],
                ['Instalada por', m.instalador_nombre || 'No indicado'],
                ['Fecha de instalación', m.fecha_instalacion || 'No indicada'],
                ['Vendings enlazadas', String(m.maquinas.length)],
            ]) + (m.notas ? `<div class="vinculos-detalle"><div class="dato"><small>Notas técnicas</small><span style="white-space:normal">${escapeHtml(m.notas)}</span></div></div>` : '')
              + bloque('Logotipos del cliente', cajaLogos(m)) },
        { id: 'conexion', titulo: 'Conexión', cuerpo:
            campos([
                ['Última conexión', tiempoConexion(m), 'ficha-ultima-conexion'],
                ['Internet', siNo(m.internet_disponible)],
                ['Wi-Fi', siNo(m.wifi_conectado)],
                ['Ethernet', siNo(m.ethernet_conectado)],
                ['Nombre de red', m.nombre_red || 'No indicado'],
                ['Tipo de red', m.tipo_conexion || 'No indicado'],
                ['IP local', m.ip_local || 'No indicada'],
                ['MAC address', m.mac_address || 'No indicada'],
            ]) + bloque('Diagnóstico de red en vivo', cajaDiagnostico(m))
              + bloque('Activación de la cabina', cajaReactivacion(m)) },
        { id: 'software', titulo: 'Software', cuerpo:
            campos([
                ['Software', m.version_software || 'No indicado'],
                ['version_code', m.version_code ?? 'No indicado'],
                ['Actualización', Number(m.actualizacion_disponible) ? `Disponible${m.version_disponible ? ' · ' + m.version_disponible : ''}` : 'Al día / sin reporte'],
                ['App activada', Number(m.tokens_activos) > 0 ? 'Sí' : 'No'],
                ['Último uso del token', m.ultimo_uso_token || 'Sin uso'],
                ['Device Owner', siNo(m.device_owner)],
                ['Token rechazado', m.ultimo_rechazo_auth
                    ? `${m.ultimo_rechazo_auth}${m.rechazos_auth ? ' · ' + m.rechazos_auth + ' intento' + (Number(m.rechazos_auth) === 1 ? '' : 's') : ''}`
                    : 'No'],
                ['Motivo del rechazo', m.rechazo_auth_motivo || '—'],
                ['Última sincronización', m.ultima_sincronizacion || 'Sin reporte'],
                ['Pendientes', String(m.pendientes_sincronizacion || 0)],
                ['Errores recientes', String(m.errores_recientes || 0)],
                ['Última medición', m.ultima_medicion || 'Sin reporte'],
            ]) + bloque('Correo de la cabina', cajaCorreo(m)) },
        { id: 'perifericos', titulo: 'Periféricos', cuerpo:
            campos([
                ['Pantalla VideoLoop', m.videoloop_host ? `${m.videoloop_host}:${m.videoloop_port || 8080}` : 'No configurada'],
                ['Clave VideoLoop', Number(m.videoloop_clave_configurada) ? 'Configurada (protegida)' : 'No configurada'],
                ['Correo VideoLoop', m.videoloop_email || 'No indicado'],
                ['Impresora IPP', m.impresora_ip ? `${m.impresora_ip}:${m.impresora_puerto || 631}` : 'No configurada'],
            ]) + bloque('VideoLoop de esta cabina', cajaVideoLoop(m))
              + bloque('Enlace con VideoLoop', cajaRescateVideoLoop(m))
              + bloque('Sensores reportados', sensores) },
        { id: 'eventos', titulo: 'Eventos', cuerpo: renderEventosMosi(m.eventos, m.totales),
            n: m.totales?.eventos ?? (m.eventos?.length || 0) },
        { id: 'vendings', titulo: 'Vendings', cuerpo: enlaces,
            n: m.maquinas.length },
    ];

    if (!carpetas.some(c => c.id === fichaCarpeta)) { fichaCarpeta = 'general'; }

    $('detalle').innerHTML = `
      <div class="ficha-cabecera">
        <div class="detalle-hero"><div class="mosi-icon"><i data-lucide="heart-pulse"></i></div><div><h2 style="margin:0 0 4px">${escapeHtml(m.nombre)}</h2><span class="mono serie">${escapeHtml(m.numero_serie)}</span></div><span id="ficha-badge">${estadoBadge(m)}</span></div>
      </div>
      <div class="carpetas" role="tablist">${carpetas.map(c =>
          `<button type="button" role="tab" data-carpeta="${c.id}" aria-selected="${c.id === fichaCarpeta}" class="${c.id === fichaCarpeta ? 'activa' : ''}">${escapeHtml(c.titulo)}${c.n !== undefined ? `<span class="n">${c.n}</span>` : ''}</button>`
      ).join('')}</div>
      <div class="ficha-panel">${carpetas.map(c =>
          `<section data-panel="${c.id}" class="${c.id === fichaCarpeta ? 'activa' : ''}">${c.cuerpo}</section>`
      ).join('')}</div>`;

    // Cada ficha que se abre empieza sin diagnostico: el de la MOSI anterior
    // no tiene nada que ver con esta.
    diagDetener();
    const botonDiag = $('detalle').querySelector('#diag-pedir');
    if (botonDiag) botonDiag.addEventListener('click', () => diagPedir(m.numero_serie));

    // El encargo de la ficha anterior ya no le interesa a nadie.
    tareaDetener();

    // Reactivacion: igual que el diagnostico, cada ficha empieza limpia. Un
    // listener delegado porque el apartado se repinta entero cada segundo
    // mientras hay ventana abierta, y los botones de dentro se van con el.
    vlDetener();
    const cajaVl = $('detalle').querySelector('.videoloop');
    if (cajaVl) {
        cajaVl.addEventListener('click', e => {
            if (e.target.closest('#vl-enlazar')) { vlEnlazar(); return; }
            if (e.target.closest('#vl-cancelar')) { vlCancelar(); return; }
            if (e.target.closest('#vl-subir')) { cajaVl.querySelector('#vl-archivo')?.click(); return; }

            const mandar = e.target.closest('[data-vl-mandar]');
            if (mandar) { vlMandar(mandar.dataset.vlMandar); return; }

            const bajar = e.target.closest('[data-vl-bajar]');
            if (bajar) {
                // El archivo no se sirve desde storage/, que esta denegado: sale
                // por el endpoint, que comprueba quien lo pide.
                window.open('api/videoloop_video_descargar.php?id_mosi='
                    + encodeURIComponent(Number(m.id_mosi) || 0)
                    + '&nombre=' + encodeURIComponent(bajar.dataset.vlBajar), '_blank');
                return;
            }

            const quitar = e.target.closest('[data-vl-quitar]');
            if (quitar) { vlBorrarDelServidor(quitar.dataset.vlQuitar); return; }

            const quitarAlla = e.target.closest('[data-vl-quitar-alla]');
            if (quitarAlla) {
                const v = (vlMosi && vlMosi.videoloop) || {};
                vlQuitarDeVideoLoop(
                    quitarAlla.dataset.vlQuitarAlla,
                    quitarAlla.dataset.vlQuitarAlla === v.reproduciendo,
                    (v.videos || []).length
                );
                return;
            }
        });
        const entrada = cajaVl.querySelector('#vl-archivo');
        if (entrada) {
            entrada.addEventListener('change', () => {
                const archivo = entrada.files && entrada.files[0];
                // Se vacia para que elegir el mismo archivo otra vez vuelva a
                // disparar el evento.
                entrada.value = '';
                if (archivo) vlSubirArchivo(archivo);
            });
        }
        vlIniciar(m);
    }

    reactDetener();
    const cajaReact = $('detalle').querySelector('.react');
    if (cajaReact) {
        cajaReact.addEventListener('click', e => {
            if (e.target.closest('#react-autorizar')) { reactAutorizar(); return; }
            if (e.target.closest('#react-cancelar')) { reactCancelar(); return; }
        });
        reactIniciar(m);
    }

    // Logotipos: un solo listener delegado en el contenedor, porque la lista y
    // los botones se repintan enteros en cada cambio.
    const cajaLogo = $('detalle').querySelector('.logos');
    if (cajaLogo) {
        const entrada = cajaLogo.querySelector('#logos-archivo');
        cajaLogo.addEventListener('click', e => {
            const item = e.target.closest('.logos-item');
            if (item) { logosEstado.seleccion = item.dataset.archivo; logosRender(); return; }
            if (e.target.closest('#logos-subir-btn')) { entrada?.click(); return; }
            if (e.target.closest('#logos-inicio-btn')) { logosFijarInicio(); return; }
            if (e.target.closest('#logos-eliminar-btn')) { logosEliminar(); return; }
        });
        entrada?.addEventListener('change', () => {
            const archivo = entrada.files && entrada.files[0];
            // El value se limpia para que elegir el mismo archivo dos veces
            // seguidas vuelva a disparar 'change'.
            entrada.value = '';
            if (archivo) logosSubir(archivo);
        });
        logosCargar(Number(m.id_mosi) || 0);
    }

    // Filtro de la carpeta Eventos. El listener va en la seccion y no en cada
    // pastilla: al cambiar de filtro se repinta el contenido de la seccion, asi
    // que los botones de dentro se van y el de la seccion sobrevive.
    const seccionEventos = $('detalle').querySelector('[data-panel="eventos"]');
    if (seccionEventos) {
        seccionEventos.addEventListener('click', e => {
            const boton = e.target.closest('[data-evfiltro]');
            if (!boton) return;
            fichaEventoFiltro = boton.dataset.evfiltro;
            seccionEventos.innerHTML = renderEventosMosi(seleccionada?.eventos, seleccionada?.totales);
            window.mlRenderIcons?.();
        });
    }

    const panel = $('detalle').querySelector('.ficha-panel');
    $('detalle').querySelectorAll('.carpetas button').forEach(boton => {
        boton.addEventListener('click', () => {
            fichaCarpeta = boton.dataset.carpeta;
            $('detalle').querySelectorAll('.carpetas button').forEach(b => {
                const activa = b === boton;
                b.classList.toggle('activa', activa);
                b.setAttribute('aria-selected', String(activa));
            });
            $('detalle').querySelectorAll('.ficha-panel > section').forEach(sec => {
                sec.classList.toggle('activa', sec.dataset.panel === fichaCarpeta);
            });
            // Cada carpeta empieza por arriba: heredar el desplazamiento de la
            // anterior deja la nueva abierta por la mitad.
            panel.scrollTop = 0;
            window.mlRenderIcons?.();
        });
    });
    window.mlRenderIcons?.();
}

function abrir(id){$(id).classList.add('abierto');}
function cerrar(el){el.closest('.overlay').classList.remove('abierto');diagDetener();reactDetener();vlDetener();tareaDetener();}
document.querySelectorAll('[data-cerrar]').forEach(b=>b.onclick=()=>cerrar(b));
document.querySelectorAll('.overlay').forEach(o=>o.onclick=e=>{if(e.target===o){o.classList.remove('abierto');diagDetener();tareaDetener();}});

function abrirFormulario(m=null) {
    $('form-mosi').reset(); $('m-id').value=m?.id_mosi||''; $('form-titulo').textContent=m?'Editar MOSI':'Dar de alta MOSI'; $('m-mensaje').textContent='';
    if(m){ const map={nombre:'m-nombre',numero_serie:'m-serie',id_grupo:'m-grupo',estatus:'m-estatus',fabricante:'m-fabricante',modelo:'m-modelo',ubicacion:'m-ubicacion',consultorio:'m-consultorio',ip_local:'m-ip',mac_address:'m-mac',tipo_conexion:'m-conexion',version_software:'m-version',notas:'m-notas'}; Object.entries(map).forEach(([k,id])=>$(id).value=m[k]??''); }
    renderMaquinas('',new Set((m?.maquinas||[]).map(v=>Number(v.id_maquina)))); abrir('modal-mosi');
}
$('nuevo-mosi')?.addEventListener('click',()=>abrirFormulario());
$('nuevo-grupo')?.addEventListener('click',()=>{$('form-grupo').reset();$('g-mensaje').textContent='';abrir('modal-grupo');});
$('editar-mosi')?.addEventListener('click',()=>{ $('modal-detalle').classList.remove('abierto'); abrirFormulario(seleccionada); });
$('activar-mosi')?.addEventListener('click',async()=>{
    if(!seleccionada)return;
    if(!await mlConfirm(`Se revocará cualquier código de activación pendiente para ${seleccionada.numero_serie}. El token actual del equipo solo se reemplaza cuando la app use el nuevo código.`,`Activar ${seleccionada.nombre}`,'Generar código'))return;
    try{
        const r=await fetch('api/mosi_token_activacion.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({id_mosi:seleccionada.id_mosi,horas:24})});
        const j=await r.json();if(!j.ok)throw new Error(j.error||'No se pudo generar el código.');
        const Swal=await cargarSweetAlert();
        await Swal.fire({icon:'success',title:'Código de activación',html:`<p>Captúralo en la app MOSI. Vence en 24 horas y funciona una sola vez.</p><input id="codigo-mosi-generado" class="swal2-input" readonly value="${escapeHtml(j.data.codigo_activacion)}"><small>Serie: ${escapeHtml(j.data.numero_serie)}<br>Expira: ${escapeHtml(j.data.expira_en)}</small>`,showCancelButton:true,confirmButtonText:'Copiar código',cancelButtonText:'Cerrar',confirmButtonColor:'#159485',preConfirm:async()=>{const c=document.getElementById('codigo-mosi-generado').value;await navigator.clipboard.writeText(c);return c;}});
    }catch(err){mlAlert(err.message||'No se pudo generar el código.');}
});
$('buscar-maquina').addEventListener('input',e=>renderMaquinas(e.target.value));
$('form-mosi').addEventListener('submit',async e=>{e.preventDefault();$('m-mensaje').textContent='Guardando…'; const maquina=Number($('maquinas-box').dataset.seleccionada)||null; const body={id_mosi:valor('m-id')||null,nombre:valor('m-nombre'),numero_serie:valor('m-serie'),id_grupo:valor('m-grupo')||null,estatus:valor('m-estatus'),fabricante:valor('m-fabricante'),modelo:valor('m-modelo'),ubicacion:valor('m-ubicacion'),consultorio:valor('m-consultorio'),ip_local:valor('m-ip'),mac_address:valor('m-mac'),tipo_conexion:valor('m-conexion'),version_software:valor('m-version'),notas:valor('m-notas'),maquinas:maquina?[maquina]:[]}; try{const r=await fetch('api/mosi_guardar.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});const j=await r.json();if(!j.ok)throw new Error(j.error);$('modal-mosi').classList.remove('abierto');await cargar();}catch(err){$('m-mensaje').textContent=err.message||'No se pudo guardar.';}});
$('form-grupo').addEventListener('submit',async e=>{e.preventDefault();$('g-mensaje').textContent='Guardando…';try{const r=await fetch('api/mosi_guardar.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({tipo:'grupo',clave:valor('g-clave'),nombre:valor('g-nombre'),responsable:valor('g-responsable'),descripcion:valor('g-descripcion')})});const j=await r.json();if(!j.ok)throw new Error(j.error);$('modal-grupo').classList.remove('abierto');await cargar();}catch(err){$('g-mensaje').textContent=err.message||'No se pudo guardar.';}});
$('buscar').addEventListener('input',()=>{clearTimeout(debounce);debounce=setTimeout(()=>{pagina=1;cargar();},300);});
$('f-grupo').addEventListener('change',()=>{pagina=1;cargar();}); $('f-conexion').addEventListener('change',()=>{pagina=1;cargar();});
// Este NO filtra: escribe. Esta en la misma barra porque es donde se busca el
// adorno, pero no toca ni la pagina ni la consulta.
$('f-temporada').addEventListener('change', e => aplicarTemporadaATodas(e.target));

// Pastillas del directorio. Encender una apaga las demas: es un unico filtro con
// cuatro posiciones, no cuatro interruptores. Y vuelve a la pagina 1, porque la
// pagina 7 de "todas" casi nunca existe dentro de "sin conexion".
const ETIQUETA_SEMAFORO = { verde:'En línea', pendiente:'Pendiente', rojo:'Sin conexión' };
// Encargos a la cabina. Un unico listener delegado en #detalle, puesto una sola
// vez: ese nodo no se recrea -- solo cambia su contenido --, asi que engancharlo
// dentro de renderDetalle sumaria uno por repintado y el boton acabaria pidiendo
// cuatro rescates de un clic. La cabina sale de `seleccionada`, que es la ficha
// que se esta viendo ahora.
$('detalle').addEventListener('click', e => {
    const serie = seleccionada?.numero_serie;
    if (!serie) return;
    if (e.target.closest('#vl-recuperar')) { vlRescatePedir(serie); return; }
    if (e.target.closest('#correo-comprobar')) { correoComprobar(serie); return; }
    if (e.target.closest('#correo-enviar')) { correoEnviar(serie); return; }
});

$('filtros-sem').addEventListener('click', e => {
    const boton = e.target.closest('[data-sem]');
    if (!boton || boton.getAttribute('aria-pressed') === 'true') return;
    filtroSemaforo = boton.dataset.sem;
    $('filtros-sem').querySelectorAll('[data-sem]').forEach(b =>
        b.setAttribute('aria-pressed', String(b === boton)));
    pagina = 1;
    cargar();
});
// Conmutador de vista. No vuelve al servidor: son los mismos modulos de la misma
// pagina pintados de otra forma, asi que se repinta con lo que ya esta en pantalla
// y el cambio es instantaneo.
$('vista-switch').addEventListener('click', e => {
    const boton = e.target.closest('[data-vista]');
    if (!boton || boton.getAttribute('aria-pressed') === 'true') return;
    vistaDirectorio = boton.dataset.vista;
    try { localStorage.setItem('mosi_vista', vistaDirectorio); } catch (err) { /* sin almacenamiento, solo esta sesion */ }
    $('vista-switch').querySelectorAll('[data-vista]').forEach(b =>
        b.setAttribute('aria-pressed', String(b === boton)));
    cargar();
});
// Si la ultima visita quedo en nodos, el boton tiene que salir ya encendido.
$('vista-switch').querySelectorAll('[data-vista]').forEach(b =>
    b.setAttribute('aria-pressed', String(b.dataset.vista === vistaDirectorio)));

$('anterior').onclick=()=>{pagina--;cargar();}; $('siguiente').onclick=()=>{pagina++;cargar();};
cargar(); setInterval(()=>{if(!document.hidden&&!document.querySelector('.overlay.abierto'))cargar();},60000);
</script>
</body>
</html>
