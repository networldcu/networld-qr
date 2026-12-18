<?php
declare(strict_types=1);
namespace App\Services;

final class WifiPayload
{
    private static function key(): string
    {
        $secret=(string)($_ENV['APP_KEY']??'');
        if (strlen($secret)<32 || str_starts_with($secret,'REPLACE_WITH_')) {
            throw new \DomainException('Se requiere una APP_KEY segura para guardar QR Wi-Fi.');
        }
        return hash_hkdf('sha256',$secret,32,'NETWORLD-QR-WIFI-v1');
    }

    public static function seal(string $json, int $owner, string $publicId): string
    {
        $iv=random_bytes(12);
        $data=openssl_encrypt($json,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,"wifi:$owner:$publicId");
        if ($data===false) throw new \RuntimeException('No se pudo proteger el QR Wi-Fi.');
        return json_encode(['wifi_v1'=>base64_encode($iv.$tag.$data)],JSON_THROW_ON_ERROR);
    }

    public static function read(array $qr): array
    {
        $stored=json_decode((string)$qr['payload_json'],true) ?: [];
        if ($qr['type']!=='wifi' || !isset($stored['wifi_v1'])) return $stored;
        $raw=base64_decode($stored['wifi_v1'],true);
        if ($raw===false || strlen($raw)<29) throw new \RuntimeException('QR Wi-Fi dañado.');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,
            substr($raw,0,12),substr($raw,12,16),'wifi:'.$qr['user_id'].':'.$qr['public_id']);
        if ($plain===false) throw new \RuntimeException('No se pudo abrir el QR Wi-Fi. Comprueba la APP_KEY original.');
        return json_decode($plain,true,512,JSON_THROW_ON_ERROR);
    }
}
