<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;

final class LinkAnalytics
{
    public static function totals(PDO $db, int $userId): array
    {
        $query = $db->prepare('SELECT COUNT(*) links, COALESCE(SUM(clicks),0) clicks FROM short_links
            WHERE user_id=? AND deleted_at IS NULL');
        $query->execute([$userId]);
        return array_map('intval', $query->fetch());
    }

    public static function days(mixed $value): int
    {
        $value = is_scalar($value) ? (int)$value : 0;
        return in_array($value,[7,30,90],true) ? $value : 30;
    }

    public static function report(PDO $db, int $userId, int $days, array $filters, string $export = ''): array
    {
        $end = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $start = $end->modify('-' . ($days - 1) . ' days');
        $dates = [$start->format('Y-m-d'), $end->format('Y-m-d')];
        [$condition,$params] = LinkFilters::where($userId,$filters);
        $sql = "SELECT l.title,l.code,l.clicks,g.hostname,c.name campaign_name,
            COALESCE((SELECT SUM(s.clicks) FROM link_daily_clicks s
            WHERE s.link_id=l.id AND s.click_date BETWEEN ? AND ?),0) period_clicks,
            COALESCE((SELECT SUM(s.scans) FROM link_daily_qr_scans s
            WHERE s.link_id=l.id AND s.scan_date BETWEEN ? AND ?),0) period_scans,
            COALESCE((SELECT SUM(s.scans) FROM link_daily_qr_scans s WHERE s.link_id=l.id),0) total_scans
            FROM short_links l" . PlatformDomains::LINK_JOIN . "
            LEFT JOIN qr_campaigns c ON c.id=l.campaign_id
            WHERE $condition ORDER BY (period_clicks + period_scans) DESC,l.id DESC";
        $listExport = $export === 'csv';
        $query = $db->prepare($sql . ($listExport ? '' : ' LIMIT 101'));
        $query->execute(array_merge($dates,$dates,$params));
        if ($listExport) self::export($query,$dates);
        $rows = $query->fetchAll();
        $query = $db->prepare("SELECT s.click_date,SUM(s.clicks) clicks
            FROM link_daily_clicks s JOIN short_links l ON l.id=s.link_id
            WHERE $condition AND s.click_date BETWEEN ? AND ? GROUP BY s.click_date ORDER BY s.click_date");
        $query->execute(array_merge($params,$dates));
        $daily = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $query = $db->prepare("SELECT s.scan_date,SUM(s.scans)
            FROM link_daily_qr_scans s JOIN short_links l ON l.id=s.link_id
            WHERE $condition AND s.scan_date BETWEEN ? AND ? GROUP BY s.scan_date ORDER BY s.scan_date");
        $query->execute(array_merge($params,$dates));
        $dailyScans = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $series = [];
        $scanSeries = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            $series[$key] = (int)($daily[$key] ?? 0);
            $scanSeries[$key] = (int)($dailyScans[$key] ?? 0);
        }
        $channelSql = "SELECT s.channel_type,s.source,s.medium,s.campaign,SUM(s.clicks) clicks,SUM(s.automated) automated
            FROM link_daily_channels s JOIN short_links l ON l.id=s.link_id
            WHERE $condition AND s.click_date BETWEEN ? AND ?
            GROUP BY s.channel_type,s.source,s.medium,s.campaign ORDER BY clicks DESC,s.source,s.medium,s.campaign";
        $channelParams=array_merge($params,$dates);
        $query=$db->prepare("SELECT COALESCE(SUM(s.clicks),0) classified,COALESCE(SUM(s.automated),0) automated
            FROM link_daily_channels s JOIN short_links l ON l.id=s.link_id
            WHERE $condition AND s.click_date BETWEEN ? AND ?");
        $query->execute($channelParams);
        $summary=$query->fetch();
        $automated=(int)$summary['automated'];
        $classified=(int)$summary['classified'];
        $unclassified=max(0,array_sum($series)-$classified);
        $channelExport = $export === 'channels';
        $query=$db->prepare($channelSql.($channelExport?'':' LIMIT 101'));
        $query->execute($channelParams);
        if ($channelExport) self::exportChannels($query,$unclassified,$dates);
        $channels=$query->fetchAll();
        $query=$db->prepare("SELECT s.source label,SUM(s.clicks) total FROM link_daily_channels s JOIN short_links l ON l.id=s.link_id WHERE $condition AND s.click_date BETWEEN ? AND ? GROUP BY s.source");
        $query->execute($channelParams);
        $sourceDistribution=$query->fetchAll();
        if($unclassified) $sourceDistribution[]=['label'=>'Sin clasificar (histórico)','total'=>$unclassified];
        return [
            'links'=>array_slice($rows,0,100),'linksTruncated'=>count($rows)>100,'series'=>$series,
            'scanSeries' => $scanSeries, 'days' => $days,
            'dates' => $dates, 'filters' => $filters, 'channels'=>array_slice($channels,0,100),
            'sourceDistribution'=>$sourceDistribution,'automated'=>$automated,'unclassified'=>$unclassified,'channelCount'=>count($channels),
            'campaigns' => LinkFilters::campaigns($db,$userId),
            'platformDomains'=>LinkFilters::platformDomains($db,$userId),
        ];
    }

    private static function export(PDOStatement $query, array $dates): never
    {
        $site = require dirname(__DIR__,2) . '/config/app.php';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="clics-enlaces.csv"');
        $out = fopen('php://output', 'wb');
        fputcsv($out,['Enlace','Título','Campaña','Clics del periodo','Clics acumulados','Inicio UTC','Fin UTC',
            'Escaneos QR del periodo','Escaneos QR acumulados'], ',', '"', '');
        while ($link = $query->fetch()) {
            $title = preg_match('/^[\s\x00-\x1F]*[=+@-]|^[\t\r\n]/', $link['title']) ? "'" . $link['title'] : $link['title'];
            $campaign = $link['campaign_name'] ?? '';
            if (preg_match('/^[\s\x00-\x1F]*[=+@-]|^[\t\r\n]/',$campaign)) $campaign = "'" . $campaign;
            fputcsv($out,[ShortLinks::url($link,$site['url']),$title,$campaign,$link['period_clicks'],$link['clicks'],
                ...$dates,$link['period_scans'],$link['total_scans']], ',', '"', '');
        }
        fclose($out);
        exit;
    }

    private static function exportChannels(PDOStatement $rows,int $unclassified,array $dates): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="canales-enlaces.csv"');
        $out=fopen('php://output','wb');
        fputcsv($out,['Origen','Fuente','Medio','Campaña UTM','Clics','Automáticos detectados','Inicio UTC','Fin UTC'],',','"','');
        while ($row=$rows->fetch()) {
            $fields=array_map(static fn($value)=>preg_match('/^[\s\x00-\x1F]*[=+@-]/',$value)?"'".$value:$value,
                [$row['source'],$row['medium'],$row['campaign']]);
            fputcsv($out,[$row['channel_type'],...$fields,$row['clicks'],$row['automated'],...$dates],',','"','');
        }
        if ($unclassified>0) fputcsv($out,['Sin clasificar','','','',$unclassified,'',...$dates],',','"','');
        fclose($out);
        exit;
    }
}
