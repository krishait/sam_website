<?php
use Sam\Controller\BattlePassController;
use Sam\Domain\Mentorship;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $name, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="mentor-items" autocomplete="off">'
        . '</div>';
};
$rows = [...$settings['milestones'], ...array_fill(0, 2, null)];
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('mentor.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('mentor.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('mentor.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/mentor" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('mentor.on')) ?></span></label>
        <div class="form--inline">
            <?php foreach (['mentor_level' => 1000, 'student_max_level' => 1000, 'max_students' => 50, 'days' => 365] as $k => $max): ?>
                <label class="field"><span class="field__label"><?= e(t('mentor.' . $k)) ?></span>
                    <input class="input" type="number" min="1" max="<?= $max ?>" name="<?= $k ?>" value="<?= (int) $settings[$k] ?>"></label>
            <?php endforeach; ?>
        </div>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row mentor-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('mentor.milestone')) ?></span>
                <?php for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><span><?= e(t('mentor.side_mentor')) ?> <?= $k + 1 ?></span><?php endfor; ?>
                <?php for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><span><?= e(t('mentor.side_student')) ?> <?= $k + 1 ?></span><?php endfor; ?>
            </div>
            <?php foreach ($rows as $i => $ms): ?>
                <div class="bp-edit__row mentor-edit__row" role="row">
                    <input class="input" type="number" min="0" name="milestones[<?= $i ?>][level]" value="<?= e((string) ($ms['level'] ?? '')) ?>" placeholder="<?= e(t('cabinet.level')) ?>" aria-label="<?= e(t('mentor.milestone')) ?>">
                    <?php foreach (['mentor', 'student'] as $side): for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><?= $rewardFields("milestones[$i][$side][$k]", $ms[$side][$k] ?? null) ?><?php endfor; endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <datalist id="mentor-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('mentor.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 class="page-title page-title--sub"><?= e(t('mentor.active_list')) ?></h2>
    <?php if (!$list): ?><p class="muted">—</p><?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th>#</th><th><?= e(t('mentor.side_mentor')) ?></th><th><?= e(t('mentor.side_student')) ?></th><th><?= e(t('cabinet.level')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th><?= e(t('topup.h_date')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($list as $x): ?>
                    <tr>
                        <td><?= (int) $x['id'] ?></td>
                        <td><a href="/admin/users/<?= (int) $x['mentor_user_id'] ?>"><?= e((string) $x['mentor_login']) ?></a> · <?= e($x['mentor_name']) ?></td>
                        <td><a href="/admin/users/<?= (int) $x['student_user_id'] ?>"><?= e((string) $x['student_login']) ?></a> · <?= e($x['student_name']) ?></td>
                        <td><?= (int) $x['start_level'] ?> → <?= (int) $x['level'] ?></td>
                        <td><?= e(t('mentor.st_' . $x['status'])) ?></td>
                        <td class="nowrap"><?= e((string) $x['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
