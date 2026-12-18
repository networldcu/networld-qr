<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\AccountSecurity;
use App\Services\Access;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\Mailer;
use App\Services\LegalDocuments;
use PDO;

final class AuthController extends Controller
{
    public function registerForm(): void
    {
        if (!Access::open(Database::connection())) { http_response_code(403); exit('El registro está cerrado.'); }
        $this->render('auth/register',['title'=>'Crear cuenta']);
    }
    public function register(): void
    {
        $db=Database::connection();
        if (!Access::open($db)) { http_response_code(403); exit('El registro está cerrado.'); }
        Security::verifyCsrf();
        try {
            if(!isset($_POST['accept_legal'])) throw new \DomainException('Debes aceptar las condiciones de uso.');
            $email=mb_strtolower(trim((string)($_POST['email']??'')));
            if(!AccountSecurity::allow($db,'signup:'.$email,true)) throw new \DomainException('Espera 15 minutos antes de volver a intentarlo.');
            $identity=Access::identity($_POST,true);
            $docs=LegalDocuments::all();
            $db->beginTransaction();
            if(!Access::open($db,true)) throw new \DomainException('El registro está cerrado.');
            $id=Access::create($db,$identity,'user','pending',Access::defaults($db));
            $db->prepare('UPDATE users SET terms_accepted_at=UTC_TIMESTAMP(),terms_version=?,privacy_accepted_at=UTC_TIMESTAMP(),privacy_version=? WHERE id=?')
                ->execute([$docs['terms']['version'],$docs['privacy']['version'],$id]);
            $token=bin2hex(random_bytes(32));
            $db->prepare('INSERT INTO email_verification_tokens(user_id,token_hash,expires_at) VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 1 DAY)')->execute([$id,hash('sha256',$token)]);
            $db->commit();
            $site=require dirname(__DIR__,2).'/config/app.php';
            Mailer::send($email,'Verifica tu correo','<p><a href="'.Security::e($site['url'].'/verify-email?token='.$token).'">Confirmar correo</a></p><p>Este enlace vence en 24 horas.</p>');
        } catch(\Throwable $e){
            if($db->inTransaction()) $db->rollBack();
            if($e instanceof \DomainException){ $this->flash('warning',$e->getMessage()); $this->redirect('/register'); }
            if((int)$e->getCode()!==23000) error_log('Registro personal: '.$e->getCode());
        }
        $this->flash('success','Si el correo está disponible, revisa tu bandeja de entrada. Si no recibes el mensaje, contacta con el administrador.');
        $this->redirect('/login');
    }

    public function verifyEmail(): void
    {
        $token=(string)($_GET['token']??'');
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) { $this->flash('danger','El enlace de verificación no es válido.'); $this->redirect('/login'); }
        $pdo=Database::connection();
        $stmt=$pdo->prepare('SELECT id,user_id FROM email_verification_tokens WHERE token_hash=? AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $stmt->execute([hash('sha256',$token)]); $row=$stmt->fetch();
        if (!$row) { $this->flash('danger','El enlace venció o ya fue utilizado.'); $this->redirect('/login'); }
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$row['user_id']]);
        $consume=$pdo->prepare('DELETE FROM email_verification_tokens WHERE id=? AND user_id=? AND token_hash=? AND expires_at>UTC_TIMESTAMP()');
        $consume->execute([$row['id'],$row['user_id'],hash('sha256',$token)]);
        if ($consume->rowCount()!==1) {
            $pdo->rollBack();
            $this->flash('danger','El enlace venció o ya fue utilizado.');
            $this->redirect('/login');
        }
        $pdo->prepare("UPDATE users SET status=IF(status='pending','active',status),email_verified_at=UTC_TIMESTAMP() WHERE id=?")->execute([$row['user_id']]);
        $pdo->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$row['user_id']]);
        $pdo->commit();
        $this->flash('success','Correo verificado. Ya puedes iniciar sesión.'); $this->redirect('/login');
    }

    public function loginForm(): void
    {
        if (!empty($_SESSION['user'])) $this->redirect('/dashboard');
        $pdo=Database::connection();
        $this->render('auth/login',['title'=>'Iniciar sesión']);
    }
    public function login(): void
    {
        Security::verifyCsrf(); $email=mb_strtolower($this->post('email')); $password=(string)($_POST['password']??'');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || $password==='') { $this->flash('danger','Credenciales incorrectas.'); $this->redirect('/login'); }
        if (!AccountSecurity::allow(Database::connection(),$email)) {
            $this->flash('warning','Demasiados intentos. Vuelve a intentarlo en 15 minutos.');
            $this->redirect('/login');
        }
        $stmt=Database::connection()->prepare('SELECT u.session_version,u.id,u.email,u.full_name,u.password_hash,u.role,u.status,u.email_verified_at,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.email=? LIMIT 1');
        $stmt->execute([$email]); $user=$stmt->fetch();
        if (!$user || !password_verify($password,$user['password_hash'])) { usleep(250000); $this->flash('danger','Correo o contraseña incorrectos.'); $this->redirect('/login'); }
        $stmt=Database::connection()->prepare('SELECT u.session_version,u.id,u.email,u.full_name,u.password_hash,u.role,u.status,u.email_verified_at,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=? LIMIT 1');$stmt->execute([$user['id']]);$fresh=$stmt->fetch();
        if(!$fresh || $user['session_version']!==$fresh['session_version']) $this->redirect('/login');
        $user=$fresh;
        if ($user['status']==='suspended') { $this->flash('danger','Tu cuenta está suspendida. Contacta con el administrador.'); $this->redirect('/login'); }
        if ($user['status']!=='active' || empty($user['email_verified_at'])) { $this->flash('warning','Debes verificar tu correo antes de iniciar sesión.'); $this->redirect('/login'); }
        AccountSecurity::signedIn(Database::connection(),$email,(int)$user['session_version']); unset($user['password_hash']);
        $_SESSION['user']=$user;
        Database::connection()->prepare('UPDATE users SET last_login_at=UTC_TIMESTAMP() WHERE id=?')->execute([$user['id']]);
        $this->redirect('/dashboard');
    }
    public function logout(): void { Security::verifyCsrf(); $_SESSION=[]; if (ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain']??'',(bool)$p['secure'],(bool)$p['httponly']); } session_destroy(); $this->redirect('/login'); }

    public function forgotForm(): void { $this->render('auth/forgot',['title'=>'Recuperar contraseña']); }
    public function forgot(): void
    {
        Security::verifyCsrf(); $email=mb_strtolower($this->post('email'));
        $this->flash('success','Si existe una cuenta activa con ese correo, recibirás instrucciones para restablecer la contraseña.');
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) {
            $pdo=Database::connection();
            if (AccountSecurity::allow($pdo,$email,true) && ($u=AccountSecurity::issue($pdo,$email))) {
                $token=$u['token'];
                $email=$u['email'];
                $app=require dirname(__DIR__,2).'/config/app.php'; $url=$app['url'].'/reset-password?token='.urlencode($token);
                Mailer::send($email,'Restablece tu contraseña de NETWORLD QR','<p>Hola '.Security::e($u['full_name']).',</p><p><a href="'.Security::e($url).'">Restablecer contraseña</a></p><p>El enlace vence en una hora. Si no solicitaste el cambio, ignora este mensaje.</p>');
            }
        }
        $this->redirect('/forgot-password');
    }
    public function resetForm(): void
    {
        $token=(string)($_GET['token']??'');
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) { $this->flash('danger','Enlace no válido.'); $this->redirect('/forgot-password'); }
        $stmt=Database::connection()->prepare('SELECT id FROM password_reset_tokens WHERE token_hash=? AND expires_at>UTC_TIMESTAMP() LIMIT 1'); $stmt->execute([hash('sha256',$token)]);
        if (!$stmt->fetch()) { $this->flash('danger','El enlace venció o ya fue utilizado.'); $this->redirect('/forgot-password'); }
        $this->render('auth/reset',['title'=>'Nueva contraseña','token'=>$token]);
    }
    public function reset(): void
    {
        Security::verifyCsrf(); $token=$this->post('token'); $password=(string)($_POST['password']??''); $confirm=(string)($_POST['password_confirmation']??'');
        if (strlen($password)<12 || $password!==$confirm) { $this->flash('danger','La contraseña debe tener al menos 12 caracteres y coincidir.'); $this->redirect('/reset-password?token='.urlencode($token)); }
        if (!AccountSecurity::reset(Database::connection(),$token,$password)) {
            $this->flash('danger','El enlace venció o ya fue utilizado.');
            $this->redirect('/forgot-password');
        }
        $this->flash('success','Contraseña actualizada. Ya puedes iniciar sesión.'); $this->redirect('/login');
    }
}
