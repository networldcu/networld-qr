<section class="personal-home"><div><div class="eyebrow"><?= App\Core\Security::e($brand['name']) ?></div>
<h1><?= App\Core\Security::e($brand['title']?:'Tus códigos y enlaces, en un solo lugar') ?></h1>
<p><?= App\Core\Security::e($brand['intro']?:'Crea códigos QR, cambia el destino de tus enlaces y consulta sus estadísticas desde el móvil o el navegador.') ?></p>
<div class="personal-actions"><a class="button primary" href="/login">Iniciar sesión</a>
<?php if($canRegister): ?><a class="button secondary" href="/register">Crear cuenta</a><?php endif; ?></div></div>
<div class="personal-illustration" aria-hidden="true"><?= App\Core\View::icon('qr') ?></div></section>
