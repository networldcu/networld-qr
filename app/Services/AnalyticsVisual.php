<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Security;
final class AnalyticsVisual {
    public static function source(string $s): array {
        $key=strtolower(trim($s));
        $brands=['Facebook'=>['#1877f2','f',['facebook.com','fb.com','fb','facebook']], 'Instagram'=>['#c13584','instagram',['instagram.com','instagram','ig']], 'WhatsApp'=>['#16834b','whatsapp',['whatsapp.com','wa.me','whatsapp']], 'Telegram'=>['#1684b5','telegram',['t.me','telegram.org','telegram']], 'YouTube'=>['#d90000','youtube',['youtube.com','youtu.be','youtube']], 'Google'=>['#4285f4','G',['google.com','google']], 'TikTok'=>['#171717','♪',['tiktok.com','tiktok']], 'X'=>['#171717','X',['x.com','twitter.com','t.co','twitter','x']], 'LinkedIn'=>['#0a66c2','in',['linkedin.com','linkedin']]];
        foreach($brands as $name=>[$color,$icon,$aliases]) foreach($aliases as $alias) if($key===$alias || str_ends_with($key,'.'.$alias)) return [$name,$color,$icon];
        return [$s?:'Directo o desconocido','#64748b','↗'];
    }
    public static function icon(string $source): string {
        [$name,$color,$icon]=self::source($source);
        $paths=['instagram'=>'<rect x="5" y="5" width="14" height="14" rx="4" fill="none" stroke="white" stroke-width="2"/><circle cx="12" cy="12" r="3" fill="none" stroke="white" stroke-width="2"/><circle cx="16.5" cy="7.5" r="1" fill="white"/>','youtube'=>'<rect x="4" y="6" width="16" height="12" rx="3" fill="white"/><path d="M10 9l6 3-6 3z" fill="#d90000"/>','telegram'=>'<path d="M3 11l18-7-4 16-5-5-3 3 1-6 7-5-9 6z" fill="white"/>','whatsapp'=>'<path d="M5 19l1-4a8 8 0 1 1 3 3z" fill="none" stroke="white" stroke-width="1.5"/><path d="M9 7q-3 2 1 7t7 1l-3-2-1 1-3-3 1-1z" fill="white"/>'];
        return '<svg class="av-icon" viewBox="0 0 24 24" aria-hidden="true"><rect width="24" height="24" rx="6" fill="'.$color.'"/>'.($paths[$icon]??'<text x="12" y="18" text-anchor="middle" font-size="17" font-weight="bold" fill="white">'.Security::e($icon).'</text>').'</svg>';
    }
    public static function trend(array $values): string {
        if(!$values)return '<p class="muted">Sin datos disponibles.</p>';
        $max=max(1,max($values));$n=count($values);$points=[];$out='<div class="av-trend"><svg viewBox="0 0 640 200" role="img" aria-label="Evolución diaria">';
        for($i=0;$i<=4;$i++){ $y=15+$i*40;$out.='<path d="M48 '.$y.'H630" stroke="currentColor" opacity=".12"/><text x="42" y="'.($y+4).'" text-anchor="end" fill="currentColor" font-size="10">'.round($max*(4-$i)/4,1).'</text>'; }
        $i=0;foreach($values as $date=>$v){$x=48+582*$i/max(1,$n-1);$y=175-160*$v/$max;$points[]="$x,$y";if($i===0||$i===$n-1||($i%max(1,(int)ceil($n/6))===0))$out.='<text x="'.$x.'" y="193" text-anchor="'.($i===0?'start':($i===$n-1?'end':'middle')).'" font-size="10" fill="currentColor">'.Security::e(substr((string)$date,5)).'</text>';$i++;}
        $out.='<polygon points="48,175 '.implode(' ',$points).' '.(48+582*($n-1)/max(1,$n-1)).',175" fill="#2563eb" opacity=".12"/><polyline points="'.implode(' ',$points).'" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linejoin="round"/>';
        foreach(array_values($values) as $i=>$v){[$x,$y]=explode(',',$points[$i]);$out.='<circle cx="'.$x.'" cy="'.$y.'" r="3" fill="#2563eb"><title>'.Security::e((string)array_keys($values)[$i]).': '.(int)$v.'</title></circle>';}
        return $out.'</svg></div>';
    }
    public static function distribution(array $rows,bool $sources=false): string {
        $groups=[];foreach($rows as $row){$label=(string)$row['label'];$label=$sources?self::source($label)[0]:$label;$groups[$label]=($groups[$label]??0)+max(0,(int)$row['total']);} arsort($groups);$total=array_sum($groups);if(!$total)return '<p class="muted">Sin actividad en el período.</p>';
        $palette=['#2563eb','#0d9488','#9333ea','#ea580c','#db2777','#64748b'];$out='<div class="av-distribution"><svg viewBox="0 0 120 120" role="img" aria-label="Distribución"><circle cx="60" cy="60" r="46" fill="none" stroke="#e2e8f0" stroke-width="17"/>';$legend='';$offset=0;$i=0;foreach($groups as $label=>$v){if(!$v)continue;$p=100*$v/$total;$color=$sources?self::source((string)$label)[1]:$palette[$i%count($palette)];$out.='<circle cx="60" cy="60" r="46" fill="none" stroke="'.$color.'" stroke-width="17" pathLength="100" stroke-dasharray="'.$p.' '.(100-$p).'" stroke-dashoffset="'.(-$offset).'" transform="rotate(-90 60 60)"/>';$legend.='<div class="av-legend-row">'.($sources?self::icon((string)$label):'<i style="background:'.$color.'"></i>').'<span>'.Security::e((string)$label).'</span><b>'.number_format($v,0,',','.').'</b><small>'.number_format($p,1,',','.').'%</small></div>';$offset+=$p;$i++;}return $out.'<text x="60" y="59" text-anchor="middle" font-size="15" font-weight="bold" fill="currentColor">'.number_format($total,0,',','.').'</text><text x="60" y="73" text-anchor="middle" font-size="9" fill="currentColor">Total</text></svg><div class="av-legend">'.$legend.'</div></div>';
    }
}
