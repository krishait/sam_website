<?php
/**
 * Reward autofill with settings (Admin → Бойовий пропуск / VIP), filled by app.js ([data-reward-fill]); nothing is saved
 * until the form is. The last settings are kept in the browser.
 * @var string $scope bp|vip
 * @var int $rows how many level rows the form has
 */
$isBp = $scope === 'bp';
$coinTypes = array_filter(reward_options(), static fn ($k) => $k === 'coins' || str_starts_with((string) $k, 'bcoins'), ARRAY_FILTER_USE_KEY);
$rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];
$num = static fn (string $p, int|float $v, string $label, string $min = '0', string $step = '1') => '<label class="field"><span class="field__label">' . e($label)
    . '</span><input class="input" type="number" min="' . $min . '" step="' . $step . '" value="' . $v . '" data-p="' . $p . '"></label>';
$rarityBox = static function (string $p, array $on) use ($rarities): string {
    $out = '';
    foreach ($rarities as $r) {
        $out .= '<label class="check rf__rar"><input type="checkbox" value="' . $r . '" data-p="' . $p . '"' . (in_array($r, $on, true) ? ' checked' : '') . '> <span class="rarity--' . $r . '">' . e(t('rarity.' . $r)) . '</span></label>';
    }
    return $out;
};
?>
<details class="card reward-fill" data-reward-fill="<?= e($scope) ?>" data-rows="<?= (int) $rows ?>">
    <summary class="field__label">&#127922; <?= e(t('rfill.title')) ?></summary>
    <div class="rf__grid">
        <?= $num('from', 1, t('rfill.from'), '1') ?>
        <?= $num('to', $isBp ? min(20, $rows) : $rows, t('rfill.to'), '1') ?>
        <?php if ($isBp): ?><?= $num('xp', 60, t('rfill.xp'), '1') ?><?php endif; ?>
        <label class="field"><span class="field__label"><?= e(t('rfill.coin_type')) ?></span>
            <select class="input input--select" data-p="coin_type"><?php foreach ($coinTypes as $k => $label): ?><option value="<?= e((string) $k) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
        <?= $num('coin_base', $isBp ? 20 : 100, t('rfill.coin_base'), '1') ?>
        <?= $num('coin_step', $isBp ? 15 : 50, t('rfill.coin_step')) ?>
        <?= $num('coin_growth', 0, t('rfill.coin_growth'), '0', '0.5') ?>
        <?= $num('item_every', $isBp ? 2 : 1, t('rfill.item_every')) ?>
        <?= $num('qty_min', 1, t('rfill.qty_min'), '1') ?>
        <?= $num('qty_max', 2, t('rfill.qty_max'), '1') ?>
        <?= $num('prem_every', $isBp ? 5 : 10, t('rfill.prem_every')) ?>
        <?= $num('prem_days', 1, t('rfill.prem_days'), '1') ?>
        <?php if ($isBp): ?>
            <?= $num('paid_mult', 3, t('rfill.paid_mult'), '1', '0.5') ?>
            <?= $num('paid_prem_days', 3, t('rfill.paid_prem_days'), '1') ?>
        <?php endif; ?>
    </div>
    <div class="rf__rars"><span class="field__label"><?= e($isBp ? t('rfill.rar_free') : t('rfill.rar')) ?></span><?= $rarityBox('rar', ['common', 'uncommon', 'rare']) ?></div>
    <?php if ($isBp): ?><div class="rf__rars"><span class="field__label"><?= e(t('rfill.rar_paid')) ?></span><?= $rarityBox('rar_paid', ['epic', 'legendary', 'mythic', 'overlord']) ?></div><?php endif; ?>
    <label class="check"><input type="checkbox" data-p="only_empty" <?= $isBp ? '' : 'checked' ?>> <span><?= e(t('rfill.only_empty')) ?></span></label>
    <p class="field__hint"><?= e(t($isBp ? 'rfill.hint_bp' : 'rfill.hint_vip')) ?></p>
    <div class="form--inline"><button type="button" class="btn btn--ghost" data-rf-run>&#127922; <?= e(t('rfill.run')) ?></button></div>
    <p class="field__hint" data-rf-note hidden><?= e(t('bp.random_note')) ?></p>
</details>
