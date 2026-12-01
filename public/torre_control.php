<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;

Auth::requireLogin();
$usuario = Auth::user() ?? [];
$nombreUsuario = trim((string) (($usuario['nombre'] ?? '') . ' ' . ($usuario['apellido'] ?? '')));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MDM - Torre de control</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilo.css?v=20260914-2">
    <style>
        body.torre-control {
            --tc-bg:#F3F6F7; --tc-card:#FFFFFF; --tc-card-2:#F8FAFA; --tc-line:#DDE5E8;
            --tc-muted:#667984; --tc-text:#17252D; --tc-teal:#087E72; --tc-teal-soft:rgba(8,126,114,.10);
            --tc-amber:#A76A08; --tc-amber-soft:rgba(194,124,15,.11); --tc-red:#C54856; --tc-red-soft:rgba(197,72,86,.10);
            --tc-blue:#276FBC; --tc-blue-soft:rgba(39,111,188,.10); --tc-field:#F7F9FA; --tc-hover:#EDF5F4;
            --tc-track:#DFE8EA; --tc-modal:#FFFFFF; --tc-overlay:rgba(18,31,38,.45); --tc-shadow:0 16px 40px rgba(23,37,45,.10);
            color:var(--tc-text); background:radial-gradient(circle at 75% -15%,rgba(8,126,114,.08),transparent 36%),var(--tc-bg);
        }
        body.torre-control.tema-mdm-oscuro {
            --tc-bg:#071018; --tc-card:#0D1922; --tc-card-2:#101F29; --tc-line:#20323D;
            --tc-muted:#8DA2AE; --tc-text:#F1F7F9; --tc-teal:#2CD9BE; --tc-teal-soft:rgba(44,217,190,.12);
            --tc-amber:#F2B84B; --tc-amber-soft:rgba(242,184,75,.13); --tc-red:#FF7180; --tc-red-soft:rgba(255,113,128,.13);
            --tc-blue:#67A8FF; --tc-blue-soft:rgba(103,168,255,.12); --tc-field:#08131B; --tc-hover:#12222C;
            --tc-track:#20313B; --tc-modal:#0E1B24; --tc-overlay:rgba(3,9,13,.76); --tc-shadow:0 25px 70px rgba(0,0,0,.5);
            color:var(--tc-text); background:radial-gradient(circle at 75% -15%,rgba(44,217,190,.09),transparent 35%),var(--tc-bg);
        }
        .principal{min-width:0;padding:24px 26px 40px}
        .tc-top{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}
        .tc-eyebrow{display:flex;align-items:center;gap:8px;color:var(--tc-teal);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.09em;margin-bottom:8px}
        .live-dot{width:7px;height:7px;border-radius:50%;background:var(--tc-teal);box-shadow:0 0 0 0 rgba(44,217,190,.55);animation:pulse 1.8s infinite}
        @keyframes pulse{50%{box-shadow:0 0 0 7px rgba(44,217,190,0)}}
        .tc-top h1{color:var(--tc-text);font-size:25px;margin:0 0 5px}.tc-top p{color:var(--tc-muted);margin:0;font-size:13px}
        .tc-top-actions{display:flex;align-items:center;gap:9px}.clock{text-align:right}.clock strong{display:block;font:600 16px 'JetBrains Mono';color:var(--tc-text)}.clock small{color:var(--tc-muted);font-size:10px;text-transform:uppercase;letter-spacing:.07em}
        .icon-btn,.primary-btn,.ghost-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border-radius:8px;font:600 12px Inter;cursor:pointer;transition:.16s ease}
        .icon-btn{width:38px;height:38px;border:1px solid var(--tc-line);background:var(--tc-card);color:var(--tc-muted)}.icon-btn:hover,.ghost-btn:hover{color:var(--tc-teal);border-color:rgba(44,217,190,.5)}
        .primary-btn{border:1px solid var(--tc-teal);background:var(--tc-teal);color:#06201C;padding:9px 13px}.primary-btn:hover{filter:brightness(1.08)}
        .ghost-btn{border:1px solid var(--tc-line);background:transparent;color:var(--tc-text);padding:9px 13px}.danger-btn{border-color:rgba(255,113,128,.4);color:var(--tc-red)}
        .kpis{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:12px}.kpi{position:relative;overflow:hidden;background:linear-gradient(145deg,var(--tc-card),var(--tc-card-2));border:1px solid var(--tc-line);border-radius:10px;padding:14px 15px}.kpi:after{content:"";position:absolute;right:-12px;bottom:-22px;width:75px;height:75px;border-radius:50%;background:var(--glow,rgba(44,217,190,.06))}.kpi-head{display:flex;align-items:center;justify-content:space-between;color:var(--tc-muted);font-size:10px;text-transform:uppercase;letter-spacing:.06em}.kpi-head svg{width:15px}.kpi-value{font:700 27px 'Space Grotesk';margin:7px 0 3px}.kpi-note{font-size:11px;color:var(--tc-muted)}
        .filters{display:grid;grid-template-columns:minmax(220px,1.5fr) repeat(4,minmax(125px,.7fr)) auto;gap:8px;background:var(--tc-card);border:1px solid var(--tc-line);border-radius:10px;padding:10px;margin-bottom:12px;box-shadow:var(--tc-shadow)}
        .input-shell{position:relative}.input-shell svg{position:absolute;left:11px;top:50%;transform:translateY(-50%);width:15px;color:var(--tc-muted)}
        .filters input,.filters select{width:100%;height:38px;border:1px solid var(--tc-line);border-radius:7px;background:var(--tc-field);color:var(--tc-text);padding:0 11px;font:500 12px Inter}.filters input{padding-left:35px}.filters input:focus,.filters select:focus{outline:none;border-color:var(--tc-teal);box-shadow:0 0 0 3px var(--tc-teal-soft)}
        .workspace{display:grid;grid-template-columns:minmax(430px,1.05fr) minmax(390px,.95fr);gap:12px;align-items:start}.panel{background:var(--tc-card);border:1px solid var(--tc-line);border-radius:10px;overflow:hidden;box-shadow:var(--tc-shadow)}.panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px;border-bottom:1px solid var(--tc-line)}.panel-head h2{color:var(--tc-text);font-size:14px;margin:0}.panel-head small{display:block;color:var(--tc-muted);font-size:10px;margin-top:3px}.count{font:600 11px 'JetBrains Mono';color:var(--tc-muted);background:var(--tc-field);border:1px solid var(--tc-line);border-radius:99px;padding:4px 8px}
        .machine-list{max-height:650px;overflow:auto}.machine-row{display:grid;grid-template-columns:28px minmax(155px,1.3fr) minmax(130px,1fr) 88px 30px;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--tc-line);cursor:pointer;transition:.14s}.machine-row:hover{background:var(--tc-hover)}.machine-row.active{background:var(--tc-teal-soft);box-shadow:inset 3px 0 var(--tc-teal)}
        .status-led{width:9px;height:9px;border-radius:50%;background:var(--tc-teal);box-shadow:0 0 8px rgba(44,217,190,.45)}.status-led.warn{background:var(--tc-amber);box-shadow:0 0 8px rgba(242,184,75,.4)}.status-led.danger{background:var(--tc-red);box-shadow:0 0 8px rgba(255,113,128,.4)}
        .machine-main b{display:block;font-size:12px;color:var(--tc-text);margin-bottom:4px}.machine-main span,.location span{display:block;font-size:10px;color:var(--tc-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.machine-main span{font-family:'JetBrains Mono'}.location b{display:block;font-size:11px;font-weight:600;margin-bottom:4px}.stock-mini{font:600 11px 'JetBrains Mono';color:var(--tc-text)}.stock-mini span{display:block;height:4px;background:var(--tc-track);border-radius:4px;margin-top:5px;overflow:hidden}.stock-mini i{display:block;height:100%;background:var(--tc-teal);border-radius:4px}.machine-row svg{width:15px;color:var(--tc-muted)}
        .detail-empty{padding:70px 30px;text-align:center;color:var(--tc-muted)}.detail-empty svg{width:42px;height:42px;margin-bottom:12px;color:#39505C}.detail{display:none}.detail.visible{display:block}.detail-hero{padding:16px;border-bottom:1px solid var(--tc-line);background:linear-gradient(135deg,rgba(44,217,190,.08),transparent 55%)}.detail-title{display:flex;justify-content:space-between;gap:12px}.detail-title h2{font-size:18px;color:var(--tc-text);margin:0 0 5px}.detail-title p{color:var(--tc-muted);font-size:11px;margin:0}.badges{display:flex;gap:6px;flex-wrap:wrap;margin-top:12px}.badge{display:inline-flex;align-items:center;gap:5px;border-radius:99px;padding:4px 8px;font-size:10px;font-weight:700}.badge.ok{color:var(--tc-teal);background:var(--tc-teal-soft)}.badge.warn{color:var(--tc-amber);background:var(--tc-amber-soft)}.badge.danger{color:var(--tc-red);background:var(--tc-red-soft)}.badge.info{color:var(--tc-blue);background:var(--tc-blue-soft)}
        .tabs{display:flex;padding:0 15px;border-bottom:1px solid var(--tc-line);overflow:auto}.tab{border:0;border-bottom:2px solid transparent;background:transparent;color:var(--tc-muted);font:600 11px Inter;padding:12px 11px;cursor:pointer;white-space:nowrap}.tab.active{color:var(--tc-teal);border-bottom-color:var(--tc-teal)}.tab-content{display:none;padding:15px}.tab-content.active{display:block}
        .info-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}.info-item{background:var(--tc-field);border:1px solid var(--tc-line);border-radius:8px;padding:10px}.info-item label{display:block;color:var(--tc-muted);font-size:9px;text-transform:uppercase;letter-spacing:.05em;margin-bottom:6px}.info-item strong{display:block;font-size:11px;color:var(--tc-text);overflow:hidden;text-overflow:ellipsis}.info-item strong.mono{font-size:10px}
        .section-label{display:flex;align-items:center;justify-content:space-between;margin:16px 0 8px;color:var(--tc-muted);font-size:9px;text-transform:uppercase;letter-spacing:.07em}.request{border:1px solid rgba(103,168,255,.24);background:var(--tc-blue-soft);border-radius:8px;padding:11px}.request-top{display:flex;justify-content:space-between;gap:8px}.avatar{width:30px;height:30px;display:grid;place-items:center;border-radius:50%;background:rgba(103,168,255,.22);color:var(--tc-blue);font-size:10px;font-weight:700}.request-person{display:flex;gap:9px}.request-person b{display:block;font-size:11px}.request-person span,.request p{color:var(--tc-muted);font-size:10px}.request p{margin:9px 0 0;line-height:1.45}.request-actions{display:flex;gap:7px;margin-top:10px}.request-actions button{flex:1}
        .door-box{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--tc-field);border:1px solid var(--tc-line);border-radius:8px;padding:11px;margin-top:9px}.door-state{display:flex;align-items:center;gap:9px}.door-state svg{width:20px;color:var(--tc-teal)}.door-state b{display:block;font-size:11px}.door-state span{font-size:10px;color:var(--tc-muted)}
        .lane-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:6px}.lane{position:relative;border:1px solid var(--tc-line);background:var(--tc-field);border-radius:7px;padding:8px 5px;text-align:center}.lane b{display:block;font:600 10px 'JetBrains Mono';color:var(--tc-muted)}.lane strong{display:block;font:700 15px 'Space Grotesk';margin:4px 0}.lane span{font-size:8px;color:var(--tc-muted)}.lane.low{border-color:rgba(242,184,75,.35)}.lane.low strong{color:var(--tc-amber)}.lane.empty{border-color:rgba(255,113,128,.35)}.lane.empty strong{color:var(--tc-red)}
        .timeline{display:grid;gap:0}.event{display:grid;grid-template-columns:20px 1fr;gap:9px;position:relative;padding-bottom:13px}.event:before{content:"";position:absolute;left:8px;top:18px;bottom:0;border-left:1px solid var(--tc-line)}.event:last-child:before{display:none}.event-dot{width:17px;height:17px;border-radius:50%;display:grid;place-items:center;background:var(--tc-teal-soft);color:var(--tc-teal)}.event-dot svg{width:9px}.event b{display:block;font-size:10px;margin-bottom:2px}.event span{font-size:9px;color:var(--tc-muted)}
        .route-stop{display:grid;grid-template-columns:28px 1fr auto;gap:9px;align-items:center;padding:9px 0;border-bottom:1px solid var(--tc-line)}.route-stop:last-child{border:0}.stop-num{width:25px;height:25px;border-radius:50%;display:grid;place-items:center;background:var(--tc-teal-soft);color:var(--tc-teal);font:600 10px 'JetBrains Mono'}.route-stop b{display:block;font-size:10px}.route-stop span{font-size:9px;color:var(--tc-muted)}.route-stop time{font:500 9px 'JetBrains Mono';color:var(--tc-muted)}
        .toast{position:fixed;right:24px;bottom:24px;z-index:100;display:flex;align-items:center;gap:10px;max-width:370px;background:var(--tc-modal);border:1px solid var(--tc-line);border-radius:9px;padding:12px 14px;box-shadow:var(--tc-shadow);opacity:0;transform:translateY(15px);pointer-events:none;transition:.22s}.toast.show{opacity:1;transform:none}.toast svg{color:var(--tc-teal);width:18px}.toast b{font-size:11px}.toast span{display:block;color:var(--tc-muted);font-size:10px;margin-top:2px}
        .modal-layer{position:fixed;inset:0;z-index:90;display:none;place-items:center;background:var(--tc-overlay);padding:18px}.modal-layer.open{display:grid}.confirm{width:min(440px,100%);background:var(--tc-modal);border:1px solid var(--tc-line);border-radius:12px;box-shadow:var(--tc-shadow);padding:20px}.confirm-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:9px;color:var(--tc-amber);background:var(--tc-amber-soft);margin-bottom:13px}.confirm h3{color:var(--tc-text);margin:0 0 7px;font-size:17px}.confirm p{color:var(--tc-muted);font-size:11px;line-height:1.55;margin:0}.confirm-note{margin:13px 0!important;padding:10px;background:var(--tc-field);border-radius:7px;border:1px solid var(--tc-line)}.confirm-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:16px}
        .empty-results{padding:45px 20px;text-align:center;color:var(--tc-muted);font-size:12px}
        @media(max-width:1180px){.kpis{grid-template-columns:repeat(3,1fr)}.workspace{grid-template-columns:1fr}.machine-list{max-height:430px}}
        @media(max-width:760px){.principal{padding:18px 14px}.tc-top{display:block}.tc-top-actions{margin-top:14px;justify-content:space-between}.filters{grid-template-columns:1fr 1fr}.filters .input-shell{grid-column:1/-1}.kpis{grid-template-columns:1fr 1fr}.machine-row{grid-template-columns:22px 1fr 90px 20px}.location{display:none}.workspace{grid-template-columns:1fr}.info-grid{grid-template-columns:1fr 1fr}.lane-grid{grid-template-columns:repeat(3,1fr)}}
    </style>
</head>
<body class="torre-control">
<div class="app">
    <aside class="sidebar">
        <div class="marca"><img class="marca-logo" src="assets/img/logo.png" alt="MDM"></div>
        <?php require __DIR__ . '/partials/menu.php'; ?>
    </aside>
    <main class="principal">
        <header class="tc-top">
            <div>
                <div class="tc-eyebrow"><span class="live-dot"></span> Operación en tiempo real <span class="badge info">PROTOTIPO</span></div>
                <h1>Torre de control</h1>
                <p>Monitoreo, atención a operadores y control remoto de la red MDM.</p>
            </div>
            <div class="tc-top-actions">
                <div class="clock"><strong id="reloj">--:--:--</strong><small>Centro de México · <?= htmlspecialchars($nombreUsuario ?: 'Operador central') ?></small></div>
                <button class="icon-btn" id="refresh" title="Actualizar"><i data-lucide="refresh-cw"></i></button>
            </div>
        </header>

        <section class="kpis" id="kpis"></section>

        <section class="filters" aria-label="Filtros de máquinas">
            <div class="input-shell"><i data-lucide="search"></i><input id="search" placeholder="Buscar por serie, ubicación, operador o CLUES"></div>
            <select id="filter-region"><option value="">Todas las regiones</option></select>
            <select id="filter-state"><option value="">Todos los estados</option></select>
            <select id="filter-status"><option value="">Cualquier estado</option><option value="online">En línea</option><option value="warning">Con alerta</option><option value="offline">Sin conexión</option></select>
            <select id="filter-priority"><option value="">Todas las prioridades</option><option value="request">Solicitud pendiente</option><option value="stock">Stock crítico</option><option value="maintenance">Mantenimiento vencido</option></select>
            <button class="ghost-btn" id="clear"><i data-lucide="list-filter"></i> Limpiar</button>
        </section>

        <div class="workspace">
            <section class="panel">
                <div class="panel-head"><div><h2>Red de máquinas</h2><small>Selecciona una unidad para operar y consultar su detalle</small></div><span class="count" id="machine-count">0 unidades</span></div>
                <div class="machine-list" id="machine-list"></div>
            </section>
            <section class="panel" id="detail-panel">
                <div class="detail-empty" id="detail-empty"><i data-lucide="mouse-pointer-click"></i><div>Selecciona una máquina para consultar su operación.</div></div>
                <div class="detail" id="detail"></div>
            </section>
        </div>
    </main>
</div>

<div class="modal-layer" id="confirm-layer">
    <div class="confirm" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
        <div class="confirm-icon"><i data-lucide="shield-alert"></i></div>
        <h3 id="confirm-title">Confirmar apertura remota</h3>
        <p id="confirm-copy"></p>
        <p class="confirm-note">Verifica por llamada que el operador se encuentre frente a la máquina. La acción quedará registrada en la bitácora.</p>
        <div class="confirm-actions"><button class="ghost-btn" id="cancel-action">Cancelar</button><button class="primary-btn" id="confirm-action"><i data-lucide="door-open"></i> Autorizar apertura</button></div>
    </div>
</div>
<div class="toast" id="toast"><i data-lucide="circle-check"></i><div><b id="toast-title"></b><span id="toast-copy"></span></div></div>

<script>
const CURRENT_OPERATOR = <?= json_encode($nombreUsuario ?: 'Operador central', JSON_UNESCAPED_UNICODE) ?>;
const machines = [
 {id:1,serial:'MDM-CDMX-0042',name:'UMF 23 Coyoacán',clues:'DFIMB002341',region:'Centro',state:'Ciudad de México',city:'Coyoacán',status:'online',lastSeen:'Hace 18 s',stock:82,lanes:30,request:{name:'Mariana López',role:'Operadora de ruta',initials:'ML',time:'09:41',reason:'Solicita acceso para resurtido programado. Se encuentra frente a la unidad y validó el sello de seguridad.'},maintenance:{last:'18 sep 2026',next:'18 oct 2026',days:14,type:'Preventivo'},route:{name:'Ruta Centro 03',progress:'3 de 7',next:'UMF 15 Benito Juárez'},temp:'18.4 °C',signal:'-62 dBm',version:'v3.8.2',door:'closed',alerts:0},
 {id:2,serial:'MDM-MEX-0118',name:'Centro de Salud Toluca',clues:'MCSSA001284',region:'Centro',state:'Estado de México',city:'Toluca',status:'warning',lastSeen:'Hace 1 min',stock:34,lanes:30,request:{name:'Jorge Ramírez',role:'Técnico de campo',initials:'JR',time:'09:36',reason:'Reporta atoramiento en carril B-04. Solicita apertura para revisión visual.'},maintenance:{last:'21 ago 2026',next:'Vencido · 21 sep',days:42,type:'Correctivo sugerido'},route:{name:'Ruta Valle 08',progress:'5 de 6',next:'Almacén regional'},temp:'20.8 °C',signal:'-79 dBm',version:'v3.8.1',door:'closed',alerts:2},
 {id:3,serial:'MDM-PUE-0076',name:'Hospital Comunitario Atlixco',clues:'PLSSA000731',region:'Centro',state:'Puebla',city:'Atlixco',status:'offline',lastSeen:'Hace 47 min',stock:61,lanes:25,request:null,maintenance:{last:'09 sep 2026',next:'09 oct 2026',days:23,type:'Preventivo'},route:{name:'Ruta Puebla 02',progress:'1 de 5',next:'CS San Andrés'},temp:'Sin lectura',signal:'Sin señal',version:'v3.7.9',door:'unknown',alerts:1},
 {id:4,serial:'MDM-JAL-0204',name:'UMF 34 Guadalajara',clues:'JCIMB004105',region:'Occidente',state:'Jalisco',city:'Guadalajara',status:'online',lastSeen:'Hace 34 s',stock:73,lanes:30,request:{name:'Ana Sofía Torres',role:'Operadora de ruta',initials:'AT',time:'09:28',reason:'Resurtido parcial de medicamentos de alta rotación.'},maintenance:{last:'28 sep 2026',next:'28 oct 2026',days:4,type:'Preventivo'},route:{name:'Ruta GDL 01',progress:'2 de 8',next:'Clínica Zapopan Norte'},temp:'17.9 °C',signal:'-58 dBm',version:'v3.8.2',door:'closed',alerts:0},
 {id:5,serial:'MDM-NLE-0311',name:'Clínica Familiar Monterrey',clues:'NLIMB009812',region:'Norte',state:'Nuevo León',city:'Monterrey',status:'warning',lastSeen:'Hace 2 min',stock:19,lanes:30,request:null,maintenance:{last:'04 sep 2026',next:'04 oct 2026',days:28,type:'Preventivo'},route:{name:'Ruta MTY 04',progress:'4 de 9',next:'UMF Apodaca'},temp:'19.6 °C',signal:'-72 dBm',version:'v3.8.2',door:'closed',alerts:3},
 {id:6,serial:'MDM-OAX-0094',name:'Centro de Salud Oaxaca',clues:'OCSSA003218',region:'Sur',state:'Oaxaca',city:'Oaxaca de Juárez',status:'online',lastSeen:'Hace 51 s',stock:48,lanes:25,request:null,maintenance:{last:'25 sep 2026',next:'25 oct 2026',days:7,type:'Preventivo'},route:{name:'Ruta Valles 05',progress:'6 de 6',next:'Almacén regional'},temp:'18.8 °C',signal:'-68 dBm',version:'v3.8.0',door:'closed',alerts:1},
 {id:7,serial:'MDM-VER-0163',name:'Hospital Regional Xalapa',clues:'VZSSA006752',region:'Golfo',state:'Veracruz',city:'Xalapa',status:'online',lastSeen:'Hace 26 s',stock:91,lanes:30,request:null,maintenance:{last:'30 sep 2026',next:'30 oct 2026',days:2,type:'Preventivo'},route:{name:'Ruta Xalapa 01',progress:'1 de 4',next:'CS Banderilla'},temp:'18.1 °C',signal:'-55 dBm',version:'v3.8.2',door:'closed',alerts:0},
 {id:8,serial:'MDM-CHH-0147',name:'UMF 12 Chihuahua',clues:'CHIMB001488',region:'Norte',state:'Chihuahua',city:'Chihuahua',status:'offline',lastSeen:'Hace 3 h 12 min',stock:27,lanes:25,request:null,maintenance:{last:'12 ago 2026',next:'Vencido · 12 sep',days:51,type:'Revisión urgente'},route:{name:'Ruta Chihuahua 02',progress:'2 de 5',next:'Hospital Norte'},temp:'Sin lectura',signal:'Sin señal',version:'v3.7.8',door:'unknown',alerts:2}
];
let selectedId = 1;
let filtered = machines.slice();
let pendingAction = null;

const esc = value => String(value ?? '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
const statusLabel = s => s === 'online' ? 'En línea' : s === 'warning' ? 'Requiere atención' : 'Sin conexión';
const statusClass = s => s === 'online' ? 'ok' : s === 'warning' ? 'warn' : 'danger';
const icon = name => `<i data-lucide="${name}"></i>`;
function renderIcons(){ if(window.lucide) window.lucide.createIcons(); }

function renderKpis(){
 const online=machines.filter(m=>m.status==='online').length, warnings=machines.filter(m=>m.alerts>0).reduce((n,m)=>n+m.alerts,0), requests=machines.filter(m=>m.request).length, low=machines.filter(m=>m.stock<40).length;
 const data=[['activity','Disponibilidad',Math.round(online/machines.length*100)+'%','Red operativa ahora','rgba(44,217,190,.09)'],['radio','En línea',online+' / '+machines.length,'2 sin comunicación','rgba(103,168,255,.09)'],['triangle-alert','Alertas activas',warnings,'3 requieren prioridad','rgba(255,113,128,.09)'],['headset','Solicitudes',requests,'Esperando atención','rgba(242,184,75,.09)'],['package-open','Desabasto',low,'Unidades bajo 40%','rgba(255,113,128,.09)']];
 document.getElementById('kpis').innerHTML=data.map(x=>`<article class="kpi" style="--glow:${x[4]}"><div class="kpi-head"><span>${x[1]}</span>${icon(x[0])}</div><div class="kpi-value">${x[2]}</div><div class="kpi-note">${x[3]}</div></article>`).join('');
}
function populateFilters(){
 const add=(id,values)=>{const el=document.getElementById(id); values.sort().forEach(v=>el.insertAdjacentHTML('beforeend',`<option value="${esc(v)}">${esc(v)}</option>`));};
 add('filter-region',[...new Set(machines.map(m=>m.region))]); add('filter-state',[...new Set(machines.map(m=>m.state))]);
}
function renderList(){
 const box=document.getElementById('machine-list'); document.getElementById('machine-count').textContent=`${filtered.length} unidade${filtered.length===1?'':'s'}`;
 if(!filtered.length){box.innerHTML='<div class="empty-results">No encontramos máquinas con esos filtros.</div>';return;}
 box.innerHTML=filtered.map(m=>`<article class="machine-row ${m.id===selectedId?'active':''}" data-id="${m.id}">
  <span class="status-led ${m.status==='warning'?'warn':m.status==='offline'?'danger':''}"></span>
  <div class="machine-main"><b>${esc(m.name)}</b><span>${esc(m.serial)}</span></div>
  <div class="location"><b>${esc(m.city)}</b><span>${esc(m.state)} · ${esc(m.region)}</span></div>
  <div class="stock-mini">${m.stock}%<span><i style="width:${m.stock}%;background:${m.stock<25?'var(--tc-red)':m.stock<45?'var(--tc-amber)':'var(--tc-teal)'}"></i></span></div>
  ${icon('chevron-right')}</article>`).join('');
 box.querySelectorAll('.machine-row').forEach(row=>row.addEventListener('click',()=>selectMachine(Number(row.dataset.id)))); renderIcons();
}
function laneData(m){const names=['Paracetamol','Metformina','Losartán','Omeprazol','Atorvastatina','Naproxeno','Amoxicilina','Diclofenaco','Amlodipino','Loratadina'];return Array.from({length:15},(_,i)=>{let qty=(m.id*7+i*3)%11;if(i===4&&m.stock<40)qty=0;return {code:String.fromCharCode(65+Math.floor(i/5))+'-'+String(i%5+1).padStart(2,'0'),qty,name:names[i%names.length]};});}
function renderDetail(m,tab='overview'){
 const detail=document.getElementById('detail'); document.getElementById('detail-empty').style.display='none'; detail.className='detail visible';
 const requestHtml=m.request?`<div class="request"><div class="request-top"><div class="request-person"><div class="avatar">${esc(m.request.initials)}</div><div><b>${esc(m.request.name)}</b><span>${esc(m.request.role)} · ${esc(m.request.time)}</span></div></div><span class="badge info">EN ESPERA</span></div><p>${esc(m.request.reason)}</p><div class="request-actions"><button class="primary-btn" data-door="open">${icon('door-open')} Abrir puerta</button><button class="ghost-btn" data-call>${icon('phone')} Contactar</button></div></div>`:`<div class="request" style="border-color:var(--tc-line);background:var(--tc-field)"><div class="request-person"><div class="avatar" style="background:var(--tc-teal-soft);color:var(--tc-teal)">${icon('check')}</div><div><b>Sin solicitudes pendientes</b><span>La unidad no requiere intervención remota.</span></div></div></div>`;
 const lanes=laneData(m);
 detail.innerHTML=`<div class="detail-hero"><div class="detail-title"><div><h2>${esc(m.name)}</h2><p class="mono">${esc(m.serial)} · ${esc(m.clues)}</p></div><button class="icon-btn" title="Abrir ficha completa">${icon('external-link')}</button></div><div class="badges"><span class="badge ${statusClass(m.status)}">● ${statusLabel(m.status)}</span><span class="badge ${m.stock<40?'warn':'ok'}">${icon('package')} Stock ${m.stock}%</span><span class="badge ${m.maintenance.days>30?'danger':'info'}">${icon('wrench')} ${m.maintenance.days} días desde servicio</span></div></div>
 <div class="tabs"><button class="tab ${tab==='overview'?'active':''}" data-tab="overview">Resumen</button><button class="tab ${tab==='stock'?'active':''}" data-tab="stock">Inventario por carril</button><button class="tab ${tab==='route'?'active':''}" data-tab="route">Ruta y bitácora</button></div>
 <div class="tab-content ${tab==='overview'?'active':''}" data-content="overview"><div class="info-grid"><div class="info-item"><label>Ubicación</label><strong>${esc(m.city)}, ${esc(m.state)}</strong></div><div class="info-item"><label>Última conexión</label><strong>${esc(m.lastSeen)}</strong></div><div class="info-item"><label>Temperatura</label><strong>${esc(m.temp)}</strong></div><div class="info-item"><label>Señal</label><strong class="mono">${esc(m.signal)}</strong></div><div class="info-item"><label>Versión app</label><strong class="mono">${esc(m.version)}</strong></div><div class="info-item"><label>Próximo servicio</label><strong>${esc(m.maintenance.next)}</strong></div></div><div class="section-label"><span>Solicitud de acceso</span><span>${m.request?'1 pendiente':'Al día'}</span></div>${requestHtml}<div class="section-label"><span>Control de puerta</span><span>Acción remota</span></div><div class="door-box"><div class="door-state">${icon(m.door==='open'?'door-open':'door-closed')}<div><b>${m.door==='open'?'Puerta abierta':'Puerta asegurada'}</b><span>${m.door==='open'?'Apertura autorizada; confirma al terminar':'Sensor magnético sin incidencias'}</span></div></div><button class="ghost-btn ${m.door==='open'?'danger-btn':''}" data-door="${m.door==='open'?'close':'open'}">${m.door==='open'?'Registrar cierre':'Abrir'}</button></div></div>
 <div class="tab-content ${tab==='stock'?'active':''}" data-content="stock"><div class="section-label" style="margin-top:0"><span>Existencia por carril</span><span>${lanes.reduce((n,l)=>n+l.qty,0)} piezas · 15 carriles</span></div><div class="lane-grid">${lanes.map(l=>`<div class="lane ${l.qty===0?'empty':l.qty<4?'low':''}" title="${esc(l.name)}"><b>${l.code}</b><strong>${l.qty}</strong><span>${esc(l.name)}</span></div>`).join('')}</div><div class="section-label"><span>Semáforo</span><span><b style="color:var(--tc-red)">Vacío</b> · <b style="color:var(--tc-amber)">Bajo</b> · Disponible</span></div></div>
 <div class="tab-content ${tab==='route'?'active':''}" data-content="route"><div class="info-grid"><div class="info-item"><label>Ruta asignada</label><strong>${esc(m.route.name)}</strong></div><div class="info-item"><label>Progreso</label><strong>${esc(m.route.progress)} paradas</strong></div><div class="info-item"><label>Siguiente punto</label><strong>${esc(m.route.next)}</strong></div></div><div class="section-label"><span>Recorrido del operador</span><span>Hoy</span></div><div><div class="route-stop"><div class="stop-num">1</div><div><b>Almacén regional</b><span>Carga confirmada</span></div><time>07:12</time></div><div class="route-stop"><div class="stop-num">2</div><div><b>${esc(m.name)}</b><span>${m.request?'Atención en curso':'Visita programada'}</span></div><time>${m.request?esc(m.request.time):'10:20'}</time></div><div class="route-stop"><div class="stop-num">3</div><div><b>${esc(m.route.next)}</b><span>Siguiente parada</span></div><time>11:30</time></div></div><div class="section-label"><span>Bitácora reciente</span><span>Auditoría</span></div><div class="timeline"><div class="event"><div class="event-dot">${icon('wifi')}</div><div><b>Telemetría recibida</b><span>${esc(m.lastSeen)} · conexión validada</span></div></div><div class="event"><div class="event-dot">${icon('wrench')}</div><div><b>${esc(m.maintenance.type)}</b><span>${esc(m.maintenance.last)} · servicio registrado</span></div></div><div class="event"><div class="event-dot">${icon('package-check')}</div><div><b>Último resurtido</b><span>28 sep 2026 · 86 piezas ingresadas</span></div></div></div></div>`;
 detail.querySelectorAll('.tab').forEach(btn=>btn.addEventListener('click',()=>renderDetail(m,btn.dataset.tab)));
 detail.querySelectorAll('[data-door]').forEach(btn=>btn.addEventListener('click',()=>openConfirm(m,btn.dataset.door)));
 detail.querySelectorAll('[data-call]').forEach(btn=>btn.addEventListener('click',()=>showToast('Contacto iniciado',`Se abrió el canal con ${m.request.name}.`)));
 renderIcons();
}
function selectMachine(id){selectedId=id;renderList();const m=machines.find(x=>x.id===id);if(m)renderDetail(m);}
function applyFilters(){const q=document.getElementById('search').value.trim().toLowerCase(),region=document.getElementById('filter-region').value,state=document.getElementById('filter-state').value,status=document.getElementById('filter-status').value,priority=document.getElementById('filter-priority').value;filtered=machines.filter(m=>(!q||[m.serial,m.name,m.clues,m.city,m.state,m.request?.name].join(' ').toLowerCase().includes(q))&&(!region||m.region===region)&&(!state||m.state===state)&&(!status||m.status===status)&&(!priority||(priority==='request'&&m.request)||(priority==='stock'&&m.stock<40)||(priority==='maintenance'&&m.maintenance.days>30)));renderList();}
function openConfirm(m,action){pendingAction={m,action};document.getElementById('confirm-title').textContent=action==='open'?'Confirmar apertura remota':'Registrar cierre de puerta';document.getElementById('confirm-copy').textContent=action==='open'?`Se enviará la instrucción de apertura a ${m.serial}. Operador solicitante: ${m.request?.name||'sin solicitud asociada'}.`:`Se registrará la puerta de ${m.serial} como cerrada y se concluirá la atención.`;document.getElementById('confirm-action').innerHTML=action==='open'?`${icon('door-open')} Autorizar apertura`:`${icon('door-closed')} Confirmar cierre`;document.getElementById('confirm-layer').classList.add('open');renderIcons();}
function closeConfirm(){document.getElementById('confirm-layer').classList.remove('open');pendingAction=null;}
function showToast(title,copy){document.getElementById('toast-title').textContent=title;document.getElementById('toast-copy').textContent=copy;const t=document.getElementById('toast');t.classList.add('show');setTimeout(()=>t.classList.remove('show'),3500);}
document.getElementById('confirm-action').addEventListener('click',()=>{if(!pendingAction)return;const {m,action}=pendingAction;m.door=action==='open'?'open':'closed';showToast(action==='open'?'Apertura simulada':'Cierre registrado',action==='open'?`Comando preparado para ${m.serial}. Falta conectar el servicio real.`:`Atención cerrada por ${CURRENT_OPERATOR}.`);closeConfirm();renderDetail(m);});
document.getElementById('cancel-action').addEventListener('click',closeConfirm);document.getElementById('confirm-layer').addEventListener('click',e=>{if(e.target.id==='confirm-layer')closeConfirm()});
['search','filter-region','filter-state','filter-status','filter-priority'].forEach(id=>document.getElementById(id).addEventListener(id==='search'?'input':'change',applyFilters));
document.getElementById('clear').addEventListener('click',()=>{document.getElementById('search').value='';['filter-region','filter-state','filter-status','filter-priority'].forEach(id=>document.getElementById(id).value='');applyFilters();});
document.getElementById('refresh').addEventListener('click',e=>{e.currentTarget.classList.add('spin');showToast('Vista actualizada','Telemetría demostrativa sincronizada hace un momento.');setTimeout(()=>e.currentTarget.classList.remove('spin'),600)});
function tick(){document.getElementById('reloj').textContent=new Intl.DateTimeFormat('es-MX',{hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(new Date())}setInterval(tick,1000);tick();
renderKpis();populateFilters();renderList();selectMachine(selectedId);renderIcons();
</script>
</body>
</html>
