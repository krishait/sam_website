<?php /** @var array $online Online::widget() */ ?>
<div class="container narrow status-page">
    <h1 class="page-title"><?= e(t('status.title')) ?></h1>
    <p class="page-sub"><?= e(t('status.sub')) ?></p>
    <?php if ($online['accounts'] !== null): ?>
        <p class="status-page__today"><?= e(t('home.online_today', ['n' => number($online['accounts'])])) ?></p>
    <?php endif; ?>
    <div class="status-grid">
        <?php foreach ($all as $id => $name): $s = $byId[$id] ?? null; ?>
            <section class="card status-card <?= $s ? 'is-up' : 'is-down' ?>">
                <header class="status-card__head">
                    <span class="status-dot" aria-hidden="true"></span>
                    <h2 class="status-card__name"><?= e($name) ?></h2>
                    <span class="status-card__state"><?= e($s ? t('status.up') : t('status.down')) ?></span>
                </header>
                <?php if ($s): ?>
                    <p class="status-card__now"><?= e(t('home.online_now')) ?>: <strong><?= e(number($s['n'])) ?></strong></p>
                    <?php if ($s['lines']): ?>
                        <ul class="status-lines">
                            <?php foreach ($s['lines'] as $l): ?>
                                <li class="<?= $l['closed'] ? 'is-closed' : '' ?>">
                                    <span><?= e(t('status.line', ['n' => $l['line']])) ?></span>
                                    <strong><?= $l['closed'] ? e(t('status.line_closed')) : e(number($l['n'])) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <p class="field__hint"><?= e(t('status.updated')) ?></p>
</div>
