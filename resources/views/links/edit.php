<?php
use App\Core\Security;
use App\Core\View;
use App\Services\ShortLinks;
$url=ShortLinks::url($link,$app['url']);
$code=Security::e($link['code']);
?>
<section class="page-head"><div><h1>Editar enlace</h1><p class="muted"><?= Security::e($link['title']?:$link['code']) ?></p></div><a class="button secondary" href="/enlaces">Volver a enlaces</a></section>
<section class="panel">
    <h2>URL corta</h2>
    <div class="link-actions">
        <a class="link-public" href="<?= Security::e($url) ?>" target="_blank" rel="noopener noreferrer"><?= Security::e($url) ?></a>
        <button class="button secondary" type="button" data-copy-url="<?= Security::e($url) ?>"><?= View::icon('copy') ?> Copiar</button>
        <?php if($features['link_stats']): ?><a class="button secondary" href="/analytics?code=<?= $code ?>#analitica-enlaces"><?= View::icon('chart') ?> Ver estadísticas</a><?php endif; ?>
        <?php if($features['qr_from_link'] && $link['status']==='active' && !$link['blocked'] && !$link['expired'] && ($link['hostname']===null || $link['domain_active'])): ?>
        <a class="button secondary" href="/qr/create?enlace=<?= $code ?>"><?= View::icon('qr') ?> Crear QR</a>
        <?php endif; ?>
    </div>
    <p id="link-copy-status" class="link-copy-status" role="status"></p>
    <form class="form link-editor" action="/enlaces/guardar" method="post">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="code" value="<?= $code ?>">
        <?php require __DIR__.'/fields.php'; ?>
        <button type="submit" class="button primary">Guardar cambios</button>
    </form>
</section>
<section class="panel">
    <h2>Disponibilidad</h2>
    <?php if($link['blocked']): ?><p class="muted">Administración bloqueó esta redirección.</p><?php endif; ?>
    <div class="link-actions">
        <form action="/enlaces/<?= $code ?>/estado" method="post">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <button class="button secondary" name="operation" value="<?= $link['status']==='active'?'pause':'activate' ?>">
                <?= $link['status']==='active'?'Pausar enlace':'Activar enlace' ?>
            </button>
        </form>
        <form action="/enlaces/<?= $code ?>/estado" method="post" onsubmit="return confirm('¿Eliminar este enlace? Su URL corta dejará de responder.');">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <button class="button secondary danger-text" name="operation" value="delete">Eliminar enlace</button>
        </form>
    </div>
</section>
<script src="/assets/link-copy.js?v=1.0.0-beta.3" defer></script>
