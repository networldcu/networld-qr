<?php use App\Core\Security; ?>
<section class="page-head"><div><h1>Creación por lotes</h1><p class="muted">Importa hasta 100 destinos y genera sus enlaces en una sola operación.</p></div></section>
<?php require __DIR__.'/nav.php'; ?>
<section class="panel">
    <h2>Importar destinos desde CSV</h2>
    <p class="muted">Usa la columna <code>destino</code> y, si quieres, <code>titulo</code>. Se admite UTF-8 con comas o puntos y coma.</p>
    <?php if ($platformSettings['hostname'] === null): ?>
    <p class="muted">Los lotes nuevos necesitan un dominio predeterminado activo.</p>
    <?php else: ?>
    <p class="muted">Dominio del lote <strong><?= Security::e($platformSettings['hostname']) ?></strong></p>
    <a class="button secondary" href="/enlaces/lotes/plantilla">Descargar plantilla CSV</a>
    <form class="form link-editor" method="post" enctype="multipart/form-data" action="/enlaces/lotes">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="batch_token" value="<?= Security::e($batchToken) ?>">
        <label>Archivo CSV<input type="file" name="batch_csv" accept=".csv,text/csv" required><small>Hasta 500 KB.</small></label>
        <label>Campaña<select name="campaign_id"><option value="0">Sin campaña</option>
            <?php foreach($campaigns as $campaign): ?><option value="<?= (int)$campaign['id'] ?>"><?= Security::e($campaign['name']) ?></option><?php endforeach; ?>
        </select></label>
        <?php if($features['qr_from_link']): ?>
        <fieldset class="plan-link-features">
            <legend>Códigos QR</legend>
            <label class="check-line"><input type="checkbox" name="make_qr" value="1"> Crear un QR estático por enlace</label>
            <label>Plantilla común<select name="template">
                <?php foreach($templates as $key=>$template): ?><option value="<?= $key ?>"><?= Security::e($template[0]) ?></option><?php endforeach; ?>
            </select></label>
        </fieldset>
        <?php endif; ?>
        <button class="button primary" type="submit">Crear lote</button>
    </form>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Lotes recientes</h2>
    <?php if(!$batches): ?><p class="muted">Todavía no tienes lotes.</p><?php endif; ?>
    <div class="link-list">
        <?php foreach($batches as $batch): ?>
        <article class="link-record"><div><h3><?= (int)$batch['rows_count'] ?> enlaces</h3><p class="muted"><?= Security::e($batch['created_at']) ?></p></div>
            <a class="button secondary" href="/enlaces/lotes/<?= Security::e($batch['public_id']) ?>">Abrir lote</a>
        </article>
        <?php endforeach; ?>
    </div>
</section>
