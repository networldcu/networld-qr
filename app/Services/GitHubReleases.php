<?php
declare(strict_types=1);
namespace App\Services;

final class GitHubReleases
{
    private const API = 'https://api.github.com/repos/networldcu/networld-qr/releases?per_page=100';
    public const PAGE = 'https://github.com/networldcu/networld-qr/releases';

    public static function check(string $current): array
    {
        $failure = ['state'=>'error'];
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            return ['state'=>'disabled'];
        }
        $context = stream_context_create([
            'http'=>[
                'timeout'=>5, 'follow_location'=>0, 'ignore_errors'=>false,
                'header'=>"User-Agent: NETWORLD-QR-Personal\r\nAccept: application/vnd.github+json\r\nConnection: close\r\n",
            ],
            'ssl'=>['verify_peer'=>true, 'verify_peer_name'=>true],
        ]);
        try {
            $body = @file_get_contents(self::API, false, $context, 0, 4194305);
            if ($body === false || strlen($body)>4194304) return $failure;
            return self::evaluate($current, $body);
        } catch (\Throwable) {
            return $failure;
        }
    }

    public static function evaluate(string $current, string $body): array
    {
        $rows = json_decode($body, false, 32);
        if (!is_array($rows)) return ['state'=>'error'];
        $beta = str_contains($current, '-beta.');
        $latest = null;
        foreach ($rows as $row) {
            if (($row->draft ?? true) !== false || !is_bool($row->prerelease ?? null)) continue;
            $tag = $row->tag_name ?? null;
            if (!is_string($tag) || !preg_match('/^v(0|[1-9]\d{0,8})\.(0|[1-9]\d{0,8})\.(0|[1-9]\d{0,8})(-beta\.[1-9]\d{0,8})?$/D', $tag)) continue;
            $isBeta = str_contains($tag, '-beta.');
            if ($isBeta !== $row->prerelease || ($isBeta && !$beta)) continue;
            $version = substr($tag, 1);
            if ($latest === null || version_compare($version, $latest, '>')) $latest = $version;
        }
        if ($latest === null) return ['state'=>'empty'];
        return ['state'=>version_compare($latest, $current, '>') ? 'new' : 'current', 'version'=>$latest];
    }
}
