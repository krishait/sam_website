<?php
/**
 * «Бонуси» (/bonuses, in the game /game/bonuses): what can be taken now (BonusCenter) with «Забрати все», then every
 * reward block (partials/reward_blocks). Entries whose block is on this page are not listed twice: «Забрати все» takes
 * them and the block below has its own button.
 */
use Sam\Controller\BattlePassController;
use Sam\Repo\ShopRepo;

$icon = static function (array $r): string {
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="32" height="32" loading="lazy">';
    }
    return reward_symbol($r);
};
$here = ['cases', 'holiday', 'birthday', 'pass', 'mod-reward', 'comeback', 'server-bonus', 'launch-rewards', 'server-goals'];
$groups = [];
foreach ($entries as $e) {
    if (preg_match('~^/bonuses#([a-z\-]+)$~', $e['href'], $m) && in_array($m[1], $here, true)) {
        continue; // its block is below
    }
    $groups[$e['group']][] = $e;
}
$order = ['bcenter.g_daily', 'bcenter.g_special', 'bcenter.g_progress', 'bcenter.g_guild'];
uksort($groups, static fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
$auto = count(array_filter($entries, static fn ($e) => $e['auto']));
// The rest of the cabinet / game counter: cases, the wheel, gifts that need a character (taken on their own).
$apart = array_values(array_filter($entries, static fn ($e) => !$e['auto']));
?>
<div class="container cabinet bcenter">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127873; <?= e(t('nav.bonuses')) ?></h1>
            <p class="page-sub"><?= e(t('bcenter.sub')) ?></p>
        </div>
    </header>
    <p class="profile__links game-links">
        <a class="btn btn--ghost btn--sm" href="/cabinet/vip-rewards">&#128081; <?= e(t('vip.rewards_title')) ?><?php if ($vipGifts > 0): ?> <span class="nav__badge"><?= (int) $vipGifts ?></span><?php endif; ?></a>
        <a class="btn btn--ghost btn--sm" href="/cabinet/guild-rewards">&#9873; <?= e(t('gbonus.title')) ?><?php if ($guildGifts > 0): ?> <span class="nav__badge"><?= (int) $guildGifts ?></span><?php endif; ?></a>
        <?php if ($questsOn): ?><a class="btn btn--ghost btn--sm" href="/cabinet/quests">&#127919; <?= e(t('quest.title')) ?><?php if ($questsDone > 0): ?> <span class="nav__badge"><?= (int) $questsDone ?></span><?php endif; ?></a><?php endif; ?>
        <?php if (\Sam\Domain\RatingRewards::enabled()): ?><a class="btn btn--ghost btn--sm" href="/cabinet/rating-rewards">&#127894; <?= e(t('rrew.title')) ?><?php if ($ratingGifts > 0): ?> <span class="nav__badge"><?= (int) $ratingGifts ?></span><?php endif; ?></a><?php endif; ?>
        <?php if (\Sam\Domain\Wheel::enabled()): ?><a class="btn btn--ghost btn--sm" href="/wheel">&#127905; <?= e(t('wheel.title')) ?></a><?php endif; ?>
        <a class="btn btn--ghost btn--sm" href="/promo">&#127915; <?= e(t('promo.link')) ?></a>
    </p>

    <?php if ($summary): ?>
        <section class="card bcenter__summary">
            <h2 class="bcenter__summary-title"><?= e(t('bcenter.summary')) ?></h2>
            <ul>
                <?php foreach ($summary as $s): ?>
                    <li class="<?= $s['ok'] ? 'is-ok' : 'is-fail' ?>"><?= $s['ok'] ? '&#10004;' : '&#10006;' ?> <strong><?= e($s['title']) ?></strong> — <?= e($s['text']) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (!$entries): ?>
        <p class="muted"><?= e(t('bcenter.empty')) ?></p>
    <?php else: ?>
        <?php if ($auto > 0 || $apart): ?>
            <div class="bcenter__all">
                <?php if ($auto > 0): ?>
                    <form method="post" action="/bonuses/claim-all">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--primary btn--lg" data-busy-text="<?= e(t('bcenter.claiming')) ?>">&#127873; <?= e(t('bcenter.claim_all', ['n' => $auto])) ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($apart): ?>
                    <p class="bcenter__apart"><?= e(t($auto > 0 ? 'bcenter.apart_more' : 'bcenter.apart_only', ['n' => array_sum(array_column($apart, 'n'))])) ?>
                        <?php foreach ($apart as $a): ?>
                            <a class="chip" href="<?= e($a['href']) ?>"><?= $a['icon'] ?> <?= e($a['n'] > 1 ? t('bcenter.apart_' . ($a['id'] === 'wheel' ? 'wheel' : 'cases'), ['n' => $a['n']]) : $a['title']) ?> <?= str_starts_with($a['href'], '/bonuses#') ? '&#8595;' : '&#8594;' ?></a>
                        <?php endforeach; ?>
                    </p>
                <?php else: ?>
                    <span class="muted"><?= e(t('bcenter.claim_all_hint')) ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php foreach ($groups as $group => $list): ?>
            <h2 class="page-title page-title--sub"><?= e(t($group)) ?></h2>
            <ul class="bcenter__list">
                <?php foreach ($list as $e): ?>
                    <li class="card bcenter__item <?= $e['claim'] !== null ? 'is-ready' : '' ?>">
                        <span class="bcenter__icon" aria-hidden="true"><?= $e['icon'] ?></span>
                        <div class="bcenter__body">
                            <strong class="bcenter__name"><?= e($e['title']) ?></strong>
                            <?php if ($e['rewards']): ?>
                                <span class="vip-lvl__gifts"><?php foreach ($e['rewards'] as $rw): ?><span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $icon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
                            <?php endif; ?>
                            <?php if ($e['note']): ?><small class="muted"><?= e($e['note']) ?></small><?php endif; ?>
                        </div>
                        <div class="bcenter__act">
                            <?php if ($e['claim'] !== null): ?>
                                <form method="post" action="/bonuses/claim"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($e['id']) ?>">
                                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                            <?php endif; ?>
                            <a class="btn btn--ghost btn--sm" href="<?= e($e['href']) ?>"><?= e(t($e['claim'] !== null ? 'bcenter.open' : 'bcenter.go')) ?></a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    <?php endif; ?>

    <?= \Sam\Core\View::partial('reward_blocks', $blocks) ?>
</div>
