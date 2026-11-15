<?php
/** @var array|null $giveaway @var array|null $gw @var array $lastWinners */
// Names open the mini profile; the VIP level as in the rating; amounts with the G-Coin icon.
$coin = '<img class="coin" src="' . e(currency_icon('goldcoins')) . '" alt="G-Coins" width="16" height="16">';
$gwVip = \Sam\Domain\Vip::levelsByAccount(array_merge(array_column($gw['top'] ?? [], 'account'), array_column($lastWinners, 'account')));
$who = static function (array $p) use ($gwVip): string {
    $html = profile_link((int) ($p['id'] ?? 0), (string) ($p['realName'] ?: $p['username']), 'gw__name');
    if ($lv = $gwVip[(string) ($p['account'] ?? '')] ?? 0) {
        $html .= ' <span class="' . e(\Sam\Domain\Vip::frameClass((int) $lv)) . '"><span class="vip-badge vip-badge--inline" title="' . e(\Sam\Domain\Vip::title((int) $lv)) . '">VIP ' . (int) $lv . '</span></span>';
    }
    return $html;
};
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
                <div class="gw__stat gw__stat--pool"><small><?= e(t('gw.pool')) ?></small><strong><?= e(number((int) $giveaway['prize_pool'])) ?></strong><span><?= $coin ?> G-Coins</span></div>
                <div class="gw__stat"><small><?= e(t('gw.places')) ?></small><strong><?= (int) $giveaway['winners_count'] ?></strong></div>
                <div class="gw__stat"><small><?= e(t('gw.participants')) ?></small><strong><?= (int) $gw['participants'] ?></strong></div>
                <div class="gw__stat"><small><?= e(t('gw.ends_in')) ?></small>
                    <?= countdown($left) ?>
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
                                <li><span class="gw__who"><?= $who($p) ?></span><strong class="gw__amount"><?= e(number($p['total'])) ?><?= $coin ?></strong></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
                <div>
                    <h3 class="gw__h"><?= e(t('gw.last')) ?></h3>
                    <?php if (!$lastWinners): ?><p class="muted"><?= e(t('gw.last_empty')) ?></p><?php else: ?>
                        <ol class="gw__list">
                            <?php foreach ($lastWinners as $w): ?>
                                <li><span class="gw__who"><?= $who($w) ?></span><strong class="gw__amount">+<?= e(number((int) $w['prize_amount'])) ?><?= $coin ?></strong></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
            </div>
            <p class="field__hint"><?= e(t('gw.rules')) ?></p>
        </div>
    <?php endif; ?>
</section>
