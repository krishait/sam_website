<?php
use Sam\Domain\Badges;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('badge.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('badge.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('badge.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/badges" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('badge.on')) ?></span></label>
        <div class="bp-edit" role="table">
            <?php foreach (Badges::CATALOG as $key => $def): $b = $settings['badges'][$key]; $r = $b['rewards'][0] ?? null; $type = $r['type'] ?? 'none'; ?>
                <div class="bp-edit__row badge-edit__row" role="row">
                    <input type="checkbox" name="badges[<?= $key ?>][on]" value="1" <?= $b['on'] ? 'checked' : '' ?> aria-label="<?= e(t('gbonus.on')) ?>">
                    <span><?= Badges::icon($key) ?> <strong><?= e(Badges::name($key)) ?></strong><br><small class="muted"><?= e(Badges::describe($key)) ?> · <?= e(t('badge.count', ['n' => number((int) ($counts[$key] ?? 0))])) ?></small></span>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="badges[<?= $key ?>][reward][type]" aria-label="<?= e(t('vip.reward_n', ['n' => 1])) ?>">
                            <?php foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $k => $label): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                        <input class="input" type="number" min="1" name="badges[<?= $key ?>][reward][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="badges[<?= $key ?>][reward][item]" value="<?= e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="badge-items" autocomplete="off">
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <datalist id="badge-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('badge.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
