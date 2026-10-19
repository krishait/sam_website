<div class="container store">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('news.title')) ?></h1>
    </header>
    <?php if (!$posts): ?>
        <div class="empty card"><p><?= e(t('news.empty')) ?></p></div>
    <?php else: ?>
        <div class="news-list">
            <?php foreach ($posts as $p): ?>
                <article class="card news-card">
                    <time class="news-card__date" datetime="<?= e(date('c', strtotime((string) $p['created_at']))) ?>"><?= e(date('d.m.Y', strtotime((string) $p['created_at']))) ?></time>
                    <h2 class="news-card__title"><a href="/news/<?= (int) $p['id'] ?>"><?= e($p['title'] ?: t('news.untitled')) ?></a></h2>
                    <p class="news-card__excerpt"><?= e($p['excerpt']) ?></p>
                    <a class="news-card__more" href="/news/<?= (int) $p['id'] ?>"><?= e(t('news.read')) ?> &rarr;</a>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="pager" aria-label="<?= e(t('shop.pages')) ?>">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <a class="pager__page <?= $i === $page ? 'is-active' : '' ?>" href="/news?page=<?= $i ?>"><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
