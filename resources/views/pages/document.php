<?php
use App\Core\Security;
use App\Services\PageContent;

$theme = isset(PageContent::THEMES[$content['theme']]) ? $content['theme'] : 'azul';
$isPreview = $previewPath !== null;
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= Security::e($content['title']) ?></title>
    <link rel="stylesheet" href="/assets/public-page.css?v=<?= Security::e($version) ?>">
</head>
<body class="page-theme-<?= $theme ?><?= $isPreview ? ' page-preview' : '' ?>">
    <?php if ($isPreview): ?>
    <div class="preview-bar">
        <div><strong>Vista previa móvil</strong><p>Estás viendo el borrador.</p></div>
        <a href="<?= Security::e($previewPath) ?>">Volver al editor</a>
    </div>
    <?php endif; ?>
    <main class="public-page">
        <header class="page-intro">
            <?php if ($content['logo']): ?>
            <img class="page-logo" src="<?= Security::e($content['logo']) ?>" width="84" height="84" alt="">
            <?php endif; ?>
            <h1><?= Security::e($content['title']) ?></h1>
            <?php if ($content['description'] !== ''): ?><p><?= Security::e($content['description']) ?></p><?php endif; ?>
        </header>
        <?php if ($content['buttons']): ?>
        <ul class="page-buttons" aria-label="Enlaces">
            <?php foreach ($content['buttons'] as $button): ?>
            <li><a href="<?= Security::e($button['url']) ?>" rel="noreferrer"><?= Security::e($button['label']) ?><span class="page-button-arrow" aria-hidden="true"></span></a></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php foreach ($content['sections'] as $section): ?>
        <section class="page-section">
            <h2><?= Security::e($section['title']) ?></h2>
            <p><?= Security::e($section['body']) ?></p>
        </section>
        <?php endforeach; ?>
    </main>
</body>
</html>
