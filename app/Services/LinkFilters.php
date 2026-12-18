<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class LinkFilters
{
    public static function input(array $query, bool $includeCode = false): array
    {
        $status = is_string($query['status'] ?? null) ? $query['status'] : '';
        $search = is_string($query['q'] ?? null) ? $query['q'] : '';
        $campaign = $query['campaign_id'] ?? 0;
        $domain = $query['domain_id'] ?? 0;
        $parsed = [
            'q' => mb_substr(trim($search),0,120),
            'campaign_id' => is_scalar($campaign) ? max(0,(int)$campaign) : 0,
            'domain_id' => is_scalar($domain) ? max(-PHP_INT_MAX,(int)$domain) : 0,
            'status' => in_array($status,['active','paused','expired','blocked'],true) ? $status : '',
        ];
        $code = $query['code'] ?? '';
        if ($includeCode && is_string($code) && preg_match('~^' . ShortLinks::CODE . '$~D',$code)) {
            $parsed['code'] = $code;
        }
        return $parsed;
    }

    public static function where(int $userId, array $filters): array
    {
        $where = ['l.user_id=?','l.deleted_at IS NULL'];
        $params = [$userId];
        if (isset($filters['code'])) {
            $where[] = 'l.code=?';
            $params[] = $filters['code'];
        }
        if ($filters['q'] !== '') {
            $where[] = '(l.title LIKE ? OR l.code LIKE ? OR l.destination LIKE ?)';
            $term = '%' . $filters['q'] . '%';
            array_push($params,$term,$term,$term);
        }
        if ($filters['campaign_id']) {
            $where[] = 'l.campaign_id=?';
            $params[] = $filters['campaign_id'];
        }
        if ($filters['domain_id'] === -1) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM platform_link_assignments pa WHERE pa.link_id=l.id)';
        }
        if ($filters['domain_id'] < -1) {
            $where[] = 'EXISTS (SELECT 1 FROM platform_link_assignments pa WHERE pa.link_id=l.id AND pa.domain_id=?)';
            $params[] = -1 - $filters['domain_id'];
        }
        $statuses = [
            'active' => "l.status='active' AND l.blocked=0 AND (l.expires_at IS NULL OR l.expires_at>UTC_TIMESTAMP())
                AND NOT EXISTS (SELECT 1 FROM platform_link_assignments pa JOIN platform_link_domains pd ON pd.id=pa.domain_id WHERE pa.link_id=l.id AND pd.is_active=0)",
            'paused' => "l.status='paused' AND l.blocked=0",
            'expired' => "l.status='active' AND l.blocked=0 AND l.expires_at<=UTC_TIMESTAMP()",
            'blocked' => 'l.blocked=1',
        ];
        if (isset($statuses[$filters['status']])) $where[] = $statuses[$filters['status']];
        return [implode(' AND ',$where),$params];
    }

    public static function campaigns(PDO $db, int $userId): array
    {
        $query = $db->prepare('SELECT id,name FROM qr_campaigns WHERE user_id=? ORDER BY name,id');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    public static function platformDomains(PDO $db, int $userId): array
    {
        $query = $db->prepare('SELECT DISTINCT g.id,g.hostname FROM short_links l' . PlatformDomains::LINK_JOIN .
            'WHERE l.user_id=? AND l.deleted_at IS NULL AND g.id IS NOT NULL ORDER BY g.hostname');
        $query->execute([$userId]);
        return $query->fetchAll();
    }
}
