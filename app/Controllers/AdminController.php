<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\WifiPayload;
use App\Services\AccountSecurity;
use App\Services\Access;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;

final class AdminController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin(); $pdo=Database::connection();
        $stats=['users'=>(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),'active'=>(int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn(),'pending'=>(int)$pdo->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn(),'qr'=>(int)$pdo->query('SELECT COUNT(*) FROM qr_codes WHERE deleted_at IS NULL')->fetchColumn()];
        $section=(string)($_GET['section']??'dashboard');
        if(!in_array($section,['dashboard','users','mail','audit','legal','updates','security'],true)) $section='dashboard';
        $data=['title'=>'Administración','adminSection'=>$section,'stats'=>$stats];
        if($section==='security') $data['limits']=\App\Services\Policy::settings($pdo);
        if($section==='dashboard'){
            $days=(int)($_GET['analytics_days']??30);
            $data['analytics']=\App\Services\AdminAnalytics::report($pdo,in_array($days,[7,30,90],true)?$days:30);
        }
        if($section==='users'){
            $search=mb_substr(trim((string)($_GET['q']??'')),0,120);
            $page=max(1,min(100000,(int)($_GET['page']??1)));
            $q=$pdo->prepare('SELECT id,full_name,email,role,status,max_static_qr,max_dynamic_qr FROM users WHERE email LIKE ? OR full_name LIKE ? ORDER BY id DESC LIMIT 26 OFFSET '.(($page-1)*25));
            $q->execute(["%$search%","%$search%"]);
            $data+=compact('search','page')+['users'=>$q->fetchAll(),'defaults'=>Access::defaults($pdo),'editing'=>null];
            if(!empty($_GET['user_id'])){
                $q=$pdo->prepare('SELECT id,full_name,email,status,role,email_verified_at,'.implode(',',array_keys($data['defaults'])).' FROM users WHERE id=?');
                $q->execute([(int)$_GET['user_id']]);
                $data['editing']=$q->fetch()?:null;
            }
        }
        if($section==='audit') $data['logs']=$pdo->query('SELECT a.action,a.entity_type,a.entity_id,a.details_json,a.created_at,u.email actor_email FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id ORDER BY a.id DESC LIMIT 100')->fetchAll();
        if($section==='mail') $data['mailSettings']=\App\Services\Mailer::publicSettings();
        if($section==='legal') $data['legalDocuments']=\App\Services\LegalDocuments::all();
        $this->render('admin/index',$data);
    }
    public function security(): void
    {
        $admin=$this->requireAdmin();
        Security::verifyCsrf();
        try {
            \App\Services\Policy::save(Database::connection(),(int)$admin['id'],$_POST);
            $this->flash('success','Límites de seguridad actualizados.');
        } catch (\DomainException $e){ $this->flash('warning',$e->getMessage()); }
        $this->redirect('/admin?section=security');
    }

    public function checkUpdates(): void
    {
        $this->requireAdmin();
        Security::verifyCsrf();
        $version = (require dirname(__DIR__, 2).'/config/app.php')['version'];
        $last = $_SESSION['release_check'] ?? [];
        if (($last['installed'] ?? '') !== $version || time() - ($last['time'] ?? 0) >= 60) {
            $_SESSION['release_check'] = \App\Services\GitHubReleases::check($version)
                + ['installed'=>$version, 'time'=>time()];
        }
        $this->redirect('/admin?section=updates');
    }

    public function updateUser(): void
    {
        $actor=$this->requireAdmin();
        Security::verifyCsrf();
        try {
            Access::admin(Database::connection(),(int)$actor['id'],$_POST);
            $this->flash('success','Cambios guardados.');
        } catch(\DomainException $e){
            $this->flash('warning',$e->getMessage());
        } catch(\Throwable $e){
            error_log('Personal users: '.$e->getCode());
            $this->flash('danger','No se guardaron los cambios. Comprueba que el correo no esté registrado.');
        }
        $this->redirect('/admin?section=users');
    }

    public function updateLegalDocuments(): void
    {
        $admin=$this->requireAdmin(); Security::verifyCsrf();
        $termsTitle=mb_substr(trim((string)($_POST['terms_title']??'')),0,160);
        $termsBody=trim((string)($_POST['terms_body']??''));
        $privacyTitle=mb_substr(trim((string)($_POST['privacy_title']??'')),0,160);
        $privacyBody=trim((string)($_POST['privacy_body']??''));
        if($termsTitle===''||$privacyTitle===''||$termsBody===''||$privacyBody===''||strlen($termsBody)>60000||strlen($privacyBody)>60000){
            $this->flash('danger','Los títulos y textos son obligatorios. Cada documento admite hasta 60 KB de texto.');
            $this->redirect('/admin?section=legal');
        }
        $pdo=Database::connection();
        try{
            $pdo->beginTransaction();
            \App\Services\LegalDocuments::save('terms',$termsTitle,$termsBody);
            \App\Services\LegalDocuments::save('privacy',$privacyTitle,$privacyBody);
            $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$admin['id'],'admin.legal_documents_updated','system',null,json_encode(['terms_version'=>\App\Services\LegalDocuments::version($termsBody,$termsTitle),'privacy_version'=>\App\Services\LegalDocuments::version($privacyBody,$privacyTitle)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
            $pdo->commit();
            $this->flash('success','Documentos legales guardados. Los usuarios deberán aceptar la nueva versión al volver a utilizar la plataforma.');
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR legal update] '.$e->getMessage());$this->flash('danger','No se pudieron guardar los documentos legales.');}
        $this->redirect('/admin?section=legal');
    }

    public function updateMailSettings(): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $transport=(string)($_POST['mail_transport']??'php_mail');$host=trim((string)($_POST['mail_smtp_host']??''));$port=(int)($_POST['mail_smtp_port']??587);$encryption=(string)($_POST['mail_smtp_encryption']??'tls');$username=trim((string)($_POST['mail_smtp_username']??''));$password=(string)($_POST['mail_smtp_password']??'');$from=trim((string)($_POST['mail_from_address']??''));$fromName=trim((string)($_POST['mail_from_name']??'NETWORLD QR'));$reply=trim((string)($_POST['mail_reply_to']??''));
        if(!in_array($transport,['php_mail','smtp'],true)||!in_array($encryption,['none','tls','ssl'],true)||$port<1||$port>65535||!filter_var($from,FILTER_VALIDATE_EMAIL)||($reply!==''&&!filter_var($reply,FILTER_VALIDATE_EMAIL))||($transport==='smtp'&&$host==='')){$this->flash('danger','Revisa el método, servidor, puerto y direcciones de correo.');$this->redirect('/admin?section=mail');}
        $values=['mail_transport'=>$transport,'mail_smtp_host'=>$host,'mail_smtp_port'=>(string)$port,'mail_smtp_encryption'=>$encryption,'mail_smtp_username'=>$username,'mail_from_address'=>$from,'mail_from_name'=>$fromName,'mail_reply_to'=>$reply];
        if($password!==''){if(strlen((string)($_ENV['APP_KEY']??''))<32){$this->flash('danger','Configura una APP_KEY segura de al menos 32 caracteres en .env antes de guardar la contraseña SMTP.');$this->redirect('/admin?section=mail');}$values['mail_smtp_password']=\App\Services\Mailer::encryptPassword($password);}else{$existing=$pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key='mail_smtp_password'");$existing->execute();if($existing->fetchColumn()===false)$values['mail_smtp_password']='';}
        foreach($values as $key=>$value){$q=$pdo->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$q->execute([$key,$value]);}
        $pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?, 'admin.mail_settings_updated','system',NULL,?)")->execute([$admin['id'],json_encode(['transport'=>$transport,'smtp_host'=>$host,'smtp_port'=>$port,'encryption'=>$encryption])]);
        $this->flash('success','Configuración de correo guardada.');$this->redirect('/admin?section=mail');
    }
    public function testMail(): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$to=trim((string)($_POST['test_email']??$admin['email']));
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)){$this->flash('danger','Introduce una dirección de prueba válida.');$this->redirect('/admin?section=mail');}
        $sent=\App\Services\Mailer::send($to,'Prueba de correo NETWORLD QR','<p>La configuración de correo de <b>NETWORLD QR</b> funciona correctamente.</p><p>Mensaje de prueba solicitado desde Administración.</p>');
        $this->flash($sent?'success':'danger',$sent?'Correo de prueba enviado a '.$to.'.':'No se pudo enviar el correo. Revisa la configuración y el registro de errores del servidor.');$this->redirect('/admin?section=mail');
    }

    public function qrIndex(): void
    {
        $this->requireAdmin(); $pdo=Database::connection();
        $term=trim((string)($_GET['q']??'')); $mode=(string)($_GET['mode']??''); $status=(string)($_GET['status']??'active');
        if(!in_array($mode,['','static','dynamic'],true))$mode='';
        if(!in_array($status,['active','paused','archived','deleted','all'],true))$status='active';
        $where=[]; $params=[];
        if($status==='deleted')$where[]='q.deleted_at IS NOT NULL';
        elseif($status==='all')$where[]='q.deleted_at IS NULL';
        else{$where[]='q.deleted_at IS NULL';$where[]='q.status=?';$params[]=$status;}
        if($mode!==''){$where[]='q.mode=?';$params[]=$mode;}
        if($term!==''){$where[]='(q.name LIKE ? OR q.public_id LIKE ? OR u.email LIKE ? OR u.full_name LIKE ? OR q.destination_url LIKE ?)';$like='%'.$term.'%';array_push($params,$like,$like,$like,$like,$like);}
        $clause=' WHERE '.implode(' AND ',$where);
        $count=$pdo->prepare('SELECT COUNT(*) FROM qr_codes q JOIN users u ON u.id=q.user_id'.$clause);$count->execute($params);$total=(int)$count->fetchColumn();
        $perPage=30;$pages=max(1,(int)ceil($total/$perPage));$page=max(1,min($pages,(int)($_GET['page']??1)));$offset=($page-1)*$perPage;
        $sql='SELECT q.id,q.public_id,q.name,q.type,q.mode,q.status,q.destination_url,q.created_at,q.deleted_at,u.full_name AS owner_name,u.email FROM qr_codes q JOIN users u ON u.id=q.user_id'.$clause.' ORDER BY q.id DESC LIMIT '.$perPage.' OFFSET '.$offset;
        $stmt=$pdo->prepare($sql);$stmt->execute($params);$codes=$stmt->fetchAll();
        $totals=['all'=>(int)$pdo->query('SELECT COUNT(*) FROM qr_codes WHERE deleted_at IS NULL')->fetchColumn(),'dynamic'=>(int)$pdo->query("SELECT COUNT(*) FROM qr_codes WHERE deleted_at IS NULL AND mode='dynamic'")->fetchColumn(),'static'=>(int)$pdo->query("SELECT COUNT(*) FROM qr_codes WHERE deleted_at IS NULL AND mode='static'")->fetchColumn(),'deleted'=>(int)$pdo->query('SELECT COUNT(*) FROM qr_codes WHERE deleted_at IS NOT NULL')->fetchColumn()];
        $this->render('admin/qr-index',['title'=>'Gestión global de QR','codes'=>$codes,'term'=>$term,'mode'=>$mode,'status'=>$status,'total'=>$total,'page'=>$page,'pages'=>$pages,'totals'=>$totals]);
    }

    public function qrShow(string $publicId): void
    {
        $this->requireAdmin();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT q.*,u.full_name owner_name,u.email owner_email,u.role owner_role,u.can_design,c.name campaign_name FROM qr_codes q JOIN users u ON u.id=q.user_id LEFT JOIN qr_campaigns c ON c.id=q.campaign_id WHERE q.public_id=? LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr){http_response_code(404);exit('Código QR no encontrado.');}
        if ($qr['type']==='wifi' && (int)$qr['user_id']!==(int)$_SESSION['user']['id']) {
            unset($qr['payload_json'],$qr['design_json']);
            $this->render('admin/qr-private',['title'=>'Código Wi-Fi','qr'=>$qr]);
            return;
        }
        $app=require dirname(__DIR__,2).'/config/app.php';$stored=WifiPayload::read($qr);
        $qrContent=$qr['mode']==='dynamic'?$app['url'].'/r/'.$qr['public_id']:($stored['content']??'');
        $design=json_decode((string)$qr['design_json'],true)?:['foreground'=>'#111827','background'=>'#ffffff'];
        $scans=$pdo->prepare("SELECT COUNT(*) FROM qr_scans WHERE qr_id=? AND device_type<>'bot'");$scans->execute([$qr['id']]);
        $this->render('admin/qr-show',['title'=>'Administrar código QR','qr'=>$qr,'qrContent'=>$qrContent,'design'=>$design,'stored'=>$stored,'advancedDesign'=>($qr['can_design']||($qr['owner_role']??'')==='admin'),'scanCount'=>(int)$scans->fetchColumn()]);
    }

    public function updateQr(string $publicId): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT * FROM qr_codes WHERE public_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr){$this->flash('danger','El código QR no existe o está en la papelera.');$this->redirect('/admin/qr');}
        if ($qr['type']==='wifi' && (int)$qr['user_id']!==(int)$admin['id']){
            http_response_code(403); exit('Solo el titular puede editar el contenido Wi-Fi.');
        }
        $name=mb_substr(trim((string)($_POST['name']??'')),0,120);
        if($name===''){$this->flash('danger','El nombre del QR no puede estar vacío.');$this->redirect('/admin/qr/'.$publicId);}
        $details=['name_changed'=>$name!==$qr['name']];$pdo->beginTransaction();
        try{
            if($qr['mode']==='dynamic'){
                $url=trim((string)($_POST['destination_url']??''));
                if(!\App\Services\ShortLinks::validDestination($url))throw new \InvalidArgumentException('La URL de destino no es válida.');
                if($url!==$qr['destination_url']){$pdo->prepare('UPDATE qr_codes SET destination_url=?,name=? WHERE id=?')->execute([$url,$name,$qr['id']]);$pdo->prepare('INSERT INTO qr_destinations(qr_id,destination_url) VALUES(?,?)')->execute([$qr['id'],$url]);$details['destination_changed']=true;}else{$pdo->prepare('UPDATE qr_codes SET name=? WHERE id=?')->execute([$name,$qr['id']]);$details['destination_changed']=false;}
            }else{
                $content=trim((string)($_POST['content']??''));
                if($content===''||strlen($content)>2900)throw new \InvalidArgumentException('El contenido estático debe tener entre 1 y 2900 caracteres.');
                if($qr['type']==='url'&&(!\App\Services\ShortLinks::validDestination($content)))throw new \InvalidArgumentException('El contenido de un QR URL debe ser una dirección http:// o https:// válida.');
                $payload=WifiPayload::read($qr);$old=(string)($payload['content']??'');if($old!==$content) $payload=['content'=>$content];
                $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                if($qr['type']==='wifi') $json=WifiPayload::seal($json,(int)$qr['user_id'],$publicId);
                $pdo->prepare('UPDATE qr_codes SET name=?,payload_json=? WHERE id=?')->execute([$name,$json,$qr['id']]);
                $details['content_changed']=$old!==$content;
            }
            $this->auditQr($pdo,(int)$admin['id'],'admin.qr_updated',(int)$qr['id'],['public_id'=>$publicId,'owner_id'=>(int)$qr['user_id']]+$details);
            $pdo->commit();$this->flash('success','Código QR actualizado correctamente.');
        }catch(\InvalidArgumentException $e){$pdo->rollBack();$this->flash('danger',$e->getMessage());}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR] Admin QR update: '.$e->getMessage());$this->flash('danger','No se pudo actualizar el QR. No se guardaron cambios.');}
        $this->redirect('/admin/qr/'.$publicId);
    }

    public function toggleQr(string $publicId): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT id,user_id,status FROM qr_codes WHERE public_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr||!in_array($qr['status'],['active','paused','archived'],true)){$this->flash('danger','No se puede cambiar el estado de este QR.');$this->redirect('/admin/qr');}
        $next=$qr['status']==='active'?'paused':'active';$pdo->beginTransaction();
        try{$pdo->prepare('UPDATE qr_codes SET status=? WHERE id=?')->execute([$next,$qr['id']]);$this->auditQr($pdo,(int)$admin['id'],'admin.qr_status_changed',(int)$qr['id'],['public_id'=>$publicId,'owner_id'=>(int)$qr['user_id'],'status'=>$next]);$pdo->commit();$this->flash('success','Estado del QR actualizado.');}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR] Admin QR status: '.$e->getMessage());$this->flash('danger','No se pudo cambiar el estado del QR.');}
        $this->redirect('/admin/qr/'.$publicId);
    }

    public function deleteQr(string $publicId): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT id,user_id,name,status FROM qr_codes WHERE public_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr){$this->flash('warning','El QR no existe o ya está en la papelera.');$this->redirect('/admin/qr');}
        $pdo->beginTransaction();
        try{$pdo->prepare("UPDATE qr_codes SET status_before_delete=status,status='archived',deleted_at=UTC_TIMESTAMP(),deleted_by=? WHERE id=?")->execute([$admin['id'],$qr['id']]);$this->auditQr($pdo,(int)$admin['id'],'admin.qr_trashed',(int)$qr['id'],['public_id'=>$publicId,'owner_id'=>(int)$qr['user_id'],'name'=>$qr['name']]);$pdo->commit();$this->flash('success','QR enviado a la papelera. Puedes restaurarlo cuando quieras.');}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR] Admin QR trash: '.$e->getMessage());$this->flash('danger','No se pudo enviar el QR a la papelera.');}
        $this->redirect('/admin/qr');
    }

    public function restoreQr(string $publicId): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT id,user_id,name FROM qr_codes WHERE public_id=? AND deleted_at IS NOT NULL LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr){$this->flash('warning','No se encontró el QR en la papelera.');$this->redirect('/admin/qr?status=deleted');}
        $pdo->beginTransaction();
        try{$pdo->prepare("UPDATE qr_codes SET status=COALESCE(status_before_delete,'paused'),status_before_delete=NULL,deleted_at=NULL,deleted_by=NULL WHERE id=?")->execute([$qr['id']]);$this->auditQr($pdo,(int)$admin['id'],'admin.qr_restored',(int)$qr['id'],['public_id'=>$publicId,'owner_id'=>(int)$qr['user_id']]);$pdo->commit();$this->flash('success','QR restaurado. Se recuperó su estado anterior.');}
        catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR] Admin QR restore: '.$e->getMessage());$this->flash('danger','No se pudo restaurar el QR.');}
        $this->redirect('/admin/qr/'.$publicId);
    }

    public function purgeQr(string $publicId): void
    {
        $admin=$this->requireAdmin();Security::verifyCsrf();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT id,user_id,name FROM qr_codes WHERE public_id=? AND deleted_at IS NOT NULL LIMIT 1');$q->execute([$publicId]);$qr=$q->fetch();
        if(!$qr){$this->flash('warning','Solo puedes eliminar definitivamente un QR que esté en la papelera.');$this->redirect('/admin/qr?status=deleted');}
        $pdo->beginTransaction();
        try{
            $this->auditQr($pdo,(int)$admin['id'],'admin.qr_permanently_deleted',(int)$qr['id'],['public_id'=>$publicId,'owner_id'=>(int)$qr['user_id'],'name'=>$qr['name']]);
            $pdo->prepare('DELETE FROM qr_codes WHERE id=? AND deleted_at IS NOT NULL')->execute([$qr['id']]);$pdo->commit();
            $this->flash('success','QR eliminado definitivamente junto con sus estadísticas y registros asociados.');
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR] Admin QR purge: '.$e->getMessage());$this->flash('danger','No se pudo eliminar definitivamente el QR.');}
        $this->redirect('/admin/qr?status=deleted');
    }

    private function auditQr($pdo,int $actor,string $action,int $entityId,array $details): void
    {
        $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$actor,$action,'qr',$entityId,json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    }

}
