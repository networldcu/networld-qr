<section class="panel auth-panel"><h1>Crear cuenta</h1>
<p>Confirma tu correo para empezar a crear códigos.</p>
<form method="post" action="/register" class="form">
<input type="hidden" name="_csrf" value="<?= App\Core\Security::e($csrf) ?>">
<label>Nombre completo<input name="full_name" maxlength="120" required></label>
<label>Correo electrónico<input type="email" name="email" required maxlength="190"></label>
<label hidden aria-hidden="true">Web<input name="website" tabindex="-1" autocomplete="off"></label>
<p class="muted">Te enviaremos un enlace válido durante 24 horas para elegir tu contraseña. Si lo solicitas otra vez, utiliza el último mensaje.</p>
<button class="button primary">Enviar enlace de registro</button></form></section>
