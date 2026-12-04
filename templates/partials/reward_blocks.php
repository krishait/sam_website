<?php
/**
 * Every reward block of the account (cases, launch / server / newbie bonuses, streak, battle pass, promo codes ...):
 * shown on «Бонуси» (/bonuses, in the game /game/bonuses). Needs the data of CabinetController::data().
 */
use Sam\Core\Config;

$servers = Config::get('servers', []);
$serverName = static fn (int $n): string => $servers[$n] ?? t('cabinet.server_n', ['n' => $n]);
$coinLabel = static fn (string $currency): string => currency_label($currency);
$premiumActive = \Sam\Domain\CaseOpener::premiumActive($user);
$caseCaps = ['daily' => 3, 'weekly' => 4, 'premium' => 12];
$serverChosen = \Sam\Domain\Servers::exists((int) $user['bonus_svr']);
?>
    <?= \Sam\Core\View::partial('holiday_calendar') /* Admin → Святковий календар, while it runs */ ?>
    <?= \Sam\Core\View::partial('community_rewards') /* account birthday card, server goals */ ?>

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
