<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root): void {
    if(str_starts_with($class,'App\\')) require $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
App\Core\Environment::load($root.'/.env');
$db=App\Core\Database::connection();
$invalid=0;
foreach(["SELECT public_id AS code,destination_url AS url FROM qr_codes WHERE mode='dynamic' AND deleted_at IS NULL",
         "SELECT code,destination AS url FROM short_links WHERE deleted_at IS NULL"] as $i=>$sql){
    $q=$db->query($sql);
    while($row=$q->fetch()){
        if(!App\Services\ShortLinks::validDestination((string)$row['url'])){
            echo ($i===0?'QR ':'Enlace ').$row['code'].PHP_EOL;
            ++$invalid;
        }
    }
}
echo "Destinos que requieren revisión: $invalid\n";
exit($invalid?2:0);
