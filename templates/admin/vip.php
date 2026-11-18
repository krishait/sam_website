<?php
use Sam\Domain\Vip;

// "123 · Назва / Name / Название": searchable by ID or by the name in any language (the save reads the ID), as in the battle pass editor.
$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (int $i, int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "levels[$i][rewards][$k]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('vip.reward_n', ['n' => $k + 1])) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="vip-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('vip.admin_title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('vip.not_ready')) ?></span></div>
    <?php endif; ?>
    <?php $avatar = \Sam\Domain\Account::avatarOrDefault(\Sam\Auth\Auth::user()); ?>
    <details class="card vip-preview">
        <summary class="field__label"><?= e(t('vip.preview')) ?></summary>
        <div class="vip-preview__grid">
            <?php foreach (range(1, Vip::MAX_LEVEL) as $n): ?>
                <div class="vip-preview__cell">
                    <span class="vip-frame vip-frame--md <?= e(Vip::frameClass($n)) ?>"><img class="vip-photo" src="<?= e($avatar) ?>" alt="" width="84" height="84" loading="lazy"><span class="vip-badge">VIP <?= $n ?></span></span>
                    <span class="<?= e(Vip::frameClass($n)) ?>"><span class="vip-badge vip-badge--inline">VIP <?= $n ?></span></span>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
    <form method="post" action="/admin/vip" class="card admin-form form" data-vip-form>
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('vip.admin_hint', ['max' => Vip::MAX_DISCOUNT])) ?></p>

        <fieldset class="vip-fill">
            <legend class="field__label"><?= e(t('vip.fill_title')) ?></legend>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_from')) ?></span><input class="input" type="number" min="1" max="<?= Vip::MAX_LEVEL ?>" value="21" data-fill-from></label>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_step')) ?></span><input class="input" type="number" min="1" value="5000" data-fill-step></label>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_growth')) ?></span><input class="input" type="number" min="0" max="50" step="0.1" value="0" data-fill-growth></label>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_discount')) ?></span><input class="input" type="number" min="0" max="<?= Vip::MAX_DISCOUNT ?>" value="<?= Vip::MAX_DISCOUNT ?>" data-fill-discount></label>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_chest')) ?></span><input class="input" type="number" min="0" placeholder="—" data-fill-chest></label>
            <label class="field"><span class="field__label"><?= e(t('vip.fill_chest_cap')) ?></span><input class="input" type="number" min="0" placeholder="—" data-fill-chest-cap></label>
            <button type="button" class="btn btn--ghost" data-vip-fill><?= e(t('vip.fill_btn')) ?></button>
            <p class="field__hint"><?= e(t('vip.fill_hint')) ?> <?= e(t('vip.fill_chest_note')) ?></p>
        </fieldset>

        <?= \Sam\Core\View::partial('reward_fill', ['scope' => 'vip', 'rows' => Vip::MAX_LEVEL]) ?>
        <div class="bp-edit vip-edit" role="table">
            <div class="bp-edit__row vip-edit__row bp-edit__row--head" role="row">
                <span>VIP</span><span><?= e(t('vip.f_at')) ?></span><span><?= e(t('vip.f_discount')) ?></span><span title="<?= e(t('vip.chest_hint')) ?>"><?= e(t('vip.f_chest')) ?></span>
                <?php for ($k = 0; $k < Vip::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php for ($i = 0; $i < Vip::MAX_LEVEL; $i++): $lv = $levels[$i] ?? null; ?>
                <div class="bp-edit__row vip-edit__row" role="row" data-vip-row>
                    <span class="bp-edit__n"><?= $i + 1 ?></span>
                    <input class="input" type="number" min="1" name="levels[<?= $i ?>][at]" value="<?= $lv !== null ? (int) $lv['at'] : '' ?>" placeholder="GC" data-vip-at>
                    <input class="input" type="number" min="0" max="<?= Vip::MAX_DISCOUNT ?>" name="levels[<?= $i ?>][discount]" value="<?= $lv !== null ? (int) $lv['discount'] : '' ?>" placeholder="%" data-vip-discount>
                    <input class="input" type="number" min="0" name="levels[<?= $i ?>][chest]" value="<?= isset($lv['chest']) ? (int) $lv['chest'] : '' ?>" placeholder="<?= ($i + 1) * (int) \Sam\Core\Config::get('cases.vip_per_level', 100) ?>" title="<?= e(t('vip.chest_hint')) ?>" data-vip-chest>
                    <?php for ($k = 0; $k < Vip::MAX_REWARDS; $k++): ?><?= $rewardFields($i, $k, $lv['rewards'][$k] ?? null) ?><?php endfor; ?>
                </div>
            <?php endfor; ?>
        </div>
        <p class="field__hint"><?= e(t('vip.levels_hint')) ?></p>
        <datalist id="vip-items">
            <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>" data-rarity="<?= e((string) $it['rarity']) ?>" <?= (int) $it['is_visible_in_inventory'] === 1 ? '' : 'data-hidden' ?>></option><?php endforeach; ?>
        </datalist>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
