<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/GitHubReleases.php';
use App\Services\GitHubReleases;
function row(string $v, bool $draft=false): array {
    return ['tag_name'=>'v'.$v,'draft'=>$draft,'prerelease'=>str_contains($v,'-beta.')];
}
$b = '1.0.0-beta.3';
$rows = [row('1.0.0-beta.10'), row('1.0.0-beta.9'), row('2.0.0',true), row('3.0.0/<script>')];
$cases = [
    [$b,json_encode($rows),'new','1.0.0-beta.10'],
    ['1.0.0',json_encode($rows),'empty',null],
    [$b,json_encode([...$rows,row('1.0.0')]),'new','1.0.0'],
    [$b,json_encode([row($b)]),'current',$b],
    ['1.0.0',json_encode([row('0.9.0')]),'current','0.9.0'],
    ['1.0.0',json_encode([row('1.1.0-beta.2'),row('1.0.1')]),'new','1.0.1'],
    [$b,'{"message":"Not Found"}','error',null],
    [$b,'[null,{},false]','empty',null],
    [$b,'<html>','error',null],
    [$b,'[]','empty',null],
];
foreach ($cases as $i=>[$current,$json,$state,$version]) {
    $result = GitHubReleases::evaluate($current,$json);
    if ($result['state']!==$state || ($result['version']??null)!==$version) throw new RuntimeException("Case $i");
}
echo count($cases)." release checks passed\n";
