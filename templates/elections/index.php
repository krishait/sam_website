<?php
/** /elections: running, upcoming and finished moderator elections. */
use Sam\Domain\Elections;
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128499; <?= e(t('elect.title')) ?></h1>
            <p class="page-sub"><?= e(t('elect.sub')) ?></p>
        </div>
    </header>
    <?php if (!$elections): ?>
        <div class="empty card"><p><?= e(t('elect.none')) ?></p></div>
    <?php else: ?>
        <div class="art-list">
            <?php foreach ($elections as $el): ?>
                <a class="card art-card art-card--<?= e($el['phase']) ?>" href="/elections/<?= (int) $el['id'] ?>">
                    <span class="art-card__head">
                        <strong class="art-card__title"><?= e(Elections::title($el)) ?></strong>
                        <span class="badge <?= $el['phase'] === 'open' ? 'badge--ok' : '' ?>"><?= e(t('elect.phase_' . ($el['phase'] === 'open' ? ($el['phase_vote'] === 'open' ? 'vote' : ($el['phase_apply'] === 'open' ? 'apply' : 'wait')) : $el['phase']))) ?></span>
                    </span>
                    <span class="muted"><?= t_html('elect.dates_short', ['a1' => ltime($el['apply_start'], 'd.m'), 'a2' => ltime($el['apply_end'], 'd.m H:i'), 'v1' => ltime($el['vote_start'], 'd.m'), 'v2' => ltime($el['vote_end'], 'd.m H:i')]) ?></span>
                    <span class="muted"><?= e(t('elect.seats_n', ['n' => (int) $el['seats']])) ?> · <?= e(t('elect.candidates_n', ['n' => (int) $el['candidates']])) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
