<?php
use Sam\Domain\Predictions;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$days = [1 => t('pred.d1'), 2 => t('pred.d2'), 3 => t('pred.d3'), 4 => t('pred.d4'), 5 => t('pred.d5'), 6 => t('pred.d6'), 7 => t('pred.d7')];
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('pred.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('pred.admin_hint')) ?> <a href="/predictions"><?= e(t('pred.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('pred.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/predictions" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('pred.on')) ?></span></label>
        <div class="form--inline">
            <fieldset class="field"><legend class="field__label"><?= e(t('contest.servers')) ?></legend>
                <?php foreach ($servers as $n => $sname): ?><label class="check"><input type="checkbox" name="servers[]" value="<?= (int) $n ?>" <?= in_array((int) $n, $settings['servers'], true) ? 'checked' : '' ?>> <span><?= e($sname) ?></span></label><?php endforeach; ?>
            </fieldset>
            <label class="field"><span class="field__label"><?= e(t('pred.close')) ?></span>
                <select class="input input--select" name="close_day"><?php foreach ($days as $d => $label): ?><option value="<?= $d ?>" <?= $settings['close_day'] === $d ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.close_hour')) ?></span><input class="input" type="number" min="0" max="23" name="close_hour" value="<?= (int) $settings['close_hour'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.resolve_after')) ?></span><input class="input" type="number" min="1" max="72" name="resolve_after" value="<?= (int) $settings['resolve_after'] ?>"></label>
        </div>
        <?php if (!$stakesReady): ?><div class="alert alert--warn"><span><?= e(t('pred.stakes_not_ready')) ?></span></div><?php endif; ?>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('pred.mode')) ?></span>
                <select class="input input--select" name="mode">
                    <option value="stakes" <?= $settings['mode'] === 'stakes' ? 'selected' : '' ?>><?= e(t('pred.mode_stakes')) ?></option>
                    <option value="free" <?= $settings['mode'] === 'free' ? 'selected' : '' ?>><?= e(t('pred.mode_free')) ?></option>
                </select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.stake_min')) ?></span><input class="input" type="number" min="1" name="stake_min" value="<?= (int) $settings['stake_min'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.stake_max')) ?></span><input class="input" type="number" min="1" name="stake_max" value="<?= (int) $settings['stake_max'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.multiplier')) ?></span><input class="input" type="number" min="1" max="10" step="0.1" name="multiplier" value="<?= e((string) $settings['multiplier']) ?>"></label>
        </div>
        <p class="field__hint"><?= e(t('pred.mode_hint')) ?></p>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row ref-edit__row" role="row">
                <strong><?= e(t('pred.reward')) ?></strong>
                <?php for ($k = 0; $k < Predictions::MAX_REWARDS; $k++): $r = $settings['rewards'][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="rewards[<?= $k ?>][type]"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="rewards[<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="rewards[<?= $k ?>][item]" value="<?= e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="pred-items" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <datalist id="pred-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= t_html('pred.admin_rules', ['close' => ltime($round['close'], 'd.m H:i'), 'resolve' => ltime($round['resolve'], 'd.m H:i')]) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
    <?php if ($stats): ?>
        <h2 class="page-title page-title--sub"><?= e(t('pred.stats')) ?></h2>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('contest.servers')) ?></th><th><?= e(t('pred.week')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th class="num">#</th><th class="num"><?= e(t('pred.staked')) ?></th><th class="num"><?= e(t('pred.paid')) ?></th></tr></thead>
            <tbody><?php foreach ($stats as $s): ?><tr><td><?= e(\Sam\Domain\Contests::serverName((int) $s['server_id'])) ?></td><td><?= e($s['week']) ?></td><td><?= e(t('pred.st_' . $s['status'])) ?></td><td class="num"><?= (int) $s['n'] ?></td><td class="num"><?= number((int) $s['staked']) ?></td><td class="num"><?= number((int) $s['paid']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</div>
