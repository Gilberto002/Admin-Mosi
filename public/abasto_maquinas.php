<?php
// public/abasto_maquinas.php — reporte de abasto por máquina: reglas de
// docs/abasto_maquina.xlsx aplicadas a las máquinas vendingm. Región ->
// máquinas por ponderación -> medicamentos con carril y botón Resurtir
// (mismo motor de carga que Resurtir: api/resurtir_vendingm.php).
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;

Auth::requireAdmin();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MDM - Abasto por máquina</title>
    <meta name="csrf-token" content="<?= htmlspecialchars(Auth::csrfToken()) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilo.css?v=20260914-2">
    <style>
        body.tema-oscuro {
            --bg: #0A0F14; --bg-elevada: #121A21; --bg-hover: #1E2830;
            --linea: #243039; --linea-suave: #1C2630;
            --texto: #EEF4F7; --texto-suave: #9FB2BC; --texto-tenue: #5E707B;
            --petroleo: #2CD9BE; --petroleo-wash: rgba(44, 217, 190, .13);
            --ambar: #E4AC4F; --ambar-wash: rgba(228, 172, 79, .15);
            --critico: #F1707E; --critico-wash: rgba(241, 112, 126, .15);
            /* Azul mate para la maquina seleccionada. Deliberadamente apagado y
               distinto del verde de estado: marca "esta es la que estoy viendo",
               no "esta bien". */
            --sel-azul: rgba(104, 152, 200, .18);
            --sel-azul-borde: rgba(126, 174, 220, .55);
            --sel-azul-texto: #BBD6EE;
            background: var(--bg); color: var(--texto);
        }
        /* En claro el mismo papel, con un azul grisaceo que no compite con el texto. */
        body.tema-mdm-claro {
            --sel-azul: #E4EDF7;
            --sel-azul-borde: #94B5D6;
            --sel-azul-texto: #1D3E5C;
        }
        body.tema-oscuro .sidebar { background: var(--bg-elevada); border-right: 1px solid var(--linea); }
        body.tema-oscuro .nav-lateral a { color: var(--texto-suave); }
        body.tema-oscuro .nav-lateral a:hover { background: var(--bg-hover); color: var(--texto); }
        body.tema-oscuro .nav-lateral a.activa { background: var(--petroleo-wash); color: var(--petroleo); }

        .encabezado-pagina h1 { font-size: 22px; margin: 0 0 4px; }
        .encabezado-pagina p { margin: 0 0 20px; color: var(--texto-suave); font-size: 13.5px; max-width: 720px; }

        .toolbar-card { background: var(--bg-elevada); border: 1px solid var(--linea); border-radius: 14px; padding: 14px 16px; margin-bottom: 14px; }
        .barra { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .barra label { font-size: 12.5px; color: var(--texto-suave); }
        .barra label .opcional { color: var(--texto-tenue); font-size: 11.5px; }
        .barra select { padding: 9px 11px; border: 1px solid var(--linea); border-radius: 8px; font-size: 13px; background: var(--bg); color: var(--texto); font-family: inherit; min-width: 260px; }
        .contador { font-size: 12px; color: var(--texto-tenue); margin-left: auto; }

        .card { background: var(--bg-elevada); border: 1px solid var(--linea); border-radius: 14px; }
        .card-scroll { max-height: 640px; overflow-y: auto; }
        .panel-dos-columnas { display: grid; grid-template-columns: 380px 1fr; gap: 14px; align-items: start; }
        @media (max-width: 1000px) { .panel-dos-columnas { grid-template-columns: 1fr; } }
        .vacio, .cargando { color: var(--texto-tenue); font-style: italic; padding: 40px 14px; text-align: center; }

        .lista-maquinas { display: grid; gap: 8px; padding: 12px; }
        .item-maquina { border: 1px solid var(--linea-suave); border-radius: 10px; padding: 10px 14px; cursor: pointer; background: var(--bg); }
        .item-maquina:hover { border-color: var(--petroleo); }
        .item-maquina.seleccionada {
            border-color: var(--sel-azul-borde);
            background: var(--sel-azul);
            box-shadow: inset 2px 0 0 var(--sel-azul-borde);
        }
        .item-maquina.seleccionada .nombre { color: var(--sel-azul-texto); }
        .item-maquina.seleccionada:hover { border-color: var(--sel-azul-borde); }
        .item-maquina .fila { display: flex; justify-content: space-between; gap: 10px; align-items: center; }
        .item-maquina .nombre { font-weight: 700; font-size: 13px; }
        .item-maquina .ubicacion { color: var(--texto-suave); font-size: 12px; margin-top: 2px; }
        .item-maquina .pond { font-family: 'JetBrains Mono', monospace; font-weight: 700; font-size: 14px; white-space: nowrap; }
        .item-maquina .pond.alta { color: var(--critico); }
        .item-maquina .pond.media { color: var(--ambar); }
        .item-maquina .pond.nula { color: var(--texto-tenue); font-weight: 400; }
        .item-maquina .metricas { color: var(--texto-tenue); font-size: 11.5px; margin-top: 6px; display: flex; gap: 12px; flex-wrap: wrap; }

        .detalle-cabecera { padding: 14px 16px; border-bottom: 1px solid var(--linea-suave); }
        .detalle-cabecera h2 { margin: 0; font-size: 14px; }
        .detalle-cabecera .sub { color: var(--texto-suave); font-size: 12px; margin-top: 4px; }
        .detalle-cabecera { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
        .toggle-vista { display: flex; gap: 4px; flex-shrink: 0; }
        .toggle-vista button { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); font-family: inherit; font-weight: 700; font-size: 12px; padding: 7px 12px; border-radius: 8px; cursor: pointer; }
        .toggle-vista button.activo { border-color: var(--petroleo); color: var(--petroleo); background: var(--petroleo-wash); }

        /* Vista gráfica: 9 columnas por fila (carril = fila*10 + columna 1..9). */
        .mapa-maquina { padding: 16px; max-height: 640px; overflow: auto; }
        .mapa-leyenda { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 14px; font-size: 11.5px; color: var(--texto-suave); }
        .mapa-leyenda span { display: inline-flex; align-items: center; gap: 6px; }
        .mapa-leyenda i { width: 12px; height: 12px; border-radius: 50%; display: inline-block; }
        .mapa-fila { display: grid; grid-template-columns: 28px repeat(9, minmax(0, 1fr)); gap: 8px; align-items: center; margin-bottom: 8px; }
        .mapa-fila .etq { font-family: 'JetBrains Mono', monospace; font-size: 11px; color: var(--texto-tenue); text-align: right; }
        .carril-circulo { aspect-ratio: 1 / 1; width: 100%; max-width: 52px; justify-self: center; border-radius: 50%; border: 2px solid transparent; display: flex; align-items: center; justify-content: center; font-family: 'JetBrains Mono', monospace; font-size: 12px; font-weight: 700; padding: 0; cursor: pointer; color: #06201F; }
        .carril-circulo:hover { transform: scale(1.1); }
        .carril-circulo.optimo { background: var(--petroleo); }
        .carril-circulo.bueno { background: #6CB4EE; }
        .carril-circulo.bajo { background: var(--ambar); }
        .carril-circulo.alerta { background: var(--critico); }
        .carril-circulo.vacio-slot { background: transparent; border: 2px dashed var(--linea); color: var(--texto-tenue); cursor: default; font-weight: 400; }
        .carril-circulo.vacio-slot:hover { transform: none; }
        /* El boton de abastecer se pierde dentro de la tarjeta, que ya trae nombre,
           ubicacion, ponderacion y tres metricas. Al pasar el raton lo recorre un
           barrido de luz, para que la accion se identifique sin leerla. */
        .btn-abastecer {
            position: relative; overflow: hidden; isolation: isolate;
            margin-top: 10px; width: 100%;
            border: 1px solid var(--petroleo); background: var(--petroleo-wash); color: var(--petroleo);
            font-family: inherit; font-weight: 700; font-size: 12px;
            padding: 8px 10px; border-radius: 8px; cursor: pointer;
            transition: background .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
        }
        .btn-abastecer::after {
            content: ''; position: absolute; inset: 0; z-index: -1;
            background: linear-gradient(100deg, transparent 28%, rgba(255, 255, 255, .55) 50%, transparent 72%);
            transform: translateX(-130%);
        }
        .btn-abastecer:hover {
            background: var(--petroleo); color: #06201F;
            box-shadow: 0 0 0 3px var(--petroleo-wash), 0 6px 18px -8px var(--petroleo);
            transform: translateY(-1px);
        }
        .btn-abastecer:hover::after { animation: barrido-abastecer .72s ease-out; }
        .btn-abastecer:active { transform: translateY(0); }
        @keyframes barrido-abastecer {
            from { transform: translateX(-130%); }
            to   { transform: translateX(130%); }
        }
        /* Quien pide menos animacion se queda con el cambio de color, que basta. */
        @media (prefers-reduced-motion: reduce) {
            .btn-abastecer { transition: background .18s ease, color .18s ease; }
            .btn-abastecer:hover { transform: none; }
            .btn-abastecer:hover::after { animation: none; }
        }
        /* Pastilla de filtro de la tabla de medicamentos. Es un interruptor de dos
           estados, no un menu: ambar cuando acota a los bajos, neutra en "Todos". */
        .barra-medicamentos { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 14px 0; }
        .pastilla {
            display: inline-flex; align-items: center; gap: 7px;
            border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave);
            border-radius: 999px; padding: 6px 13px; font: inherit; font-size: 12.5px; font-weight: 600;
            cursor: pointer; transition: border-color .16s ease, color .16s ease, background .16s ease;
        }
        .pastilla .punto { width: 7px; height: 7px; border-radius: 50%; background: var(--texto-tenue); transition: background .16s ease; }
        .pastilla:hover { border-color: var(--ambar); color: var(--texto); }
        .pastilla.activa { border-color: var(--ambar); background: var(--ambar-wash); color: var(--ambar); }
        .pastilla.activa .punto { background: var(--ambar); }
        .barra-medicamentos .nota { color: var(--texto-tenue); font-size: 12px; }
        /* Separador de cabina en la vista "Todos". */
        .tabla tr.fila-cabina td {
            background: var(--bg-hover); color: var(--texto-suave);
            font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase;
            padding: 7px 12px;
        }
        .tabla tr.fila-cabina .n { color: var(--texto-tenue); font-weight: 500; letter-spacing: 0; }
        .modal.ancho { max-width: 940px; }
        .ab-barra { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 12px; }
        .ab-barra .campo { margin-bottom: 0; }
        .ab-modos { display: flex; gap: 4px; }
        .ab-modos button { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); font-family: inherit; font-weight: 700; font-size: 12px; padding: 9px 14px; border-radius: 8px; cursor: pointer; }
        .ab-modos button.activo { border-color: var(--petroleo); color: var(--petroleo); background: var(--petroleo-wash); }
        /* --- Modo "Desde Excel": subir la plantilla de carga de stock y ver
           cuanto cabe ANTES de confirmar. La tabla se colorea por renglon
           para que de un vistazo se separe lo que entra completo, lo que
           entra a medias y lo que no entra. --- */
        .ab-excel-caja { border: 1px solid var(--linea-suave); border-radius: 10px; padding: 14px; margin-bottom: 10px; }
        .ab-excel-pedir { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .ab-excel-boton { border: 1px solid var(--petroleo); color: var(--petroleo); background: var(--petroleo-wash);
            font-weight: 700; font-size: 12px; padding: 9px 14px; border-radius: 8px; cursor: pointer; }
        .ab-excel-boton:hover { background: var(--bg-hover); }
        #ab-archivo-nombre { color: var(--texto-suave); font-size: 12px; }
        .ab-excel-plantilla { margin-left: auto; color: var(--petroleo); font-size: 12px; text-decoration: none; border-bottom: 1px solid currentColor; }
        .ab-excel-ayuda { color: var(--texto-tenue); font-size: 12px; line-height: 1.5; margin: 10px 0 0; }
        /* --- Cambios de carril: el Excel pone otro medicamento donde hoy
           hay uno distinto. Si el medicamento se muda a otro carril del
           mismo Excel, sus piezas viajan con el y no se merma nada; si se
           va de la maquina con piezas dentro, se pide vaciar el carril. --- */
        .ab-cambios { border: 1px solid var(--ambar); border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; background: var(--ambar-wash); }
        .ab-cambios-titulo { font-weight: 700; font-size: 13px; color: var(--texto); margin-bottom: 8px; }
        .ab-cambio { display: grid; grid-template-columns: 58px 1fr; gap: 10px; padding: 7px 0; border-top: 1px solid var(--linea-suave); font-size: 12px; }
        .ab-cambio:first-of-type { border-top: none; }
        .ab-cambio-carril { font-weight: 700; color: var(--texto); }
        .ab-cambio-texto { color: var(--texto-suave); line-height: 1.5; }
        .ab-cambio-texto b { color: var(--texto); }
        .ab-cambio.bloqueado .ab-cambio-carril,
        .ab-cambio.bloqueado .ab-cambio-texto b { color: var(--critico); }
        .ab-cambios-pie { margin-top: 10px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .ab-cambios-btn { border: 1px solid var(--petroleo); background: var(--petroleo); color: #06272B; font-family: inherit;
            font-weight: 700; font-size: 12px; padding: 9px 14px; border-radius: 8px; cursor: pointer; }
        .ab-cambios-btn:disabled { opacity: .5; cursor: default; }
        .ab-cambios-nota { color: var(--texto-tenue); font-size: 11px; }
        /* ===== Editor de planograma por arrastre ===== */
        .pl-editor { display: grid; grid-template-columns: 280px 1fr; gap: 14px; align-items: start; }
        @media (max-width: 1100px) { .pl-editor { grid-template-columns: 1fr; } }
        .pl-sucursal { border: 1px solid var(--linea-suave); border-radius: 10px; overflow: hidden;
                       display: flex; flex-direction: column; max-height: 560px; }
        .pl-sucursal h4 { margin: 0; padding: 9px 11px; font-size: 12px; letter-spacing: .3px;
                          text-transform: uppercase; color: var(--texto-tenue);
                          border-bottom: 1px solid var(--linea-suave); }
        .pl-buscador { padding: 8px 10px; border-bottom: 1px solid var(--linea-suave); }
        .pl-buscador input { width: 100%; box-sizing: border-box; padding: 6px 9px; font-size: 13px;
                             border: 1px solid var(--linea); border-radius: 7px;
                             background: var(--bg); color: inherit; }
        .pl-lista { overflow-y: auto; padding: 6px; flex: 1; }
        .pl-med { border: 1px solid var(--linea-suave); border-radius: 8px; padding: 7px 9px;
                  margin-bottom: 5px; cursor: grab; background: var(--bg-elevada); }
        .pl-med:active { cursor: grabbing; }
        .pl-med.arrastrando { opacity: .45; }
        .pl-med b { display: block; font-size: 12.5px; line-height: 1.25; }
        .pl-med .det { font-size: 11px; color: var(--texto-tenue); font-family: ui-monospace, monospace; }
        .pl-med .pz { font-size: 11.5px; }
        /* Lo que acaba de volver de un carril: se distingue para que se vea
           que esa pieza salio de la maquina y esta otra vez disponible. */
        .pl-med.devuelto { border-color: var(--ambar); background: var(--ambar-wash); }
        .pl-vacia { padding: 14px; font-size: 12.5px; color: var(--texto-tenue); text-align: center; }

        .pl-rejilla .mapa-fila { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
        .pl-carril { position: relative; }
        .pl-carril.sobre { outline: 3px dashed var(--petroleo); outline-offset: 3px; }
        .pl-carril.sobre.veta { outline-color: var(--critico); }
        .pl-carril.cambiado { box-shadow: 0 0 0 3px var(--ambar); }
        .pl-carril[draggable="true"] { cursor: grab; }
        /* Donde ya esta el medicamento que se senala en el listado. El latido
           es la unica senal que se ve sin mirar: la rejilla ya usa el color
           para el abasto y el recuadro ambar para lo que cambiaria. */
        /* El carril sugerido se senala por DOS vias a la vez:
             - el RELLENO va y viene entre su color de abasto y un azul
               (--pl-eco <-> --pl-azul-lleno). Es lo que de verdad se ve
               entre 54 circulos pegados, y de paso no esconde como anda ese
               carril: el color propio sigue apareciendo en cada ciclo.
             - las ONDAS de fuera, que alternan los mismos dos colores.
           --pl-eco es el color de abasto del carril. */
        .pl-carril.sugerido { --pl-eco: #6CB4EE; --pl-azul-lleno: #2F6FD0;
                animation: pl-latido 1.6s linear infinite,
                           pl-relleno 1.6s ease-in-out infinite;
                z-index: 1;
                /* El numero tiene que leerse sobre los cinco colores por los
                   que pasa el relleno. Blanco con reborde oscuro se lee en
                   todos; animar el texto con el fondo lo dejaria gris justo
                   a mitad de la transicion, que es donde peor se ve. */
                color: #fff; text-shadow: 0 0 3px rgba(0, 0, 0, .7), 0 1px 1px rgba(0, 0, 0, .55); }
        /* El anillo de fuera se discierne poco entre 54 circulos pegados: lo
           que se ve de verdad es el RELLENO cambiando. Aqui la transicion si
           es suave -- dentro del circulo hay sitio para que el ojo la siga,
           y un parpadeo seco en 54 posiciones cansaria. */
        @keyframes pl-relleno {
            0%, 100% { background-color: var(--pl-eco); }
            50%      { background-color: var(--pl-azul-lleno); }
        }
        .pl-carril.optimo.sugerido { --pl-eco: var(--petroleo); }
        .pl-carril.bueno.sugerido  { --pl-eco: #6CB4EE; }
        .pl-carril.bajo.sugerido   { --pl-eco: var(--ambar); }
        .pl-carril.alerta.sugerido { --pl-eco: var(--critico); }
        @keyframes pl-latido {
            0%     { box-shadow: 0 0 0 3px var(--sel-azul-borde), 0 0 0 0 var(--sel-azul-borde); }
            40%    { box-shadow: 0 0 0 3px var(--sel-azul-borde), 0 0 0 12px transparent; }
            49.99% { box-shadow: 0 0 0 3px var(--sel-azul-borde), 0 0 0 0 transparent; }
            50%    { box-shadow: 0 0 0 3px var(--pl-eco), 0 0 0 0 var(--pl-eco); }
            90%    { box-shadow: 0 0 0 3px var(--pl-eco), 0 0 0 12px transparent; }
            99.99% { box-shadow: 0 0 0 3px var(--pl-eco), 0 0 0 0 transparent; }
            100%   { box-shadow: 0 0 0 3px var(--sel-azul-borde), 0 0 0 0 var(--sel-azul-borde); }
        }
        /* Un carril que ademas cambiaria conserva su recuadro ambar: eso dice
           otra cosa (va a cambiar de medicamento) y no se puede perder. Ahi
           el anillo fijo es el ambar y lo que alterna son las ondas. */
        .pl-carril.cambiado.sugerido { animation: pl-latido-cambiado 1.6s linear infinite,
                           pl-relleno 1.6s ease-in-out infinite; }
        @keyframes pl-latido-cambiado {
            0%     { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 0 var(--sel-azul-borde); }
            40%    { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 12px transparent; }
            49.99% { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 0 transparent; }
            50%    { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 0 var(--pl-eco); }
            90%    { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 12px transparent; }
            99.99% { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 0 transparent; }
            100%   { box-shadow: 0 0 0 3px var(--ambar), 0 0 0 0 var(--sel-azul-borde); }
        }
        @media (prefers-reduced-motion: reduce) {
            .pl-carril.sugerido, .pl-carril.cambiado.sugerido { animation: none;
                background-color: var(--pl-azul-lleno);
                box-shadow: 0 0 0 3px var(--sel-azul-borde); }
        }
        /* En el listado, el que ya tiene carril. */
        .pl-carga { border-left: 3px solid var(--petroleo); background: var(--petroleo-wash);
                padding: 7px 10px; border-radius: 0 8px 8px 0; margin-top: 10px; font-size: 12px; }
        .pl-previa td .entra { font-size: 11px; color: var(--petroleo); margin-top: 2px; }
        .pl-med .sin-pz { color: var(--texto-tenue); }
        .pl-med .alta { font-size: 11px; color: var(--ambar); margin-top: 2px; }
        .pl-med.sugiere { border-left: 3px solid var(--sel-azul-borde); }
        .pl-med .ya { font-size: 11px; color: var(--sel-azul-texto); margin-top: 2px; }
        .pl-med.sugiere:hover { border-color: var(--sel-azul); background: var(--sel-azul); }

        .pl-previa { margin-top: 12px; border: 1px solid var(--linea-suave); border-radius: 10px;
                     padding: 10px 12px; font-size: 12.5px; }
        .pl-previa h4 { margin: 0 0 7px; font-size: 12px; text-transform: uppercase;
                        letter-spacing: .3px; color: var(--texto-tenue); }
        .pl-previa table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .pl-previa th { text-align: left; font-weight: 600; color: var(--texto-tenue);
                        border-bottom: 1px solid var(--linea-suave); padding: 4px 6px; }
        .pl-previa td { padding: 4px 6px; border-bottom: 1px solid var(--linea-suave); vertical-align: top; }
        .pl-previa .flecha { color: var(--texto-tenue); }
        .pl-aviso { border-left: 3px solid var(--ambar); background: var(--ambar-wash);
                    padding: 7px 10px; border-radius: 0 7px 7px 0; margin-top: 8px; font-size: 12px; }
        .pl-error { border-left: 3px solid var(--critico); background: var(--critico-wash);
                    padding: 7px 10px; border-radius: 0 7px 7px 0; margin-top: 8px; font-size: 12px; }
        .pl-acciones { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; flex-wrap: wrap; }
        /* .cancelar y .confirmar se estilan bajo .acciones (los modales).
           El editor no esta en un modal, asi que se les da el mismo alcance
           aqui en vez de duplicar los estilos. */
        .pl-acciones .cancelar, .pl-acciones .confirmar { font: inherit; cursor: pointer;
                border-radius: 8px; padding: 8px 15px; border: 1px solid var(--linea); }
        .pl-acciones .cancelar { background: var(--bg-elevada); color: var(--texto); }
        .pl-acciones .confirmar { background: var(--petroleo); color: #fff; border-color: var(--petroleo); }
        .pl-acciones button:disabled { opacity: .45; cursor: not-allowed; }
        .pl-ayuda { font-size: 12px; color: var(--texto-tenue); margin-bottom: 10px; line-height: 1.5; }
        /* Los lotes reales que entran al carril, con su caducidad en el
           title. Se pintan como etiquetas para que varios en una celda se
           lean como varios y no como un texto corrido. */
        .ab-lote { display: inline-block; font-family: ui-monospace, monospace; font-size: 11px;
                   background: var(--sel-azul); color: var(--sel-azul-texto);
                   border: 1px solid var(--sel-azul-borde); border-radius: 5px;
                   padding: 1px 5px; margin: 1px 2px 1px 0; white-space: nowrap; }
        .ab-excel-resumen { border: 1px solid var(--linea-suave); border-radius: 10px; padding: 10px 12px;
            margin-bottom: 10px; font-size: 12px; color: var(--texto-suave); line-height: 1.6; }
        .ab-excel-tabla { max-height: 44vh; overflow: auto; border: 1px solid var(--linea-suave); border-radius: 10px; }
        .ab-excel-tabla table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .ab-excel-tabla th { position: sticky; top: 0; background: var(--bg-elevada); text-align: left;
            padding: 8px 10px; border-bottom: 1px solid var(--linea); color: var(--texto-tenue); font-weight: 700; }
        .ab-excel-tabla td { padding: 7px 10px; border-bottom: 1px solid var(--linea-suave); vertical-align: top; }
        .ab-excel-tabla tr:last-child td { border-bottom: none; }
        .ab-excel-tabla tr.parcial { background: var(--ambar-wash); }
        .ab-excel-tabla tr.descartada { background: var(--critico-wash); }
        /* Repetido no es un error: es un renglón apartado. Gris, no rojo. */
        .ab-excel-tabla tr.repetida { background: var(--bg-hover); color: var(--texto-tenue); }
        .ab-sin-sucursal { border: 1px solid var(--critico); background: var(--critico-wash);
            border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; font-size: 13px; line-height: 1.5; }
        .ab-sin-sucursal .mono { display: block; margin-top: 6px; color: var(--texto-tenue); }
        .ab-repetidos { border: 1px solid var(--sel-azul-borde); background: var(--sel-azul); border-radius: 10px;
            padding: 10px 12px; margin-bottom: 10px; font-size: 12px; color: var(--sel-azul-texto); line-height: 1.5; }
        .ab-impedimento { align-self: center; margin-right: auto; font-size: 12px;
            color: var(--ambar); font-weight: 700; }
        .modal .acciones button:disabled { opacity: .45; cursor: not-allowed; }
        .ab-folios { border: 1px solid var(--petroleo); background: var(--bg-hover);
            border-radius: 10px; padding: 12px 14px; margin-top: 12px; font-size: 13px; line-height: 1.5; }
        .ab-folios table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; }
        .ab-folios th { text-align: left; padding: 5px 8px; color: var(--texto-tenue);
            border-bottom: 1px solid var(--linea-suave); font-weight: 700; }
        .ab-folios td { padding: 5px 8px; border-bottom: 1px solid var(--linea-suave); }
        .ab-folios tr:last-child td { border-bottom: none; }
        .ab-repetidos.grave { border-color: var(--ambar); background: var(--ambar-wash); }
        .ab-repetidos label { display: flex; align-items: flex-start; gap: 8px; cursor: pointer; margin-top: 8px; font-weight: 700; }
        .ab-repetidos input { margin-top: 2px; }
        .ab-altas { border: 1px solid var(--sel-azul-borde); background: var(--sel-azul);
            border-radius: 10px; padding: 10px 12px; margin-top: 10px; font-size: 12px;
            color: var(--sel-azul-texto); line-height: 1.5; }
        .ab-altas ul { margin: 6px 0 0; padding-left: 18px; }
        .ab-altas li { margin-bottom: 2px; }
        .ab-altas .mono { color: var(--texto-tenue); }
        .ab-faltantes { border: 1px solid var(--ambar); background: var(--ambar-wash);
            border-radius: 10px; padding: 12px 14px; margin-top: 12px; font-size: 13px; line-height: 1.5; }
        .ab-faltantes ul { margin: 6px 0 8px; padding-left: 18px; }
        .ab-faltantes li { margin-bottom: 2px; }
        .ab-faltantes-nota { color: var(--texto-tenue); font-size: 12px; }
        .ab-faltantes-titulo { font-weight: 700; margin-top: 10px; }
        .ab-faltantes details { margin: 8px 0; }
        .ab-faltantes summary { cursor: pointer; color: var(--texto-tenue); font-size: 12px; }
        .ab-faltantes table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; }
        .ab-faltantes th { text-align: left; padding: 5px 8px; color: var(--texto-tenue);
            border-bottom: 1px solid var(--linea-suave); font-weight: 700; }
        .ab-faltantes td { padding: 5px 8px; border-bottom: 1px solid var(--linea-suave); }
        .ab-faltantes tr:last-child td { border-bottom: none; }
        .ab-faltantes .mono { color: var(--texto-tenue); }
        .ab-excel-tabla tr.sigue td { border-top: none; }
        .ab-excel-tabla .ab-sigue { color: var(--texto-tenue); padding-left: 4px; }
        .ab-excel-tabla .ab-motivo { color: var(--texto-tenue); font-size: 11px; display: block; margin-top: 2px; }
        .ab-excel-tabla .ab-carga { font-weight: 700; color: var(--petroleo); }
        .ab-excel-tabla .ab-sobra { font-weight: 700; color: var(--critico); }
        .ab-resumen { color: var(--texto-tenue); font-size: 12px; margin-bottom: 8px; }
        .ab-lista { max-height: 50vh; overflow: auto; border: 1px solid var(--linea-suave); border-radius: 10px; }
        .ab-fila { border-bottom: 1px solid var(--linea-suave); padding: 10px 12px; }
        .ab-fila:last-child { border-bottom: none; }
        .ab-fila.marcada { background: var(--petroleo-wash); }
        .ab-cab { display: grid; grid-template-columns: 22px 54px 1fr auto auto; gap: 10px; align-items: center; cursor: pointer; }
        .ab-med { font-size: 12.5px; }
        .ab-med small { display: block; color: var(--texto-tenue); font-size: 11px; margin-top: 2px; }
        .ab-num { font-weight: 700; }
        .ab-falta { color: var(--ambar); font-size: 12px; white-space: nowrap; }
        .ab-editor { margin: 10px 0 2px 32px; }
        .ab-linea { display: grid; grid-template-columns: 1.2fr 1fr 90px 32px; gap: 8px; margin-bottom: 6px; }
        .ab-linea input { border: 1px solid var(--linea); border-radius: 7px; background: var(--bg); color: var(--texto); padding: 7px 9px; font: inherit; font-size: 12.5px; min-width: 0; }
        .ab-quitar { border: 1px solid var(--linea); background: var(--bg); color: var(--critico); border-radius: 7px; cursor: pointer; font-size: 16px; line-height: 1; }
        .ab-pie { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .ab-mas { border: none; background: transparent; color: var(--petroleo); font-family: inherit; font-weight: 700; font-size: 12px; cursor: pointer; padding: 4px 0; }
        .ab-cuenta { font-size: 11.5px; }
        @media (max-width: 700px) { .ab-cab { grid-template-columns: 22px 44px 1fr; } .ab-cab .badge, .ab-cab .ab-falta { grid-column: 3; } .ab-linea { grid-template-columns: 1fr 1fr; } }
        .ab-puntos { display: flex; gap: 6px; margin-bottom: 10px; }
        .ab-punto { height: 6px; flex: 1; border-radius: 3px; background: var(--linea); }
        .ab-punto.hecho { background: var(--petroleo); opacity: .55; }
        .ab-punto.actual { background: var(--petroleo); }
        .ab-paso-titulo { font-size: 14px; margin-bottom: 4px; }
        .ab-paso-sub { color: var(--texto-suave); font-size: 12px; margin-bottom: 12px; }
        .ab-paso-cuerpo { border: 1px solid var(--linea-suave); border-radius: 10px; padding: 12px; max-height: 46vh; overflow: auto; }
        .ab-paso-nav { display: flex; justify-content: space-between; gap: 8px; margin-top: 12px; }
        .ab-paso-nav button { font-family: inherit; font-weight: 700; font-size: 13px; padding: 9px 16px; border-radius: 8px; cursor: pointer; }
        .ab-paso-nav .cancelar { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); }
        .ab-paso-nav .confirmar { border: none; background: var(--petroleo); color: #06201F; margin-left: auto; }
        .ab-nota-paso { color: var(--texto-tenue); font-size: 11.5px; margin-top: 10px; font-style: italic; }
        .ab-resumen-tabla { max-height: 44vh; overflow: auto; }
        .ab-resumen-tabla table.tabla th { position: sticky; top: 0; background: var(--bg-elevada); }
        .tabs-cabina { display: flex; gap: 4px; margin-bottom: 14px; }
        .tabs-cabina button { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); font-family: inherit; font-weight: 700; font-size: 12px; padding: 7px 14px; border-radius: 8px; cursor: pointer; }
        .tabs-cabina button.activo { border-color: var(--petroleo); color: var(--petroleo); background: var(--petroleo-wash); }
        .tabs-cabina .n { font-family: 'JetBrains Mono', monospace; font-weight: 500; opacity: .7; margin-left: 4px; }
        .mapa-contenido { transition: opacity .18s ease; opacity: 1; }
        .mapa-contenido.fuera { opacity: 0; }
        .mapa-titulo { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--texto-suave); margin: 4px 0 10px; }
        .mapa-titulo.esclava { margin-top: 22px; padding-top: 14px; border-top: 1px dashed var(--linea); }
        .mapa-nota { color: var(--texto-tenue); font-size: 12px; font-style: italic; }
        .tag-esclava { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 5px; background: rgba(255,255,255,.08); color: var(--texto-suave); margin-left: 4px; }
        table.tabla { width: 100%; border-collapse: collapse; }
        table.tabla th, table.tabla td { padding: 11px 14px; text-align: left; font-size: 12.5px; border-bottom: 1px solid var(--linea-suave); vertical-align: middle; }
        table.tabla th { color: var(--texto-tenue); font-size: 11px; text-transform: uppercase; letter-spacing: .04em; position: sticky; top: 0; background: var(--bg-elevada); z-index: 1; }
        .tabla-scroll { max-height: 640px; overflow: auto; }
        table.tabla tr:last-child td { border-bottom: none; }
        table.tabla tr:hover { background: var(--bg-hover); }
        .mono { font-family: 'JetBrains Mono', monospace; }
        .badge { display: inline-flex; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
        .badge-optimo { background: var(--petroleo-wash); color: var(--petroleo); }
        .badge-bueno { background: rgba(255,255,255,.08); color: var(--texto); }
        .badge-bajo { background: var(--ambar-wash); color: var(--ambar); }
        .badge-alerta { background: var(--critico-wash); color: var(--critico); }
        .btn-resurtir { border: none; background: var(--petroleo); color: #06201F; font-family: inherit; font-weight: 700; font-size: 12px; padding: 7px 14px; border-radius: 7px; cursor: pointer; white-space: nowrap; }
        .btn-resurtir:hover { filter: brightness(1.1); }

        .modal-fondo { position: fixed; inset: 0; background: rgba(0,0,0,.6); display: none; align-items: center; justify-content: center; z-index: 50; padding: 16px; }
        .modal-fondo.abierto { display: flex; }
        .btn-recarga { margin-top: 6px; width: 100%; padding: 7px 10px; border-radius: 9px; cursor: pointer;
            background: var(--ambar-wash); color: var(--ambar); border: 1px solid var(--ambar); font-weight: 600; font-size: 12.5px; }
        .btn-recarga:hover { filter: brightness(0.98); }
        .rc-resumen { font-size: 12.5px; border: 1px solid var(--linea); border-radius: 10px; padding: 10px 12px;
            margin-bottom: 14px; line-height: 1.5; }
        .rc-resumen b { font-weight: 700; }
        .rc-resumen .rc-om { color: var(--texto-suave); margin-top: 6px; display: block; }
        .rc-resumen .rc-nada { color: var(--texto-suave); }
        .modal { background: var(--bg-elevada); border: 1px solid var(--linea); border-radius: 14px; width: 100%; max-width: 440px; padding: 20px;
            max-height: calc(100vh - 32px); overflow-y: auto; }
        .modal h3 { margin: 0 0 4px; font-size: 16px; }
        .modal .sub { color: var(--texto-suave); font-size: 12.5px; margin-bottom: 14px; }
        .modal .campo { display: flex; flex-direction: column; gap: 5px; margin-bottom: 12px; }
        .modal .campo label { font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--texto-tenue); }
        .modal .campo input { border: 1px solid var(--linea); border-radius: 8px; background: var(--bg); color: var(--texto); padding: 9px 11px; font: inherit; font-size: 13px; }
        .modal .acciones { display: flex; gap: 8px; justify-content: flex-end; margin-top: 16px; }
        /* Solo el modal ancho crece hasta necesitar scroll; ahi los botones se
           quedan a la vista, que es justo donde se decide. Los otros modales
           no cambian. */
        .modal.ancho .acciones { position: sticky; bottom: -20px; background: var(--bg-elevada); padding: 12px 0 0; }
        .modal .acciones button { font-family: inherit; font-weight: 700; font-size: 13px; padding: 9px 16px; border-radius: 8px; cursor: pointer; }
        .modal .acciones .cancelar { border: 1px solid var(--linea); background: var(--bg); color: var(--texto-suave); }
        .modal .acciones .confirmar { border: none; background: var(--petroleo); color: #06201F; }
        .modal .acciones button:disabled { opacity: .5; cursor: not-allowed; }
        .modal-mensaje { font-size: 12px; min-height: 16px; }
        .modal-mensaje.error { color: var(--critico); }
        .modal-mensaje.ok { color: var(--petroleo); }
    </style>
</head>
<body class="tema-oscuro">
<div class="app">
    <aside class="sidebar">
        <div class="marca"><img class="marca-logo" src="assets/img/logo.png" alt="MDM"></div>
        <?php require __DIR__ . '/partials/menu.php'; ?>
    </aside>

    <main class="principal">
        <div class="encabezado-pagina">
            <h1>Abasto por máquina</h1>
            <p>Reglas del Excel de abasto aplicadas a cada máquina: &ge; 80% OPTIMO, &le; 70% BAJO, &le; 60% ALERTA TOTAL, el resto BUENO. Las máquinas se ordenan por ponderación (suma del peso de los medicamentos en BAJO o ALERTA TOTAL).</p>
        </div>

        <div class="toolbar-card">
            <div class="barra">
                <label for="select-region">Región <span class="opcional">(opcional)</span></label>
                <select id="select-region"><option value="">Cargando…</option></select>
                <span class="contador" id="contador"></span>
            </div>
        </div>

        <div class="panel-dos-columnas">
            <div class="card card-scroll">
                <div id="lista-maquinas" class="cargando">Cargando…</div>
            </div>
            <div class="card">
                <div class="detalle-cabecera" id="detalle-cabecera" style="display:none;">
                    <div>
                        <h2 id="detalle-titulo"></h2>
                        <div class="sub" id="detalle-sub"></div>
                    </div>
                    <div class="toggle-vista">
                        <button type="button" data-vista="lista" class="activo">Lista</button>
                        <button type="button" data-vista="grafica">Gráfica</button>
                        <button type="button" data-vista="claves">Clave de salud</button>
                        <button type="button" data-vista="planograma">Planograma</button>
                    </div>
                </div>
                <div id="detalle" class="vacio">Selecciona una máquina para ver sus medicamentos.</div>
            </div>
        </div>
    </main>
</div>

<div class="modal-fondo" id="modal-resurtir">
    <div class="modal">
        <h3 id="modal-titulo">Resurtir</h3>
        <div class="sub" id="modal-sub"></div>
        <div class="campo"><label for="m-cantidad">Cantidad nueva en el carril</label><input type="number" id="m-cantidad" min="0"></div>
        <div class="campo"><label for="m-lote">Número de lote</label><input type="text" id="m-lote" autocomplete="off"></div>
        <div class="campo"><label for="m-caducidad">Fecha de caducidad</label><input type="date" id="m-caducidad"></div>
        <div class="modal-mensaje" id="modal-mensaje"></div>
        <div class="acciones">
            <button type="button" class="cancelar" id="m-cancelar">Cancelar</button>
            <button type="button" class="confirmar" id="m-confirmar">Resurtir</button>
        </div>
    </div>
</div>

<div class="modal-fondo" id="modal-clave">
    <div class="modal">
        <h3 id="mc-titulo">Resurtir medicamento completo</h3>
        <div class="sub" id="mc-sub"></div>
        <div class="campo"><label for="mc-lote">Número de lote</label><input type="text" id="mc-lote" autocomplete="off"></div>
        <div class="campo"><label for="mc-caducidad">Fecha de caducidad</label><input type="date" id="mc-caducidad"></div>
        <div class="modal-mensaje" id="mc-mensaje"></div>
        <div class="acciones">
            <button type="button" class="cancelar" id="mc-cancelar">Cancelar</button>
            <button type="button" class="confirmar" id="mc-confirmar">Resurtir todo</button>
        </div>
    </div>
</div>

<!-- Confirmacion de lo que el editor de planograma aplico. No tiene
     "Cancelar": los cambios ya estan hechos, y ofrecer cancelar aqui
     insinuaria que se pueden deshacer desde esta ventana. -->
<div class="modal-fondo" id="modal-planograma">
    <div class="modal ancho">
        <h3 id="plr-titulo">Planograma actualizado</h3>
        <div id="plr-cuerpo"></div>
        <div class="acciones">
            <button type="button" class="confirmar" id="plr-cerrar">Volver al abasto</button>
        </div>
    </div>
</div>

<div class="modal-fondo" id="modal-abastecer">
    <div class="modal ancho">
        <h3 id="ab-titulo">Abastecer</h3>
        <div class="sub"><b>Completo</b>: un asistente te pide los lotes y caducidades por clave de salud y reparte las piezas del carril más vacío al menos vacío. <b>Parcial</b>: marcas carriles y en cada uno repartes las piezas en uno o más lotes (por ejemplo 6 del lote 8 y 4 del lote 5). <b>Desde Excel</b>: subes la plantilla de carga de stock y antes de confirmar ves, renglón por renglón, cuánto cabe en cada carril y cuánto va a sobrar — no hace falta vaciar la máquina. Los carriles se identifican como <b>M-</b> (maestra) y <b>E-</b> (esclava).</div>
        <div class="ab-barra">
            <div class="ab-modos">
                <button type="button" data-modo="completo">Completo</button>
                <button type="button" data-modo="parcial" class="activo">Parcial</button>
                <button type="button" data-modo="excel">Desde Excel</button>
            </div>
            <div class="campo"><label for="ab-lote-gen">Lote general (opcional)</label><input type="text" id="ab-lote-gen" autocomplete="off" placeholder="Se usa si una línea no trae lote"></div>
            <div class="campo"><label for="ab-cad-gen">Caducidad general (opcional)</label><input type="date" id="ab-cad-gen"></div>
            <div class="campo"><label for="ab-buscar">Buscar carril / medicamento (parcial)</label><input type="text" id="ab-buscar" autocomplete="off" placeholder="Carril, nombre o clave"></div>
        </div>
        <div id="ab-parcial">
            <div class="ab-resumen" id="ab-resumen"></div>
            <div class="ab-lista" id="ab-lista"></div>
        </div>
        <div id="ab-stepper" hidden>
            <div id="ab-paso-cab"></div>
            <div class="ab-paso-cuerpo" id="ab-paso-cuerpo"></div>
            <div class="ab-paso-nav">
                <button type="button" class="cancelar" id="ab-ant">‹ Anterior</button>
                <button type="button" class="confirmar" id="ab-sig">Siguiente ›</button>
            </div>
        </div>
        <div id="ab-excel" hidden>
            <div class="ab-excel-caja">
                <div class="ab-excel-pedir">
                    <label class="ab-excel-boton" for="ab-archivo">Elegir archivo…</label>
                    <input type="file" id="ab-archivo" accept=".xlsx,.xls" hidden>
                    <span id="ab-archivo-nombre">Ningún archivo elegido</span>
                    <a href="api/plantilla_stock.php" class="ab-excel-plantilla">Descargar plantilla vacía</a>
                </div>
                <p class="ab-excel-ayuda">La columna <b>Stock</b> son las piezas que llegan a la máquina, no el nivel
                    al que debe quedar el carril: se suman a lo que ya hay. De cada renglón se carga lo que quepa;
                    lo que no entre se te dice aquí para que regrese en la caja.</p>
            </div>
            <div class="ab-sin-sucursal" id="ab-sin-sucursal" hidden></div>
            <div id="ab-cambios" hidden></div>
            <div class="ab-repetidos" id="ab-repetidos" hidden></div>
            <div class="ab-excel-resumen" id="ab-excel-resumen" hidden></div>
            <div class="ab-excel-tabla" id="ab-excel-tabla"></div>
        </div>
        <div class="ab-folios" id="ab-folios" hidden></div>
        <div class="ab-faltantes" id="ab-faltantes" hidden></div>
        <div class="modal-mensaje" id="ab-mensaje" style="margin-top:10px;"></div>
        <div class="acciones">
            <span class="ab-impedimento" id="ab-impedimento" hidden></span>
            <button type="button" class="cancelar" id="ab-cancelar">Cancelar</button>
            <button type="button" class="confirmar" id="ab-confirmar">Abastecer</button>
        </div>
    </div>
</div>

<div class="modal-fondo" id="modal-recarga">
    <div class="modal">
        <h3 id="rc-titulo">Recargar maestro y esclavo</h3>
        <div class="sub">Sube cada carril de la maestra y sus esclavas a su cupo reusando <b>su mismo medicamento, lote y caducidad</b>. No usa planimetría ni la existencia de la sucursal: es una recarga de emergencia. Requiere usuario y contraseña de administrador.</div>
        <div class="rc-resumen" id="rc-resumen">Calculando…</div>
        <div class="campo"><label for="rc-email">Usuario (correo de administrador)</label><input type="email" id="rc-email" autocomplete="off" autocapitalize="off" spellcheck="false"></div>
        <div class="campo"><label for="rc-pass">Contraseña</label><input type="password" id="rc-pass" autocomplete="off"></div>
        <div class="modal-mensaje" id="rc-mensaje"></div>
        <div class="acciones">
            <button type="button" class="cancelar" id="rc-cancelar">Cancelar</button>
            <button type="button" class="confirmar" id="rc-confirmar" disabled>Recargar</button>
        </div>
    </div>
</div>

<script src="assets/js/comun.js?v=20260912-1"></script>
<script>
    const fmtPct = n => (n === null || n === undefined) ? '—' : `${Number(n).toFixed(1)}%`;
    const claseEstatus = e => ({ 'OPTIMO': 'badge-optimo', 'BUENO': 'badge-bueno', 'BAJO': 'badge-bajo', 'ALERTA TOTAL': 'badge-alerta' }[e] || 'badge-bueno');

    let regionActual = null;
    let maquinaActual = null;   // { id_maquina, numero_serie, ... }
    let carrilEnModal = null;
    let detalleActual = null;   // respuesta de ?accion=detalle de la máquina abierta
    let vistaActual = 'lista';  // 'lista' | 'grafica' | 'claves' | 'planograma'

    // ----- Editor de planograma por arrastre -----
    // Se guardan los ARRASTRES, no el resultado. El servidor relee el estado
    // y los deriva con el mismo codigo en la vista previa y al aplicar, asi
    // que lo que se ve es lo que se va a hacer; si la maquina cambio entre
    // medias, se nota.
    let plMovimientos = [];
    let plCatalogo = [];
    let plPrevia = null;
    let plCabina = 'maestra';
    let plFiltro = '';
    // El codigo que se esta senalando en el listado: sus carriles laten en
    // azul mientras dure. Latir siempre seria un mar de circulos azules.
    let plSugerido = null;
    let plTemporizador = null;
    let cabinaActual = 'maestra';  // pestaña activa de la vista Gráfica: 'maestra' | 'esclava'
    // Vista de la tabla de medicamentos: 'bajo' (al umbral o por debajo) o 'todos'.
    // Arranca en 'bajo' porque una maquina trae ~54 renglones y lo accionable son 9.
    //
    // El corte es <= y no <: en los datos reales abundan los carriles 1/2, que dan
    // 50.0% exacto y estan en ALERTA TOTAL. Con el corte estricto la vista por
    // defecto escondia justo las alertas que se quieren ver.
    let filtroMedicamentos = 'bajo';
    const UMBRAL_BAJO = 50;

    function nombreRegion(r) { return r === null ? 'Sin región' : r; }

    async function cargarRegiones() {
        const sel = document.getElementById('select-region');
        try {
            const json = await obtenerJSON('api/abasto_maquinas.php?accion=regiones');
            const regiones = json.data || [];
            sel.innerHTML = '<option value="">Todas las regiones</option>' + regiones.map(r =>
                `<option value="${escapeHtml(r.region ?? '__sin_region__')}">${escapeHtml(nombreRegion(r.region))} (${r.total_maquinas} máquina${r.total_maquinas === 1 ? '' : 's'}${r.total_alertas_totales > 0 ? `, ${r.total_alertas_totales} en alerta total` : ''})</option>`
            ).join('');
        } catch (e) {
            console.error('abasto_maquinas regiones:', e);
            sel.innerHTML = `<option value="">No se pudieron cargar las regiones (${escapeHtml(e.message || 'error')})</option>`;
        }
    }

    function itemMaquina(m) {
        const clasePond = m.ponderacion >= 20 ? 'alta' : (m.ponderacion > 0 ? 'media' : 'nula');
        const sel = maquinaActual && maquinaActual.id_maquina === m.id_maquina ? ' seleccionada' : '';
        return `<div class="item-maquina${sel}" data-id="${m.id_maquina}">
            <div class="fila">
                <div>
                    <div class="nombre">${escapeHtml(m.nombre_maquina || m.numero_serie)}</div>
                    <div class="ubicacion">${escapeHtml(m.nombre_ubicacion || m.numero_serie)}</div>
                </div>
                <div class="pond ${clasePond}" title="Ponderación en riesgo">${Number(m.ponderacion).toFixed(1)}%</div>
            </div>
            <div class="metricas">
                <span>Abasto ${fmtPct(m.porcentaje_abasto)}</span>
                <span>${m.alertas_totales} alerta${m.alertas_totales === 1 ? '' : 's'} total${m.alertas_totales === 1 ? '' : 'es'}</span>
                <span>${m.total_medicamentos} medicamento${m.total_medicamentos === 1 ? '' : 's'}</span>
            </div>
            <button type="button" class="btn-abastecer" data-id="${m.id_maquina}">Abastecer completo/parcial</button>
            <button type="button" class="btn-recarga" data-id="${m.id_maquina}" title="Recarga de emergencia: sube la maestra y sus esclavas a su cupo con su propio lote, sin tocar la sucursal">Recargar maestro y esclavo</button>
        </div>`;
    }

    async function cargarMaquinas() {
        const cont = document.getElementById('lista-maquinas');
        cont.className = 'cargando';
        cont.textContent = 'Cargando…';
        try {
            const url = regionActual === null
                ? 'api/abasto_maquinas.php?accion=maquinas'
                : `api/abasto_maquinas.php?accion=maquinas&region=${encodeURIComponent(regionActual)}`;
            const json = await obtenerJSON(url);
            const lista = json.data || [];
            document.getElementById('contador').textContent = `${lista.length} máquina(s)`;
            if (lista.length === 0) {
                cont.className = 'vacio';
                cont.textContent = regionActual === null
                    ? 'No hay máquinas registradas.'
                    : 'No hay máquinas en esta región.';
                return;
            }
            cont.className = 'lista-maquinas';
            cont.innerHTML = lista.map(itemMaquina).join('');
            cont.querySelectorAll('.btn-abastecer').forEach(btn => {
                btn.addEventListener('click', ev => {
                    ev.stopPropagation();   // no cambia la máquina seleccionada, solo abre la modal
                    abrirAbastecer(lista.find(m => String(m.id_maquina) === btn.dataset.id));
                });
            });
            cont.querySelectorAll('.btn-recarga').forEach(btn => {
                btn.addEventListener('click', ev => {
                    ev.stopPropagation();
                    abrirRecarga(lista.find(m => String(m.id_maquina) === btn.dataset.id));
                });
            });
            cont.querySelectorAll('.item-maquina').forEach(el => {
                el.addEventListener('click', () => {
                    maquinaActual = lista.find(m => String(m.id_maquina) === el.dataset.id);
                    cont.querySelectorAll('.item-maquina').forEach(x => x.classList.toggle('seleccionada', x === el));
                    cargarDetalle();
                });
            });
        } catch (e) {
            cont.className = 'vacio';
            cont.textContent = e.message || 'No se pudo cargar el listado.';
        }
    }

    async function cargarDetalle() {
        const cont = document.getElementById('detalle');
        const cab = document.getElementById('detalle-cabecera');
        if (!maquinaActual) { return; }
        cont.className = 'cargando';
        cont.textContent = 'Cargando…';
        try {
            const json = await obtenerJSON(`api/abasto_maquinas.php?accion=detalle&id_maquina=${maquinaActual.id_maquina}`);
            const m = json.data;
            cab.style.display = '';
            document.getElementById('detalle-titulo').textContent = m.nombre_maquina || m.numero_serie;
            document.getElementById('detalle-sub').textContent =
                `${m.nombre_ubicacion || ''} · Abasto ${fmtPct(m.porcentaje_abasto)} · Ponderación en riesgo ${Number(m.ponderacion).toFixed(1)}%`;

            // UN BORRADOR DE PLANOGRAMA ES DE SU MAQUINA. Al cambiar de
            // maquina se descarta: las llaves de carril de la anterior no
            // significan nada en esta, y el servidor las rechazaria una por
            // una sin que se entienda por que.
            if (!detalleActual || detalleActual.id_maquina !== m.id_maquina) {
                plMovimientos = [];
                plPrevia = null;
                plCatalogo = [];
                plFiltro = '';
                plCabina = 'maestra';
            }

            detalleActual = m;
            filtroMedicamentos = 'bajo';
            renderDetalle();
        } catch (e) {
            cont.className = 'vacio';
            cont.textContent = e.message || 'No se pudo cargar el detalle.';
        }
    }

    const etiquetaCarril = c => (c.cabina === 'esclava' ? 'E-' : 'M-') + c.numero_carril;
    const claveCarril = c => `${c.cabina}-${c.numero_carril}`;

    function renderDetalle() {
        const cont = document.getElementById('detalle');
        const m = detalleActual;
        document.querySelectorAll('.toggle-vista button').forEach(b => b.classList.toggle('activo', b.dataset.vista === vistaActual));

        if (!m.carriles.length) {
            cont.className = 'vacio';
            cont.textContent = 'Esta máquina no tiene medicamentos cargados en sus carriles.';
            return;
        }
        if (vistaActual === 'grafica') { renderMapa(cont, m); return; }
        if (vistaActual === 'claves') { renderClaves(cont, m); return; }
        if (vistaActual === 'planograma') { renderPlanograma(cont, m); return; }

        cont.className = '';

        // Se conserva el indice original: data-idx apunta a m.carriles, no a la lista filtrada.
        const conIndice = m.carriles.map((c, i) => ({ c, i }));
        const bajos = conIndice.filter(x => Number(x.c.porcentaje) <= UMBRAL_BAJO);
        const soloBajos = filtroMedicamentos === 'bajo';
        const mostrados = soloBajos ? bajos : conIndice;
        const hayEsclava = conIndice.some(x => x.c.cabina === 'esclava');

        const fila = ({ c, i }) => `<tr>
                <td class="mono">${etiquetaCarril(c)}${c.cabina === 'esclava' ? '<span class="tag-esclava">esclava</span>' : ''}</td>
                <td class="mono">${escapeHtml(c.clave || '—')}</td>
                <td class="mono">${escapeHtml(c.codigo_barras || '—')}</td>
                <td>${escapeHtml(c.nombre || 'Sin nombre')}</td>
                <td class="mono">${c.stock} / ${c.capacidad}</td>
                <td class="mono">${fmtPct(c.porcentaje)}</td>
                <td><span class="badge ${claseEstatus(c.estatus)}">${escapeHtml(c.estatus)}</span></td>
                <td><button type="button" class="btn-resurtir" data-idx="${i}">Resurtir</button></td>
            </tr>`;

        const separador = (texto, n) =>
            `<tr class="fila-cabina"><td colspan="8">${escapeHtml(texto)} <span class="n">${n}</span></td></tr>`;

        // Con "Todos" y una esclava de por medio, la lista plana mezcla dos maquinas y
        // obliga a leer el prefijo de cada carril. Se parte por cabina.
        let cuerpo;
        if (!soloBajos && hayEsclava) {
            const maestra = mostrados.filter(x => x.c.cabina !== 'esclava');
            const esclava = mostrados.filter(x => x.c.cabina === 'esclava');
            cuerpo = separador('Cabina maestra', maestra.length) + maestra.map(fila).join('')
                   + separador('Cabina esclava', esclava.length) + esclava.map(fila).join('');
        } else {
            cuerpo = mostrados.map(fila).join('');
        }

        const pastilla = `<div class="barra-medicamentos">
            <button type="button" id="pastilla-filtro" class="pastilla ${soloBajos ? 'activa' : ''}"
                    aria-pressed="${soloBajos}"
                    title="${soloBajos ? 'Ver todos los medicamentos' : 'Ver solo los que están al ' + UMBRAL_BAJO + '% de abasto o por debajo'}">
                <span class="punto"></span>${soloBajos ? 'Medicamento bajo' : 'Todos'}
            </button>
            <span class="nota">${soloBajos
                ? `${bajos.length} de ${conIndice.length} al ${UMBRAL_BAJO}% de abasto o por debajo`
                : `${conIndice.length} medicamento${conIndice.length === 1 ? '' : 's'}${hayEsclava ? ', en dos cabinas' : ''}`}</span>
        </div>`;

        if (mostrados.length === 0) {
            cont.innerHTML = pastilla
                + `<div class="vacio">Ninguno al ${UMBRAL_BAJO}% de abasto o por debajo. Cambia a "Todos" para ver los ${conIndice.length}.</div>`;
        } else {
            cont.innerHTML = pastilla + `<div class="tabla-scroll"><table class="tabla">
            <thead><tr><th>Carril</th><th>Clave</th><th>Código</th><th>Medicamento</th><th>En carril</th><th>% abasto</th><th>Estatus</th><th></th></tr></thead>
            <tbody>${cuerpo}</tbody></table></div>`;
        }

        cont.querySelector('#pastilla-filtro').addEventListener('click', () => {
            filtroMedicamentos = soloBajos ? 'todos' : 'bajo';
            renderDetalle();
        });
        cont.querySelectorAll('.btn-resurtir').forEach(btn => {
            btn.addEventListener('click', () => abrirModal(m.carriles[Number(btn.dataset.idx)]));
        });
    }

    // Una cuadrícula por cabina: fila = floor(carril/10), columna = carril % 10 (1..9).
    // Los carriles múltiplo de 10 no cuentan en el abasto. Los huecos (sin producto)
    // salen punteados. La esclava (si existe) usa la misma numeración que la maestra.
    function htmlCuadricula(carriles, filas) {
        const porNumero = {};
        carriles.forEach(c => { porNumero[c.numero_carril] = c; });
        const claseCirculo = { 'OPTIMO': 'optimo', 'BUENO': 'bueno', 'BAJO': 'bajo', 'ALERTA TOTAL': 'alerta' };
        let html = '';
        for (let f = filas.min; f <= filas.max; f++) {
            html += `<div class="mapa-fila"><div class="etq">F${f + 1}</div>`;
            for (let col = 1; col <= 9; col++) {
                const n = f * 10 + col;
                const c = porNumero[n];
                if (!c) {
                    html += `<button type="button" class="carril-circulo vacio-slot" disabled title="Carril ${n}: sin producto">${n}</button>`;
                } else {
                    html += `<button type="button" class="carril-circulo ${claseCirculo[c.estatus] || 'bueno'}" data-key="${claveCarril(c)}" title="${escapeHtml(c.nombre)} · ${c.stock}/${c.capacidad} · ${escapeHtml(c.estatus)}">${n}</button>`;
                }
            }
            html += '</div>';
        }
        return html;
    }

    function renderMapa(cont, m) {
        const maestra = m.carriles.filter(c => c.cabina !== 'esclava');
        const esclava = m.carriles.filter(c => c.cabina === 'esclava');
        // Mismo rango de filas en ambas cabinas para que se vean iguales.
        const filas = { min: Infinity, max: -Infinity };
        m.carriles.forEach(c => {
            const f = Math.floor(c.numero_carril / 10);
            filas.min = Math.min(filas.min, f);
            filas.max = Math.max(filas.max, f);
        });

        let html = `<div class="mapa-leyenda">
            <span><i style="background:var(--critico)"></i>ALERTA TOTAL</span>
            <span><i style="background:var(--ambar)"></i>BAJO</span>
            <span><i style="background:#6CB4EE"></i>BUENO</span>
            <span><i style="background:var(--petroleo)"></i>OPTIMO</span>
            <span><i style="border:2px dashed var(--linea)"></i>Sin producto</span>
        </div>`;
        const hayEsclava = !!m.id_esclava;
        if (!hayEsclava) { cabinaActual = 'maestra'; }
        // Pestañas Maestra / Esclava (solo si la máquina tiene esclava).
        if (hayEsclava) {
            html += `<div class="tabs-cabina">
                <button type="button" data-cabina="maestra">Maestra <span class="n">${maestra.length}</span></button>
                <button type="button" data-cabina="esclava">Esclava <span class="n">${esclava.length}</span></button>
            </div>`;
        }
        html += '<div class="mapa-contenido" id="mapa-contenido"></div>';
        cont.className = 'mapa-maquina';
        cont.innerHTML = html;

        const contenido = cont.querySelector('#mapa-contenido');
        const porClave = {};
        m.carriles.forEach(c => { porClave[claveCarril(c)] = c; });

        function pintarCabina() {
            if (cabinaActual === 'esclava') {
                contenido.innerHTML = esclava.length
                    ? htmlCuadricula(esclava, filas)
                    : '<div class="mapa-nota">La esclava no tiene medicamentos asignados.</div>';
            } else {
                contenido.innerHTML = htmlCuadricula(maestra, filas);
            }
            cont.querySelectorAll('.tabs-cabina button').forEach(b => b.classList.toggle('activo', b.dataset.cabina === cabinaActual));
            contenido.querySelectorAll('.carril-circulo[data-key]').forEach(btn => {
                btn.addEventListener('click', () => abrirModal(porClave[btn.dataset.key]));
            });
        }
        pintarCabina();

        // Cambio de cabina con fade out / fade in.
        cont.querySelectorAll('.tabs-cabina button').forEach(b => b.addEventListener('click', () => {
            if (b.dataset.cabina === cabinaActual) { return; }
            contenido.classList.add('fuera');
            setTimeout(() => {
                cabinaActual = b.dataset.cabina;
                pintarCabina();
                contenido.classList.remove('fuera');
            }, 180);
        }));
    }


    // =================================================================
    // EDITOR DE PLANOGRAMA POR ARRASTRE
    //
    // Izquierda: lo que la sucursal tiene. Derecha: los carriles de la
    // maquina. Se arrastra un medicamento a un carril, o un carril sobre
    // otro.
    //
    // Las reglas viven en el SERVIDOR (App\Vending\PlanogramaEditor), no
    // aqui: esta pantalla manda los arrastres y pinta lo que el servidor
    // dice que pasaria. Duplicar las reglas en el navegador seria tener dos
    // versiones de la verdad, y la que manda es la del servidor porque es la
    // que se aplica.
    // =================================================================

    // La llave con la que el servidor identifica un carril. NO es
    // claveCarril(), que usa el nombre de la cabina: el servidor trabaja con
    // id_maquina, que distingue cabinas aunque el numero de carril se repita.
    const llaveServidor = c => `${c.id_maquina}:${c.numero_carril}`;

    function renderPlanograma(cont, m) {
        cont.className = '';
        const hayEsclava = !!m.id_esclava;
        if (!hayEsclava) { plCabina = 'maestra'; }

        cont.innerHTML = `
            <div class="pl-ayuda">
                Arrastra un medicamento de la sucursal a un carril: se asigna <b>y se carga</b> con
                lo máximo que quepa. Un carril sobre otro los intercambia. Nada se aplica hasta que
                confirmes.
            </div>
            <div class="pl-editor">
                <aside class="pl-sucursal">
                    <h4>En la sucursal</h4>
                    <div class="pl-buscador">
                        <input type="search" id="pl-buscar" placeholder="Buscar medicamento o código…" value="${escapeHtml(plFiltro)}">
                    </div>
                    <div class="pl-lista" id="pl-lista"><div class="pl-vacia">Cargando…</div></div>
                </aside>
                <div class="pl-tablero">
                    ${hayEsclava ? `<div class="tabs-cabina" id="pl-tabs">
                        <button type="button" data-cabina="maestra">Maestra</button>
                        <button type="button" data-cabina="esclava">Esclava</button>
                    </div>` : ''}
                    <div class="pl-rejilla" id="pl-rejilla"></div>
                    <div class="pl-previa" id="pl-previa" hidden></div>
                    <div class="pl-acciones">
                        <button type="button" class="cancelar" id="pl-deshacer" disabled>Deshacer</button>
                        <button type="button" class="cancelar" id="pl-descartar" disabled>Descartar todo</button>
                        <button type="button" class="confirmar" id="pl-confirmar" disabled>Confirmar cambios</button>
                    </div>
                </div>
            </div>`;

        pintarRejillaPlanograma(m);
        cargarCatalogoSucursal(m);

        document.getElementById('pl-buscar').addEventListener('input', e => {
            plFiltro = e.target.value;
            pintarListaSucursal(m);
        });
        document.getElementById('pl-deshacer').addEventListener('click', () => {
            plMovimientos.pop();
            refrescarPlanograma(m);
        });
        document.getElementById('pl-descartar').addEventListener('click', () => {
            plMovimientos = [];
            refrescarPlanograma(m);
        });
        document.getElementById('pl-confirmar').addEventListener('click', () => aplicarPlanograma(m));

        const tabs = document.getElementById('pl-tabs');
        if (tabs) {
            tabs.querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
                plCabina = b.dataset.cabina;
                pintarRejillaPlanograma(m);
            }));
        }
    }

    async function cargarCatalogoSucursal(m) {
        const lista = document.getElementById('pl-lista');
        try {
            const res = await fetch(`api/sucursal_catalogo.php?id_maquina=${m.id_maquina}`, { headers: csrfHeader() });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudo leer el catálogo.'); }
            plCatalogo = json.data.medicamentos || [];
            if (json.data.id_sucursal === null) {
                lista.innerHTML = `<div class="pl-vacia">Esta máquina no tiene sucursal vinculada,
                    así que no hay de dónde tomar medicamentos ni a dónde devolverlos.</div>`;
                return;
            }
            pintarListaSucursal(m);
        } catch (e) {
            lista.innerHTML = `<div class="pl-vacia">${escapeHtml(e.message)}</div>`;
        }
    }

    // Donde esta cada medicamento en la maquina, contando ya los arrastres
    // pendientes: si acabo de poner ASA en M-5, ASA esta en M-5 aunque la
    // base de datos todavia no lo sepa, y el que salio de ahi ya no esta.
    function carrilesPorCodigo(m) {
        const cambia = new Map();
        for (const c of (plPrevia && plPrevia.carriles || [])) { cambia.set(c.llave, c.entra.codigo); }
        const mapa = new Map();
        for (const c of m.carriles) {
            const cod = cambia.has(llaveServidor(c)) ? cambia.get(llaveServidor(c)) : c.codigo_barras;
            if (!cod) { continue; }
            if (!mapa.has(cod)) { mapa.set(cod, []); }
            mapa.get(cod).push(c);
        }
        return mapa;
    }

    // Pinta de azul los carriles donde ya esta el medicamento senalado. Se
    // tocan las clases a mano en vez de repintar la rejilla: repintarla con
    // el raton encima cancelaria el propio arrastre.
    function marcarSugeridos(m) {
        const donde = plSugerido ? (carrilesPorCodigo(m).get(plSugerido) || []) : [];
        const llaves = new Set(donde.map(c => llaveServidor(c)));
        document.querySelectorAll('#pl-rejilla .pl-carril').forEach(el =>
            el.classList.toggle('sugerido', llaves.has(el.dataset.llave)));
    }

    function pintarListaSucursal(m) {
        const lista = document.getElementById('pl-lista');
        if (!lista) { return; }

        // Lo que acaba de volver de un carril se marca: esas piezas salieron
        // de la maquina en esta misma sesion de edicion, y verlo evita la
        // duda de si el cambio se registro.
        const devueltos = new Set((plPrevia && plPrevia.devueltos || []).map(d => d.codigo));

        // Lo que ya se coloco en un carril sale del listado: dejarlo invita a
        // arrastrarlo otra vez, y el segundo arrastre no anade nada.
        //
        // Solo lo que vino DE LA SUCURSAL (desde_carril null). Un intercambio
        // entre carriles tambien "coloca" un medicamento, pero ese ya estaba
        // dentro de la maquina: esconderlo del listado no vendria de ningun
        // arrastre del usuario y le quitaria la opcion de llevarlo a otro
        // carril.
        const colocados = new Set([
            ...(plPrevia && plPrevia.carriles || []).filter(c => !c.desde_carril).map(c => c.entra.codigo),
            // Una reposicion no cambia el planograma, pero el medicamento
            // tambien quedo colocado y con sus piezas comprometidas.
            ...(plPrevia && plPrevia.cargas || []).map(g => g.codigo),
        ]);
        const donde = carrilesPorCodigo(m);

        const q = plFiltro.trim().toLowerCase();
        const quedan = plCatalogo.filter(x => !colocados.has(x.codigo_barras));
        const vis = quedan.filter(x => !q
            || (x.nombre || '').toLowerCase().includes(q)
            || (x.codigo_barras || '').includes(q)
            || (x.clave || '').toLowerCase().includes(q));

        if (!vis.length) {
            lista.innerHTML = `<div class="pl-vacia">${!plCatalogo.length
                ? 'La sucursal no tiene existencia de ningún medicamento.'
                : (!quedan.length
                    ? 'Todo lo de la sucursal ya está colocado en un carril.'
                    : 'Ningún medicamento coincide con la búsqueda.')}</div>`;
            return;
        }

        lista.innerHTML = vis.map(x => {
            // Si el medicamento YA esta en la maquina, el sitio natural para
            // reponerlo es ese mismo carril: se dice cual, y al senalarlo el
            // carril late en azul.
            const ya = donde.get(x.codigo_barras) || [];
            return `
            <div class="pl-med${devueltos.has(x.codigo_barras) ? ' devuelto' : ''}${ya.length ? ' sugiere' : ''}"
                 draggable="true" data-codigo="${escapeHtml(x.codigo_barras)}">
                <b>${escapeHtml(x.nombre || '(sin nombre)')}</b>
                <div class="det">${escapeHtml(x.codigo_barras)}${x.clave ? ' · ' + escapeHtml(x.clave) : ''}</div>
                <div class="pz">${x.movibles
                    ? `<b>${x.movibles}</b> pieza(s) por mover`
                    : `<span class="sin-pz">Sin piezas por mover</span>: la sucursal tiene ${x.disponibles} y
                       el traspaso siempre le deja 1`} · cad. ${escapeHtml(x.caducidad || '—')}</div>
                ${x.id_producto ? '' : '<div class="alta">No está en el catálogo de la vending: se dará de alta al confirmar</div>'}
                ${ya.length ? `<div class="ya">Ya en ${ya.map(c => escapeHtml(etiquetaCarril(c))).join(' · ')}</div>` : ''}
            </div>`;
        }).join('');

        const senalar = (cod) => { plSugerido = cod; marcarSugeridos(m); };

        lista.querySelectorAll('.pl-med').forEach(el => {
            el.addEventListener('mouseenter', () => senalar(el.dataset.codigo));
            el.addEventListener('mouseleave', () => senalar(null));
            el.addEventListener('dragstart', ev => {
                el.classList.add('arrastrando');
                senalar(el.dataset.codigo);
                ev.dataTransfer.effectAllowed = 'copy';
                ev.dataTransfer.setData('text/plain', JSON.stringify({ tipo: 'sucursal', codigo: el.dataset.codigo }));
            });
            el.addEventListener('dragend', () => { el.classList.remove('arrastrando'); senalar(null); });
        });
    }

    function pintarRejillaPlanograma(m) {
        const rejilla = document.getElementById('pl-rejilla');
        if (!rejilla) { return; }

        const carriles = m.carriles.filter(c => (plCabina === 'esclava') === (c.cabina === 'esclava'));
        const porNumero = {};
        carriles.forEach(c => { porNumero[c.numero_carril] = c; });

        const filas = { min: Infinity, max: -Infinity };
        m.carriles.forEach(c => {
            const f = Math.floor(c.numero_carril / 10);
            filas.min = Math.min(filas.min, f);
            filas.max = Math.max(filas.max, f);
        });

        // Los carriles que cambiarian, segun la ultima vista previa.
        const cambiados = new Map();
        for (const c of (plPrevia && plPrevia.carriles || [])) { cambiados.set(c.llave, c); }

        const claseCirculo = { 'OPTIMO': 'optimo', 'BUENO': 'bueno', 'BAJO': 'bajo', 'ALERTA TOTAL': 'alerta' };
        let html = '';
        for (let f = filas.min; f <= filas.max; f++) {
            html += `<div class="mapa-fila"><div class="etq">F${f + 1}</div>`;
            for (let col = 1; col <= 9; col++) {
                const n = f * 10 + col;
                const c = porNumero[n];
                if (!c) {
                    // Sin carril dado de alta no hay donde asignar nada: se
                    // calibra antes. Dejarlo como destino solo produciria un
                    // rechazo despues de arrastrar.
                    html += `<button type="button" class="carril-circulo vacio-slot" disabled
                             title="Carril ${n}: no está dado de alta; se calibra antes de asignarle medicamento">${n}</button>`;
                    continue;
                }
                const llave = llaveServidor(c);
                const cb = cambiados.get(llave);
                const titulo = cb
                    ? `${cb.sale.nombre} → ${cb.entra.nombre}`
                    : `${c.nombre} · ${c.stock}/${c.capacidad}`;
                html += `<button type="button" draggable="true"
                         class="carril-circulo pl-carril ${claseCirculo[c.estatus] || 'bueno'}${cb ? ' cambiado' : ''}"
                         data-llave="${escapeHtml(llave)}" title="${escapeHtml(titulo)}">${n}</button>`;
            }
            html += '</div>';
        }
        rejilla.innerHTML = html;
        marcarSugeridos(m);

        if (document.getElementById('pl-tabs')) {
            document.querySelectorAll('#pl-tabs button').forEach(b =>
                b.classList.toggle('activo', b.dataset.cabina === plCabina));
        }

        rejilla.querySelectorAll('.pl-carril').forEach(el => {
            el.addEventListener('dragstart', ev => {
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', JSON.stringify({ tipo: 'carril', desde: el.dataset.llave }));
            });
            el.addEventListener('dragover', ev => {
                ev.preventDefault();
                el.classList.add('sobre');
            });
            el.addEventListener('dragleave', () => el.classList.remove('sobre'));
            el.addEventListener('drop', ev => {
                ev.preventDefault();
                el.classList.remove('sobre');
                let carga;
                try { carga = JSON.parse(ev.dataTransfer.getData('text/plain') || '{}'); } catch (_) { return; }
                if (carga.tipo === 'sucursal') {
                    plMovimientos.push({ tipo: 'sucursal', codigo: carga.codigo, carril: el.dataset.llave });
                } else if (carga.tipo === 'carril') {
                    plMovimientos.push({ tipo: 'carril', desde: carga.desde, hacia: el.dataset.llave });
                } else {
                    return;
                }
                refrescarPlanograma(m);
            });
        });
    }

    // La vista previa se pide al servidor con un respiro: arrastrar varias
    // cosas seguidas no tiene por que disparar una consulta por cada una.
    function refrescarPlanograma(m) {
        clearTimeout(plTemporizador);
        plTemporizador = setTimeout(() => pedirPreviaPlanograma(m), 300);
        const hay = plMovimientos.length > 0;
        const d = document.getElementById('pl-deshacer');
        const b = document.getElementById('pl-descartar');
        if (d) { d.disabled = !hay; }
        if (b) { b.disabled = !hay; }
    }

    async function pedirPreviaPlanograma(m) {
        const caja = document.getElementById('pl-previa');
        const btn = document.getElementById('pl-confirmar');
        if (!caja) { return; }

        if (!plMovimientos.length) {
            plPrevia = null;
            caja.hidden = true;
            if (btn) { btn.disabled = true; }
            pintarRejillaPlanograma(m);
            pintarListaSucursal(m);
            return;
        }

        try {
            const res = await fetch('api/planograma_editor_previa.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...csrfHeader() },
                body: JSON.stringify({ id_maquina: m.id_maquina, movimientos: plMovimientos }),
            });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudo calcular la vista previa.'); }
            plPrevia = json.data;
        } catch (e) {
            caja.hidden = false;
            caja.innerHTML = `<div class="pl-error">${escapeHtml(e.message)}</div>`;
            if (btn) { btn.disabled = true; }
            return;
        }

        pintarPreviaPlanograma();
        pintarRejillaPlanograma(m);
        pintarListaSucursal(m);
    }

    function pintarPreviaPlanograma() {
        const caja = document.getElementById('pl-previa');
        const btn = document.getElementById('pl-confirmar');
        const p = plPrevia;
        caja.hidden = false;

        const errores = (p.errores || []).map(e =>
            `<div class="pl-error">${escapeHtml(e.motivo)}</div>`).join('');
        const avisos = (p.avisos || []).map(a =>
            `<div class="pl-aviso">${escapeHtml(a)}</div>`).join('');

        // Lo que se surte. Va antes de la tabla de planograma porque una
        // reposicion no cambia ningun carril y aun asi hay algo que
        // confirmar: si solo mirara 'carriles', la pantalla diria que no
        // pasa nada mientras se mueven piezas de verdad.
        const totalCar = (p.cargas || []).reduce((s, g) => s + g.piezas, 0);
        const car = totalCar > 0
            ? `<div class="pl-carga"><b>${totalCar} pieza(s)</b> de
               <b>${p.cargas.length} carril(es)</b> salen de la sucursal y entran a la máquina:
               ${p.cargas.map(g => `${escapeHtml(g.nombre)} (${g.piezas} al carril ${g.numero_carril},
                 queda en ${g.stock_final}/${g.capacidad})`).join(', ')}.
               Los lotes los elige el traspaso por caducidad.</div>`
            : '';

        if (!p.carriles.length) {
            caja.innerHTML = `<h4>Vista previa</h4>${car}
                ${totalCar > 0 ? '' : '<div class="pl-vacia">Ningún carril cambiaría de medicamento.</div>'}
                ${errores}${avisos}`;
            if (btn) { btn.disabled = totalCar === 0 || (p.errores || []).length > 0 || p.sin_sucursal; }
            return;
        }

        const filas = p.carriles.map(c => `<tr>
                <td class="mono"><b>${c.numero_carril}</b></td>
                <td>${escapeHtml(c.sale.nombre || '—')}
                    <div class="det mono" style="font-size:11px;color:var(--texto-tenue)">${escapeHtml(c.sale.codigo)}</div></td>
                <td class="flecha">→</td>
                <td>${escapeHtml(c.entra.nombre || '—')}
                    <div class="det mono" style="font-size:11px;color:var(--texto-tenue)">${escapeHtml(c.entra.codigo)}</div></td>
                <td style="font-size:11.5px;">${c.desde_carril !== null
                    ? `Intercambio con el carril <b>${c.desde_carril}</b>, con sus <b>${c.piezas_viajan}</b> pieza(s)`
                    : (c.sale.piezas > 0
                        ? `Las <b>${c.sale.piezas}</b> pieza(s) de ${escapeHtml(c.sale.nombre)} vuelven a la sucursal`
                        : 'El carril estaba vacío')}${(() => {
                    const g = (p.cargas || []).find(x => x.llave === c.llave);
                    return g ? `<div class="entra">y entran <b>${g.piezas}</b> pieza(s) de la sucursal</div>` : '';
                })()}</td>
            </tr>`).join('');

        // La devolucion se enseña aparte y con su total: es lo unico que saca
        // piezas de la maquina, y quien confirma tiene que verlo como una
        // cifra, no deducirlo renglon por renglon.
        const totalDev = (p.devueltos || []).reduce((s, d) => s + d.piezas, 0);
        const dev = totalDev > 0
            ? `<div class="pl-aviso"><b>${totalDev} pieza(s)</b> de
               <b>${p.devueltos.length} medicamento(s)</b> vuelven a la sucursal:
               ${p.devueltos.map(d => `${escapeHtml(d.nombre)} (${d.piezas} del carril ${d.numero_carril})`).join(', ')}.</div>`
            : '';

        caja.innerHTML = `<h4>Vista previa — ${p.carriles.length} carril(es) cambian</h4>
            <table><thead><tr>
                <th>Carril</th><th>Sale</th><th></th><th>Entra</th><th>Qué pasa con las piezas</th>
            </tr></thead><tbody>${filas}</tbody></table>${car}${dev}${avisos}${errores}`;

        if (btn) { btn.disabled = (p.errores || []).length > 0 || p.sin_sucursal; }
    }

    async function aplicarPlanograma(m) {
        const btn = document.getElementById('pl-confirmar');
        const caja = document.getElementById('pl-previa');
        btn.disabled = true;
        const antes = btn.textContent;
        btn.textContent = 'Aplicando…';

        try {
            const res = await fetch('api/planograma_editor_aplicar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...csrfHeader() },
                body: JSON.stringify({ id_maquina: m.id_maquina, movimientos: plMovimientos }),
            });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudieron aplicar los cambios.'); }

            // Se limpia el borrador ANTES de volver: si quedara, al entrar de
            // nuevo al editor se verian como pendientes cambios ya aplicados.
            plMovimientos = [];
            plPrevia = null;
            abrirResumenPlanograma(json.data);
        } catch (e) {
            caja.hidden = false;
            caja.innerHTML = `<div class="pl-error">${escapeHtml(e.message)}</div>` + caja.innerHTML;
            btn.disabled = false;
            btn.textContent = antes;
        }
    }

    // La ventana que confirma lo hecho. Al cerrarla se vuelve a la vista de
    // siempre con los datos releidos: el planograma ya cambio, y seguir
    // ensenando el editor con el estado viejo seria mentir.
    function abrirResumenPlanograma(d) {
        document.getElementById('plr-titulo').textContent = 'Planograma actualizado';
        const folios = (d.folios || []).length
            ? `<table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:8px;">
                 <thead><tr><th style="text-align:left;padding:4px 6px;">Folio</th>
                 <th style="text-align:left;padding:4px 6px;">Medicamento</th>
                 <th style="text-align:left;padding:4px 6px;">Carril</th>
                 <th style="text-align:left;padding:4px 6px;">Piezas</th>
                 <th style="text-align:left;padding:4px 6px;">Sentido</th></tr></thead>
                 <tbody>${d.folios.map(f => `<tr>
                   <td class="mono" style="padding:4px 6px;">${f.folio}</td>
                   <td style="padding:4px 6px;">${escapeHtml(f.nombre)}</td>
                   <td class="mono" style="padding:4px 6px;">${f.numero_carril ?? '—'}</td>
                   <td class="mono" style="padding:4px 6px;">${f.cantidad}</td>
                   <td style="padding:4px 6px;">${f.entra ? 'sucursal → carril' : 'carril → sucursal'}</td>
                   </tr>`).join('')}</tbody></table>`
            : '';
        const altas = (d.altas || []).length
            ? `<div class="pl-aviso">Se dieron de alta en el catálogo de la vending:
               ${d.altas.map(a => escapeHtml(a.nombre)).join(', ')}.</div>`
            : '';

        document.getElementById('plr-cuerpo').innerHTML = `
            <p><b>${d.carriles}</b> carril(es) cambiaron de medicamento.
            ${d.piezas_movidas > 0 ? `<b>${d.piezas_movidas}</b> pieza(s) se movieron entre carriles.` : ''}
            ${d.piezas_devueltas > 0 ? `<b>${d.piezas_devueltas}</b> pieza(s) volvieron a la sucursal.` : ''}
            ${d.piezas_cargadas > 0 ? `<b>${d.piezas_cargadas}</b> pieza(s) entraron de la sucursal
              a <b>${d.cargas}</b> carril(es).` : ''}</p>
            <ul style="margin:8px 0 0;padding-left:18px;font-size:12.5px;line-height:1.55;">
                ${(d.detalle || []).map(x => `<li>${escapeHtml(x)}</li>`).join('')}
            </ul>${folios}${altas}`;
        document.getElementById('modal-planograma').classList.add('abierto');
    }

    async function cerrarResumenPlanograma() {
        document.getElementById('modal-planograma').classList.remove('abierto');
        vistaActual = 'lista';
        await cargarMaquinas();
        if (detalleActual) { await cargarDetalle(); }
    }

    // Un renglón por medicamento (clave de salud), sumando maestra y esclava.
    function renderClaves(cont, m) {
        const grupos = m.claves || [];
        cont.className = '';
        cont.innerHTML = `<div class="tabla-scroll"><table class="tabla">
            <thead><tr><th>Clave</th><th>Medicamento</th><th>Carriles</th><th>En máquina</th><th>% abasto</th><th>Estatus</th><th>Faltan</th><th>Lotes</th><th></th></tr></thead>
            <tbody>${grupos.map((g, i) => {
                const nM = g.carriles.filter(c => c.cabina !== 'esclava').length;
                const nE = g.carriles.length - nM;
                return `<tr>
                    <td class="mono">${escapeHtml(g.clave || '—')}</td>
                    <td>${escapeHtml(g.nombre || 'Sin nombre')}<div class="mono" style="color:var(--texto-tenue);font-size:11px;">${escapeHtml(g.codigo_barras || '')}</div></td>
                    <td class="mono">${g.carriles.length}${nE ? ` <span style="color:var(--texto-tenue)">(${nM}M + ${nE}E)</span>` : ''}</td>
                    <td class="mono">${g.stock} / ${g.capacidad}</td>
                    <td class="mono">${fmtPct(g.porcentaje)}</td>
                    <td><span class="badge ${claseEstatus(g.estatus)}">${escapeHtml(g.estatus)}</span></td>
                    <td class="mono">${g.faltan}</td>
                    <td style="font-size:11.5px;">${(g.lotes || []).length
                        ? g.lotes.map(l => `<div><span class="mono">${escapeHtml(l.numero_lote)}</span> ×${l.cantidad} <span style="color:var(--texto-tenue)">cad. ${escapeHtml(l.fecha_caducidad)}</span></div>`).join('')
                        : '<span style="color:var(--texto-tenue)">sin lote</span>'}</td>
                    <td><button type="button" class="btn-resurtir" data-idx="${i}" ${g.faltan > 0 ? '' : 'disabled style="opacity:.4;cursor:not-allowed"'}>Resurtir todo</button></td>
                </tr>`;
            }).join('')}</tbody></table></div>`;
        cont.querySelectorAll('.btn-resurtir:not([disabled])').forEach(btn => {
            btn.addEventListener('click', () => abrirModalClave(grupos[Number(btn.dataset.idx)]));
        });
    }

    function abrirModal(carril) {
        carrilEnModal = carril;
        document.getElementById('modal-titulo').textContent = `Resurtir carril ${etiquetaCarril(carril)}${carril.cabina === 'esclava' ? ' (esclava)' : ''}`;
        const faltan = Math.max(0, carril.capacidad - carril.stock);
        document.getElementById('modal-sub').innerHTML =
            `<b>${escapeHtml(carril.nombre)}</b><br>${escapeHtml(carril.codigo_barras || '')}<br>` +
            `En carril: <b>${carril.stock}</b> de ${carril.capacidad} · Faltan: <b>${faltan}</b> · ` +
            `<span class="badge ${claseEstatus(carril.estatus)}">${escapeHtml(carril.estatus)}</span><br>` +
            `Lotes en el carril: ${textoLotes(carril.lotes)}`;
        document.getElementById('m-cantidad').value = carril.capacidad;
        document.getElementById('m-lote').value = '';
        document.getElementById('m-caducidad').value = '';
        const msg = document.getElementById('modal-mensaje');
        msg.className = 'modal-mensaje';
        msg.textContent = '';
        document.getElementById('m-confirmar').disabled = false;
        document.getElementById('modal-resurtir').classList.add('abierto');
    }

    function cerrarModal() {
        document.getElementById('modal-resurtir').classList.remove('abierto');
        carrilEnModal = null;
    }

    async function postResurtir(payload) {
        const res = await fetch('api/resurtir_vendingm.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', ...csrfHeader() },
            body: JSON.stringify(payload),
        });
        return res.json();
    }

    async function confirmarResurtir() {
        const msg = document.getElementById('modal-mensaje');
        const btn = document.getElementById('m-confirmar');
        const cantidadNueva = parseInt(document.getElementById('m-cantidad').value, 10);
        const lote = document.getElementById('m-lote').value.trim();
        const caducidad = document.getElementById('m-caducidad').value;

        if (isNaN(cantidadNueva) || cantidadNueva < 0) {
            msg.className = 'modal-mensaje error';
            msg.textContent = 'Cantidad inválida.';
            return;
        }
        if (cantidadNueva === carrilEnModal.stock) {
            msg.className = 'modal-mensaje';
            msg.textContent = 'Sin cambios: la cantidad es la misma que hay en el carril.';
            return;
        }
        // Lote y caducidad solo se piden al subir stock (igual que Resurtir).
        if (cantidadNueva > carrilEnModal.stock && (!lote || !caducidad)) {
            msg.className = 'modal-mensaje error';
            msg.textContent = 'Para subir stock captura número de lote y fecha de caducidad.';
            return;
        }

        btn.disabled = true;
        msg.className = 'modal-mensaje';
        msg.textContent = 'Guardando…';
        try {
            const json = await postResurtir({
                id_maquina: carrilEnModal.id_maquina ?? maquinaActual.id_maquina,
                numero_carril: carrilEnModal.numero_carril,
                cantidad_actual: carrilEnModal.stock,
                cantidad_nueva: cantidadNueva,
                codigo_barras: carrilEnModal.codigo_barras,
                numero_lote: lote,
                fecha_caducidad: caducidad,
            });
            if (!json.ok) {
                msg.className = 'modal-mensaje error';
                msg.textContent = json.error || 'No se pudo guardar.';
                btn.disabled = false;
                return;
            }
            msg.className = 'modal-mensaje ok';
            msg.textContent = 'Carril actualizado.';
            setTimeout(async () => {
                cerrarModal();
                await cargarMaquinas();   // la ponderación de la máquina cambió
                await cargarDetalle();
            }, 700);
        } catch (e) {
            msg.className = 'modal-mensaje error';
            msg.textContent = 'No se pudo conectar con el servidor.';
            btn.disabled = false;
        }
    }

    // ---- Resurtir un medicamento completo (todos sus carriles, maestra y esclava) ----
    let grupoEnModal = null;

    function abrirModalClave(g) {
        grupoEnModal = g;
        const pendientes = g.carriles.filter(c => c.capacidad > c.stock);
        document.getElementById('mc-titulo').textContent = 'Resurtir medicamento completo';
        document.getElementById('mc-sub').innerHTML =
            `<b>${escapeHtml(g.nombre)}</b><br>Clave: ${escapeHtml(g.clave || '—')}<br>` +
            `En máquina: <b>${g.stock}</b> de ${g.capacidad} · Faltan: <b>${g.faltan}</b> pieza(s) en ` +
            `<b>${pendientes.length}</b> carril(es): ${pendientes.map(c => `${etiquetaCarril(c)} (+${c.capacidad - c.stock})`).join(', ')}<br>` +
            `Cada carril se llena hasta su capacidad con el mismo lote y caducidad.`;
        document.getElementById('mc-lote').value = '';
        document.getElementById('mc-caducidad').value = '';
        const msg = document.getElementById('mc-mensaje');
        msg.className = 'modal-mensaje';
        msg.textContent = '';
        document.getElementById('mc-confirmar').disabled = false;
        document.getElementById('modal-clave').classList.add('abierto');
    }

    function cerrarModalClave() {
        document.getElementById('modal-clave').classList.remove('abierto');
        grupoEnModal = null;
    }

    async function confirmarResurtirClave() {
        const msg = document.getElementById('mc-mensaje');
        const btn = document.getElementById('mc-confirmar');
        const lote = document.getElementById('mc-lote').value.trim();
        const caducidad = document.getElementById('mc-caducidad').value;
        if (!lote || !caducidad) {
            msg.className = 'modal-mensaje error';
            msg.textContent = 'Captura número de lote y fecha de caducidad.';
            return;
        }
        const pendientes = grupoEnModal.carriles.filter(c => c.capacidad > c.stock);
        btn.disabled = true;
        let hechos = 0;
        try {
            // Uno por uno: cada carril es su propio traspaso real. Si uno falla
            // (p. ej. sin existencia en la sucursal) se detiene y se informa
            // cuáles sí quedaron surtidos.
            for (const c of pendientes) {
                msg.className = 'modal-mensaje';
                msg.textContent = `Surtiendo carril ${etiquetaCarril(c)} (${hechos + 1} de ${pendientes.length})…`;
                const json = await postResurtir({
                    id_maquina: c.id_maquina,
                    numero_carril: c.numero_carril,
                    cantidad_actual: c.stock,
                    cantidad_nueva: c.capacidad,
                    codigo_barras: c.codigo_barras,
                    numero_lote: lote,
                    fecha_caducidad: caducidad,
                });
                if (!json.ok) {
                    msg.className = 'modal-mensaje error';
                    msg.textContent = `Carril ${etiquetaCarril(c)}: ${json.error || 'no se pudo guardar'}. ` +
                        `Surtidos antes del error: ${hechos} de ${pendientes.length}.`;
                    btn.disabled = false;
                    if (hechos > 0) { await cargarMaquinas(); await cargarDetalle(); }
                    return;
                }
                hechos++;
            }
            msg.className = 'modal-mensaje ok';
            msg.textContent = `Listo: ${hechos} carril(es) surtidos.`;
            setTimeout(async () => {
                cerrarModalClave();
                await cargarMaquinas();
                await cargarDetalle();
            }, 900);
        } catch (e) {
            msg.className = 'modal-mensaje error';
            msg.textContent = `No se pudo conectar con el servidor. Surtidos antes del error: ${hechos} de ${pendientes.length}.`;
            btn.disabled = false;
            if (hechos > 0) { await cargarMaquinas(); await cargarDetalle(); }
        }
    }

    // ---- Abastecer completo / parcial ----
    // PARCIAL: se marcan carriles a mano y en cada uno se reparten las piezas en
    // uno o más lotes (lote, caducidad, cantidad).
    // COMPLETO: un stepper pide lotes y caducidades por CLAVE DE SALUD (no por
    // carril). Las piezas de cada lote se asignan a los carriles del medicamento
    // del más vacío al menos vacío (menor % de abasto primero).
    // En ambos casos, por cada (carril, lote) se llama a api/resurtir_vendingm.php,
    // que crea su lote y su traspaso real, subiendo la cantidad acumulada del carril.
    let abastecerMaquina = null;   // detalle de la máquina abierta en la modal
    let modoAb = 'parcial';        // 'parcial' | 'completo'
    let pasosAb = [];              // pasos del stepper: grupos (claves) con faltante
    let datosPasosAb = [];         // líneas capturadas por paso: [{lote, cad, cant}]
    let pasoActualAb = 0;          // 0..pasosAb.length (el último es el resumen)

    const hoyISO = () => new Date().toISOString().slice(0, 10);

    function textoLotes(lotes) {
        if (!lotes || !lotes.length) { return 'sin lote registrado'; }
        return lotes.map(l => `${escapeHtml(l.numero_lote)} ×${l.cantidad} (cad. ${escapeHtml(l.fecha_caducidad)})`).join(' · ');
    }

    function lineaLoteHtml(cant, lote = '', cad = '') {
        return `<div class="ab-linea">
            <input type="text" class="ab-lote" placeholder="Lote" value="${escapeHtml(lote)}" autocomplete="off">
            <input type="date" class="ab-cad" value="${escapeHtml(cad)}" min="${hoyISO()}">
            <input type="number" class="ab-cant" min="1" step="1" value="${cant}" title="Piezas de este lote">
            <button type="button" class="ab-quitar" title="Quitar lote">×</button>
        </div>`;
    }

    const errorAb = texto => {
        const msg = document.getElementById('ab-mensaje');
        msg.className = 'modal-mensaje error';
        msg.textContent = texto;
    };
    const limpiarMensajeAb = () => {
        const msg = document.getElementById('ab-mensaje');
        msg.className = 'modal-mensaje';
        msg.textContent = '';
    };

    async function abrirAbastecer(maquina) {
        const modal = document.getElementById('modal-abastecer');
        const lista = document.getElementById('ab-lista');
        document.getElementById('ab-titulo').textContent = `Abastecer · ${maquina.nombre_maquina || maquina.numero_serie}`;
        limpiarMensajeAb();
        document.getElementById('ab-lote-gen').value = '';
        document.getElementById('ab-cad-gen').value = '';
        document.getElementById('ab-buscar').value = '';
        document.getElementById('ab-confirmar').disabled = false;
        document.getElementById('ab-folios').hidden = true;
        document.getElementById('ab-folios').innerHTML = '';
        lista.innerHTML = '<div class="cargando">Cargando carriles…</div>';
        document.getElementById('ab-stepper').hidden = true;
        limpiarExcel();
        modal.classList.add('abierto');
        try {
            const json = await obtenerJSON(`api/abasto_maquinas.php?accion=detalle&id_maquina=${maquina.id_maquina}`);
            abastecerMaquina = json.data;
            renderAbastecer();
            setModoAb('parcial');
        } catch (e) {
            lista.innerHTML = `<div class="vacio">${escapeHtml(e.message || 'No se pudo cargar la máquina.')}</div>`;
        }
    }

    // ----- Modo parcial: lista de carriles con editor de lotes -----
    function renderAbastecer() {
        const m = abastecerMaquina;
        const lista = document.getElementById('ab-lista');
        const conFalta = m.carriles.filter(c => c.capacidad > c.stock);
        const llenos = m.carriles.length - conFalta.length;
        document.getElementById('ab-resumen').textContent =
            `${conFalta.length} carril(es) con faltante` + (llenos ? ` · ${llenos} ya están llenos` : '');
        if (!conFalta.length) {
            lista.innerHTML = '<div class="vacio">Todos los carriles están llenos.</div>';
            return;
        }
        lista.innerHTML = conFalta.map(c => {
            const faltan = c.capacidad - c.stock;
            return `<div class="ab-fila" data-key="${claveCarril(c)}" data-faltan="${faltan}"
                        data-texto="${escapeHtml((etiquetaCarril(c) + ' ' + c.nombre + ' ' + (c.clave || '')).toLowerCase())}">
                <label class="ab-cab">
                    <input type="checkbox" class="ab-chk">
                    <span class="mono ab-num">${etiquetaCarril(c)}</span>
                    <span class="ab-med">${escapeHtml(c.nombre)}<small>${escapeHtml(c.clave || '')} · hoy ${c.stock}/${c.capacidad} · lotes: ${textoLotes(c.lotes)}</small></span>
                    <span class="badge ${claseEstatus(c.estatus)}">${escapeHtml(c.estatus)}</span>
                    <span class="mono ab-falta">faltan ${faltan}</span>
                </label>
                <div class="ab-editor" hidden>
                    <div class="ab-lineas"></div>
                    <div class="ab-pie">
                        <button type="button" class="ab-mas">+ Agregar lote</button>
                        <span class="ab-cuenta mono"></span>
                    </div>
                </div>
            </div>`;
        }).join('');
    }

    function sumaLineasDom(contenedor) {
        let t = 0;
        contenedor.querySelectorAll('.ab-cant').forEach(i => { t += parseInt(i.value, 10) || 0; });
        return t;
    }

    function pintarCuenta(el, asignado, objetivo) {
        el.textContent = `asignado ${asignado} de ${objetivo}`;
        el.style.color = asignado > objetivo ? 'var(--critico)' : (asignado === objetivo ? 'var(--petroleo)' : 'var(--texto-suave)');
    }

    function actualizarCuenta(fila) {
        pintarCuenta(fila.querySelector('.ab-cuenta'), sumaLineasDom(fila), parseInt(fila.dataset.faltan, 10));
    }

    function marcarFila(fila, marcada) {
        fila.querySelector('.ab-chk').checked = marcada;
        fila.querySelector('.ab-editor').hidden = !marcada;
        fila.classList.toggle('marcada', marcada);
        const lineas = fila.querySelector('.ab-lineas');
        if (marcada && !lineas.children.length) {
            lineas.insertAdjacentHTML('beforeend', lineaLoteHtml(parseInt(fila.dataset.faltan, 10)));
        }
        actualizarCuenta(fila);
    }

    document.getElementById('ab-lista').addEventListener('change', e => {
        const fila = e.target.closest('.ab-fila');
        if (fila && e.target.classList.contains('ab-chk')) { marcarFila(fila, e.target.checked); }
    });
    document.getElementById('ab-lista').addEventListener('input', e => {
        const fila = e.target.closest('.ab-fila');
        if (fila && e.target.classList.contains('ab-cant')) { actualizarCuenta(fila); }
    });
    document.getElementById('ab-lista').addEventListener('click', e => {
        const fila = e.target.closest('.ab-fila');
        if (!fila) { return; }
        if (e.target.classList.contains('ab-mas')) {
            const resta = Math.max(1, parseInt(fila.dataset.faltan, 10) - sumaLineasDom(fila));
            fila.querySelector('.ab-lineas').insertAdjacentHTML('beforeend', lineaLoteHtml(resta));
            actualizarCuenta(fila);
        } else if (e.target.classList.contains('ab-quitar')) {
            const lineas = fila.querySelector('.ab-lineas');
            e.target.closest('.ab-linea').remove();
            if (!lineas.children.length) { marcarFila(fila, false); } else { actualizarCuenta(fila); }
        }
    });
    document.getElementById('ab-buscar').addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#ab-lista .ab-fila').forEach(f => { f.hidden = q !== '' && !f.dataset.texto.includes(q); });
    });

    // ----- Cambio de modo -----
    function setModoAb(modo) {
        modoAb = modo;
        limpiarMensajeAb();
        document.querySelectorAll('.ab-modos button').forEach(b => b.classList.toggle('activo', b.dataset.modo === modo));
        document.getElementById('ab-parcial').hidden = modo !== 'parcial';
        document.getElementById('ab-stepper').hidden = modo !== 'completo';
        document.getElementById('ab-excel').hidden = modo !== 'excel';
        // El lote y la caducidad generales, y el buscador, son del modo
        // parcial: en Excel cada renglón trae los suyos.
        document.querySelectorAll('.ab-barra .campo').forEach(c => { c.hidden = modo === 'excel'; });
        document.querySelectorAll('#ab-lista .ab-fila').forEach(f => marcarFila(f, false));
        if (modo === 'completo') { iniciarStepper(); } else { actualizarBotonConfirmar(); }
    }

    function actualizarBotonConfirmar() {
        const btn = document.getElementById('ab-confirmar');
        // En completo solo se puede confirmar desde el resumen (último paso).
        // En Excel, solo cuando hay un archivo leído con algo que cargar.
        if (modoAb === 'excel') {
            // Mientras haya cambios de carril por confirmar no se carga nada:
            // cargar antes de mover las piezas dejaría stock del medicamento
            // viejo contado dentro del carril del nuevo.
            // El botón se queda a la vista SIEMPRE que haya un archivo leído, y
            // se apaga con el motivo escrito al lado. Esconderlo dejaba la
            // pantalla sin salida visible: se veía el análisis completo y abajo
            // sólo «Cancelar», sin pista de qué faltaba para poder surtir.
            const pendientes = excelCambios.some(c => c.tipo !== 'bloqueado');
            const hayQueCargar = !!(excelLineas && excelLineas.some(l => l.cargar > 0));
            btn.hidden = !excelLineas;

            let impedimento = '';
            if (excelSinSucursal.length) {
                // Sin sucursal vinculada no hay traspaso que registrar y el
                // servidor rechaza la primera llamada.
                impedimento = 'Vincula la sucursal de farmacia antes de surtir.';
            } else if (pendientes) {
                // Cargar antes de mover las piezas dejaría stock del
                // medicamento viejo contado dentro del carril del nuevo.
                impedimento = 'Confirma primero los cambios de carril de arriba.';
            } else if (!hayQueCargar) {
                impedimento = 'Ningún renglón del Excel se puede cargar.';
            }

            btn.disabled = impedimento !== '';
            btn.title = impedimento;
            const nota = document.getElementById('ab-impedimento');
            nota.textContent = impedimento;
            nota.hidden = impedimento === '';
            return;
        }
        // Los otros modos no apagan el botón, pero tienen que DESapagarlo: si
        // se viene de Excel con un impedimento, quedaría muerto aquí.
        btn.disabled = false;
        btn.title = '';
        const nota = document.getElementById('ab-impedimento');
        nota.textContent = '';
        nota.hidden = true;
        btn.hidden = modoAb === 'completo' && pasoActualAb < pasosAb.length;
    }

    document.querySelectorAll('.ab-modos button').forEach(b => b.addEventListener('click', () => setModoAb(b.dataset.modo)));

    // ----- Modo completo: stepper por clave de salud -----
    function iniciarStepper() {
        pasosAb = (abastecerMaquina.claves || []).filter(g => g.faltan > 0);
        datosPasosAb = pasosAb.map(g => [{ lote: '', cad: '', cant: g.faltan }]);
        pasoActualAb = 0;
        renderPaso();
    }

    // Reparte las piezas de cada lote entre los carriles del medicamento, del
    // más vacío al menos vacío (menor % de abasto; a igualdad, más faltante).
    function distribuirGrupo(grupo, lineas) {
        const orden = grupo.carriles
            .map(c => ({ carril: c, resta: c.capacidad - c.stock }))
            .filter(x => x.resta > 0)
            .sort((a, b) => (a.carril.stock / a.carril.capacidad) - (b.carril.stock / b.carril.capacidad) || b.resta - a.resta);
        const porCarril = new Map();
        for (const l of lineas) {
            let pendiente = l.cant;
            for (const x of orden) {
                if (pendiente <= 0) { break; }
                const toma = Math.min(pendiente, x.resta);
                if (toma <= 0) { continue; }
                const k = claveCarril(x.carril);
                if (!porCarril.has(k)) { porCarril.set(k, { carril: x.carril, lineas: [] }); }
                porCarril.get(k).lineas.push({ lote: l.lote, cad: l.cad, cant: toma });
                x.resta -= toma;
                pendiente -= toma;
            }
        }
        return [...porCarril.values()];
    }

    // Lee del DOM las líneas del paso actual y las guarda en el estado.
    function guardarPasoDesdeDom() {
        if (pasoActualAb >= pasosAb.length) { return; }
        const lineas = [];
        document.querySelectorAll('#ab-paso-cuerpo .ab-linea').forEach(l => {
            lineas.push({
                lote: l.querySelector('.ab-lote').value.trim(),
                cad: l.querySelector('.ab-cad').value,
                cant: parseInt(l.querySelector('.ab-cant').value, 10) || 0,
            });
        });
        datosPasosAb[pasoActualAb] = lineas;
    }

    // Líneas del paso ya con el lote/caducidad general aplicados donde falten.
    function lineasEfectivas(i) {
        const loteGen = document.getElementById('ab-lote-gen').value.trim();
        const cadGen = document.getElementById('ab-cad-gen').value;
        return datosPasosAb[i].map(l => ({ lote: l.lote || loteGen, cad: l.cad || cadGen, cant: l.cant }));
    }

    function validarPaso(i) {
        const g = pasosAb[i];
        const lineas = lineasEfectivas(i);
        if (!lineas.length) { return 'Agrega al menos un lote.'; }
        for (const l of lineas) {
            if (!l.lote || !l.cad) { return 'Cada lote necesita número y caducidad (puedes usar el lote general).'; }
            if (!/^\d{4}-\d{2}-\d{2}$/.test(l.cad)) { return 'Hay una caducidad inválida.'; }
            if (l.cant < 1) { return 'La cantidad de cada lote debe ser de 1 o más.'; }
        }
        const suma = lineas.reduce((a, l) => a + l.cant, 0);
        if (suma !== g.faltan) { return `Para un abastecimiento completo asigna exactamente ${g.faltan} pieza(s); llevas ${suma}.`; }
        return null;
    }

    function renderPaso() {
        const cab = document.getElementById('ab-paso-cab');
        const cuerpo = document.getElementById('ab-paso-cuerpo');
        const total = pasosAb.length;
        limpiarMensajeAb();

        if (!total) {
            cab.innerHTML = '';
            cuerpo.innerHTML = '<div class="vacio">Todos los medicamentos están llenos.</div>';
            document.getElementById('ab-ant').hidden = true;
            document.getElementById('ab-sig').hidden = true;
            actualizarBotonConfirmar();
            return;
        }

        const puntos = Array.from({ length: total + 1 }, (_, k) =>
            `<span class="ab-punto${k === pasoActualAb ? ' actual' : (k < pasoActualAb ? ' hecho' : '')}"></span>`).join('');
        document.getElementById('ab-ant').hidden = pasoActualAb === 0;
        document.getElementById('ab-sig').hidden = pasoActualAb >= total;

        if (pasoActualAb < total) {
            const g = pasosAb[pasoActualAb];
            cab.innerHTML = `<div class="ab-puntos">${puntos}</div>
                <div class="ab-paso-titulo">Paso ${pasoActualAb + 1} de ${total} · <b>${escapeHtml(g.nombre)}</b></div>
                <div class="ab-paso-sub">Clave ${escapeHtml(g.clave || '—')} · hoy ${g.stock}/${g.capacidad} · faltan <b>${g.faltan}</b> pieza(s) en ${g.carriles.filter(c => c.capacidad > c.stock).length} carril(es) · lotes actuales: ${textoLotes(g.lotes)}</div>`;
            const lineas = datosPasosAb[pasoActualAb];
            cuerpo.innerHTML = `<div class="ab-lineas">${lineas.map(l => lineaLoteHtml(l.cant || '', l.lote, l.cad)).join('')}</div>
                <div class="ab-pie"><button type="button" class="ab-mas">+ Agregar lote</button><span class="ab-cuenta mono"></span></div>
                <div class="ab-nota-paso">Las piezas se asignan a los carriles de este medicamento del más vacío al menos vacío; no necesitas elegir carril.</div>`;
            pintarCuenta(cuerpo.querySelector('.ab-cuenta'), sumaLineasDom(cuerpo), g.faltan);
        } else {
            // Resumen: qué lote va a qué carril.
            let piezas = 0, filas = '', carriles = new Set(), lotes = 0;
            pasosAb.forEach((g, i) => {
                distribuirGrupo(g, lineasEfectivas(i)).forEach(({ carril, lineas }) => {
                    carriles.add(claveCarril(carril));
                    lineas.forEach(l => {
                        piezas += l.cant;
                        lotes++;
                        filas += `<tr><td>${escapeHtml(g.nombre)}<div class="mono" style="color:var(--texto-tenue);font-size:11px;">${escapeHtml(g.clave || '')}</div></td>
                            <td class="mono">${etiquetaCarril(carril)}</td>
                            <td class="mono">${escapeHtml(l.lote)}</td><td class="mono">${escapeHtml(l.cad)}</td>
                            <td class="mono">+${l.cant}</td></tr>`;
                    });
                });
            });
            cab.innerHTML = `<div class="ab-puntos">${puntos}</div>
                <div class="ab-paso-titulo">Resumen · <b>${carriles.size}</b> carril(es), <b>${piezas}</b> pieza(s), <b>${lotes}</b> lote(s)</div>
                <div class="ab-paso-sub">Revisa la asignación y confirma. Cada lote registra su traspaso real de inventario.</div>`;
            cuerpo.innerHTML = `<div class="ab-resumen-tabla"><table class="tabla"><thead><tr><th>Medicamento</th><th>Carril</th><th>Lote</th><th>Caducidad</th><th>Piezas</th></tr></thead><tbody>${filas}</tbody></table></div>`;
        }
        actualizarBotonConfirmar();
    }

    document.getElementById('ab-paso-cuerpo').addEventListener('input', e => {
        if (e.target.classList.contains('ab-cant')) {
            const g = pasosAb[pasoActualAb];
            pintarCuenta(document.querySelector('#ab-paso-cuerpo .ab-cuenta'), sumaLineasDom(document.getElementById('ab-paso-cuerpo')), g.faltan);
        }
    });
    document.getElementById('ab-paso-cuerpo').addEventListener('click', e => {
        if (pasoActualAb >= pasosAb.length) { return; }
        if (e.target.classList.contains('ab-mas')) {
            guardarPasoDesdeDom();
            const g = pasosAb[pasoActualAb];
            const suma = datosPasosAb[pasoActualAb].reduce((a, l) => a + l.cant, 0);
            datosPasosAb[pasoActualAb].push({ lote: '', cad: '', cant: Math.max(1, g.faltan - suma) });
            renderPaso();
        } else if (e.target.classList.contains('ab-quitar')) {
            guardarPasoDesdeDom();
            const idx = [...document.querySelectorAll('#ab-paso-cuerpo .ab-linea')].indexOf(e.target.closest('.ab-linea'));
            datosPasosAb[pasoActualAb].splice(idx, 1);
            if (!datosPasosAb[pasoActualAb].length) {
                datosPasosAb[pasoActualAb].push({ lote: '', cad: '', cant: pasosAb[pasoActualAb].faltan });
            }
            renderPaso();
        }
    });
    document.getElementById('ab-sig').addEventListener('click', () => {
        guardarPasoDesdeDom();
        const err = validarPaso(pasoActualAb);
        if (err) { return errorAb(err); }
        pasoActualAb++;
        renderPaso();
    });
    document.getElementById('ab-ant').addEventListener('click', () => {
        guardarPasoDesdeDom();
        pasoActualAb = Math.max(0, pasoActualAb - 1);
        renderPaso();
    });

    function cerrarAbastecer() {
        document.getElementById('modal-abastecer').classList.remove('abierto');
        abastecerMaquina = null;
        limpiarExcel();
    }

    // ----- Modo Excel: subir la plantilla y ver qué cabe antes de cargar -----
    // El servidor solo LEE: devuelve, por renglón, cuánto cabe en el carril
    // según lo que la máquina tiene hoy. La carga la ejecuta después el mismo
    // bucle que usan parcial y completo, contra api/resurtir_vendingm.php.
    let excelLineas = null;   // renglones analizados del último archivo subido
    let excelCambios = [];    // carriles que cambian de medicamento
    let excelToken = null;    // token del archivo guardado en la sesión del servidor
    // Casilla: dejar FUERA los renglones cuyo lote ya está en el carril.
    // Viene apagada a propósito. Recargar el mismo lote es lo normal cuando a
    // la sucursal le dejan más piezas de las que caben en el carril.
    let excelApartar = false;
    // Las cantidades salen del stock de la sucursal, no del Excel. Lo dice el
    // servidor: la pantalla no lo decide ni lo puede cambiar.
    let excelModoSucursal = true;
    let excelSinSucursal = [];   // máquinas sin sucursal vinculada: no se puede surtir
    let excelAltas = [];         // medicamentos que el catálogo no tiene y se darán de alta

    // Cabina 1 es la maestra y 2 la esclava, como en el resto de la pantalla;
    // de la 3 en adelante se nombra por número, que es lo único que no miente
    // en una unidad de tres o más.
    const etiquetaExcel = l => (l.cabina === 1 ? 'M-' : l.cabina === 2 ? 'E-' : `C${l.cabina}-`) + (l.numero_carril ?? '?');

    function limpiarExcel() {
        excelLineas = null;
        excelCambios = [];
        excelToken = null;
        excelApartar = false;
        excelSinSucursal = [];
        excelAltas = [];
        document.getElementById('ab-cambios').hidden = true;
        document.getElementById('ab-cambios').innerHTML = '';
        document.getElementById('ab-repetidos').hidden = true;
        document.getElementById('ab-repetidos').innerHTML = '';
        document.getElementById('ab-archivo').value = '';
        document.getElementById('ab-archivo-nombre').textContent = 'Ningún archivo elegido';
        document.getElementById('ab-excel-resumen').hidden = true;
        document.getElementById('ab-excel-tabla').innerHTML = '';
        actualizarBotonConfirmar();
    }

    function pintarExcel(d) {
        excelLineas = d.lineas;
        excelCambios = d.cambios || [];
        if (d.token) { excelToken = d.token; }
        excelApartar = !!d.apartar_repetidos;
        excelModoSucursal = d.modo_sucursal !== false;
        excelSinSucursal = d.sin_sucursal || [];
        excelAltas = d.altas_pendientes || [];
        pintarSinSucursal();
        pintarCambios();
        pintarRepetidos(d.resumen.repetidos || 0, d.resumen);
        const r = d.resumen;
        const caja = document.getElementById('ab-excel-resumen');
        const sobran = r.sobran > 0
            ? ` · <b class="ab-sobra">${r.sobran}</b> pieza(s) no caben y regresan en la caja`
            : '';
        const malas = r.con_problema > 0
            ? ` · <b>${r.con_problema}</b> renglón(es) no se pueden usar (en rojo)`
            : '';
        // El contador dice lo mismo de dos maneras según lo que vaya a pasar,
        // porque "repiten lote" y "quedan fuera" no son la misma noticia.
        const repes = r.repetidos > 0
            ? (excelApartar
                ? ` · <b>${r.repetidos}</b> renglón(es) repiten un lote del carril y <b>quedan fuera</b>`
                : ` · <b>${r.repetidos}</b> renglón(es) repiten un lote que el carril ya tiene`)
            : '';
        // Ver la misma ubicación tres veces parece un error del archivo, y no
        // lo es: es el mismo carril surtido con varios lotes. Decirlo aquí
        // evita que alguien se ponga a "corregir" el Excel.
        const multi = r.carriles_multilote > 0
            ? ` <b>${r.carriles_multilote}</b> carril(es) traen más de un lote: son renglones distintos del mismo carril, y sus piezas se suman.`
            : '';
        if (excelModoSucursal) {
            // Lo primero, de donde salen los numeros: es el cambio de fondo y
            // quien ya conocia la pantalla espera encontrar la cantidad del
            // Excel. Decirlo evita que busque una columna que ya no esta.
            const dup = r.duplicados > 0
                ? ` · <b>${r.duplicados}</b> renglón(es) repiten un carril que ya venía antes y no agregan nada`
                : '';
            const falta = r.faltante > 0
                ? ` Faltan <b class="ab-sobra">${r.faltante}</b> pieza(s) por surtir a la sucursal para llenar los carriles.`
                : '';
            const sin = r.sin_stock > 0
                ? ` <b>${r.sin_stock}</b> carril(es) no se pueden surtir: la sucursal no tiene existencia.`
                : '';
            caja.innerHTML = `Se leyeron <b>${r.filas}</b> renglón(es) de <b>${escapeHtml(d.archivo)}</b>, ` +
                `usados solo para saber qué medicamento va en cada carril. ` +
                `Las piezas, el lote y la caducidad salen del <b>stock real de la sucursal</b>. ` +
                `Se traspasarían <b class="ab-carga">${r.piezas}</b> pieza(s) a <b>${r.carriles}</b> carril(es)${dup}.${sin}${falta}`;
            caja.hidden = false;
        } else {
        caja.innerHTML = `Se leyeron <b>${r.filas}</b> renglón(es) de <b>${escapeHtml(d.archivo)}</b>. ` +
            `Se cargarían <b class="ab-carga">${r.piezas}</b> pieza(s) en <b>${r.carriles}</b> carril(es)${sobran}${malas}${repes}.${multi}`;
        caja.hidden = false;
        }

        // MODO SUCURSAL: el Excel ya no aporta cantidades, asi que las
        // columnas tambien cambian. Se enseña lo que la sucursal TIENE y lo
        // que se va a TRASPASAR, que son las dos cifras de las que depende la
        // decision; la cantidad del Excel ni se pinta, para que nadie la lea
        // y crea que significa algo.
        if (excelModoSucursal) {
            const filas = d.lineas.map(l => {
                const clase = l.estado === 'duplicado' ? 'repetida'
                    : l.traspasar > 0 ? (l.estado === 'parcial' ? 'parcial' : '') : 'descartada';
                const hoy = l.stock_hoy === null ? '—' : `${l.stock_hoy}/${l.capacidad || '?'}`;
                const queda = l.queda === null ? '—' : l.queda;
                // Los lotes REALES que se van a anotar en el carril, con su
                // caducidad. Es el dato que antes salia del Excel y venia
                // mal; verlo aqui es lo que permite reconocer una caducidad
                // rara antes de cargarla.
                const lotes = (l.lotes_sucursal || []).length
                    ? l.lotes_sucursal.map(x =>
                        `<span class="ab-lote" title="Caduca ${escapeHtml(x.caducidad)}">${escapeHtml(x.lote)}
                         <b>×${x.cantidad}</b></span>`).join(' ')
                    : '—';
                const disp = l.disponible_sucursal === null ? '—'
                    : (l.disponible_sucursal !== l.movibles_sucursal
                        ? `<span title="El traspaso conserva 1 pieza en la sucursal">${l.disponible_sucursal}</span>`
                        : `${l.disponible_sucursal}`);
                return `<tr class="${clase}">
                    <td class="mono">${l.fila}</td>
                    <td class="mono">${escapeHtml(etiquetaExcel(l))}</td>
                    <td>${escapeHtml(l.producto_carril || l.nombre || '—')}
                        ${l.motivo ? `<span class="ab-motivo">${escapeHtml(l.motivo)}</span>` : ''}</td>
                    <td class="mono">${disp}</td>
                    <td class="mono">${hoy}</td>
                    <td class="mono ${l.traspasar > 0 ? 'ab-carga' : ''}">${l.traspasar > 0 ? '+' + l.traspasar : '0'}</td>
                    <td>${lotes}</td>
                    <td class="mono">${queda}</td>
                </tr>`;
            }).join('');

            document.getElementById('ab-excel-tabla').innerHTML = `<table>
                <thead><tr>
                    <th>Fila</th><th>Carril</th><th>Medicamento</th><th>En sucursal</th>
                    <th>En carril</th><th>Traspasa</th><th>Lote(s) que entran</th><th>Queda</th>
                </tr></thead><tbody>${filas}</tbody></table>`;
            actualizarBotonConfirmar();
            return;
        }

        const filas = d.lineas.map(l => {
            const clase = (l.estado === 'repetido' || l.estado === 'respaldo') ? 'repetida'
                : l.cargar > 0 ? (l.sobra > 0 ? 'parcial' : '') : 'descartada';
            const hoy = l.stock_hoy === null ? '—' : `${l.stock_hoy}/${l.capacidad || '?'}`;
            const queda = l.queda === null ? '—' : l.queda;
            // El carril se escribe una vez; los lotes siguientes llevan "↳".
            // Repetir "M-2" tres veces es lo que hace pensar en un duplicado.
            const celdaCarril = l.con_lotes
                ? `<span class="ab-sigue" title="Otro lote del mismo carril">↳</span>`
                : escapeHtml(etiquetaExcel(l));
            return `<tr class="${clase}${l.con_lotes ? ' sigue' : ''}">
                <td class="mono">${l.fila}</td>
                <td class="mono">${celdaCarril}</td>
                <td>${escapeHtml(l.producto_carril || l.nombre || '—')}
                    ${l.motivo ? `<span class="ab-motivo">${escapeHtml(l.motivo)}</span>` : ''}</td>
                <td class="mono">${escapeHtml(l.numero_lote || '—')}</td>
                <td class="mono">${escapeHtml(l.fecha_caducidad || '—')}</td>
                <td class="mono">${l.cantidad_excel}</td>
                <td class="mono">${hoy}</td>
                <td class="mono ${l.cargar > 0 ? 'ab-carga' : ''}">${l.cargar > 0 ? '+' + l.cargar : '0'}</td>
                <td class="mono ${l.sobra > 0 ? 'ab-sobra' : ''}">${l.sobra || ''}</td>
                <td class="mono">${queda}</td>
            </tr>`;
        }).join('');

        document.getElementById('ab-excel-tabla').innerHTML = `<table>
            <thead><tr>
                <th>Fila</th><th>Carril</th><th>Medicamento</th><th>Lote</th><th>Caducidad</th>
                <th>Excel</th><th>Hoy</th><th>Carga</th><th>Sobra</th><th>Queda</th>
            </tr></thead><tbody>${filas}</tbody></table>`;
        actualizarBotonConfirmar();
    }

    // Surtir un carril es un traspaso real desde la sucursal vinculada a la
    // máquina. Sin esa sucursal api/resurtir_vendingm.php contesta 422 y no
    // entra ni una pieza. No es un renglón malo: es que no se puede surtir.
    // Los traspasos que dejó la carga, agrupados por folio. La cantidad que
    // se enseña es la QUE SE MOVIO en el traspaso, no el stock del carril:
    // son cosas distintas y confundirlas es justo lo que hay que poder
    // descartar de un vistazo.
    // Lo que la sucursal no pudo traspasar. Va aparte de los folios y en
    // ambar, no en rojo: la carga no fallo, estos renglones concretos no
    // entraron. Enumerarlos es lo unico que convierte "faltan piezas" en
    // algo accionable -- sin la lista hay que comparar el Excel contra la
    // maquina a mano para saber cuales fueron.
    function pintarSinExistencia(lista) {
        const caja = document.getElementById('ab-faltantes');

        // Lo primero es el resumen POR MEDICAMENTO, no por lote: esta lista
        // se lleva a almacén, y allí lo que se surte es el producto. Dos
        // lotes del mismo medicamento en dos carriles son una sola línea de
        // pedido, no dos.
        const porMed = new Map();
        for (const x of lista) {
            const k = x.codigo || x.nombre || x.lote;
            if (!porMed.has(k)) {
                porMed.set(k, { nombre: x.nombre, codigo: x.codigo, piezas: 0, carriles: new Set() });
            }
            const g = porMed.get(k);
            g.piezas += x.piezas;
            g.carriles.add(x.carril);
        }
        const pedido = [...porMed.values()]
            .sort((a, b) => b.piezas - a.piezas)
            .map(g => `<li><b>${escapeHtml(g.nombre || '(sin nombre en el catálogo)')}</b>
                ${g.codigo ? `<span class="mono">${escapeHtml(g.codigo)}</span>` : ''}
                — <b>${g.piezas}</b> pieza(s) en ${g.carriles.size} carril(es)</li>`)
            .join('');

        const detalle = lista.map(x => `<tr>
                <td class="mono">${escapeHtml(x.carril)}</td>
                <td>${escapeHtml(x.nombre || '—')}</td>
                <td class="mono">${escapeHtml(x.codigo || '—')}</td>
                <td class="mono">${escapeHtml(x.lote)}</td>
                <td class="mono">${x.piezas}</td>
            </tr>`).join('');

        const total = lista.reduce((a, x) => a + x.piezas, 0);
        caja.innerHTML = `<b>${lista.length} lote(s) no se surtieron</b>: la sucursal no tiene existencia
            de esos productos para traspasar. El resto sí entró.
            <div class="ab-faltantes-titulo">Falta surtir a la sucursal — ${porMed.size} medicamento(s), ${total} pieza(s):</div>
            <ul>${pedido}</ul>
            <details><summary>Ver los ${lista.length} lote(s), carril por carril</summary>
                <table>
                    <thead><tr><th>Carril</th><th>Medicamento</th><th>Código</th><th>Lote</th><th>Piezas</th></tr></thead>
                    <tbody>${detalle}</tbody>
                </table>
            </details>
            <span class="ab-faltantes-nota">Surte la sucursal y vuelve a subir el mismo Excel:
            lo que ya entró se detecta como lote repetido y no se duplica.</span>`;
        caja.hidden = false;
    }
    function pintarFolios(folios) {
        const porFolio = new Map();
        for (const f of folios) {
            const k = f.folio;
            if (!porFolio.has(k)) { porFolio.set(k, { folio: k, piezas: 0, carriles: new Set() }); }
            const g = porFolio.get(k);
            g.piezas += Number(f.cantidad) || 0;
            g.carriles.add(f.numero_carril);
        }
        const total = [...porFolio.values()].reduce((a, g) => a + g.piezas, 0);
        const filas = [...porFolio.values()]
            .sort((a, b) => a.folio - b.folio)
            .map(g => `<tr><td class="mono">${g.folio}</td>
                           <td class="mono">${g.piezas}</td>
                           <td class="mono">${[...g.carriles].sort((x, y) => x - y).join(', ')}</td></tr>`)
            .join('');

        const caja = document.getElementById('ab-folios');
        caja.innerHTML = `<b>Traspasos registrados:</b> ${porFolio.size} folio(s) por
            <b>${total}</b> pieza(s) — las que entraron a los carriles, no el stock que quedó en ellos.
            <table><thead><tr><th>Folio</th><th>Piezas</th><th>Carriles</th></tr></thead>
            <tbody>${filas}</tbody></table>`;
        caja.hidden = false;
    }

    function pintarSinSucursal() {
        const caja = document.getElementById('ab-sin-sucursal');
        if (!excelSinSucursal.length) {
            caja.hidden = true;
            caja.innerHTML = '';
            return;
        }
        const varias = excelSinSucursal.length > 1;
        caja.innerHTML =
            `<b>${varias ? 'Estas cabinas no tienen' : 'Esta cabina no tiene'} sucursal de farmacia vinculada.</b> ` +
            'Cada pieza que entra a un carril se registra como un traspaso real de inventario desde ' +
            'una sucursal, y sin ella el sistema no deja surtir: no entraría ninguna. ' +
            'Vincúlala desde <b>Máquinas</b> y vuelve a intentarlo. ' +
            `<span class="mono">id_maquina ${excelSinSucursal.join(', ')}</span>`;
        caja.hidden = false;
    }

    // El aviso de lotes repetidos y su casilla. Solo aparece cuando los hay:
    // una casilla permanente para un caso que casi nunca se da es ruido.
    // El aviso informa; no decide. Durante un rato estos renglones quedaban
    // fuera de la carga por su cuenta, y eso rompia el caso cotidiano: a la
    // sucursal le dejan 50 piezas de un lote, en el carril caben 15, y las
    // vueltas siguientes traen EL MISMO LOTE. La vista previa ya enseña
    // renglón por renglón lo que va a pasar; esa es la protección.
    function pintarRepetidos(cuantos, r) {
        const caja = document.getElementById('ab-repetidos');
        // EN MODO SUCURSAL ESTE AVISO YA NO APLICA, y la casilla tampoco.
        //
        // Los tres avisaban de lo mismo: que la columna de cantidad del Excel
        // pudiera estar describiendo el contenido de la maquina en vez de una
        // entrega. Esa columna ya no se lee, asi que da igual lo que diga; y
        // "apartar los lotes repetidos" no significa nada cuando el lote lo
        // pone la sucursal. Dejar la casilla seria ofrecer una decision que ya
        // no cambia nada.
        if (excelModoSucursal) {
            caja.hidden = true;
            caja.innerHTML = '';
            caja.classList.remove('grave');
            return;
        }
        const contenido = r && r.dice_contenido;
        const indicio   = r && r.parece_respaldo && !contenido;
        if (!cuantos && !contenido && !indicio) {
            caja.hidden = true;
            caja.innerHTML = '';
            caja.classList.remove('grave');
            return;
        }
        // La columna es exacta; la proporción es un indicio; el lote repetido
        // es, casi siempre, el resurtido normal. Tres niveles de confianza, y
        // decirlos igual sería mentir sobre lo que cada uno sabe.
        caja.classList.toggle('grave', !!contenido);
        caja.innerHTML = (contenido
            ? `<b>Ojo: este archivo dice lo que la máquina ya tiene, no lo que llega.</b>
               Su columna de cantidad es <b>«${escapeHtml(r.columna_cantidad)}»</b>, la de los archivos
               de planimetría: describe el contenido de la máquina. La plantilla de carga usa
               <b>«Stock»</b>, que son las piezas que llegan.<br><br>
               Si lo cargas tal cual, cada renglón se <b>suma</b> a lo que ya hay. Eso es correcto
               si acabas de <b>vaciar la máquina</b>; si no, duplica el inventario.
               Abajo ves renglón por renglón lo que entraría.`
            : indicio
            ? `<b>${r.coincidencias} de ${r.evaluables} renglón(es) coinciden con lo que la máquina
               tiene ahora</b>, mismo lote y misma caducidad. Puede ser el resurtido normal del mismo
               lote, o un archivo que describe el stock en vez de una entrega. Si es lo segundo,
               cargarlo duplicaría lo que ya está dentro.`
            : `<b>${cuantos} renglón(es) traen un lote que el carril ya tiene</b>, con la misma
               caducidad. Normalmente es lo esperado: más piezas del mismo lote que se quedó en la
               sucursal. Solo es un problema si el archivo describe el stock en vez de una entrega.`)
            + `<label><input type="checkbox" id="ab-repetidos-chk" ${excelApartar ? 'checked' : ''}>
                Dejar fuera de la carga los renglones cuyo lote ya está en el carril</label>`;
        caja.hidden = false;
        document.getElementById('ab-repetidos-chk').addEventListener('change', e => {
            reanalizarExcel(e.target.checked);
        });
    }

    // Vuelve a analizar el archivo que ya está en la sesión del servidor, sin
    // pedirlo de nuevo. El servidor rehace la cuenta: el hueco de cada carril
    // cambia según se incluyan o no esos renglones, y eso no se puede ajustar
    // bien desde aquí sin repetir la aritmética.
    async function reanalizarExcel(apartar) {
        if (!excelToken) { return; }
        limpiarMensajeAb();
        const datos = new FormData();
        datos.append('token', excelToken);
        datos.append('apartar_repetidos', apartar ? '1' : '0');
        try {
            const res = await fetch('api/abasto_excel_analizar.php', { method: 'POST', body: datos });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudo volver a leer el Excel.'); }
            pintarExcel(json.data);
        } catch (e) {
            errorAb(e.message || 'No se pudo volver a leer el Excel.');
        }
    }

    // La sección de cambios de carril. Cada renglón dice el medicamento y
    // sus piezas, que es lo que hay que reconocer antes de mover nada.
    function pintarCambios() {
        const caja = document.getElementById('ab-cambios');
        if (!excelCambios.length) {
            caja.hidden = true;
            caja.innerHTML = '';
            return;
        }

        const aplicables = excelCambios.filter(c => c.tipo !== 'bloqueado');
        const mudanzas = aplicables.filter(c => c.tipo === 'reubicacion');
        const piezas = mudanzas.reduce((a, c) => a + c.sale.piezas, 0);

        const filas = excelCambios.map(c => {
            const etiqueta = (c.cabina === 1 ? 'M-' : c.cabina === 2 ? 'E-' : `C${c.cabina}-`) + c.numero_carril;
            let texto;
            if (c.tipo === 'reubicacion') {
                texto = `<b>${escapeHtml(c.sale.nombre)}</b> (${c.sale.piezas} pieza(s)) se muda al carril ` +
                    `<b>${escapeHtml(c.destino.etiqueta)}</b>; aquí entra <b>${escapeHtml(c.entra.nombre || c.entra.codigo)}</b>.`;
            } else if (c.tipo === 'vacio') {
                texto = `El carril está vacío: pasa de <b>${escapeHtml(c.sale.nombre)}</b> a ` +
                    `<b>${escapeHtml(c.entra.nombre || c.entra.codigo)}</b> sin mover piezas.`;
            } else {
                texto = escapeHtml(c.motivo);
            }
            return `<div class="ab-cambio ${c.tipo === 'bloqueado' ? 'bloqueado' : ''}">
                <span class="ab-cambio-carril mono">${escapeHtml(etiqueta)}</span>
                <span class="ab-cambio-texto">${texto}</span>
            </div>`;
        }).join('');

        // Lo que no esta en el catalogo de la vending se da de alta solo al
        // aplicar el cambio. Se enumera antes para que nadie se entere
        // despues de que se creo un medicamento.
        const altas = excelAltas.length
            ? `<div class="ab-altas">
                   <b>${excelAltas.length} medicamento(s)</b> no están en el catálogo y se darán de alta
                   al confirmar, con el nombre y el código que trae el Excel:
                   <ul>${excelAltas.map(a =>
                       `<li><b>${escapeHtml(a.nombre)}</b> <span class="mono">${escapeHtml(a.codigo)}</span>
                        · carril ${(a.cabina === 1 ? 'M-' : a.cabina === 2 ? 'E-' : `C${a.cabina}-`)}${a.carril}</li>`
                   ).join('')}</ul>
               </div>`
            : '';

        const pie = aplicables.length
            ? `<div class="ab-cambios-pie">
                   <button type="button" class="ab-cambios-btn" id="ab-cambios-confirmar">
                       Confirmar ${aplicables.length} cambio(s)${piezas ? ` y mover ${piezas} pieza(s)` : ''}
                   </button>
                   <span class="ab-cambios-nota">Ninguna pieza se da de baja: solo cambian de carril. La carga se habilita al terminar.</span>
               </div>`
            : `<div class="ab-cambios-pie"><span class="ab-cambios-nota">Estos carriles no se van a cargar hasta que queden vacíos. El resto del Excel sí se puede cargar.</span></div>`;

        caja.innerHTML = `<div class="ab-cambios-titulo">${excelCambios.length} carril(es) cambian de medicamento</div>${filas}${altas}${pie}`;
        caja.hidden = false;

        const btn = document.getElementById('ab-cambios-confirmar');
        if (btn) { btn.addEventListener('click', confirmarCambiosCarril); }
    }

    async function confirmarCambiosCarril() {
        const btn = document.getElementById('ab-cambios-confirmar');
        const aplicables = excelCambios.filter(c => c.tipo !== 'bloqueado');
        const mudanzas = aplicables.filter(c => c.tipo === 'reubicacion');
        const lista = mudanzas.map(c => `${c.sale.nombre}: ${c.sale.piezas} pieza(s) al carril ${c.destino.etiqueta}`).join('\n');

        const nuevos = excelAltas.map(a => `${a.nombre} (${a.codigo})`).join('\n');

        const seguir = await mlConfirm(
            `Se van a reasignar ${aplicables.length} carril(es).` +
            (mudanzas.length ? `\n\nLas piezas se mueven de carril, no se dan de baja:\n${lista}` : '') +
            (excelAltas.length ? `\n\nSe darán de alta en el catálogo ${excelAltas.length} medicamento(s):\n${nuevos}` : ''),
            'Confirmar cambios de carril', 'Aplicar cambios'
        );
        if (!seguir) { return; }

        limpiarMensajeAb();
        if (btn) { btn.disabled = true; }
        const msg = document.getElementById('ab-mensaje');
        msg.className = 'modal-mensaje';
        msg.textContent = 'Moviendo las piezas\u2026';
        try {
            const res = await fetch('api/abasto_cambio_carril.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ token: excelToken, apartar_repetidos: excelApartar }),
            });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudieron aplicar los cambios.'); }

            // El servidor ya rederivó el análisis sobre el estado nuevo.
            pintarExcel(json.data);
            const dadosDeAlta = json.data.altas || [];
            msg.className = 'modal-mensaje ok';
            msg.textContent = `Listo: ${json.data.aplicados} carril(es) reasignado(s)` +
                (json.data.piezas ? `, ${json.data.piezas} pieza(s) movida(s) sin dar de baja ninguna.` : '.') +
                (dadosDeAlta.length
                    ? ` Se dio de alta en el catálogo: ${dadosDeAlta.map(a => `${a.nombre} (${a.codigo})`).join(', ')}.`
                    : '');
            await cargarMaquinas();
            await cargarDetalle();
        } catch (e) {
            if (btn) { btn.disabled = false; }
            errorAb(e.message || 'No se pudieron aplicar los cambios.');
        }
    }

    async function subirExcelAbasto(archivo) {
        limpiarMensajeAb();
        document.getElementById('ab-archivo-nombre').textContent = archivo.name;
        document.getElementById('ab-excel-resumen').hidden = true;
        document.getElementById('ab-excel-tabla').innerHTML = '<div class="cargando">Leyendo el Excel…</div>';
        document.getElementById('ab-cambios').hidden = true;
        document.getElementById('ab-repetidos').hidden = true;
        document.getElementById('ab-faltantes').hidden = true;
        excelLineas = null;
        excelCambios = [];
        excelToken = null;
        excelApartar = false;
        excelSinSucursal = [];
        excelAltas = [];
        actualizarBotonConfirmar();

        const datos = new FormData();
        datos.append('id_maquina', abastecerMaquina.id_maquina);
        datos.append('archivo', archivo);
        try {
            const res = await fetch('api/abasto_excel_analizar.php', { method: 'POST', body: datos });
            const json = await res.json();
            if (!json.ok) { throw new Error(json.error || 'No se pudo leer el Excel.'); }
            pintarExcel(json.data);
        } catch (e) {
            document.getElementById('ab-excel-tabla').innerHTML = '';
            errorAb(e.message || 'No se pudo leer el Excel.');
        }
    }

    document.getElementById('ab-archivo').addEventListener('change', e => {
        const archivo = e.target.files && e.target.files[0];
        if (archivo) { subirExcelAbasto(archivo); }
    });

    // Las líneas del Excel se agrupan por carril: el bucle de ejecución sube
    // la cantidad acumulada carril por carril, así que dos lotes del mismo
    // carril tienen que ir juntos y en orden.
    function planExcel() {
        if (!excelLineas) { return { error: 'Sube primero el Excel de carga de stock.' }; }
        const utiles = excelLineas.filter(l => l.cargar > 0);
        if (!utiles.length) { return { error: 'Ningún renglón del Excel se puede cargar; revisa los motivos en rojo.' }; }
        const porCarril = new Map();
        for (const l of utiles) {
            const llave = `${l.id_maquina}:${l.numero_carril}`;
            if (!porCarril.has(llave)) {
                porCarril.set(llave, {
                    carril: {
                        id_maquina: l.id_maquina,
                        numero_carril: l.numero_carril,
                        // etiquetaCarril() de esta página lee 'cabina' como
                        // texto; se traduce aquí para que los mensajes de
                        // error del bucle digan M-12 / E-12 como siempre.
                        cabina: l.cabina === 2 ? 'esclava' : 'maestra',
                        codigo_barras: l.codigo_carril || l.codigo_barras,
                        // Sin esto la lista de lotes no surtidos no tenia de
                        // donde sacar el medicamento, y caia al numero de
                        // lote: ilegible para quien va a surtir la sucursal.
                        nombre: l.producto_carril || l.nombre || '',
                        stock: l.stock_hoy,
                    },
                    lineas: [],
                });
            }
            // En modo sucursal el lote y la caducidad los pone el servidor con
            // lo que el traspaso mueva de verdad; mandar los del Excel seria
            // mandar justo el dato que dejamos de creer.
            porCarril.get(llave).lineas.push(excelModoSucursal
                ? { lote: '', cad: '', cant: l.cargar }
                : { lote: l.numero_lote, cad: l.fecha_caducidad, cant: l.cargar });
        }
        return { plan: [...porCarril.values()] };
    }

    // ----- Armado del plan y ejecución (común a parcial y completo) -----
    // plan: [{ carril, lineas: [{lote, cad, cant}] }]
    function planParcial() {
        const loteGen = document.getElementById('ab-lote-gen').value.trim();
        const cadGen = document.getElementById('ab-cad-gen').value;
        const marcadas = [...document.querySelectorAll('#ab-lista .ab-fila')].filter(f => f.querySelector('.ab-chk').checked);
        if (!marcadas.length) { return { error: 'Marca al menos un carril.' }; }
        const plan = [];
        for (const fila of marcadas) {
            const carril = abastecerMaquina.carriles.find(c => claveCarril(c) === fila.dataset.key);
            const faltan = parseInt(fila.dataset.faltan, 10);
            const lineas = [];
            for (const l of fila.querySelectorAll('.ab-linea')) {
                const lote = l.querySelector('.ab-lote').value.trim() || loteGen;
                const cad = l.querySelector('.ab-cad').value || cadGen;
                const cant = parseInt(l.querySelector('.ab-cant').value, 10);
                if (!lote || !cad) { return { error: `Carril ${etiquetaCarril(carril)}: falta lote o caducidad (puedes usar el lote general).` }; }
                if (!/^\d{4}-\d{2}-\d{2}$/.test(cad)) { return { error: `Carril ${etiquetaCarril(carril)}: caducidad inválida.` }; }
                if (isNaN(cant) || cant < 1) { return { error: `Carril ${etiquetaCarril(carril)}: la cantidad de cada lote debe ser de 1 o más.` }; }
                lineas.push({ lote, cad, cant });
            }
            const suma = lineas.reduce((a, l) => a + l.cant, 0);
            if (!lineas.length) { return { error: `Carril ${etiquetaCarril(carril)}: agrega al menos un lote.` }; }
            if (suma > faltan) { return { error: `Carril ${etiquetaCarril(carril)}: asignaste ${suma} y solo caben ${faltan}.` }; }
            plan.push({ carril, lineas });
        }
        return { plan };
    }

    function planCompleto() {
        const plan = [];
        for (let i = 0; i < pasosAb.length; i++) {
            const err = validarPaso(i);
            if (err) { return { error: `${pasosAb[i].nombre}: ${err}`, paso: i }; }
            plan.push(...distribuirGrupo(pasosAb[i], lineasEfectivas(i)));
        }
        return { plan };
    }

    async function confirmarAbastecer() {
        const btn = document.getElementById('ab-confirmar');
        if (modoAb === 'completo') { guardarPasoDesdeDom(); }
        const r = modoAb === 'completo' ? planCompleto()
            : modoAb === 'excel' ? planExcel()
            : planParcial();
        if (r.error) {
            if (r.paso !== undefined) { pasoActualAb = r.paso; renderPaso(); }
            return errorAb(r.error);
        }
        const plan = r.plan;
        const piezas = plan.reduce((a, p) => a + p.lineas.reduce((x, l) => x + l.cant, 0), 0);
        const lineasTotal = plan.reduce((a, p) => a + p.lineas.length, 0);

        const seguir = await mlConfirm(
            `Se surtirán ${plan.length} carril(es), ${piezas} pieza(s) en ${lineasTotal} lote(s). Cada lote registra su traspaso real de inventario.`,
            'Confirmar abastecimiento', 'Abastecer'
        );
        if (!seguir) { return; }

        // Por carril, una llamada por lote con la cantidad acumulada.
        const msg = document.getElementById('ab-mensaje');
        btn.disabled = true;
        let carrilesListos = 0, lotesListos = 0, piezasListas = 0, intentos = 0;
        const folios = [];   // folios de traspaso que deja cada lote cargado
        const sinExistencia = [];   // lotes que la sucursal no pudo traspasar
        try {
            for (const { carril, lineas } of plan) {
                let corriente = carril.stock;
                let entraronTodos = 0;
                for (const l of lineas) {
                    msg.className = 'modal-mensaje';
                    intentos++;
                    // En modo sucursal el lote todavia no se sabe: lo decide
                    // el traspaso al tomarlo por caducidad. Decir "lote " a
                    // secas seria peor que no decirlo.
                    msg.textContent = l.lote
                        ? `Carril ${etiquetaCarril(carril)} · lote ${l.lote} (${intentos} de ${lineasTotal})…`
                        : `Carril ${etiquetaCarril(carril)} (${intentos} de ${lineasTotal})…`;
                    // 'piezas' dice cuantas entran, sin restas de por medio:
                    // esa cifra es la del traspaso real de inventario, y una
                    // base desactualizada la volveria otra. cantidad_actual y
                    // cantidad_nueva van para los modos que no la usan.
                    const json = await postResurtir({
                        id_maquina: carril.id_maquina,
                        numero_carril: carril.numero_carril,
                        cantidad_actual: corriente,
                        cantidad_nueva: corriente + l.cant,
                        piezas: modoAb === 'excel' ? l.cant : undefined,
                        codigo_barras: carril.codigo_barras,
                        numero_lote: l.lote,
                        fecha_caducidad: l.cad,
                        // Que el carril anote los lotes REALES que salieron de
                        // la sucursal, no el del Excel. Sin esto, los dos
                        // inventarios contarian lotes distintos para las
                        // mismas piezas y la cabina podria dispensar en el
                        // orden equivocado.
                        lotes_de_sucursal: (modoAb === 'excel' && excelModoSucursal) || undefined,
                    });
                    // Falta de existencia en la sucursal es cosa de ESTE
                    // producto: los demás carriles pueden surtirse igual. Se
                    // apunta y se sigue. Cualquier otro fallo sí detiene la
                    // carga -- una sucursal sin vincular o un error de base
                    // de datos van a repetirse en todos los renglones, y
                    // seguir solo alargaría la lista de errores.
                    if (!json.ok && json.motivo === 'sin_existencia') {
                        sinExistencia.push({
                            carril: etiquetaCarril(carril),
                            nombre: carril.nombre || '',
                            codigo: carril.codigo_barras || '',
                            lote: l.lote,
                            piezas: l.cant,
                        });
                        continue;
                    }
                    if (!json.ok) {
                        errorAb(`Carril ${etiquetaCarril(carril)}, lote ${l.lote}: ${json.error || 'no se pudo guardar'}. ` +
                            `Ya surtidos: ${carrilesListos} carril(es) completos y ${lotesListos} lote(s) en total.` +
                            (sinExistencia.length ? ` Antes, ${sinExistencia.length} lote(s) se saltaron por falta de existencia.` : ''));
                        btn.disabled = false;
                        if (lotesListos > 0) { await cargarMaquinas(); await cargarDetalle(); }
                        return;
                    }
                    for (const f of (json.data && json.data.folios) || []) { folios.push(f); }
                    corriente += l.cant;
                    piezasListas += l.cant;
                    lotesListos++;
                    entraronTodos++;
                }
                // Solo cuenta como surtido si entraron todos sus lotes: un
                // carril al que le falto la mitad no esta completo, y decir
                // que si manda a nadie a revisarlo.
                if (entraronTodos === lineas.length) { carrilesListos++; }
            }
            msg.className = sinExistencia.length ? 'modal-mensaje' : 'modal-mensaje ok';
            msg.textContent = lotesListos === 0
                // Decir "Listo" cuando no entro ni una pieza es lo que hace
                // que alguien cierre el panel creyendo que surtio.
                ? `No entro ninguna pieza: los ${sinExistencia.length} lote(s) del Excel no tienen existencia en la sucursal.`
                : `Listo: ${carrilesListos} carril(es), ${lotesListos} lote(s), ${piezasListas} pieza(s)` +
                  (piezasListas < piezas ? ` de las ${piezas} planeadas.` : '.');
            if (sinExistencia.length) { pintarSinExistencia(sinExistencia); }

            // Cada lote cargado deja un traspaso real de inventario con su
            // folio. Enseñarlos aquí es lo que ata la carga al registro de
            // traspasos: sin esto queda un "listo" y ninguna forma de ir del
            // carril surtido al movimiento que lo respalda.
            //
            // Y si hay folios NO se cierra solo: un panel que se va en segundo
            // y medio no deja ni leerlos.
            // Tampoco se cierra solo si hubo lotes sin existencia, aunque no
            // haya quedado ni un folio: ese es justo el caso en que el aviso
            // es TODO lo que la persona se lleva de la pantalla.
            if (folios.length || sinExistencia.length) {
                if (folios.length) { pintarFolios(folios); }
                btn.disabled = false;
                await cargarMaquinas();
                await cargarDetalle();
            } else {
                setTimeout(async () => {
                    cerrarAbastecer();
                    await cargarMaquinas();
                    await cargarDetalle();
                }, 1100);
            }
        } catch (e) {
            errorAb(`No se pudo conectar con el servidor. Ya surtidos: ${carrilesListos} carril(es) y ${lotesListos} lote(s).` +
                (sinExistencia.length ? ` Antes, ${sinExistencia.length} lote(s) se saltaron por falta de existencia.` : ''));
            btn.disabled = false;
            if (lotesListos > 0) { await cargarMaquinas(); await cargarDetalle(); }
        }
    }

    document.getElementById('ab-cancelar').addEventListener('click', cerrarAbastecer);
    document.getElementById('ab-confirmar').addEventListener('click', confirmarAbastecer);
    document.getElementById('modal-abastecer').addEventListener('click', e => {
        if (e.target.id === 'modal-abastecer') { cerrarAbastecer(); }
    });

    document.getElementById('select-region').addEventListener('change', e => {
        regionActual = e.target.value || null;
        maquinaActual = null;
        document.getElementById('detalle-cabecera').style.display = 'none';
        document.getElementById('detalle').className = 'vacio';
        document.getElementById('detalle').textContent = 'Selecciona una máquina para ver sus medicamentos.';
        cargarMaquinas();
    });
    document.querySelectorAll('.toggle-vista button').forEach(b => b.addEventListener('click', () => {
        if (vistaActual === 'planograma' && b.dataset.vista !== 'planograma') {
            // Salir del editor descarta el borrador. Guardarlo haria que al
            // volver aparecieran como pendientes cambios que quien entra no
            // sabe de donde salen -- y podrian ser de otra maquina.
            plMovimientos = [];
            plPrevia = null;
        }
        vistaActual = b.dataset.vista;
        if (detalleActual) { renderDetalle(); }
    }));
    document.getElementById('plr-cerrar').addEventListener('click', cerrarResumenPlanograma);
    document.getElementById('mc-cancelar').addEventListener('click', cerrarModalClave);
    document.getElementById('mc-confirmar').addEventListener('click', confirmarResurtirClave);
    document.getElementById('modal-clave').addEventListener('click', e => {
        if (e.target.id === 'modal-clave') { cerrarModalClave(); }
    });
    document.getElementById('m-cancelar').addEventListener('click', cerrarModal);
    document.getElementById('m-confirmar').addEventListener('click', confirmarResurtir);
    document.getElementById('modal-resurtir').addEventListener('click', e => {
        if (e.target.id === 'modal-resurtir') { cerrarModal(); }
    });

    // --- Recarga de emergencia (maestro + esclavas) --------------------------
    // Sube cada carril a su cupo con su propio lote, sin tocar la sucursal.
    // Pide usuario+contrasena de admin; el backend los verifica aparte de la
    // sesion (Auth::verificarAdmin).
    let recargaMaquina = null;
    async function abrirRecarga(m) {
        if (!m) { return; }
        recargaMaquina = m;
        const resumen = document.getElementById('rc-resumen');
        const btn = document.getElementById('rc-confirmar');
        document.getElementById('rc-titulo').textContent = `Recargar: ${m.nombre_maquina || m.numero_serie}`;
        document.getElementById('rc-email').value = '';
        document.getElementById('rc-pass').value = '';
        document.getElementById('rc-mensaje').textContent = '';
        btn.disabled = true;
        resumen.textContent = 'Calculando…';
        document.getElementById('modal-recarga').classList.add('abierto');
        try {
            const res = await fetch('api/abasto_recarga.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...csrfHeader() },
                body: JSON.stringify({ accion: 'previsualizar', id_maquina: m.id_maquina }),
            });
            const json = await res.json();
            if (!res.ok || !json.ok) { throw new Error(json.error || 'No se pudo calcular la recarga.'); }
            const d = json.data;
            if (!d.carriles_recarga) {
                resumen.innerHTML = `<span class="rc-nada">No hay nada que recargar: todos los carriles de la unidad ya están a su cupo.</span>`;
                btn.disabled = true;
                return;
            }
            let html = `Se recargarán <b>${d.carriles_recarga}</b> carril(es) de <b>${d.maquinas_en_unidad}</b> cabina(s), `
                     + `sumando <b>${d.piezas_total}</b> pieza(s), cada carril con su propio lote.`;
            if (d.omitidos && d.omitidos.length) {
                html += `<span class="rc-om">${d.omitidos.length} carril(es) se omiten (ya a tope o sin lote propio conocido).</span>`;
            }
            resumen.innerHTML = html;
            btn.disabled = false;
        } catch (e) {
            resumen.innerHTML = `<span class="rc-nada">${escapeHtml(e.message || 'Error al calcular.')}</span>`;
            btn.disabled = true;
        }
    }
    function cerrarRecarga() {
        document.getElementById('modal-recarga').classList.remove('abierto');
        recargaMaquina = null;
    }
    async function confirmarRecarga() {
        if (!recargaMaquina) { return; }
        const email = document.getElementById('rc-email').value.trim();
        const pass = document.getElementById('rc-pass').value;
        const msg = document.getElementById('rc-mensaje');
        const btn = document.getElementById('rc-confirmar');
        if (!email || !pass) { msg.textContent = 'Escribe usuario y contraseña de administrador.'; return; }
        const idMaquina = recargaMaquina.id_maquina;
        btn.disabled = true;
        msg.textContent = 'Recargando…';
        try {
            const res = await fetch('api/abasto_recarga.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', ...csrfHeader() },
                body: JSON.stringify({ accion: 'ejecutar', id_maquina: idMaquina, email, password: pass }),
            });
            const json = await res.json();
            if (!res.ok || !json.ok) { throw new Error(json.error || 'No se pudo recargar.'); }
            const d = json.data;
            cerrarRecarga();
            alert(`Recarga aplicada: ${d.carriles_recarga} carril(es), +${d.piezas_total} pieza(s).`);
            cargarMaquinas();
            if (maquinaActual) { cargarDetalle(); }
        } catch (e) {
            msg.textContent = e.message || 'Error al recargar.';
            btn.disabled = false;
        }
    }
    document.getElementById('rc-cancelar').addEventListener('click', cerrarRecarga);
    document.getElementById('rc-confirmar').addEventListener('click', confirmarRecarga);
    document.getElementById('modal-recarga').addEventListener('click', e => {
        if (e.target.id === 'modal-recarga') { cerrarRecarga(); }
    });

    // El listado arranca solo, con todas las maquinas ordenadas por riesgo: la region
    // es un filtro posterior, no un paso previo. Las regiones se cargan en paralelo
    // porque solo alimentan el desplegable.
    cargarRegiones();
    cargarMaquinas();
</script>
</body>
</html>
