<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use PDOException;

final class PublicPages
{
    public const CODE = '[a-f0-9]{16}';

    public static function url(string $code, string $appUrl): string
    {
        return $appUrl . '/p/' . $code;
    }

    public static function owned(PDO $db, int $userId, string $code): ?array
    {
        $query = $db->prepare('SELECT id,public_id,title,draft_json,revision,published_revision,published_at
            FROM public_pages WHERE user_id=? AND public_id=? AND deleted_at IS NULL');
        $query->execute([$userId, $code]);
        return $query->fetch() ?: null;
    }

    public static function published(PDO $db, string $code): ?array
    {
        $query = $db->prepare("SELECT p.published_json FROM public_pages p JOIN users u ON u.id=p.user_id
            WHERE p.public_id=? AND p.deleted_at IS NULL AND p.published_at IS NOT NULL
            AND u.status='active' AND u.email_verified_at IS NOT NULL");
        $query->execute([$code]);
        $content = $query->fetchColumn();
        return $content === false ? null : json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function publishedCount(PDO $db, int $userId): int
    {
        $query = $db->prepare('SELECT COUNT(*) FROM public_pages WHERE user_id=? AND deleted_at IS NULL AND published_at IS NOT NULL');
        $query->execute([$userId]);
        return (int)$query->fetchColumn();
    }

    public static function save(PDO $db, int $userId, ?array $page, array $draft, bool $publish): string
    {
        $encoded = json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($page !== null) {
            $snapshot = $publish ? ', published_json=?, published_revision=?, published_at=UTC_TIMESTAMP()' : '';
            $revision = (int)$page['revision'] + 1;
            $values = [$draft['title'], $encoded, $revision];
            if ($publish) array_push($values, $encoded, $revision);
            $db->prepare('UPDATE public_pages SET title=?, draft_json=?, revision=?, updated_at=UTC_TIMESTAMP()' .
                $snapshot . ' WHERE id=?')->execute([...$values, $page['id']]);
            return $page['public_id'];
        }

        $query = $db->prepare('INSERT INTO public_pages
            (user_id,public_id,title,draft_json,updated_at,published_json,published_revision,published_at)
            VALUES (?,?,?,?,UTC_TIMESTAMP(),?,?,IF(?=1,UTC_TIMESTAMP(),NULL))');
        for ($attempt = 0; ; $attempt++) {
            $code = bin2hex(random_bytes(8));
            try {
                $query->execute([$userId,$code,$draft['title'],$encoded,$publish ? $encoded : null,$publish ? 1 : null,(int)$publish]);
                return $code;
            } catch (PDOException $error) {
                if ((int)($error->errorInfo[1] ?? 0) !== 1062 || $attempt >= 4) throw $error;
            }
        }
    }
}
