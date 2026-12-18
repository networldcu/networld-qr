<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\LinkAnalytics;
use App\Services\LinkFilters;
use App\Services\LinkAccess;

final class AnalyticsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $pdo = Database::connection();
        $linkPlan = LinkAccess::forUser($pdo, $user);
        $linkFilters = LinkFilters::input($_GET, true);
        $linkDays = LinkAnalytics::days($_GET['link_days'] ?? null);
        $export = $_GET['export'] ?? '';
        if (in_array($export, ['csv','channels'], true) && !$linkPlan['link_stats']) {
            $this->flash('warning', 'Tu cuenta incluye clics acumulados. El historial y la exportación de enlaces requieren permiso.');
            $this->redirect('/analytics#analitica-enlaces');
        }
        $linkReport = $linkPlan['link_stats']
            ? LinkAnalytics::report($pdo, (int)$user['id'], $linkDays, $linkFilters, is_string($export) ? $export : '')
            : null;
        $clickTotals = $linkReport === null ? LinkAnalytics::totals($pdo, (int)$user['id']) : null;
        $range = $this->range((int)$user['history_days']);
        $qrDays = $this->requestedDays();
        [$from, $to] = $this->period($range);

        $q = $pdo->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot'");
        $q->execute([$user['id'], $from, $to]);
        $scans = (int)$q->fetchColumn();

        // daily_statistics cuenta visitantes aproximados únicos por QR y día.
        $q = $pdo->prepare('SELECT COALESCE(SUM(d.visitors_approx),0) FROM daily_statistics d JOIN qr_codes q ON q.id=d.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND d.stat_date BETWEEN DATE(?) AND DATE(?)');
        $q->execute([$user['id'], $from, $to]);
        $visitors = (int)$q->fetchColumn();

        $q = $pdo->prepare("SELECT DATE(s.scanned_at) day,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY DATE(s.scanned_at) ORDER BY day");
        $q->execute([$user['id'], $from, $to]);
        $daily = $this->fillDays($q->fetchAll(), $range);

        $q = $pdo->prepare('SELECT d.stat_date day,COALESCE(SUM(d.visitors_approx),0) total FROM daily_statistics d JOIN qr_codes q ON q.id=d.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND d.stat_date BETWEEN DATE(?) AND DATE(?) GROUP BY d.stat_date ORDER BY d.stat_date');
        $q->execute([$user['id'], $from, $to]);
        $visitorDays = $this->fillDays($q->fetchAll(), $range);
        $visitorMap = [];
        foreach ($visitorDays as $row) $visitorMap[$row['day']] = $row['total'];
        foreach ($daily as &$row) $row['visitors'] = $visitorMap[$row['day']] ?? 0;
        unset($row);

        $q = $pdo->prepare("SELECT s.device_type label,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY s.device_type ORDER BY total DESC");
        $q->execute([$user['id'], $from, $to]); $devices = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(s.browser_name,'Desconocido') label,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY s.browser_name ORDER BY total DESC LIMIT 8");
        $q->execute([$user['id'], $from, $to]); $browsers = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(s.os_name,'Desconocido') label,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY s.os_name ORDER BY total DESC LIMIT 8");
        $q->execute([$user['id'], $from, $to]); $systems = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(s.referrer_host,'Directo / desconocido') label,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY s.referrer_host ORDER BY total DESC LIMIT 10");
        $q->execute([$user['id'], $from, $to]); $referrers = $q->fetchAll();
        $q = $pdo->prepare("SELECT q.public_id,q.name,COUNT(s.id) scans FROM qr_codes q LEFT JOIN qr_scans s ON s.qr_id=q.id AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' WHERE q.user_id=? AND q.deleted_at IS NULL AND q.mode='dynamic' GROUP BY q.id ORDER BY scans DESC,q.id DESC LIMIT 10");
        $q->execute([$from, $to, $user['id']]); $top = $q->fetchAll();

        $usage = $this->monthlyUsage($pdo, $user);
        $advancedAnalytics = ($user['analytics_level'] ?? 'basic') === 'advanced' || ($user['role'] ?? '') === 'admin';
        $comparison = ['previous'=>0,'change'=>null,'best_day'=>'—','best_day_scans'=>0];
        $campaignPerformance = []; $hourly = [];
        if ($advancedAnalytics) {
            $previousTo = gmdate('Y-m-d 23:59:59', time()-($range*86400));
            $previousFrom = gmdate('Y-m-d 00:00:00', time()-(($range*2-1)*86400));
            $q=$pdo->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot'");
            $q->execute([$user['id'],$previousFrom,$previousTo]);$comparison['previous']=(int)$q->fetchColumn();
            $comparison['change']=$comparison['previous']>0?round((($scans-$comparison['previous'])/$comparison['previous'])*100,1):null;
            foreach($daily as $d)if((int)$d['total']>$comparison['best_day_scans']){$comparison['best_day']=$d['day'];$comparison['best_day_scans']=(int)$d['total'];}
            $q=$pdo->prepare("SELECT COALESCE(c.name,'Sin campaña') campaign,COUNT(s.id) scans FROM qr_codes q LEFT JOIN qr_campaigns c ON c.id=q.campaign_id LEFT JOIN qr_scans s ON s.qr_id=q.id AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' WHERE q.user_id=? AND q.deleted_at IS NULL GROUP BY c.id,c.name ORDER BY scans DESC LIMIT 10");
            $q->execute([$from,$to,$user['id']]);$campaignPerformance=$q->fetchAll();
            $q=$pdo->prepare("SELECT HOUR(scanned_at) hour,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY HOUR(scanned_at) ORDER BY hour");
            $q->execute([$user['id'],$from,$to]);$hourly=$q->fetchAll();
        }
        $this->render('analytics/index', [
            'title'=>'Estadísticas', 'range'=>$range, 'historyDays'=>(int)$user['history_days'],
            'qrDays'=>$qrDays, 'linkReport'=>$linkReport, 'clickTotals'=>$clickTotals,
            'linkAllowed'=>$linkPlan['max_links'] === null || (int)$linkPlan['max_links'] > 0,
            'scans'=>$scans, 'visitors'=>$visitors, 'daily'=>$daily, 'devices'=>$devices,
            'browsers'=>$browsers, 'systems'=>$systems, 'referrers'=>$referrers,
            'top'=>$top, 'usage'=>$usage, 'monthlyLimit'=>$user['role']==='admin'?null:$user['monthly_scans'],
            'advancedAnalytics'=>$advancedAnalytics,'comparison'=>$comparison,'campaignPerformance'=>$campaignPerformance,'hourly'=>$hourly
        ]);
    }

    public function legacyLinks(): void
    {
        $this->requireAuth();
        $params = LinkFilters::input($_GET, true);
        $params['link_days'] = LinkAnalytics::days($_GET['days'] ?? null);
        $export = $_GET['export'] ?? '';
        if (in_array($export, ['csv','channels'], true)) $params['export'] = $export;
        $this->redirect('/analytics?' . http_build_query($params) . '#analitica-enlaces');
    }

    public function qr(string $publicId): void
    {
        $user = $this->requireAuth();
        $pdo = Database::connection();
        $q = $pdo->prepare('SELECT id,public_id,name,mode,status FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL LIMIT 1');
        $q->execute([$publicId, $user['id']]);
        $qr = $q->fetch();
        if (!$qr) { http_response_code(404); exit('Código QR no encontrado.'); }

        $range = $this->range((int)$user['history_days']);
        [$from, $to] = $this->period($range);
        $q = $pdo->prepare("SELECT COUNT(*) FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot'");
        $q->execute([$qr['id'], $from, $to]); $scans = (int)$q->fetchColumn();
        $q = $pdo->prepare('SELECT COALESCE(SUM(visitors_approx),0) FROM daily_statistics WHERE qr_id=? AND stat_date BETWEEN DATE(?) AND DATE(?)');
        $q->execute([$qr['id'], $from, $to]); $visitors = (int)$q->fetchColumn();
        $q = $pdo->prepare("SELECT DATE(scanned_at) day,COUNT(*) total FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot' GROUP BY DATE(scanned_at) ORDER BY day");
        $q->execute([$qr['id'], $from, $to]); $daily = $this->fillDays($q->fetchAll(), $range);
        $q = $pdo->prepare('SELECT stat_date day,visitors_approx total FROM daily_statistics WHERE qr_id=? AND stat_date BETWEEN DATE(?) AND DATE(?) ORDER BY stat_date');
        $q->execute([$qr['id'], $from, $to]); $visitorDays = $this->fillDays($q->fetchAll(), $range);
        $visitorMap = [];
        foreach ($visitorDays as $row) $visitorMap[$row['day']] = $row['total'];
        foreach ($daily as &$row) $row['visitors'] = $visitorMap[$row['day']] ?? 0;
        unset($row);

        $q = $pdo->prepare("SELECT device_type label,COUNT(*) total FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot' GROUP BY device_type ORDER BY total DESC");
        $q->execute([$qr['id'], $from, $to]); $devices = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(browser_name,'Desconocido') label,COUNT(*) total FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot' GROUP BY browser_name ORDER BY total DESC LIMIT 8");
        $q->execute([$qr['id'], $from, $to]); $browsers = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(os_name,'Desconocido') label,COUNT(*) total FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot' GROUP BY os_name ORDER BY total DESC LIMIT 8");
        $q->execute([$qr['id'], $from, $to]); $systems = $q->fetchAll();
        $q = $pdo->prepare("SELECT COALESCE(referrer_host,'Directo / desconocido') label,COUNT(*) total FROM qr_scans WHERE qr_id=? AND scanned_at BETWEEN ? AND ? AND device_type<>'bot' GROUP BY referrer_host ORDER BY total DESC LIMIT 10");
        $q->execute([$qr['id'], $from, $to]); $referrers = $q->fetchAll();

        $this->render('analytics/qr', [
            'title'=>'Estadísticas · '.$qr['name'], 'qr'=>$qr, 'range'=>$range,
            'historyDays'=>(int)$user['history_days'], 'scans'=>$scans, 'visitors'=>$visitors,
            'daily'=>$daily, 'devices'=>$devices, 'browsers'=>$browsers,
            'systems'=>$systems, 'referrers'=>$referrers
        ]);
    }

    private function range(int $history): int
    {
        return min($this->requestedDays(), max(7, $history));
    }

    private function requestedDays(): int
    {
        $value = $_GET['days'] ?? 30;
        $requested = is_scalar($value) ? (int)$value : 30;
        return in_array($requested, [7,30,90,365], true) ? $requested : 30;
    }

    private function period(int $range): array
    {
        return [gmdate('Y-m-d 00:00:00', time()-(($range-1)*86400)), gmdate('Y-m-d 23:59:59')];
    }

    private function fillDays(array $rows, int $range): array
    {
        $map = [];
        foreach ($rows as $row) $map[(string)$row['day']] = (int)$row['total'];
        $out = [];
        for ($i=$range-1; $i>=0; $i--) {
            $day = gmdate('Y-m-d', time()-($i*86400));
            $out[] = ['day'=>$day, 'total'=>$map[$day] ?? 0];
        }
        return $out;
    }

    private function monthlyUsage($pdo, array $user): int
    {
        $q = $pdo->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at>=DATE_FORMAT(UTC_TIMESTAMP(),'%Y-%m-01 00:00:00') AND s.device_type<>'bot'");
        $q->execute([$user['id']]);
        return (int)$q->fetchColumn();
    }
}
