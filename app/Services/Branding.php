<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use PDO;

final class Branding
{
    public static function current(): array
    {
        $app=require dirname(__DIR__,2).'/config/app.php';
        $defaults=[
            'name'=>$app['name'],'accent'=>'#2477e8','title'=>'','intro'=>'',
            'logo'=>'','logo_width'=>'','logo_height'=>'','logo_type'=>'',
        ];
        $values=Database::connection()->query("SELECT SUBSTRING(setting_key,7),setting_value
            FROM system_settings WHERE LEFT(setting_key,6)='brand_'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $display=array_replace($defaults,array_intersect_key($values,$defaults));
        $display['accent']=self::color($display['accent']);
        $display['ink']=self::darkAccent($display['accent']);
        $display['on_accent']=self::luminance($display['accent'])>.179?'#000000':'#ffffff';
        return $display;
    }

    public static function save(PDO $db,array $values): void
    {
        $query=$db->prepare('INSERT INTO system_settings (setting_key,setting_value) VALUES (?,?)
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        foreach($values as $key=>$value)$query->execute(['brand_'.$key,(string)$value]);
    }

    public static function color(string $color): string
    {
        return preg_match('/^#[a-f0-9]{6}$/iD',$color)?strtolower($color):'#2477e8';
    }

    private static function luminance(string $hex): float
    {
        $channels=array_map(static function($component){
            $value=hexdec($component)/255;
            return $value<=.04045?$value/12.92:(($value+.055)/1.055)**2.4;
        },str_split(substr($hex,1),2));
        return .2126*$channels[0]+.7152*$channels[1]+.0722*$channels[2];
    }

    private static function darkAccent(string $color): string
    {
        while (self::luminance($color)>.177) {
            $color='#'.implode('',array_map(
                static fn($pair)=>str_pad(dechex((int)(hexdec($pair)*.9)),2,'0',STR_PAD_LEFT),
                str_split(substr($color,1),2)
            ));
        }
        return $color;
    }
}
