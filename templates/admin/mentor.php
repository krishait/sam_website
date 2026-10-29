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
            <?php foreach (['mentor_level' => 1000, 'student_max_level' => 1000, 'mentor_power' => 2000000000, 'student_max_power' => 2000000000, 'max_students' => 50, 'days' => 365, 'claim_days' => 30] as $k => $max): ?>
                <label class="field"><span class="field__label"><?= e(t('mentor.' . $k)) ?></span>
                    <input class="input" type="number" min="<?= in_array($k, ['claim_days', 'mentor_power', 'student_max_power'], true) ? 0 : 1 ?>" max="<?= $max ?>" name="<?= $k ?>" value="<?= (int) $settings[$k] ?>"></label>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('mentor.power_hint', ['ml' => $settings['mentor_level'], 'mp' => ($mp = Mentorship::medianPower($settings['mentor_level'])) > 0 ? number($mp) : '—', 'sl' => $settings['student_max_level'], 'sp' => ($sp = Mentorship::medianPower($settings['student_max_level'])) > 0 ? number($sp) : '—'])) ?></p>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row mentor-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('mentor.milestone')) ?></span>
                <?php for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><span><?= e(t('mentor.side_mentor')) ?> <?= $k + 1 ?></span><?php endfor; ?>
                <?php for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><span><?= e(t('mentor.side_student')) ?> <?= $k + 1 ?></span><?php endfor; ?>
            </div>
            <?php foreach ($rows as $i => $ms): ?>
                <div class="bp-edit__row mentor-edit__row" role="row">
                    <span class="mentor-edit__stage">
                        <input class="input" type="number" min="0" name="milestones[<?= $i ?>][level]" value="<?= e(!empty($ms['level']) ? (string) $ms['level'] : '') ?>" placeholder="<?= e(t('cabinet.level')) ?>" aria-label="<?= e(t('mentor.milestone')) ?>">
                        <input class="input" type="number" min="0" name="milestones[<?= $i ?>][power]" value="<?= e(!empty($ms['power']) ? (string) $ms['power'] : '') ?>" placeholder="<?= e(t('mentor.stage_power_ph') . (!empty($ms['level']) && ($med = Mentorship::medianPower((int) $ms['level'])) > 0 ? ' ~' . number($med) : '')) ?>" aria-label="<?= e(t('mentor.power')) ?>">
                    </span>
                    <?php foreach (['mentor', 'student'] as $side): for ($k = 0; $k < Mentorship::MAX_REWARDS; $k++): ?><?= $rewardFields("milestones[$i][$side][$k]", $ms[$side][$k] ?? null) ?><?php endfor; endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <datalist id="mentor-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('mentor.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php if (!$hasReview): ?>
        <div class="alert alert--warn"><span><?= e(t('mentor.no_review_sql')) ?></span></div>
    <?php endif; ?>
    <h2 class="page-title page-title--sub"><?= e(t('mentor.active_list')) ?></h2>
    <?php if (!$list): ?><p class="muted">—</p><?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th>#</th><th><?= e(t('mentor.side_mentor')) ?></th><th><?= e(t('mentor.side_student')) ?></th><th><?= e(t('cabinet.level')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th><?= e(t('topup.h_date')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($list as $x): ?>
                    <tr>
                        <td><?= (int) $x['id'] ?></td>
                        <td><a href="/admin/users/<?= (int) $x['mentor_user_id'] ?>"><?= e((string) $x['mentor_login']) ?></a> · <?= e($x['mentor_name']) ?> <a class="muted" href="/admin/mentor?ban=<?= e(rawurlencode((string) $x['mentor_login'])) ?>#bans"><?= e(t('mentor.ban_short')) ?></a></td>
                        <td><a href="/admin/users/<?= (int) $x['student_user_id'] ?>"><?= e((string) $x['student_login']) ?></a> · <?= e($x['student_name']) ?></td>
                        <td><?= (int) $x['start_level'] ?> → <?= (int) $x['level'] ?><br><small class="muted"><?= e(t('mentor.power') . ' ' . number((int) $x['power'])) ?></small></td>
                        <td><?= e(t('mentor.st_' . $x['status'])) ?> <?= \Sam\Domain\Mentorship::flagBadges((string) ($x['flag'] ?? '')) ?></td>
                        <td class="nowrap"><?= e((string) $x['created_at']) ?></td>
                        <td><form method="post" action="/admin/mentor/action" class="inline-form" data-confirm="<?= e(t('mentor.cancel_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('mentor.cancel')) ?></button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <h2 class="page-title page-title--sub" id="claims"><?= e(t('mentor.claims')) ?></h2>
    <p class="field__hint"><?= e(t('mentor.claims_hint')) ?></p>
    <?php if (!$claims): ?><p class="muted">—</p><?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th>#</th><th><?= e(t('mentor.who')) ?></th><th><?= e(t('mentor.milestone')) ?></th><th><?= e(t('mentor.after_link')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($claims as $c): $hours = (int) $c['hours_after']; ?>
                    <tr>
                        <td><?= (int) $c['mentorship_id'] ?></td>
                        <td><a href="/admin/users/<?= (int) $c['user_id'] ?>"><?= e((string) $c['username']) ?></a> · <?= e(t('mentor.side_' . $c['side'])) ?> <a class="muted" href="/admin/mentor?ban=<?= e(rawurlencode((string) $c['username'])) ?>#bans"><?= e(t('mentor.ban_short')) ?></a><?= (int) $c['verified'] !== 1 ? ' <span class="badge badge--warn">' . e(t('mentor.unverified')) . '</span>' : '' ?></td>
                        <td><?= e(\Sam\Domain\Mentorship::stageLabel((int) $c['milestone'])) ?> <small class="muted">(<?= e(t('mentor.from_level', ['n' => (int) $c['start_level']])) ?>)</small><br><small class="muted"><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], (array) json_decode((string) $c['rewards'], true)))) ?></small></td>
                        <td class="nowrap"><?= e(t('mentor.hours', ['n' => $hours])) ?><?= $hours < 24 ? ' <span class="badge badge--warn">' . e(t('mentor.fast')) . '</span>' : '' ?><br><small class="muted"><?= e((string) $c['claimed_at']) ?></small></td>
                        <td><?= e(t('mentor.st_' . ($c['status'] === 'given' ? 'given' : $c['status']))) ?> <?= \Sam\Domain\Mentorship::flagBadges((string) $c['flag']) ?><?= $c['reviewed_by'] !== '' ? '<br><small class="muted">' . e($c['reviewed_by']) . '</small>' : '' ?></td>
                        <td class="nowrap"><?php if ($c['status'] === 'review'): foreach (['approve' => 'btn--primary', 'reject' => 'btn--ghost'] as $do => $cls): ?>
                            <form method="post" action="/admin/mentor/action" class="inline-form" data-confirm="<?= e(t('mentor.' . $do . '_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="<?= $do ?>"><input type="hidden" name="id" value="<?= (int) $c['mentorship_id'] ?>"><input type="hidden" name="milestone" value="<?= (int) $c['milestone'] ?>"><input type="hidden" name="side" value="<?= e((string) $c['side']) ?>"><button type="submit" class="btn <?= $cls ?> btn--sm"><?= e(t('mentor.' . $do)) ?></button></form>
                        <?php endforeach; endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <h2 class="page-title page-title--sub" id="bans"><?= e(t('mentor.bans')) ?></h2>
    <?= \Sam\Core\View::partial('mentor_ban_form', ['user' => $banUser]) ?>
    <?php if ($bans): ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('mentor.who')) ?></th><th><?= e(t('mentor.ban_roles')) ?></th><th><?= e(t('mentor.ban_until')) ?></th><th><?= e(t('mentor.ban_reason')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bans as $uid => $b): ?>
                    <tr>
                        <td><a href="/admin/users/<?= (int) $uid ?>"><?= e($b['login'] ?: '#' . $uid) ?></a></td>
                        <td><?= e(implode(', ', array_filter([$b['mentor'] ? t('mentor.side_mentor') : '', $b['student'] ? t('mentor.side_student') : '']))) ?></td>
                        <td class="nowrap"><?= e($b['until'] === null ? t('mentor.ban_forever') : date('d.m.Y H:i', $b['until'])) ?></td>
                        <td><?= e($b['reason']) ?><br><small class="muted"><?= e($b['admin'] . ', ' . date('d.m.Y H:i', $b['at'])) ?></small></td>
                        <td><form method="post" action="/admin/mentor/action" class="inline-form" data-confirm="<?= e(t('mentor.unban_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="unban"><input type="hidden" name="id" value="<?= (int) $uid ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('mentor.unban')) ?></button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
