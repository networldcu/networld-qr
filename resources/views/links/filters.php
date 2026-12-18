<?php use App\Core\Security; use App\Core\View; ?>
<form class="form link-filter" method="get" action="<?= Security::e($filterPath) ?>">
    <?php if (isset($linkDays)): ?><input type="hidden" name="days" value="<?= $qrDays ?>"><?php endif; ?>
    <?php if(isset($filters['code'])): ?><input type="hidden" name="code" value="<?= Security::e($filters['code']) ?>"><?php endif; ?>
    <label>Buscar<input name="q" maxlength="120" value="<?= Security::e($filters['q']) ?>" placeholder="Título, código o destino"></label>
    <label>Campaña<select name="campaign_id">
        <option value="0">Todas</option>
        <?php foreach($campaigns as $campaign): ?>
            <option value="<?= (int)$campaign['id'] ?>" <?= $filters['campaign_id']===(int)$campaign['id']?'selected':'' ?>><?= Security::e($campaign['name']) ?></option>
        <?php endforeach; ?>
    </select></label>
    <label>Dominio<select name="domain_id">
        <option value="0">Todos</option><option value="-1" <?= $filters['domain_id']===-1?'selected':'' ?>>Principal</option>
        <?php foreach (($platformDomains ?? []) as $domain): $value = -1 - (int)$domain['id']; ?>
            <option value="<?= $value ?>" <?= $filters['domain_id'] === $value ? 'selected' : '' ?>><?= Security::e($domain['hostname']) ?></option>
        <?php endforeach; ?>
    </select></label>
    <label>Estado<select name="status">
        <?php foreach([''=>'Todos','active'=>'Activo','paused'=>'Pausado','expired'=>'Vencido','blocked'=>'Bloqueado'] as $status=>$label): ?>
            <option value="<?= $status ?>" <?= $filters['status']===$status?'selected':'' ?>><?= $label ?></option>
        <?php endforeach; ?>
    </select></label>
    <?php if(isset($linkDays)): ?><label>Periodo de enlaces<select name="link_days">
        <?php foreach([7,30,90] as $n): ?><option value="<?= $n ?>" <?= $linkDays===$n?'selected':'' ?>><?= $n ?> días</option><?php endforeach; ?>
    </select></label><?php endif; ?>
    <button class="button secondary" type="submit"><?= View::icon('filter') ?> Filtrar</button>
</form>
