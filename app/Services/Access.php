<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use DomainException;

final class Access
{
    public const LIMITS = [
        'max_static_qr'=>'QR estáticos','max_dynamic_qr'=>'QR dinámicos',
        'max_links'=>'Enlaces cortos','max_pages'=>'Páginas publicadas',
        'monthly_scans'=>'Escaneos al mes'
    ];
    public const RIGHTS = [
        'can_design'=>'Diseño avanzado de QR','can_batches'=>'Creación por lotes',
        'can_analytics'=>'Estadísticas','can_export'=>'Exportar estadísticas CSV',
        'link_stats'=>'Historial de enlaces','link_expiry'=>'Vencimiento de enlaces',
        'qr_from_link'=>'Crear QR desde enlaces'
    ];
    public static function open(PDO $db,bool $lock=false): bool
    {
        return (string)$db->query("SELECT setting_value FROM system_settings WHERE setting_key='registration_open'".($lock?' FOR UPDATE':''))->fetchColumn()==='1';
    }
    public static function defaults(PDO $db): array
    {
        $stored=$db->query("SELECT setting_value FROM system_settings WHERE setting_key='account_defaults'")->fetchColumn();
        $base=['max_static_qr'=>25,'max_dynamic_qr'=>5,'max_links'=>20,'max_pages'=>2,
            'monthly_scans'=>1000,'history_days'=>30,'analytics_level'=>'advanced','can_batches'=>0]
            +array_fill_keys(array_keys(self::RIGHTS),1);
        return array_replace($base,array_intersect_key(json_decode($stored,true,512,JSON_THROW_ON_ERROR),$base));
    }
    public static function fields(array $input): array
    {
        $values=[];
        foreach(self::LIMITS as $key=>$label){
            $raw=$input[$key]??false;
            if(!is_string($raw)||!preg_match('/^[0-9]{0,9}$/D',$raw)) throw new DomainException("Revisa el límite de $label.");
            $values[$key]=$raw===''?null:(int)$raw;
        }
        foreach(self::RIGHTS as $key=>$label) $values[$key]=isset($input[$key])?1:0;
        $days=(int)($input['history_days']??0);
        if(!in_array($days,[7,30,90,365],true)) throw new DomainException('Selecciona un período válido.');
        $values['history_days']=$days;
        $values['analytics_level']=isset($input['advanced'])?'advanced':'basic';
        return $values;
    }
    public static function save(PDO $db,int $id,array $values): void
    {
        $keys=array_keys(self::defaults($db));
        $q=$db->prepare('UPDATE users SET '.implode('=?,',$keys).'=? WHERE id=?');
        $q->execute([...array_map(fn($key)=>$values[$key],$keys),$id]);
    }
    public static function identity(array $input,bool $required): array
    {
        $name=trim((string)($input['full_name']??''));
        $email=mb_strtolower(trim((string)($input['email']??'')));
        $password=(string)($input['password']??'');
        if(!$name||mb_strlen($name)>120||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)
            throw new DomainException('Revisa el nombre y el correo.');
        if(($required||$password!=='') && (strlen($password)<12||strlen($password)>72||str_contains($password,"\0")||$password!==($input['password_confirmation']??'')))
            throw new DomainException('Las contraseñas deben coincidir y tener entre 12 y 72 bytes.');
        return [$name,$email,$password===''?null:password_hash($password,PASSWORD_DEFAULT)];
    }
    public static function create(PDO $db,array $identity,string $role,string $status,array $limits): int
    {
        [$name,$email,$hash]=$identity;
        $db->prepare('INSERT INTO users(full_name,email,password_hash,role,status,email_verified_at) VALUES(?,?,?,?,?,?)')
           ->execute([$name,$email,$hash,$role,$status,$status==='pending'?null:gmdate('Y-m-d H:i:s')]);
        $id=(int)$db->lastInsertId();
        $db->prepare('INSERT INTO user_profiles(user_id,display_name) VALUES(?,?)')->execute([$id,$name]);
        self::save($db,$id,$limits);
        return $id;
    }
    public static function admin(PDO $db,int $actor,array $input): void
    {
        $action=$input['action']??'';
        $limits=self::fields($input);
        $db->beginTransaction();
        try {
            $admins=$db->query("SELECT id FROM users WHERE role='admin' AND status='active' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if(!in_array($actor,$admins)) throw new DomainException('Acceso denegado.');
            if($action==='defaults'){
                $q=$db->prepare('UPDATE system_settings SET setting_value=? WHERE setting_key=?');
                $q->execute([isset($input['registration_open'])?'1':'0','registration_open']);
                $q->execute([json_encode($limits,JSON_THROW_ON_ERROR),'account_defaults']);
                ShortLinks::audit($db,$actor,'registration.settings','system',0,['open'=>isset($input['registration_open'])]);
            } else {
                if(!in_array($action,['create','edit'],true)) throw new DomainException('Acción incorrecta.');
                $role=($input['role']??'')==='admin'?'admin':'user';
                $status=$input['status']??'';
                if(!in_array($status,['active','suspended','pending'],true)) throw new DomainException('Estado incorrecto.');
                $identity=self::identity($input,$action==='create');
                [$name,$email,$hash]=$identity;
                if($action==='create'){
                    if($status==='pending') throw new DomainException('Crea la cuenta activa o suspendida.');
                    $id=self::create($db,$identity,$role,$status,$limits);
                }else{
                    $id=(int)($input['id']??0);
                    if(!$id||$id===$actor) throw new DomainException('Modifica tu cuenta desde Mi perfil.');
                    $q=$db->prepare('SELECT status,email,role,email_verified_at FROM users WHERE id=? FOR UPDATE');
                    $q->execute([$id]);
                    $old=$q->fetch();
                    if(!$old || ($status==='pending' && ($old['status']!=='pending'||$email!==$old['email']))) throw new DomainException('Revisa el estado de la cuenta.');
                    if($role==='admin' && $old['status']==='pending' && $status==='pending') throw new DomainException('Confirma la identidad antes de conceder permisos administrativos.');
                    if($old['email_verified_at']===null && $status==='active' && !isset($input['verified'])) throw new DomainException('Confirma que verificaste la identidad.');
                    $db->prepare("UPDATE users SET full_name=?,email=?,role=?,status=?,password_hash=COALESCE(?,password_hash),
                        email_verified_at=IF(?='active',UTC_TIMESTAMP(),email_verified_at) WHERE id=?")->execute([$name,$email,$role,$status,$hash,$status,$id]);
                    $db->prepare('UPDATE user_profiles SET display_name=? WHERE user_id=?')->execute([$name,$id]);
                    if($hash || $old['email']!==$email || $old['role']!==$role || $old['status']!==$status){
                        AccountSecurity::revoke($db,$id);
                        if($status!=='pending') $db->prepare('DELETE FROM email_verification_tokens WHERE user_id=?')->execute([$id]);
                    }
                    self::save($db,$id,$limits);
                }
                ShortLinks::audit($db,$actor,'account.'.$action,'user',$id,['role'=>$role,'status'=>$status,'access'=>$limits]);
            }
            $db->commit();
        } catch(\Throwable $e){
            $db->rollBack();
            throw $e;
        }
    }
    public static function allowed(array $u,string $path): bool
    {
        if($u['role']==='admin') return true;
        if(str_starts_with($path,'/enlaces/lotes')) return (bool)$u['can_batches'];
        if(str_contains($path,'/analytics') || $path==='/enlaces/estadisticas'){
            if(!$u['can_analytics']) return false;
            if($path==='/analytics/export'||isset($_GET['export'])) return (bool)$u['can_export'];
        }
        return true;
    }
}
