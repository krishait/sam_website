<?php
/** @var array $f Finance::stats() */
$usd = static fn (int $gc) => '$' . number(intdiv($gc, max(1, (int) $f['gc_per_usd'])));
$max = max(1, ...array_column($f['chart'], 'total'));
$coin = '<img class="coin" src="' . e(currency_icon('goldcoins')) . '" alt="G-Coins" width="16" height="16">';
?>
<div class="container store finance">
    <h1 class="sr-only"><?= e(t('finance.title')) ?></h1>
    <div class="finance__grid">
        <section class="card finance__card finance__goal">
            <h2 class="finance__h"><?= e(t('finance.goal')) ?> <span class="muted">(<?= e('$' . number($f['goal_usd'])) ?>)</span></h2>
            <p class="finance__big"><?= e(number($f['month_total'])) ?> <span class="muted">/ <?= e(number($f['goal'])) ?></span> <?= $coin ?></p>
            <progress class="progress finance__progress" value="<?= (int) $f['percent'] ?>" max="100"><?= (int) $f['percent'] ?>%</progress>
            <p class="muted finance__note"><?= e(t('finance.progress', ['p' => $f['percent'], 'got' => $usd($f['month_total']), 'goal' => '$' . number($f['goal_usd'])])) ?></p>

            <div class="finance__reserve <?= $f['reserve_usd'] < $f['goal_usd'] ? 'is-low' : '' ?>">
                <span class="finance__reserve-icon" aria-hidden="true">&#127974;</span>
                <div>
                    <p class="finance__label"><?= e(t('finance.reserve')) ?></p>
                    <p class="finance__reserve-value"><?= e(number($f['reserve'])) ?> <?= $coin ?> <span class="muted">(<?= e('$' . number($f['reserve_usd'])) ?>)</span></p>
                    <p class="muted finance__note"><?= e(t('finance.reserve_months', ['n' => $f['reserve_months']])) ?></p>
                </div>
            </div>
            <p class="muted finance__note">&#128177; <?= e(t('finance.rate', ['n' => number($f['gc_per_usd'])])) ?></p>
            <a class="btn btn--primary" href="/topup"><?= e(t('finance.support')) ?></a>
        </section>

        <section class="card finance__card">
            <h2 class="finance__h"><?= e(t('finance.where_title')) ?></h2>
            <p><?= e(t('finance.where_text')) ?></p>
            <ul class="finance__list">
                <?php for ($i = 1; $i <= 5; $i++): ?><li><?= e(t('finance.where_' . $i)) ?></li><?php endfor; ?>
            </ul>
        </section>

        <section class="card finance__card finance__chart-card">
            <h2 class="finance__h"><?= e(t('finance.chart')) ?></h2>
            <svg class="finance__chart" viewBox="0 0 600 230" role="img" aria-label="<?= e(t('finance.chart')) ?>">
                <?php foreach ($f['chart'] as $i => $c):
                    $h = (int) round(170 * $c['total'] / $max);
                    $x = 10 + $i * 49;
                    $month = (int) substr($c['ym'], 5, 2);
                ?>
                    <g class="finance__bar <?= $i === 11 ? 'is-now' : '' ?>">
                        <title><?= e(t('month.' . $month) . ' ' . substr($c['ym'], 0, 4) . ': ' . number($c['total']) . ' G-Coins') ?></title>
                        <rect x="<?= $x ?>" y="<?= 190 - $h ?>" width="36" height="<?= max(2, $h) ?>" rx="5"></rect>
                        <?php if ($c['total'] > 0): ?><text class="finance__bar-value" x="<?= $x + 18 ?>" y="<?= 184 - $h ?>" text-anchor="middle"><?= e($c['total'] >= 10000 ? round($c['total'] / 1000) . 'k' : number($c['total'])) ?></text><?php endif; ?>
                        <text class="finance__bar-label" x="<?= $x + 18 ?>" y="212" text-anchor="middle"><?= e(mb_substr(t('month.' . $month), 0, 3)) ?></text>
                    </g>
                <?php endforeach; ?>
            </svg>
        </section>

        <?php if ($f['show_names']): ?>
            <section class="card finance__card">
                <h2 class="finance__h"><?= e(t('finance.top')) ?></h2>
                <div class="finance__tops">
                    <?php foreach (['top_all' => t('finance.all_time'), 'top_month' => t('finance.this_month')] as $key => $label): ?>
                        <div>
                            <h3 class="finance__label"><?= e($label) ?></h3>
                            <?php if (!$f[$key]): ?>
                                <p class="muted"><?= e(t('finance.top_empty')) ?></p>
                            <?php else: ?>
                                <ol class="finance__rank">
                                    <?php foreach ($f[$key] as $i => $r): ?>
                                        <li class="<?= $i < 3 ? 'is-top' . ($i + 1) : '' ?>"><span class="finance__name"><?= e($r['name']) ?></span><span class="finance__sum"><?= e(number($r['total'])) ?></span></li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="card finance__card">
                <h2 class="finance__h"><?= e(t('finance.recent')) ?></h2>
                <?php if (!$f['recent']): ?>
                    <p class="muted"><?= e(t('finance.recent_empty')) ?></p>
                <?php else: ?>
                    <ul class="finance__recent">
                        <?php foreach ($f['recent'] as $r): ?>
                            <li><span><span class="finance__name"><?= e($r['name']) ?></span><small class="muted"><?= ltime(strtotime($r['at']), 'd.m H:i') ?></small></span><strong class="finance__plus">+<?= e(number($r['amount'])) ?> <?= $coin ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
    <p class="muted finance__updated"><?= t_html('finance.updated', ['t' => ltime((int) $f['at'], 'H:i')]) ?></p>
</div>
