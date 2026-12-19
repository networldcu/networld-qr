<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use PDOException;

final class QrRecords
{
    public static function limits(PDO $db,array $user): array
    {
        $query=$db->prepare('SELECT u.max_dynamic_qr,u.max_static_qr,u.role FROM users u WHERE u.id=?');
        $query->execute([$user['id']]);
        $account=$query->fetch();
        if (!$account) throw new \DomainException('La cuenta ya no está disponible.');
        $query=$db->prepare("SELECT mode,COUNT(*) total FROM qr_codes WHERE user_id=? AND deleted_at IS NULL AND status<>'archived' GROUP BY mode");
        $query->execute([$user['id']]);
        $counts=$query->fetchAll(PDO::FETCH_KEY_PAIR);
        return [
            'static'=>(int)($counts['static']??0),'dynamic'=>(int)($counts['dynamic']??0),
            'max_static'=>($account['role']==='admin'||$account['max_static_qr']===null)?PHP_INT_MAX:(int)$account['max_static_qr'],
            'max_dynamic'=>($account['role']==='admin'||$account['max_dynamic_qr']===null)?PHP_INT_MAX:(int)$account['max_dynamic_qr'],
        ];
    }

    public static function lockOwner(PDO $db,int $id): void
    {
        $query=$db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL FOR UPDATE");
        $query->execute([$id]);
        if (!$query->fetchColumn()) throw new \DomainException('La cuenta ya no está disponible.');
    }

    public static function insert(PDO $db,int $userId,?int $campaignId,string $name,string $type,string $mode,?string $destination,?string $payload,array $design): array
    {
        if ($mode==='dynamic') ShortLinks::destination((string)$destination);
        Policy::creation($db,$userId,'qr');
        $insert=$db->prepare("INSERT INTO qr_codes (user_id,campaign_id,public_id,name,type,mode,status,destination_url,payload_json,design_json)
            VALUES (?,?,?,?,?,?,'active',?,?,?)");
        $encoded=json_encode($design,JSON_THROW_ON_ERROR);
        for ($attempt=0; ; $attempt++) {
            $publicId=bin2hex(random_bytes(6));
            try {
                $insert->execute([$userId,$campaignId,$publicId,$name,$type,$mode,$destination,$type==='wifi'?WifiPayload::seal($payload,$userId,$publicId):$payload,$encoded]);
                $id=(int)$db->lastInsertId();
                break;
            } catch (PDOException $error) {
                if ((int)($error->errorInfo[1]??0)!==1062 || $attempt>=4) throw $error;
            }
        }
        if ($mode==='dynamic') {
            $db->prepare('INSERT INTO qr_destinations (qr_id,destination_url) VALUES (?,?)')->execute([$id,$destination]);
        }
        return ['id'=>$id,'public_id'=>$publicId];
    }
}
