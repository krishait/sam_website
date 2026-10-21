<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('avatars.admin_title')) ?></h1>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <p class="muted"><?= e(t('avatars.admin_hint')) ?></p>
    <?php if (!$items): ?>
        <div class="empty card"><p><?= e(t('avatars.empty')) ?></p></div>
    <?php else: ?>
        <div class="avatar-pick avatar-pick--admin">
            <?php foreach ($items as $it): ?>
                <form method="post" action="/admin/avatars" class="avatar-pick__item <?= $it['hidden'] ? 'is-hidden' : '' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="hash" value="<?= e($it['hash']) ?>">
                    <input type="hidden" name="hide" value="<?= $it['hidden'] ? '0' : '1' ?>">
                    <img src="<?= e($it['url']) ?>" alt="" width="96" height="96" loading="lazy">
                    <span class="avatar-pick__meta"><?= e(t('avatars.users', ['n' => $it['users']])) ?></span>
                    <button type="submit" class="btn btn--ghost btn--sm <?= $it['hidden'] ? '' : 'btn--danger' ?>"><?= e($it['hidden'] ? t('avatars.show') : t('avatars.hide')) ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
