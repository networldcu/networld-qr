<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use PDOException;

final class ShortLinks
{
    public const CODE = '[a-f0-9]{12}';
    public const QR_PREFIX = 'q/';

    public static function primaryAuthority(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) ||
            !filter_var($baseUrl, FILTER_VALIDATE_URL) || empty($parts['host']) ||
            isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass']) ||
            !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new \InvalidArgumentException('APP_URL debe ser la raíz HTTP o HTTPS de esta instalación.');
        }
        $port = $parts['port'] ?? null;
        if ($port === ($parts['scheme'] === 'https' ? 443 : 80)) $port = null;
        return strtolower($parts['host']) . ($port ? ':' . $port : '');
    }

    public static function hostname(string $input): string
    {
        $host = strtolower(rtrim($input, '.'));
        if (strlen($host) > 253 || !str_contains($host, '.') ||
            !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ||
            !preg_match('/\.[a-z][a-z0-9-]*\z/', $host) ||
            filter_var($host, FILTER_VALIDATE_IP)) {
            throw new \DomainException('Introduce un dominio válido sin protocolo, puerto ni ruta.');
        }
        return $host;
    }

    public static function url(array $link, string $appUrl, bool $qr = false): string
    {
        $origin = empty($link['hostname']) ? $appUrl : 'https://' . $link['hostname'];
        return $origin . '/' . ($qr ? self::QR_PREFIX : '') . $link['code'];
    }

    public static function validDestination(string $url): bool
    {
        try { self::destination($url); return true; }
        catch (\DomainException) { return false; }
    }

    public static function destination(string $url): string
    {
        $parts = parse_url($url);
        if (strlen($url) > 3000 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || !filter_var($url, FILTER_VALIDATE_URL) || !$parts
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \DomainException('Introduce una dirección HTTP o HTTPS válida sin credenciales.');
        }
        return $url;
    }

    public static function expiry(string $submitted): ?string
    {
        if ($submitted === '') return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $submitted, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d\TH:i') !== $submitted || (int)$date->format('Y') < 1000) {
            throw new \DomainException('Introduce una fecha de vencimiento válida en UTC.');
        }
        return $date->format('Y-m-d H:i:s');
    }

    public static function owned(PDO $db, int $userId, string $code, bool $activeOnly = false): ?array
    {
        $query = $db->prepare('SELECT l.*,g.hostname,g.is_active domain_active,COALESCE(l.expires_at<=UTC_TIMESTAMP(),0) expired FROM short_links l'
            . PlatformDomains::LINK_JOIN . '
            WHERE l.user_id=? AND l.code=? AND l.deleted_at IS NULL'
            . ($activeOnly ? " AND l.status='active' AND l.blocked=0 AND
                (l.expires_at IS NULL OR l.expires_at>UTC_TIMESTAMP()) AND
                (a.link_id IS NULL OR g.is_active=1)" : ''));
        $query->execute([$userId, $code]);
        return $query->fetch() ?: null;
    }

    public static function create(PDO $db,int $userId,?int $campaignId,array $origin,string $title,string $destination,?string $expires=null): array
    {
        self::destination($destination);
        Policy::creation($db,$userId,'links');
        $insert=$db->prepare('INSERT INTO short_links (user_id,campaign_id,code,title,destination,expires_at)
            VALUES (?,?,?,?,?,?)');
        for ($attempt=0; ; $attempt++) {
            $code=bin2hex(random_bytes(6));
            try {
                $insert->execute([$userId,$campaignId,$code,$title,$destination,$expires]);
                $id = (int)$db->lastInsertId();
                break;
            } catch (PDOException $error) {
                if ((int)($error->errorInfo[1]??0)!==1062 || $attempt>=4) throw $error;
            }
        }
        if ($origin['id'] !== null) {
            $db->prepare('INSERT INTO platform_link_assignments (link_id,domain_id) VALUES (?,?)')
                ->execute([$id,$origin['id']]);
        }
        return ['id'=>$id,'code'=>$code,'hostname'=>$origin['hostname']];
    }

    public static function audit(PDO $db, int $actor, string $action, string $entity, int $id, array $details = []): void
    {
        $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity_type,entity_id,details_json) VALUES (?,?,?,?,?)')
            ->execute([$actor, $action, $entity, $id, json_encode($details, JSON_THROW_ON_ERROR)]);
    }

    public static function registerQrRoute(PDO $db, int $linkId): void
    {
        $db->prepare('INSERT INTO link_qr_routes (link_id) VALUES (?) ON DUPLICATE KEY UPDATE link_id=link_id')
            ->execute([$linkId]);
    }

    public static function follows(PDO $db, string $code, ?string $hostname, bool $count, bool $qr): ?array
    {
        $where = " FROM short_links l JOIN users u ON u.id=l.user_id" . PlatformDomains::LINK_JOIN . "
            WHERE l.code=? AND l.deleted_at IS NULL AND l.status='active' AND l.blocked=0
            AND u.status='active' AND u.email_verified_at IS NOT NULL AND ";
        $where .= $hostname === null ? 'a.link_id IS NULL' : 'g.hostname=? AND g.is_active=1';
        if ($qr) $where .= ' AND EXISTS (SELECT 1 FROM link_qr_routes q WHERE q.link_id=l.id)';
        $params = $hostname === null ? [$code] : [$code,$hostname];
        $sql = 'SELECT l.id,l.destination,COALESCE(l.expires_at<=UTC_TIMESTAMP(),0) expired' . $where;
        // Resolve a current destination even when the statistics transaction fails.
        $query = $db->prepare($sql);
        $query->execute($params);
        $link = $query->fetch();
        if (!$link || !self::validDestination($link['destination'])) return null;
        if (!$count || $link['expired']) return $link;
        try {
            $key=($qr?'linkqr:':'link:').$link['id'].':'.($_SERVER['REMOTE_ADDR']??'unknown');
            if(!Policy::take($db,$key,Policy::limit('SCANS_PER_MINUTE',60),60)) return $link;
            $db->beginTransaction();
            $query = $db->prepare($sql . ' FOR UPDATE');
            $query->execute($params);
            $current = $query->fetch();
            if ($current && !$current['expired']) {
                if ($qr) {
                    $db->prepare('INSERT INTO link_daily_qr_scans (link_id,scan_date,scans) VALUES (?,UTC_DATE(),1)
                        ON DUPLICATE KEY UPDATE scans=scans+1')->execute([$current['id']]);
                } else {
                    $db->prepare('UPDATE short_links SET clicks=clicks+1 WHERE id=?')->execute([$current['id']]);
                    $db->prepare('INSERT INTO link_daily_clicks (link_id,click_date,clicks) VALUES (?,UTC_DATE(),1)
                        ON DUPLICATE KEY UPDATE clicks=clicks+1')->execute([$current['id']]);
                    LinkChannels::record($db,(int)$current['id'],$current['destination']);
                }
            }
            $db->commit();
            return $current ?: null;
        } catch (PDOException $error) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('[NETWORLD QR] Error al contabilizar acceso al enlace: ' . $error->getCode());
            return $link;
        }
    }

    public static function hasDomainProof(string $host, string $challenge): bool
    {
        $records = @dns_get_record('_networld-qr.' . $host, DNS_TXT);
        foreach ($records ?: [] as $record) {
            if (isset($record['txt']) && hash_equals('networld-qr=' . $challenge, $record['txt'])) return true;
        }
        return false;
    }
}
