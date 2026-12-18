<?php
use App\Core\Security;
use App\Core\View;
use App\Services\PageContent;
use App\Services\ShortLinks;

$code = $page['public_id'] ?? '';
$pagePath = '/paginas/' . $code;
$canPublish = $url !== null || $limit === null || $published < $limit;
?>
<section class="page-head">
    <div>
        <h1><?= $page ? 'Editar página' : 'Nueva página' ?></h1>
        <p class="muted">La dirección pública se conserva cuando actualizas el contenido.</p>
    </div>
    <div class="link-actions">
        <a class="button secondary" href="/paginas">Volver a Mis páginas</a>
        <?php if ($url !== null): ?><a class="button secondary" href="#publicacion">Ir a publicación</a><?php endif; ?>
    </div>
</section>
<?php if ($warning !== null): ?><div class="alert alert-warning page-editor-warning" role="alert"><?= Security::e($warning) ?></div><?php endif; ?>
<div class="page-editor-layout">
<section class="panel page-editor">
    <h2>Contenido</h2>
    <?php if ($limit === 0): ?>
    <p class="muted">La edición y publicación de páginas no están habilitadas en tu cuenta.</p>
    <?php else: ?>
    <form class="form" id="page-editor-form" action="/paginas/guardar" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="code" value="<?= Security::e($code) ?>">
        <input type="hidden" name="revision" value="<?= (int)($page['revision'] ?? 0) ?>">
        <label>Título<input name="title" required maxlength="100" placeholder="Ej. Menú de la casa" value="<?= Security::e($content['title']) ?>"></label>
        <label>Descripción <small>Opcional</small><textarea name="description" rows="3" maxlength="500"><?= Security::e($content['description']) ?></textarea></label>
        <div class="two-fields">
            <label>Color de la página
                <select name="theme">
                    <?php foreach (PageContent::THEMES as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $content['theme'] === $key ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Logotipo <small>PNG, JPG o WebP de hasta 200 KB</small><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
        </div>
        <?php if ($content['logo']): ?>
        <div class="page-editor-logo">
            <img src="<?= Security::e($content['logo']) ?>" width="56" height="56" alt="Logo del borrador">
            <label class="check-line"><input type="checkbox" name="remove_logo" value="1"> Quitar logotipo</label>
        </div>
        <?php endif; ?>
        <?php foreach ([
            ['sections', 'Secciones', 'Añadir sección', 'Quitar sección', PageContent::MAX_SECTIONS],
            ['buttons', 'Botones', 'Añadir botón', 'Quitar botón', PageContent::MAX_BUTTONS],
        ] as [$group, $label, $add, $remove, $max]):
            $items = $content[$group] ?: [[]];
        ?>
        <fieldset class="plan-link-features page-row-group" data-rows="<?= $group ?>" data-limit="<?= $max ?>">
            <legend><?= $label ?></legend>
            <?php if ($group === 'buttons'): ?><p class="muted small">Puedes enlazar una web, un correo con <code>mailto:</code> o un número con <code>tel:</code>.</p><?php endif; ?>
            <div class="page-row-list" data-row-list>
                <?php foreach ($items as $index => $item): require __DIR__ . '/editor-row.php'; endforeach; ?>
            </div>
            <button class="button secondary" type="button" data-add-row><?= $add ?></button>
            <template data-row-template>
                <?php $index = '__INDEX__'; $item = []; require __DIR__ . '/editor-row.php'; ?>
            </template>
        </fieldset>
        <?php endforeach; ?>
        <div class="link-actions page-editor-actions">
            <button type="submit" class="button secondary" name="operation" value="draft">Guardar borrador</button>
            <button type="submit" class="button secondary" name="operation" value="preview">Guardar y ver en móvil</button>
            <?php if ($canPublish): ?>
            <button type="submit" class="button primary" name="operation" value="publish"><?= $url === null ? 'Publicar página' : 'Publicar cambios' ?></button>
            <?php endif; ?>
        </div>
        <?php if (!$canPublish): ?>
        <p class="muted">Alcanzaste el límite de páginas publicadas. Puedes guardar este borrador y publicar cuando liberes un espacio.</p>
        <?php endif; ?>
    </form>
    <?php endif; ?>
</section>

<aside class="panel page-publish-panel" id="publicacion">
    <h2>Publicación</h2>
    <p class="link-meta">
        <span class="status <?= $url !== null ? 'status-on' : 'status-off' ?>"><?= $url !== null ? 'Publicada' : 'Borrador' ?></span>
    </p>
    <?php if ($url !== null && $page['revision'] !== $page['published_revision']): ?>
    <p class="muted">Hay cambios en el borrador pendientes de publicar.</p>
    <?php endif; ?>
    <?php if ($url === null): ?>
    <p class="muted">Publica la página para obtener una dirección que puedas compartir.</p>
    <?php else: ?>
    <p class="link-public"><a href="<?= Security::e($url) ?>" target="_blank" rel="noopener"><?= Security::e($url) ?></a></p>
    <div class="link-actions">
        <button class="button secondary" type="button" data-copy-url="<?= Security::e($url) ?>" data-copy-success="Dirección copiada." data-copy-fallback="Mantén pulsada la dirección o selecciónala para copiarla.">Copiar dirección</button>
        <a class="button secondary" href="/enlaces?pagina=<?= Security::e($code) ?>"><?= View::icon('link') ?> Crear enlace corto</a>
    </div>
    <p id="link-copy-status" class="link-copy-status" role="status"></p>
    <?php if ($links): ?>
    <h3>Enlaces para esta página</h3>
    <?php foreach ($links as $link): $linkCode = Security::e($link['code']); ?>
    <div class="page-linked-record">
        <a class="link-public" href="/enlaces/<?= $linkCode ?>"><?= Security::e($link['title'] ?: ShortLinks::url($link, $app['url'])) ?></a>
        <div class="link-actions">
            <?php if ($link['can_make_qr'] && $features['qr_from_link']): ?>
            <a class="button secondary" href="/qr/create?enlace=<?= $linkCode ?>"><?= View::icon('qr') ?> Crear QR</a>
            <?php endif; ?>
            <?php if ($features['link_stats']): ?>
            <a class="button secondary" href="/analytics?code=<?= $linkCode ?>#analitica-enlaces"><?= View::icon('chart') ?> Ver estadísticas</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($page): ?>
    <hr>
    <div class="link-actions">
        <a class="button secondary" href="<?= $pagePath ?>/vista-previa">Ver borrador</a>
        <form action="<?= $pagePath ?>/estado" method="post">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <?php if ($url !== null): ?>
            <button type="submit" class="button secondary" name="operation" value="unpublish" onclick="return confirm('¿Despublicar esta página? Su dirección dejará de mostrar contenido hasta que la publiques de nuevo.');">Despublicar</button>
            <?php endif; ?>
            <button type="submit" class="button secondary danger-text" name="operation" value="delete" onclick="return confirm('¿Eliminar definitivamente esta página?');">Eliminar página</button>
        </form>
    </div>
    <?php endif; ?>
</aside>
</div>
<script src="/assets/page-editor.js?v=<?= Security::e($app['version']) ?>" defer></script>
<?php if ($url !== null): ?><script src="/assets/link-copy.js?v=<?= Security::e($app['version']) ?>" defer></script><?php endif; ?>
