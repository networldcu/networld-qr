<?php use App\Core\Security; ?>
<div class="page-content-row" data-row>
    <?php if ($group === 'sections'): ?>
    <label>Título de la sección<input name="sections[<?= $index ?>][title]" maxlength="100" value="<?= Security::e($item['title'] ?? '') ?>" placeholder="Ej. Platos principales"></label>
    <label>Texto de la sección<textarea name="sections[<?= $index ?>][body]" maxlength="2000" rows="3" placeholder="Ej. Pasta de la casa · 850 CUP"><?= Security::e($item['body'] ?? '') ?></textarea></label>
    <?php else: ?>
    <label>Texto del botón<input name="buttons[<?= $index ?>][label]" maxlength="80" value="<?= Security::e($item['label'] ?? '') ?>" placeholder="Ej. Reservar por WhatsApp"></label>
    <label>Dirección del botón<input type="text" name="buttons[<?= $index ?>][url]" maxlength="3000" inputmode="url" value="<?= Security::e($item['url'] ?? '') ?>" placeholder="https://ejemplo.com"></label>
    <?php endif; ?>
    <button class="button secondary" type="button" data-remove-row><?= $remove ?></button>
</div>
