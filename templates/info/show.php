<div class="container store info-page">
    <article class="card info-page__card">
        <?= \Sam\Core\View::partial('info_page', $info + ['page' => $page]) ?>
    </article>
    <nav class="info-page__links" aria-label="<?= e(t('info.more')) ?>">
        <?php foreach (\Sam\Repo\InfoPages::PAGES as $p): ?>
            <?php if ($p !== $page): ?><a href="/info/<?= e($p) ?>"><?= e(t('info.' . $p)) ?></a><?php endif; ?>
        <?php endforeach; ?>
        <a href="/finance"><?= e(t('finance.title')) ?></a>
    </nav>
</div>
