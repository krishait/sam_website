<?php
/** Admin → Статистика бонусів: what every bonus mechanic handed out in a period (BonusLedger). */
use Sam\Controller\BonusStatsController;

$t = $stats['total'];
$maxDay = max(1, ...array_map(static fn ($d) => $d['gc'], $stats['days'] ?: [['gc' => 1]]));
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('bstat.title')) ?></h1>
            <p class="page-sub"><?= e(t('bstat.sub')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('bstat.not_ready')) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/bonus-stats/cap" class="card admin-form form" id="cap">
        <?= csrf_field() ?>
        <h2 class="admin-box__title">&#128737; <?= e(t('bcap.title')) ?></h2>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('bcap.field')) ?></span><input class="input" type="number" min="0" name="gc" value="<?= (int) $cap ?>"></label>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </div>
        <p class="field__hint"><?= e(t('bcap.hint')) ?></p>
        <?php if ($cap > 0 && $capHits['count'] > 0): ?>
            <div class="alert alert--warn"><span><?= e(t('bcap.hits', ['n' => $capHits['count'], 'a' => $capHits['accounts'], 'lost' => number($capHits['lost'])])) ?></span></div>
        <?php endif; ?>
    </form>

    <div class="sorts" role="group">
        <?php foreach (array_keys(BonusStatsController::PERIODS) as $p): ?>
            <a class="chip <?= $period === (string) $p ? 'is-active' : '' ?>" href="/admin/bonus-stats?period=<?= e((string) $p) ?>"><?= e(t('bstat.p_' . $p)) ?></a>
        <?php endforeach; ?>
    </div>
    <p class="muted"><?= e(date('d.m.Y', $from)) ?> – <?= e(date('d.m.Y', $to - 1)) ?></p>

    <div class="bstat-totals">
        <div class="card"><span class="muted"><?= e(t('bstat.gc')) ?></span><strong><?= coin_img('goldcoins', 18) ?> <?= e(number($t['gc'])) ?></strong></div>
        <div class="card"><span class="muted"><?= e(t('bstat.bc')) ?></span><strong><?= coin_img('coins', 18) ?> <?= e(number($t['bc'])) ?></strong></div>
        <div class="card"><span class="muted"><?= e(t('bstat.premium')) ?></span><strong>&#9813; <?= e(number($t['premium'])) ?></strong></div>
        <div class="card"><span class="muted"><?= e(t('bstat.items')) ?></span><strong>&#127873; <?= e(number($t['items'])) ?></strong></div>
        <div class="card"><span class="muted"><?= e(t('bstat.accounts')) ?></span><strong><?= e(number($t['accounts'])) ?></strong></div>
    </div>

    <?php if (!$stats['rows']): ?>
        <div class="empty card"><p><?= e(t('bstat.none')) ?></p></div>
    <?php else: ?>
        <div class="card table-card"><div class="table-wrap"><table class="table table--compact">
            <thead><tr><th><?= e(t('bstat.source')) ?></th><th><?= e(t('bstat.times')) ?></th><th><?= e(t('bstat.accounts')) ?></th><th>GC</th><th>BC</th><th><?= e(t('bstat.premium')) ?></th><th><?= e(t('bstat.items')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($stats['rows'] as $r): ?>
                <tr><td><?= e(BonusStatsController::sourceName($r['source'])) ?></td><td><?= e(number($r['times'])) ?></td><td><?= e(number($r['accounts'])) ?></td>
                    <td><?= e(number($r['gc'])) ?></td><td><?= e(number($r['bc'])) ?></td><td><?= e(number($r['premium'])) ?></td><td><?= e(number($r['items'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div></div>

        <?php if (count($stats['days']) > 1): ?>
            <h2 class="page-title page-title--sub"><?= e(t('bstat.by_day')) ?></h2>
            <div class="card bstat-days">
                <?php foreach ($stats['days'] as $d): $w = (int) round($d['gc'] * 100 / $maxDay); ?>
                    <div class="bstat-day"><span class="bstat-day__date"><?= e(date('d.m', strtotime($d['day']))) ?></span>
                        <progress class="progress bstat-day__bar" value="<?= $w ?>" max="100"><?= $w ?>%</progress>
                        <span class="bstat-day__n"><?= e(number($d['gc'])) ?> GC<?= $d['bc'] > 0 ? ' · ' . e(number($d['bc'])) . ' BC' : '' ?></span></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($top): ?>
            <h2 class="page-title page-title--sub"><?= e(t('bstat.top')) ?></h2>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('bstat.account')) ?></th><th>GC</th><th>BC</th><th><?= e(t('bstat.times')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($top as $u): ?>
                    <tr><td><a href="/admin/users/<?= (int) $u['id'] ?>"><?= e($u['username']) ?></a></td><td><?= e(number((int) $u['gc'])) ?></td><td><?= e(number((int) $u['bc'])) ?></td><td><?= e(number((int) $u['times'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    <?php endif; ?>
    <p class="field__hint"><?= e(t('bstat.hint')) ?></p>
</div>
