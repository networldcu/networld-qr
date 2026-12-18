<?php foreach(['static'=>'QR estáticos','dynamic'=>'QR dinámicos','links'=>'Enlaces','pages'=>'Páginas publicadas','scans'=>'Escaneos del mes'] as $key=>$label):
$limit=match($key){'scans'=>$user['monthly_scans'],'links'=>$user['max_links'],default=>$usage['max_'.$key]};
if($user['role']==='admin'||$limit===PHP_INT_MAX) $limit=null;
$used=(int)$usage[$key]; ?>
<div class="personal-meter"><div class="personal-row"><span><?= $label ?></span><b><?= number_format($used) ?> / <?= $limit===null?'∞':number_format($limit) ?></b></div>
<?php if($limit>0): ?><progress value="<?= min($limit,$used) ?>" max="<?= (int)$limit ?>" aria-label="<?= $label ?>"></progress><?php endif; ?></div>
<?php endforeach; ?>
