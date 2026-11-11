<?php
/**
 * New server launch strip inside the home hero (seen without scrolling): server name, countdown and one button
 * (pre-register / take the bonus; a done state after that). «Детальніше» scrolls to the full banner under the hero
 * (partials/launch_banner.php, #launch). Only while a campaign is active (ServerLaunch::view()).
 */
use Sam\Auth\Auth;
use Sam\Domain\ServerLaunch;

$v = ServerLaunch::view(Auth::user());
if ($v === null) {
    return;
}
$c = $v['c'];
$open = $v['phase'] === 'open';
$left = $v['left'];
$unit = static fn (string $k, int $n): string => '<span class="launch__unit"><b data-launch-' . $k . '>' . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . '</b><small>' . e(t('launch.u_' . $k)) . '</small></span>';
?>
<div class="launch-strip<?= $open ? ' is-open' : '' ?>" id="launch-hero" role="region" aria-label="<?= e(t('launch.default_title', ['server' => $c['server_name']])) ?>">
    <div class="launch-strip__info">
        <span class="launch-strip__eyebrow"><?= e($open ? t('launch.strip_open') : t('launch.strip_soon')) ?></span>
        <span class="launch-strip__name"><?= e($c['server_name']) ?></span>
    </div>
    <?php if (!$open): ?>
        <div class="launch-strip__timer launch__timer" data-launch-left="<?= $left ?>" role="timer" aria-label="<?= e(t('launch.timer_label')) ?>"
             title="<?= e(t('launch.timer_label')) ?>">
            <?= $unit('d', intdiv($left, 86400)) ?><?= $unit('h', intdiv($left % 86400, 3600)) ?><?= $unit('m', intdiv($left % 3600, 60)) ?><?= $unit('s', $left % 60) ?>
        </div>
    <?php endif; ?>
    <div class="launch-strip__act">
        <?php switch ($v['can']):
            case 'guest': ?>
                <a class="btn btn--primary btn--sm" href="/launch/login"><?= e(t('launch.prereg')) ?></a>
                <?php break;
            case 'register': ?>
                <form method="post" action="/launch/register"><?= csrf_field() ?><input type="hidden" name="back" value="home">
                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('launch.prereg')) ?></button></form>
                <?php break;
            case 'claim': ?>
                <form method="post" action="/launch/claim"><?= csrf_field() ?><input type="hidden" name="back" value="home">
                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('launch.claim')) ?></button></form>
                <?php break;
            case 'registered': ?>
                <span class="launch-strip__state">&#10004; <?= e(t('launch.strip_registered')) ?></span>
                <?php break;
            case 'claimed': ?>
                <span class="launch-strip__state">&#10004; <?= e(t('launch.strip_claimed')) ?></span>
                <?php break;
            case 'wait': ?>
                <span class="launch-strip__state launch-strip__state--warn"><?= e(t('launch.strip_wait')) ?></span>
                <?php break;
            case 'verify': ?>
                <a class="launch-strip__state launch-strip__state--warn" href="/settings"><?= e(t('launch.strip_verify')) ?></a>
                <?php break;
        endswitch; ?>
        <a class="launch-strip__more" href="#launch"><?= e(t('launch.more_info')) ?> &darr;</a>
    </div>
</div>
