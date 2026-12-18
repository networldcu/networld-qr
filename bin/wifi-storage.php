<?php
declare(strict_types=1);
use App\Services\WifiPayload;

if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use ($root): void {
    if(str_starts_with($class,'App\\')) require $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
App\Core\Environment::load($root.'/.env');
$db=App\Core\Database::connection();
$mode=$argv[1]??'--check';
if(!in_array($mode,['--check','--encrypt','--restore-plaintext'],true)) exit(2);
$last=$encrypted=$legacy=$changed=0;
try {
    do {
        $rows=$db->query("SELECT id,user_id,type,public_id,payload_json FROM qr_codes WHERE type='wifi' AND id>$last ORDER BY id LIMIT 100")->fetchAll();
        foreach ($rows as $row) {
            $last=(int)$row['id'];
            $sealed=isset(json_decode($row['payload_json'],true,512,JSON_THROW_ON_ERROR)['wifi_v1']);
            $data=WifiPayload::read($row);
            if(!isset($data['content'])) throw new RuntimeException('Contenido incompleto.');
            $sealed ? $encrypted++ : $legacy++;
            if($mode==='--check' || ($mode==='--encrypt')===$sealed) continue;
            $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if(!$sealed) $json=WifiPayload::seal($json,(int)$row['user_id'],$row['public_id']);
            $write=$db->prepare('UPDATE qr_codes SET payload_json=? WHERE id=? AND BINARY payload_json=BINARY ?');
            $write->execute([$json,$last,$row['payload_json']]);
            if($write->rowCount()!==1) throw new RuntimeException('Cambio concurrente.');
            $changed++;
        }
    } while($rows);
    echo "Antes del proceso, cifrados $encrypted, sin cifrar $legacy. Actualizados $changed.\n";
} catch(Throwable $e) {
    fwrite(STDERR,"Proceso detenido en ID $last. Modificados $changed. Comprueba la clave y la copia de seguridad.\n");
    exit(1);
}
