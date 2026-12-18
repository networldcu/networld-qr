<?php
use App\Core\Security;
use App\Core\View;
use App\Services\ShortLinks;
$dates = $linkReport['dates'];
$filters = $linkReport['filters'];
$campaigns = $linkReport['campaigns'];
$platformDomains = $linkReport['platformDomains'];
$linkDays = $linkReport['days'];
$series = $linkReport['series'];
$linkQuery = $linkParams + ['days'=>$qrDays];
$charts = [
    ['Clics en enlaces', 'clic', 'clics', $series],
    ['Aperturas desde QR de enlaces', 'escaneo QR', 'escaneos QR', $linkReport['scanSeries']],
];
?>
<section class="panel analytics-filter" aria-labelledby="analitica-enlaces">
    <div class="panel-head">
        <div><h2 id="analitica-enlaces">Estadísticas de enlaces</h2><p class="muted">Actividad entre <?= $dates[0] ?> y <?= $dates[1] ?> UTC.</p></div>
<?php if($currentUser['role']==='admin'||$currentUser['can_export']): ?>        <a class="button secondary" href="/analytics?<?= Security::e(http_build_query($linkQuery + ['export'=>'csv'])) ?>"><?= View::icon('download') ?> CSV de enlaces</a><?php endif; ?>
    </div>
    <?php $filterPath='/analytics#analitica-enlaces'; require dirname(__DIR__) . '/links/filters.php'; ?>
    <?php if (isset($filters['code'])): ?>
    <?php $allLinks = array_diff_key($linkQuery, ['code'=>true]); ?>
    <a class="button secondary" href="/analytics?<?= Security::e(http_build_query($allLinks)) ?>#analitica-enlaces">Ver todos los enlaces</a>
    <?php endif; ?>
</section>
<?php foreach ($charts as [$heading, $singular, $plural, $values]): $peak = max(1, max($values)); $total = array_sum($values); ?>
<section class="panel">
    <div class="panel-head"><div><h2><?= $heading ?></h2><p class="muted"><?= $total ?> <?= $total === 1 ? $singular : $plural ?> en el periodo.</p></div></div>
    <?php if ($plural === 'escaneos QR'): ?>
    <p class="muted">Cuenta las aperturas de los QR creados desde Enlaces con una dirección de seguimiento propia. Los QR que contienen la URL corta suman al contador de clics.</p>
    <?php endif; ?>
    <?= \App\Services\AnalyticsVisual::trend($values) ?>
    <details <?= $linkDays===7?'open':'' ?>><summary>Ver datos diarios</summary>
        <ol class="link-chart">
            <?php foreach($values as $date=>$value): ?>
            <li><time datetime="<?= $date ?>"><?= $date ?></time><progress value="<?= $value ?>" max="<?= $peak ?>" aria-hidden="true"></progress><span><?= $value ?></span></li>
            <?php endforeach; ?>
        </ol>
    </details>
</section>
<?php endforeach; ?>
<section class="panel" id="canales">
    <div class="panel-head"><div><h2>Canales de los enlaces</h2>
        <p class="muted">Los clics se agrupan por UTM, dominio de origen o tráfico directo. Detección de tráfico automático aproximada.</p>
    </div></div>
    <div class="link-meta"><span><b><?= array_sum($series) ?></b> clics totales</span><span><b><?= $linkReport['automated'] ?></b> automáticos detectados</span><span><b><?= $linkReport['unclassified'] ?></b> sin clasificar</span></div>
<?php if($currentUser['role']==='admin'||$currentUser['can_export']): ?>    <div class="link-actions"><a class="button secondary" href="/analytics?<?= Security::e(http_build_query($linkQuery + ['export'=>'channels'])) ?>"><?= View::icon('download') ?> CSV de canales</a></div><?php endif; ?>
    <?php if(!$linkReport['channels']): ?><p class="muted">Todavía no hay clics clasificados para este periodo.</p><?php endif; ?>
    <?= \App\Services\AnalyticsVisual::distribution($linkReport['sourceDistribution'],true) ?>
    <div class="link-list">
        <?php foreach($linkReport['channels'] as $row): ?>
        <article class="link-record">
            <div><h3 class="av-source"><?= \App\Services\AnalyticsVisual::icon($row['source']) ?> <?= Security::e($row['source']?:($row['channel_type']==='utm'?'UTM sin fuente':'Directo o desconocido')) ?></h3>
            <?php $metadata=array_filter([$row['medium'],$row['campaign']],static fn($value)=>$value!==''); ?>
            <?php if($metadata): ?><p class="muted"><?= Security::e(implode(' · ',$metadata)) ?></p><?php endif; ?></div>
            <p class="link-meta"><span><?= (int)$row['clicks'] ?> clics</span><span><?= (int)$row['automated'] ?> automáticos</span></p>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if($linkReport['channelCount']>100): ?><p class="muted">Se muestran hasta 100 combinaciones. El CSV incluye todas.</p><?php endif; ?>
</section>
<section class="panel">
    <h2>Enlaces del periodo</h2>
    <?php if(!$linkReport['links']): ?><p class="muted">No hay enlaces que coincidan.</p><?php endif; ?>
    <?php if($linkReport['linksTruncated']): ?><p class="muted">Se muestran hasta 100 enlaces. El CSV incluye toda la selección.</p><?php endif; ?>
    <div class="link-list">
        <?php foreach($linkReport['links'] as $row): $clicks = (int)$row['period_clicks']; $scans = (int)$row['period_scans']; ?>
        <article class="link-record">
            <div><h3><a href="/enlaces/<?= Security::e($row['code']) ?>"><?= Security::e($row['title']?:$row['code']) ?></a></h3>
                <p class="muted"><?= Security::e(ShortLinks::url($row,$app['url'])) ?></p></div>
            <div>
                <p class="link-meta"><span><b><?= $clicks ?></b> <?= $clicks === 1 ? 'clic' : 'clics' ?> en el periodo</span><span><b><?= (int)$row['clicks'] ?></b> acumulados</span></p>
                <p class="link-meta"><span><b><?= $scans ?></b> <?= $scans === 1 ? 'escaneo QR' : 'escaneos QR' ?> en el periodo</span><span><b><?= (int)$row['total_scans'] ?></b> acumulados</span></p>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
</section>
