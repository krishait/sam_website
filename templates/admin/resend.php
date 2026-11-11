<?php
use Sam\Admin\Resend;

$sources = ['delivery', 'admin_mail', 'promo', 'mass_mail', 'ingame_buy'];
$groups = [];
foreach ($rows ?? [] as $r) {
    $groups[$r['source']][] = $r;
}
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('resend.title')) ?></h1>
            <p class="page-sub"><?= e(t('resend.hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('resend.no_table')) ?></span></div>
    <?php endif; ?>

    <form method="get" action="/admin/resend" class="card admin-form form form--inline">
        <label class="field"><span class="field__label"><?= e(t('promo.server')) ?></span>
            <select class="input input--select" name="server" required>
                <option value=""></option>
                <?php foreach ($servers as $n => $name): ?><option value="<?= (int) $n ?>" <?= (int) $n === $server ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
            </select></label>
        <label class="field"><span class="field__label"><?= e(t('resend.since')) ?></span>
            <input class="input" type="datetime-local" name="since" value="<?= e($sinceInput) ?>" required></label>
        <button type="submit" class="btn btn--ghost"><?= e(t('resend.show')) ?></button>
    </form>

    <?php if ($since && $server > 0 && $rows !== null): ?>
        <p class="muted"><?= e(t('resend.since_used', [
            'server' => $since->format('Y-m-d H:i'),
            'db' => Resend::dbTime($since) . ' (' . date_default_timezone_get() . ')',
            'utc' => $since->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i'),
        ])) ?></p>
        <?php if (!$rows): ?>
            <div class="empty card"><p><?= e(t('resend.none')) ?></p></div>
        <?php else: ?>
            <form method="post" action="/admin/resend" class="card resend-form" data-confirm="<?= e(t('admin.sure')) ?>" data-pack-keys>
                <?= csrf_field() ?>
                <input type="hidden" name="keys_list" value="">
                <input type="hidden" name="server" value="<?= (int) $server ?>">
                <input type="hidden" name="since" value="<?= e($sinceInput) ?>">
                <div class="resend-bar">
                    <strong data-resend-count data-template="<?= e(t('resend.selected')) ?>"><?= e(t('resend.selected', ['rows' => 0, 'letters' => 0])) ?></strong>
                    <label class="check"><input type="checkbox" name="confirm" value="1" required> <span><?= e(t('resend.confirm', ['server' => $servers[$server] ?? '#' . $server])) ?></span></label>
                    <button type="submit" class="btn btn--primary"<?= $ready ? '' : ' disabled' ?>><?= e(t('resend.send')) ?></button>
                </div>
                <p class="field__hint"><?= e(t('resend.send_hint', ['n' => Resend::MAX_LETTERS_PER_RUN])) ?></p>
                <?php foreach ($sources as $src): if (empty($groups[$src])) continue; ?>
                    <h2 class="section__title">
                        <label class="check"><input type="checkbox" data-check-all="<?= e($src) ?>"> <span><?= e(t('resend.src_' . $src)) ?> (<?= count($groups[$src]) ?>)</span></label>
                    </h2>
                    <div class="table-card"><table class="table table--compact">
                        <thead><tr><th></th><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('auth.username')) ?></th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('resend.what')) ?></th><th class="num"><?= e(t('resend.letters')) ?></th><th><?= e(t('admin.delivery_state')) ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($groups[$src] as $r):
                            $blocked = $r['missing'] || in_array($r['state'], ['done', 'uncertain'], true); ?>
                            <tr class="<?= $blocked ? 'muted' : '' ?>">
                                <td><input type="checkbox" name="keys[]" value="<?= e($r['key']) ?>" data-letters="<?= count($r['letters']) ?>" <?= $blocked ? 'disabled' : 'data-check="' . e($src) . '"' ?>></td>
                                <td class="nowrap"><?= e($r['at']) ?></td>
                                <td><?= e($r['user']) ?></td>
                                <td><code><?= e($r['character']) ?></code> <?= e($r['name']) ?> · <?= e($servers[$server] ?? '#' . $server) ?></td>
                                <td><?= e($r['what']) ?></td>
                                <td class="num"><?= count($r['letters']) ?></td>
                                <td>
                                    <?php if ($r['missing']): ?><span class="tag"><?= e(t('resend.missing')) ?></span><?php endif; ?>
                                    <?php if ($r['warn'] !== ''): ?><span class="tag tag--magic"><?= e(t('resend.warn_' . $r['warn'])) ?></span><?php endif; ?>
                                    <?php if ($r['state'] !== ''): ?><span class="tag"><?= e(t('resend.state_' . $r['state'])) ?></span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endforeach; ?>
                <input type="hidden" name="complete" value="1">
            </form>
        <?php endif; ?>
    <?php elseif ($server > 0 && $sinceInput !== ''): ?>
        <div class="alert alert--warn"><span><?= e(t('resend.bad_time')) ?></span></div>
    <?php endif; ?>
</div>
