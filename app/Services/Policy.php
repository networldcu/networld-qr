<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DomainException;

final class Policy
{
    public const PASSWORD = 'Usa una contraseña poco común de 12 caracteres como mínimo y hasta 72 bytes. Repite la misma contraseña.';
    public static function password(string $value): bool
    {
        if (strlen($value)>72 || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)<12 || str_contains($value,"\0")) return false;
        $key=mb_strtolower(trim($value));
        return mb_strlen($key)>=12 && !preg_match('/^(.)\1+$/usD',$key)
            && !in_array($key,['123456789012','123456789012345','1234567890123456','123456789123','password1234','password12345','qwerty123456','qwertyuiop12','administrador','contraseña123','administrator','networld1234','networldqr123'],true);
    }

    public const SETTINGS=[
        'ADMIN_IDLE'=>['Inactividad del administrador (segundos)',3600,300,86400],
        'ADMIN_LIFETIME'=>['Duración máxima de sesión de administrador (segundos)',43200,600,604800],
        'USER_IDLE'=>['Inactividad del usuario (segundos)',86400,300,604800],
        'USER_LIFETIME'=>['Duración máxima de sesión de usuario (segundos)',604800,600,2592000],
        'HOURLY_QR'=>['QR por cuenta y hora',500,1,50000],
        'HOURLY_LINKS'=>['Enlaces por cuenta y hora',500,1,50000],
        'HOURLY_CAMPAIGNS'=>['Campañas por cuenta y hora',20,1,5000],
        'MAX_CAMPAIGNS'=>['Campañas por usuario',100,1,50000],
        'SCANS_PER_MINUTE'=>['Registros por IP y recurso por minuto',60,1,10000],
    ];
    private static ?array $settings=null;

    public static function settings(PDO $db): array
    {
        if(self::$settings===null){
            $raw=$db->query("SELECT setting_value FROM system_settings WHERE setting_key='security_limits'")->fetchColumn();
            $values=json_decode((string)$raw,true);
            foreach(self::SETTINGS as $key=>[$label,$default,$min,$max]){
                $n=(int)($values[$key]??0);
                self::$settings[$key]=$n>=$min && $n<=$max?$n:$default;
            }
        }
        return self::$settings;
    }

    public static function save(PDO $db,int $id,array $input): void
    {
        $values=[];
        foreach(self::SETTINGS as $key=>[$label,$default,$min,$max]){
            $n=filter_var($input[$key]??null,FILTER_VALIDATE_INT);
            if($n<$min || $n>$max) throw new DomainException("Revisa $label. Valores permitidos de $min a $max.");
            $values[$key]=$n;
        }
        foreach(['USER','ADMIN'] as $role){
            if($values[$role.'_IDLE']>$values[$role.'_LIFETIME']) throw new DomainException('La inactividad no puede superar la duración máxima.');
        }
        $db->beginTransaction();
        try{
            $db->prepare("INSERT INTO system_settings(setting_key,setting_value) VALUES('security_limits',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
               ->execute([json_encode($values,JSON_THROW_ON_ERROR)]);
            ShortLinks::audit($db,$id,'security.limits','system',0,$values);
            $db->commit();
            self::$settings=$values;
        }catch (\Throwable $e){ if($db->inTransaction()) $db->rollBack(); throw $e; }
    }

    public static function limit(string $key,int $default): int
    {
        return self::settings(\App\Core\Database::connection())[$key]??$default;
    }

    // One row per active key. Atomic increments also work inside batch transactions.
    public static function take(PDO $db,string $key,int $limit,int $seconds): bool
    {
        $bucket=hash_hmac('sha256',$key,$_ENV['APP_KEY'],true);
        $q=$db->prepare('INSERT INTO activity_limits(bucket,hits,expires_at) VALUES(?,1,UTC_TIMESTAMP()+INTERVAL ? SECOND)
            ON DUPLICATE KEY UPDATE hits=IF(expires_at<=UTC_TIMESTAMP(),1,LEAST(hits+1,100000001)),
            expires_at=IF(expires_at<=UTC_TIMESTAMP(),VALUES(expires_at),expires_at)');
        $q->execute([$bucket,$seconds]);
        $q=$db->prepare('SELECT hits FROM activity_limits WHERE bucket=?');
        $q->execute([$bucket]);
        return (int)$q->fetchColumn()<=$limit;
    }

    public static function creation(PDO $db,int $id,string $resource): void
    {
        $max=self::limit('HOURLY_'.strtoupper($resource),$resource==='campaigns'?20:500);
        if(!self::take($db,"create:$resource:$id",$max,3600))
            throw new DomainException('Has alcanzado el límite de creación por hora. Vuelve a intentarlo más tarde.');
    }

    public static function campaign(PDO $db,array $user,string $name,?string $description): int
    {
        $db->beginTransaction();
        try {
            $id=(int)$user['id'];
            QrRecords::lockOwner($db,$id);
            self::creation($db,$id,'campaigns');
            $count=$db->prepare('SELECT COUNT(*) FROM qr_campaigns WHERE user_id=?');
            $count->execute([$id]);
            if($user['role']!=='admin' && (int)$count->fetchColumn()>=self::limit('MAX_CAMPAIGNS',100))
                throw new DomainException('Has alcanzado el máximo de campañas.');
            $db->prepare('INSERT INTO qr_campaigns(user_id,name,description) VALUES(?,?,?)')->execute([$id,$name,$description]);
            $campaign=(int)$db->lastInsertId();
            ShortLinks::audit($db,$id,'campaign.created','campaign',$campaign,['name'=>$name]);
            $db->commit();
            return $campaign;
        } catch (\Throwable $e) {
            if($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
