<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Services\WifiPayload;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\LinkAccess;
use App\Services\InlineLogo;
use App\Services\ShortLinks;
use App\Services\QrRecords;

final class QrController extends Controller
{
    public function index(): void
    {
        $user=$this->requireAuth();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT q.id,q.public_id,q.name,q.type,q.mode,q.status,q.destination_url,q.created_at,c.name campaign_name FROM qr_codes q LEFT JOIN qr_campaigns c ON c.id=q.campaign_id WHERE q.user_id=? AND q.deleted_at IS NULL ORDER BY q.id DESC');$q->execute([$user['id']]);
        $this->render('qr/index',['title'=>'Mis códigos QR','codes'=>$q->fetchAll()]);
    }
    public function createForm(): void
    {
        $user=$this->requireAuth();$pdo=Database::connection();$limits=QrRecords::limits($pdo,$user);$app=require dirname(__DIR__,2).'/config/app.php';
        $c=$pdo->prepare('SELECT id,name FROM qr_campaigns WHERE user_id=? ORDER BY name');$c->execute([$user['id']]);$campaigns=$c->fetchAll();
        $sourceLink=$this->sourceLink($pdo,$user,(string)($_GET['enlace']??''),$app['url']);
        $this->render('qr/create',['title'=>'Crear código QR','limits'=>$limits,'campaigns'=>$campaigns,'appUrl'=>$app['url'],'sourceLink'=>$sourceLink,'advancedDesign'=>$this->advancedDesignEnabled($pdo,$user)]);
    }
    public function create(): void
    {
        Security::verifyCsrf(); $user=$this->requireAuth(); $pdo=Database::connection();
        $app=require dirname(__DIR__,2).'/config/app.php';
        $sourceLink=$this->sourceLink($pdo,$user,$this->post('source_link'),$app['url']);
        $createPath=$sourceLink ? '/qr/create?enlace='.$sourceLink['code'] : '/qr/create';
        $name=mb_substr(trim($this->post('name')),0,120); $type=$this->post('type'); $mode=$this->post('mode');
        if ($sourceLink) { $type='url'; $mode='static'; }
        $allowed=['url','text','wifi','vcard','email','phone','sms','whatsapp'];
        if($name===''||!in_array($type,$allowed,true)||!in_array($mode,['static','dynamic'],true)){$this->flash('danger','Revisa el nombre, el tipo y el modo del código.');$this->redirect($createPath);}
        if($mode==='dynamic'&&$type!=='url'){$this->flash('danger','Los códigos dinámicos solo están disponibles para direcciones web.');$this->redirect($createPath);}
        $v=static fn(string $key): string => trim((string)($_POST[$key]??''));
        $payload=[]; $encoded=''; $destination=null;
        switch($type){
            case 'url':
                $url=$sourceLink['url']??$v('url'); if(strlen($url)>3000||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)){$this->flash('danger','Introduce una dirección web válida que comience por http:// o https://.');$this->redirect($createPath);}
                if($mode==='dynamic'){$destination=$url;$encoded='';}else{$payload=['content'=>$url];$encoded=$url;} break;
            case 'text':
                $text=$v('text'); if($text===''||strlen($text)>2500){$this->flash('danger','El texto debe contener entre 1 y 2500 caracteres.');$this->redirect($createPath);}$payload=['content'=>$text];$encoded=$text;break;
            case 'wifi':
                $ssid=$v('ssid');$password=(string)($_POST['wifi_password']??'');$security=$v('wifi_security')?:'WPA';$hidden=isset($_POST['wifi_hidden'])?'true':'false';
                if($ssid===''||strlen($ssid)>100||strlen($password)>100||!in_array($security,['WPA','WEP','nopass'],true)||($security!=='nopass'&&$password==='')){$this->flash('danger','Completa el nombre de red y la seguridad Wi-Fi correctamente.');$this->redirect($createPath);}
                $payload=['ssid'=>$ssid,'password'=>$password,'security'=>$security,'hidden'=>$hidden==='true'];$esc=static fn($x)=>str_replace(['\\',';',',',':','"'],['\\\\','\\;','\\,','\\:', '\\"'],$x);$encoded='WIFI:T:'.$security.';S:'.$esc($ssid).';'.($security==='nopass'?'':'P:'.$esc($password).';').'H:'.$hidden.';;';break;
            case 'vcard':
                $first=$v('first_name');$last=$v('last_name');$phone=$v('contact_phone');$email=$v('contact_email');$org=$v('organization');
                if($first===''&&$last===''&&$phone===''&&$email===''){$this->flash('danger','Añade al menos un nombre, teléfono o correo al contacto.');$this->redirect($createPath);}
                if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){$this->flash('danger','El correo del contacto no es válido.');$this->redirect($createPath);}
                $payload=['first_name'=>$first,'last_name'=>$last,'phone'=>$phone,'email'=>$email,'organization'=>$org];$clean=static fn($x)=>str_replace(["\\",";",",","\n","\r"],["\\\\","\\;","\\,","\\n",''],$x);$encoded="BEGIN:VCARD\nVERSION:3.0\nN:".$clean($last).';'.$clean($first)."\nFN:".$clean(trim($first.' '.$last))."\n".($phone!==''?'TEL;TYPE=CELL:'.$clean($phone)."\n":'').($email!==''?'EMAIL:'.$clean($email)."\n":'').($org!==''?'ORG:'.$clean($org)."\n":'')."END:VCARD";break;
            case 'email':
                $address=$v('email_to');$subject=$v('email_subject');$body=$v('email_body');if(!filter_var($address,FILTER_VALIDATE_EMAIL)){$this->flash('danger','Introduce un correo electrónico válido.');$this->redirect($createPath);}$payload=['to'=>$address,'subject'=>$subject,'body'=>$body];$encoded='mailto:'.$address.($subject!==''||$body!==''?'?'.http_build_query(array_filter(['subject'=>$subject,'body'=>$body],fn($x)=>$x!=='')):'');break;
            case 'phone':
                $phone=$v('phone_number');if(!preg_match('/^\+?[0-9 ()-]{5,25}$/',$phone)){$this->flash('danger','Introduce un número de teléfono válido.');$this->redirect($createPath);}$payload=['phone'=>$phone];$encoded='tel:'.preg_replace('/[^+0-9]/','',$phone);break;
            case 'sms':
                $phone=$v('sms_number');$message=$v('sms_message');if(!preg_match('/^\+?[0-9 ()-]{5,25}$/',$phone)||strlen($message)>500){$this->flash('danger','Revisa el número y el mensaje SMS.');$this->redirect($createPath);}$payload=['phone'=>$phone,'message'=>$message];$encoded='SMSTO:'.preg_replace('/[^+0-9]/','',$phone).':'.$message;break;
            case 'whatsapp':
                $phone=$v('wa_number');$message=$v('wa_message');$digits=preg_replace('/\D/','',$phone);if(strlen($digits)<8||strlen($digits)>15||strlen($message)>500){$this->flash('danger','Introduce el teléfono con código de país y un mensaje válido.');$this->redirect($createPath);}$payload=['phone'=>$digits,'message'=>$message];$encoded='https://wa.me/'.$digits.($message!==''?'?text='.rawurlencode($message):'');break;
        }
        if(strlen($encoded)>2900){$this->flash('danger','El contenido generado es demasiado largo para un QR.');$this->redirect($createPath);}
        $campaignId=(int)($_POST['campaign_id']??0);if($campaignId>0){$check=$pdo->prepare('SELECT id FROM qr_campaigns WHERE id=? AND user_id=?');$check->execute([$campaignId,$user['id']]);if(!$check->fetchColumn()){$this->flash('danger','La campaña seleccionada no es válida.');$this->redirect($createPath);}}else{$campaignId=null;}
        $advancedDesign=$this->advancedDesignEnabled($pdo,$user);$template=$v('template');$presets=['classic'=>['foreground'=>'#111827','background'=>'#ffffff','gradient_end'=>'#111827'],'corporate'=>['foreground'=>'#12305a','background'=>'#ffffff','gradient_end'=>'#2563eb'],'ocean'=>['foreground'=>'#075985','background'=>'#f0f9ff','gradient_end'=>'#06b6d4'],'violet'=>['foreground'=>'#5b21b6','background'=>'#faf5ff','gradient_end'=>'#a855f7'],'emerald'=>['foreground'=>'#065f46','background'=>'#ecfdf5','gradient_end'=>'#10b981'],'sunset'=>['foreground'=>'#9a3412','background'=>'#fff7ed','gradient_end'=>'#f97316'],'rose'=>['foreground'=>'#9f1239','background'=>'#fff1f2','gradient_end'=>'#fb7185'],'midnight'=>['foreground'=>'#dbeafe','background'=>'#111827','gradient_end'=>'#60a5fa']];if(!isset($presets[$template]))$template='classic';$preset=$presets[$template];$design=['template'=>$template,'foreground'=>$v('foreground')?:$preset['foreground'],'background'=>$v('background')?:$preset['background'],'gradient_enabled'=>$advancedDesign&&isset($_POST['gradient_enabled']),'gradient_end'=>$v('gradient_end')?:$preset['gradient_end'],'gradient_angle'=>max(0,min(360,(int)($_POST['gradient_angle']??45))),'module_style'=>'square','eye_style'=>'square','eye_color'=>$v('eye_color')?:($v('foreground')?:$preset['foreground']),'logo_shape'=>'rounded','logo_scale'=>max(12,min(18,(int)($_POST['logo_scale']??18))),'logo_bg'=>$v('logo_bg')?:'#ffffff','logo_padding'=>max(0,min(10,(int)($_POST['logo_padding']??4))),'frame_style'=>'none','frame_text'=>mb_substr(trim((string)($_POST['frame_text']??'')),0,60)];if($advancedDesign){$design['module_style']=in_array($v('module_style'),['square','rounded','dots','diamond'],true)?$v('module_style'):'square';$design['eye_style']=in_array($v('eye_style'),['square','rounded'],true)?$v('eye_style'):'square';$design['logo_shape']=in_array($v('logo_shape'),['square','rounded','circle'],true)?$v('logo_shape'):'rounded';$design['frame_style']=in_array($v('frame_style'),['none','simple','rounded','bold'],true)?$v('frame_style'):'none';$logo=$this->readLogoUpload($createPath);if($logo!==null)$design['logo_data']=$logo;}foreach(['foreground','background','gradient_end','eye_color','logo_bg'] as $key){$color=$design[$key];if(!preg_match('/^#[0-9a-fA-F]{6}$/',$color)){$this->flash('danger','Los colores seleccionados no son válidos.');$this->redirect($createPath);}} $lum=static function(string $hex):float{$rgb=[hexdec(substr($hex,1,2))/255,hexdec(substr($hex,3,2))/255,hexdec(substr($hex,5,2))/255];$rgb=array_map(static fn($c)=>$c<=0.04045?$c/12.92:(($c+0.055)/1.055)**2.4,$rgb);return .2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];};$l1=$lum($design['foreground']);$l2=$lum($design['background']);$contrast=(max($l1,$l2)+.05)/(min($l1,$l2)+.05);if($contrast<4.5){$this->flash('danger','El contraste entre el QR y el fondo es demasiado bajo. Elige colores más diferenciados.');$this->redirect($createPath);}
        $pdo->beginTransaction();
        try {
            QrRecords::lockOwner($pdo,(int)$user['id']);
            $limits=QrRecords::limits($pdo,$user);
            if($limits[$mode]>=$limits['max_'.$mode]){
                throw new \DomainException($mode==='dynamic'?'Has alcanzado el límite de QR dinámicos de tu cuenta.':'Has alcanzado el límite de QR estáticos de tu cuenta.');
            }
            $json=$mode==='dynamic'?null:json_encode(['content'=>$encoded,'data'=>$payload],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $created=QrRecords::insert($pdo,(int)$user['id'],$campaignId,$name,$type,$mode,$destination,$json,$design);
            if ($sourceLink) ShortLinks::registerQrRoute($pdo, (int)$sourceLink['id']);
            ShortLinks::audit($pdo,(int)$user['id'],'qr.created','qr',$created['id'],['type'=>$type,'mode'=>$mode]);
            $pdo->commit();
        } catch (\DomainException $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            $this->flash('warning',$error->getMessage());
            $this->redirect($createPath);
        } catch (\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
        $publicId=$created['public_id'];
        $this->flash('success','Código QR creado correctamente.');$this->redirect('/qr/'.$publicId);
    }
    private function sourceLink(\PDO $db,array $user,string $code,string $appUrl): ?array
    {
        if ($code==='') return null;
        if (!LinkAccess::forUser($db,$user)['qr_from_link']) {
            http_response_code(403);
            exit('Crear un QR desde Enlaces requiere el permiso correspondiente en tu cuenta.');
        }
        $link=preg_match('~^'.ShortLinks::CODE.'$~D',$code) ? ShortLinks::owned($db,(int)$user['id'],$code,true) : null;
        if (!$link) {
            $this->flash('warning','El enlace no está disponible para generar un QR.');
            $this->redirect('/enlaces');
        }
        $link['url']=ShortLinks::url($link,$appUrl,qr: true);
        return $link;
    }

    public function show(string $publicId): void
    {
        $user=$this->requireAuth();$pdo=Database::connection();$q=$pdo->prepare('SELECT * FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$publicId,$user['id']]);$qr=$q->fetch();
        if(!$qr){http_response_code(404);exit('Código QR no encontrado.');}
        $app=require dirname(__DIR__,2).'/config/app.php';
        $stored=WifiPayload::read($qr); $content=$qr['mode']==='dynamic'?$app['url'].'/r/'.$qr['public_id']:($stored['content']??''); $design=json_decode((string)$qr['design_json'],true)?:['foreground'=>'#111827','background'=>'#ffffff'];
        $c=$pdo->prepare('SELECT id,name FROM qr_campaigns WHERE user_id=? ORDER BY name');$c->execute([$user['id']]);$campaigns=$c->fetchAll();$this->render('qr/show',['title'=>$qr['name'],'qr'=>$qr,'qrContent'=>$content,'design'=>$design,'campaigns'=>$campaigns,'advancedDesign'=>$this->advancedDesignEnabled($pdo,$user)]);
    }
    public function updateDesign(string $publicId): void
    {
        Security::verifyCsrf();$user=$this->requireAuth();$pdo=Database::connection();
        if(!$this->advancedDesignEnabled($pdo,$user)){$this->flash('warning','La personalización avanzada está desactivada en tu cuenta.');$this->redirect('/qr/'.$publicId);}
        $q=$pdo->prepare('SELECT id,design_json FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL LIMIT 1');$q->execute([$publicId,$user['id']]);$qr=$q->fetch();
        if(!$qr){$this->flash('danger','No se encontró el código QR.');$this->redirect('/qr');}
        $design=json_decode((string)$qr['design_json'],true)?:[];
        $allowedTemplates=['classic','corporate','ocean','violet','emerald','sunset','rose','midnight'];
        $template=(string)($_POST['template']??'classic');$design['template']=in_array($template,$allowedTemplates,true)?$template:'classic';
        $colorDefaults=['foreground'=>'#111827','background'=>'#ffffff','gradient_end'=>$design['foreground']??'#111827','eye_color'=>$design['foreground']??'#111827','logo_bg'=>'#ffffff'];
        $colorKeys=array_keys($colorDefaults);
        foreach($colorKeys as $key){$value=trim((string)($_POST[$key]??($design[$key]??$colorDefaults[$key])));if(!preg_match('/^#[0-9a-fA-F]{6}$/',$value)){$this->flash('danger','Uno de los colores seleccionados no es válido.');$this->redirect('/qr/'.$publicId);}$design[$key]=strtolower($value);}
        $lum=static function(string $hex):float{$rgb=[hexdec(substr($hex,1,2))/255,hexdec(substr($hex,3,2))/255,hexdec(substr($hex,5,2))/255];$rgb=array_map(static fn($c)=>$c<=0.04045?$c/12.92:(($c+0.055)/1.055)**2.4,$rgb);return .2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];};
        foreach(array_merge(['foreground','eye_color'],isset($_POST['gradient_enabled'])?['gradient_end']:[]) as $key){$a=$lum($design[$key]);$b=$lum($design['background']);if((max($a,$b)+.05)/(min($a,$b)+.05)<3.0){$this->flash('danger','El contraste del diseño es demasiado bajo. Oscurece los módulos o aclara el fondo.');$this->redirect('/qr/'.$publicId);}}
        $design['gradient_enabled']=isset($_POST['gradient_enabled']);
        $design['gradient_angle']=max(0,min(360,(int)($_POST['gradient_angle']??45)));
        $design['module_style']=in_array($_POST['module_style']??'square',['square','rounded','dots','diamond'],true)?$_POST['module_style']:'square';
        $design['eye_style']=in_array($_POST['eye_style']??'square',['square','rounded'],true)?$_POST['eye_style']:'square';
        $design['logo_shape']=in_array($_POST['logo_shape']??'rounded',['square','rounded','circle'],true)?$_POST['logo_shape']:'rounded';
        $design['logo_scale']=max(12,min(18,(int)($_POST['logo_scale']??18)));
        $design['logo_padding']=max(0,min(10,(int)($_POST['logo_padding']??4)));
        $design['frame_style']=in_array($_POST['frame_style']??'none',['none','simple','rounded','bold'],true)?$_POST['frame_style']:'none';
        $design['frame_text']=mb_substr(trim((string)($_POST['frame_text']??'')),0,60);
        if(isset($_POST['remove_logo']))unset($design['logo_data']);$logo=$this->readLogoUpload('/qr/'.$publicId);if($logo!==null)$design['logo_data']=$logo;
        $pdo->prepare('UPDATE qr_codes SET design_json=? WHERE id=?')->execute([json_encode($design,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$qr['id']]);
        $pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$user['id'],'qr.design_updated','qr',(int)$qr['id'],json_encode(['module_style'=>$design['module_style'],'eye_style'=>$design['eye_style'],'logo'=>isset($design['logo_data'])])]);
        $this->flash('success','Diseño QR actualizado correctamente.');$this->redirect('/qr/'.$publicId);
    }

    private function advancedDesignEnabled($pdo,array $user): bool
    {
        if(($user['role']??'')==='admin')return true;
        return (bool)$user['can_design'];
    }

    private function readLogoUpload(string $redirect): ?string
    {
        try {
            return InlineLogo::read($_FILES['logo'] ?? []);
        } catch (\DomainException $error) {
            $this->flash('danger', $error->getMessage());
            $this->redirect($redirect);
        }
    }

    public function updateCampaign(string $publicId): void
    {
        Security::verifyCsrf();$user=$this->requireAuth();$pdo=Database::connection();
        $q=$pdo->prepare('SELECT id FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL');$q->execute([$publicId,$user['id']]);$qrId=$q->fetchColumn();
        if(!$qrId){$this->flash('danger','No se encontró el código QR.');$this->redirect('/qr');}
        $campaignId=(int)($_POST['campaign_id']??0);if($campaignId>0){$c=$pdo->prepare('SELECT id FROM qr_campaigns WHERE id=? AND user_id=?');$c->execute([$campaignId,$user['id']]);if(!$c->fetchColumn()){$this->flash('danger','La campaña seleccionada no es válida.');$this->redirect('/qr/'.$publicId);}}else{$campaignId=null;}
        $pdo->prepare('UPDATE qr_codes SET campaign_id=? WHERE id=?')->execute([$campaignId,$qrId]);
        $pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$user['id'],'qr.campaign_updated','qr',(int)$qrId,json_encode(['campaign_id'=>$campaignId])]);
        $this->flash('success','Campaña del código QR actualizada.');$this->redirect('/qr/'.$publicId);
    }
    public function updateDestination(string $publicId): void
    {
        Security::verifyCsrf();$user=$this->requireAuth();$pdo=Database::connection();$q=$pdo->prepare("SELECT id FROM qr_codes WHERE public_id=? AND user_id=? AND mode='dynamic' AND deleted_at IS NULL");$q->execute([$publicId,$user['id']]);$id=$q->fetchColumn();
        $url=$this->post('destination_url');if(!$id){$this->flash('danger','No se encontró un QR dinámico.');$this->redirect('/qr');}
        if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)){$this->flash('danger','La URL de destino no es válida.');$this->redirect('/qr/'.$publicId);}
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE qr_codes SET destination_url=? WHERE id=?')->execute([$url,$id]);
            $pdo->prepare('INSERT INTO qr_destinations(qr_id,destination_url) VALUES(?,?)')->execute([$id,$url]);
            $pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$user['id'],'qr.destination_updated','qr',(int)$id,json_encode(['destination_host'=>parse_url($url,PHP_URL_HOST)])]);
            $pdo->commit();
        } catch (\Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); error_log('[NETWORLD QR] Destination update: '.$e->getMessage()); $this->flash('danger','No se pudo actualizar el destino.'); $this->redirect('/qr/'.$publicId); }
        $this->flash('success','Destino actualizado. El código QR impreso sigue siendo el mismo.');$this->redirect('/qr/'.$publicId);
    }
    public function toggle(string $publicId): void
    {
        Security::verifyCsrf();$user=$this->requireAuth();$pdo=Database::connection();
        $q=$pdo->prepare("SELECT id,status FROM qr_codes WHERE public_id=? AND user_id=? AND deleted_at IS NULL AND status IN ('active','paused') LIMIT 1");$q->execute([$publicId,$user['id']]);$qr=$q->fetch();
        if(!$qr){$this->flash('warning','No se encontró el código QR.');$this->redirect('/qr');}
        $next=$qr['status']==='active'?'paused':'active';$pdo->prepare('UPDATE qr_codes SET status=? WHERE id=?')->execute([$next,$qr['id']]);
        $pdo->prepare("INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)")->execute([$user['id'],'qr.status_changed','qr',(int)$qr['id'],json_encode(['status'=>$next])]);
        $this->flash('success','Estado del código actualizado.');$this->redirect('/qr/'.$publicId);
    }
    public function redirectDynamic(string $publicId): void
    {
        $pdo = Database::connection();
        $q = $pdo->prepare("SELECT id,destination_url,status,deleted_at FROM qr_codes WHERE public_id=? AND mode='dynamic' LIMIT 1");
        $q->execute([$publicId]);
        $qr = $q->fetch();

        if (!$qr || $qr['deleted_at'] !== null) {
            http_response_code(404);
            exit('Este código QR no existe o ya no está disponible.');
        }
        if ($qr['status'] !== 'active') {
            http_response_code(410);
            header('Cache-Control: no-store');
            exit('Este código QR está temporalmente pausado.');
        }

        $destination = (string)($qr['destination_url'] ?? '');
        $scheme = strtolower((string)parse_url($destination, PHP_URL_SCHEME));
        if (!filter_var($destination, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
            error_log('[NETWORLD QR] Invalid dynamic destination for QR '.$publicId);
            http_response_code(410);
            exit('El destino de este código QR no está disponible.');
        }

        try {
            (new \App\Services\ScanTracker())->record($pdo, $qr);
        } catch (\Throwable $e) {
            // Un fallo analítico nunca debe impedir que el visitante llegue al destino.
            error_log('[NETWORLD QR] Scan tracking: '.$e->getMessage());
        }

        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        header('Location: '.$destination, true, 302);
        exit;
    }
}
