<?php use App\Core\Security; ?>
<section class="page-head">
    <div>
        <h1>Mis páginas</h1>
        <p class="muted">Publica un menú, un catálogo breve o una página con tus enlaces.</p>
    </div>
    <?php if ($limit !== 0): ?><a class="button primary" href="/paginas/nueva">Crear página</a><?php endif; ?>
</section>
<section class="panel">
    <div class="panel-head"><div>
        <h2>Páginas guardadas</h2>
        <?php if ($limit === 0): ?>
        <p class="muted">La edición y publicación de páginas no están habilitadas en tu cuenta.</p>
        <?php elseif ($limit === null): ?>
        <p class="muted"><?= $published ?> publicadas · sin límite</p>
        <?php else: ?>
        <p class="muted"><?= $published ?> de <?= $limit ?> publicadas</p>
        <?php endif; ?>
    </div></div>
    <?php if (!$records): ?>
    <p class="muted">Aún no tienes páginas guardadas.</p>
    <?php endif; ?>
    <div class="link-list">
        <?php foreach ($records as $record): $isPublic = $record['published_at'] !== null; ?>
        <article class="link-record">
            <div>
                <h3><a href="/paginas/<?= Security::e($record['public_id']) ?>"><?= Security::e($record['title']) ?></a></h3>
                <p class="link-meta">
                    <span class="status <?= $isPublic ? 'status-on' : 'status-off' ?>"><?= $isPublic ? 'Publicada' : 'Borrador' ?></span>
                    <?php if ($isPublic && $record['revision'] !== $record['published_revision']): ?><span>Cambios pendientes de publicar</span><?php endif; ?>
                </p>
            </div>
            <div class="link-actions">
                <?php if ($isPublic): ?><a class="button secondary" href="/p/<?= Security::e($record['public_id']) ?>" target="_blank" rel="noopener">Abrir página</a><?php endif; ?>
                <a class="button secondary" href="/paginas/<?= Security::e($record['public_id']) ?>"><?= $limit === 0 ? 'Administrar' : 'Editar' ?></a>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="link-pagination" aria-label="Listado de páginas">
        <?php if ($current > 1): ?><a class="button secondary" href="?page=<?= $current - 1 ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $current ?> de <?= $pages ?></span>
        <?php if ($current < $pages): ?><a class="button secondary" href="?page=<?= $current + 1 ?>">Siguiente</a><?php endif; ?>
    </nav>
    <?php endif; ?>
</section>
