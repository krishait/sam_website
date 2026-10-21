<div class="container narrow narrow--wide">
    <article class="card article">
        <p class="article__meta">
            <time datetime="<?= e(date('c', strtotime((string) $post['created_at']))) ?>"><?= e(date('d.m.Y H:i', strtotime((string) $post['created_at']))) ?></time>
            · <?php $a = person((string) ($post['username'] ?: 'Admin')); ?><?= profile_link($a['id'], $a['name']) ?>
        </p>
        <h1 class="article__title"><?= e($post['title'] ?: t('news.untitled')) ?></h1>
        <div class="article__body prose">
            <?= $post['html'] /* cleaned by HtmlSanitizer: whitelisted tags only */ ?>
        </div>
    </article>
    <p class="sheet-page__back"><a href="/news">&larr; <?= e(t('news.all')) ?></a></p>
</div>
