<?php
use App\Core\Security;
use App\Services\GitHubReleases;
$check = $_SESSION['release_check'] ?? [];
if (($check['installed'] ?? '') !== $app['version']) $check = [];
?>
<section class="panel">
    <div class="panel-head">
        <h2>Versión instalada</h2>
        <span class="status status-on"><?= Security::e($app['version']) ?></span>
    </div>
    <p><?= str_contains($app['version'], '-beta.') ? 'Recibes avisos de versiones estables y betas.' : 'Solo se muestran versiones estables.' ?></p>
    <p class="muted">Al pulsar el botón, el servidor consulta las últimas 100 publicaciones de GitHub. GitHub verá la IP del servidor. La consulta se reutiliza durante un minuto.</p>
    <form method="post" action="/admin/updates">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <button class="button primary" type="submit">Comprobar en GitHub</button>
    </form>
    <?php if ($check): ?>
        <h3><?= Security::e(match ($check['state']) {
            'new'=>'Nueva versión disponible · '.$check['version'],
            'current'=>'No se encontró una versión más reciente.',
            'empty'=>'Sin publicaciones compatibles con tu canal.',
            'disabled'=>'La consulta requiere allow_url_fopen. Puedes revisar las versiones manualmente.',
            default=>'No se pudo consultar GitHub. Comprueba el acceso a la API y que el repositorio sea público.',
        }) ?></h3>
        <p class="muted">Última consulta · <?= gmdate('Y-m-d H:i', $check['time']) ?> UTC</p>
    <?php endif; ?>
    <p><a target="_blank" rel="noopener noreferrer" href="<?= GitHubReleases::PAGE . (($check['state'] ?? '') === 'new' ? '/tag/v'.Security::e($check['version']) : '') ?>">Ver publicaciones en GitHub ↗</a></p>
    <p>La actualización es manual. Antes de instalar, revisa las notas, verifica el SHA-256 del ZIP y respalda la base de datos, .env, storage/ y public/uploads/.</p>
</section>
