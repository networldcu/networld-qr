<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\AccountSecurity;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\Mailer;
use App\Services\AccountUsage;
use App\Services\Branding;
use App\Services\LinkAccess;

final class AccountController extends Controller
{
    public function profile(): void
    {
        $account=$this->requireAuth();
        $usage=AccountUsage::current(Database::connection(),$account);
        $this->render('account/profile',compact('account','usage')+['title'=>'Mi perfil']);
    }

    public function updateProfile(): void
    {
        $user=$this->requireAuth(); Security::verifyCsrf(); $pdo=Database::connection();
        $name=trim((string)($_POST['full_name']??'')); $email=mb_strtolower(trim((string)($_POST['email']??'')));
        $current=(string)($_POST['current_password']??''); $new=(string)($_POST['new_password']??''); $confirm=(string)($_POST['password_confirmation']??'');
        if($name===''||mb_strlen($name)>120||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>190){$this->flash('danger','Comprueba el nombre y el correo electrónico.');$this->redirect('/profile');}
        $q=$pdo->prepare('SELECT password_hash,email,full_name FROM users WHERE id=?');$q->execute([$user['id']]);$old=$q->fetch();
        if(!$old||!password_verify($current,$old['password_hash'])){$this->flash('danger','La contraseña actual no es correcta.');$this->redirect('/profile');}
        $emailChanged=!hash_equals(mb_strtolower($old['email']),$email);
        if($emailChanged){$q=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');$q->execute([$email,$user['id']]);if($q->fetch()){$this->flash('danger','Ese correo ya está asociado a otra cuenta.');$this->redirect('/profile');}}
        if($new!==''&&(strlen($new)<12||$new!==$confirm)){$this->flash('danger','La nueva contraseña debe tener al menos 12 caracteres y ambas contraseñas deben coincidir.');$this->redirect('/profile');}
        $token=null;
        try{
            $pdo->beginTransaction();
            AccountSecurity::lockProfile($pdo,(int)$user['id'],$old);
            if($emailChanged || $new!=='') AccountSecurity::revoke($pdo,(int)$user['id']);
            if($new!=='')$pdo->prepare('UPDATE users SET full_name=?,email=?,password_hash=? WHERE id=?')->execute([$name,$email,password_hash($new,PASSWORD_DEFAULT),$user['id']]);
            else $pdo->prepare('UPDATE users SET full_name=?,email=? WHERE id=?')->execute([$name,$email,$user['id']]);
            $pdo->prepare('INSERT INTO user_profiles(user_id,display_name) VALUES(?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)')->execute([$user['id'],$name]);
            if($emailChanged){$token=bin2hex(random_bytes(32));$pdo->prepare('UPDATE users SET email_verified_at=NULL WHERE id=?')->execute([$user['id']]);$pdo->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$user['id']]);$pdo->prepare('INSERT INTO email_verification_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))')->execute([$user['id'],hash('sha256',$token)]);}
            $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$user['id'],'account.profile_updated','user',$user['id'],json_encode(['name_changed'=>$name!==$old['full_name'],'email_changed'=>$emailChanged,'password_changed'=>$new!==''])]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR profile] '.$e->getMessage());$this->flash('danger','No se pudieron guardar los cambios.');$this->redirect('/profile');}
        if($emailChanged){$app=require dirname(__DIR__,2).'/config/app.php';$url=$app['url'].'/verify-email?token='.urlencode((string)$token);$body='<p>Hola '.Security::e($name).',</p><p>Confirma tu nueva dirección de correo para continuar utilizando NETWORLD QR.</p><p><a href="'.Security::e($url).'">Verificar correo</a></p><p>El enlace vence en 24 horas.</p>';$sent=Mailer::send($email,'Confirma tu nuevo correo · NETWORLD QR',$body);unset($_SESSION['user']);session_regenerate_id(true);$this->flash($sent?'success':'warning',$sent?'Perfil actualizado. Hemos enviado un enlace de verificación al nuevo correo; tendrás que confirmarlo antes de volver a entrar.':'Perfil actualizado, pero no pudimos enviar el enlace. Contacta con el administrador para verificar el nuevo correo.');$this->redirect('/login');}
        if($new!==''){ $_SESSION['auth_version']++; session_regenerate_id(true); }
        $q=$pdo->prepare('SELECT u.id,u.email,u.full_name,u.role,u.status,u.email_verified_at,u.terms_accepted_at,u.terms_version,u.privacy_accepted_at,u.privacy_version,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=?');$q->execute([$user['id']]);$_SESSION['user']=$q->fetch();
        $this->flash('success','Tu perfil se actualizó correctamente.');$this->redirect('/profile');
    }
}
