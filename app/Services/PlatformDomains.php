<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;

final class PlatformDomains
{
    public const PRIMARY = 0;
    public const LINK_JOIN = ' LEFT JOIN platform_link_assignments a ON a.link_id=l.id
        LEFT JOIN platform_link_domains g ON g.id=a.domain_id ';

    public static function settings(PDO $db, bool $forCreation = false): array
    {
        $sql = 'SELECT s.default_domain_id,s.primary_state,g.hostname FROM platform_link_settings s
            LEFT JOIN platform_link_domains g ON g.id=s.default_domain_id AND g.is_active=1 AND g.is_available=1 WHERE s.id=1';
        $settings = $db->query($sql . ($forCreation ? ' LOCK IN SHARE MODE' : ''))->fetch();
        $app = require dirname(__DIR__,2) . '/config/app.php';
        $settings['primary_host'] = strtolower((string)parse_url($app['url'], PHP_URL_HOST));
        if ($settings['primary_state'] === 'default') {
            $settings['hostname'] = $settings['primary_host'];
        }
        return $settings;
    }

    public static function defaultOrigin(PDO $db): array
    {
        $settings = self::settings($db,true);
        if ($settings['hostname'] === null) {
            throw new DomainException('La creación de enlaces necesita un dominio predeterminado disponible.');
        }
        if ($settings['primary_state'] === 'default') {
            return ['id'=>null,'hostname'=>null];
        }
        return ['id'=>(int)$settings['default_domain_id'],'hostname'=>$settings['hostname']];
    }

    public static function lockSettings(PDO $db): void
    {
        $db->query('SELECT id FROM platform_link_settings WHERE id=1 FOR UPDATE')->fetchColumn();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $query = $db->prepare('SELECT id,hostname,challenge,is_active,is_available FROM platform_link_domains WHERE id=?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }
}
