<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Database;
use App\Services\ShortLinks;
use App\Services\LinkChannels;
use App\Services\TrafficAgent;

final class PublicLinkController
{
    public static function dispatch(string $authority, string $method, string $uri, string $appUrl): bool
    {
        $primary = ShortLinks::primaryAuthority($appUrl);
        $authority = strtolower($authority);
        $defaultPort = str_starts_with($appUrl, 'https://') ? ':443' : ':80';
        if ($authority === $primary . $defaultPort) $authority = $primary;
        $custom = $authority !== $primary;
        $path = explode('?', $uri, 2)[0];
        $short = preg_match('~^/(' . ShortLinks::QR_PREFIX . ')?(' . ShortLinks::CODE . ')$~D', $path, $matches);
        if (!$custom && !$short) return false;
        header('Referrer-Policy: no-referrer');
        header('Content-Type: text/plain; charset=UTF-8');
        if (!$short && $path !== '/domain-check') self::error();
        if (!in_array($method,['GET','HEAD'],true)) {
            if ($custom) self::error();
            header('Allow: GET, HEAD');
            http_response_code(405);
            exit;
        }
        $host = null;
        if ($custom) {
            $host = preg_replace('/:\\d+$/', '', $authority);
            if ($host === null || !in_array($authority, [$host,$host . ':443'],true)) self::error();
            try { $host = ShortLinks::hostname($host); } catch (\DomainException) { self::error(); }
            if ($host === strtolower((string)parse_url($appUrl,PHP_URL_HOST))) self::error();
        }
        $db = Database::connection();
        if (!$short) {
            $query = $db->prepare('SELECT challenge FROM platform_link_domains WHERE hostname=?');
            $query->execute([$host]);
            $challenge = $query->fetchColumn();
            if (!$challenge) self::error();
            if ($method === 'GET') echo $challenge;
            return true;
        }
        $qr = $matches[1] !== '';
        $count = $method === 'GET' && (!$qr || !TrafficAgent::automatedRequest());
        $link = ShortLinks::follows($db, $matches[2], $host, $count, $qr);
        if (!$link || !ShortLinks::validDestination($link['destination'])) self::error();
        if ($link['expired']) {
            http_response_code(410);
            if ($method === 'GET') echo 'El enlace ha vencido.';
            return true;
        }
        $destination = LinkChannels::taggedDestination($link['destination'],
            LinkChannels::values((string)($_SERVER['QUERY_STRING']??'')));
        header('Location: ' . (strlen($destination)<=3000?$destination:$link['destination']), true, 302);
        return true;
    }

    private static function error(): never
    {
        http_response_code(404);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo 'Enlace no disponible.';
        exit;
    }
}
