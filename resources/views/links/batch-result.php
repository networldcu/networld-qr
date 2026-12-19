<?php
use App\Core\Security;
use App\Services\ShortLinks;
$files=[];
foreach($rows as $row){
    if($row['deleted_at'])continue;
    $qr=$row['qr_public_id']?json_decode($row['payload_json'],true):null;
    $files[]=['code'=>$row['code'],'title'=>$row['title'],'url'=>ShortLinks::url($row,$app['url']),'destination'=>$row['destination'],
        'qr'=>$qr?['id'=>$row['qr_public_id'],'content'=>$qr['content'],'design'=>json_decode($row['design_json']??'{}',true)?:[]]:null];
}
?>
<section class="page-head"><div><h1>Resultado del lote</h1><p class="muted"><?= count($rows) ?> enlaces creados.</p></div><a class="button secondary" href="/enlaces/lotes">Volver a lotes</a></section>
<section class="panel">
    <h2>Descargas</h2>
    <?php if($files): ?>
    <p class="muted">El ZIP incluye el CSV y los códigos QR en SVG. Los elementos eliminados quedan fuera de la descarga.</p>
    <button class="button primary" type="button" id="download-batch" disabled>Descargar ZIP</button>
    <p id="batch-status" role="status" class="muted"></p>
    <?php else: ?><p class="muted">Los enlaces de este lote se eliminaron.</p><?php endif; ?>
    <div class="link-list">
    <?php foreach($rows as $row): ?>
        <article class="link-record">
            <div><h3><?= Security::e($row['title']?:$row['code']) ?></h3><p class="muted"><?= Security::e($row['destination']) ?></p></div>
            <div class="link-actions">
                <?php if($row['deleted_at']): ?><span class="status status-off">Enlace eliminado</span>
                <?php else: ?><a class="button secondary" href="/enlaces/<?= Security::e($row['code']) ?>">Ver enlace</a><?php endif; ?>
                <?php if($row['qr_public_id']): ?><a class="button secondary" href="/qr/<?= Security::e($row['qr_public_id']) ?>">Ver QR</a><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>
<?php if($files): ?>
<script type="application/json" id="batch-data"><?= json_encode(['batch'=>$batchPublic,'advancedDesign'=>$advancedDesign,'files'=>$files],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<script src="/assets/vendor/nwqr-encoder.js" defer></script>
<script src="/assets/qr-renderer.js?v=1.0.0-beta.4" defer></script>
<script src="/assets/link-batch-download.js?v=1.0.0-beta.4" defer></script>
<?php endif; ?>
