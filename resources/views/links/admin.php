<?php
use App\Core\Security;
use App\Core\View;
use App\Services\ShortLinks;
?>
<section class="admin-section-head"><div><h1>Administración de enlaces</h1><p class="muted">Gestiona los enlaces cortos y sus redirecciones.</p></div></section>
<nav class="link-tabs" aria-label="Administración de enlaces">
    <a href="/admin/enlaces" aria-current="page"><?= View::icon('link') ?> Todos los enlaces</a>
    <a href="/admin/enlaces/dominio-predeterminado"><?= View::icon('globe') ?> Dominios compartidos</a>
</nav>
<section class="panel">
    <form class="form link-filter" method="get" action="/admin/enlaces">
        <label>Buscar<input name="q" maxlength="120" value="<?= Security::e($search) ?>"></label>
        <button class="button secondary" type="submit">Buscar</button>
    </form>
    <?php if(!$rows): ?><p class="muted">No hay resultados.</p><?php endif; ?>
    <div class="link-list">
    <?php foreach($rows as $row): ?>
        <article class="link-record">
            <div>
                <h3><?= Security::e($row['title']?:$row['code']) ?></h3>
                <p class="link-public"><?= Security::e(ShortLinks::url($row,$app['url'])) ?></p>
                <p class="muted"><?= Security::e($row['destination']) ?></p>
                <p class="link-meta"><span><?= Security::e($row['email']) ?></span><span><?= (int)$row['clicks'] ?> clics</span><span><?= $row['blocked']?'Bloqueado':($row['status']==='active'?'Activo':'Pausado') ?></span></p>
            </div>
            <form method="post" action="/admin/enlaces/estado">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="link_id" value="<?= (int)$row['id'] ?>">
                <button class="button secondary" name="operation" value="<?= $row['blocked']?'unblock':'block' ?>"><?= $row['blocked']?'Desbloquear':'Bloquear' ?></button>
            </form>
        </article>
    <?php endforeach; ?>
    </div>
    <?php if($page>1 || $hasNext): ?>
    <nav class="link-pagination" aria-label="Páginas de administración de enlaces">
        <?php if($page>1): ?><a class="button secondary" href="?<?= Security::e(http_build_query(['q'=>$search,'page'=>$page-1])) ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $page ?></span>
        <?php if($hasNext): ?><a class="button secondary" href="?<?= Security::e(http_build_query(['q'=>$search,'page'=>$page+1])) ?>">Siguiente</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
