<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Security;
use App\Services\Installation;
use App\Services\ShortLinks;
use DomainException;

final class InstallController
{
    public function run(string $root): void
    {
        header('Cache-Control: no-store');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        $checks=Installation::checks($root);
        $available=!in_array(false,$checks,true);
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if (!in_array($method,['GET','POST'],true)) {
            http_response_code(405);
            header('Allow: GET, POST');
            return;
        }
        $legacy=$root.'/storage/install.key';
        $key='';
        $codePath='storage/instalacion.txt';
        $notice='';
        if ($available) {
            if (!file_exists($root.'/'.$codePath) && is_file($legacy) && !is_link($legacy)) {
                $previous=@file_get_contents($legacy);
                if ($previous===false) $notice='PHP no puede leer la clave anterior. Se utilizará un código nuevo.';
                elseif (strlen(trim($previous))<32) $notice='La clave anterior está incompleta. Se utilizará un código nuevo.';
                else { $key=trim($previous); $codePath='storage/install.key'; }
            }
            if ($key==='') $key=Installation::ownershipCode($root);
        }
        $ready=$key!=='';
        session_name('NWPERSONALINSTALL');
        ini_set('session.use_strict_mode','1');
        session_set_cookie_params([
            'httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off',
            'samesite'=>'Lax','path'=>'/install',
        ]);
        session_start();
        $authorized=$ready && ($_SESSION['install_until']??0)>time() && hash_equals(hash('sha256',$key),(string)($_SESSION['install_authorized']??''));
        if (!$authorized) unset($_SESSION['install_database']);
        $error=null;$done=false;
        if ($method==='POST' && $available && $ready) {
            Security::verifyCsrf();
            try {
                $action=(string)($_POST['action']??'');
                if ($action==='authorize') {
                    $submitted=trim((string)($_POST['install_key']??''));
                    if (!hash_equals($key,$submitted)) throw new DomainException('El código no coincide. Copia el contenido del archivo de esta instalación.');
                    session_regenerate_id(true);
                    $_SESSION['install_until']=time()+1200;
                    $_SESSION['install_authorized']=hash('sha256',$key);
                    $authorized=true;
                } elseif (!$authorized) {
                    throw new DomainException('Confirma el código de esta instalación.');
                } elseif ($action==='database') {
                    unset($_SESSION['install_database']);
                    $database=$this->database();
                    Installation::checkDatabase($database,isset($_POST['create_database']));
                    $_SESSION['install_database']=$database;
                } elseif ($action==='back') {
                    unset($_SESSION['install_database']);
                } elseif ($action==='install' && isset($_SESSION['install_database'])) {
                    [$site,$admin]=$this->siteAndAdmin();
                    Installation::complete($root,$_SESSION['install_database'],$site,$admin);
                    $_SESSION=[];
                    session_destroy();
                    $done=true;
                }
            } catch (DomainException|\InvalidArgumentException $failure) {
                $error=$failure->getMessage();
            } catch (\Throwable $failure) {
                error_log('[NETWORLD QR instalador] '.$failure->getCode());
                $error='No se pudo completar el paso. Revisa la conexión y los permisos de la base.';
            }
        }
        $credentials=$_SESSION['install_database']??null;
        $csrf=$done?'':Security::csrfToken();
        $defaultUrl='https://'.($_SERVER['HTTP_HOST']??'');
        $step=$done?4:(!$authorized?1:(!$credentials?2:3));
        require $root.'/resources/views/install/index.php';
    }

    private function database(): array
    {
        $host=trim((string)($_POST['db_host']??''));
        $db=trim((string)($_POST['db_name']??''));
        $port=filter_var($_POST['db_port']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        $user=trim((string)($_POST['db_user']??''));
        $password=(string)($_POST['db_password']??'');
        if (!preg_match('/^[A-Za-z0-9._:\[\]-]{1,253}$/D',$host) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$db)
            || $port===false || $user==='' || strlen($user)>128 || strpos($user,"\0")!==false || strlen($password)>1024 ||
            strpos($password,"\0")!==false) {
            throw new DomainException('Revisa el servidor, el puerto y las credenciales.');
        }
        return ['host'=>$host,'port'=>$port,'database'=>$db,'username'=>$user,'password'=>$password];
    }

    private function siteAndAdmin(): array
    {
        $name=trim((string)($_POST['site_name']??''));
        $url=rtrim(trim((string)($_POST['site_url']??'')),'/');
        $zone=trim((string)($_POST['timezone']??'UTC'));
        $admin=trim((string)($_POST['admin_name']??''));
        $email=mb_strtolower(trim((string)($_POST['admin_email']??'')));
        $password=(string)($_POST['admin_password']??'');
        ShortLinks::primaryAuthority($url);
        if ($name===''||mb_strlen($name)>80||!in_array($zone,\DateTimeZone::listIdentifiers(),true)||
            $admin===''||mb_strlen($admin)>120||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)||
            strlen($password)<12||strlen($password)>72||strpos($password,"\0")!==false||
            $password!==($_POST['admin_confirmation']??'')) {
            throw new DomainException('Revisa la identidad, el correo, la zona horaria y las contraseñas.');
        }
        return [['name'=>$name,'url'=>$url,'timezone'=>$zone],['name'=>$admin,'email'=>$email,'password'=>$password]];
    }
}
