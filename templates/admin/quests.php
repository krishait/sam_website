<?php
use Sam\Domain\Quests;

// "123 · Назва / Name / Название": searchable by ID or by the name in any language (the save reads the ID), as in the VIP editor.
$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (int|string $i, int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "quests[$i][rewards][$k]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('vip.reward_n', ['n' => $k + 1])) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="quest-items" autocomplete="off">'
        . '</div>';
};
$rows = [...$settings['quests'], ...array_fill(0, 3, null)]; // three empty rows to add quests
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('quest.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('quest.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('quest.not_ready')) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/quests" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('quest.on')) ?></span></label>
        <div class="bp-edit quest-edit" role="table">
            <div class="bp-edit__row quest-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('gbonus.on')) ?></span><span><?= e(t('gbonus.period')) ?></span><span><?= e(t('quest.type')) ?></span>
                <span><?= e(t('quest.target')) ?></span><span><?= e(t('quest.xp_col')) ?></span>
                <?php for ($k = 0; $k < Quests::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php foreach ($rows as $i => $q): ?>
                <div class="bp-edit__row quest-edit__row" role="row">
                    <input type="hidden" name="quests[<?= $i ?>][id]" value="<?= e((string) ($q['id'] ?? '')) ?>">
                    <input type="checkbox" name="quests[<?= $i ?>][on]" value="1" <?= !empty($q['on']) ? 'checked' : '' ?> aria-label="<?= e(t('gbonus.on')) ?>">
                    <select class="input input--select" name="quests[<?= $i ?>][period]" aria-label="<?= e(t('gbonus.period')) ?>">
                        <?php foreach (['daily', 'weekly', 'monthly'] as $p): ?><option value="<?= $p ?>" <?= ($q['period'] ?? 'daily') === $p ? 'selected' : '' ?>><?= e(t('quest.' . $p)) ?></option><?php endforeach; ?>
                    </select>
                    <select class="input input--select" name="quests[<?= $i ?>][type]" aria-label="<?= e(t('quest.type')) ?>">
                        <option value="none">—</option>
                        <?php foreach (Quests::TYPES as $type => $periods): ?><option value="<?= $type ?>" <?= ($q['type'] ?? '') === $type ? 'selected' : '' ?>><?= e(t('quest.type_' . $type) . ($periods === ['daily'] ? ' (' . t('quest.daily') . ')' : '')) ?></option><?php endforeach; ?>
                    </select>
                    <input class="input" type="number" min="1" name="quests[<?= $i ?>][target]" value="<?= e((string) ($q['target'] ?? 1)) ?>" aria-label="<?= e(t('quest.target')) ?>">
                    <input class="input" type="number" min="0" name="quests[<?= $i ?>][xp]" value="<?= e((string) ($q['xp'] ?? 0)) ?>" aria-label="<?= e(t('quest.xp_col')) ?>">
                    <?php for ($k = 0; $k < Quests::MAX_REWARDS; $k++): ?><?= $rewardFields($i, $k, $q['rewards'][$k] ?? null) ?><?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <datalist id="quest-items">
            <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?>
        </datalist>
        <p class="field__hint"><?= e(t('quest.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="streak" class="page-title page-title--sub"><?= e(t('streak.title')) ?></h2>
    <?php if (!$streakReady): ?>
        <div class="alert alert--warn"><span><?= e(t('streak.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/streak" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $streak['on'] ? 'checked' : '' ?>> <span><?= e(t('streak.on')) ?></span></label>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row streak-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('streak.day')) ?></span>
                <?php for ($k = 0; $k < \Sam\Domain\LoginStreak::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php foreach ([...$streak['milestones'], ...array_fill(0, 3, null)] as $i => $ms): ?>
                <div class="bp-edit__row streak-edit__row" role="row">
                    <input class="input" type="number" min="0" max="365" name="milestones[<?= $i ?>][day]" value="<?= e((string) ($ms['day'] ?? '')) ?>" aria-label="<?= e(t('streak.day')) ?>">
                    <?php for ($k = 0; $k < \Sam\Domain\LoginStreak::MAX_REWARDS; $k++): ?><?= str_replace('quests[s' . $i . '][rewards]', 'milestones[' . $i . '][rewards]', $rewardFields('s' . $i, $k, $ms['rewards'][$k] ?? null)) ?><?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('streak.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="comeback" class="page-title page-title--sub"><?= e(t('comeback.admin_title')) ?></h2>
    <?php if (!$comebackReady): ?>
        <div class="alert alert--warn"><span><?= e(t('comeback.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/comeback" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $comeback['on'] ? 'checked' : '' ?>> <span><?= e(t('comeback.on')) ?></span></label>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('comeback.window')) ?></span><input class="input" type="number" min="1" max="365" name="window" value="<?= (int) $comeback['window'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('comeback.cooldown')) ?></span><input class="input" type="number" min="0" max="3650" name="cooldown" value="<?= (int) $comeback['cooldown'] ?>"></label>
        </div>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row comeback-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('comeback.away')) ?></span>
                <?php for ($k = 0; $k < \Sam\Domain\Comeback::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php foreach ([...$comeback['tiers'], ...array_fill(0, 2, null)] as $i => $tier): ?>
                <div class="bp-edit__row comeback-edit__row" role="row">
                    <input class="input" type="number" min="0" max="3650" name="tiers[<?= $i ?>][days]" value="<?= e((string) ($tier['days'] ?? '')) ?>" aria-label="<?= e(t('comeback.away')) ?>">
                    <?php for ($k = 0; $k < \Sam\Domain\Comeback::MAX_REWARDS; $k++): ?><?= str_replace('quests[c' . $i . '][rewards]', 'tiers[' . $i . '][rewards]', $rewardFields('c' . $i, $k, $tier['rewards'][$k] ?? null)) ?><?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('comeback.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
<?php $cal = \Sam\Domain\CheckinCalendar::settings(); ?>
    <h2 id="calendar" class="page-title page-title--sub"><?= e(t('cal.admin_title')) ?></h2>
    <?php if (!\Sam\Domain\CheckinCalendar::ready()): ?>
        <div class="alert alert--warn"><span><?= e(t('cal.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/calendar" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $cal['on'] ? 'checked' : '' ?>> <span><?= e(t('cal.on')) ?></span></label>
        <div class="form-grid">
            <label class="field"><span class="field__label"><?= e(t('cal.price')) ?></span><input class="input" type="number" min="0" name="price" value="<?= (int) $cal['price'] ?>"></label>
        </div>
        <span class="field__label"><?= e(t('cal.default')) ?></span>
        <?= str_replace('quests[cd][rewards][0]', 'default', $rewardFields('cd', 0, $cal['default'])) ?>
        <details class="cal-days">
            <summary class="field__label"><?= e(t('cal.days_own')) ?> (<?= count($cal['days']) ?>)</summary>
            <div class="cal-days__grid">
                <?php for ($d = 1; $d <= 31; $d++): ?>
                    <div class="cal-days__row"><span class="cal-days__n"><?= $d ?></span><?= str_replace('quests[cd' . $d . '][rewards][0]', 'days[' . $d . ']', $rewardFields('cd' . $d, 0, $cal['days'][$d] ?? null)) ?></div>
                <?php endfor; ?>
            </div>
        </details>
        <span class="field__label"><?= e(t('cal.bonuses')) ?></span>
        <div class="bp-edit" role="table">
            <?php foreach ([...$cal['bonuses'], ...array_fill(0, 3, null)] as $i => $bn): if ($i >= \Sam\Domain\CheckinCalendar::MAX_BONUSES) { break; } ?>
                <div class="bp-edit__row streak-edit__row" role="row">
                    <input class="input" type="number" min="0" max="31" name="bonuses[<?= $i ?>][days]" value="<?= e((string) ($bn['days'] ?? '')) ?>" aria-label="<?= e(t('cal.days_n')) ?>" placeholder="<?= e(t('cal.days_n')) ?>">
                    <?= str_replace('quests[cb' . $i . '][rewards][0]', 'bonuses[' . $i . '][reward]', $rewardFields('cb' . $i, 0, $bn['reward'] ?? null)) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('cal.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
