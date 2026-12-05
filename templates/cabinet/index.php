<?php
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;

$servers = Config::get('servers', []);
$serverName = static fn (int $n): string => $servers[$n] ?? t('cabinet.server_n', ['n' => $n]);
$coinLabel = static fn (string $currency): string => currency_label($currency);
$premiumActive = \Sam\Domain\CaseOpener::premiumActive($user);
$caseCaps = ['daily' => 3, 'weekly' => 4, 'premium' => 12];
$serverChosen = \Sam\Domain\Servers::bonusOf($user) > 0;
// The cabinet is the profile; every reward block is on «Бонуси» (/bonuses, in the game /game/bonuses).
$gameCabinet = game_mode();
?>
<div class="container cabinet">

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
            <?php
            // The main 3–4 buttons in one row; the rest (they are also in the menu and on «Бонуси») folded under «Ще розділи».
            $pbtn = static fn (array $b): string => '<a class="btn btn--ghost btn--sm" href="' . e(in_array($b[0], ['contests', 'predictions'], true) ? $b[1] . '?from=cabinet' : $b[1]) . '">'
                . $b[2] . ' ' . e($b[3]) . (($badgeOf[$b[0]] ?? 0) > 0 ? ' <span class="nav__badge">' . (int) $badgeOf[$b[0]] . '</span>' : '') . '</a>';
            $primary = [];
            $moreRows = [];
            $moreBadges = 0;
            foreach (\Sam\Repo\ProfileButtons::rows($available) as $cat => $buttons) {
                foreach ($buttons as $b) {
                    if (in_array($b[0], \Sam\Repo\ProfileButtons::PRIMARY, true)) {
                        $primary[array_search($b[0], \Sam\Repo\ProfileButtons::PRIMARY, true)] = $b;
                    } else {
                        $moreRows[$cat][] = $b;
                        $moreBadges += $b[0] === 'bonus_center' ? 0 : (int) ($badgeOf[$b[0]] ?? 0);
                    }
                }
            }
            ksort($primary);
            ?>
            <div class="profile__rows">
                <?php if ($primary): ?><p class="profile__links profile__links--main"><?php foreach ($primary as $b): ?><?= $pbtn($b) ?><?php endforeach; ?></p><?php endif; ?>
                <?php if ($moreRows): ?>
                    <details class="profile__more">
                        <summary class="btn btn--ghost btn--sm"><?= e(t('pbtn.more', ['n' => array_sum(array_map('count', $moreRows))])) ?><?php if ($moreBadges > 0): ?> <span class="nav__badge"><?= $moreBadges ?></span><?php endif; ?></summary>
                        <?php foreach ($moreRows as $cat => $buttons): ?>
                            <div class="profile__row">
                                <span class="profile__row-label"><?= e(t('pbtn.cat_' . $cat)) ?></span>
                                <p class="profile__links"><?php foreach ($buttons as $b): ?><?= $pbtn($b) ?><?php endforeach; ?></p>
                            </div>
                        <?php endforeach; ?>
                    </details>
                <?php endif; ?>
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

    <?php if ($gwOn ?? false): /* «Розіграш тижня» (moved from the top-up page) */ ?>
        <?= \Sam\Core\View::partial('giveaway', ['giveaway' => $giveaway, 'gw' => $gw, 'lastWinners' => $lastWinners]) ?>
    <?php endif; ?>

    <?= \Sam\Core\View::partial('cabinet_cards', ['user' => $user, 'vip' => $vip, 'pass' => $pass, 'characters' => $characters, 'mainC' => $mainC, 'mainRef' => $mainRef, 'logins' => $logins]) ?>
</div>
<?= \Sam\Core\View::partial('avatar_dialog', ['back' => '/cabinet']) ?>
