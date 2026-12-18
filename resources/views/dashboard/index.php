<section class="page-head"><div><div class="eyebrow">ESPACIO PERSONAL</div><h1>Hola, <?= App\Core\Security::e($user['full_name']) ?></h1></div></section>
<div class="personal-fields">
<section class="panel personal-panel"><h2>Accesos rápidos</h2>
<?php foreach(['/qr/create'=>['qr','Crear un código QR'],'/enlaces'=>['link','Acortar un enlace'],'/paginas'=>['page','Mis páginas'],'/campaigns'=>['campaign','Organizar campañas'],'/analytics'=>['chart','Consultar estadísticas']] as $path=>[$icon,$label]):
if(isset($workspaceAccess[$path])&&!$workspaceAccess[$path])continue; ?>
<a class="personal-tool" href="<?= $path ?>"><?= App\Core\View::icon($icon) ?> <?= $label ?><span>→</span></a>
<?php endforeach; ?></section>
<section class="panel personal-panel"><h2>Uso de la cuenta</h2><?php require dirname(__DIR__).'/usage.php'; ?><a href="/profile">Ver mis permisos →</a></section></div>
