<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class AccountUsage
{
    public static function current(PDO $db, array $user): array
    {
        $id = (int)$user['id'];
        $query = $db->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id
            WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot'
            AND s.scanned_at>=DATE_FORMAT(UTC_TIMESTAMP(),'%Y-%m-01 00:00:00')");
        $query->execute([$id]);
        $scans = (int)$query->fetchColumn();
        $query = $db->prepare('SELECT COUNT(*) FROM short_links WHERE user_id=? AND deleted_at IS NULL');
        $query->execute([$id]);
        return QrRecords::limits($db, $user) + [
            'scans'=>$scans, 'links'=>(int)$query->fetchColumn(),
            'pages'=>PublicPages::publishedCount($db, $id), 'max_pages'=>PageAccess::limit($db, $id),
        ];
    }

    public static function linkActivity(PDO $db, int $userId, bool $withHistory): array
    {
        $query = $db->prepare("SELECT COALESCE(SUM(l.clicks),0) clicks,
            COALESCE(SUM(l.status='active' AND l.blocked=0 AND (l.expires_at IS NULL OR l.expires_at>UTC_TIMESTAMP())
                AND (a.link_id IS NULL OR g.is_active=1)),0) active
            FROM short_links l" . PlatformDomains::LINK_JOIN . "
            WHERE l.user_id=? AND l.deleted_at IS NULL");
        $query->execute([$userId]);
        $activity = $query->fetch();
        if ($withHistory) {
            $query = $db->prepare("SELECT
                (SELECT COALESCE(SUM(s.clicks),0) FROM link_daily_clicks s JOIN short_links l ON l.id=s.link_id
                    WHERE l.user_id=? AND l.deleted_at IS NULL AND s.click_date>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01')) clicks_month,
                (SELECT COALESCE(SUM(s.scans),0) FROM link_daily_qr_scans s JOIN short_links l ON l.id=s.link_id
                    WHERE l.user_id=? AND l.deleted_at IS NULL AND s.scan_date>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01')) qr_opens_month");
            $query->execute([$userId,$userId]);
            $activity += $query->fetch();
        }
        return array_map('intval',$activity);
    }
}
