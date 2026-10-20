<?php use Sam\Auth\Auth; $isAdmin = (int) Auth::user()['usertype'] === 2; ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('admin.title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <?php if (!empty($unwritable)): ?>
        <div class="alert alert--error alert--wide" role="alert">
            <span><?= e(t('admin.unwritable', ['dirs' => implode(', ', $unwritable)])) ?>
                <code>chown -R www:www <?= e(BASE_PATH) ?>/storage <?= e(BASE_PATH) ?>/public/uploads</code></span>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <?php foreach ($stats as $k => $v): ?>
            <div class="stat card <?= $k === 'stuck' && $v > 0 ? 'stat--warn' : '' ?>">
                <small><?= e(t('admin.stat_' . $k)) ?></small>
                <strong><?= e(number($v)) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <form class="search search--wide" method="get" action="/admin/users" role="search">
        <input class="input" type="search" name="q" placeholder="<?= e(t('admin.search_hint')) ?>" aria-label="<?= e(t('admin.search_hint')) ?>">
        <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
    </form>

    <?php if ($isAdmin): ?>
        <section class="section">
            <h2 class="section__title"><?= e(t('admin.mass_title')) ?></h2>
            <form method="post" action="/admin/mass-cases" class="card admin-form form--inline">
                <?= csrf_field() ?>
                <select class="input input--select" name="case_type">
                    <?php foreach (['daily', 'weekly', 'premium'] as $c): ?><option value="<?= $c ?>"><?= e(t('cases.' . $c)) ?></option><?php endforeach; ?>
                </select>
                <input class="input" type="number" name="count" value="1" min="1" max="50" aria-label="<?= e(t('admin.count')) ?>">
                <input class="input" type="text" name="confirm" placeholder="<?= e(t('admin.type_yes')) ?>" autocomplete="off" required>
                <button class="btn btn--primary" type="submit"><?= e(t('admin.mass_btn')) ?></button>
                <p class="field__hint admin-form__hint"><?= e(t('admin.mass_hint')) ?></p>
            </form>
        </section>
    <?php endif; ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('admin.recent_actions')) ?></h2>
        <?= \Sam\Core\View::partial('admin_audit', ['rows' => $audit]) ?>
    </section>
</div>
