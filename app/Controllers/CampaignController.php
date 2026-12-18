<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;

final class CampaignController extends Controller
{
    public function index(): void
    {
        $user=$this->requireAuth();$pdo=Database::connection();
        $q=$pdo->prepare("SELECT c.id,c.name,c.description,c.status,c.starts_at,c.ends_at,c.created_at,
            (SELECT COUNT(*) FROM qr_codes q WHERE q.campaign_id=c.id AND q.deleted_at IS NULL) qr_count,
            (SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q2 ON q2.id=s.qr_id WHERE q2.campaign_id=c.id AND q2.deleted_at IS NULL AND s.device_type<>'bot') scans,
            (SELECT COUNT(*) FROM qr_codes q3 WHERE q3.campaign_id=c.id AND q3.deleted_at IS NULL AND q3.mode='dynamic') dynamic_count,
            (SELECT COUNT(*) FROM short_links l WHERE l.campaign_id=c.id AND l.deleted_at IS NULL) link_count,
            (SELECT COALESCE(SUM(l.clicks),0) FROM short_links l WHERE l.campaign_id=c.id AND l.deleted_at IS NULL) link_clicks
            FROM qr_campaigns c WHERE c.user_id=? ORDER BY c.id DESC");
        $q->execute([$user['id']]);$campaigns=$q->fetchAll();
        $count=$pdo->prepare('SELECT COUNT(*) FROM qr_campaigns WHERE user_id=?');$count->execute([$user['id']]);$used=(int)$count->fetchColumn();
        $this->render('campaigns/index',['title'=>'Campañas','campaigns'=>$campaigns,'campaignUsed'=>$used,'isAdmin'=>($user['role']??'')==='admin']);
    }
    public function create(): void
    {
        $user=$this->requireAuth();Security::verifyCsrf();$name=mb_substr($this->post('name'),0,120);$description=mb_substr($this->post('description'),0,500);
        if($name===''){$this->flash('danger','Escribe un nombre para la campaña.');$this->redirect('/campaigns');}
        $pdo=Database::connection();
        $pdo->prepare('INSERT INTO qr_campaigns(user_id,name,description) VALUES(?,?,?)')->execute([$user['id'],$name,$description!==''?$description:null]);
        $this->audit($pdo,(int)$user['id'],'campaign.created','campaign',(int)$pdo->lastInsertId(),['name'=>$name]);
        $this->flash('success','Campaña creada.');$this->redirect('/campaigns');
    }
    public function update(): void
    {
        $user=$this->requireAuth();Security::verifyCsrf();$id=(int)($_POST['campaign_id']??0);$name=mb_substr($this->post('name'),0,120);$description=mb_substr($this->post('description'),0,500);
        $status=(string)($_POST['status']??'active');$start=trim((string)($_POST['starts_at']??''));$end=trim((string)($_POST['ends_at']??''));
        if($id<1||$name===''||!in_array($status,['active','paused','archived'],true)){$this->flash('danger','Revisa los datos de la campaña.');$this->redirect('/campaigns');}
        $start=$start!==''?str_replace('T',' ',$start).(strlen($start)===16?':00':''):null;$end=$end!==''?str_replace('T',' ',$end).(strlen($end)===16?':00':''):null;
        foreach([$start,$end] as $dateValue){if($dateValue!==null){$parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$dateValue);if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$dateValue){$this->flash('danger','Una de las fechas de la campaña no es válida.');$this->redirect('/campaigns');}}}
        if($start&&$end&&strtotime($end)<=strtotime($start)){$this->flash('danger','La fecha final debe ser posterior a la inicial.');$this->redirect('/campaigns');}
        $pdo=Database::connection();$q=$pdo->prepare('UPDATE qr_campaigns SET name=?,description=?,status=?,starts_at=?,ends_at=? WHERE id=? AND user_id=?');$q->execute([$name,$description!==''?$description:null,$status,$start,$end,$id,$user['id']]);
        if($q->rowCount())$this->audit($pdo,(int)$user['id'],'campaign.updated','campaign',$id,['name'=>$name,'status'=>$status]);
        $this->flash('success','Campaña actualizada.');$this->redirect('/campaigns');
    }
    public function toggle(): void
    {
        $user=$this->requireAuth();Security::verifyCsrf();$id=(int)($_POST['campaign_id']??0);$pdo=Database::connection();
        $q=$pdo->prepare('SELECT status FROM qr_campaigns WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);$status=$q->fetchColumn();
        if(!$status){$this->flash('warning','No se encontró la campaña.');$this->redirect('/campaigns');}
        $next=$status==='active'?'paused':'active';$pdo->prepare('UPDATE qr_campaigns SET status=? WHERE id=? AND user_id=?')->execute([$next,$id,$user['id']]);
        $this->audit($pdo,(int)$user['id'],'campaign.status_changed','campaign',$id,['status'=>$next]);$this->flash('success','Estado de la campaña actualizado.');$this->redirect('/campaigns');
    }
    public function delete(): void
    {
        $user=$this->requireAuth();Security::verifyCsrf();$id=(int)($_POST['campaign_id']??0);$pdo=Database::connection();
        $q=$pdo->prepare('SELECT name FROM qr_campaigns WHERE id=? AND user_id=?');$q->execute([$id,$user['id']]);$name=$q->fetchColumn();
        if($name){$pdo->prepare('DELETE FROM qr_campaigns WHERE id=? AND user_id=?')->execute([$id,$user['id']]);$this->audit($pdo,(int)$user['id'],'campaign.deleted','campaign',$id,['name'=>$name]);$this->flash('success','Campaña eliminada. Los códigos QR y enlaces se conservaron sin campaña.');}
        else $this->flash('warning','No se encontró la campaña.');
        $this->redirect('/campaigns');
    }
    private function audit($pdo,int $actor,string $action,string $type,int $id,array $details): void
    {
        $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$actor,$action,$type,$id,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    }
}
