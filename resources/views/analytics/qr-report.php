<?php
use App\Core\Security;
use App\Core\View;
$qrOptions = array_filter([7,30,90,365], static fn ($days) => $days === 7 || $days <= $historyDays);
if (!in_array($qrDays,$qrOptions,true) && $range > max($qrOptions)) $qrOptions[] = $qrDays;
$selectedOption = in_array($qrDays,$qrOptions,true) ? $qrDays : $range;
?>
<section class="panel analytics-filter" aria-labelledby="analitica-qr">
    <div class="panel-head">
        <div><h2 id="analitica-qr">Códigos QR dinámicos</h2><p class="muted">Escaneos de los últimos <?= $range ?> días.</p></div>
<?php if($currentUser['role']==='admin'||$currentUser['can_export']): ?>        <a class="button secondary" href="/analytics/export?days=<?= $qrDays ?>"><?= View::icon('download') ?> CSV de QR</a><?php endif; ?>
    </div>
    <form method="get" action="/analytics#analitica-qr" class="range-form">
        <?php foreach ($linkParams as $key=>$value): ?>
        <input type="hidden" name="<?= Security::e($key) ?>" value="<?= Security::e((string)$value) ?>">
        <?php endforeach; ?>
        <label for="days">Período</label>
        <select id="days" name="days">
            <?php foreach ($qrOptions as $days): ?>
            <option value="<?= $days ?>" <?= $selectedOption === $days ? 'selected' : '' ?>><?= min($days,max(7,$historyDays)) ?> días</option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button secondary">Aplicar</button>
    </form>
</section>
<div class="stats-grid"><article class="stat-card"><span>Escaneos humanos</span><strong><?= number_format($scans) ?></strong></article><article class="stat-card"><span>Visitantes aproximados diarios acumulados</span><strong><?= number_format($visitors) ?></strong></article><article class="stat-card"><span>Consumo del mes</span><strong><?= number_format($usage) ?><small> / <?= $monthlyLimit===null?'Sin límite':number_format($monthlyLimit) ?></small></strong></article></div>
<?php if($advancedAnalytics): ?><section class="panel advancedAnalytics-report"><div class="panel-head"><div><div class="eyebrow">ANALÍTICA AVANZADA</div><h2>Comparativa con el período anterior</h2><p class="muted">Compara los últimos <?= (int)$range ?> días con el período inmediatamente anterior.</p></div><span class="plan-pill">AVANZADA</span></div><div class="stats-grid four"><article class="stat-card"><span>Período anterior</span><strong><?= number_format((int)$comparison['previous']) ?></strong></article><article class="stat-card"><span>Variación</span><strong><?= $comparison['change']===null?'Sin base previa':(($comparison['change']>0?'+':'').number_format((float)$comparison['change'],1).'%') ?></strong></article><article class="stat-card"><span>Mejor día</span><strong><?= App\Core\Security::e($comparison['best_day']) ?></strong></article><article class="stat-card"><span>Escaneos en mejor día</span><strong><?= number_format((int)$comparison['best_day_scans']) ?></strong></article></div><div class="analytics-columns"><div><h3>Rendimiento por campaña</h3><?php if(!$campaignPerformance): ?><p class="muted">Todavía no hay campañas con escaneos.</p><?php else: foreach($campaignPerformance as $item): ?><div class="metric-row"><span><?= App\Core\Security::e($item['campaign']) ?></span><b><?= number_format((int)$item['scans']) ?></b></div><?php endforeach; endif; ?></div><div><h3>Actividad por hora (UTC)</h3><?php if(!$hourly): ?><p class="muted">Todavía no hay datos suficientes.</p><?php else: foreach($hourly as $item): ?><div class="metric-row"><span><?= str_pad((string)$item['hour'],2,'0',STR_PAD_LEFT) ?>:00</span><b><?= number_format((int)$item['total']) ?></b></div><?php endforeach; endif; ?></div></div><p class="muted small">La variación compara escaneos humanos registrados. Si el período anterior no tiene actividad, se muestra “Sin base previa” porque no existe una comparación porcentual significativa.</p></section><?php else: ?><section class="panel"><div class="panel-head"><div><h2>Informes ampliados</h2><p class="muted">Compara períodos, analiza el rendimiento por campaña y consulta las horas de mayor actividad con el permiso de estadísticas avanzadas.</p></div><span class="plan-pill">AVANZADA</span></div></section><?php endif; ?>
<section class="panel"><div class="panel-head"><div><h2>Evolución de escaneos</h2><p class="muted">Solicitudes humanas registradas por día. Los robots conocidos se excluyen.</p></div></div><?= \App\Services\AnalyticsVisual::trend(array_column($daily,'total','day')) ?></section>
<section class="panel"><div class="panel-head"><div><h2>Visitantes aproximados por día</h2><p class="muted">Visitantes únicos estimados para cada QR durante cada día.</p></div></div><?= \App\Services\AnalyticsVisual::trend(array_column($daily,'visitors','day')) ?></section>
<div class="analytics-columns"><section class="panel"><h2>Dispositivos</h2><?= \App\Services\AnalyticsVisual::distribution($devices) ?></section><section class="panel"><h2>Navegadores</h2><?= \App\Services\AnalyticsVisual::distribution($browsers) ?></section><section class="panel"><h2>Sistemas operativos</h2><?= \App\Services\AnalyticsVisual::distribution($systems) ?></section><section class="panel"><h2>Procedencia</h2><?= \App\Services\AnalyticsVisual::distribution($referrers,true) ?></section></div>
<section class="panel"><h2>QR dinámicos más utilizados</h2><?php if(!$top): ?><p class="muted">Aún no hay códigos dinámicos para analizar.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Código</th><th>Escaneos</th><th></th></tr></thead><tbody><?php foreach($top as $row): ?><tr><td><b><?= App\Core\Security::e($row['name']) ?></b></td><td><?= number_format((int)$row['scans']) ?></td><td><a class="text-button" href="/qr/<?= App\Core\Security::e($row['public_id']) ?>/analytics">Ver estadísticas</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<p class="muted small">Privacidad: no almacenamos direcciones IP completas ni utilizamos cookies de seguimiento. El visitante aproximado se calcula con un hash HMAC temporal por QR y día. Una misma persona puede contarse nuevamente en días distintos. No se muestra ubicación geográfica porque esta instalación no utiliza un servicio de geolocalización.</p>
