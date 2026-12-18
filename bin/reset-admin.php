#!/usr/bin/env php
<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class)use($root){
    if(str_starts_with($class,'App\\')) require $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
if($argc!==2 || !filter_var($argv[1],FILTER_VALIDATE_EMAIL)){
    fwrite(STDERR,"Uso: php bin/reset-admin.php correo@example.org\n");
    exit(1);
}
App\Core\Environment::load($root.'/.env');
$db=App\Core\Database::connection();
$db->beginTransaction();
$q=$db->prepare("SELECT id FROM users WHERE email=? AND role='admin' AND status<>'suspended' FOR UPDATE");
$q->execute([$argv[1]]);
$id=(int)$q->fetchColumn();
if(!$id){$db->rollBack();fwrite(STDERR,"No se encontró un administrador habilitado.\n");exit(1);}
$password=bin2hex(random_bytes(18));
$db->prepare("UPDATE users SET password_hash=?,status='active',email_verified_at=UTC_TIMESTAMP() WHERE id=?")->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
$db->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$id]);
App\Services\AccountSecurity::revoke($db,$id);
App\Services\ShortLinks::audit($db,$id,'cli.admin_password_reset','user',$id);
$db->commit();
echo "Cambia esta contraseña desde Mi perfil al entrar.\n$password\n";
