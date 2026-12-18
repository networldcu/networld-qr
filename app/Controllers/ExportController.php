<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Controller;
use App\Core\Database;

final class ExportController extends Controller
{
    public function analytics(): void
    {
        $user=$this->requireAuth();$pdo=Database::connection();
        $p=$pdo->prepare('SELECT history_days FROM users u WHERE u.id=?');$p->execute([$user['id']]);$history=(int)($p->fetchColumn()?:30);
        $days=(int)($_GET['days']??30);if(!in_array($days,[7,30,90,365],true))$days=30;$days=min($days,max(7,$history));
        $from=gmdate('Y-m-d 00:00:00',time()-(($days-1)*86400));$to=gmdate('Y-m-d 23:59:59');
        $advancedDesign=$pdo->prepare("SELECT analytics_level FROM users u WHERE u.id=?");$advancedDesign->execute([$user['id']]);$advancedDesignPlan=$advancedDesign->fetch();$isAdvancedDesign=(($advancedDesignPlan['analytics_level']??'basic')==='advanced')||($user['role']??'')==='admin';
        if($isAdvancedDesign){
            $q=$pdo->prepare("SELECT DATE(s.scanned_at) fecha,COALESCE(c.name,'Sin campaña') campaña,q.name codigo,q.public_id identificador,q.mode modo,COUNT(*) escaneos,COUNT(DISTINCT s.visitor_hash) visitantes_aproximados,COALESCE(s.device_type,'unknown') dispositivo,COALESCE(s.browser_name,'Desconocido') navegador,COALESCE(s.os_name,'Desconocido') sistema_operativo,COALESCE(s.referrer_host,'Directo / desconocido') referente FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id LEFT JOIN qr_campaigns c ON c.id=q.campaign_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY DATE(s.scanned_at),c.id,c.name,q.id,q.name,q.public_id,q.mode,s.device_type,s.browser_name,s.os_name,s.referrer_host ORDER BY fecha DESC,campaña,q.name");
            $headers=['Fecha UTC','Campaña','Código QR','Identificador','Modo','Escaneos','Visitantes aproximados','Dispositivo','Navegador','Sistema operativo','Referente'];
        }else{
            $q=$pdo->prepare("SELECT DATE(s.scanned_at) fecha,q.name codigo,q.public_id identificador,q.mode modo,COUNT(*) escaneos,COUNT(DISTINCT s.visitor_hash) visitantes_aproximados,COALESCE(s.device_type,'unknown') dispositivo,COALESCE(s.browser_name,'Desconocido') navegador,COALESCE(s.os_name,'Desconocido') sistema_operativo,COALESCE(s.referrer_host,'Directo / desconocido') referente FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' GROUP BY DATE(s.scanned_at),q.id,q.name,q.public_id,q.mode,s.device_type,s.browser_name,s.os_name,s.referrer_host ORDER BY fecha DESC,q.name");
            $headers=['Fecha UTC','Código QR','Identificador','Modo','Escaneos','Visitantes aproximados','Dispositivo','Navegador','Sistema operativo','Referente'];
        }
        $q->execute([$user['id'],$from,$to]);$filename='networld-qr-estadisticas-'.$days.'-dias-'.gmdate('Ymd').'.csv';
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Cache-Control: no-store');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$headers,',','"','');
        while($row=$q->fetch())fputcsv($out,array_map([$this,'safeCell'],array_values($row)),',','"','');fclose($out);exit;
    }
    private function safeCell(mixed $value): string
    {
        $v=(string)($value??'');if($v!==''&&preg_match('/^[=+@\-\t\r]/',$v))$v="'".$v;return $v;
    }
}
