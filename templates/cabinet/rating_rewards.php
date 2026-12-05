<?php
/** Cabinet → Нагороди за рейтинг: last week's places with their rewards, and what the top of each rating gets this week. */
use Sam\Controller\BattlePassController;
use Sam\Core\Config;
use Sam\Domain\RatingRewards;
use Sam\Repo\ShopRepo;

$icon = static function (array $r): string {
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="36" height="36" loading="lazy">';
    }
    return reward_symbol($r);
};
$gifts = static function (array $rewards) use ($icon): string {
    $h = '';
    foreach ($rewards as $rw) {
        $label = e(BattlePassController::rewardLabel($rw));
        $h .= '<span class="vip-gift" title="' . $label . '"><span class="pass__icon">' . $icon($rw) . '</span><span class="vip-gift__label">' . $label . '</span></span>';
    }
    return $h;
};
$places = static fn (array $t): string => $t['from'] === $t['to'] ? t('rrew.place', ['n' => $t['to']]) : t('rrew.places', ['from' => $t['from'], 'to' => $t['to']]);
?>
<div class="container cabinet vip-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127894; <?= e(t('rrew.title')) ?></h1>
            <p class="page-sub"><?= e(t('rrew.sub')) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('rating_rewards', 'bonuses'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?php if (!$ready || !$enabled): ?>
        <div class="empty card"><p><?= e(t('rrew.off')) ?></p></div>
    <?php else: ?>
        <h2 class="page-title page-title--sub"><?= e(t('rrew.last_week')) ?></h2>
        <?php if (!$frozen): ?>
            <div class="empty card"><p><?= e(t('rrew.not_frozen')) ?></p></div>
        <?php elseif (!$won): ?>
            <div class="empty card"><p><?= e(t('rrew.none_won')) ?></p></div>
        <?php else: ?>
            <ol class="vip-levels gbonus">
                <?php foreach ($won as $w): $server = (string) (Config::get('servers.' . $w['server']) ?? '#' . $w['server']); ?>
                    <li class="vip-lvl <?= $w['claimed'] === null ? 'is-reached' : '' ?>">
                        <span class="vip-lvl__meta">
                            <strong><?= e(RatingRewards::boardName($w['board'])) ?> · <?= e(t('rrew.place', ['n' => $w['place']])) ?></strong>
                            <span class="muted"><?= e($w['name']) ?> · <?= e($server) ?></span>
                        </span>
                        <span class="vip-lvl__gifts"><?= $gifts($w['rewards']) ?></span>
                        <span class="vip-lvl__state gbonus__state">
                            <?php if ($w['claimed'] !== null): ?>
                                <span class="badge badge--ok" title="<?= e(ltime_text($w['claimed'])) ?>">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                            <?php else: ?>
                                <form method="post" action="/cabinet/rating-rewards/claim" class="gbonus__form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="server" value="<?= (int) $w['server'] ?>">
                                    <input type="hidden" name="board" value="<?= e($w['board']) ?>">
                                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button>
                                </form>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p class="field__hint"><?= t_html('rrew.claim_until', ['t' => ltime($ends, 'd.m.Y H:i')]) ?></p>
        <?php endif; ?>

        <h2 class="page-title page-title--sub"><?= e(t('rrew.this_week')) ?></h2>
        <p class="page-sub"><?= t_html('rrew.this_week_hint', ['t' => ltime($ends, 'd.m.Y H:i')]) ?></p>
        <div class="rrew-boards">
            <?php foreach ($settings['boards'] as $board => $b): if (!$b['on'] || !$b['tiers']) continue; ?>
                <article class="card rrew-board">
                    <h3 class="rrew-board__title"><a href="/rating?sort=<?= e($board) ?>"><?= e(RatingRewards::boardName($board)) ?></a></h3>
                    <ul class="rrew-tiers">
                        <?php foreach (RatingRewards::ranges($b['tiers']) as $tier): ?>
                            <li><span class="rrew-tiers__place"><?= e($places($tier)) ?></span><span class="vip-lvl__gifts"><?= $gifts($tier['rewards']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
