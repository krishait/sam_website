<?php
/** /wheel: the wheel of fortune. The disc is drawn here (SVG); app.js spins it to the sector the server rolled. */
use Sam\Controller\BattlePassController;
use Sam\Controller\WheelController;

$sectors = $settings['sectors'];
$n = count($sectors);
$a = $n > 0 ? 360 / $n : 360;
$r = 96;
$pt = static fn (float $deg, float $rad): string => round($rad * sin(deg2rad($deg)), 3) . ',' . round(-$rad * cos(deg2rad($deg)), 3);
$short = static function (?array $rw): string {
    if ($rw === null) {
        return t('wheel.empty');
    }
    $label = BattlePassController::rewardLabel($rw);
    return mb_strlen($label) > 16 ? mb_substr($label, 0, 15) . '…' : $label;
};
?>
<div class="container cabinet wheel-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127905; <?= e(t('wheel.title')) ?></h1>
            <p class="page-sub"><?= e(t('wheel.sub')) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('wheel'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?php if (!$enabled): ?>
        <div class="empty card"><p><?= e(t('wheel.off')) ?></p></div>
    <?php else: ?>
        <section class="card wheel" data-wheel data-sectors="<?= $n ?>">
            <div class="wheel__stage">
                <span class="wheel__pointer" aria-hidden="true"></span>
                <svg class="wheel__svg" viewBox="-100 -100 200 200" role="img" aria-label="<?= e(t('wheel.title')) ?>">
                    <g class="wheel__disc" data-wheel-disc>
                        <?php foreach ($sectors as $i => $s): $from = $i * $a; $to = $from + $a; $mid = $from + $a / 2; ?>
                            <?php if ($n === 1): ?>
                                <circle r="<?= $r ?>" class="wheel__s wheel__s--0"></circle>
                            <?php else: ?>
                                <path class="wheel__s wheel__s--<?= $i % 4 ?><?= $s['reward'] === null ? ' is-empty' : '' ?>" d="M0,0 L<?= $pt($from, $r) ?> A<?= $r ?>,<?= $r ?> 0 <?= $a > 180 ? 1 : 0 ?> 1 <?= $pt($to, $r) ?> Z"></path>
                            <?php endif; ?>
                            <text class="wheel__t" transform="rotate(<?= round($mid, 3) ?>) translate(0,-58) rotate(90)" text-anchor="middle" dominant-baseline="middle"><?= e($short($s['reward'])) ?></text>
                        <?php endforeach; ?>
                        <circle r="<?= $r ?>" class="wheel__rim"></circle>
                    </g>
                    <circle r="14" class="wheel__hub"></circle>
                </svg>
            </div>
            <div class="wheel__side">
                <p class="wheel__left" data-wheel-left><?= e(WheelController::leftText($state)) ?></p>
                <form method="post" action="/wheel/spin" data-wheel-form>
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--primary btn--lg wheel__btn" data-wheel-btn <?= $state['free'] + $state['paid'] === 0 ? 'disabled' : '' ?>
                        data-free="<?= e(t('wheel.spin_free')) ?>" data-paid="<?= e(t('wheel.spin_paid', ['n' => number($state['price'])])) ?>">
                        <?= e($state['free'] > 0 ? t('wheel.spin_free') : ($state['paid'] > 0 ? t('wheel.spin_paid', ['n' => number($state['price'])]) : t('wheel.none_left'))) ?>
                    </button>
                </form>
                <p class="wheel__result" data-wheel-result aria-live="polite"></p>
                <details class="wheel__odds">
                    <summary><?= e(t('wheel.odds')) ?></summary>
                    <ul>
                        <?php foreach ($sectors as $i => $s): ?>
                            <li><span><?= e($s['reward'] !== null ? BattlePassController::rewardLabel($s['reward']) : t('wheel.empty')) ?></span><span class="muted"><?= e((string) $chances[$i]) ?>%</span></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
                <p class="field__hint"><?= e(t('wheel.rules')) ?></p>
            </div>
        </section>

        <section class="section wheel-history" id="history">
            <h2 class="page-title page-title--sub"><?= e(t('wheel.history')) ?></h2>
            <?php if (!$history): ?>
                <p class="muted"><?= e(t('wheel.history_none')) ?></p>
            <?php else: ?>
                <ul class="wheel-history__list">
                    <?php foreach ($history as $h): ?>
                        <li class="<?= $h['reward'] !== null ? 'is-won' : '' ?>">
                            <span class="muted"><?= ltime($h['at'], 'd.m H:i') ?></span>
                            <strong><?= e($h['reward'] !== null ? BattlePassController::rewardLabel($h['reward']) : t('wheel.empty')) ?></strong>
                            <span class="muted"><?= e($h['paid'] > 0 ? t('bhist.paid', ['n' => $h['paid']]) : t('bhist.free')) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
