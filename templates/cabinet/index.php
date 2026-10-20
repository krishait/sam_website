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
$premiumActive = (int) $user['premium'] === 1;
$caseCaps = ['daily' => 3, 'weekly' => 4, 'premium' => 12];
$serverChosen = (int) $user['bonus_svr'] >= 1 && (int) $user['bonus_svr'] <= 5;
?>
<div class="container cabinet">

    <section class="profile card">
        <?php $vipLevel = (int) $vip['level']; ?>
        <a class="vip-frame vip-level-<?= $vipLevel ?>" href="/settings#profile" title="<?= e(t('nav.settings')) ?>">
            <img class="vip-photo" src="<?= e(\Sam\Domain\Account::avatarOrDefault($user)) ?>" alt="" width="120" height="120">
            <?php if ($vipLevel > 0): ?>
                <span class="vip-badge">VIP <?= $vipLevel ?></span>
            <?php endif; ?>
        </a>
        <div class="profile__main">
            <h1 class="profile__name"><?= e($user['realName'] ?: $user['username']) ?></h1>
            <p class="profile__meta">
                @<?= e($user['username']) ?> · <?= e(t('cabinet.since', ['date' => date('d.m.Y', strtotime((string) $user['trn_date']))])) ?>
            </p>
            <?php if ($vipLevel > 0): ?>
                <p class="profile__vip-title"><span class="vip-title">&#9813; <?= e(t('vip.title_' . $vipLevel)) ?></span></p>
            <?php endif; ?>
            <div class="badges">
                <span class="badge badge--vip"><?= e(t('cabinet.vip_level', ['n' => $vip['level']])) ?></span>
                <?php if ($premiumActive): ?>
                    <span class="badge badge--premium">
                        <?= e(t('cabinet.premium')) ?><?php if ($user['premium_until']): ?> · <?= e(t('cabinet.until', ['date' => date('d.m.Y', strtotime((string) $user['premium_until']))])) ?><?php endif; ?>
                    </span>
                <?php endif; ?>
                <?php if ((int) $user['verified'] === 1): ?>
                    <span class="badge badge--ok"><?= e(t('cabinet.verified')) ?></span>
                <?php else: ?>
                    <span class="badge badge--warn"><?= e(t('cabinet.not_verified')) ?></span>
                <?php endif; ?>
                <?php if ((int) $user['two_factor_method'] > 0): ?>
                    <span class="badge badge--ok"><?= e(t('cabinet.2fa_on')) ?></span>
                <?php endif; ?>
            </div>
            <p class="profile__links">
                <a class="btn btn--ghost btn--sm" href="/settings">&#9881; <?= e(t('nav.settings')) ?></a>
                <a class="btn btn--ghost btn--sm" href="/settings#password">&#128274; <?= e(t('settings.change_password')) ?></a>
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

    <section class="section" id="cases">
        <div class="section__head">
            <h2 class="section__title"><?= e(t('cabinet.cases')) ?></h2>
            <a class="btn btn--ghost btn--sm" href="/promo">&#127873; <?= e(t('promo.link')) ?></a>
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
                <article class="case case--<?= e($type) ?> <?= $can ? 'is-ready' : '' ?>" data-case="<?= e($type) ?>">
                    <img class="case__chest" src="<?= e(asset('img/ui/chest-' . $type . '.webp')) ?>" alt="" width="220" height="200">
                    <h3 class="case__name"><?= e(t('cases.' . $type)) ?></h3>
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
                <p class="case__refill"><?= e(t('cases.vip_reward', ['n' => $vip['level'] * (int) Config::get('cases.vip_per_level', 100)])) ?></p>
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
        </div>
    </section>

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
        <button class="btn btn--primary" type="button" data-prize-close><?= e(t('cases.great')) ?></button>
    </dialog>

    <?php if (!empty($promos)): ?>
        <section class="section" id="promos">
            <div class="section__head">
                <h2 class="section__title"><?= e(t('promo.available')) ?></h2>
                <a class="btn btn--ghost btn--sm" href="/promo">&#127873; <?= e(t('promo.link')) ?></a>
            </div>
            <div class="promo-grid">
                <?php foreach ($promos as $p):
                    $item = $p['itemid'] !== '-1' && (int) $p['item_num'] > 0 && ctype_digit((string) $p['itemid']) ? \Sam\Repo\GameItems::find((int) $p['itemid']) : null;
                    $rewards = array_filter([
                        (int) $p['gold'] ? number((int) $p['gold']) . ' ' . t('promo.gold') : null,
                        (int) $p['ydiamond'] ? number((int) $p['ydiamond']) . ' ' . t('promo.diamonds') : null,
                        (int) $p['bdiamon'] ? number((int) $p['bdiamon']) . ' ' . t('promo.bound_diamonds') : null,
                        (int) $p['exp'] ? number((int) $p['exp']) . ' ' . t('promo.exp') : null,
                        (int) $p['vipexp'] ? number((int) $p['vipexp']) . ' ' . t('promo.vipexp') : null,
                    ]);
                ?>
                    <article class="promo-card">
                        <div class="promo-card__head">
                            <code class="promo-card__code"><?= e($p['card_num']) ?></code>
                            <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($p['card_num']) ?>" title="<?= e(t('promo.copy')) ?>">&#128203;</button>
                        </div>
                        <p class="promo-card__title"><?= e($p['title']) ?></p>
                        <?php if ($item): ?>
                            <p class="promo-card__item rarity--<?= e($item['rarity']) ?>"><span class="item__icon item__icon--sm"><img src="<?= e($item['icon']) ?>" alt="" width="32" height="32" loading="lazy"></span> <?= e($item['name']) ?> &times;<?= (int) $p['item_num'] ?></p>
                        <?php endif; ?>
                        <?php if ($rewards): ?><p class="promo-card__rewards"><?= e(implode(' · ', $rewards)) ?></p><?php endif; ?>
                        <p class="promo-card__meta">
                            <?= e(t('promo.left', ['n' => max(0, (int) $p['used_max'] - (int) $p['used_count'])])) ?>
                            <?php if ((int) $p['time_expired'] !== 0): ?> · <?= e(t('promo.until', ['date' => date('d.m.Y H:i', (int) $p['time_expired'])])) ?><?php endif; ?>
                        </p>
                        <a class="btn btn--primary btn--sm" href="/promo?code=<?= e(rawurlencode($p['card_num'])) ?>"><?= e(t('promo.redeem')) ?></a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('cabinet.characters')) ?></h2>
        <?php if (!$characters): ?>
            <div class="empty card">
                <p><?= e(t('cabinet.no_characters')) ?></p>
            </div>
        <?php else: ?>
            <div class="char-grid">
                <?php foreach ($characters as $c):
                    $last = CharacterRepo::lastLogin($c['LastLoginTime']);
                    $name = $c['HostPlayerName'] ?: ($c['CharacterName'] ?: '—');
                    $level = $c['HostPlayerLevel'] ?: ($c['Level'] ?: '—');
                ?>
                    <article class="char card">
                        <header class="char__head">
                            <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $name, 0, 1))) ?></span>
                            <div>
                                <h3 class="char__name"><?= e($name) ?></h3>
                                <p class="char__server"><?= e($c['ServerName'] ?: $serverName((int) $c['ServerClusterId'])) ?></p>
                            </div>
                        </header>
                        <dl class="char__stats">
                            <div><dt><?= e(t('cabinet.level')) ?></dt><dd><?= e($level) ?></dd></div>
                            <div><dt><?= e(t('cabinet.power')) ?></dt><dd><?= e(number((int) $c['HostPlayerFightPower'])) ?></dd></div>
                            <div><dt><?= e(t('cabinet.last_seen')) ?></dt><dd><?= $last ? e(date('d.m.Y H:i', $last)) : '—' ?></dd></div>
                        </dl>
                        <?php if (!empty($c['GameWorldInstInfoName'])): ?>
                            <p class="char__where"><?= e(t('cabinet.location')) ?>: <?= e($c['GameWorldInstInfoName']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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
                        <td><?= e(date('d.m.Y H:i', strtotime((string) $l['login_time']))) ?></td>
                        <td><code><?= e($l['ip_address']) ?></code></td>
                        <td class="table__ua"><?= e($l['user_agent']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
