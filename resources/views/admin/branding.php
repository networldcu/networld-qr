<?php use App\Core\Security; ?>
<section class="admin-section-head"><div><h1>Identidad y portada</h1><p class="muted">Configura lo que ven los visitantes de tu instalación.</p></div></section>
<section class="panel">
    <form class="form link-editor" method="post" enctype="multipart/form-data" action="/admin/identidad">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <label>Nombre de la plataforma<input name="brand_name" maxlength="80" required value="<?= Security::e($identity['name']) ?>"></label>
        <label>Color principal<input name="brand_accent" type="color" value="<?= Security::e($identity['accent']) ?>"></label>
        <label>Logotipo<input name="brand_logo" type="file" accept="image/png,image/jpeg,image/webp"><small>PNG, JPG o WebP. Hasta 1 MB y 2048 × 2048 píxeles. Usa un logo cuadrado de 512 × 512 para el icono instalable.</small></label>
        <?php if($identity['logo']): ?>
            <img class="brand-admin-preview" src="<?= Security::e($identity['logo']) ?>" alt="Logotipo actual">
            <label class="check-line"><input type="checkbox" name="remove_logo" value="1"> Quitar logotipo</label>
        <?php endif; ?>
        <label>Título de portada<input name="landing_title" maxlength="90" value="<?= Security::e($identity['title']) ?>" placeholder="Crea QR. Acorta enlaces."></label>
        <label>Descripción de portada<textarea name="landing_intro" maxlength="350" rows="3"><?= Security::e($identity['intro']) ?></textarea></label>
        <button class="button primary" type="submit">Guardar identidad</button>
    </form>
</section>
