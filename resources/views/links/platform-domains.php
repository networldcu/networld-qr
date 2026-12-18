<?php
use App\Core\Security;
use App\Core\View;
use App\Services\PlatformDomains;

$action = '/admin/enlaces/dominio-predeterminado';
$primaryAvailable = $platformSettings['primary_state'] !== 'disabled';
$primaryDefault = $platformSettings['primary_state'] === 'default';
?>
<section class="admin-section-head">
    <div><div class="icon-label"><h1>Dominios compartidos</h1><?= View::help('Registra dominios, decide cuáles pueden usarse para nuevas altas y elige el que se aplicará a todos los usuarios.') ?></div><p class="muted">Elige el dominio con el que se crean los enlaces de todos los usuarios.</p></div>
    <a class="button secondary" href="/admin/enlaces">Volver a Enlaces</a>
</section>
<section class="panel">
    <h2 class="icon-label">Dominio de los nuevos enlaces <?= View::help('Se aplica a todos los enlaces que se creen a partir de ahora, incluidos los lotes.') ?></h2>
    <p>Actual <b><?= Security::e($platformSettings['hostname'] ?? 'Altas pausadas') ?></b></p>
    <p class="muted">Los clientes crean enlaces en el dominio predeterminado. Cada enlace publicado conserva su dirección original.</p>
    <form class="form link-editor" method="post" action="<?= $action ?>">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="operation" value="configure">
        <label>Dominio compartido
            <select name="domain_id" required>
                <option value="" disabled <?= $platformSettings['hostname'] === null ? 'selected' : '' ?>>Elige un dominio disponible</option>
                <?php if ($primaryAvailable): ?>
                <option value="<?= PlatformDomains::PRIMARY ?>" <?= $primaryDefault ? 'selected' : '' ?>><?= Security::e($platformSettings['primary_host']) ?> · Principal</option>
                <?php endif; ?>
                <?php foreach ($platformDomains as $domain): if (!$domain['is_active'] || !$domain['is_available']) continue; ?>
                <option value="<?= (int)$domain['id'] ?>" <?= (int)$platformSettings['default_domain_id'] === (int)$domain['id'] ? 'selected' : '' ?>><?= Security::e($domain['hostname']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button primary" type="submit"><?= View::icon('check') ?> Guardar dominio predeterminado</button>
    </form>
</section>
<section class="panel">
    <h2 class="icon-label">Registrar un dominio compartido <?= View::help('Añade un dominio de tu plataforma. El sistema te muestra el TXT y una prueba HTTPS para verificarlo.') ?></h2>
    <form class="form profile-domain-form" method="post" action="<?= $action ?>">
        <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
        <input type="hidden" name="operation" value="add">
        <label>Dominio o subdominio<input name="hostname" maxlength="253" type="text" required autocapitalize="off" spellcheck="false" placeholder="enlace.ejemplo.com"></label>
        <button class="button secondary" type="submit"><?= View::icon('plus') ?> Registrar dominio</button>
    </form>
    <article class="profile-domain-record">
        <div class="panel-head">
            <div><h3><?= Security::e($platformSettings['primary_host']) ?></h3><p class="muted">Dominio principal del panel</p></div>
            <span class="status <?= $primaryAvailable ? 'status-on' : 'status-off' ?>"><?= $primaryDefault ? 'Predeterminado' : ($primaryAvailable ? 'Disponible para altas' : 'Fuera de nuevas altas') ?></span>
        </div>
        <div class="link-actions">
            <form method="post" action="<?= $action ?>">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="domain_id" value="<?= PlatformDomains::PRIMARY ?>">
                <button class="button secondary" name="operation" value="<?= $primaryAvailable ? 'disable' : 'enable' ?>"><?= $primaryAvailable ? 'Desactivar disponibilidad' : 'Activar disponibilidad' ?></button>
            </form>
            <?= View::help('Controla si el dominio del panel puede elegirse para crear enlaces. El panel y las direcciones publicadas siguen accesibles al desactivar esta opción.') ?>
        </div>
    </article>
    <?php foreach ($platformDomains as $domain): ?>
    <article class="profile-domain-record">
        <div class="panel-head">
            <div><h3><?= Security::e($domain['hostname']) ?></h3><p class="muted"><?= (int)$domain['link_count'] ?> enlaces guardados</p></div>
            <span class="status <?= $domain['is_available'] ? 'status-on' : 'status-off' ?>"><?= !$domain['is_active'] ? 'Pendiente de verificación' : ((int)$platformSettings['default_domain_id'] === (int)$domain['id'] ? 'Predeterminado' : ($domain['is_available'] ? 'Disponible para altas' : 'Fuera de nuevas altas')) ?></span>
        </div>
        <?php if (!$domain['is_active']): ?>
        <dl class="detail-list">
            <dt>Nombre TXT</dt><dd><code>_networld-qr.<?= Security::e($domain['hostname']) ?></code></dd>
            <dt>Valor TXT</dt><dd><code>networld-qr=<?= Security::e($domain['challenge']) ?></code></dd>
        </dl>
        <p class="muted">Apunta el dominio al servidor y configura un certificado HTTPS. La prueba HTTPS debe devolver este código <code><?= Security::e($domain['challenge']) ?></code>.</p>
        <form class="form" method="post" action="<?= $action ?>">
            <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
            <input type="hidden" name="operation" value="activate">
            <input type="hidden" name="domain_id" value="<?= (int)$domain['id'] ?>">
            <div><a class="button secondary" href="https://<?= Security::e($domain['hostname']) ?>/domain-check" target="_blank" rel="noopener noreferrer">Abrir prueba HTTPS</a></div>
            <label class="check-line"><input type="checkbox" name="https_confirmed" value="1" required> Confirmé el certificado y el código que devuelve la prueba</label>
            <div><button class="button secondary" type="submit">Verificar TXT y activar</button></div>
        </form>
        <?php else: ?>
        <div class="link-actions">
            <form method="post" action="<?= $action ?>">
                <input type="hidden" name="_csrf" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="domain_id" value="<?= (int)$domain['id'] ?>">
                <button class="button secondary" name="operation" value="<?= $domain['is_available'] ? 'disable' : 'enable' ?>"><?= $domain['is_available'] ? 'Desactivar disponibilidad' : 'Activar disponibilidad' ?></button>
            </form>
            <?= View::help('Cambiar la disponibilidad afecta a las nuevas altas. Las direcciones ya publicadas siguen funcionando si el dominio conserva su DNS y HTTPS. Si desactivas el predeterminado, las altas se pausan hasta elegir otro.') ?>
        </div>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
</section>
