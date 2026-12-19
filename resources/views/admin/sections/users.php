<?php
use App\Core\Security;
use App\Services\Access;
$e=static fn($s)=>Security::e((string)$s);
$open=Access::open(App\Core\Database::connection());
$settings=isset($_GET['defaults']);
$creating=isset($_GET['new']);
$base='/admin?section=users';
?>
<?php if($settings||$creating||$editing):
$record=$settings||$creating?[]:$editing;
$values=$record?:$defaults; ?>
<section class="panel personal-panel">
<div class="panel-head"><h2><?= $settings?'Registro y valores iniciales':($record?'Editar usuario':'Crear usuario') ?></h2><a href="<?= $base ?>">Volver</a></div>
<form class="form" method="post" action="/admin/users/update">
<input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
<input type="hidden" name="action" value="<?= $settings?'defaults':($record?'edit':'create') ?>">
<?php if($settings): ?>
<label class="personal-check"><input type="checkbox" name="registration_open" <?= $open?'checked':'' ?>> Permitir el registro público</label>
<p class="muted">Las altas públicas requieren confirmar el correo o la aprobación manual del administrador. Estos valores solo se aplican a cuentas nuevas. Puedes crear usuarios aunque el registro esté cerrado.</p>
<?php else: ?>
<input type="hidden" name="id" value="<?= (int)($record['id']??0) ?>">
<div class="personal-fields">
<label>Nombre completo<input name="full_name" maxlength="120" required value="<?= $e($record['full_name']??'') ?>"></label>
<label>Correo<input type="email" name="email" required maxlength="190" value="<?= $e($record['email']??'') ?>"></label>
<label>Rol<select name="role"><option value="user">Usuario</option><option value="admin" <?= ($record['role']??'')==='admin'?'selected':'' ?>>Administrador</option></select></label>
<label>Estado<select name="status"><?php foreach(['active'=>'Activo','suspended'=>'Suspendido','pending'=>'Pendiente'] as $key=>$name):
if($key==='pending'&&($record['status']??'')!=='pending')continue; ?><option value="<?= $key ?>" <?= ($record['status']??'')===$key?'selected':'' ?>><?= $name ?></option><?php endforeach; ?></select></label>
<label><?= $record?'Nueva contraseña (opcional)':'Contraseña' ?><input type="password" autocomplete="new-password" minlength="12" maxlength="72" name="password" <?= $record?'':'required' ?>></label>
<label>Confirmar contraseña<input type="password" autocomplete="new-password" name="password_confirmation" <?= $record?'':'required' ?>></label>
</div>
<?php if($record && empty($record['email_verified_at'])): ?><label class="personal-check"><input type="checkbox" name="verified"> He verificado la identidad. Para activar esta cuenta también debo asignarle una contraseña nueva.</label><?php endif; ?>
<p class="muted">Usa una contraseña poco común de al menos 12 caracteres y hasta 72 bytes. Comparte las credenciales por un canal privado. Los administradores tienen acceso completo a la plataforma.</p>
<?php endif; ?>
<h3>Límites de uso</h3>
<p class="muted">Deja el campo vacío para uso ilimitado. El cero impide nuevas altas o detiene el conteo de escaneos. Los enlaces y QR existentes se conservan.</p>
<div class="personal-fields">
<?php foreach(Access::LIMITS as $key=>$name): ?>
<label><?= $name ?><input type="number" name="<?= $key ?>" min="0" max="999999999" placeholder="Sin límite" value="<?= $e($values[$key]??'') ?>"></label>
<?php endforeach; ?>
<label>Historial de QR<select name="history_days"><?php foreach([7,30,90,365] as $day): ?><option <?= $day===$values['history_days']?'selected':'' ?> value="<?= $day ?>"><?= $day ?> días</option><?php endforeach; ?></select></label>
</div>
<h3>Permisos</h3>
<div class="personal-fields">
<?php foreach(Access::RIGHTS+['advanced'=>'Estadísticas avanzadas'] as $key=>$name): ?>
<label class="personal-check"><input type="checkbox" name="<?= $key ?>" <?= ($key==='advanced'?$values['analytics_level']==='advanced':$values[$key])?'checked':'' ?>><?= $name ?></label>
<?php endforeach; ?>
</div>
<div><button class="button primary"><?= $creating?'Crear usuario':'Guardar cambios' ?></button></div>
</form></section>
<?php else: ?>
<section class="panel personal-panel">
<div class="personal-row"><div><h2>Registro <?= $open?'abierto':'cerrado' ?></h2><p class="muted">Configura cómo se incorporan las personas a tu espacio.</p></div><div class="personal-actions">
<a class="button secondary" href="<?= $base ?>&amp;defaults=1">Configurar registro</a>
<a class="button primary" href="<?= $base ?>&amp;new=1">Crear usuario</a></div></div>
<form class="personal-actions" action="/admin" method="get"><input type="hidden" name="section" value="users">
<input aria-label="Buscar usuario" name="q" placeholder="Nombre o correo" value="<?= $e($search) ?>"><button class="button secondary">Buscar</button></form>
<?php foreach(array_slice($users,0,25) as $row): ?>
<div class="personal-row"><div><b><?= $e($row['full_name']) ?></b><div class="muted"><?= $e($row['email']) ?></div></div>
<span><?= $row['role']==='admin'?'Administrador':'Usuario' ?> · <?= ['pending'=>'Pendiente','active'=>'Activo','suspended'=>'Suspendido'][$row['status']] ?></span>
<?php if((int)$row['id']===(int)$currentUser['id']): ?><a href="/profile">Mi perfil</a><?php else: ?><a class="button secondary" href="<?= $base ?>&amp;user_id=<?= (int)$row['id'] ?>">Editar</a><?php endif; ?></div>
<?php endforeach; if(!$users): ?><p>Sin coincidencias.</p><?php endif; ?>
<div class="personal-actions"><?php foreach([-1=>'Anterior',1=>'Siguiente'] as $step=>$text): if($step===-1?$page>1:count($users)>25): ?><a href="<?= $base ?>&amp;page=<?= $page+$step ?>&amp;q=<?= rawurlencode($search) ?>"><?= $text ?></a><?php endif; endforeach; ?></div>
</section>
<?php endif; ?>
