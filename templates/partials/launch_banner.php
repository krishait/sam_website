<?php
/**
 * New server launch banner (ServerLaunch::view()): home page (under the hero) and, compact, the cabinet.
 * $compact: the cabinet variant (no image, no text). The countdown is filled by app.js ([data-launch-left]) and the page
 * reloads at the launch, so the banner switches to «Сервер відкрито».
 */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\ServerLaunch;
use Sam\Repo\ShopRepo;

$v = ServerLaunch::view(Auth::user());
if ($v === null) {
    return;
}
$c = $v['c'];
$compact = !empty($compact);
$back = $compact ? 'cabinet' : 'home';
$image = $compact ? '' : ServerLaunch::imageUrl($c);
$text = $compact ? '' : ServerLaunch::text($c, 'text');
$open = $v['phase'] === 'open';
$left = $v['left'];
$unit = static fn (string $k, int $n): string => '<span class="launch__unit"><b data-launch-' . $k . '>' . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . '</b><small>' . e(t('launch.u_' . $k)) . '</small></span>';
?>
<section class="launch<?= $compact ? ' launch--compact card' : '' ?><?= $open ? ' is-open' : '' ?><?= $image !== '' ? ' launch--image' : '' ?>" id="launch" aria-labelledby="launch-title">
    <?php if ($image !== ''): ?>
        <img class="launch__bg" src="<?= e($image) ?>" alt="" loading="lazy" width="1600" height="600">
    <?php endif; ?>
    <div class="launch__body">
        <p class="launch__eyebrow"><?= e($open ? t('launch.opened', ['server' => $c['server_name']]) : t('launch.eyebrow', ['server' => $c['server_name']])) ?></p>
        <h2 class="launch__title" id="launch-title"><?= e(ServerLaunch::text($c, 'title')) ?></h2>
        <?php if ($text !== ''): ?>
            <p class="launch__text"><?= nl2br(e($text), false) ?></p>
        <?php endif; ?>

        <?php if (!$open): ?>
            <div class="launch__timer" data-launch-left="<?= $left ?>" role="timer" aria-label="<?= e(t('launch.timer_label')) ?>">
                <?= $unit('d', intdiv($left, 86400)) ?><?= $unit('h', intdiv($left % 86400, 3600)) ?><?= $unit('m', intdiv($left % 3600, 60)) ?><?= $unit('s', $left % 60) ?>
            </div>
            <p class="launch__when"><?= t_html('launch.when', ['t' => ltime($c['launch_at'], 'd.m.Y H:i')]) ?></p>
        <?php endif; ?>

        <?php if ($c['rewards'] !== []): ?>
            <div class="launch__rewards">
                <span class="launch__rewards-title"><?= e(t('launch.bonus')) ?>:</span>
                <ul class="launch__list">
                    <?php foreach ($c['rewards'] as $r): $row = $r['type'] === 'item' ? BattlePassController::item((int) $r['item']) : null; ?>
                        <li class="launch__reward rarity--<?= e((string) ($row['rarity'] ?? 'common')) ?>" title="<?= e(BattlePassController::rewardLabel($r)) ?>">
                            <span class="launch__icon"><?php if ($row !== null): ?><img src="<?= e(ShopRepo::iconUrl((string) $row['icon'])) ?>" alt="" width="40" height="40" loading="lazy"><?php else: ?><?= reward_symbol($r) ?><?php endif; ?></span>
                            <span class="launch__label"><?= e(BattlePassController::rewardLabel($r)) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($c['target_server'] !== null): ?>
                    <p class="launch__note"><?= e(t('launch.bound_note', ['server' => ServerLaunch::serverName($c['target_server'])])) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="launch__actions">
            <?php switch ($v['can']):
                case 'guest': ?>
                    <a class="btn btn--primary btn--lg" href="/launch/login"><?= e(t('launch.prereg')) ?></a>
                    <span class="launch__hint"><?= e(t('launch.guest_hint')) ?> <a href="/launch/login?to=register"><?= e(t('launch.guest_register')) ?></a></span>
                    <?php break;
                case 'register': ?>
                    <form method="post" action="/launch/register"><?= csrf_field() ?><input type="hidden" name="back" value="<?= $back ?>">
                        <button type="submit" class="btn btn--primary btn--lg"><?= e(t('launch.prereg')) ?></button></form>
                    <?php break;
                case 'verify': ?>
                    <span class="launch__hint launch__hint--warn"><?= e(t('launch.need_verified')) ?> <a href="/settings"><?= e(t('launch.to_settings')) ?></a></span>
                    <?php break;
                case 'banned': ?>
                    <span class="launch__hint launch__hint--warn"><?= e(t('launch.err_banned')) ?></span>
                    <?php break;
                case 'registered': ?>
                    <span class="launch__done">&#10004; <?= e(t('launch.you_registered')) ?></span>
                    <?php break;
                case 'claim': ?>
                    <form method="post" action="/launch/claim"><?= csrf_field() ?><input type="hidden" name="back" value="<?= $back ?>">
                        <button type="submit" class="btn btn--primary btn--lg"><?= e(t('launch.claim')) ?></button></form>
                    <?php break;
                case 'wait': ?>
                    <span class="launch__hint"><?= e(t('launch.err_wait')) ?></span>
                    <?php break;
                case 'claimed': ?>
                    <span class="launch__done">&#10004; <?= e(t('launch.you_claimed')) ?> <a href="/inventory"><?= e(t('nav.inventory')) ?> &rarr;</a></span>
                    <?php break;
                default: ?>
                    <span class="launch__hint"><?= e(t('launch.closed')) ?></span>
                    <?php if (!$compact): ?><a class="btn btn--ghost" href="#download"><?= e(t('home.download_game')) ?></a><?php endif; ?>
            <?php endswitch; ?>
            <?php if ($c['show_count'] && $v['count'] > 0): ?>
                <span class="launch__count"><?= e(t('launch.count', ['n' => number($v['count'])])) ?></span>
            <?php endif; ?>
        </div>
    </div>
</section>
