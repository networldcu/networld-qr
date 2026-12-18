<section class="panel auth-panel"><h1>Crear cuenta</h1>
<p>Confirma tu correo para empezar a crear códigos.</p>
<form method="post" action="/register" class="form">
<input type="hidden" name="_csrf" value="<?= App\Core\Security::e($csrf) ?>">
<label>Nombre completo<input name="full_name" maxlength="120" required></label>
<label>Correo electrónico<input type="email" name="email" required maxlength="190"></label>
<label>Contraseña de 12 caracteres o más<input type="password" autocomplete="new-password" minlength="12" maxlength="72" name="password" required></label>
<label>Repite la contraseña<input type="password" autocomplete="new-password" name="password_confirmation" required></label>
<label class="personal-check"><input type="checkbox" name="accept_legal" required><span>Acepto las <a href="/legal/terms">condiciones</a> y la <a href="/legal/privacy">política de privacidad</a>.</span></label>
<button class="button primary">Registrarme</button></form></section>
