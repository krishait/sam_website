<?php
use Sam\Core\Config;
use Sam\Core\Session;

$isNew = $item === null;
$old = static fn (string $k, $default = '') => Session::old($k) !== '' ? Session::old($k) : $default;
$v = $item ?? [
    'card_num' => $old('card_num', $suggested), 'title' => $old('title', 'Gift'), 'content' => $old('content', 'Promo code reward'),
    'itemid' => $old('itemid', '-1'), 'item_num' => $old('item_num', 0), 'exp' => $old('exp', 0), 'gold' => $old('gold', 0),
    'ydiamond' => $old('ydiamond', 0), 'bdiamon' => $old('bdiamon', 0), 'vipexp' => $old('vipexp', 0), 'serverid' => $old('serverid', 0),
    'roleid' => $old('roleid', 0), 'userid' => 0, 'used_max' => $old('used_max', 100), 'used_count' => 0, 'type' => $old('type', 1), 'time_expired' => 0,
];
$field = static fn (string $name, string $label, $value, string $type = 'number', string $extra = '') =>
    '<label class="field"><span class="field__label">' . e($label) . '</span><input class="input" type="' . $type . '" name="' . $name . '" value="' . e((string) $value) . '" ' . $extra . '></label>';
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= $isNew ? e(t('promo.new')) : '<code>' . e($v['card_num']) . '</code>' ?></h1>
            <?php if (!$isNew): ?><p class="page-sub"><?= e(t('promo.used')) ?>: <?= (int) $v['used_count'] ?> / <?= (int) $v['used_max'] ?></p><?php endif; ?>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/promos">&larr; <?= e(t('promo.admin_title')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <form method="post" action="/admin/promos/save" class="card admin-form form">
        <?= csrf_field() ?>
        <input type="hidden" name="original" value="<?= $isNew ? '' : e($v['card_num']) ?>">
        <div class="form-grid">
            <?= $field('card_num', t('promo.code'), $v['card_num'], 'text', 'required pattern="[A-Za-z0-9_\-]{3,25}" maxlength="25"' . ($isNew ? '' : ' readonly')) ?>
            <?= $field('title', t('promo.mail_title'), $v['title'], 'text', 'required maxlength="45"') ?>
            <?= $field('content', t('promo.mail_text'), $v['content'], 'text', 'maxlength="128"') ?>
            <label class="field"><span class="field__label"><?= e(t('promo.server')) ?></span>
                <select class="input input--select input--full" name="serverid">
                    <option value="0"><?= e(t('promo.any')) ?></option>
                    <?php foreach (array_keys((array) Config::get('iweb', [])) as $sid): ?>
                        <option value="<?= (int) $sid ?>" <?= (int) $v['serverid'] === (int) $sid ? 'selected' : '' ?>><?= e(Config::get('servers.' . $sid, '#' . $sid)) ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>

        <h3 class="admin-box__title"><?= e(t('promo.reward')) ?></h3>
        <div class="form-grid">
            <?= $field('itemid', 'itemid (-1 = ' . t('promo.no_item') . ')', $v['itemid'], 'text', 'pattern="-1|[0-9]{1,10}" data-item-pick placeholder="' . e(t('admin.item_pick_hint')) . '"') ?>
            <?= $field('item_num', t('admin.count'), $v['item_num'], 'number', 'min="0"') ?>
            <?= $field('gold', t('promo.gold'), $v['gold'], 'number', 'min="0"') ?>
            <?= $field('ydiamond', t('promo.diamonds'), $v['ydiamond'], 'number', 'min="0"') ?>
            <?= $field('bdiamon', t('promo.bound_diamonds'), $v['bdiamon'], 'number', 'min="0"') ?>
            <?= $field('exp', t('promo.exp'), $v['exp'], 'number', 'min="0"') ?>
            <?= $field('vipexp', t('promo.vipexp'), $v['vipexp'], 'number', 'min="0"') ?>
        </div>

        <h3 class="admin-box__title"><?= e(t('promo.limits')) ?></h3>
        <div class="form-grid">
            <?= $field('used_max', t('promo.used_max'), $v['used_max'], 'number', 'min="1" required') ?>
            <?= $field('type', t('promo.per_account'), $v['type'], 'number', 'min="0"') ?>
            <?= $field('expires', t('promo.expires') . ' (' . t('promo.empty_never') . ')', (int) $v['time_expired'] ? date('Y-m-d\TH:i', (int) $v['time_expired']) : '', 'datetime-local') ?>
            <?= $field('roleid', t('promo.only_character'), $v['roleid'], 'number', 'min="0"') ?>
        </div>
        <?php if ((int) $v['userid'] !== 0): ?>
            <input type="hidden" name="userid" value="<?= (int) $v['userid'] ?>">
            <p class="field__hint"><?= e(t('promo.userid_note', ['id' => (int) $v['userid']])) ?></p>
        <?php endif; ?>
        <div class="admin-row">
            <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
        </div>
    </form>

    <?php if (!$isNew): ?>
        <form method="post" action="/admin/promos/delete" class="admin-row section" data-confirm="<?= e(t('admin.sure')) ?>">
            <?= csrf_field() ?><input type="hidden" name="code" value="<?= e($v['card_num']) ?>">
            <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('promo.delete')) ?></button>
        </form>

        <section class="section">
            <h2 class="section__title"><?= e(t('promo.log')) ?> <small class="muted">(<?= count($log) ?>)</small></h2>
            <?php if (!$log): ?><p class="muted">—</p><?php else: ?>
                <div class="card table-card">
                    <table class="table table--compact">
                        <thead><tr><th><?= e(t('topup.h_date')) ?></th><th>userId</th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('promo.server')) ?></th><th>IP</th></tr></thead>
                        <tbody>
                        <?php foreach ($log as $l): ?>
                            <tr><td class="nowrap"><?= e((string) $l['time']) ?></td><td><code><?= e($l['userid']) ?></code></td><td><code><?= e((string) $l['roleid']) ?></code></td><td><?= e((string) $l['serverid']) ?></td><td><?= e((string) $l['ip']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
