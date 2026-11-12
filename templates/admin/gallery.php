<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('gallery.title')) ?></h1>
        <a class="btn btn--primary btn--sm" href="/gallery/new">+ <?= e(t('gallery.add')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if ((int) (\Sam\Auth\Auth::user()['usertype'] ?? 0) === 2): ?>
        <?= \Sam\Core\View::partial('gallery_catalogs', ['counts' => $counts ?? []]) ?>
    <?php endif; ?>
    <?php if (!$items): ?>
        <div class="empty card"><p><?= e(t('gallery.empty')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th></th><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('admin.news_title')) ?></th><th><?= e(t('gallery.tab')) ?></th><th><?= e(t('admin.who')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><?php if ($it['thumb']): ?><img src="<?= e($it['thumb']) ?>" alt="" width="64" height="40" class="admin-thumb" loading="lazy"><?php else: ?>&#9654;<?php endif; ?></td>
                        <td class="nowrap"><?= ltime(strtotime((string) $it['created_at']), 'd.m.Y') ?></td>
                        <td><a href="/gallery/<?= (int) $it['id'] ?>"><?= e($it['title'] ?: t('news.untitled')) ?></a></td>
                        <td><?= e(\Sam\Repo\GalleryCatalogs::label((string) $it['tab'])) ?></td>
                        <td>@<?= e($it['username']) ?></td>
                        <td class="num nowrap">
                            <form method="post" action="/gallery/<?= (int) $it['id'] ?>/delete" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--ghost btn--sm btn--danger" type="submit"><?= e(t('admin.delete')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
