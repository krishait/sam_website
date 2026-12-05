<?php
/** Cabinet → VIP rewards: levels 1-100 with their shop discount and gift; each gift claimed once. */
use Sam\Controller\BattlePassController;
use Sam\Domain\Vip;
use Sam\Repo\ShopRepo;

$level = (int) $vip['level'];
$hasItems = false;
foreach ($levels as $l) {
    foreach ($l['rewards'] as $r) {
        $hasItems = $hasItems || $r['type'] === 'item';
    }
}
$icon = static function (array $r): string {
    if ($r['type'] === 'item') {
        $row = BattlePassController::item((int) $r['item']);
        if ($row !== null) {
            return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="36" height="36" loading="lazy">';
        }
    }
    return reward_symbol($r);
};
?>
<div class="container cabinet vip-page">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('vip.rewards_title')) ?></h1>
            <p class="page-sub"><?= e(t('vip.rewards_sub')) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('vip_rewards', 'bonuses'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <section class="card vip-page__top">
        <span class="vip-frame vip-frame--md <?= e(Vip::frameClass($level)) ?>">
            <img class="vip-photo" src="<?= e(\Sam\Domain\Account::avatarOrDefault(\Sam\Auth\Auth::user())) ?>" alt="" width="84" height="84">
            <?php if ($level > 0): ?><span class="vip-badge">VIP <?= $level ?></span><?php endif; ?>
        </span>
        <div class="vip-page__state">
            <p><strong><?= e(t('cabinet.vip_level', ['n' => $level])) ?></strong><?php if ($level > 0): ?> · <span class="vip-title">&#9813; <?= e(Vip::title($level)) ?></span><?php endif; ?></p>
            <p class="muted"><?= e(t('cabinet.donated')) ?>: <strong><?= e(number($vip['total'])) ?></strong> GC<?php if ($vip['discount'] > 0): ?> · <?= e(t('shop.vip_discount', ['n' => $vip['discount']])) ?><?php endif; ?></p>
            <?php if ($vip['next_at'] !== null):
                $span = max(1, $vip['next_at'] - $vip['current_at']);
                $pct = (int) min(100, max(0, round(($vip['total'] - $vip['current_at']) / $span * 100)));
            ?>
                <progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
                <p class="muted"><?= e(t('cabinet.vip_next', ['n' => $level + 1, 'left' => number($vip['next_at'] - $vip['total'])])) ?> <a href="/topup"><?= e(t('nav.topup')) ?> &rarr;</a></p>
            <?php else: ?>
                <p class="muted"><?= e(t('cabinet.vip_max')) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('vip.rewards_off')) ?></span></div>
    <?php endif; ?>

    <?php /* One form: the character select applies to every "Claim" button (each button posts its level). */ ?>
    <form method="post" action="/cabinet/vip-rewards/claim" class="vip-rewards" data-vip-claim>
        <?= csrf_field() ?>
        <?php if ($hasItems): ?>
            <label class="field vip-rewards__char">
                <span class="field__label"><?= e(t('vip.send_items_to')) ?></span>
                <select class="input input--select input--full" name="character">
                    <option value=""><?= e(t('vip.to_inventory')) ?></option>
                    <?php foreach ($characters as $c): ?>
                        <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>

        <ol class="vip-levels">
            <?php foreach ($levels as $i => $l): $n = $i + 1;
                $reached = $level >= $n;
                $done = isset($claimed[$n]);
            ?>
                <li class="vip-lvl <?= $reached ? 'is-reached' : '' ?> <?= $n === $level ? 'is-current' : '' ?>" id="lvl-<?= $n ?>">
                    <span class="vip-lvl__badge <?= e(Vip::frameClass($n)) ?>"><span class="vip-badge vip-badge--inline">VIP <?= $n ?></span></span>
                    <span class="vip-lvl__meta">
                        <span><?= e(number($l['at'])) ?> GC</span>
                        <span class="muted"><?= e(t('vip.discount_short', ['n' => $l['discount']])) ?> · <?= e(t('vip.chest_short', ['n' => number(Vip::chestCoins($n))])) ?></span>
                    </span>
                    <span class="vip-lvl__gifts">
                        <?php if (!$l['rewards']): ?>
                            <span class="muted">—</span>
                        <?php else: foreach ($l['rewards'] as $r): ?>
                            <span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($r)) ?>"><span class="pass__icon"><?= $icon($r) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($r)) ?></span></span>
                        <?php endforeach; endif; ?>
                    </span>
                    <span class="vip-lvl__state">
                        <?php if (!$l['rewards']): ?>
                        <?php elseif ($done): ?>
                            <span class="badge badge--ok" title="<?= e(ltime_text((string) $claimed[$n])) ?>">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                        <?php elseif ($reached && $ready): ?>
                            <button type="submit" name="level" value="<?= $n ?>" class="btn btn--primary btn--sm" data-busy-text="<?= e(t('inventory.sending')) ?>"><?= e(t('bp.claim')) ?></button>
                        <?php else: ?>
                            <span class="muted" title="<?= e(t('vip.locked_hint', ['n' => $n])) ?>">&#128274;</span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
    </form>
</div>
