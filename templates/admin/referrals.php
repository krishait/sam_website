<?php
use Sam\Domain\Referrals;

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
        . '<select class="input input--select" name="' . $name . '[type]">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="ref-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('ref.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('ref.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('ref.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/referrals" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('ref.on')) ?></span></label>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('ref.level')) ?></span><input class="input" type="number" min="1" max="1000" name="level" value="<?= (int) $settings['level'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('ref.monthly')) ?></span><input class="input" type="number" min="1" max="1000" name="monthly" value="<?= (int) $settings['monthly'] ?>"></label>
        </div>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('ref.share')) ?></legend>
            <label class="check"><input type="checkbox" name="share_on" value="1" <?= !empty($settings['share_on']) ? 'checked' : '' ?>> <span><?= e(t('ref.share_on')) ?></span></label>
            <div class="form-grid">
                <?php foreach (['share_base' => '0.01', 'share_step' => '0.01', 'share_per' => '1', 'share_max' => '0.01'] as $sk => $step): ?>
                    <label class="field"><span class="field__label"><?= e(t('ref.f_' . $sk)) ?></span><input class="input" type="number" min="0" step="<?= $step ?>" name="<?= $sk ?>" value="<?= e((string) $settings[$sk]) ?>"></label>
                <?php endforeach; ?>
            </div>
            <p class="field__hint"><?= e(t('ref.share_hint')) ?><?= \Sam\Domain\Referrals::shareReady() ? '' : ' ⚠ ' . e(t('ref.share_need_sql')) ?></p>
        </fieldset>
        <div>
        </div>
        <?php foreach (['referrer', 'friend'] as $side): ?>
            <div class="bp-edit" role="table">
                <div class="bp-edit__row ref-edit__row" role="row">
                    <strong><?= e(t('ref.side_' . $side)) ?></strong>
                    <?php for ($k = 0; $k < Referrals::MAX_REWARDS; $k++): ?><?= $rewardFields("{$side}[$k]", $settings[$side][$k] ?? null) ?><?php endfor; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <datalist id="ref-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('ref.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="list" class="page-title page-title--sub"><?= e(t('ref.list')) ?></h2>
    <?php if (!$list): ?><p class="muted">—</p><?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('ref.side_referrer')) ?></th><th><?= e(t('ref.side_friend')) ?></th><th><?= e(t('cabinet.level')) ?></th><th>IP</th><th><?= e(t('ref.claims')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($list as $x): $sus = (int) $x['suspicious'] === 1; ?>
                    <tr class="<?= $sus ? 'muted' : '' ?>">
                        <td class="nowrap"><?= e((string) $x['created_at']) ?></td>
                        <td><a href="/admin/users/<?= (int) $x['referrer_id'] ?>"><?= e((string) $x['referrer_login']) ?></a></td>
                        <td><a href="/admin/users/<?= (int) $x['referred_id'] ?>"><?= e((string) $x['friend_login']) ?></a></td>
                        <td><?= (int) $x['level'] ?></td>
                        <td><?= e((string) $x['ip']) ?><?= $sus ? ' <span class="badge badge--warn">' . e(t('ref.suspicious_short')) . '</span>' : '' ?></td>
                        <td><?= (int) $x['claims'] ?>/2</td>
                        <td><form method="post" action="/admin/referrals" class="inline-form"><?= csrf_field() ?><input type="hidden" name="friend" value="<?= (int) $x['referred_id'] ?>"><input type="hidden" name="suspicious" value="<?= $sus ? '0' : '1' ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t($sus ? 'ref.unmark' : 'ref.mark')) ?></button></form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
