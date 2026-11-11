<?php
use Sam\Auth\Auth;
people(array_column($items ?? [], 'username')); // display names of all authors in one query
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('gallery.title')) ?></h1>
            <p class="page-sub"><?= e(t('gallery.subtitle')) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/art-contests">&#127912; <?= e(t('art.title')) ?></a>
        <?php if (Auth::check()): ?><a class="btn btn--primary btn--sm" href="/gallery/new<?= $tab !== '' ? '?tab=' . e(rawurlencode($tab)) : '' ?>">+ <?= e(t('gallery.add')) ?></a><?php endif; ?>
    </header>

    <nav class="tabs" aria-label="<?= e(t('gallery.title')) ?>">
        <a class="tab <?= $tab === '' ? 'is-active' : '' ?>" href="/gallery"><?= e(t('inventory.all')) ?></a>
        <?php foreach ($tabs as $k => $n): ?>
            <a class="tab <?= $tab === $k ? 'is-active' : '' ?>" href="/gallery?tab=<?= e(rawurlencode($k)) ?>"><?= e(\Sam\Repo\GalleryCatalogs::label($k)) ?> <small class="muted"><?= (int) $n ?></small></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$items): ?>
        <div class="empty card"><p><?= e(t('gallery.empty')) ?></p></div>
    <?php else: ?>
        <div class="media-grid">
            <?php foreach ($items as $it): $id = (int) $it['id']; ?>
                <a class="media-card" href="/gallery/<?= $id ?>">
                    <span class="media-card__thumb">
                        <?php if ($it['thumb']): ?>
                            <img src="<?= e($it['thumb']) ?>" alt="<?= e($it['title']) ?>" loading="lazy" width="480" height="270">
                        <?php else: ?>
                            <span class="media-card__icon" aria-hidden="true">&#9654;</span>
                        <?php endif; ?>
                        <?php if ($it['media_type'] !== 'image'): ?><span class="media-card__play" aria-hidden="true">&#9654;</span><?php endif; ?>
                    </span>
                    <span class="media-card__body">
                        <strong class="media-card__title"><?= e($it['title'] ?: t('news.untitled')) ?></strong>
                        <span class="media-card__meta"><?= e(person((string) ($it['username'] ?: '?'))['name']) ?> · &#10084; <?= (int) ($likes[$id] ?? 0) ?> · &#128172; <?= (int) ($comments[$id] ?? 0) ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?= pager($page, $pages, static fn (int $p) => '/gallery?' . http_build_query(array_filter(['tab' => $tab !== '' ? $tab : null, 'page' => $p > 1 ? $p : null]))) ?>
    <?php endif; ?>
</div>
