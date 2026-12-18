<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class LinkAccess
{
    public static function forUser(PDO $db, array $user, bool $lock = false): array
    {
        if ($lock) {
            $account = $db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
            $account->execute([$user['id']]);
            $account->fetchColumn();
        }
        $query = $db->prepare("SELECT u.role,u.max_links,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=? AND u.status='active' AND u.email_verified_at IS NOT NULL");
        $query->execute([$user['id']]);
        $features = $query->fetch() ?: throw new \DomainException('La cuenta ya no está disponible.');
        if ($features['role'] === 'admin') {
            $features = array_replace($features, [
                'max_links' => null, 'link_stats' => 1,
                'link_expiry' => 1, 'qr_from_link' => 1,
            ]);
        }
        if ($features['role']!=='admin' && !($user['can_analytics']??false)) $features['link_stats']=0;
        return $features;
    }

    public static function limit(mixed $value): ?int
    {
        if ($value === '') return null;
        if (!is_string($value) || !preg_match('/\A[0-9]{1,7}\z/', $value) || (int)$value > 1000000) {
            throw new \DomainException('La cuota de enlaces debe estar entre 0 y 1 000 000 o quedar vacías.');
        }
        return (int)$value;
    }

    public static function workspaceAccess(PDO $db, int $userId, array $links, ?int $maxPages): array
    {
        $canOpenLinks = $links['max_links'] === null || (int)$links['max_links'] > 0;
        $canOpenPages = $maxPages === null || $maxPages > 0;
        if (!$canOpenLinks || !$canOpenPages) {
            $query = $db->prepare('SELECT
                EXISTS(SELECT 1 FROM short_links WHERE user_id=? AND deleted_at IS NULL)
                OR EXISTS(SELECT 1 FROM link_batches WHERE user_id=?) has_links,
                EXISTS(SELECT 1 FROM public_pages WHERE user_id=? AND deleted_at IS NULL) has_pages');
            $query->execute([$userId,$userId,$userId]);
            $records = $query->fetch();
            $canOpenLinks = $canOpenLinks || (bool)$records['has_links'];
            $canOpenPages = $canOpenPages || (bool)$records['has_pages'];
        }
        return ['/enlaces'=>$canOpenLinks, '/paginas'=>$canOpenPages];
    }
}
