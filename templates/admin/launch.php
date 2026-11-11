<?php
use Sam\Controller\BattlePassController;
use Sam\Domain\ServerLaunch;

// "123 · Назва / Name / Название" as in the quests / VIP editors (the save reads the leading ID).
$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "rewards[$k]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('vip.reward_n', ['n' => $k + 1])) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="launch-items" autocomplete="off">'
        . '</div>';
};
$isNew = $c === null;
$langNames = ['uk' => 'Українська', 'en' => 'English', 'ru' => 'Русский'];
$phaseLabel = static fn (array $x): string => t('launch.phase_' . ServerLaunch::phase($x));
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('launch.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('launch.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('launch.not_ready')) ?></span></div>
    <?php else: ?>

    <section class="card admin-box">
        <div class="admin-box__head">
            <h2 class="admin-box__title"><?= e(t('launch.campaigns')) ?></h2>
            <a class="btn btn--ghost btn--sm" href="/admin/launch?id=new">+ <?= e(t('launch.new')) ?></a>
        </div>
        <?php if ($list === []): ?>
            <p class="muted"><?= e(t('launch.none')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead><tr><th>#</th><th><?= e(t('launch.f_server_name')) ?></th><th><?= e(t('launch.f_launch_at')) ?></th><th><?= e(t('launch.state')) ?></th><th><?= e(t('launch.regs')) ?></th><th><?= e(t('launch.claims')) ?></th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($list as $x): ?>
                            <tr<?= $c !== null && $x['id'] === $c['id'] ? ' class="is-current"' : '' ?>>
                                <td><?= $x['id'] ?></td>
                                <td><a href="/admin/launch?id=<?= $x['id'] ?>"><?= e($x['server_name']) ?></a></td>
                                <td><?= ltime($x['launch_at']) ?></td>
                                <td><?= $x['active'] ? '<span class="badge badge--ok">' . e(t('launch.active')) . '</span> ' : '<span class="muted">' . e(t('launch.inactive')) . '</span> ' ?><span class="muted"><?= e($phaseLabel($x)) ?></span></td>
                                <td><?= e(number($x['preregs'])) ?></td>
                                <td><?= e(number($x['claims'])) ?></td>
                                <td><a class="btn btn--ghost btn--sm" href="/admin/launch/<?= $x['id'] ?>/csv">CSV</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <form method="post" action="/admin/launch" class="card admin-form form" id="edit">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $isNew ? 0 : $c['id'] ?>">
        <h2 class="admin-box__title"><?= e($isNew ? t('launch.new') : t('launch.edit', ['n' => $c['id']])) ?></h2>
        <label class="check"><input type="checkbox" name="active" value="1" <?= !$isNew && $c['active'] ? 'checked' : '' ?>> <span><?= e(t('launch.f_active')) ?></span></label>
        <div class="form-grid">
            <label class="field"><span class="field__label"><?= e(t('launch.f_server_name')) ?></span>
                <input class="input" name="server_name" maxlength="64" required value="<?= e($c['server_name'] ?? '') ?>" placeholder="S6 Aurora"></label>
            <label class="field"><span class="field__label"><?= e(t('launch.f_launch_at')) ?> (<?= e(t('time.server')) ?>)</span>
                <input class="input" type="datetime-local" name="launch_at" required value="<?= e(ServerLaunch::formatTime($c['launch_at'] ?? null)) ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('launch.f_claim_until')) ?></span>
                <input class="input" type="datetime-local" name="claim_until" value="<?= e(ServerLaunch::formatTime($c['claim_until'] ?? null)) ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('launch.f_target')) ?></span>
                <select class="input input--select" name="target_server">
                    <option value=""><?= e(t('launch.target_none')) ?></option>
                    <?php foreach ($servers as $sid => $sname): ?>
                        <option value="<?= (int) $sid ?>" <?= ($c['target_server'] ?? null) === (int) $sid ? 'selected' : '' ?>><?= e($sname) ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>
        <p class="field__hint"><?= e(t('launch.target_hint')) ?></p>
        <?php foreach (ServerLaunch::LANGS as $l): ?>
            <fieldset class="send-block">
                <legend class="field__label"><?= e($langNames[$l]) ?></legend>
                <label class="field"><span class="field__label"><?= e(t('launch.f_title')) ?></span>
                    <input class="input" name="title[<?= $l ?>]" maxlength="120" value="<?= e($c['texts']['title'][$l] ?? '') ?>" placeholder="<?= e(t('launch.default_title', ['server' => $c['server_name'] ?? '…'])) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('launch.f_text')) ?></span>
                    <textarea class="input" name="text[<?= $l ?>]" rows="3" maxlength="1000"><?= e($c['texts']['text'][$l] ?? '') ?></textarea></label>
            </fieldset>
        <?php endforeach; ?>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('launch.bonus')) ?></legend>
            <div class="launch-edit">
                <?php for ($k = 0; $k < ServerLaunch::MAX_REWARDS; $k++): ?><?= $rewardFields($k, $c['rewards'][$k] ?? null) ?><?php endfor; ?>
            </div>
            <datalist id="launch-items">
                <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?>
            </datalist>
            <p class="field__hint"><?= e(t('launch.rewards_hint')) ?></p>
        </fieldset>
        <label class="check"><input type="checkbox" name="show_count" value="1" <?= $isNew || $c['show_count'] ? 'checked' : '' ?>> <span><?= e(t('launch.f_show_count')) ?></span></label>
        <label class="check"><input type="checkbox" name="email" value="1" <?= !$isNew && $c['email'] ? 'checked' : '' ?>> <span><?= e(t('launch.f_email')) ?></span></label>
        <p class="field__hint"><?= e(t('launch.email_hint')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php if (!$isNew): ?>
        <section class="card admin-box" id="image">
            <h2 class="admin-box__title"><?= e(t('launch.image')) ?></h2>
            <p class="muted"><?= e(t('launch.image_hint')) ?></p>
            <?php if (($img = ServerLaunch::imageUrl($c)) !== ''): ?>
                <img class="launch-admin__img" src="<?= e($img) ?>" alt="" width="480" height="180">
                <form method="post" action="/admin/launch/image" class="form--inline"><?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $c['id'] ?>"><input type="hidden" name="do" value="remove">
                    <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('launch.image_remove')) ?></button></form>
            <?php endif; ?>
            <form method="post" action="/admin/launch/image" enctype="multipart/form-data" class="form--inline"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $c['id'] ?>"><input type="hidden" name="do" value="upload">
                <input class="input" type="file" name="image" accept="image/png,image/jpeg,image/webp" required>
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('launch.image_upload')) ?></button></form>
        </section>

        <section class="card admin-box" id="regs">
            <div class="admin-box__head">
                <h2 class="admin-box__title"><?= e(t('launch.regs')) ?>: <?= e(number($regCount)) ?></h2>
                <a class="btn btn--ghost btn--sm" href="/admin/launch/<?= $c['id'] ?>/csv"><?= e(t('launch.csv')) ?></a>
            </div>
            <p class="muted"><?= e(t('launch.ip_hint', ['n' => ServerLaunch::IP_FLAG])) ?></p>
            <?php if ($regs === []): ?>
                <p class="muted"><?= e(t('launch.no_regs')) ?></p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact">
                        <thead><tr><th><?= e(t('launch.col_user')) ?></th><th>Email</th><th>IP</th><th><?= e(t('launch.col_date')) ?></th><th><?= e(t('launch.col_notified')) ?></th><th><?= e(t('launch.col_claimed')) ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($regs as $r): $flag = (int) $r['ip_n'] >= ServerLaunch::IP_FLAG; ?>
                                <tr<?= $flag ? ' class="is-flagged"' : '' ?>>
                                    <td><a href="/admin/users/<?= (int) $r['user_id'] ?>"><?= e((string) ($r['username'] ?? '#' . $r['user_id'])) ?></a></td>
                                    <td><?= e((string) ($r['email'] ?? '')) ?><?= (int) ($r['verified'] ?? 0) === 1 ? '' : ' <span class="badge badge--warn">' . e(t('launch.unverified')) . '</span>' ?></td>
                                    <td><?= e($r['ip']) ?><?= $flag ? ' <span class="badge badge--danger" title="' . e(t('launch.same_ip')) . '">IP &times;' . (int) $r['ip_n'] . '</span>' : '' ?></td>
                                    <td><?= ltime($r['created_at']) ?></td>
                                    <td><?= $r['notified_at'] !== null ? ltime($r['notified_at']) : '—' ?><?= $r['emailed_at'] !== null ? ' &#9993;' : '' ?></td>
                                    <td><?= $r['claimed_at'] !== null ? ltime($r['claimed_at']) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($regCount > count($regs)): ?><p class="muted"><?= e(t('launch.more', ['n' => number($regCount - count($regs))])) ?></p><?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php endif; ?>
</div>
