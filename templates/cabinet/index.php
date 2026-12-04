<?php
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;

$servers = Config::get('servers', []);
$serverName = static fn (int $n): string => $servers[$n] ?? t('cabinet.server_n', ['n' => $n]);
$coinLabel = static fn (string $currency): string => currency_label($currency);
$premiumActive = \Sam\Domain\CaseOpener::premiumActive($user);
$caseCaps = ['daily' => 3, 'weekly' => 4, 'premium' => 12];
$serverChosen = \Sam\Domain\Servers::exists((int) $user['bonus_svr']);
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
        <div class="profile__ava">
        <a class="avatar-edit vip-frame <?= e(\Sam\Domain\Vip::frameClass($vipLevel)) ?>" href="/cabinet?pick=1" data-avatar-open title="<?= e(t('avatars.change')) ?>" aria-label="<?= e(t('avatars.change')) ?>">
            <img class="vip-photo" src="<?= e(\Sam\Domain\Account::avatarOrDefault($user)) ?>" alt="" width="120" height="120" data-my-avatar>
            <span class="avatar-edit__hint" aria-hidden="true">&#9998;</span>
            <?php if ($vipLevel > 0): ?>
                <span class="vip-badge">VIP <?= $vipLevel ?></span>
            <?php endif; ?>
        </a>
        <?php if ($vipLevel > 0): /* the VIP name under the avatar (the level is on the badge) */ ?><span class="vip-title profile__ava-title">&#9813; <?= e(\Sam\Domain\Vip::title($vipLevel)) ?></span><?php endif; ?>
        </div>
        <div class="profile__main">
            <div class="profile__id">
                <h1 class="profile__name"><?= e($user['realName'] ?: $user['username']) ?><?php if ((int) $user['verified'] === 1): ?><span class="profile__verified" title="<?= e(t('cabinet.verified')) ?>" role="img" aria-label="<?= e(t('cabinet.verified')) ?>">&#10003;</span><?php endif; ?><?php if ($premiumActive): /* premium: crown + time left, after the check mark */ ?><span class="premium-left premium-left--name" title="<?= e(t('cabinet.premium') . ($user['premium_until'] ? ' · ' . ltime_text((string) $user['premium_until'], 'd.m.Y H:i') : '')) ?>"><span aria-hidden="true">&#128081;</span> <?= e(premium_left($user['premium_until'] ?? null)) ?></span><?php endif; ?></h1>
                <p class="profile__meta">
                    @<?= e($user['username']) ?> · <?= t_html('cabinet.since', ['date' => ltime(strtotime((string) $user['trn_date']), 'd.m.Y')]) ?>
                </p>
            </div>
            <div class="badges">
                <?php if ((int) $user['verified'] !== 1): /* confirmed: a check mark after the name */ ?>
                    <span class="badge badge--warn"><?= e(t('cabinet.not_verified')) ?></span>
                <?php endif; ?>
                <?php if ((int) $user['two_factor_method'] > 0): ?>
                    <span class="badge badge--ok"><?= e(t('cabinet.2fa_on')) ?></span>
                <?php endif; ?>
            </div>
            <?php
            // Admin → Головна сторінка → Кнопки кабінету: which buttons show, in rows by category (ProfileButtons).
            $available = ['settings' => true, 'password' => true, 'characters' => true, 'undelivered' => true] + ($gameCabinet ? [] : [
                'vip' => true, 'guild' => true, 'contests' => \Sam\Domain\Contests::enabled(), 'elections' => \Sam\Domain\Elections::list() !== [],
                'predictions' => \Sam\Domain\Predictions::enabled(), 'referrals' => \Sam\Domain\Referrals::enabled(), 'mentor' => \Sam\Domain\Mentorship::enabled(),
                'badges' => $badgesOn, 'quests' => $questsOn, 'social_bonus' => \Sam\Domain\SocialBonus::enabled(), 'rating_rewards' => \Sam\Domain\RatingRewards::enabled(), 'bonus_center' => true, 'wheel' => \Sam\Domain\Wheel::enabled(),
            ]);
            $badgeOf = ['undelivered' => \Sam\Repo\InventoryRepo::waitingCount((int) $user['id']), 'wheel' => \Sam\Domain\Wheel::enabled() ? \Sam\Domain\Wheel::state((int) $user['id'])['free'] : 0, 'bonus_center' => $bonusTotal ?? 0, 'vip' => $vipGifts, 'guild' => $guildGifts, 'quests' => $questsDone, 'rating_rewards' => $ratingGifts ?? 0];
            ?>
            <div class="profile__rows">
                <?php foreach (\Sam\Repo\ProfileButtons::rows($available) as $cat => $buttons): ?>
                    <div class="profile__row">
                        <span class="profile__row-label"><?= e(t('pbtn.cat_' . $cat)) ?></span>
                        <p class="profile__links">
                            <?php foreach ($buttons as [$key, $href, $icon, $label]): ?>
                                <a class="btn btn--ghost btn--sm" href="<?= e(in_array($key, ['contests', 'predictions'], true) ? $href . '?from=cabinet' : $href) ?>"><?= $icon ?> <?= e($label) ?><?php if (($badgeOf[$key] ?? 0) > 0): ?> <span class="nav__badge"><?= (int) $badgeOf[$key] ?></span><?php endif; ?></a>
                            <?php endforeach; ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php // The main character (Кабінет → Персонажі): a compact card like the support card; all characters are on their own page.
        $mainRef = \Sam\Repo\MainCharacter::get((int) $user['id']);
        $mainC = null;
        foreach ($characters as $c) {
            if (CharacterRepo::ref($c) === $mainRef) {
                $mainC = $c;
            }
        }
        $mprof = (int) ($mainC['Profession'] ?? 0);
        $mclass = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'][$mprof] ?? null; ?>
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
            <a class="btn btn--primary btn--sm profile__vip-link" href="/cabinet/vip-rewards">&#127873; <?= e(t('vip.gift_btn')) ?><?php if ($vipGifts > 0): ?> <span class="nav__badge"><?= (int) $vipGifts ?></span><?php endif; ?></a>
        </div>
        <div class="profile__char" id="main-character">
            <span class="profile__vip-label">&#9733; <?= e(t('mainchar.label')) ?></span>
            <?php if ($mainC !== null): $mcl = (int) $mainC['ServerClusterId']; ?>
                <div class="profile__char-head">
                    <?php if ($mclass !== null): ?>
                        <img class="profile__char-icon" src="<?= e(asset('img/class/icon-' . $mprof . '.webp')) ?>" alt="<?= e(t('class.' . $mclass)) ?>" title="<?= e(t('class.' . $mclass)) ?>" width="32" height="32">
                    <?php else: ?>
                        <span class="profile__char-icon profile__char-icon--none" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="7.5" r="3.5"/><path d="M5 20c.8-4 3.6-6.5 7-6.5s6.2 2.5 7 6.5"/></svg></span>
                    <?php endif; ?>
                    <a class="profile__char-name" href="/character/<?= $mcl ?>/<?= e((string) $mainC['CharacterId']) ?>"><?= e(char_name($mainC)) ?></a>
                    <a class="btn btn--ghost btn--xs profile__char-change" href="/cabinet/characters"><?= e(t('mainchar.change')) ?></a>
                </div>
                <span class="profile__vip-next profile__char-meta"><?= e(implode(' · ', array_filter([
                    $mclass !== null ? t('class.' . $mclass) : '',
                    t('cabinet.level') . ' ' . (($mainC['HostPlayerLevel'] ?: $mainC['Level']) ?: '—'),
                    (int) $mainC['HostPlayerFightPower'] > 0 ? t('cabinet.power') . ' ' . number((int) $mainC['HostPlayerFightPower']) : '',
                    (string) ($mainC['ServerName'] ?: $serverName($mcl)),
                ]))) ?></span>
            <?php else: ?>
                <div class="profile__char-head">
                    <span class="profile__vip-next"><?= e(t($characters ? 'mainchar.pick_prompt' : 'mainchar.no_chars')) ?></span>
                    <a class="btn btn--ghost btn--xs profile__char-change" href="/cabinet/characters"><?= e(t($characters ? 'mainchar.choose' : 'cabinet.characters')) ?></a>
                </div>
            <?php endif; ?>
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

    <?php // Balances are in the top bar now; only a balance that failed its check is shown here.
    $activeBc = \Sam\Domain\Servers::ready() ? ['goldcoins', ...\Sam\Domain\Servers::activeColumns()] : null; // legacy columns are not the player's concern
    foreach ($balances as $currency => $b): if (!$b['valid'] && ($activeBc === null || in_array($currency, $activeBc, true))): ?>
        <div class="alert alert--warn" role="alert"><span>&#9888; <?= e($coinLabel($currency)) ?>: <?= e(t('cabinet.balance_invalid')) ?> — <?= e(t('cabinet.balance_invalid_hint')) ?></span></div>
    <?php endif; endforeach; ?>

    <?php if (($webUrl = \Sam\Repo\HeroSettings::webUrl()) !== '' && !game_mode()): /* play in the browser (Admin → Сайт → Головна сторінка) */ ?>
        <p class="cabinet-play"><a class="btn btn--play" href="<?= e($webUrl) ?>" target="_blank" rel="noopener">&#9654; <?= e(t('home.cta_play_web')) ?></a> <span class="muted"><?= e(t('cabinet.play_web_hint')) ?></span></p>
    <?php endif; ?>

    <?php if (!$gameCabinet && ($bonusTotal ?? 0) > 0): /* the bonus center: everything to take now */ ?>
        <a class="card bcenter-cta" href="/bonuses">
            <span class="bcenter-cta__icon" aria-hidden="true">&#127873;</span>
            <span class="bcenter-cta__text"><strong><?= e(t('bcenter.title')) ?></strong><span class="muted"><?= e(t('bcenter.cta', ['n' => $bonusTotal])) ?></span></span>
            <span class="nav__badge nav__badge--ok"><?= (int) $bonusTotal ?></span>
        </a>
    <?php endif; ?>
    <?= \Sam\Core\View::partial('holiday_calendar') /* Admin → Святковий календар, while it runs */ ?>
    <?= \Sam\Core\View::partial('community_rewards') /* account birthday card, server goals */ ?>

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
                    <img class="case__chest" loading="lazy" decoding="async" src="<?= e(asset('img/ui/chest-' . $type . '.webp')) ?>" alt="" width="220" height="200">
                    <h3 class="case__name"><?= e(t('cases.' . $type)) ?></h3>
                    <p class="case__reward"><?= e(t('cases.reward_range', ['a' => number($cMin), 'b' => number($cMax)])) ?>
                        <?php if (!$premiumActive && ($pMin > $cMin || $pMax > $cMax)): ?><small class="case__with-premium"><?= e(t('cases.with_premium', ['a' => number($pMin), 'b' => number($pMax)])) ?></small><?php endif; ?></p>
                    <p class="case__count case__count--corner" title="<?= e(t('cases.left_hint')) ?>"><strong data-case-count><?= (int) $cases[$type] ?></strong> / <?= $cap ?></p>
                    <p class="case__refill"><?= e(t('cases.' . $type . '_refill')) ?></p>
                    <form method="post" action="/cabinet/cases/<?= e($type) ?>" data-case-form>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $can ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                    </form>
                </article>
            <?php endforeach; ?>

            <?php $vipReady = $vip['level'] > 0 && $vipCooldown === 0; ?>
            <article class="case case--vip <?= $vipReady ? 'is-ready' : '' ?>" data-case="vip">
                <img class="case__chest" loading="lazy" decoding="async" src="<?= e(asset('img/ui/chest-premium.webp')) ?>" alt="" width="220" height="200">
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
                <img class="case__chest" loading="lazy" decoding="async" src="<?= e(asset('img/ui/chest-mystery.webp')) ?>" alt="" width="220" height="200">
                <h3 class="case__name"><?= e(t('cases.mystery')) ?></h3>
                <p class="case__count case__count--corner" title="<?= e(t('cases.left_hint')) ?>"><strong data-case-count><?= (int) $cases['mystery'] ?></strong></p>
                <p class="case__refill"><?= e(t('cases.mystery_hint')) ?></p>
                <?php /* A split button: «Відкрити» opens one, the «x10» edge on the right opens ten (shown from 10 cases on). */ ?>
                <div class="case__forms case__split">
                <form method="post" action="/cabinet/cases/mystery" data-case-form class="case__split-main">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $cases['mystery'] > 0 ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                </form>
                <?php $many = \Sam\Domain\CaseOpener::MANY; ?>
                <form method="post" action="/cabinet/cases/mystery" data-case-form data-case-many="<?= $many ?>" <?= $cases['mystery'] >= $many ? '' : 'hidden' ?>>
                    <?= csrf_field() ?><input type="hidden" name="count" value="<?= $many ?>">
                    <button type="submit" class="btn btn--primary btn--sm case__btn case__btn--many" <?= $cases['mystery'] >= $many ? '' : 'disabled' ?> aria-label="<?= e(t('cases.open_many', ['n' => $many])) ?>" title="<?= e(t('cases.open_many', ['n' => $many])) ?>">x<?= $many ?></button>
                </form>
                </div>
            </article>

            <?php if ($eventCase = \Sam\Domain\Events::activeCase()): $ecLeft = \Sam\Domain\Events::opensLeft($eventCase, (int) $user['id']); $ecPrice = (int) $eventCase['params']['price']; $ecEnds = max(0, $eventCase['end'] - time()); ?>
                <article class="case case--event case--mystery <?= $ecLeft > 0 ? 'is-ready' : '' ?>" data-case="event">
                    <img class="case__chest" loading="lazy" decoding="async" src="<?= e(asset('img/ui/chest-mystery.webp')) ?>" alt="" width="220" height="200">
                    <h3 class="case__name"><?= e(\Sam\Domain\Events::title($eventCase)) ?></h3>
                    <p class="case__count"><strong data-case-count><?= $ecLeft ?></strong> / <?= (int) $eventCase['params']['limit'] ?></p>
                    <p class="case__refill"><?= e(t('event.ends_in')) ?> <?= countdown($ecEnds) ?>
                        · <span class="case__price"><?= e($ecPrice > 0 ? number($ecPrice) . ' GC' : t('shop.free')) ?></span></p>
                    <ul class="case__chances"><?php foreach (\Sam\Domain\Events::chances($eventCase) as $c): ?><li><?= e(\Sam\Controller\BattlePassController::rewardLabel($c['prize'])) ?> — <?= e((string) $c['chance']) ?>%</li><?php endforeach; ?></ul>
                    <form method="post" action="/cabinet/cases/event" data-case-form>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--primary btn--sm case__btn" <?= $ecLeft > 0 ? '' : 'disabled' ?>><?= e(t('cases.open')) ?></button>
                    </form>
                </article>
            <?php endif; ?>
        </div>
    </section>

    <?= \Sam\Core\View::partial('launch_rewards') ?>

    <?php if ($modReward = \Sam\Domain\ModRewards::state($user)): ?>
        <section class="card streak comeback" id="mod-reward">
            <div class="streak__head">
                <h2 class="treasury__title">&#128737; <?= e(t('modr.title')) ?></h2>
                <?php if ($modReward['claimed']): ?><span class="muted"><?= e(t('modr.next_in')) ?> <?= countdown((int) $modReward['next_in']) ?></span><?php endif; ?>
            </div>
            <p><?= e(t('modr.text')) ?> <strong><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $modReward['rewards']))) ?></strong></p>
            <?php if ($modReward['claimed']): ?>
                <p class="muted">&#10004; <?= t_html('modr.claimed_today', ['t' => ltime((int) $modReward['next_at'], 'd.m H:i')]) ?></p>
            <?php else: ?>
                <form method="post" action="/cabinet/mod-reward"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($fs = \Sam\Domain\FirstSteps::view($user)): /* «Перші кроки» checklist for new accounts */ ?>
        <section class="card streak sbon fsteps" id="first-steps">
            <div class="streak__head">
                <h2 class="treasury__title">&#128099; <?= e(t('fsteps.title')) ?></h2>
                <span class="muted"><?= e(t('fsteps.progress', ['n' => $fs['done'], 'of' => $fs['total']])) ?></span>
            </div>
            <ul class="fsteps__list">
                <?php foreach ($fs['steps'] as $st): ?>
                    <li class="fsteps__step <?= $st['done'] ? 'is-done' : '' ?>"><span aria-hidden="true"><?= $st['done'] ? '&#9989;' : '&#11036;' ?></span>
                        <?php if ($st['done']): ?><span><?= e(t('fsteps.step_' . $st['key'])) ?></span><?php else: ?><a href="<?= e($st['href']) ?>"><?= e(t('fsteps.step_' . $st['key'])) ?></a><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="muted"><?= e(t('fsteps.reward')) ?> <?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $fs['rewards']))) ?></p>
            <?php if ($fs['complete']): ?>
                <form method="post" action="/cabinet/server-bonus"><?= csrf_field() ?><input type="hidden" name="id" value="first_steps"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php // Server bonuses for this account now, and the new player bonus (Admin → Бонуси серверів)
    $sbOffers = \Sam\Domain\ServerBonus::offers($user);
    $sbNew = \Sam\Domain\ServerBonus::newbieOffer($user);
    if ($sbOffers || $sbNew): $rewardRow = static fn (array $rs): string => implode('', array_map(static fn ($r) => '<li class="sbon__reward"><span class="sbon__icon">' . reward_symbol($r) . '</span>' . e(\Sam\Controller\BattlePassController::rewardLabel($r)) . '</li>', $rs)); ?>
        <section class="card streak sbon" id="server-bonus">
            <?php if ($sbNew): ?>
                <div class="sbon__item">
                    <div class="streak__head">
                        <h2 class="treasury__title">&#127793; <?= e(t('sbon.newbie_title')) ?></h2>
                        <span class="muted"><?= t_html('comeback.until', ['t' => ltime($sbNew['until'], 'd.m.Y H:i')]) ?></span>
                    </div>
                    <p class="muted"><?= e(t('sbon.newbie_text')) ?></p>
                    <ul class="sbon__rewards"><?= $rewardRow($sbNew['rewards']) ?></ul>
                    <form method="post" action="/cabinet/server-bonus"><?= csrf_field() ?><input type="hidden" name="id" value="newbie"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                </div>
            <?php endif; ?>
            <?php foreach ($sbOffers as $sb): ?>
                <div class="sbon__item">
                    <div class="streak__head">
                        <h2 class="treasury__title">&#127873; <?= e(\Sam\Domain\ServerBonus::title($sb)) ?></h2>
                        <span class="muted"><?= t_html('comeback.until', ['t' => ltime((int) $sb['ends_at'], 'd.m.Y H:i')]) ?></span>
                    </div>
                    <p class="muted"><?= e(t('sbon.for_server', ['server' => \Sam\Domain\ServerLaunch::serverName((int) $sb['server_id'])])) ?></p>
                    <ul class="sbon__rewards"><?= $rewardRow($sb['rewards']) ?></ul>
                    <form method="post" action="/cabinet/server-bonus"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $sb['id'] ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                </div>
            <?php endforeach; ?>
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

    <dialog class="prize prize--legendary prize-many" data-prize-many aria-labelledby="prize-many-title">
        <button type="button" class="sheet__close" data-prize-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <p class="prize__eyebrow" id="prize-many-title"><?= e(t('cases.you_got_many', ['n' => \Sam\Domain\CaseOpener::MANY])) ?></p>
        <ol class="prize-many__grid" data-prize-list></ol>
        <p class="prize__subtitle"><?= e(t('cases.many_hint')) ?></p>
        <div class="prize__actions">
            <button class="btn btn--ghost" type="button" data-prize-again hidden><span><?= e(t('cases.open_many', ['n' => \Sam\Domain\CaseOpener::MANY])) ?> (<span data-prize-again-count>0</span>)</span></button>
            <button class="btn btn--primary" type="button" data-prize-close><?= e(t('cases.great')) ?></button>
        </div>
    </dialog>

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

</div>
<?php if (empty($gameBonus)): ?>
<?= \Sam\Core\View::partial('avatar_dialog', ['back' => '/cabinet']) ?>
<?php endif; ?>
