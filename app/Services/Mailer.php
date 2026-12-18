<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;

final class Mailer
{
    private static function settings(): array
    {
        $app=require dirname(__DIR__,2).'/config/app.php';
        $defaults=['mail_transport'=>'php_mail','mail_smtp_host'=>'','mail_smtp_port'=>'587','mail_smtp_encryption'=>'tls','mail_smtp_username'=>'','mail_smtp_password'=>'','mail_from_address'=>$app['mail_from_address'],'mail_from_name'=>$app['mail_from_name'],'mail_reply_to'=>''];
        try{$rows=Database::connection()->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key LIKE 'mail_%'")->fetchAll();foreach($rows as $r)$defaults[$r['setting_key']]=$r['setting_value']??'';}catch(\Throwable $e){error_log('[NETWORLD QR mail settings] '.$e->getMessage());}
        return $defaults;
    }
    public static function publicSettings(): array
    {
        $s=self::settings();$s['has_smtp_password']=$s['mail_smtp_password']!=='';unset($s['mail_smtp_password']);return $s;
    }
    public static function encryptPassword(string $plain): string
    {
        if($plain==='')return '';$app=require dirname(__DIR__,2).'/config/app.php';$appKey=(string)($_ENV['APP_KEY']??'');if(strlen($appKey)<32||str_starts_with($appKey,'REPLACE_WITH_'))throw new \RuntimeException('Configura una APP_KEY segura de al menos 32 caracteres antes de guardar la contraseña SMTP.');$key=hash('sha256',$appKey,true);$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'NETWORLD-QR-SMTP');if($cipher===false)throw new \RuntimeException('No se pudo proteger la contraseña SMTP.');return 'enc:'.base64_encode($iv.$tag.$cipher);
    }
    private static function decryptPassword(string $value): string
    {
        if($value===''||!str_starts_with($value,'enc:'))return $value;$raw=base64_decode(substr($value,4),true);if($raw===false||strlen($raw)<29)return '';$app=require dirname(__DIR__,2).'/config/app.php';$appKey=(string)($_ENV['APP_KEY']??'');if(strlen($appKey)<32||str_starts_with($appKey,'REPLACE_WITH_'))return '';$key=hash('sha256',$appKey,true);$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'NETWORLD-QR-SMTP');return $plain===false?'':$plain;
    }
    public static function send(string $to,string $subject,string $html): bool
    {
        $s=self::settings();$from=$s['mail_from_address'];
        if(!filter_var($from,FILTER_VALIDATE_EMAIL))return false;
        $name='=?UTF-8?B?'.base64_encode($s['mail_from_name']?:'NETWORLD QR').'?=';
        if(($s['mail_transport']??'php_mail')==='smtp')return (new self())->smtpSend($s,$to,$subject,$html,$from,$name);
        $headers=['MIME-Version: 1.0','Content-type: text/html; charset=UTF-8','From: '.$name.' <'.$from.'>','X-Mailer: PHP/'.PHP_VERSION];if(!empty($s['mail_reply_to'])&&filter_var($s['mail_reply_to'],FILTER_VALIDATE_EMAIL))$headers[]='Reply-To: '.$s['mail_reply_to'];return @mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$html,implode("\r\n",$headers));
    }
    private function smtpSend(array $s,string $to,string $subject,string $html,string $from,string $name): bool
    {
        $host=trim((string)$s['mail_smtp_host']);$port=(int)$s['mail_smtp_port'];$mode=(string)$s['mail_smtp_encryption'];if($host===''||$port<1||$port>65535||!in_array($mode,['none','tls','ssl'],true))return false;
        $target=($mode==='ssl'?'ssl://':'').$host.':'.$port;$ctx=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host,'SNI_enabled'=>true]]);$errno=0;$err='';$fp=@stream_socket_client($target,$errno,$err,15,STREAM_CLIENT_CONNECT,$ctx);if(!$fp){error_log('[NETWORLD QR SMTP] Connect: '.$err);return false;}stream_set_timeout($fp,15);
        try{$this->smtpRead($fp,[220]);$this->smtpCommand($fp,'EHLO networldqr.local',[250]);if($mode==='tls'){$this->smtpCommand($fp,'STARTTLS',[220]);if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new \RuntimeException('No se pudo establecer TLS.');$this->smtpCommand($fp,'EHLO networldqr.local',[250]);}
            $user=(string)$s['mail_smtp_username'];$pass=self::decryptPassword((string)$s['mail_smtp_password']);if($user!==''){$this->smtpCommand($fp,'AUTH LOGIN',[334]);$this->smtpCommand($fp,base64_encode($user),[334]);$this->smtpCommand($fp,base64_encode($pass),[235]);}
            $this->smtpCommand($fp,'MAIL FROM:<'.$from.'>',[250]);$this->smtpCommand($fp,'RCPT TO:<'.$to.'>',[250,251]);$this->smtpCommand($fp,'DATA',[354]);$reply=filter_var($s['mail_reply_to']??'',FILTER_VALIDATE_EMAIL)?"Reply-To: ".$s['mail_reply_to']."\r\n":'';$message='From: '.$name.' <'.$from.">\r\nTo: <".$to.">\r\n".$reply.'Subject: =?UTF-8?B?'.base64_encode($subject)."?=\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\nDate: ".date(DATE_RFC2822)."\r\n\r\n".str_replace("\n.","\n..",str_replace(["\r\n","\r"],"\n",$html));fwrite($fp,str_replace("\n","\r\n",$message)."\r\n.\r\n");$this->smtpRead($fp,[250]);$this->smtpCommand($fp,'QUIT',[221]);return true;
        }catch(\Throwable $e){error_log('[NETWORLD QR SMTP] '.$e->getMessage());return false;}finally{if(is_resource($fp))fclose($fp);}
    }
    private function smtpCommand($fp,string $command,array $expected): string {fwrite($fp,$command."\r\n");return $this->smtpRead($fp,$expected);}
    private function smtpRead($fp,array $expected): string {$response='';do{$line=fgets($fp,515);if($line===false)throw new \RuntimeException('Respuesta SMTP incompleta.');$response.=$line;}while(isset($line[3])&&$line[3]==='-');$code=(int)substr($response,0,3);if(!in_array($code,$expected,true))throw new \RuntimeException('Respuesta SMTP inesperada: '.trim($response));return $response;}
}
