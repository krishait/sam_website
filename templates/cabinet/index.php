<?php
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;

$servers = Config::get('servers', []);
$serverName = static fn (int $n): string => $servers[$n] ?? t('cabinet.server_n', ['n' => $n]);
$coinLabel = static function (string $currency) use ($serverName): string {
    if ($currency === 'goldcoins') {
        return 'G-Coins';
    }
    $n = $currency === 'coins' ? 1 : (int) substr($currency, 5);
    return 'B-Coins · ' . $serverName($n);
};
$premiumActive = \Sam\Domain\CaseOpener::premiumActive($user);
$caseCaps = ['daily' => 3, 'weekly' => 4, 'premium' => 12];
$serverChosen = (int) $user['bonus_svr'] >= 1 && (int) $user['bonus_svr'] <= 5;
// /cabinet opened in the game: the bonus blocks are on the "Bonuses" tab (/game/bonuses), not here.
$gameCabinet = empty($gameBonus) && game_mode();
?>
<div class="container cabinet <?= empty($gameBonus) ? '' : 'cabinet--game' ?>">

    <?php if (!empty($gameBonus)): /* /game/bonuses: in-game page, only what can be taken */ ?>
    <p class="profile__links game-links">
        <a class="btn btn--ghost btn--sm" href="/cabinet/vip-rewards">&#127873; <?= e(t('vip.rewards_title')) ?><?php if ($vipGifts > 0): ?> <span class="nav__badge"><?= $vipGifts ?></span><?php endif; ?></a>
        <a class="btn btn--ghost btn--sm" href="/cabinet/guild-rewards">&#9873; <?= e(t('gbonus.title')) ?><?php if ($guildGifts > 0): ?> <span class="nav__badge"><?= $guildGifts ?></span><?php endif; ?></a>
        <?php if ($questsOn): ?><a class="btn btn--ghost btn--sm" href="/cabinet/quests">&#127919; <?= e(t('quest.title')) ?><?php if ($questsDone > 0): ?> <span class="nav__badge"><?= $questsDone ?></span><?php endif; ?></a><?php endif; ?>
        <a class="btn btn--ghost btn--sm" href="/promo">&#127915; <?= e(t('promo.link')) ?></a>
    </p>
    <?php else: ?>
    <?php if ($gameCabinet && !game_mode_by_ua()): ?>
    <p class="game-exit"><span class="muted"><?= e(t('game.exit_hint')) ?></span> <a class="btn btn--ghost btn--sm" href="/game/exit">&#8599; <?= e(t('game.exit')) ?></a></p>
    <?php endif; ?>
    <section class="profile card">
        <?php $vipLevel = (int) $vip['level']; ?>
        <a class="avatar-edit vip-frame <?= e(\Sam\Domain\Vip::frameClass($vipLevel)) ?>" href="/cabinet?pick=1" data-avatar-open title="<?= e(t('avatars.change')) ?>" aria-label="<?= e(t('avatars.change')) ?>">
            <img class="vip-photo" src="<?= e(\Sam\Domain\Account::avatarOrDefault($user)) ?>" alt="" width="120" height="120" data-my-avatar>
            <span class="avatar-edit__hint" aria-hidden="true">&#9998;</span>
            <?php if ($vipLevel > 0): ?>
                <span class="vip-badge">VIP <?= $vipLevel ?></span>
            <?php endif; ?>
        </a>
        <div class="profile__main">
            <div class="profile__id">
                <h1 class="profile__name"><?= e($user['realName'] ?: $user['username']) ?><?php if ((int) $user['verified'] === 1): ?><span class="profile__verified" title="<?= e(t('cabinet.verified')) ?>" role="img" aria-label="<?= e(t('cabinet.verified')) ?>">&#10003;</span><?php endif; ?></h1>
                <p class="profile__meta">
                    @<?= e($user['username']) ?> · <?= t_html('cabinet.since', ['date' => ltime(strtotime((string) $user['trn_date']), 'd.m.Y')]) ?>
                </p>
                <?php if ($vipLevel > 0): ?>
                    <p class="profile__vip-title"><span class="vip-title">&#9813; <?= e(\Sam\Domain\Vip::title($vipLevel)) ?></span></p>
                <?php endif; ?>
            </div>
            <div class="badges">
                <?php if ($premiumActive): ?>
                    <span class="badge badge--premium">
                        <?= e(t('cabinet.premium')) ?><?php if ($user['premium_until']): ?> · <?= t_html('cabinet.until', ['date' => ltime(strtotime((string) $user['premium_until']), 'd.m.Y')]) ?><?php endif; ?>
                    </span>
                <?php endif; ?>
                <?php if ((int) $user['verified'] !== 1): /* confirmed: a check mark after the name */ ?>
                    <span class="badge badge--warn"><?= e(t('cabinet.not_verified')) ?></span>
                <?php endif; ?>
                <?php if ((int) $user['two_factor_method'] > 0): ?>
                    <span class="badge badge--ok"><?= e(t('cabinet.2fa_on')) ?></span>
                <?php endif; ?>
            </div>
            <p class="profile__links">
                <a class="btn btn--ghost btn--sm" href="/settings">&#9881; <?= e(t('nav.settings')) ?></a>
                <a class="btn btn--ghost btn--sm" href="/settings#password">&#128274; <?= e(t('settings.change_password')) ?></a>
                <?php if (!$gameCabinet): ?>
                <a class="btn btn--ghost btn--sm" href="/cabinet/vip-rewards">&#127873; <?= e(t('vip.rewards_title')) ?><?php if ($vipGifts > 0): ?> <span class="nav__badge"><?= $vipGifts ?></span><?php endif; ?></a>
                <a class="btn btn--ghost btn--sm" href="/cabinet/guild-rewards">&#9873; <?= e(t('gbonus.title')) ?><?php if ($guildGifts > 0): ?> <span class="nav__badge"><?= $guildGifts ?></span><?php endif; ?></a>
                <?php if (\Sam\Domain\Contests::enabled()): ?><a class="btn btn--ghost btn--sm" href="/contests">&#127942; <?= e(t('contest.title')) ?></a><?php endif; ?>
                <?php if (\Sam\Domain\Elections::list() !== []): ?><a class="btn btn--ghost btn--sm" href="/elections">&#128499; <?= e(t('elect.title')) ?></a><?php endif; ?>
                <?php if (\Sam\Domain\Predictions::enabled()): ?><a class="btn btn--ghost btn--sm" href="/predictions">&#128302; <?= e(t('pred.title')) ?></a><?php endif; ?>
                <?php if (\Sam\Domain\Referrals::enabled()): ?><a class="btn btn--ghost btn--sm" href="/cabinet/referrals">&#128140; <?= e(t('ref.title')) ?></a><?php endif; ?>
                <?php if (\Sam\Domain\Mentorship::enabled()): ?><a class="btn btn--ghost btn--sm" href="/cabinet/mentor">&#129309; <?= e(t('mentor.title')) ?></a><?php endif; ?>
                <?php if ($badgesOn): ?><a class="btn btn--ghost btn--sm" href="/cabinet/badges">&#127941; <?= e(t('badge.title')) ?></a><?php endif; ?>
                <?php if ($questsOn): ?><a class="btn btn--ghost btn--sm" href="/cabinet/quests">&#127919; <?= e(t('quest.title')) ?><?php if ($questsDone > 0): ?> <span class="nav__badge"><?= $questsDone ?></span><?php endif; ?></a><?php endif; ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="profile__vip">
            <span class="profile__vip-label"><?= e(t('cabinet.donated')) ?></span>
            <strong class="profile__vip-total"><?= e(number($vip['total'])) ?></strong>
            <?php if ($vip['next_at'] !== null):
                $span = max(1, $vip['next_at'] - $vip['current_at']);
                $pct = (int) min(100, max(0, round(($vip['total'] - $vip['current_at']) / $span * 100)));
            ?>
                <progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
                <span class="profile__vip-next"><?= e(t('cabinet.vip_next', ['n' => $vip['level'] + 1, 'left' => number($vip['next_at'] - $vip['total'])])) ?></span>
            <?php else: ?>
                <span class="profile__vip-next"><?= e(t('cabinet.vip_max')) ?></span>
            <?php endif; ?>
            <a class="profile__vip-link" href="/cabinet/vip-rewards"><?= e($vipGifts > 0 ? t('vip.gifts_waiting', ['n' => $vipGifts]) : t('vip.rewards_link')) ?> &rarr;</a>
        </div>
    </section>
    <?php endif; ?>

    <?php if ((int) $user['verified'] !== 1): ?>
        <section class="alert alert--warn alert--wide">
            <span><?= e(t('cabinet.verify_notice', ['email' => $user['email']])) ?></span>
            <form method="post" action="/cabinet/resend-verification" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('cabinet.verify_resend')) ?></button>
            </form>
        </section>
    <?php endif; ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('cabinet.balances')) ?></h2>
        <div class="balance-grid">
            <?php foreach ($balances as $currency => $b):
                $isGold = $currency === 'goldcoins';
                $isBonus = $currency === $bonusCoin;
                if (!$isGold && !$isBonus && $b['balance'] === 0) {
                    continue; // empty coins of other servers only add noise
                }
            ?>
                <article class="balance <?= $isGold ? 'balance--gold' : '' ?> <?= $isBonus ? 'balance--active' : '' ?>">
                    <span class="balance__label"><?= e($coinLabel($currency)) ?></span>
                    <strong class="balance__value" data-balance="<?= e($currency) ?>"><?= e(number($b['balance'])) ?></strong>
                    <?php if ($isGold): ?>
                        <span class="balance__note"><?= e(t('cabinet.gold_note')) ?></span>
                    <?php elseif ($isBonus): ?>
                        <span class="balance__note"><?= e(t('cabinet.bonus_server_note')) ?></span>
                    <?php endif; ?>
                    <?php if (!$b['valid']): ?>
                        <span class="balance__warn" title="<?= e(t('cabinet.balance_invalid_hint')) ?>">&#9888; <?= e(t('cabinet.balance_invalid')) ?></span>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if (!$gameCabinet): /* bonuses: in the game they are on /game/bonuses */ ?>
    <section class="section" id="cases">
        <div class="section__head">
            <h2 class="section__title"><?= e(t('cabinet.cases')) ?></h2>
            <form method="post" action="/cabinet/bonus-server" class="server-pick">
                <?= csrf_field() ?>
                <label for="bonus_svr" class="server-pick__label"><?= e(t('cases.server_label')) ?></label>
                <select id="bonus_svr" name="bonus_svr" class="input input--select" data-autosubmit>
                    <?php if (!$serverChosen): ?>
                        <option value="" selected disabled><?= e(t('cases.server_choose')) ?></option>
                    <?php endif; ?>
                    <?php foreach ($servers as $n => $name): ?>
                        <option value="<?= (int) $n ?>" <?= (int) $user['bonus_svr'] === (int) $n ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn--ghost btn--sm" data-autosubmit-fallback><?= e(t('cases.server_save')) ?></button>
            </form>
        </div>
        <?php if (!$serverChosen): ?>
            <div class="alert alert--warn"><span><?= e(t('cases.server_required')) ?></span></div>
        <?php endif; ?>

        <div class="case-grid">
            <?php foreach ($caseCaps as $type => $cap):
                $can = $serverChosen && $cases[$type] > 0;
            ?>
                <?php [$cMin, $cMax] = \Sam\Repo\CaseSettings::range($type, $premiumActive); [$pMin, $pMax] = \Sam\Repo\CaseSettings::range($type, true); ?>
                <article class="case case--<?= e($type) ?> <?= $can ? 'is-ready' : '' ?><?= $premiumActive ? ' case--boosted' : '' ?>" data-case="<?= e($type) ?>">
                    <?php if ($premiumActive): ?><span class="case__boost" title="<?= e(t('cases.premium_boost_hint')) ?>">&#9813; <?= e(t('cases.premium_boost')) ?></span><?php endif; ?>
                    <img class="case__chest" src="<?= e(asset('img/ui/chest-' . $type . '.webp')) ?>" alt="" width="220" height="200">
                    <h3 class="case__name"><?= e(t('cases.' . $type)) ?></h3>
                    <p class="case__reward"><?= e(t('cases.reward_range', ['a' => number($cMin), 'b' => number($cMax)])) ?>
                        <?php if (!$premiumActive && ($pMin > $cMin || $pMax > $cMax)): ?><small class="case__with-premium"><?= e(t('cases.with_premium', ['a' => number($pMin), 'b' => number($pMax)])) ?></small><?php endif; ?></p>
                    <p class="case__count"><strong data-case-count><?= (int) $cases[$type] ?></strong> / <?= $cap ?></p>
                    <p class="case__refill"><?= e(t('cases.' . $type . '_refill')) ?></p>
                    <form method="post" action="/cabinet/cases/<?= e($type) ?>" data-case-form>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $can ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                    </form>
                </article>
            <?php endforeach; ?>

            <?php $vipReady = $vip['level'] > 0 && $vipCooldown === 0; ?>
            <article class="case case--vip <?= $vipReady ? 'is-ready' : '' ?>" data-case="vip">
                <img class="case__chest" src="<?= e(asset('img/ui/chest-premium.webp')) ?>" alt="" width="220" height="200">
                <h3 class="case__name"><?= e(t('cases.vip')) ?></h3>
                <?php if ($vip['level'] < 1): ?>
                    <p class="case__count"><?= e(t('cases.vip_locked')) ?></p>
                <?php elseif ($vipCooldown > 0): ?>
                    <p class="case__count"><?= e(t('cases.vip_in', [
                        'd' => intdiv($vipCooldown, 86400),
                        'h' => intdiv($vipCooldown % 86400, 3600),
                        'm' => intdiv($vipCooldown % 3600, 60),
                    ])) ?></p>
                <?php else: ?>
                    <p class="case__count" data-case-status><strong><?= e(t('cases.ready')) ?></strong></p>
                <?php endif; ?>
                <p class="case__refill"><?= e(t('cases.vip_reward', ['n' => \Sam\Domain\Vip::chestCoins((int) $vip['level'])])) ?></p>
                <form method="post" action="/cabinet/cases/vip" data-case-form>
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $vipReady ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                </form>
            </article>

            <article class="case case--mystery <?= $cases['mystery'] > 0 ? 'is-ready' : '' ?>" data-case="mystery">
                <img class="case__chest" src="<?= e(asset('img/ui/chest-mystery.webp')) ?>" alt="" width="220" height="200">
                <h3 class="case__name"><?= e(t('cases.mystery')) ?></h3>
                <p class="case__count"><strong data-case-count><?= (int) $cases['mystery'] ?></strong></p>
                <p class="case__refill"><?= e(t('cases.mystery_hint')) ?></p>
                <form method="post" action="/cabinet/cases/mystery" data-case-form>
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $cases['mystery'] > 0 ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                </form>
            </article>

            <?php if ($eventCase = \Sam\Domain\Events::activeCase()): $ecLeft = \Sam\Domain\Events::opensLeft($eventCase, (int) $user['id']); $ecPrice = (int) $eventCase['params']['price']; $ecEnds = max(0, $eventCase['end'] - time()); ?>
                <article class="case case--event case--mystery <?= $ecLeft > 0 ? 'is-ready' : '' ?>" data-case="event">
                    <img class="case__chest" src="<?= e(asset('img/ui/chest-mystery.webp')) ?>" alt="" width="220" height="200">
                    <h3 class="case__name"><?= e(\Sam\Domain\Events::title($eventCase)) ?></h3>
                    <p class="case__count"><strong data-case-count><?= $ecLeft ?></strong> / <?= (int) $eventCase['params']['limit'] ?></p>
                    <p class="case__refill"><?= e(t('event.ends_in')) ?> <strong data-countdown="<?= $ecEnds ?>"><?= e(t('gw.time', ['d' => intdiv($ecEnds, 86400), 'h' => intdiv($ecEnds % 86400, 3600), 'm' => intdiv($ecEnds % 3600, 60)])) ?></strong>
                        · <span class="case__price"><?= e($ecPrice > 0 ? number($ecPrice) . ' G-Coins' : t('shop.free')) ?></span></p>
                    <ul class="case__chances"><?php foreach (\Sam\Domain\Events::chances($eventCase) as $c): ?><li><?= e(\Sam\Controller\BattlePassController::rewardLabel($c['prize'])) ?> — <?= e((string) $c['chance']) ?>%</li><?php endforeach; ?></ul>
                    <form method="post" action="/cabinet/cases/event" data-case-form>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $ecLeft > 0 ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                    </form>
                </article>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($modReward = \Sam\Domain\ModRewards::state($user)): ?>
        <section class="card streak comeback" id="mod-reward">
            <div class="streak__head">
                <h2 class="treasury__title">&#128737; <?= e(t('modr.title')) ?></h2>
                <?php if ($modReward['claimed']): ?><span class="muted"><?= e(t('modr.next_in')) ?> <strong data-countdown="<?= (int) $modReward['next_in'] ?>"><?= e(t('gw.time', ['d' => 0, 'h' => intdiv($modReward['next_in'], 3600), 'm' => intdiv($modReward['next_in'] % 3600, 60)])) ?></strong></span><?php endif; ?>
            </div>
            <p><?= e(t('modr.text')) ?> <strong><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $modReward['rewards']))) ?></strong></p>
            <?php if ($modReward['claimed']): ?>
                <p class="muted">&#10004; <?= t_html('modr.claimed_today', ['t' => ltime(new \DateTimeImmutable('tomorrow', app_tz()), 'd.m H:i')]) ?></p>
            <?php else: ?>
                <form method="post" action="/cabinet/mod-reward"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($back = \Sam\Domain\Comeback::offer($user)): ?>
        <section class="card streak comeback" id="comeback">
            <div class="streak__head">
                <h2 class="treasury__title">&#127881; <?= e(t('comeback.title')) ?></h2>
                <span class="muted"><?= t_html('comeback.until', ['t' => ltime($back['until'], 'd.m.Y')]) ?></span>
            </div>
            <p><?= e(t('comeback.text', ['n' => $back['gap_days']])) ?> <strong><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $back['tier']['rewards']))) ?></strong></p>
            <form method="post" action="/cabinet/comeback"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
        </section>
    <?php endif; ?>

    <?php if (\Sam\Domain\LoginStreak::enabled()): $st = \Sam\Domain\LoginStreak::state((int) $user['id']); ?>
        <section class="card streak">
            <div class="streak__head">
                <h2 class="treasury__title">&#128293; <?= e(t('streak.title')) ?>: <?= e(t('streak.days', ['n' => $st['streak']])) ?></h2>
                <span class="muted"><?= e(t('streak.best', ['n' => $st['best']])) ?></span>
            </div>
            <ol class="streak__days">
                <?php foreach ($st['milestones'] as $ms): ?>
                    <li class="streak__day <?= $st['pos'] >= $ms['day'] ? 'is-done' : '' ?>" title="<?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $ms['rewards']))) ?>">
                        <strong><?= e(t('streak.day_n', ['n' => $ms['day']])) ?></strong>
                        <small><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $ms['rewards']))) ?></small>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p class="field__hint"><?= e($st['next'] ? t('streak.next', ['n' => $st['to_next'], 'day' => $st['next']['day']]) : '') ?> <?= t_html('streak.hint', ['t' => ltime(new \DateTimeImmutable('tomorrow', app_tz()), 'H:i')]) ?></p>
        </section>
    <?php endif; ?>

    <?php if ($pass): ?>
        <?= \Sam\Core\View::partial('battle_pass', ['p' => $pass]) ?>
    <?php endif; ?>

    <dialog class="prize" data-prize-dialog aria-labelledby="prize-title">
        <button type="button" class="sheet__close" data-prize-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <p class="prize__eyebrow"><?= e(t('cases.you_got')) ?></p>
        <div class="prize__stage" aria-hidden="true">
            <span class="prize__burst"></span>
            <span class="prize__rays"></span>
            <span class="prize__sparks"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
            <div class="prize__icon" data-prize-icon></div>
        </div>
        <h2 class="prize__title" id="prize-title" data-prize-title></h2>
        <p class="prize__subtitle" data-prize-subtitle></p>
        <div class="prize__actions">
            <button class="btn btn--ghost" type="button" data-prize-again hidden><span><?= e(t('cases.open_again')) ?> (<span data-prize-again-count>0</span>)</span></button>
            <button class="btn btn--primary" type="button" data-prize-close><?= e(t('cases.great')) ?></button>
        </div>
    </dialog>

    <?php /* Always shown: it holds the only "Enter a promo code" button. */ ?>
        <section class="section" id="promos">
            <div class="section__head">
                <h2 class="section__title"><?= e(t('promo.available')) ?></h2>
                <a class="btn btn--ghost btn--sm" href="/promo">&#127873; <?= e(t('promo.link')) ?></a>
            </div>
            <?php if (!$promos): ?><p class="muted"><?= e(t('promo.none_available')) ?></p><?php else: ?>
            <div class="promo-grid">
                <?php foreach ($promos as $p):
                    $used = !empty($p['used']);
                    $itemId = (string) ($p['itemid'] ?? '-1');
                    $item = $itemId !== '-1' && (int) ($p['item_num'] ?? 0) > 0 && ctype_digit($itemId) ? \Sam\Repo\GameItems::find((int) $itemId) : null;
                    $rewards = array_filter([
                        (int) ($p['gold'] ?? 0) ? number((int) $p['gold']) . ' ' . t('promo.gold') : null,
                        (int) ($p['ydiamond'] ?? 0) ? number((int) $p['ydiamond']) . ' ' . t('promo.diamonds') : null,
                        (int) ($p['bdiamon'] ?? 0) ? number((int) $p['bdiamon']) . ' ' . t('promo.bound_diamonds') : null,
                        (int) ($p['exp'] ?? 0) ? number((int) $p['exp']) . ' ' . t('promo.exp') : null,
                        (int) ($p['vipexp'] ?? 0) ? number((int) $p['vipexp']) . ' ' . t('promo.vipexp') : null,
                    ]);
                ?>
                    <article class="promo-card <?= $used ? 'is-used' : '' ?>" <?= $used ? 'aria-disabled="true"' : '' ?>>
                        <div class="promo-card__head">
                            <code class="promo-card__code"><?= e($p['card_num']) ?></code>
                            <?php if ($used): ?>
                                <span class="badge promo-card__used">&#10004; <?= e(t('promo.activated')) ?></span>
                            <?php else: ?>
                                <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($p['card_num']) ?>" title="<?= e(t('promo.copy')) ?>">&#128203;</button>
                            <?php endif; ?>
                        </div>
                        <?php if (($p['title'] ?? '') !== '' || !empty($p['personal'])): ?>
                            <p class="promo-card__title"><?= e((string) ($p['title'] ?? '')) ?><?php if (!empty($p['personal'])): ?> <span class="badge badge--vip"><?= e(t('promo.personal')) ?></span><?php endif; ?></p>
                        <?php endif; ?>
                        <?php if ($item): ?>
                            <p class="promo-card__item rarity--<?= e($item['rarity']) ?>"><span class="item__icon item__icon--sm"><img src="<?= e($item['icon']) ?>" alt="" width="32" height="32" loading="lazy"></span> <?= e($item['name']) ?> &times;<?= (int) $p['item_num'] ?></p>
                        <?php endif; ?>
                        <?php if ($rewards): ?><p class="promo-card__rewards"><?= e(implode(' · ', $rewards)) ?></p><?php endif; ?>
                        <?php if ($used): ?>
                            <p class="promo-card__meta"><?= t_html('promo.activated_at', ['date' => ltime((int) strtotime((string) $p['used_at']), 'd.m.Y H:i')]) ?></p>
                        <?php else: ?>
                            <p class="promo-card__meta">
                                <?= e(t('promo.left', ['n' => max(0, (int) $p['used_max'] - (int) $p['used_count'])])) ?>
                                <?php if ((int) $p['time_expired'] !== 0): ?> · <?= t_html('promo.until', ['date' => ltime((int) $p['time_expired'], 'd.m.Y H:i')]) ?><?php endif; ?>
                            </p>
                            <a class="btn btn--primary btn--sm" href="/promo?code=<?= e(rawurlencode($p['card_num'])) ?>"><?= e(t('promo.redeem')) ?></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
    <?php endif; /* !$gameCabinet */ ?>

    <?php if (empty($gameBonus)): ?>
    <section class="section" id="characters" data-char-section>
        <?= \Sam\Core\View::partial('cabinet_characters', ['characters' => $characters]) ?>
    </section>

    <section class="section">
        <h2 class="section__title"><?= e(t('cabinet.security')) ?></h2>
        <div class="card table-card">
            <table class="table">
                <thead>
                <tr><th><?= e(t('cabinet.login_time')) ?></th><th><?= e(t('cabinet.login_ip')) ?></th><th><?= e(t('cabinet.login_device')) ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($logins as $l): ?>
                    <tr>
                        <td><?= ltime(strtotime((string) $l['login_time']), 'd.m.Y H:i') ?></td>
                        <td><code><?= e($l['ip_address']) ?></code></td>
                        <td class="table__ua"><?= e($l['user_agent']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>
<?php if (empty($gameBonus)): ?>
<?= \Sam\Core\View::partial('avatar_dialog', ['back' => '/cabinet']) ?>
<?php endif; ?>
