<?php
/**
 * Plantilla del PDF. Variables: $d (diagnóstico), $meta, $brand, $primary, $accent, $logo,
 * $bookingUrl, $avisoFijo, $e (escape). Todo valor dinámico pasa por $e().
 *
 * @var array<string, mixed> $d
 * @var array{nombre: string, empresa: ?string, created_at: string} $meta
 * @var array<string, mixed> $brand
 * @var callable(mixed): string $e
 */
$delegacion = [
    'ia_sola'         => 'La IA puede hacerlo sola',
    'ia_con_revision' => 'IA con revisión de una persona',
    'humano'          => 'Conviene que lo haga una persona',
];
$area = [
    'atencion_cliente' => 'Atención al cliente',
    'administracion'   => 'Administración',
    'stock_logistica'  => 'Stock, compras y logística',
    'direccion'        => 'Dirección',
];
$fecha = date('d/m/Y', strtotime($meta['created_at']) ?: time());
$para = $meta['empresa'] ? $meta['empresa'] . ' · ' . $meta['nombre'] : $meta['nombre'];
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Diagnóstico preliminar de IA · <?= $e($brand['name']) ?></title>
<style>
    @page { margin: 26mm 16mm 20mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #1B2430; line-height: 1.45; }
    header { position: fixed; top: -21mm; left: 0; right: 0; height: 16mm; border-bottom: 2pt solid <?= $accent ?>; }
    header .brand { font-size: 15pt; font-weight: bold; color: <?= $primary ?>; }
    header .tag { font-size: 8pt; color: #5B6675; }
    header img { height: 13mm; margin-top: -1mm; }
    header .badge { position: absolute; right: 0; top: 2mm; background: <?= $accent ?>; color: #fff; font-size: 8pt; font-weight: bold; padding: 2pt 6pt; }
    footer { position: fixed; bottom: -14mm; left: 0; right: 0; height: 10mm; font-size: 7.5pt; color: #5B6675; border-top: 0.5pt solid #DCE2EA; padding-top: 2mm; }
    footer .pagenum:before { content: counter(page); }
    h1 { font-size: 17pt; color: <?= $primary ?>; margin: 0 0 2mm; }
    h2 { font-size: 12pt; color: <?= $primary ?>; margin: 6mm 0 2mm; border-bottom: 0.5pt solid #DCE2EA; padding-bottom: 1mm; }
    h3 { font-size: 10.5pt; margin: 0 0 1.5mm; }
    .meta { color: #5B6675; font-size: 9pt; margin-bottom: 4mm; }
    .preliminar { border: 1pt solid <?= $accent ?>; background: #FFF6EF; padding: 2.5mm 3mm; font-size: 8.5pt; margin-bottom: 4mm; }
    .nivel { font-size: 11pt; font-weight: bold; }
    .meter td { width: 25%; height: 2.5mm; background: #DCE2EA; }
    .meter td.on { background: <?= $accent ?>; }
    table.meter { width: 60mm; border-collapse: separate; border-spacing: 1.5mm 0; margin: 1.5mm 0 2mm -1.5mm; }
    /* Las oportunidades pueden partirse entre páginas (si no, quedan huecos grandes); el título no queda solo. */
    .opp { border: 0.75pt solid #DCE2EA; padding: 3mm; margin-bottom: 3mm; page-break-inside: auto; }
    .opp h3, .opp .eyebrow, .sub { page-break-after: avoid; }
    .estim, .pills, li, table.riesgos tr { page-break-inside: avoid; }
    h2 { page-break-after: avoid; }
    /* Título + tabla de riesgos juntos: si no entran, pasan enteros a la página siguiente. */
    .bloque { page-break-inside: avoid; }
    .eyebrow { font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #5B6675; font-weight: bold; }
    .pills { margin-top: 1.5mm; }
    .pill { display: inline-block; border: 0.75pt solid #DCE2EA; padding: 0.5pt 5pt; font-size: 8pt; margin-right: 2mm; }
    .deleg { color: <?= $primary ?>; font-weight: bold; margin: 1.5mm 0; }
    .estim { background: #F5F7FA; border-left: 2pt solid <?= $accent ?>; padding: 1.5mm 2.5mm; font-size: 9pt; margin-top: 2mm; }
    .sub { font-weight: bold; font-size: 8.5pt; margin: 2mm 0 0.5mm; }
    ul { margin: 0.5mm 0 1mm 4mm; padding: 0; }
    table.riesgos { width: 100%; border-collapse: collapse; }
    table.riesgos th, table.riesgos td { border: 0.5pt solid #DCE2EA; padding: 1.5mm 2mm; vertical-align: top; text-align: left; font-size: 9pt; }
    table.riesgos th { background: #F5F7FA; }
    table.riesgos th.col-riesgo { width: 40%; }
    .next { border: 1.5pt solid <?= $accent ?>; padding: 3mm; page-break-inside: avoid; }
    .cta { background: <?= $primary ?>; color: #fff; padding: 4mm; margin-top: 5mm; page-break-inside: avoid; }
    .cta h2 { color: #fff; border: 0; margin: 0 0 1.5mm; }
    .cta a { color: #fff; font-weight: bold; }
    .cta .line { margin-top: 2mm; }
    .aviso { font-size: 8pt; color: #5B6675; margin-top: 4mm; }
</style>
</head>
<body>
<header>
    <?php if ($logo !== ''): ?>
        <img src="<?= $e($logo) ?>" alt="<?= $e($brand['name']) ?>">
    <?php else: ?>
        <div class="brand"><?= $e($brand['name']) ?></div>
    <?php endif; ?>
    <div class="tag"><?= $e($brand['tagline']) ?></div>
    <div class="badge">DIAGNÓSTICO PRELIMINAR</div>
</header>
<footer>
    Diagnóstico preliminar generado automáticamente · <?= $e($brand['name']) ?><?= $brand['website'] ? ' · ' . $e($brand['website']) : '' ?> · Página <span class="pagenum"></span>
</footer>

<h1>Diagnóstico preliminar de IA</h1>
<div class="meta">Para: <?= $e($para) ?> · Fecha: <?= $e($fecha) ?></div>

<div class="preliminar">
    <strong>Diagnóstico preliminar.</strong> Se basa solo en las respuestas del formulario. Las cifras son estimaciones con su supuesto, no compromisos de ahorro ni de resultados.
</div>

<div class="nivel">Nivel de madurez digital: <?= (int) $d['nivel_madurez']['nivel'] ?> de 4 · <?= $e($d['nivel_madurez']['etiqueta']) ?></div>
<table class="meter"><tr>
    <?php for ($i = 1; $i <= 4; $i++): ?><td class="<?= $i <= (int) $d['nivel_madurez']['nivel'] ? 'on' : '' ?>"></td><?php endfor; ?>
</tr></table>
<div><?= $e($d['nivel_madurez']['justificacion']) ?></div>

<h2>Resumen</h2>
<p><?= $e($d['resumen']) ?></p>

<h2>3 oportunidades</h2>
<?php foreach ($d['oportunidades'] as $i => $o): ?>
    <div class="opp">
        <div class="eyebrow"><?= (int) $i + 1 ?> · <?= $e($area[$o['area']] ?? $o['area']) ?></div>
        <h3><?= $e($o['titulo']) ?></h3>
        <div><?= $e($o['descripcion']) ?></div>
        <div class="pills">
            <span class="pill">Impacto: <?= $e($o['impacto']) ?></span>
            <span class="pill">Esfuerzo: <?= $e($o['esfuerzo']) ?></span>
        </div>
        <div class="deleg"><?= $e($delegacion[$o['delegacion']] ?? $o['delegacion']) ?></div>
        <div class="sub">Qué necesita</div>
        <ul><?php foreach ($o['que_necesita'] as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul>
        <div class="sub">Cómo se revisa</div>
        <div><?= $e($o['como_se_revisa']) ?></div>
        <div class="estim"><?= $e($o['estimacion']) ?></div>
    </div>
<?php endforeach; ?>

<div class="bloque">
<h2>Riesgos y cómo cuidarlos</h2>
<table class="riesgos">
    <thead><tr><th class="col-riesgo">Riesgo</th><th>Mitigación</th></tr></thead>
    <tbody>
    <?php foreach ($d['riesgos'] as $r): ?>
        <tr><td><?= $e($r['riesgo']) ?></td><td><?= $e($r['mitigacion']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2>Qué queda siempre en manos de una persona</h2>
<ul><?php foreach ($d['queda_en_manos_humanas'] as $h): ?><li><?= $e($h) ?></li><?php endforeach; ?></ul>

<h2>Próximo paso sugerido</h2>
<div class="next">
    <h3><?= $e($d['proximo_paso']['titulo']) ?></h3>
    <div><?= $e($d['proximo_paso']['descripcion']) ?></div>
</div>

<div class="cta">
    <h2>Agendemos una reunión</h2>
    <div>En 30 minutos revisamos este diagnóstico con datos reales de tu negocio y definimos si la primera entrega tiene sentido.</div>
    <?php if ($bookingEmail !== ''): ?>
        <div class="line">Escribinos para coordinar el horario: <a href="<?= $e($bookingUrl) ?>"><?= $e($bookingEmail) ?></a></div>
    <?php elseif ($bookingUrl !== ''): ?>
        <div class="line">Reservá tu horario: <a href="<?= $e($bookingUrl) ?>"><?= $e($bookingUrl) ?></a></div>
    <?php endif; ?>
    <?php if ($brand['contact_email'] && $bookingEmail === ''): ?>
        <div class="line">O escribinos a <?= $e($brand['contact_email']) ?></div>
    <?php endif; ?>
</div>

<div class="aviso"><?= $e($d['aviso']) ?> <?= $e($avisoFijo) ?></div>
</body>
</html>
