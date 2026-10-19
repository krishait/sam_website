<?php use Sam\Core\Config; $servers = Config::get('servers', []); ?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('promo.admin_title')) ?> <small class="muted">(<?= count($codes) ?>)</small></h1>
            <p class="page-sub"><?= e(t('promo.admin_hint')) ?></p>
        </div>
        <a class="btn btn--primary btn--sm" href="/admin/promos/new">+ <?= e(t('promo.new')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form class="search search--wide" method="get" action="/admin/promos" role="search">
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('promo.search')) ?>">
        <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
    </form>
    <?php if (!$codes): ?>
        <div class="empty card"><p><?= e(t('promo.none')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('promo.code')) ?></th><th><?= e(t('promo.mail_title')) ?></th><th><?= e(t('promo.reward')) ?></th><th class="num"><?= e(t('promo.used')) ?></th><th><?= e(t('promo.server')) ?></th><th><?= e(t('promo.expires')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($codes as $c):
                    $expired = (int) $c['time_expired'] !== 0 && (int) $c['time_expired'] < time();
                    $full = (int) $c['used_count'] >= (int) $c['used_max'];
                    $reward = array_filter([
                        $c['itemid'] !== '-1' && (int) $c['item_num'] > 0 ? 'item ' . $c['itemid'] . ' x' . $c['item_num'] : null,
                        (int) $c['gold'] ? number((int) $c['gold']) . ' gold' : null,
                        (int) $c['ydiamond'] ? number((int) $c['ydiamond']) . ' diamonds' : null,
                        (int) $c['bdiamon'] ? number((int) $c['bdiamon']) . ' bound diamonds' : null,
                        (int) $c['exp'] ? number((int) $c['exp']) . ' exp' : null,
                        (int) $c['vipexp'] ? number((int) $c['vipexp']) . ' VIP exp' : null,
                    ]);
                ?>
                    <tr class="<?= $expired || $full ? 'row--muted' : '' ?>">
                        <td><a href="/admin/promos/<?= e(rawurlencode($c['card_num'])) ?>"><code><?= e($c['card_num']) ?></code></a></td>
                        <td><?= e($c['title']) ?></td>
                        <td class="table__details"><?= e(implode(', ', $reward) ?: '—') ?></td>
                        <td class="num nowrap"><?= (int) $c['used_count'] ?> / <?= (int) $c['used_max'] ?></td>
                        <td><?= (int) $c['serverid'] === 0 ? e(t('promo.any')) : e($servers[(int) $c['serverid']] ?? '#' . $c['serverid']) ?></td>
                        <td class="nowrap"><?= (int) $c['time_expired'] === 0 ? '—' : e(date('d.m.Y H:i', (int) $c['time_expired'])) ?><?= $expired ? ' ⌛' : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
