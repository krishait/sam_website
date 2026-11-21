<?php
/** Admin → Ціль сервера і день народження акаунта: the weekly server goals and the account birthday gifts. */
use Sam\Controller\CommunityRewardController;
use Sam\Core\Config;
use Sam\Domain\AccountBirthday;
use Sam\Domain\ServerGoals;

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
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="cr-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('sgoal.admin_title')) ?></h1>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$goalsReady || !$bdayReady): ?>
        <div class="alert alert--warn"><span><?= e(t('rrew.not_ready')) ?></span></div>
    <?php endif; ?>

    <h2 class="page-title page-title--sub" id="server-goals">&#127757; <?= e(t('sgoal.title')) ?></h2>
    <form method="post" action="/admin/community-rewards/goals" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('sgoal.admin_hint')) ?></p>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $goals['on'] ? 'checked' : '' ?>> <span><?= e(t('sgoal.on')) ?></span></label>
        <?php foreach ([...$goals['goals'], ...array_fill(0, 2, null)] as $i => $g): if ($i >= ServerGoals::MAX_GOALS) { break; } ?>
            <div class="rrew-edit__row">
                <input type="hidden" name="goals[<?= $i ?>][id]" value="<?= e((string) ($g['id'] ?? '')) ?>">
                <label class="check"><input type="checkbox" name="goals[<?= $i ?>][on]" value="1" <?= !empty($g['on']) ? 'checked' : '' ?>> <span><?= e(t('gbonus.on')) ?></span></label>
                <select class="input input--select" name="goals[<?= $i ?>][type]" aria-label="<?= e(t('quest.type')) ?>">
                    <option value="none">—</option>
                    <?php foreach (ServerGoals::TYPES as $type): ?><option value="<?= $type ?>" <?= ($g['type'] ?? '') === $type ? 'selected' : '' ?>><?= e(t('sgoal.t_' . $type)) ?></option><?php endforeach; ?>
                </select>
                <input class="input rrew-edit__to" type="number" min="1" name="goals[<?= $i ?>][target]" value="<?= e((string) ($g['target'] ?? '')) ?>" placeholder="<?= e(t('quest.target')) ?>" aria-label="<?= e(t('quest.target')) ?>">
                <?php for ($k = 0; $k < ServerGoals::MAX_REWARDS; $k++): ?><?= $rewardFields("goals[$i][rewards][$k]", $g['rewards'][$k] ?? null) ?><?php endfor; ?>
            </div>
        <?php endforeach; ?>
        <p class="field__hint"><?= e(t('sgoal.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
    <?php if ($progress): ?>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('sgoal.server')) ?></th><th><?= e(t('sgoal.goal')) ?></th><th><?= e(t('sgoal.progress')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($progress as $server => $list): foreach ($list as $g): ?>
                <tr><td><?= e((string) (Config::get('servers.' . $server) ?? '#' . $server)) ?></td><td><?= e(CommunityRewardController::goalTitle($g)) ?></td>
                    <td><?= e(number($g['progress'])) ?> / <?= e(number($g['target'])) ?> <?= $g['done'] ? '&#10004;' : '' ?></td></tr>
            <?php endforeach; endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>

    <h2 class="page-title page-title--sub" id="birthday">&#127874; <?= e(t('bday.admin_title')) ?></h2>
    <form method="post" action="/admin/community-rewards/birthday" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('bday.admin_hint')) ?></p>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $bday['on'] ? 'checked' : '' ?>> <span><?= e(t('bday.on')) ?></span></label>
        <label class="field rrew-edit__to"><span class="field__label"><?= e(t('bday.days')) ?></span><input class="input" type="number" min="1" max="30" name="days" value="<?= (int) $bday['days'] ?>"></label>
        <?php for ($i = 0; $i < AccountBirthday::MAX_TIERS; $i++): $tier = $bday['tiers'][$i] ?? null; ?>
            <div class="rrew-edit__row">
                <label class="field rrew-edit__to"><span class="field__label"><?= e(t('bday.from')) ?></span>
                    <input class="input" type="number" min="1" max="50" name="tiers[<?= $i ?>][from]" value="<?= e((string) ($tier['from'] ?? '')) ?>"></label>
                <?php for ($k = 0; $k < AccountBirthday::MAX_REWARDS; $k++): ?><?= $rewardFields("tiers[$i][rewards][$k]", $tier['rewards'][$k] ?? null) ?><?php endfor; ?>
            </div>
        <?php endfor; ?>
        <p class="field__hint"><?= e(t('bday.admin_rules')) ?><?php if ($bdayStats): ?> <?= e(t('bday.stats', ['list' => implode(', ', array_map(static fn ($y, $n) => t('bday.years_n', ['n' => $y]) . ': ' . $n, array_keys($bdayStats), $bdayStats))])) ?><?php endif; ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
    <datalist id="cr-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
</div>
