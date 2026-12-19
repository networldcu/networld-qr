<?php
declare(strict_types=1);
use App\Services\Policy;
use App\Services\ShortLinks;
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/Services/Policy.php';
require dirname(__DIR__).'/app/Services/ShortLinks.php';
$cases=[
    [Policy::password('Coreografía.79'),'Contraseña Unicode'],
    [!Policy::password('123456789012'),'Lista de claves comunes'],
    [!Policy::password("rayo.de.luna\0"),'Byte nulo'],
    [!Policy::password('áéíóúáéíóú'),'Longitud en caracteres'],
    [!Policy::password(str_repeat('áa',25)),'Límite en bytes'],
    [Policy::password(str_repeat('aB9',24)),'72 bytes'],
    [ShortLinks::validDestination('https://example.org/a?b=1#c'),'HTTPS'],
    [ShortLinks::validDestination('http://example.org'),'HTTP'],
    [!ShortLinks::validDestination('https://user@example.org/'),'Credenciales'],
    [!ShortLinks::validDestination("https://example.org/a\nb"),'Control'],
    [!ShortLinks::validDestination("https://example.org/a\\b"),'Barra inversa'],
    [!ShortLinks::validDestination('https://example.org/'.str_repeat('a',3000)),'URL larga'],
    [!ShortLinks::validDestination('ftp://example.org/'),'Protocolo'],
];
foreach ($cases as [$ok,$label]){
    if(!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
