<?php use App\Core\Security; ?>
<label>URL de destino<input type="url" name="destination" maxlength="3000" required
    placeholder="https://ejemplo.com/pagina" value="<?= Security::e($link['destination']??'') ?>"></label>
<label>Título interno <small>Opcional</small><input name="title" maxlength="120" value="<?= Security::e($link['title']??'') ?>"></label>
<label>Campaña<select name="campaign_id">
    <option value="0">Sin campaña</option>
    <?php foreach($campaigns as $campaign): ?>
        <option value="<?= (int)$campaign['id'] ?>" <?= (int)($link['campaign_id']??0)===(int)$campaign['id']?'selected':'' ?>>
            <?= Security::e($campaign['name']) ?>
        </option>
    <?php endforeach; ?>
</select></label>
<?php if($features['link_expiry']): ?>
<label>Vencimiento <small>Opcional · fecha y hora UTC</small><input type="datetime-local" name="expires_at"
    value="<?= Security::e(str_replace(' ','T',substr($link['expires_at']??'',0,16))) ?>"></label>
<?php elseif(!empty($link['expires_at'])): ?>
<p class="muted">Vence el <?= Security::e($link['expires_at']) ?> UTC.</p>
<?php endif; ?>

<?php $utm=App\Services\LinkChannels::values((string)parse_url($link['destination']??'',PHP_URL_QUERY)); ?>
<details class="link-utm">
    <summary>Parámetros UTM</summary>
    <p class="muted small">Añade etiquetas para distinguir, por ejemplo, Instagram, WhatsApp o un cartel. Marca Aplicar UTM para guardar estos campos en la URL.</p>
    <div class="two-fields">
        <?php foreach(App\Services\LinkChannels::PARAMETERS as $name=>$label): ?>
        <label><?= Security::e($label) ?><input name="<?= $name ?>" maxlength="80" value="<?= Security::e($utm[$name]??'') ?>"></label>
        <?php endforeach; ?>
    </div>
    <label class="check-line"><input type="checkbox" name="apply_utm" value="1"> Aplicar UTM al destino</label>
</details>
