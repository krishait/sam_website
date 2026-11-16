<div class="container narrow narrow--wide">
    <article class="card article">
        <p class="article__meta">
            <time datetime="<?= e(date('c', strtotime((string) $post['created_at']))) ?>"><?= ltime(strtotime((string) $post['created_at']), 'd.m.Y H:i') ?></time>
            · <?php $a = person((string) ($post['username'] ?: 'Admin')); ?><?= profile_link($a['id'], $a['name']) ?>
        </p>
        <h1 class="article__title"><?= e($post['title'] ?: t('news.untitled')) ?></h1>
        <?php if (\Sam\Domain\ContentTranslate::enabled()): ?><p class="article__tr"><?php if ($orig): ?>&#127760; <a href="?"><?= e(t('tr.show_translated')) ?></a><?php elseif (($post['tr'] ?? '') === 'auto'): ?>&#127760; <?= e(t('tr.auto')) ?> · <a href="?orig=1" rel="nofollow"><?= e(t('tr.show_original')) ?></a><?php endif; ?></p><?php endif; ?>
        <div class="article__body prose">
            <?= $post['html'] /* cleaned by HtmlSanitizer: whitelisted tags only */ ?>
        </div>
    </article>
    <p class="sheet-page__back"><a href="/news">&larr; <?= e(t('news.all')) ?></a></p>
</div>
