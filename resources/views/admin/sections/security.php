<?php use App\Core\Security; use App\Services\Policy; ?>
<section class="panel">
<form class="form" method="post" action="/admin/security">
<input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
<h2>Sesiones</h2>
<p class="muted">Una hora equivale a 3600 segundos. La sesión termina al alcanzar cualquiera de los dos límites. El navegador o el servidor pueden cerrarla antes.</p>
<?php foreach(Policy::SETTINGS as $key=>[$label,$default,$min,$max]): ?>
<?php if($key==='HOURLY_QR'): ?>
<h2>Actividad</h2>
<p class="muted">Los límites por hora se aplican también a administradores y lotes. El máximo de campañas se aplica a usuarios. Al alcanzar el límite por IP se pausa el recuento de ese recurso, pero continúa la redirección.</p>
<?php endif; ?>
<label><?= Security::e($label) ?>
<input required type="number" name="<?= $key ?>" min="<?= $min ?>" max="<?= $max ?>" value="<?= (int)$limits[$key] ?>">
<small>Predeterminado · <?= $default ?></small></label>
<?php endforeach; ?>
<button class="button primary" type="submit">Guardar límites</button>
</form></section>
<section class="panel">
<h2>Dirección que recibe PHP</h2>
<p><code><?= Security::e((string)($_SERVER['REMOTE_ADDR']??'Sin datos')) ?></code></p>
<p class="muted">Esta es la IP de tu petición actual. Compara el resultado desde dos redes distintas para comprobar el proxy. No compartas esta pantalla públicamente.</p>
</section>
