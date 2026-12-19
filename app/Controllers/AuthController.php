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
use App\Services\Policy;
use App\Services\Verification;

final class AuthController extends Controller
{
    public function registerForm(): void
    {
        if (!Access::open(Database::connection())) { http_response_code(403); exit('El registro está cerrado.'); }
        $_SESSION['register_started']=time();
        $this->render('auth/register',['title'=>'Crear cuenta']);
    }
    public function register(): void
    {
        $db=Database::connection();
        if (!Access::open($db)) { http_response_code(403); exit('El registro está cerrado.'); }
        Security::verifyCsrf();
        try {
            $age=time()-($_SESSION['register_started']??0);
            if (!isset($_SESSION['register_started']) || $age<2 || $age>3600 || !empty($_POST['website']))
                throw new \DomainException('Actualiza el formulario e inténtalo de nuevo.');
            unset($_SESSION['register_started']);
            $name=trim((string)($_POST['full_name']??''));
            $email=mb_strtolower(trim((string)($_POST['email']??'')));
            if(!$name||mb_strlen($name)>120||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))
                throw new \DomainException('Revisa el nombre y el correo.');
            if(!AccountSecurity::allow($db,'signup:'.$email,true))
                throw new \DomainException('Espera 15 minutos antes de volver a intentarlo.');
            Verification::signup($db,$name,$email);
        } catch(\DomainException $e){
            $this->flash('warning',$e->getMessage());
            $this->redirect('/register');
        } catch(\Throwable $e){ error_log('Registro: '.$e->getCode()); }
        $this->flash('success','Si el correo está disponible, recibirás un enlace. Para reenviarlo repite el registro. Solo sirve el último enlace.');
        $this->redirect('/login');
    }

    public function verifyEmail(): void
    {
        header('Referrer-Policy: no-referrer');
        $db=Database::connection();
        $post=$_SERVER['REQUEST_METHOD']==='POST';
        if($post) Security::verifyCsrf();
        $token=(string)(($post?$_POST:$_GET)['token']??'');
        $kind=Verification::kind($db,$token);
        if(!$kind){
            $this->flash('warning',Verification::EXPIRED);
            $this->redirect('/login');
        }
        $error='';
        if($post){
            try {
                if($kind==='change' && !AccountSecurity::allow($db,'verify:'.hash('sha256',$token)))
                    throw new \DomainException('Demasiados intentos. Espera 15 minutos.');
                Verification::finish($db,$token,$kind,$_POST);
                $_SESSION=[];
                session_regenerate_id(true);
                $this->flash('success','Correo confirmado. Ya puedes iniciar sesión.');
                $this->redirect('/login');
            } catch(\DomainException $e){ $error=$e->getMessage(); }
            catch(\Throwable $e){ $error='No se pudo completar la operación. Comprueba la disponibilidad del correo.'; error_log('Confirmación: '.$e->getCode()); }
        }
        $this->render('auth/verify',compact('token','kind','error')+['title'=>'Confirmar correo']);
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
        if (!AccountSecurity::matches($user,$password)) { usleep(250000); $this->flash('danger','Correo o contraseña incorrectos.'); $this->redirect('/login'); }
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
        if (!Policy::password($password) || $password!==$confirm) { $this->flash('danger',Policy::PASSWORD); $this->redirect('/reset-password?token='.urlencode($token)); }
        if (!AccountSecurity::reset(Database::connection(),$token,$password)) {
            $this->flash('danger','El enlace venció o ya fue utilizado.');
            $this->redirect('/forgot-password');
        }
        $this->flash('success','Contraseña actualizada. Ya puedes iniciar sesión.'); $this->redirect('/login');
    }
}
