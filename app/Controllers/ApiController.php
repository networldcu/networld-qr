<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\WifiPayload;
use App\Services\AccountSecurity;
use App\Services\Access;
use App\Core\Database;
use App\Core\Security;
use App\Services\LegalDocuments;
use App\Services\Mailer;
use App\Services\QrRecords;
use App\Services\AccountUsage;
use App\Services\LinkAccess;

final class ApiController
{
    public function appVersion(): void {
        $config=require dirname(__DIR__,2).'/config/app.php';
        $brand=\App\Services\Branding::current();
        $this->out(['ok'=>true,'name'=>$brand['name'],'version'=>$config['version'],
            'branding'=>['accent'=>$brand['accent'],'ink'=>$brand['ink'],'on_accent'=>$brand['on_accent'],'logo'=>$brand['logo']]]);
    }
    private function out(array $data, int $status=200): never {
        http_response_code($status); header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store'); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
    }
    private function body(): array {
        $raw=file_get_contents('php://input'); $data=json_decode($raw?:'{}',true);
        return is_array($data)?$data:[];
    }
    private function auth(bool $write=false): array {
        if (empty($_SESSION['user']['id'])) $this->out(['ok'=>false,'error'=>'auth_required','message'=>'Inicia sesión para continuar.'],401);
        $pdo=Database::connection();
        $q=$pdo->prepare('SELECT u.session_version,u.id,u.email,u.full_name,u.role,u.status,u.email_verified_at,u.terms_version,u.privacy_version,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=? LIMIT 1');
        $q->execute([$_SESSION['user']['id']]); $u=$q->fetch();
        if($u && !AccountSecurity::valid($u)) {
            $_SESSION=[];
            $this->out(['ok'=>false,'error'=>'auth_required','message'=>'Tu sesión ha vencido. Vuelve a iniciar sesión.'],401);
        }
        if(!$u || $u['status']!=='active' || empty($u['email_verified_at'])) { unset($_SESSION['user']); $this->out(['ok'=>false,'error'=>'account_unavailable','message'=>'La cuenta no está habilitada.'],403); }
        $legal=LegalDocuments::all();
        if(($u['terms_version']??'')!==$legal['terms']['version'] || ($u['privacy_version']??'')!==$legal['privacy']['version'])
            $this->out(['ok'=>false,'error'=>'legal_acceptance_required','message'=>'Debes aceptar los documentos legales vigentes desde la versión web.','terms_url'=>'/legal/terms','privacy_url'=>'/legal/privacy'],428);
        if(!Access::allowed($u,parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH))) $this->out(['ok'=>false,'message'=>'Función desactivada para tu cuenta.'],403);
        if($write){$sent=$_SERVER['HTTP_X_CSRF_TOKEN']??''; if(!is_string($sent)||!isset($_SESSION['_csrf'])||!hash_equals($_SESSION['_csrf'],$sent))$this->out(['ok'=>false,'error'=>'csrf','message'=>'Sesión de seguridad vencida. Recarga la aplicación.'],419);}
        return $u;
    }
    public function login(): void {
        $d=$this->body(); $email=mb_strtolower(trim((string)($d['email']??''))); $password=(string)($d['password']??'');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$password==='')$this->out(['ok'=>false,'error'=>'invalid_input','message'=>'Introduce correo y contraseña.'],422);
        if(!AccountSecurity::allow(Database::connection(),$email))$this->out(['ok'=>false,'error'=>'rate_limit','message'=>'Demasiados intentos. Vuelve a intentarlo en 15 minutos.'],429);
        $q=Database::connection()->prepare('SELECT session_version,id,email,password_hash,full_name,role,status,email_verified_at,terms_version,privacy_version FROM users WHERE email=? LIMIT 1');$q->execute([$email]);$u=$q->fetch();
        if(!$u||!password_verify($password,$u['password_hash'])){usleep(250000);$this->out(['ok'=>false,'error'=>'invalid_credentials','message'=>'Correo o contraseña incorrectos.'],401);}
        if($u['status']!=='active'||empty($u['email_verified_at']))$this->out(['ok'=>false,'error'=>'account_unavailable','message'=>'La cuenta no está activa o no ha verificado su correo.'],403);
        $legal=LegalDocuments::all(); if(($u['terms_version']??'')!==$legal['terms']['version']||($u['privacy_version']??'')!==$legal['privacy']['version']) $this->out(['ok'=>false,'error'=>'legal_acceptance_required','message'=>'Antes de usar la app, inicia sesión en la web y acepta los documentos legales vigentes.'],428);
        AccountSecurity::signedIn(Database::connection(),$email,(int)$u['session_version']); $_SESSION['user']=['id'=>(int)$u['id'],'email'=>$u['email'],'full_name'=>$u['full_name'],'role'=>$u['role']];
        $pdo=Database::connection();$pdo->prepare('UPDATE users SET last_login_at=UTC_TIMESTAMP() WHERE id=?')->execute([$u['id']]);
        $this->out(['ok'=>true,'csrf'=>Security::csrfToken(),'user'=>$this->userData((int)$u['id'])]);
    }
    public function logout(): void { $this->auth(true); $_SESSION=[]; if(ini_get('session.use_cookies')){$params=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);} session_destroy(); $this->out(['ok'=>true]); }
    public function me(): void { $u=$this->auth(); $this->out(['ok'=>true,'csrf'=>Security::csrfToken(),'user'=>$this->userData((int)$u['id'])]); }
    private function userData(int $id): array {
        $pdo=Database::connection();$q=$pdo->prepare('SELECT u.session_version,u.id,u.email,u.full_name,u.role,u.max_static_qr,u.max_dynamic_qr,u.max_links,u.max_pages,u.monthly_scans,u.analytics_level,u.history_days,u.can_design,u.can_batches,u.can_analytics,u.can_export,u.link_stats,u.link_expiry,u.qr_from_link FROM users u WHERE u.id=?');$q->execute([$id]);$u=$q->fetch();
        $usage = AccountUsage::current($pdo,$u);
        $links = LinkAccess::forUser($pdo,$u);
        $admin = $u['role'] === 'admin';
        return [
            'id'=>(int)$u['id'],'email'=>$u['email'],'full_name'=>$u['full_name'],'role'=>$u['role'],
            'can_analytics'=>$admin||$u['can_analytics'], 'workspace_access'=>LinkAccess::workspaceAccess($pdo,$id,$links,$usage['max_pages']),
            'limits'=>[
                'name'=>$admin?'Administrador':'Usuario','max_static'=>$admin ? null : $u['max_static_qr'],
                'max_dynamic'=>$admin ? null : $u['max_dynamic_qr'],'monthly_scans'=>$admin ? null : $u['monthly_scans'],
                'analytics_level'=>$u['analytics_level'],'history_days'=>(int)$u['history_days'],
                'max_links'=>$links['max_links'] === null ? null : (int)$links['max_links'],
                'max_pages'=>$usage['max_pages'],
            ],
            'usage'=>[
                'static'=>$usage['static'],'dynamic'=>$usage['dynamic'],'scans_month'=>$usage['scans'],
                'links'=>$usage['links'],'pages'=>$usage['pages'],
            ],
        ];
    }
    public function profileUpdate(): void {
        $u=$this->auth(true); $d=$this->body(); $pdo=Database::connection();
        $name=trim((string)($d['full_name']??'')); $email=mb_strtolower(trim((string)($d['email']??'')));
        $current=(string)($d['current_password']??''); $new=(string)($d['new_password']??''); $confirm=(string)($d['password_confirmation']??'');
        if($name===''||mb_strlen($name)>120||!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>190)$this->out(['ok'=>false,'message'=>'Comprueba el nombre y el correo electrónico.'],422);
        $q=$pdo->prepare('SELECT password_hash,email,full_name FROM users WHERE id=?');$q->execute([$u['id']]);$old=$q->fetch();
        if(!$old||!password_verify($current,$old['password_hash']))$this->out(['ok'=>false,'message'=>'La contraseña actual no es correcta.'],422);
        $emailChanged=!hash_equals(mb_strtolower($old['email']),$email);
        if($emailChanged){$q=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');$q->execute([$email,$u['id']]);if($q->fetch())$this->out(['ok'=>false,'message'=>'Ese correo ya está asociado a otra cuenta.'],409);}
        if($new!==''&&(strlen($new)<12||$new!==$confirm))$this->out(['ok'=>false,'message'=>'La nueva contraseña debe tener al menos 12 caracteres y ambas contraseñas deben coincidir.'],422);
        $token=null;
        try{
            $pdo->beginTransaction();
            AccountSecurity::lockProfile($pdo,(int)$u['id'],$old);
            if($emailChanged || $new!=='') AccountSecurity::revoke($pdo,(int)$u['id']);
            if($new!=='')$pdo->prepare('UPDATE users SET full_name=?,email=?,password_hash=? WHERE id=?')->execute([$name,$email,password_hash($new,PASSWORD_DEFAULT),$u['id']]);
            else $pdo->prepare('UPDATE users SET full_name=?,email=? WHERE id=?')->execute([$name,$email,$u['id']]);
            $pdo->prepare('INSERT INTO user_profiles(user_id,display_name) VALUES(?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)')->execute([$u['id'],$name]);
            if($emailChanged){$token=bin2hex(random_bytes(32));$pdo->prepare('UPDATE users SET email_verified_at=NULL WHERE id=?')->execute([$u['id']]);$pdo->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$u['id']]);$pdo->prepare('INSERT INTO email_verification_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))')->execute([$u['id'],hash('sha256',$token)]);}
            $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')->execute([$u['id'],'account.profile_updated','user',$u['id'],json_encode(['name_changed'=>$name!==$old['full_name'],'email_changed'=>$emailChanged,'password_changed'=>$new!==''])]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[NETWORLD QR API profile] '.$e->getMessage());$this->out(['ok'=>false,'message'=>'No se pudieron guardar los cambios.'],500);}
        if($emailChanged){$app=require dirname(__DIR__,2).'/config/app.php';$url=$app['url'].'/verify-email?token='.urlencode((string)$token);$body='<p>Hola '.Security::e($name).',</p><p>Confirma tu nueva dirección de correo para continuar utilizando NETWORLD QR.</p><p><a href="'.Security::e($url).'">Verificar correo</a></p><p>El enlace vence en 24 horas.</p>';$sent=Mailer::send($email,'Confirma tu nuevo correo · NETWORLD QR',$body);$_SESSION=[];if(ini_get('session.use_cookies')){$params=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);}session_destroy();$this->out(['ok'=>true,'reauth_required'=>true,'message'=>$sent?'Cambios guardados. Verifica el nuevo correo desde el enlace que te enviamos y vuelve a iniciar sesión.':'Cambios guardados, pero no pudimos enviar el enlace. Contacta con el administrador para verificar el correo.']);}
        if($new!==''){ $_SESSION['auth_version']++; session_regenerate_id(true); }
        $this->out(['ok'=>true,'csrf'=>Security::csrfToken(),'user'=>$this->userData((int)$u['id']),'message'=>'Perfil actualizado correctamente.']);
    }
    public function dashboard(): void {
        $u=$this->auth();$id=(int)$u['id'];$pdo=Database::connection();
        $q=$pdo->prepare("SELECT COUNT(*) total,SUM(status='active') active,SUM(mode='dynamic') dynamic_count,SUM(mode='static') static_count FROM qr_codes WHERE user_id=? AND deleted_at IS NULL AND status<>'archived'");$q->execute([$id]);$qr=$q->fetch()?:[];
        $account = $this->userData($id);
        $features = LinkAccess::forUser($pdo,$u);
        $links = AccountUsage::linkActivity($pdo,$id,(bool)$features['link_stats']);
        $this->out(['ok'=>true,'summary'=>[
            'qr_total'=>(int)($qr['total']??0),'qr_active'=>(int)($qr['active']??0),
            'qr_dynamic'=>(int)($qr['dynamic_count']??0),'qr_static'=>(int)($qr['static_count']??0),
            'scans_month'=>$account['usage']['scans_month'],'link_activity'=>$links,
        ],'user'=>$account]);
    }
    public function qrList(): void {
        $u=$this->auth();$q=Database::connection()->prepare('SELECT q.public_id,q.name,q.type,q.mode,q.status,q.destination_url,q.created_at,c.name campaign_name FROM qr_codes q LEFT JOIN qr_campaigns c ON c.id=q.campaign_id WHERE q.user_id=? AND q.deleted_at IS NULL ORDER BY q.id DESC LIMIT 500');$q->execute([$u['id']]);$this->out(['ok'=>true,'items'=>$q->fetchAll()]);
    }
    public function qrContent(string $public): void
    {
        $user=$this->auth();
        $query=Database::connection()->prepare("SELECT user_id,public_id,type,payload_json FROM qr_codes
            WHERE user_id=? AND public_id=? AND mode='static' AND deleted_at IS NULL");
        $query->execute([$user['id'],$public]);
        $row=$query->fetch();
        if(!$row) $this->out(['ok'=>false,'message'=>'QR no disponible.'],404);
        $this->out(['ok'=>true,'content'=>WifiPayload::read($row)['content']??'']);
    }

    public function qrCreate(): void {
        $u=$this->auth(true);$d=$this->body();$name=mb_substr(trim((string)($d['name']??'')),0,120);$type=(string)($d['type']??'url');$mode=(string)($d['mode']??'dynamic');
        if($name===''||!in_array($type,['url','text','wifi','whatsapp','email','phone','sms','vcard'],true)||!in_array($mode,['static','dynamic'],true))$this->out(['ok'=>false,'message'=>'Datos de creación no válidos.'],422);
        if($mode==='dynamic'&&$type!=='url')$this->out(['ok'=>false,'message'=>'Los QR dinámicos están disponibles para direcciones web.'],422);
        $content=trim((string)($d['content']??''));$destination=null;$payload=[];$encoded='';
        if($type==='url') {if(!filter_var($content,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($content,PHP_URL_SCHEME)),['http','https'],true)||strlen($content)>3000)$this->out(['ok'=>false,'message'=>'URL no válida.'],422);if($mode==='dynamic')$destination=$content;else{$payload=['content'=>$content];$encoded=$content;}}
        elseif($type==='text'){if($content===''||strlen($content)>2500)$this->out(['ok'=>false,'message'=>'Texto no válido.'],422);$payload=['content'=>$content];$encoded=$content;}
        elseif($type==='whatsapp'){ $digits=preg_replace('/\D/','',(string)($d['phone']??''));$msg=trim((string)($d['message']??''));if(strlen($digits)<8||strlen($digits)>15||strlen($msg)>500)$this->out(['ok'=>false,'message'=>'Número o mensaje de WhatsApp no válido.'],422);$encoded='https://wa.me/'.$digits.($msg!==''?'?text='.rawurlencode($msg):'');$payload=['phone'=>$digits,'message'=>$msg]; }
        elseif($type==='wifi'){ $ssid=trim((string)($d['ssid']??''));$pass=(string)($d['wifi_password']??'');$security=(string)($d['wifi_security']??'WPA');if($ssid===''||strlen($ssid)>100||strlen($pass)>100||!in_array($security,['WPA','WEP','nopass'],true)||($security!=='nopass'&&$pass===''))$this->out(['ok'=>false,'message'=>'Datos Wi-Fi no válidos.'],422);$esc=static fn($x)=>str_replace(['\\',';',',',':','"'],['\\\\','\\;','\\,','\\:', '\\"'],$x);$encoded='WIFI:T:'.$security.';S:'.$esc($ssid).';'.($security==='nopass'?'':'P:'.$esc($pass).';').'H:false;;';$payload=['ssid'=>$ssid,'password'=>$pass,'security'=>$security,'hidden'=>false]; }
        elseif($type==='email'){ $to=trim((string)($d['email_to']??''));$subject=trim((string)($d['email_subject']??''));$message=(string)($d['email_body']??'');if(!filter_var($to,FILTER_VALIDATE_EMAIL)||strlen($subject)>200||strlen($message)>1000)$this->out(['ok'=>false,'message'=>'Datos de correo no válidos.'],422);$payload=['to'=>$to,'subject'=>$subject,'body'=>$message];$encoded='mailto:'.$to.(($subject!==''||$message!=='')?'?'.http_build_query(array_filter(['subject'=>$subject,'body'=>$message],fn($x)=>$x!=='')): ''); }
        elseif($type==='phone'){ $phone=trim((string)($d['phone']??''));if(!preg_match('/^\\+?[0-9 ()-]{5,25}$/',$phone))$this->out(['ok'=>false,'message'=>'Teléfono no válido.'],422);$payload=['phone'=>$phone];$encoded='tel:'.preg_replace('/[^+0-9]/','',$phone); }
        elseif($type==='sms'){ $phone=trim((string)($d['phone']??''));$msg=trim((string)($d['message']??''));if(!preg_match('/^\\+?[0-9 ()-]{5,25}$/',$phone)||strlen($msg)>500)$this->out(['ok'=>false,'message'=>'Datos SMS no válidos.'],422);$payload=['phone'=>$phone,'message'=>$msg];$encoded='SMSTO:'.preg_replace('/[^+0-9]/','',$phone).':'.$msg; }
        else { $first=trim((string)($d['first_name']??''));$last=trim((string)($d['last_name']??''));$phone=trim((string)($d['phone']??''));$email=trim((string)($d['email_to']??''));$org=trim((string)($d['organization']??''));if($first===''&&$last===''&&$phone===''&&$email==='')$this->out(['ok'=>false,'message'=>'Añade al menos un dato de contacto.'],422);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$this->out(['ok'=>false,'message'=>'Correo de contacto no válido.'],422);$clean=static fn($x)=>str_replace(["\\",";",",","\n","\r"],["\\\\","\\;","\\,","\\n",''],$x);$payload=['first_name'=>$first,'last_name'=>$last,'phone'=>$phone,'email'=>$email,'organization'=>$org];$encoded="BEGIN:VCARD\nVERSION:3.0\nN:".$clean($last).';'.$clean($first)."\nFN:".$clean(trim($first.' '.$last))."\n".($phone!==''?'TEL;TYPE=CELL:'.$clean($phone)."\n":'').($email!==''?'EMAIL:'.$clean($email)."\n":'').($org!==''?'ORG:'.$clean($org)."\n":'')."END:VCARD"; }
        if($mode==='static'&&strlen($encoded)>2900)$this->out(['ok'=>false,'message'=>'El contenido supera el tamaño permitido.'],422);
        $pdo=Database::connection();
        $campaignId=null;if(!empty($d['campaign_id'])){$check=$pdo->prepare('SELECT id FROM qr_campaigns WHERE id=? AND user_id=?');$check->execute([(int)$d['campaign_id'],$u['id']]);$campaignId=(int)$check->fetchColumn();if(!$campaignId)$this->out(['ok'=>false,'message'=>'Campaña no válida.'],422);}
        $design=['foreground'=>'#111827','background'=>'#ffffff','module_style'=>'square','eye_style'=>'square'];
        try{
            $pdo->beginTransaction();
            QrRecords::lockOwner($pdo,(int)$u['id']);
            $limits=QrRecords::limits($pdo,$u);
            if($limits[$mode]>=$limits['max_'.$mode])throw new \DomainException('Has alcanzado el límite de QR de tu cuenta.');
            $json=$mode==='dynamic'?null:json_encode(['content'=>$encoded,'data'=>$payload],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $created=QrRecords::insert($pdo,(int)$u['id'],$campaignId,$name,$type,$mode,$destination,$json,$design);
            $pdo->commit();
        }catch(\DomainException $error){
            if($pdo->inTransaction())$pdo->rollBack();
            $this->out(['ok'=>false,'message'=>$error->getMessage()],409);
        }catch(\Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('[NETWORLD QR API qrCreate] '.$error->getMessage());
            $this->out(['ok'=>false,'message'=>'No se pudo crear el QR.'],500);
        }
        $public=$created['public_id'];
        $this->out(['ok'=>true,'public_id'=>$public,'message'=>'Código QR creado.'],201);
    }
    public function qrDestination(string $public): void {
        $u=$this->auth(true);$d=$this->body();$url=trim((string)($d['destination_url']??''));if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true))$this->out(['ok'=>false,'message'=>'URL de destino no válida.'],422);
        $pdo=Database::connection();$pdo->beginTransaction();$q=$pdo->prepare("SELECT id FROM qr_codes WHERE public_id=? AND user_id=? AND mode='dynamic' AND deleted_at IS NULL FOR UPDATE");$q->execute([$public,$u['id']]);$id=$q->fetchColumn();if(!$id){$pdo->rollBack();$this->out(['ok'=>false,'message'=>'QR dinámico no encontrado.'],404);}$pdo->prepare('UPDATE qr_codes SET destination_url=? WHERE id=?')->execute([$url,$id]);$pdo->prepare('INSERT INTO qr_destinations(qr_id,destination_url) VALUES(?,?)')->execute([$id,$url]);$pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$u['id'],'qr.destination_updated','qr',$id,json_encode(['host'=>parse_url($url,PHP_URL_HOST)])]);$pdo->commit();$this->out(['ok'=>true]);
    }
    public function qrToggle(string $public): void {
        $u=$this->auth(true);$pdo=Database::connection();$q=$pdo->prepare("SELECT id,status FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL AND status IN ('active','paused')");$q->execute([$public,$u['id']]);$qr=$q->fetch();if(!$qr)$this->out(['ok'=>false,'message'=>'QR no encontrado.'],404);$next=$qr['status']==='active'?'paused':'active';$pdo->prepare('UPDATE qr_codes SET status=? WHERE id=?')->execute([$next,$qr['id']]);$pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$u['id'],'qr.status_changed','qr',(int)$qr['id'],json_encode(['status'=>$next,'source'=>'pwa'])]);$this->out(['ok'=>true,'status'=>$next]);
    }
    public function qrDelete(string $public): void {
        $u=$this->auth(true);$pdo=Database::connection();$q=$pdo->prepare('SELECT id FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL');$q->execute([$public,$u['id']]);$id=$q->fetchColumn();if(!$id)$this->out(['ok'=>false,'message'=>'QR no encontrado.'],404);$pdo->prepare('UPDATE qr_codes SET deleted_at=UTC_TIMESTAMP(),deleted_by=? WHERE id=?')->execute([$u['id'],$id]);$pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$u['id'],'qr.deleted','qr',(int)$id,json_encode(['source'=>'pwa'])]);$this->out(['ok'=>true]);
    }
    public function campaigns(): void { $u=$this->auth();$q=Database::connection()->prepare('SELECT id,name,description,created_at FROM qr_campaigns WHERE user_id=? ORDER BY id DESC');$q->execute([$u['id']]);$this->out(['ok'=>true,'items'=>$q->fetchAll()]); }
    public function campaignCreate(): void {
        $u=$this->auth(true);$d=$this->body();$name=mb_substr(trim((string)($d['name']??'')),0,120);$description=mb_substr(trim((string)($d['description']??'')),0,500);
        if($name==='')$this->out(['ok'=>false,'message'=>'El nombre de la campaña es obligatorio.'],422);
        $q=Database::connection()->prepare('INSERT INTO qr_campaigns(user_id,name,description) VALUES(?,?,?)');$q->execute([$u['id'],$name,$description]);$this->out(['ok'=>true,'id'=>(int)Database::connection()->lastInsertId()],201);
    }
    public function campaignDelete(): void {
        $u=$this->auth(true);$d=$this->body();$id=(int)($d['id']??0);if($id<1)$this->out(['ok'=>false,'message'=>'Campaña no válida.'],422);
        $pdo=Database::connection();$q=$pdo->prepare('DELETE FROM qr_campaigns WHERE id=? AND user_id=?');$q->execute([$id,$u['id']]);if(!$q->rowCount())$this->out(['ok'=>false,'message'=>'Campaña no encontrada.'],404);$this->out(['ok'=>true]);
    }
    public function analytics(): void {
        $u=$this->auth();$id=(int)$u['id'];$pdo=Database::connection();$days=min(max((int)($_GET['days']??30),7),(int)$u['history_days']);$from=gmdate('Y-m-d 00:00:00',time()-(($days-1)*86400));$to=gmdate('Y-m-d 23:59:59');
        $q=$pdo->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at BETWEEN ? AND ?");$q->execute([$id,$from,$to]);$scans=(int)$q->fetchColumn();$q=$pdo->prepare("SELECT COALESCE(SUM(d.visitors_approx),0) FROM daily_statistics d JOIN qr_codes q ON q.id=d.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND d.stat_date BETWEEN DATE(?) AND DATE(?)");$q->execute([$id,$from,$to]);$visitors=(int)$q->fetchColumn();$q=$pdo->prepare("SELECT DATE(s.scanned_at) day,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at BETWEEN ? AND ? GROUP BY DATE(s.scanned_at) ORDER BY day");$q->execute([$id,$from,$to]);$daily=$q->fetchAll();$q=$pdo->prepare("SELECT s.device_type label,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at BETWEEN ? AND ? GROUP BY s.device_type ORDER BY total DESC");$q->execute([$id,$from,$to]);$devices=$q->fetchAll();$q=$pdo->prepare("SELECT q.public_id,q.name,COUNT(s.id) scans FROM qr_codes q LEFT JOIN qr_scans s ON s.qr_id=q.id AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' WHERE q.user_id=? AND q.deleted_at IS NULL AND q.mode='dynamic' GROUP BY q.id ORDER BY scans DESC LIMIT 10");$q->execute([$from,$to,$id]);$top=$q->fetchAll();
        $advanced=$u['analytics_level']==='advanced'||$u['role']==='admin';$extra=['comparison'=>null,'campaigns'=>[],'hourly'=>[]];if($advanced){$prevTo=gmdate('Y-m-d 23:59:59',time()-($days*86400));$prevFrom=gmdate('Y-m-d 00:00:00',time()-(($days*2-1)*86400));$q=$pdo->prepare("SELECT COUNT(*) FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at BETWEEN ? AND ?");$q->execute([$id,$prevFrom,$prevTo]);$previous=(int)$q->fetchColumn();$extra['comparison']=['previous'=>$previous,'change'=>$previous>0?round((($scans-$previous)/$previous)*100,1):null];$q=$pdo->prepare("SELECT COALESCE(c.name,'Sin campaña') label,COUNT(s.id) total FROM qr_codes q LEFT JOIN qr_campaigns c ON c.id=q.campaign_id LEFT JOIN qr_scans s ON s.qr_id=q.id AND s.scanned_at BETWEEN ? AND ? AND s.device_type<>'bot' WHERE q.user_id=? AND q.deleted_at IS NULL GROUP BY c.id,c.name ORDER BY total DESC LIMIT 15");$q->execute([$from,$to,$id]);$extra['campaigns']=$q->fetchAll();$q=$pdo->prepare("SELECT HOUR(s.scanned_at) hour,COUNT(*) total FROM qr_scans s JOIN qr_codes q ON q.id=s.qr_id WHERE q.user_id=? AND q.deleted_at IS NULL AND s.device_type<>'bot' AND s.scanned_at BETWEEN ? AND ? GROUP BY HOUR(s.scanned_at) ORDER BY hour");$q->execute([$id,$from,$to]);$extra['hourly']=$q->fetchAll();}$this->out(array_merge(['ok'=>true,'days'=>$days,'scans'=>$scans,'visitors_approx'=>$visitors,'daily'=>$daily,'devices'=>$devices,'top_qr'=>$top,'advanced'=>$advanced],$extra));
    }
}
