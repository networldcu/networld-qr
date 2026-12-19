<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Registra actividad de QR dinámicos sin almacenar direcciones IP. */
final class ScanTracker
{
    public function record(PDO $pdo, array $qr): void
    {
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $device = $this->deviceType($ua);
        $browser = $this->browserName($ua);
        $os = $this->osName($ua);
        $referrer = $this->referrerHost((string)($_SERVER['HTTP_REFERER'] ?? ''));

        $plan = $pdo->prepare('SELECT u.id AS user_id,u.role,u.monthly_scans FROM users u JOIN qr_codes q ON q.user_id=u.id WHERE q.id=? LIMIT 1');
        $plan->execute([(int)$qr['id']]);
        $owner = $plan->fetch();
        if (!$owner) {
            return;
        }

        if ($device==='bot' || TrafficAgent::automatedRequest()){
            $pdo->prepare('INSERT INTO bot_daily(qr_id,day_utc,hits) VALUES(?,UTC_DATE(),1)
                ON DUPLICATE KEY UPDATE hits=hits+1')->execute([$qr['id']]);
            return;
        }
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');
        if (!Policy::take($pdo,'scan:'.$qr['id'].':'.$ip,Policy::limit('SCANS_PER_MINUTE',60),60)) return;
        $quota=$owner['role']==='admin'?null:$owner['monthly_scans'];

        $visitorHash = null;
        $isNewVisitor = false;
        if ($device !== 'bot') {
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $secret = (string)($_ENV['APP_KEY'] ?? '');
            // APP_KEY debe ser una clave secreta aleatoria de al menos 32 caracteres.
            if ($ip !== '' && strlen($secret) >= 32) {
                $day = gmdate('Y-m-d');
                $visitorHash = hash_hmac('sha256', (int)$qr['id'].'|'.$day.'|'.$ip.'|'.$ua, $secret);
            }
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $month=gmdate('Y-m-01');
            $pdo->prepare('INSERT IGNORE INTO scan_usage(user_id,month_start,total) VALUES(?,?,0)')
                ->execute([$owner['user_id'],$month]);
            $update=$pdo->prepare('UPDATE scan_usage SET total=total+1 WHERE user_id=? AND month_start=?'
                .($quota===null?'':' AND total<?'));
            $args=[$owner['user_id'],$month];
            if($quota!==null) $args[]=(int)$quota;
            $update->execute($args);
            if($update->rowCount()!==1){
                if($ownsTransaction) $pdo->commit();
                return;
            }
            if ($visitorHash !== null) {
                // La clave primaria evita contar dos veces al mismo visitante aproximado en el mismo día/QR,
                // incluso si llegan dos escaneos simultáneos.
                $unique = $pdo->prepare('INSERT IGNORE INTO qr_daily_visitors(qr_id,visit_date,visitor_hash) VALUES(?,UTC_DATE(),?)');
                $unique->execute([(int)$qr['id'], $visitorHash]);
                $isNewVisitor = $unique->rowCount() === 1;
            }

            $insert = $pdo->prepare('INSERT INTO qr_scans(qr_id,scanned_at,device_type,os_name,browser_name,visitor_hash,referrer_host) VALUES(?,UTC_TIMESTAMP(),?,?,?,?,?)');
            $insert->execute([(int)$qr['id'], $device, $os, $browser, $visitorHash, $referrer]);

            if ($device !== 'bot') {
                $daily = $pdo->prepare('INSERT INTO daily_statistics(qr_id,stat_date,scans_total,visitors_approx) VALUES(?,UTC_DATE(),1,?) ON DUPLICATE KEY UPDATE scans_total=scans_total+1,visitors_approx=visitors_approx+VALUES(visitors_approx)');
                $daily->execute([(int)$qr['id'], $isNewVisitor ? 1 : 0]);
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function deviceType(string $ua): string
    {
        if ($ua === '') return 'unknown';
        if (TrafficAgent::automated($ua)) {
            return 'bot';
        }
        if (preg_match('/ipad|tablet/i', $ua)) return 'tablet';
        if (preg_match('/mobile|android|iphone|ipod/i', $ua)) return 'mobile';
        return 'desktop';
    }

    private function browserName(string $ua): ?string
    {
        if ($ua === '') return null;
        foreach (['Edg/'=>'Edge','OPR/'=>'Opera','CriOS/'=>'Chrome iOS','Chrome/'=>'Chrome','FxiOS/'=>'Firefox iOS','Firefox/'=>'Firefox','Safari/'=>'Safari'] as $pattern=>$name) {
            if (preg_match('~'.preg_quote($pattern,'~').'~i', $ua)) return $name;
        }
        return 'Otro';
    }

    private function osName(string $ua): ?string
    {
        if ($ua === '') return null;
        if (preg_match('/Android/i', $ua)) return 'Android';
        if (preg_match('/iPhone|iPad|iPod/i', $ua)) return 'iOS';
        if (preg_match('/Windows/i', $ua)) return 'Windows';
        if (preg_match('/Mac OS X|Macintosh/i', $ua)) return 'macOS';
        if (preg_match('/Linux/i', $ua)) return 'Linux';
        return 'Otro';
    }

    private function referrerHost(string $url): ?string
    {
        if ($url === '') return null;
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') return null;
        $host = strtolower($host);
        return substr($host, 0, 190);
    }
}
