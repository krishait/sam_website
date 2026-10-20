<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('guides.title')) ?></h1>
        <a class="btn btn--primary btn--sm" href="/admin/guides/new">+ <?= e(t('guides.new')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$guides): ?>
        <div class="empty card"><p><?= e(t('guides.empty')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('admin.news_title')) ?></th><th><?= e(t('admin.who')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($guides as $g): ?>
                    <tr>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', strtotime((string) $g['created_at']))) ?></td>
                        <td><a href="/admin/guides/<?= (int) $g['id'] ?>"><?= e($g['title'] ?: t('news.untitled')) ?></a></td>
                        <td><?= e($g['username']) ?></td>
                        <td class="num nowrap">
                            <a class="btn btn--ghost btn--sm" href="/guides/<?= (int) $g['id'] ?>" target="_blank"><?= e(t('admin.view')) ?></a>
                            <form method="post" action="/admin/guides/delete" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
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
