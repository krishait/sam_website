<?php
/**
 * Cabinet → «Нагороди за передреєстрацію»: only for an account pre-registered for the active campaign. Before the
 * launch: the rewards and a countdown; after it: the claim button (ServerLaunch::claim: once, items bound to the new
 * server); then a done state. Hidden after the campaign's claim period or when it is turned off.
 */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\ServerLaunch;
use Sam\Repo\ShopRepo;

$v = ServerLaunch::view(Auth::user());
if ($v === null || $v['reg'] === null) {
    return;
}
$c = $v['c'];
?>
<section class="card launch-rewards" id="launch-rewards">
    <div class="streak__head">
        <h2 class="treasury__title">&#127873; <?= e(t('launch.rw_title', ['server' => $c['server_name']])) ?></h2>
        <?php if ($v['phase'] === 'soon'): ?><span class="muted"><?= e(t('launch.rw_in')) ?> <?= countdown($v['left']) ?></span><?php endif; ?>
    </div>
    <?php if ($c['rewards'] !== []): ?>
        <ul class="launch__list">
            <?php foreach ($c['rewards'] as $r): $row = $r['type'] === 'item' ? BattlePassController::item((int) $r['item']) : null; ?>
                <li class="launch__reward rarity--<?= e((string) ($row['rarity'] ?? 'common')) ?>">
                    <span class="launch__icon"><?php if ($row !== null): ?><img src="<?= e(ShopRepo::iconUrl((string) $row['icon'])) ?>" alt="" width="32" height="32" loading="lazy"><?php else: ?><?= reward_symbol($r) ?><?php endif; ?></span>
                    <span class="launch__label"><?= e(BattlePassController::rewardLabel($r)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($c['target_server'] !== null): ?><p class="launch__note"><?= e(t('launch.bound_note', ['server' => ServerLaunch::serverName($c['target_server'])])) ?></p><?php endif; ?>
    <?php endif; ?>
    <?php if ($v['can'] === 'registered'): ?>
        <p class="muted"><?= e(t('launch.rw_soon')) ?></p>
    <?php elseif ($v['can'] === 'claim'): ?>
        <form method="post" action="/launch/claim"><?= csrf_field() ?><input type="hidden" name="back" value="cabinet">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('launch.claim')) ?></button></form>
    <?php elseif ($v['can'] === 'wait'): ?>
        <p class="launch__hint"><?= e(t('launch.err_wait')) ?></p>
    <?php elseif ($v['can'] === 'claimed'): ?>
        <p class="launch__done">&#10004; <?= e(t('launch.you_claimed')) ?> <a href="/inventory"><?= e(t('nav.inventory')) ?> &rarr;</a></p>
    <?php endif; ?>
</section>
