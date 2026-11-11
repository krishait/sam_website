<?php
/** /art-contests: running, upcoming and finished screenshot / art contests. */
use Sam\Domain\ArtContests;
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127912; <?= e(t('art.title')) ?></h1>
            <p class="page-sub"><?= e(t('art.sub')) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/gallery">&larr; <?= e(t('nav.gallery')) ?></a>
    </header>
    <?php if (!$contests): ?>
        <div class="empty card"><p><?= e(t('art.none')) ?></p></div>
    <?php else: ?>
        <div class="art-list">
            <?php foreach ($contests as $c): ?>
                <a class="card art-card art-card--<?= e($c['phase']) ?>" href="/art-contests/<?= (int) $c['id'] ?>">
                    <span class="art-card__head">
                        <strong class="art-card__title"><?= e(ArtContests::title($c)) ?></strong>
                        <span class="badge <?= $c['phase'] === 'open' ? 'badge--ok' : '' ?>"><?= e(t('art.phase_' . ($c['phase'] === 'open' ? ($c['phase_vote'] === 'open' ? 'vote' : 'submit') : $c['phase']))) ?></span>
                    </span>
                    <span class="muted"><?= t_html('art.dates_short', ['s1' => ltime($c['submit_start'], 'd.m'), 's2' => ltime($c['submit_end'], 'd.m H:i'), 'v1' => ltime($c['vote_start'], 'd.m'), 'v2' => ltime($c['vote_end'], 'd.m H:i')]) ?></span>
                    <span class="muted"><?= e(t('art.entries_n', ['n' => (int) $c['entries']])) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
