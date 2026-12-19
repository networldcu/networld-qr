<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class AccountSecurity
{
    // Web y PWA comparten ventanas fijas. La IP procede del servidor web.
    public static function allow(PDO $db, string $email, bool $recovery=false): bool
    {
        $scope = $recovery ? 'recovery' : 'login';
        $secret = (string)($_ENV['APP_KEY'] ?? '');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $account = hash_hmac('sha256', "$scope:account:$email", $secret, true);
        $origin = hash_hmac('sha256', "$scope:origin:$ip", $secret, true);
        if (random_int(1,50) === 1) {
            $db->exec('DELETE FROM auth_windows WHERE expires_at<=UTC_TIMESTAMP() LIMIT 500');
        }
        $db->beginTransaction();
        try {
            $accepted = true;
            $hit = $db->prepare('INSERT INTO auth_windows(bucket,expires_at,attempts)
                VALUES (?,UTC_TIMESTAMP()+INTERVAL 15 MINUTE,1)
                ON DUPLICATE KEY UPDATE attempts=IF(expires_at<=UTC_TIMESTAMP(),1,LEAST(attempts+1,1000000)),
                expires_at=IF(expires_at<=UTC_TIMESTAMP(),VALUES(expires_at),expires_at)');
            $read = $db->prepare('SELECT attempts FROM auth_windows WHERE bucket=?');
            foreach ([[$origin,$recovery?40:150],[$account,$recovery?3:10]] as [$key,$max]) {
                $hit->execute([$key]);
                $read->execute([$key]);
                if ((int)$read->fetchColumn() > $max) {
                    $accepted = false;
                    break;
                }
            }
            $db->commit();
            return $accepted;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function matches(array|false $user,string $password): bool
    {
        // Igualar el trabajo de verificación cuando no existe el correo.
        $verified=password_verify($password,$user['password_hash']??'$2y$12$B3D/702bcKL1KeSKROGLYOqbb9NKa1Us9T5L6GxujY5SPkaLZ4nP6');
        return $user!==false && $verified;
    }

    public static function signedIn(PDO $db, string $email, int $version): void
    {
        $key = hash_hmac('sha256',"login:account:$email",(string)($_ENV['APP_KEY']??''),true);
        $db->prepare('DELETE FROM auth_windows WHERE bucket=?')->execute([$key]);
        session_regenerate_id(true);
        $_SESSION = ['auth_version'=>$version,'login_time'=>time(),'last_seen'=>time()];
    }

    public static function valid(array $user): bool
    {
        $admin=($user['role']??$_SESSION['user']['role']??'admin')==='admin';
        $idle=$admin?Policy::limit('ADMIN_IDLE',3600):Policy::limit('USER_IDLE',86400);
        $life=$admin?Policy::limit('ADMIN_LIFETIME',43200):Policy::limit('USER_LIFETIME',604800);
        $now=time();
        if(!isset($_SESSION['auth_version'],$_SESSION['login_time'],$_SESSION['last_seen'])
            || $_SESSION['auth_version']!==(int)$user['session_version']
            || $now-$_SESSION['login_time']>=$life || $now-$_SESSION['last_seen']>=$idle) return false;
        $_SESSION['last_seen']=$now;
        return true;
    }

    public static function lockProfile(PDO $db, int $id, array $old): void
    {
        $q=$db->prepare('SELECT email,password_hash,session_version FROM users WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $row=$q->fetch();
        if (!$row || !self::valid($row) || $row['email']!==$old['email'] || $row['password_hash']!==$old['password_hash']) {
            throw new \RuntimeException('La cuenta ha cambiado. Inicia sesión de nuevo.');
        }
    }

    // Se llama con la fila de usuario bloqueada en la misma transacción.
    public static function revoke(PDO $db, int $id): void
    {
        $db->prepare('DELETE FROM email_changes WHERE user_id=?')->execute([$id]);
        $db->prepare('UPDATE users SET session_version=session_version+1 WHERE id=?')->execute([$id]);
        $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([$id]);
    }

    public static function issue(PDO $db,string $email): ?array
    {
        $db->beginTransaction();
        try {
            $q=$db->prepare("SELECT id,full_name,email FROM users WHERE email=? AND status='active' AND email_verified_at IS NOT NULL FOR UPDATE");
            $q->execute([$email]);
            $user=$q->fetch();
            if ($user) {
                $user['token']=bin2hex(random_bytes(32));
                $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([$user['id']]);
                $db->prepare('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES (?,?,UTC_TIMESTAMP()+INTERVAL 1 HOUR)')
                   ->execute([$user['id'],hash('sha256',$user['token'])]);
            }
            $db->commit();
            return $user ?: null;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function reset(PDO $db,string $token,string $password): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token) || !Policy::password($password)) return false;
        $hash=hash('sha256',$token);
        $find=$db->prepare('SELECT user_id FROM password_reset_tokens WHERE token_hash=? AND expires_at>UTC_TIMESTAMP()');
        $find->execute([$hash]);
        $id=(int)$find->fetchColumn();
        if (!$id) return false;
        $newHash=password_hash($password,PASSWORD_DEFAULT);
        $db->beginTransaction();
        try {
            $lock=$db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL FOR UPDATE");
            $lock->execute([$id]);
            $consume=$db->prepare('DELETE FROM password_reset_tokens WHERE user_id=? AND token_hash=? AND expires_at>UTC_TIMESTAMP()');
            if (!$lock->fetchColumn() || !$consume->execute([$id,$hash]) || $consume->rowCount()!==1) {
                $db->rollBack();
                return false;
            }
            $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([$newHash,$id]);
            self::revoke($db,$id);
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
