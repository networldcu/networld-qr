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
        if(!AccountSecurity::allow($pdo,'profile:'.$user['id'])||!$old||!password_verify($current,$old['password_hash'])){$this->flash('danger','La contraseña actual no es correcta.');$this->redirect('/profile');}
        $emailChanged=!hash_equals(mb_strtolower($old['email']),$email);
        if($emailChanged){$q=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');$q->execute([$email,$user['id']]);if($q->fetch()){$this->flash('danger','Ese correo ya está asociado a otra cuenta.');$this->redirect('/profile');}}
        if($new!==''&&(!\App\Services\Policy::password($new)||$new!==$confirm)){$this->flash('danger',\App\Services\Policy::PASSWORD);$this->redirect('/profile');}
        $token=null;
        try{
            $pdo->beginTransaction();
            AccountSecurity::lockProfile($pdo,(int)$user['id'],$old);
            if($new!=='') AccountSecurity::revoke($pdo,(int)$user['id']);
            if($new!=='')$pdo->prepare('UPDATE users SET full_name=?,email=?,password_hash=? WHERE id=?')->execute([$name,$old['email'],password_hash($new,PASSWORD_DEFAULT),$user['id']]);
            else $pdo->prepare('UPDATE users SET full_name=?,email=? WHERE id=?')->execute([$name,$old['email'],$user['id']]);
            $pdo->prepare('INSERT INTO user_profiles(user_id,display_name) VALUES(?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)')->execute([$user['id'],$name]);
            if($emailChanged){
                if(!\App\Services\Policy::take($pdo,'mail-change:'.$user['id'],5,3600)) throw new \DomainException('Vuelve a intentarlo en una hora.');
                $token=\App\Services\Verification::change($pdo,(int)$user['id'],$email);
            }
            $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$user['id'],'account.profile_updated','user',$user['id'],json_encode(['name_changed'=>$name!==$old['full_name'],'email_change_requested'=>$emailChanged,'password_changed'=>$new!==''])]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR profile] '.$e->getCode());$this->flash('danger','No se pudieron guardar los cambios.');$this->redirect('/profile');}
        if($new!==''){ $_SESSION['auth_version']++; session_regenerate_id(true); }
        if($emailChanged){
            $sent=\App\Services\Verification::send($email,$token);
            $message=$sent?'Confirma el cambio en el nuevo correo con tu contraseña vigente. El correo anterior sigue activo.':'No se pudo enviar el enlace. Tu correo anterior sigue activo. Reintenta el cambio.';
            $this->flash($sent?'success':'warning',$message);
            $this->redirect('/profile');
        }
        $q=$pdo->prepare('SELECT u.id,u.email,u.full_name,u.role,u.status,u.email_verified_at,u.terms_accepted_at,u.terms_version,u.privacy_accepted_at,u.privacy_version,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=?');$q->execute([$user['id']]);$_SESSION['user']=$q->fetch();
        $this->flash('success','Tu perfil se actualizó correctamente.');$this->redirect('/profile');
    }
}
