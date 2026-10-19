<?php
/** @var array|null $giveaway @var array|null $gw @var array $lastWinners */
?>
<section class="section" id="giveaway">
    <h2 class="section__title"><?= e(t('gw.title')) ?></h2>
    <?php if (!$giveaway): ?>
        <div class="empty card"><p><?= e(t('gw.none')) ?></p></div>
    <?php else:
        $left = (int) $giveaway['seconds_left'];
    ?>
        <div class="gw card">
            <div class="gw__stats">
                <div class="gw__stat gw__stat--pool"><small><?= e(t('gw.pool')) ?></small><strong><?= e(number((int) $giveaway['prize_pool'])) ?></strong><span>G-Coins</span></div>
                <div class="gw__stat"><small><?= e(t('gw.places')) ?></small><strong><?= (int) $giveaway['winners_count'] ?></strong></div>
                <div class="gw__stat"><small><?= e(t('gw.participants')) ?></small><strong><?= (int) $gw['participants'] ?></strong></div>
                <div class="gw__stat"><small><?= e(t('gw.ends_in')) ?></small>
                    <strong data-countdown="<?= $left ?>"><?= e(t('gw.time', ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60)])) ?></strong>
                </div>
            </div>

            <div class="gw__me">
                <?php if ($gw['eligible']): ?>
                    <p class="gw__line gw__line--ok"><?= e(t('gw.in', ['n' => number($gw['bought']), 'c' => $gw['chance']])) ?>
                        <?php if ($gw['rank']): ?> · <?= e(t('gw.rank', ['n' => $gw['rank']])) ?><?php endif; ?></p>
                <?php elseif ($gw['bought'] > 0 && !$gw['active']): ?>
                    <p class="gw__line gw__line--warn"><?= e(t('gw.need_activity')) ?></p>
                <?php else: ?>
                    <p class="gw__line"><?= e(t('gw.how')) ?></p>
                <?php endif; ?>
            </div>

            <div class="gw__cols">
                <div>
                    <h3 class="gw__h"><?= e(t('gw.top')) ?></h3>
                    <?php if (!$gw['top']): ?><p class="muted"><?= e(t('gw.top_empty')) ?></p><?php else: ?>
                        <ol class="gw__list">
                            <?php foreach ($gw['top'] as $p): ?>
                                <li><span><?= e($p['realName'] ?: $p['username']) ?></span><strong><?= e(number($p['total'])) ?></strong></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
                <div>
                    <h3 class="gw__h"><?= e(t('gw.last')) ?></h3>
                    <?php if (!$lastWinners): ?><p class="muted"><?= e(t('gw.last_empty')) ?></p><?php else: ?>
                        <ol class="gw__list">
                            <?php foreach ($lastWinners as $w): ?>
                                <li><span><?= e($w['realName'] ?: $w['username']) ?></span><strong>+<?= e(number((int) $w['prize_amount'])) ?></strong></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
            </div>
            <p class="field__hint"><?= e(t('gw.rules')) ?></p>
        </div>
    <?php endif; ?>
</section>
