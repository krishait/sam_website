<?php
use Sam\Auth\Auth;

$staff = in_array((int) (Auth::user()['usertype'] ?? 0), [2, 4], true);
?>
<div class="container narrow narrow--wide">
    <article class="card article">
        <p class="article__meta">
            <time datetime="<?= e(date('c', strtotime((string) $guide['created_at']))) ?>"><?= e(date('d.m.Y H:i', strtotime((string) $guide['created_at']))) ?></time>
            · <?php $a = person((string) ($guide['username'] ?: 'Admin')); ?><?= profile_link($a['id'], $a['name']) ?>
            <?php if ($staff): ?> · <a href="/admin/guides/<?= (int) $guide['id'] ?>"><?= e(t('guides.edit')) ?></a><?php endif; ?>
        </p>
        <h1 class="article__title"><?= e($guide['title'] ?: t('news.untitled')) ?></h1>
        <div class="article__body prose">
            <?= $guide['html'] /* cleaned by HtmlSanitizer: whitelisted tags only */ ?>
        </div>
        <?= \Sam\Core\View::partial('like_button', ['type' => 'guid', 'post' => (int) $guide['id'], 'likes' => $likes, 'liked' => $liked]) ?>
    </article>
    <?= \Sam\Core\View::partial('comments', ['type' => 'guid', 'post' => (int) $guide['id'], 'comments' => $comments]) ?>
    <p class="sheet-page__back"><a href="/guides">&larr; <?= e(t('guides.all')) ?></a></p>
</div>
