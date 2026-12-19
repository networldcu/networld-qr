<?php
use App\Core\Security;
use App\Core\View;
?>
<section class="page-head"><h1>Mi perfil</h1></section>
<div class="profile-grid"><section class="panel"><h2>Uso de la cuenta</h2>
<?php $user=$account; require dirname(__DIR__).'/usage.php'; ?>
<h3>Permisos</h3>
<?php foreach(App\Services\Access::RIGHTS as $key=>$label): ?><p><?= $label ?> · <b><?= $user['role']==='admin'||$user[$key]?'Sí':'No' ?></b></p><?php endforeach; ?>
</section>
    <section class="panel">
        <div class="panel-head"><div><h2 class="icon-label"><?= View::icon('user') ?> Datos personales</h2><p class="muted">Confirma tu contraseña actual para guardar cambios.</p></div></div>
        <form method="post" action="/profile/update" class="form profile-form">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <label>Nombre completo<input type="text" name="full_name" maxlength="120" required value="<?= Security::e($account['full_name']) ?>"></label>
            <label>Correo electrónico<input type="email" name="email" maxlength="190" required value="<?= Security::e($account['email']) ?>"><small>El correo actual seguirá activo hasta que confirmes el nuevo. Para reenviar el enlace, solicita el cambio otra vez.</small></label>
            <div class="profile-divider"></div><h3>Seguridad</h3>
            <label>Contraseña actual<input type="password" name="current_password" autocomplete="current-password" required></label>
            <label>Nueva contraseña <small>Opcional</small><input type="password" name="new_password" minlength="12" autocomplete="new-password"></label>
            <label>Confirmar nueva contraseña<input type="password" name="password_confirmation" minlength="12" autocomplete="new-password"></label>
            <button class="button primary" type="submit">Guardar cambios</button>
        </form>
    </section>
</div>
