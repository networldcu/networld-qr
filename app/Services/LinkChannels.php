<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class LinkChannels
{
    public const PARAMETERS = [
        'utm_source'=>'Fuente','utm_medium'=>'Medio','utm_campaign'=>'Campaña UTM',
        'utm_content'=>'Contenido','utm_term'=>'Término',
    ];

    public static function values(string $query): array
    {
        $values = [];
        foreach (explode('&',$query) as $part) {
            [$key,$raw] = array_pad(explode('=',$part,2),2,'');
            $key = urldecode($key);
            if (!isset(self::PARAMETERS[$key]) || isset($values[$key])) continue;
            $value = trim(urldecode($raw));
            if ($value!=='' && mb_check_encoding($value,'UTF-8') && !preg_match('/[\x00-\x1f\x7f]/',$value)) {
                $values[$key] = mb_substr($value,0,80);
            }
        }
        return $values;
    }

    public static function taggedDestination(string $url,array $tags): string
    {
        $tags = array_intersect_key($tags,self::PARAMETERS);
        if (!$tags) return $url;
        [$base,$fragment] = array_pad(explode('#',$url,2),2,null);
        [$path,$query] = array_pad(explode('?',$base,2),2,'');
        $parts = [];
        foreach (explode('&',$query) as $part) {
            $key = urldecode(explode('=',$part,2)[0]);
            if ($part!=='' && !array_key_exists($key,$tags)) $parts[] = $part;
        }
        foreach ($tags as $key=>$value) {
            if ($value!==null && $value!=='') $parts[] = $key.'='.rawurlencode($value);
        }
        return $path . ($parts?'?'.implode('&',$parts):'') . ($fragment!==null?'#'.$fragment:'');
    }

    public static function fromForm(string $destination,array $fields): string
    {
        if (!isset($fields['apply_utm'])) return $destination;
        $tags = [];
        foreach (self::PARAMETERS as $key=>$label) {
            $value = $fields[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>80 ||
                preg_match('/[\x00-\x1f\x7f]/',$value)) {
                throw new \DomainException('Revisa '.$label.'. Cada parámetro UTM admite hasta 80 caracteres.');
            }
            $tags[$key] = trim($value);
        }
        return self::taggedDestination($destination,$tags);
    }

    public static function record(PDO $db,int $id,string $destination): void
    {
        $tags = self::values((string)($_SERVER['QUERY_STRING']??'')) +
            self::values((string)parse_url($destination,PHP_URL_QUERY));
        $source = $tags['utm_source']??'';
        $type = $tags ? 'utm' : 'direct';
        if ($source==='') {
            $referrer = parse_url((string)($_SERVER['HTTP_REFERER']??''),PHP_URL_HOST);
            if (is_string($referrer) && filter_var($referrer,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) {
                $source = substr(strtolower($referrer),0,120);
                if (!$tags) $type = 'referrer';
            }
        }
        $bot = TrafficAgent::automatedRequest();
        $db->prepare('INSERT INTO link_daily_channels (link_id,click_date,channel_type,source,medium,campaign,clicks,automated)
            VALUES (?,UTC_DATE(),?,?,?,?,1,?) ON DUPLICATE KEY UPDATE clicks=clicks+1,automated=automated+VALUES(automated)')
            ->execute([$id,$type,$source,$tags['utm_medium']??'',$tags['utm_campaign']??'',(int)$bot]);
    }
}
