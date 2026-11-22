<?php
/** Top-up page: the monthly top-up ladder (TopUpLadder) — this month's G-Coins, the steps, claim buttons. */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\TopUpLadder;

if (!TopUpLadder::enabled()) {
    return;
}
$st = TopUpLadder::state((int) Auth::id());
$top = max(1, (int) end($st['steps'])['amount']);
$pct = (int) min(100, floor($st['total'] * 100 / $top));
?>
<section class="card ladder" id="ladder">
    <div class="streak__head">
        <h2 class="treasury__title">&#128200; <?= e(t('ladder.title')) ?></h2>
        <span class="muted"><?= t_html('ladder.month_total', ['n' => number($st['total']), 't' => ltime($st['ends'], 'd.m H:i')]) ?></span>
    </div>
    <div class="ladder__bar"><progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress></div>
    <ol class="ladder__steps">
        <?php foreach ($st['steps'] as $s): ?>
            <li class="ladder__step <?= $s['claimed'] !== null ? 'is-claimed' : ($s['reached'] ? 'is-ready' : '') ?>">
                <strong class="ladder__amount"><?= e(t('ladder.from', ['n' => number((int) $s['amount'])])) ?></strong>
                <span class="vip-lvl__gifts"><?php foreach ($s['rewards'] as $rw): ?><span class="vip-gift"><span class="pass__icon"><?= reward_symbol($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
                <?php if ($s['claimed'] !== null): ?>
                    <span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                <?php elseif ($s['reached']): ?>
                    <form method="post" action="/topup/ladder"><?= csrf_field() ?><input type="hidden" name="step" value="<?= (int) $s['amount'] ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                <?php else: ?>
                    <span class="muted"><?= e(t('ladder.left', ['n' => number((int) $s['amount'] - $st['total'])])) ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <p class="field__hint"><?= e(t('ladder.rules')) ?></p>
</section>
