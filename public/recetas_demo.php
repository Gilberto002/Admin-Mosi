<?php
declare(strict_types=1);

/**
 * Hoja de receta para DEMOSTRACIÓN a clientes.
 *
 * Es la hoja de recetas_formales.php desnuda: sin logos, sin médico, sin firma, sin cédula
 * y sin los campos administrativos del formato oficial. Solo lo que hace falta para la
 * demostración -- los medicamentos y el QR -- más unos datos de paciente inventados para
 * que la hoja no se vea vacía.
 *
 * Por qué un archivo aparte y no un modo de recetas_formales.php: esa hoja es el formato
 * oficial con sus casillas de grupo de riesgo, cédula profesional y firma del
 * derechohabiente. Meterle una variante desnuda por dentro obliga a condicionar media
 * plantilla y deja dos documentos legalmente distintos compartiendo código. Separados, el
 * oficial no se toca.
 *
 * Los datos del paciente son fijos y están marcados como prueba a propósito: esta hoja
 * NO documenta una atención real y no debe poder confundirse con una.
 */

require_once dirname(__DIR__) . '/config/bootstrap.php';

use App\Auth\Auth;
use App\Catalogo\ProductoCatalogo;
use App\Database\Connection;
use App\Vending\RecetaFolio;

Auth::requireLogin();

/**
 * Datos de paciente de la demostración. Inventados y dentro de la media de un adulto, para
 * que la hoja se vea como una receta sin afirmar nada de nadie. En un solo sitio para poder
 * cambiarlos sin buscar por la plantilla.
 */
const PACIENTE_DEMO = [
    'nombre' => 'RECETA DEMO',
    'edad' => '35 años',
    'sexo' => 'F',
    'peso' => '68 kg',
    'talla' => '1.62 m',
    'presion' => '118/76 mmHg',
    'pulso' => '72 lpm',
    'temperatura' => '36.5 °C',
];

$loteId = trim((string) ($_GET['lote'] ?? ''));
$foliosDesdeLote = [];
if ($loteId !== '' && preg_match('/^[a-f0-9]{32}$/', $loteId) === 1) {
    $lote = $_SESSION['recetas_prueba_lotes'][$loteId] ?? null;
    if (is_array($lote) && is_array($lote['folios'] ?? null)) {
        $foliosDesdeLote = $lote['folios'];
    }
}

$foliosRaw = $foliosDesdeLote ? implode(',', $foliosDesdeLote) : trim((string) ($_GET['folios'] ?? ''));
$folios = array_values(array_unique(array_filter(array_map(static function (string $folio): string {
    return strtoupper(trim($folio));
}, explode(',', $foliosRaw)), static function (string $folio): bool {
    return preg_match('/^[0-9A-F-]{36}$/', $folio) === 1 || preg_match('/^[0-9]{10}$/', $folio) === 1;
})));
$autoPrint = ($_GET['auto_print'] ?? '') === '1';

$recetas = [];
if ($folios) {
    $pdo = Connection::get();
    ProductoCatalogo::asegurarColumnas($pdo);
    RecetaFolio::asegurarColumnas($pdo);
    $marcadores = implode(',', array_fill(0, count($folios), '?'));
    $stmt = $pdo->prepare(
        "SELECT r.id_receta, COALESCE(r.codigo_receta, CONVERT(varchar(36), r.folio)) AS folio,
                r.id_maquina, r.fecha_creacion,
                m.numero_serie, m.nombre_ubicacion
         FROM vendingm.recetas r
         INNER JOIN vendingm.maquinas m ON m.id_maquina = r.id_maquina
         WHERE UPPER(COALESCE(r.codigo_receta, CONVERT(varchar(36), r.folio))) IN ({$marcadores})
         ORDER BY r.fecha_creacion, r.id_receta"
    );
    $stmt->execute($folios);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $receta) {
        if (!Auth::canAccessMachine($pdo, (int) $receta['id_maquina'])) {
            continue;
        }
        $receta['items'] = [];
        $recetas[(int) $receta['id_receta']] = $receta;
    }

    if ($recetas) {
        $ids = array_keys($recetas);
        $marcadoresIds = implode(',', array_fill(0, count($ids), '?'));
        $stmtItems = $pdo->prepare(
            "SELECT dr.id_receta, m.numero_serie AS numero_serie_maquina, dr.numero_carril,
                    p.nombre AS producto_nombre, p.codigo_barras, p.presentacion,
                    p.sustancia_activa, dr.cantidad_solicitada
             FROM vendingm.detalle_receta dr
             INNER JOIN vendingm.recetas r ON r.id_receta = dr.id_receta
             LEFT JOIN vendingm.maquinas m ON m.id_maquina = COALESCE(dr.id_maquina, r.id_maquina)
             INNER JOIN vendingm.productos p ON p.id_producto = dr.id_producto
             WHERE dr.id_receta IN ({$marcadoresIds})
             ORDER BY dr.id_receta, m.numero_serie, dr.numero_carril"
        );
        $stmtItems->execute($ids);
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $recetas[(int) $item['id_receta']]['items'][] = $item;
        }
    }
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function fechaDemo(mixed $fecha): string
{
    if (!$fecha) {
        return date('d/m/Y');
    }
    try {
        return (new DateTime((string) $fecha))->format('d/m/Y');
    } catch (Throwable) {
        return date('d/m/Y');
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Receta de prueba</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- QR desde el propio servidor: estas hojas se imprimen en sitios sin internet fiable. -->
    <script src="assets/js/vendor/qrcode.min.js"></script>
    <style>
        :root { --vino:#9F1747; --dorado:#B2955C; --texto:#202020; --linea:#2B2B2B; --suave:#6B6B6B; }
        * { box-sizing: border-box; }
        body { margin:0; background:#fff; color:var(--texto); font-family:Arial, Helvetica, sans-serif; }
        .barra { position:sticky; top:0; z-index:10; display:flex; justify-content:center; gap:10px; padding:14px; background:#202020; color:#fff; }
        .barra button, .barra a { border:1px solid rgba(255,255,255,.2); background:#fff; color:#202020; border-radius:7px; padding:10px 18px; text-decoration:none; font:inherit; font-weight:700; font-size:13px; cursor:pointer; }
        .wrap { padding:20px 0 40px; }

        .hoja { position:relative; width:216mm; min-height:279mm; margin:0 auto 26px; padding:14mm 14mm; background:#fff; box-shadow:0 20px 50px rgba(16,22,28,.22); page-break-after:always; display:flex; flex-direction:column; }
        .sello { align-self:flex-start; border:1.4px solid var(--vino); border-radius:3px; padding:1.6mm 3mm; color:var(--vino); font-size:9px; font-weight:800; letter-spacing:.09em; text-transform:uppercase; }
        .titulo { margin:6mm 0 1mm; text-align:center; color:var(--vino); font-size:21px; font-weight:800; text-transform:uppercase; letter-spacing:.02em; }
        .linea-dorada { height:1mm; background:var(--dorado); margin-bottom:6mm; }

        .paciente { display:grid; grid-template-columns:repeat(4, 1fr); gap:2mm; margin-bottom:6mm; }
        .paciente .ancho { grid-column:span 2; }
        .caja { border:1px solid var(--linea); border-radius:2px; padding:1.6mm 2mm; min-height:11mm; }
        .label { display:block; font-size:7px; font-weight:800; text-transform:uppercase; color:#111; margin-bottom:1mm; letter-spacing:.03em; }
        .valor { font-size:11px; font-weight:700; line-height:1.2; }

        .seccion-titulo { font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:var(--vino); margin-bottom:2mm; }
        .medicamentos { border:1px solid var(--linea); border-radius:2px; margin-bottom:6mm; }
        .medicamento { display:grid; grid-template-columns:14mm 1fr 34mm 26mm; gap:2mm; padding:2.6mm 3mm; border-bottom:1px solid var(--linea); align-items:center; }
        .medicamento:last-child { border-bottom:0; }
        .medicamento .n { font-size:13px; font-weight:800; color:var(--vino); text-align:center; }
        .medicamento .nombre { font-size:11px; font-weight:700; line-height:1.25; }
        .medicamento .sustancia { font-size:8.5px; font-weight:400; color:var(--suave); margin-top:.6mm; }
        .medicamento .dato { font-size:9px; font-weight:700; }
        .medicamento .dato small { display:block; font-size:7px; font-weight:800; text-transform:uppercase; color:#111; }
        .mono { font-family:"Courier New", monospace; }

        /* Mismo bloque que la receta de vending de medicalcenter: el rótulo sobre el QR. */
        .pie { margin-top:auto; display:grid; grid-template-columns:1fr 54mm; gap:5mm; align-items:end; }
        .qr-bloque { border:1px solid var(--linea); border-radius:2px; padding:3mm 2mm; display:flex; flex-direction:column; align-items:center; gap:2mm; text-align:center; }
        .qr-bloque .rotulo { font-size:9px; font-weight:800; text-transform:uppercase; color:var(--vino); line-height:1.15; }
        .qr-bloque .folio { font-family:"Courier New", monospace; font-size:13px; font-weight:800; letter-spacing:2px; }
        .qr-caja canvas, .qr-caja img { display:block; width:34mm; height:34mm; image-rendering:pixelated; }
        .nota { font-size:8.5px; color:var(--suave); line-height:1.5; }
        .nota b { color:var(--texto); }

        .vacio { width:216mm; margin:0 auto; padding:40px; text-align:center; color:#777; font-size:14px; }

        @media print {
            .barra { display:none; }
            .wrap { padding:0; }
            .hoja { width:auto; min-height:auto; margin:0; padding:12mm; box-shadow:none; }
            @page { size:letter; margin:0; }
        }
    </style>
</head>
<body>
<div class="barra">
    <button type="button" onclick="window.print()">Imprimir</button>
    <a href="receta_nueva.php">Volver</a>
</div>

<div class="wrap">
<?php if (!$recetas): ?>
    <div class="vacio">No hay recetas que mostrar. Genera un lote de prueba desde "Receta nueva".</div>
<?php else: ?>
    <?php $idx = 0; foreach ($recetas as $receta): $idx++;
        $folio = strtoupper((string) $receta['folio']);
        $qrId = 'qr-' . $idx;
    ?>
    <article class="hoja">
        <span class="sello">Receta de prueba · demostración</span>
        <h1 class="titulo">Receta de medicamentos</h1>
        <div class="linea-dorada"></div>

        <section class="paciente">
            <div class="caja ancho"><span class="label">Paciente</span><div class="valor"><?= h(PACIENTE_DEMO['nombre']) ?></div></div>
            <div class="caja"><span class="label">Edad</span><div class="valor"><?= h(PACIENTE_DEMO['edad']) ?></div></div>
            <div class="caja"><span class="label">Sexo</span><div class="valor"><?= h(PACIENTE_DEMO['sexo']) ?></div></div>
            <div class="caja"><span class="label">Peso</span><div class="valor"><?= h(PACIENTE_DEMO['peso']) ?></div></div>
            <div class="caja"><span class="label">Talla</span><div class="valor"><?= h(PACIENTE_DEMO['talla']) ?></div></div>
            <div class="caja"><span class="label">Presión arterial</span><div class="valor"><?= h(PACIENTE_DEMO['presion']) ?></div></div>
            <div class="caja"><span class="label">Pulso</span><div class="valor"><?= h(PACIENTE_DEMO['pulso']) ?></div></div>
            <div class="caja"><span class="label">Temperatura</span><div class="valor"><?= h(PACIENTE_DEMO['temperatura']) ?></div></div>
            <div class="caja"><span class="label">Fecha</span><div class="valor"><?= h(fechaDemo($receta['fecha_creacion'])) ?></div></div>
            <div class="caja ancho"><span class="label">Módulo</span><div class="valor"><?= h($receta['nombre_ubicacion'] ?: $receta['numero_serie']) ?></div></div>
        </section>

        <div class="seccion-titulo">Medicamentos</div>
        <section class="medicamentos">
            <?php if (!$receta['items']): ?>
                <div class="medicamento"><div class="n">—</div><div class="nombre">Sin medicamentos registrados.</div><div></div><div></div></div>
            <?php else: ?>
                <?php foreach ($receta['items'] as $n => $item): ?>
                    <div class="medicamento">
                        <div class="n"><?= $n + 1 ?></div>
                        <div>
                            <div class="nombre"><?= h($item['producto_nombre'] ?: 'Sin nombre') ?></div>
                            <?php if (trim((string) ($item['sustancia_activa'] ?? '')) !== '' || trim((string) ($item['presentacion'] ?? '')) !== ''): ?>
                                <div class="sustancia"><?= h(trim(($item['sustancia_activa'] ?? '') . ' ' . ($item['presentacion'] ?? ''))) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="dato mono"><small>Código</small><?= h($item['codigo_barras'] ?: '—') ?></div>
                        <div class="dato"><small>Cantidad</small><?= h($item['cantidad_solicitada'] ?: 1) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <footer class="pie">
            <p class="nota">
                <b>Hoja de prueba.</b> Los datos del paciente son ficticios y esta hoja no documenta
                una atención médica. Sirve para demostrar el circuito de surtido en el módulo.<br>
                Folio <span class="mono"><?= h($folio) ?></span> · Módulo <?= h($receta['numero_serie']) ?>
            </p>
            <div class="qr-bloque">
                <span class="rotulo">Surta su medicamento aquí</span>
                <div class="qr-caja" id="<?= h($qrId) ?>"></div>
                <span class="folio"><?= h($folio) ?></span>
            </div>
        </footer>
    </article>
    <script>
        (function () {
            // Folio completo: la cabina lo resuelve por coincidencia exacta y nunca cae en
            // el emparejado por sufijo, que puede responder "Codigo de receta ambiguo".
            new QRCode(document.getElementById(<?= json_encode($qrId) ?>), {
                text: <?= json_encode($folio) ?>,
                width: 300,
                height: 300,
                colorDark: '#111111',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        })();
    </script>
    <?php endforeach; ?>
<?php endif; ?>
</div>

<?php if ($autoPrint && $recetas): ?>
<script>
    // Tras el render de todos los QR, no antes: si se imprime con los recuadros vacíos
    // sale una hoja inservible.
    window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 350); });
</script>
<?php endif; ?>
</body>
</html>
