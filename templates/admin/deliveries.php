<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('admin.deliveries')) ?></h1>
            <p class="page-sub"><?= e(t('admin.deliveries_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$rows && !$promos): ?>
        <div class="empty card"><p><?= e(t('admin.deliveries_none')) ?></p></div>
    <?php endif; ?>
    <?php if ($rows): ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('auth.username')) ?></th><th><?= e(t('inventory.character')) ?></th><th>itemid</th><th class="num"><?= e(t('admin.count')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="nowrap"><?= e($r['transaction_date']) ?></td>
                        <td><a href="/admin/users/<?= (int) $r['user_id'] ?>"><?= e($r['username']) ?></a></td>
                        <td><code><?= e($r['character_id']) ?></code><?php if ($r['uncertain']): ?> · <?= e($servers[$r['uncertain']['server']] ?? '#' . $r['uncertain']['server']) ?><?php endif; ?></td>
                        <td><code><?= e($r['item_ingame_id']) ?></code></td>
                        <td class="num"><?= (int) $r['quantity'] ?></td>
                        <td><?= $r['uncertain']
                            ? '<span class="tag tag--magic">' . e(t('admin.delivery_uncertain')) . '</span> <span class="muted">' . e(t('admin.delivery_from_' . ($r['uncertain']['path'] === 'vip' ? 'vip' : 'inventory'))) . '</span>'
                            : '<span class="tag">' . e(t('admin.delivery_pending')) . '</span>' ?></td>
                        <td class="nowrap">
                            <form method="post" action="/admin/deliveries" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="log" value="<?= (int) $r['id'] ?>">
                                <button class="btn btn--ghost btn--sm" name="decision" value="delivered"><?= e(t('admin.mark_delivered')) ?></button>
                                <button class="btn btn--primary btn--sm" name="decision" value="return"><?= e(t('admin.return_items')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($promos): ?>
        <h2 class="section__title"><?= e(t('admin.delivery_promos')) ?></h2>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('auth.username')) ?></th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('promo.code')) ?></th><th>itemid</th><th class="num"><?= e(t('admin.count')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($promos as $p): $u = $promoUsers[(string) $p['userid']] ?? null; ?>
                    <tr>
                        <td class="nowrap"><?= e((string) $p['time']) ?></td>
                        <td><?= $u ? '<a href="/admin/users/' . (int) $u['id'] . '">' . e($u['username']) . '</a>' : '<code>' . e((string) $p['userid']) . '</code>' ?></td>
                        <td><code><?= e((string) $p['roleid']) ?></code> · <?= e($servers[(int) $p['serverid']] ?? '#' . (int) $p['serverid']) ?></td>
                        <td><code><?= e((string) $p['card_num']) ?></code></td>
                        <td><code><?= e((string) $p['itemid']) ?></code></td>
                        <td class="num"><?= (int) $p['count'] ?></td>
                        <td class="nowrap">
                            <form method="post" action="/admin/deliveries" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="log" value="<?= (int) $p['LogID'] ?>"><input type="hidden" name="kind" value="promo">
                                <button class="btn btn--ghost btn--sm" name="decision" value="delivered"><?= e(t('admin.mark_delivered')) ?></button>
                                <button class="btn btn--primary btn--sm" name="decision" value="return"><?= e(t('admin.promo_give_back')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
