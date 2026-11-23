<?php
/** Admin → Колесо фортуни: free / paid spins, sectors with rewards and weights. */
use Sam\Domain\Wheel;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$s = $settings;
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('wheel.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('wheel.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('rrew.not_ready')) ?></span></div>
    <?php else: ?>
        <p class="muted"><?= e(t('wheel.today', ['s' => number($today['spins']), 'a' => number($today['accounts']), 'p' => number($today['paid'])])) ?> · <a href="/wheel"><?= e(t('wheel.title')) ?> &rarr;</a></p>
    <?php endif; ?>
    <form method="post" action="/admin/wheel" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $s['on'] ? 'checked' : '' ?>> <span><?= e(t('wheel.on')) ?></span></label>
        <div class="form-grid">
            <label class="field"><span class="field__label"><?= e(t('wheel.free')) ?></span><input class="input" type="number" min="0" max="10" name="free" value="<?= (int) $s['free'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('wheel.price')) ?></span><input class="input" type="number" min="0" name="price" value="<?= (int) $s['price'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('wheel.paid_limit')) ?></span><input class="input" type="number" min="0" max="1000" name="paid_limit" value="<?= (int) $s['paid_limit'] ?>"></label>
        </div>
        <span class="field__label"><?= e(t('wheel.sectors')) ?></span>
        <?php for ($i = 0; $i < Wheel::MAX_SECTORS; $i++): $x = $s['sectors'][$i] ?? null; $rw = $x['reward'] ?? null; $type = $rw['type'] ?? 'none'; ?>
            <div class="rrew-edit__row">
                <span class="cal-days__n"><?= $i + 1 ?></span>
                <div class="bp-edit__reward">
                    <select class="input input--select" name="sectors[<?= $i ?>][reward][type]" aria-label="<?= e(t('wheel.sector_n', ['n' => $i + 1])) ?>">
                        <?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($key === 'none' ? t('wheel.empty') : $label) ?></option><?php endforeach; ?>
                    </select>
                    <input class="input" type="number" min="1" name="sectors[<?= $i ?>][reward][amount]" value="<?= e((string) ($rw['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                    <input class="input" type="text" name="sectors[<?= $i ?>][reward][item]" value="<?= e(isset($rw['item']) ? ($itemLabel[(int) $rw['item']] ?? (string) $rw['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="wheel-items" autocomplete="off">
                </div>
                <label class="field rrew-edit__to"><span class="field__label"><?= e(t('event.weight')) ?><?= $x !== null ? ' · ' . e((string) $chances[$i]) . '%' : '' ?></span>
                    <input class="input" type="number" min="0" name="sectors[<?= $i ?>][weight]" value="<?= e((string) ($x['weight'] ?? '')) ?>"></label>
            </div>
        <?php endfor; ?>
        <datalist id="wheel-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('wheel.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
