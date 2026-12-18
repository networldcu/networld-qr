<?php
use App\Core\View;
?>
<nav class="link-tabs" aria-label="Enlaces">
    <a href="/enlaces" <?= $requestPath === '/enlaces' ? 'aria-current="page"' : '' ?>><?= View::icon('link') ?> Mis enlaces</a>
<?php if($currentUser['role']==='admin'||$currentUser['can_batches']): ?>    <a href="/enlaces/lotes" <?= $requestPath === '/enlaces/lotes' ? 'aria-current="page"' : '' ?>><?= View::icon('layers') ?> Lotes</a><?php endif; ?>
    <?php if ($features['link_stats'] ?? false): ?>
    <a href="/analytics#analitica-enlaces"><?= View::icon('chart') ?> Estadísticas</a>
    <?php endif; ?>
</nav>
