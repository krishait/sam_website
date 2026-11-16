<div class="container store">
    <h1 class="sr-only"><?= e(t('news.title')) ?></h1>
    <?php if (!$posts): ?>
        <div class="empty card"><p><?= e(t('news.empty')) ?></p></div>
    <?php else: ?>
        <div class="news-list">
            <?php foreach ($posts as $p): ?>
                <article class="card news-card" data-tr-item="<?= (int) $p['id'] ?>">
                    <time class="news-card__date" datetime="<?= e(date('c', strtotime((string) $p['created_at']))) ?>"><?= ltime(strtotime((string) $p['created_at']), 'd.m.Y') ?></time>
                    <h2 class="news-card__title"><a href="/news/<?= (int) $p['id'] ?>" data-tr-title><?= e($p['title'] ?: t('news.untitled')) ?></a></h2>
                    <p class="news-card__excerpt" data-tr-excerpt><?= e($p['excerpt']) ?></p>
                    <a class="news-card__more" href="/news/<?= (int) $p['id'] ?>"><?= e(t('news.read')) ?> &rarr;</a>
                </article>
            <?php endforeach; ?>
        </div>
        <?= pager($page, $pages, static fn (int $p) => '/news?page=' . $p) ?>
        <?php if (!empty($trMissing)): ?><span hidden data-tr-warm="news" data-ids="<?= e(implode(',', $trMissing)) ?>" data-csrf="<?= e(csrf_token()) ?>"></span><?php endif; ?>

    <?php endif; ?>
</div>
