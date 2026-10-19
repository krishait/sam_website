<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('admin.deliveries')) ?></h1>
            <p class="page-sub"><?= e(t('admin.deliveries_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$rows): ?>
        <div class="empty card"><p><?= e(t('admin.deliveries_none')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('auth.username')) ?></th><th><?= e(t('inventory.character')) ?></th><th>itemid</th><th class="num"><?= e(t('admin.count')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="nowrap"><?= e($r['transaction_date']) ?></td>
                        <td><a href="/admin/users/<?= (int) $r['user_id'] ?>"><?= e($r['username']) ?></a></td>
                        <td><code><?= e($r['character_id']) ?></code></td>
                        <td><code><?= e($r['item_ingame_id']) ?></code></td>
                        <td class="num"><?= (int) $r['quantity'] ?></td>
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
</div>
