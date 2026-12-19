<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Security;
use PDO;
use DomainException;

final class Verification
{
    public const EXPIRED='El enlace no es válido o ha vencido. Solicita uno nuevo.';
    public static function signup(PDO $db,string $name,string $email): void
    {
        $q=$db->prepare("SELECT status FROM users WHERE email=?");
        $q->execute([$email]);
        $status=$q->fetchColumn();
        if ($status!==false && $status!=='pending') return;
        $token=bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO signup_requests(email,full_name,token_hash,expires_at) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 1 DAY)
            ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)')
            ->execute([$email,$name,hash('sha256',$token)]);
        self::send($email,$token,true);
    }

    // Called while the owner row is locked.
    public static function change(PDO $db,int $id,string $email): string
    {
        $token=bin2hex(random_bytes(32));
        $db->prepare('DELETE FROM email_changes WHERE user_id=?')->execute([$id]);
        $db->prepare('INSERT INTO email_changes(user_id,new_email,token_hash,expires_at) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 1 DAY)')
            ->execute([$id,$email,hash('sha256',$token)]);
        return $token;
    }

    public static function send(string $email,string $token,bool $signup=false): bool
    {
        $url=(require dirname(__DIR__,2).'/config/app.php')['url'].'/verify-email?token='.$token;
        $title=$signup?'Completar registro y crear contraseña':'Confirmar cambio de correo';
        try {
            return Mailer::send($email,$title,'<p><a href="'.Security::e($url).'">'.$title.'</a></p><p>El enlace vence en 24 horas. Si no lo solicitaste, ignora este mensaje.</p>');
        } catch (\Throwable) { return false; }
    }

    public static function kind(PDO $db,string $token): string
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)) return '';
        foreach(['signup'=>'signup_requests','change'=>'email_changes'] as $kind=>$table){
            $q=$db->prepare("SELECT 1 FROM $table WHERE token_hash=? AND expires_at>UTC_TIMESTAMP()");
            $q->execute([hash('sha256',$token)]);
            if($q->fetchColumn()) return $kind;
        }
        return '';
    }

    public static function finish(PDO $db,string $token,string $kind,array $input): void
    {
        $hash=hash('sha256',$token);
        $password=(string)($input['password']??'');
        if ($kind==='signup') {
            if (!isset($input['accept_legal'])) throw new DomainException('Debes aceptar las condiciones.');
            if (!Policy::password($password)||$password!==($input['password_confirmation']??'')) throw new DomainException(Policy::PASSWORD);
            $newHash=password_hash($password,PASSWORD_DEFAULT);
        } elseif ($kind!=='change') throw new DomainException(self::EXPIRED);
        $db->beginTransaction();
        try {
            if($kind==='signup'){
                if(!Access::open($db,true)) throw new DomainException('El registro está cerrado.');
                $q=$db->prepare('SELECT email,full_name FROM signup_requests WHERE token_hash=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE');
                $q->execute([$hash]);
                if(!$row=$q->fetch()) throw new DomainException(self::EXPIRED);
                $q=$db->prepare('SELECT id,role,status FROM users WHERE email=? FOR UPDATE');
                $q->execute([$row['email']]);
                $existing=$q->fetch();
                if($existing){
                    if($existing['status']!=='pending'||$existing['role']!=='user') throw new DomainException(self::EXPIRED);
                    $id=(int)$existing['id'];
                    AccountSecurity::revoke($db,$id);
                    $db->prepare("UPDATE users SET status='active',email_verified_at=UTC_TIMESTAMP(),password_hash=?,full_name=? WHERE id=?")
                        ->execute([$newHash,$row['full_name'],$id]);
                    $db->prepare('UPDATE user_profiles SET display_name=? WHERE user_id=?')->execute([$row['full_name'],$id]);
                } else {
                    $id=Access::create($db,[$row['full_name'],$row['email'],$newHash],'user','active',Access::defaults($db));
                }
                $docs=LegalDocuments::all();
                $db->prepare('UPDATE users SET terms_accepted_at=UTC_TIMESTAMP(),terms_version=?,privacy_accepted_at=UTC_TIMESTAMP(),privacy_version=? WHERE id=?')
                   ->execute([$docs['terms']['version'],$docs['privacy']['version'],$id]);
                $db->prepare('DELETE FROM signup_requests WHERE token_hash=?')->execute([$hash]);
            } else {
                $q=$db->prepare('SELECT user_id FROM email_changes WHERE token_hash=?');
                $q->execute([$hash]);
                $id=(int)$q->fetchColumn();
                $q=$db->prepare("SELECT email,password_hash FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL FOR UPDATE");
                $q->execute([$id]);
                $owner=$q->fetch();
                $q=$db->prepare('SELECT new_email FROM email_changes WHERE user_id=? AND token_hash=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE');
                $q->execute([$id,$hash]);
                $email=$q->fetchColumn();
                if(!$email||!$owner) throw new DomainException(self::EXPIRED);
                if(!password_verify($password,$owner['password_hash'])) throw new DomainException('Contraseña incorrecta.');
                $db->prepare('UPDATE users SET email=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')->execute([$email,$id]);
                AccountSecurity::revoke($db,$id);
                ShortLinks::audit($db,$id,'account.email_confirmed','user',$id,[]);
            }
            $db->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$id]);
            $db->commit();
        } catch(\Throwable $e){
            if($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        if(isset($owner)){
            try { Mailer::send($owner['email'],'Correo actualizado','<p>Se cambió el correo de tu cuenta. Si no lo autorizaste, contacta con el administrador.</p>'); }
            catch(\Throwable) { error_log('No se pudo enviar el aviso de cambio de correo.'); }
        }
    }
}
