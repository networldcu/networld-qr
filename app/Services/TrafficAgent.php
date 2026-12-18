<?php
declare(strict_types=1);
namespace App\Services;

final class TrafficAgent
{
    public static function automated(string $agent): bool
    {
        return preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|telegrambot|slackbot|discordbot|twitterbot|linkedinbot|google-inspectiontool/i',$agent)===1;
    }

    public static function automatedRequest(): bool
    {
        $agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $purpose = (string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '');
        return self::automated($agent) || preg_match('/\b(?:prefetch|preview|prerender)\b/i', $purpose) === 1;
    }
}
