<?php use App\Core\Security; $newAccount=$kind==='signup'; ?>
<section class="panel auth-panel">
<h1><?= $newAccount?'Completa tu registro':'Confirma el cambio de correo' ?></h1>
<?php if ($error): ?><p role="alert"><?= Security::e($error) ?></p><?php endif; ?>
<form class="form" method="post" action="/verify-email">
<input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
<input type="hidden" name="token" value="<?= Security::e($token) ?>">
<?php if($newAccount): ?>
<label>Elige tu contraseña<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
<small>Al menos 12 caracteres y hasta 72 bytes. Evita contraseñas comunes.</small>
<label>Repite la contraseña<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
<label class="personal-check"><input type="checkbox" name="accept_legal" required><span>Acepto las <a href="/legal/terms">condiciones</a> y la <a href="/legal/privacy">política de privacidad</a>.</span></label>
<?php else: ?>
<p>Tu correo cambiará al confirmar con la contraseña vigente. Se cerrarán todas tus sesiones.</p>
<label>Contraseña actual<input name="password" type="password" required autocomplete="current-password"></label>
<?php endif; ?>
<button class="button primary"><?= $newAccount?'Crear cuenta':'Confirmar cambio' ?></button>
</form></section>
