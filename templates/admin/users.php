<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('admin.users')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form class="search search--wide" method="get" action="/admin/users" role="search">
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('admin.search_hint')) ?>" autofocus>
        <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
    </form>
    <?php if (!$users): ?>
        <div class="empty card"><p><?= e(t('admin.nobody')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th>ID</th><th><?= e(t('auth.username')) ?></th><th>Email</th><th><?= e(t('admin.role')) ?></th><th><?= e(t('admin.status')) ?></th><th><?= e(t('admin.registered')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): $banned = (int) $u['ban'] === 1 && ($u['ban_until'] === null || strtotime((string) $u['ban_until']) > time()); ?>
                    <tr>
                        <td><?= (int) $u['id'] ?></td>
                        <td><a href="/admin/users/<?= (int) $u['id'] ?>"><strong><?= e(($u['realName'] ?? '') ?: $u['username']) ?></strong></a><?php if (($u['realName'] ?? '') !== '' && $u['realName'] !== $u['username']): ?> <small class="muted">@<?= e($u['username']) ?></small><?php endif; ?></td>
                        <td><?= e($u['email'] ?: '—') ?></td>
                        <td><?= e(t('admin.role_' . (int) $u['usertype'])) ?></td>
                        <td>
                            <?php if ($banned): ?><span class="badge badge--warn"><?= e(t('admin.banned')) ?></span><?php endif; ?>
                            <?php if ((int) $u['verified'] !== 1): ?><span class="badge"><?= e(t('cabinet.not_verified')) ?></span><?php endif; ?>
                        </td>
                        <td class="nowrap"><?= e(date('d.m.Y', strtotime((string) $u['trn_date']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
