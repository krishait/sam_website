<?php
/** Admin → Модератори: the daily moderator reward and a 30-day report per moderator. */
use Sam\Domain\ModRewards;
use Sam\Repo\UserRepo;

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
            <h1 class="page-title"><?= e(t('modr.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('modr.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('modr.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/moderators" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('modr.on')) ?></span></label>
        <label class="check"><input type="checkbox" name="admins" value="1" <?= $settings['admins'] ? 'checked' : '' ?>> <span><?= e(t('modr.admins')) ?></span></label>
        <label class="field"><span class="field__label"><?= e(t('modr.period')) ?></span><input class="input input--xs" type="number" min="1" max="365" name="period" value="<?= (int) ($settings['period'] ?? 1) ?>">
            <span class="field__hint"><?= e(t('modr.period_hint')) ?></span></label>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row ref-edit__row" role="row">
                <strong><?= e(t('modr.reward')) ?></strong>
                <?php for ($k = 0; $k < ModRewards::MAX_REWARDS; $k++): $r = $settings['rewards'][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="rewards[<?= $k ?>][type]" aria-label="<?= e(t('modr.reward')) ?>"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="rewards[<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="rewards[<?= $k ?>][item]" value="<?= e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="modr-items" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <datalist id="modr-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('modr.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 class="page-title page-title--sub"><?= e(t('modr.report', ['n' => ModRewards::REPORT_DAYS])) ?></h2>
    <?php if (!$report): ?>
        <div class="empty card"><p><?= e(t('modr.no_moderators')) ?></p></div>
    <?php else: ?>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('modr.who')) ?></th><th class="num"><?= e(t('modr.days')) ?></th><th class="num"><?= e(t('modr.actions')) ?></th><th><?= e(t('modr.top_actions')) ?></th><th><?= e(t('modr.last_seen')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($report as $m): ?>
                <tr>
                    <td><a href="/admin/users/<?= (int) $m['id'] ?>"><?= e((string) ($m['realName'] ?: $m['username'])) ?></a> <small class="muted"><?= e(t((int) $m['usertype'] === UserRepo::ROLE_ADMIN ? 'modr.role_admin' : ((int) $m['usertype'] === UserRepo::ROLE_MODERATOR ? 'modr.role_moderator' : 'modr.role_former'))) ?></small></td>
                    <td class="num"><?= (int) $m['days'] ?> / <?= ModRewards::REPORT_DAYS ?><?php if ($m['last_claim']): ?><br><small class="muted"><?= ltime(strtotime((string) $m['last_claim']), 'd.m') ?></small><?php endif; ?></td>
                    <td class="num"><?= (int) $m['actions'] ?></td>
                    <td><small><?= e(implode(', ', array_map(static fn ($a, $n) => $a . ' ×' . $n, array_keys(array_slice($m['by_action'], 0, 6, true)), array_slice($m['by_action'], 0, 6, true)))) ?: '—' ?></small></td>
                    <td class="nowrap"><?= $m['last_seen'] ? ltime(strtotime((string) $m['last_seen']), 'd.m.Y H:i') : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="field__hint"><?= e(t('modr.report_hint')) ?></p>
    <?php endif; ?>
</div>
