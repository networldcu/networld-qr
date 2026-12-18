<?php
use App\Core\View;
$linkParams = $linkReport === null ? [] : array_filter(
    $linkReport['filters'] + ['link_days'=>$linkReport['days']],
    static fn ($value) => $value !== '' && $value !== 0
);
$showLinks = $linkReport !== null || $linkAllowed || $clickTotals['links'] > 0;
?>
<section class="page-head">
    <div><h1>Estadísticas</h1><p class="muted">Consulta el rendimiento de tus QR dinámicos y enlaces cortos.</p></div>
</section>
<nav class="link-tabs analytics-navigation" aria-label="Secciones de estadísticas">
    <a href="#analitica-qr"><?= View::icon('qr') ?> Códigos QR</a>
    <?php if ($showLinks): ?><a href="#analitica-enlaces"><?= View::icon('link') ?> Enlaces</a><?php endif; ?>
</nav>
<?php require __DIR__ . '/qr-report.php'; ?>
<?php if ($linkReport !== null): ?>
<?php require __DIR__ . '/link-report.php'; ?>
<?php elseif ($showLinks): ?>
<section class="panel" aria-labelledby="analitica-enlaces">
    <h2 id="analitica-enlaces">Estadísticas de enlaces</h2>
    <p><strong><?= number_format($clickTotals['clicks'],0,',','.') ?></strong> <?= $clickTotals['clicks'] === 1 ? 'clic acumulado' : 'clics acumulados' ?>
        en <?= number_format($clickTotals['links'],0,',','.') ?> <?= $clickTotals['links'] === 1 ? 'enlace guardado' : 'enlaces guardados' ?>.</p>
    <p class="muted">El historial diario, los canales y los CSV de enlaces están disponibles si el administrador habilita esa función.</p>
    <?php if ($linkAllowed || $clickTotals['links']): ?><a class="button secondary" href="/enlaces"><?= View::icon('link') ?> Mis enlaces</a><?php endif; ?>
    <a class="button secondary" href="/profile"><?= View::icon('user') ?> Mis permisos</a>
</section>
<?php endif; ?>
