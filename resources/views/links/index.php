<?php
use App\Core\Security;
use App\Core\View;
use App\Services\ShortLinks;
?>
<section class="page-head"><div><h1>Mis enlaces</h1><p class="muted">Acorta URLs y organiza tus enlaces por campaña.</p></div></section>
<?php require __DIR__.'/nav.php'; ?>
<?php $defaultHost = $platformSettings['hostname']; ?>
<section class="panel" id="nuevo-enlace">
    <div class="panel-head"><div><h2>Acortar enlace</h2><p class="muted"><?= $used ?> de <?= $features['max_links']===null?'ilimitados':(int)$features['max_links'] ?> enlaces utilizados.</p></div></div>
    <?php if ($defaultHost === null): ?>
    <p class="muted">La creación de enlaces está pausada hasta que Administración configure un dominio.</p>
    <?php elseif($features['max_links']===null || $used<(int)$features['max_links']): ?>
    <form class="form link-editor" action="/enlaces/guardar" method="post">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <?php $link = $destinationPage ?? []; require __DIR__.'/fields.php'; ?>
        <p class="muted">Dominio del enlace <strong><?= Security::e($defaultHost) ?></strong></p>
        <button type="submit" class="button primary"><?= View::icon('plus') ?> Crear enlace</button>
    </form>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Enlaces guardados</h2>
    <?php $filterPath='/enlaces'; require __DIR__.'/filters.php'; ?>
    <?php if(!$links): ?><p class="muted">No hay enlaces que coincidan.</p><?php endif; ?>
    <div class="link-list">
        <?php foreach($links as $row):
            $url=ShortLinks::url($row,$app['url']);
            $label=$row['blocked']?'Bloqueado':($row['status']==='paused'?'Pausado':($row['expired']?'Vencido':($row['hostname']!==null && !$row['domain_active']?'Dominio inactivo':'Activo')));
        ?>
        <article class="link-record">
            <div>
                <h3><?= Security::e($row['title']?:$row['code']) ?></h3>
                <p class="link-public"><a href="<?= Security::e($url) ?>" target="_blank" rel="noopener noreferrer"><?= Security::e($url) ?></a></p>
                <p class="muted"><?= Security::e($row['destination']) ?></p>
                <p class="link-meta"><span class="status <?= $label==='Activo'?'status-on':'status-off' ?>"><?= $label ?></span><span><?= (int)$row['clicks'] ?> clics</span>
                    <?php if($row['campaign_name']!==null): ?><span><?= Security::e($row['campaign_name']) ?></span><?php endif; ?></p>
            </div>
            <div class="link-actions">
                <button class="button secondary" type="button" data-copy-url="<?= Security::e($url) ?>"><?= View::icon('copy') ?> Copiar</button>
                <a class="button secondary" href="/enlaces/<?= Security::e($row['code']) ?>"><?= View::icon('edit') ?> Editar</a>
                <?php if($features['qr_from_link'] && $label==='Activo'): ?><a class="button secondary" href="/qr/create?enlace=<?= Security::e($row['code']) ?>"><?= View::icon('qr') ?> Crear QR</a><?php endif; ?>
                <?php if($features['link_stats']): ?><a class="button secondary" href="/analytics?code=<?= Security::e($row['code']) ?>#analitica-enlaces"><?= View::icon('chart') ?> Ver estadísticas</a><?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if($pages>1): ?>
    <nav class="link-pagination" aria-label="Páginas de enlaces">
        <?php if($page>1): ?><a class="button secondary" href="?<?= Security::e(http_build_query($filters+['page'=>$page-1])) ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $page ?> de <?= $pages ?></span>
        <?php if($page<$pages): ?><a class="button secondary" href="?<?= Security::e(http_build_query($filters+['page'=>$page+1])) ?>">Siguiente</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
<p id="link-copy-status" class="link-copy-status" role="status"></p>
<script src="/assets/link-copy.js?v=1.0.0-beta.4" defer></script>
