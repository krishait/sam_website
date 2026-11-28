<?php
use Sam\Repo\GalleryRepo;
?>
<div class="container narrow narrow--wide narrow--media">
    <article class="card article media-view">
        <p class="article__meta">
            <?= ltime(strtotime((string) $item['created_at']), 'd.m.Y H:i') ?> · <?php $a = person((string) ($item['username'] ?: '?')); ?><?= profile_link($a['id'], $a['name']) ?>
            · <a href="/gallery?tab=<?= e(rawurlencode((string) $item['tab'])) ?>"><?= e(\Sam\Repo\GalleryCatalogs::label((string) $item['tab'])) ?></a>
        </p>
        <h1 class="article__title"><?= e($item['title'] ?: t('news.untitled')) ?></h1>
        <div class="media-view__frame">
            <?php if ($item['youtube']): ?>
                <iframe src="https://www.youtube-nocookie.com/embed/<?= e($item['youtube']) ?>" title="<?= e($item['title']) ?>" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
            <?php elseif ($item['media_type'] === 'video' && $item['src']): ?>
                <video src="<?= e($item['src']) ?>" controls preload="metadata"></video>
            <?php elseif ($item['src']): ?>
                <a href="<?= e($item['src']) ?>" target="_blank" rel="noopener"><img loading="lazy" decoding="async" src="<?= e($item['src']) ?>" alt="<?= e($item['title']) ?>"></a>
            <?php endif; ?>
        </div>
        <?php if ((string) $item['description'] !== '' && $item['description'] !== 'description'): ?>
            <p class="media-view__desc"><?= chat_text((string) $item['description']) ?></p>
        <?php endif; ?>
        <?= \Sam\Core\View::partial('like_button', ['type' => 'gallery', 'post' => (int) $item['id'], 'likes' => $likes, 'liked' => $liked]) ?>

        <?php if ($canManage): ?>
            <details class="media-view__manage">
                <summary><?= e(t('gallery.manage')) ?></summary>
                <form method="post" action="/gallery/<?= (int) $item['id'] ?>/update" class="form">
                    <?= csrf_field() ?>
                    <label class="field"><span class="field__label"><?= e(t('admin.news_title')) ?></span><input class="input" name="title" value="<?= e($item['title']) ?>" maxlength="100" required></label>
                    <label class="field"><span class="field__label"><?= e(t('gallery.description')) ?></span><textarea class="input" name="description" rows="3" maxlength="1000"><?= e($item['description']) ?></textarea></label>
                    <label class="field"><span class="field__label"><?= e(t('gallery.tab')) ?></span>
                        <select class="input input--select input--full" name="tab"><?php foreach (\Sam\Repo\GalleryCatalogs::visible() as $k): ?><option value="<?= e($k) ?>" <?= $k === $item['tab'] ? 'selected' : '' ?>><?= e(\Sam\Repo\GalleryCatalogs::label($k)) ?></option><?php endforeach; ?></select></label>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('settings.save')) ?></button>
                </form>
                <form method="post" action="/gallery/<?= (int) $item['id'] ?>/delete" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('admin.delete')) ?></button>
                </form>
            </details>
        <?php endif; ?>
    </article>
    <?= \Sam\Core\View::partial('comments', ['type' => 'gallery', 'post' => (int) $item['id'], 'comments' => $comments]) ?>
    <p class="sheet-page__back"><a href="/gallery">&larr; <?= e(t('gallery.all')) ?></a></p>
</div>
