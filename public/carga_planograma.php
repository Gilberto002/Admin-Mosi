<?php
// public/carga_planograma.php
// "Carga para lentos": carga de stock a partir del planograma visual, paso a
// paso y con confirmacion expresa.
//
// Para que existe, si ya hay un boton "Cargar stock": ese pide la plantilla
// tabular (un renglon por carril, con lote, caducidad y cantidad ya puestos).
// El planograma que llega de operaciones NO es eso -- es el dibujo de la
// maquina -- y le faltan justo los campos que el importador exige. Esta
// pantalla extrae del dibujo todo lo que se puede (carril, capacidad,
// sustancia, codigo de barras, cabina), marca en rojo lo que falta, no deja
// avanzar hasta completarlo, y recien entonces entrega el mismo Excel al
// mismo importador de siempre.
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;

Auth::requireAdmin();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MDM - Carga para lentos</title>
    <link rel="stylesheet" href="assets/css/estilo.css?v=20260914-2">
    <style>
        .pasos { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
        .paso-chip { display:flex; align-items:center; gap:8px; padding:8px 14px; border:1px solid var(--linea);
                     border-radius:999px; font-size:12.5px; color:var(--texto-tenue); background:var(--bg-elevada); }
        .paso-chip .n { width:20px; height:20px; border-radius:50%; background:var(--linea);
                        color:var(--texto-suave); display:grid; place-items:center; font-size:11px; font-weight:700; }
        .paso-chip.activo { border-color:var(--petroleo); color:var(--texto); }
        .paso-chip.activo .n { background:var(--petroleo); color:#06231f; }
        .paso-chip.hecho .n { background:var(--petroleo-fuerte); color:#fff; }

        .panel { border:1px solid var(--linea); border-radius:var(--radius); background:var(--bg-elevada);
                 padding:18px; margin-bottom:18px; }
        .panel h2 { margin:0 0 4px; font-size:15px; }
        .panel .sub { margin:0 0 16px; font-size:12.5px; color:var(--texto-tenue); }
        .oculto { display:none !important; }

        .fila-form { display:grid; grid-template-columns:minmax(260px,1fr) minmax(260px,1fr); gap:14px; }
        .fila-form label { display:block; margin-bottom:6px; font-size:12px; font-weight:700; }
        .fila-form select, .fila-form input {
            width:100%; padding:10px; border:1px solid var(--linea); border-radius:8px;
            background:var(--bg-panel); color:var(--texto); font-family:inherit; font-size:13px; }
        .ruta-estado { margin-top:8px; font-size:12px; color:var(--texto-tenue); }
        .ruta-estado.ok { color:var(--petroleo); }
        .ruta-estado.mal { color:var(--critico); }

        /* La ruta del stock: de que sucursal sale y a cual entra. Las dos se
           dibujan como una maquina porque la "virtual" no es una sucursal de
           negocio, es como el ERP representa a esta maquina. */
        .ruta-mapa { display:flex; align-items:stretch; gap:14px; margin-top:10px; flex-wrap:wrap; }
        .vend { display:flex; gap:10px; align-items:center; margin:0;
                border:1px solid var(--linea); border-radius:var(--radius-sm);
                background:var(--bg-elevada); padding:10px 12px; min-width:230px;
                flex:1 1 230px; position:relative; }
        .vend-origen  { border-left:3px solid var(--petroleo); }
        .vend-destino { border-left:3px solid var(--petroleo-fuerte); }
        .vend-papel { position:absolute; top:-8px; left:10px; font-size:9.5px;
                      text-transform:uppercase; letter-spacing:.06em; font-weight:700;
                      color:var(--texto-tenue); background:var(--bg-panel); padding:0 5px; }

        /* El dibujo: cristal con tres charolas y la base de entrega. */
        .vend-cuerpo { flex:0 0 auto; width:30px; }
        .vend-cristal { height:34px; border:1.5px solid var(--linea);
                        border-radius:3px 3px 0 0; background:var(--petroleo-wash);
                        display:flex; flex-direction:column; justify-content:space-evenly;
                        padding:3px 3px 0; }
        .vend-cristal i { display:block; height:2px; background:var(--linea); border-radius:1px; }
        .vend-base { height:8px; border:1.5px solid var(--linea); border-top:none;
                     border-radius:0 0 3px 3px; background:var(--bg-panel); }

        .vend figcaption { display:flex; flex-direction:column; gap:1px; min-width:0; }
        .vend-id { font-size:12px; color:var(--texto); }
        .vend-nombre { font-size:11.5px; color:var(--texto-suave);
                       overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .vend-cliente { font-size:10.5px; color:var(--texto-tenue);
                        overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

        .ruta-flecha { display:flex; align-items:center; color:var(--petroleo); flex:0 0 auto; }
        @media (max-width: 720px) {
            .ruta-flecha svg { transform:rotate(90deg); }
        }

        .zona { border:2px dashed var(--linea); border-radius:var(--radius); padding:26px; text-align:center;
                cursor:pointer; color:var(--texto-tenue); font-size:13px; transition:.15s; }
        .zona:hover, .zona.encima { border-color:var(--petroleo); color:var(--petroleo); }
        .zona .nombre { margin-top:8px; font-size:12.5px; color:var(--texto); font-weight:600; }

        /* ---- Lo que falta: rojo imposible de no ver ---- */
        .alarma { border:2px solid var(--critico); border-left-width:6px; border-radius:var(--radius);
                  background:var(--critico-wash); padding:16px 18px; margin-bottom:18px; }
        .alarma h3 { margin:0 0 6px; font-size:14.5px; color:var(--critico); display:flex; align-items:center; gap:8px; }
        .alarma p { margin:0 0 10px; font-size:12.5px; color:var(--texto-suave); }
        .alarma ul { margin:0; padding-left:18px; font-size:12.5px; color:var(--texto-suave); }
        .alarma li { margin-bottom:5px; }
        .alarma .pista { color:var(--texto-tenue); font-size:11.5px; display:block; margin-top:2px; }

        .contador-faltan { display:flex; align-items:center; gap:12px; padding:14px 18px; border-radius:var(--radius);
                           margin-bottom:16px; font-size:14px; font-weight:700; border:2px solid var(--critico);
                           background:var(--critico-wash); color:var(--critico); }
        .contador-faltan.listo { border-color:var(--petroleo); background:var(--petroleo-wash); color:var(--petroleo); }
        .contador-faltan .cifra { font-size:26px; line-height:1; }

        table.datos { width:100%; border-collapse:collapse; }
        table.datos th, table.datos td { padding:9px 10px; border-bottom:1px solid var(--linea-suave);
                                         text-align:left; font-size:12px; vertical-align:middle; }
        table.datos th { color:var(--texto-tenue); font-weight:700; text-transform:uppercase;
                         font-size:10.5px; letter-spacing:.04em; position:sticky; top:0; background:var(--bg-elevada); }
        table.datos tr.bloqueada { background:var(--critico-wash); }
        .scroll-tabla { max-height:420px; overflow:auto; border:1px solid var(--linea); border-radius:var(--radius-sm); }

        /* Caducidad: mes y anio, uno al lado del otro. Dos listas en vez de
           <input type="month"> porque Firefox no soporta ese tipo. */
        td.cad-celda { display:flex; gap:6px; align-items:center; }
        td.cad-celda select { flex:1 1 auto; min-width:0; }
        td.cad-celda select[data-cad-anio] { max-width:92px; }

        /* Un campo que falta: rojo, grueso y latiendo. */
        input.falta, select.falta { border:2px solid var(--critico) !important; background:var(--critico-wash) !important;
                                    animation:latido 1.25s ease-in-out infinite; }
        @keyframes latido {
            0%,100% { box-shadow:0 0 0 0 rgba(224,108,120,.55); }
            50%     { box-shadow:0 0 0 6px rgba(224,108,120,0); }
        }
        @media (prefers-reduced-motion: reduce) {
            input.falta, select.falta { animation:none; }
        }
        table.datos input { width:100%; padding:7px 8px; border:1px solid var(--linea); border-radius:6px;
                            background:var(--bg-panel); color:var(--texto); font-family:inherit; font-size:12px; }
        table.datos input.cantidad { max-width:84px; text-align:right; }
        .mono { font-family:ui-monospace,Menlo,Consolas,monospace; }
        .tenue { color:var(--texto-tenue); }

        /* ---- Representacion grafica de la maquina ---- */
        .maquina { display:grid; gap:18px; }
        .cabina-caja { border:1px solid var(--linea); border-radius:var(--radius); padding:14px; background:var(--bg-panel); }
        .cabina-caja h3 { margin:0 0 2px; font-size:13.5px; }
        .cabina-caja .serie { margin:0 0 12px; font-size:11.5px; color:var(--texto-tenue); }
        .charola { display:flex; align-items:stretch; gap:8px; margin-bottom:8px; }
        .charola-etq { width:74px; flex:none; font-size:10.5px; color:var(--texto-tenue); display:flex;
                       align-items:center; text-transform:uppercase; letter-spacing:.04em; }
        .carriles-fila { display:grid; grid-template-columns:repeat(9, minmax(0,1fr)); gap:6px; flex:1; }
        .carril {
            border:1px solid var(--linea); border-radius:6px; padding:6px 4px; min-height:62px;
            display:flex; flex-direction:column; justify-content:space-between; gap:3px;
            font-size:10px; line-height:1.25; overflow:hidden; border-left:4px solid var(--linea); }
        .carril .ubic { font-weight:700; font-size:10.5px; }
        .carril .sus { color:var(--texto-suave); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .carril .cant { font-weight:700; }
        .carril.vacio { opacity:.42; }
        .carril.malo { border-color:var(--critico); border-left-color:var(--critico); background:var(--critico-wash); }

        .leyenda { display:flex; flex-wrap:wrap; gap:8px; margin-top:6px; }
        .leyenda span { display:inline-flex; align-items:center; gap:6px; font-size:11.5px; color:var(--texto-suave);
                        border:1px solid var(--linea); border-radius:999px; padding:4px 10px; }
        .leyenda i { width:10px; height:10px; border-radius:3px; display:inline-block; }

        .totales { display:flex; gap:22px; flex-wrap:wrap; margin:14px 0; }
        .totales div { font-size:12px; color:var(--texto-tenue); }
        .totales strong { display:block; font-size:19px; color:var(--texto); }

        .confirma { border:2px solid var(--amber, #e8a94b); border-left-width:6px; border-radius:var(--radius);
                    background:rgba(232,169,75,.12); padding:16px 18px; margin:16px 0; font-size:13px;
                    color:var(--texto); line-height:1.5; }

        .acciones { display:flex; gap:10px; justify-content:flex-end; align-items:center; margin-top:16px; }
        .acciones .mensaje { margin-right:auto; font-size:12.5px; }
        .acciones .mensaje.error { color:var(--critico); }
        .acciones .mensaje.ok { color:var(--petroleo); }
        .acciones button { font-family:inherit; font-size:13px; font-weight:600; padding:10px 20px;
                           border-radius:var(--radius-sm); cursor:pointer; border:1px solid var(--linea);
                           background:var(--bg-panel); color:var(--texto-suave); }
        .acciones button.primario { background:var(--petroleo); border-color:var(--petroleo); color:#06231f; }
        .acciones button.peligro { background:var(--critico); border-color:var(--critico); color:#2a0d10; }
        .acciones button:disabled { opacity:.45; cursor:not-allowed; }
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
            <div>
                <h1>Carga para lentos</h1>
                <p>Carga el stock de una unidad a partir del planograma, revisando paso a paso lo que la máquina necesita.</p>
            </div>
        </div>

        <div class="pasos">
            <div class="paso-chip activo" data-chip="1"><span class="n">1</span> Subir planograma</div>
            <div class="paso-chip" data-chip="2"><span class="n">2</span> Completar lo que falta</div>
            <div class="paso-chip" data-chip="3"><span class="n">3</span> Revisar y confirmar</div>
        </div>

        <!-- ============ PASO 1 ============ -->
        <section class="panel" id="paso-1">
            <h2>Planograma de la unidad</h2>
            <p class="sub">Sube el planograma tal como lo manda operaciones. No hace falta convertirlo a la plantilla: de aquí se saca el carril, la capacidad, la sustancia y el código de barras.</p>
            <div class="fila-form">
                <div>
                    <label for="sel-maquina">Máquina principal (maestra)</label>
                    <select id="sel-maquina"></select>
                    <div class="ruta-estado" id="ruta-estado">Selecciona una máquina para validar su ruta de inventario.</div>
                </div>
                <div>
                    <label>Archivo del planograma (.xlsx / .xls)</label>
                    <div class="zona" id="zona"><div>Arrastra el planograma aquí o haz clic para elegirlo</div><div class="nombre" id="zona-nombre"></div></div>
                    <input type="file" id="archivo" accept=".xlsx,.xls" class="oculto">
                </div>
            </div>
            <div class="acciones">
                <span class="mensaje" id="msg-1"></span>
                <button type="button" class="primario" id="btn-analizar" disabled>Analizar planograma</button>
            </div>
        </section>

        <!-- ============ PASO 2 ============ -->
        <section class="panel oculto" id="paso-2">
            <h2>Lo que la máquina necesita y el planograma no trae</h2>
            <p class="sub">Todo lo marcado en rojo es obligatorio. No se puede continuar hasta que no quede ninguno.</p>

            <div id="alarmas"></div>
            <div class="contador-faltan" id="contador"><span class="cifra" id="contador-cifra">0</span><span id="contador-texto">campos por completar</span></div>

            <h3 style="font-size:13px;margin:18px 0 8px;">Productos · lote y caducidad</h3>
            <div class="scroll-tabla"><table class="datos" id="tabla-productos"></table></div>

            <h3 style="font-size:13px;margin:22px 0 8px;">Carriles · cantidad a cargar</h3>
            <p class="sub" style="margin-bottom:10px;">Viene propuesto a capacidad llena. Puedes bajarlo; no puede pasar de la capacidad del carril.</p>
            <div class="scroll-tabla"><table class="datos" id="tabla-carriles"></table></div>

            <div class="acciones">
                <span class="mensaje" id="msg-2"></span>
                <button type="button" id="btn-volver-1">Volver</button>
                <button type="button" class="primario" id="btn-ver" disabled>Ver cómo va a quedar</button>
            </div>
        </section>

        <!-- ============ PASO 3 ============ -->
        <section class="panel oculto" id="paso-3">
            <h2>Así va a quedar la unidad</h2>
            <p class="sub">Cada recuadro es un carril. El color indica el medicamento; abajo, las unidades que se van a cargar.</p>

            <div class="totales" id="totales"></div>
            <div class="maquina" id="maquina"></div>
            <div class="leyenda" id="leyenda"></div>

            <div class="confirma" id="texto-confirma"></div>

            <div class="acciones">
                <span class="mensaje" id="msg-3"></span>
                <button type="button" id="btn-volver-2">Volver a revisar</button>
                <button type="button" class="peligro" id="btn-cargar">Confirmar y cargar la máquina</button>
            </div>
        </section>

        <!-- ============ RESULTADO ============ -->
        <section class="panel oculto" id="paso-4">
            <h2>Carga terminada</h2>
            <div id="resultado"></div>
            <div class="acciones"><button type="button" class="primario" id="btn-otra">Cargar otra unidad</button></div>
        </section>
    </main>
</div>
<script src="assets/js/comun.js?v=20260914-2"></script>
<script src="assets/js/carga_planograma.js?v=20261221"></script>
</body>
</html>
