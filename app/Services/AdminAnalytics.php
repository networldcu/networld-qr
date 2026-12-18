<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class AdminAnalytics {
 public static function report(PDO $db,int $days): array {
  $start=gmdate('Y-m-d',time()-($days-1)*86400);$end=gmdate('Y-m-d');
  $run=static function(string $sql)use($db,$start,$end){$q=$db->prepare($sql);$q->execute([$start,$end]);return $q;};
  $clicks=$run('SELECT s.click_date,SUM(s.clicks) FROM link_daily_clicks s JOIN short_links l ON l.id=s.link_id WHERE l.deleted_at IS NULL AND s.click_date BETWEEN ? AND ? GROUP BY s.click_date')->fetchAll(PDO::FETCH_KEY_PAIR);
  $scans=$run("SELECT DATE(s.scanned_at),COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at>=? AND s.scanned_at<DATE_ADD(?,INTERVAL 1 DAY) GROUP BY DATE(s.scanned_at)")->fetchAll(PDO::FETCH_KEY_PAIR);
  $sources=$run('SELECT s.source label,SUM(s.clicks) total FROM link_daily_channels s JOIN short_links l ON l.id=s.link_id WHERE l.deleted_at IS NULL AND s.click_date BETWEEN ? AND ? GROUP BY s.source')->fetchAll();
  $missing=max(0,array_sum($clicks)-array_sum(array_column($sources,'total')));if($missing)$sources[]=['label'=>'Sin clasificar (histórico)','total'=>$missing];
  $series=[];for($i=0;$i<$days;$i++)$series[gmdate('Y-m-d',strtotime($start.' UTC')+$i*86400)]=0;
  return ['clicks'=>array_replace($series,$clicks),'scans'=>array_replace($series,$scans),'sources'=>$sources,'days'=>$days,'roles'=>$db->query("SELECT IF(role='admin','Administradores','Usuarios') label,COUNT(*) total FROM users GROUP BY role")->fetchAll()];
 }
}
