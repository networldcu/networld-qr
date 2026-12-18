<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class PageAccess
{
    public static function limit(PDO $db, int $userId): ?int
    {
        $query = $db->prepare("SELECT u.role,u.max_pages FROM users u WHERE u.id=? AND u.status='active' AND u.email_verified_at IS NOT NULL");
        $query->execute([$userId]);
        $account = $query->fetch();
        if (!$account) return 0;
        return $account['role']==='admin' || $account['max_pages']===null ? null : (int)$account['max_pages'];
    }
}
