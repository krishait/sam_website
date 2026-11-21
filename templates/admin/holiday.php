<?php
/** Admin → Святковий календар: the holiday (name, look, dates), the gift of each day, buy-back price, grand prize. */
use Sam\Domain\HolidayCalendar;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $name, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('rrew.reward')) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="hcal-items" autocomplete="off">'
        . '</div>';
};
$s = $settings;
$len = HolidayCalendar::length();
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('hcal.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('hcal.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('hcal.not_ready')) ?></span></div>
    <?php elseif (HolidayCalendar::active()): ?>
        <div class="alert alert--info"><span>&#10004; <?= e(t('hcal.running', ['day' => HolidayCalendar::today(), 'of' => $len, 'a' => $stats['accounts'], 'g' => $stats['gifts'], 'b' => $stats['bought'], 'p' => $stats['paid'], 'gr' => $stats['grand']])) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/holiday" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $s['on'] ? 'checked' : '' ?>> <span><?= e(t('hcal.on')) ?></span></label>
        <div class="form-grid">
            <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                <label class="field"><span class="field__label"><?= e(t('hcal.title_field')) ?> (<?= $lbl ?>)</span><input class="input" type="text" name="title_<?= $l ?>" value="<?= e($s['titles'][$l]) ?>" maxlength="60" <?= $l === 'uk' ? 'required' : '' ?> placeholder="<?= e(t('hcal.title_ph')) ?>"></label>
            <?php endforeach; ?>
        </div>
        <div class="form-grid">
            <label class="field"><span class="field__label"><?= e(t('hcal.theme')) ?></span>
                <select class="input input--select" name="theme"><?php foreach (HolidayCalendar::THEMES as $th => $ic): ?><option value="<?= $th ?>" <?= $s['theme'] === $th ? 'selected' : '' ?>><?= $ic ?> <?= e(t('hcal.theme_' . $th)) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('hcal.start')) ?></span><input class="input" type="date" name="start" value="<?= e($s['start']) ?>" required></label>
            <label class="field"><span class="field__label"><?= e(t('hcal.end')) ?></span><input class="input" type="date" name="end" value="<?= e($s['end']) ?>" required></label>
            <label class="field"><span class="field__label"><?= e(t('hcal.price')) ?></span><input class="input" type="number" min="0" name="price" value="<?= (int) $s['price'] ?>"></label>
        </div>
        <span class="field__label"><?= e(t('hcal.default')) ?></span>
        <?= $rewardFields('default', $s['default']) ?>
        <details class="cal-days" <?= $s['days'] ? 'open' : '' ?>>
            <summary class="field__label"><?= e(t('hcal.days_own')) ?> (<?= count($s['days']) ?>)</summary>
            <div class="cal-days__grid">
                <?php for ($d = 1; $d <= HolidayCalendar::MAX_DAYS; $d++): ?>
                    <div class="cal-days__row"><span class="cal-days__n"><?= $d ?></span><?= $rewardFields('days[' . $d . ']', $s['days'][$d] ?? null) ?></div>
                <?php endfor; ?>
            </div>
        </details>
        <span class="field__label"><?= e(t('hcal.grand')) ?></span>
        <div class="rrew-edit__row">
            <label class="field rrew-edit__to"><span class="field__label"><?= e(t('hcal.grand_days')) ?></span><input class="input" type="number" min="0" max="<?= HolidayCalendar::MAX_DAYS ?>" name="grand_days" value="<?= $s['grand_days'] ?: '' ?>" placeholder="<?= e(t('hcal.all')) ?>"></label>
            <?= $rewardFields('grand', $s['grand']) ?>
        </div>
        <datalist id="hcal-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('hcal.admin_rules', ['n' => HolidayCalendar::MAX_DAYS])) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
