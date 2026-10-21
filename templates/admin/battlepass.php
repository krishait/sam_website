<?php
use Sam\Core\Lang;

$levels = $s['levels'];
$rows = max(count($levels) + 3, 20); // at least 20 slots; empty rows are ignored on save
// "123 · Назва / Name / Название": the list is searchable by ID or by the name in any language (the save reads the ID).
$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (int $i, string $track, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $k => $label) {
        $opts .= '<option value="' . $k . '"' . ($type === $k ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "levels[$i][$track]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('bp.' . $track)) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="bp-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('bp.admin_title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('bp.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/battlepass" class="card admin-form form" data-bp-form>
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('bp.admin_hint')) ?></p>
        <label class="check"><input type="checkbox" name="enabled" value="1" <?= $s['enabled'] ? 'checked' : '' ?>> <span><?= e(t('bp.enabled')) ?></span></label>
        <div class="form-grid">
            <?php foreach (['xp_checkin', 'xp_case', 'xp_shop', 'paid_threshold'] as $k): ?>
                <label class="field"><span class="field__label"><?= e(t('bp.f_' . $k)) ?></span>
                    <input class="input" type="number" min="0" name="<?= $k ?>" value="<?= (int) $s[$k] ?>"></label>
            <?php endforeach; ?>
        </div>

        <div class="bp-edit" role="table">
            <div class="bp-edit__row bp-edit__row--head" role="row">
                <span>#</span><span><?= e(t('bp.f_level_xp')) ?></span><span><?= e(t('bp.free')) ?></span><span><?= e(t('bp.paid')) ?></span>
            </div>
            <?php for ($i = 0; $i < $rows; $i++): $lv = $levels[$i] ?? null; ?>
                <div class="bp-edit__row" role="row">
                    <span class="bp-edit__n"><?= $i + 1 ?></span>
                    <input class="input" type="number" min="0" name="levels[<?= $i ?>][xp]" value="<?= $lv !== null ? (int) $lv['xp'] : '' ?>" placeholder="XP">
                    <?= $rewardFields($i, 'free', $lv['free'] ?? null) ?>
                    <?= $rewardFields($i, 'paid', $lv['paid'] ?? null) ?>
                </div>
            <?php endfor; ?>
        </div>
        <p class="field__hint"><?= e(t('bp.levels_hint')) ?></p>
        <datalist id="bp-items">
            <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>" data-rarity="<?= e((string) $it['rarity']) ?>" <?= (int) $it['is_visible_in_inventory'] === 1 ? '' : 'data-hidden' ?>></option><?php endforeach; ?>
        </datalist>
        <div class="bp-edit__actions">
            <button type="button" class="btn btn--ghost" data-bp-random title="<?= e(t('bp.random_hint')) ?>">&#127922; <?= e(t('bp.random')) ?></button>
            <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
        </div>
        <p class="field__hint" data-bp-random-note hidden><?= e(t('bp.random_note')) ?></p>
    </form>
</div>
