<?php
use Sam\Core\Config;
use Sam\Core\Session;

$servers = array_keys((array) Config::get('iweb', []));
$preview = Session::pull('mass_preview');
$o = static fn (string $k, string $d = '') => Session::old($k) !== '' ? Session::old($k) : $d;
$statusBadge = ['pending' => 'badge', 'in_progress' => 'badge badge--premium', 'completed' => 'badge badge--ok', 'failed' => 'badge badge--warn'];
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('mass.title')) ?></h1>
            <p class="page-sub"><?= e(t('mass.hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <section class="section" id="new">
        <h2 class="section__title"><?= e(t('mass.new')) ?></h2>
        <form method="post" action="/admin/mass-mail" class="card admin-form form">
            <?= csrf_field() ?>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('promo.server')) ?></span>
                    <select class="input input--select input--full" name="server">
                        <?php foreach ($servers as $sid): ?><option value="<?= (int) $sid ?>" <?= (string) $sid === $o('server') ? 'selected' : '' ?>><?= e(Config::get('servers.' . $sid, '#' . $sid)) ?></option><?php endforeach; ?>
                    </select></label>
                <label class="field"><span class="field__label"><?= e(t('mass.min_level')) ?></span><input class="input" type="number" name="min_level" value="<?= e($o('min_level', '0')) ?>" min="0"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.mail_title')) ?></span><input class="input" name="title" value="<?= e($o('title')) ?>" maxlength="60" required></label>
            </div>
            <label class="field"><span class="field__label"><?= e(t('promo.mail_text')) ?></span><textarea class="input" name="body" rows="3" maxlength="500" required><?= e($o('body')) ?></textarea>
                <span class="field__hint"><?= e(t('mass.color_hint')) ?></span></label>

            <h3 class="admin-box__title"><?= e(t('promo.reward')) ?></h3>
            <div class="form-grid">
                <?php for ($i = 0; $i < 5; $i++): ?>
                    <label class="field"><span class="field__label"><?= e(t('mass.item', ['n' => $i + 1])) ?></span>
                        <span class="form--inline">
                            <input class="input" name="item_id[]" placeholder="<?= e(t('admin.item_pick_hint')) ?>" pattern="[0-9]{1,10}" data-item-pick value="<?= e(((array) ($_SESSION['_old_now']['item_id'] ?? []))[$i] ?? '') ?>">
                            <input class="input" type="number" name="item_num[]" placeholder="×" min="0" value="<?= e(((array) ($_SESSION['_old_now']['item_num'] ?? []))[$i] ?? '') ?>">
                        </span></label>
                <?php endfor; ?>
                <label class="field"><span class="field__label"><?= e(t('promo.gold')) ?></span><input class="input" type="number" name="gold" min="0" value="<?= e($o('gold', '0')) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.diamonds')) ?></span><input class="input" type="number" name="ydiamond" min="0" value="<?= e($o('ydiamond', '0')) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.bound_diamonds')) ?></span><input class="input" type="number" name="bdiamond" min="0" value="<?= e($o('bdiamond', '0')) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.exp')) ?></span><input class="input" type="number" name="exp" min="0" value="<?= e($o('exp', '0')) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.vipexp')) ?></span><input class="input" type="number" name="vipexp" min="0" value="<?= e($o('vipexp', '0')) ?>"></label>
            </div>

            <?php if ($preview && (string) $preview['server'] === $o('server')): ?>
                <div class="alert alert--warn">
                    <span><?= e(t('mass.preview', ['n' => number($preview['count'])])) ?></span>
                </div>
                <input type="hidden" name="step" value="confirm">
                <div class="form--inline">
                    <input class="input" name="confirm" placeholder="<?= e(t('mass.type_count', ['n' => $preview['count']])) ?>" autocomplete="off" required>
                    <button type="submit" class="btn btn--primary" data-confirm-click="<?= e(t('admin.sure')) ?>"><?= e(t('mass.start')) ?></button>
                </div>
            <?php else: ?>
                <button type="submit" class="btn btn--primary"><?= e(t('mass.check')) ?></button>
            <?php endif; ?>
        </form>
    </section>

    <section class="section">
        <h2 class="section__title"><?= e(t('mass.jobs')) ?></h2>
        <?php if (!$jobs): ?>
            <div class="empty card"><p><?= e(t('mass.no_jobs')) ?></p></div>
        <?php else: ?>
            <div class="card table-card">
                <table class="table table--compact">
                    <thead><tr><th>#</th><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('promo.server')) ?></th><th><?= e(t('promo.mail_title')) ?></th><th><?= e(t('mass.progress')) ?></th><th><?= e(t('admin.status')) ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($jobs as $j):
                        $pct = (int) $j['total_players'] > 0 ? (int) min(100, round($j['processed_players'] / $j['total_players'] * 100)) : 0;
                        $active = in_array($j['status'], ['pending', 'in_progress'], true);
                    ?>
                        <tr>
                            <td><?= (int) $j['id'] ?></td>
                            <td class="nowrap"><?= e(date('d.m H:i', strtotime((string) $j['created_at']))) ?></td>
                            <td><?= e(Config::get('servers.' . $j['server_id'], '#' . $j['server_id'])) ?></td>
                            <td><?= e($j['payload_data']['title'] ?? '—') ?><?= isset($j['payload_data']['players']) ? ' <span class="tag">' . e(t('mass.retry_tag')) . '</span>' : '' ?></td>
                            <td class="nowrap">
                                <progress class="progress progress--inline" value="<?= $pct ?>" max="100"></progress>
                                <?= (int) $j['processed_players'] ?>/<?= (int) $j['total_players'] ?> · ✔<?= (int) $j['ok'] ?> · ✖<?= (int) $j['failed'] ?><?= (int) $j['uncertain'] > 0 ? ' · <span title="' . e(t('mass.uncertain_hint')) . '">?' . (int) $j['uncertain'] . '</span>' : '' ?>
                            </td>
                            <td><span class="<?= $statusBadge[$j['status']] ?? 'badge' ?>"><?= e(t('mass.st_' . $j['status'])) ?><?= $active && $j['control_status'] !== 'running' ? ' (' . e(t('mass.ctl_' . $j['control_status'])) . ')' : '' ?></span></td>
                            <td class="nowrap">
                                <form method="post" action="/admin/mass-mail/control" class="inline-form">
                                    <?= csrf_field() ?><input type="hidden" name="job" value="<?= (int) $j['id'] ?>">
                                    <?php if ($active && $j['control_status'] === 'running'): ?><button class="btn btn--ghost btn--sm" name="op" value="pause"><?= e(t('mass.pause')) ?></button><?php endif; ?>
                                    <?php if ($active && $j['control_status'] === 'paused'): ?><button class="btn btn--ghost btn--sm" name="op" value="resume"><?= e(t('mass.resume')) ?></button><?php endif; ?>
                                    <?php if ($active): ?><button class="btn btn--ghost btn--sm btn--danger" name="op" value="stop"><?= e(t('mass.stop')) ?></button><?php endif; ?>
                                    <?php if (!$active && (int) $j['failed'] > 0): ?><button class="btn btn--ghost btn--sm" name="op" value="retry"><?= e(t('mass.retry', ['n' => (int) $j['failed']])) ?></button><?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="field__hint"><?= e(t('mass.worker_hint')) ?></p>
        <?php endif; ?>
        <?php if ($uncertain): ?>
            <h3 class="section__title" id="uncertain"><?= e(t('mass.uncertain_title')) ?></h3>
            <p class="field__hint"><?= e(t('mass.uncertain_hint')) ?></p>
            <div class="card table-card">
                <table class="table table--compact">
                    <thead><tr><th>#</th><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('promo.mail_title')) ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($uncertain as $u): ?>
                        <tr>
                            <td><?= (int) $u['job_id'] ?></td>
                            <td class="nowrap"><?= e(date('d.m H:i', strtotime((string) $u['timestamp']))) ?></td>
                            <td><?= e($u['name'] !== '' ? $u['name'] : '#' . $u['player_id']) ?> <code><?= (int) $u['player_id'] ?></code> · <?= e(Config::get('servers.' . $u['server_id'], '#' . $u['server_id'])) ?></td>
                            <td><?= e($u['title']) ?></td>
                            <td class="nowrap">
                                <form method="post" action="/admin/mass-mail/control" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                    <?= csrf_field() ?><input type="hidden" name="log" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn--ghost btn--sm" name="op" value="delivered"><?= e(t('admin.mark_delivered')) ?></button>
                                    <button class="btn btn--primary btn--sm" name="op" value="resend"><?= e(t('mass.resend')) ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
