<?php
declare(strict_types=1);
use App\Services\Access;
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/Services/Access.php';

function check(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "OK $label\n";
}
$base=array_fill_keys(array_keys(Access::LIMITS),'0')+['history_days'=>'7','role'=>'admin'];
$base['max_links']='';
$fields=Access::fields($base);
$user=['role'=>'user']+$fields;
check(!isset($fields['role']),'El formulario de cuotas no concede roles');
check($fields['max_links']===null && $fields['max_dynamic_qr']===0,'Cero y ausencia de límite son diferentes');
check(!Access::allowed($user,'/api/v1/analytics'),'Restricción de la API');
check(!Access::allowed($user,'/qr/0123456789ab/analytics'),'Restricción por QR');
check(!Access::allowed($user,'/enlaces/lotes'),'Lotes restringidos');
$user['can_analytics']=1;
check(Access::allowed($user,'/analytics'),'Informes habilitados');
check(!Access::allowed($user,'/analytics/export'),'CSV de QR restringido');
$_GET['export']='channels';
check(!Access::allowed($user,'/analytics'),'CSV de enlaces restringido');
$user['can_export']=1;
check(Access::allowed($user,'/analytics'),'CSV habilitado');
$base['max_static_qr']='-1';
try{Access::fields($base); throw new RuntimeException('Límite negativo aceptado');}
catch(DomainException){echo "OK Límites no negativos\n";}
