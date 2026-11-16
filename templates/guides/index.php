<?php
use Sam\Auth\Auth;
people(array_column($guides ?? [], 'username')); // display names of all authors in one query

$staff = in_array((int) (Auth::user()['usertype'] ?? 0), [2, 4], true);
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('guides.title')) ?></h1>
            <p class="page-sub"><?= e(t('guides.subtitle')) ?></p>
        </div>
        <?php if ($staff): ?><a class="btn btn--primary btn--sm" href="/admin/guides/new">+ <?= e(t('guides.new')) ?></a><?php endif; ?>
    </header>
    <?php if (!$guides): ?>
        <div class="empty card"><p><?= e(t('guides.empty')) ?></p></div>
    <?php else: ?>
        <?php if (!empty($trMissing)): ?><span hidden data-tr-warm="guide" data-ids="<?= e(implode(',', $trMissing)) ?>" data-csrf="<?= e(csrf_token()) ?>"></span><?php endif; ?>
        <div class="guide-grid">
            <?php foreach ($guides as $g): $id = (int) $g['id']; ?>
                <a class="guide-card card" href="/guides/<?= $id ?>" data-tr-item="<?= $id ?>">
                    <span class="guide-card__cover"><?php if ($g['cover']): ?><img src="<?= e($g['cover']) ?>" alt="" loading="lazy"><?php else: ?><span aria-hidden="true">&#128214;</span><?php endif; ?></span>
                    <span class="guide-card__body">
                        <strong class="guide-card__title" data-tr-title><?= e($g['title'] ?: t('news.untitled')) ?></strong>
                        <span class="guide-card__text" data-tr-excerpt><?= e($g['excerpt']) ?></span>
                        <span class="guide-card__meta">
                            <?= ltime(strtotime((string) $g['created_at']), 'd.m.Y') ?> · <?= e(person((string) ($g['username'] ?: 'Admin'))['name']) ?>
                            · &#10084; <?= (int) ($likes[$id] ?? 0) ?> · &#128172; <?= (int) ($comments[$id] ?? 0) ?>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?= pager($page ?? 1, $pages ?? 1, static fn (int $p) => '/guides' . ($p > 1 ? '?page=' . $p : '')) ?>
    <?php endif; ?>
</div>
