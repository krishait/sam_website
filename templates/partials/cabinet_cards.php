<?php
/**
 * Cards under the cabinet profile (Domain\CabinetCards): VIP and premium, progress, the main character's guild,
 * characters, recent purchases and deliveries, security. Two columns on wide screens, one on phones.
 * @var array $user @var array $vip @var ?array $pass @var array $characters @var ?array $mainC @var ?string $mainRef @var array $logins
 */
use Sam\Domain\CabinetCards;

$prog = CabinetCards::progress($user, $pass);
$guild = CabinetCards::guild($mainC);
$chars = CabinetCards::characters($characters, $mainRef);
$activity = CabinetCards::activity((int) $user['id']);
$signIns = CabinetCards::logins($logins);
$premiumOn = \Sam\Domain\CaseOpener::premiumActive($user);
// In-game VIP and topazes per server, as the game reports them via hestia (GameEvents): the main character's server first.
$mainCluster = $mainC !== null ? (int) $mainC['ServerClusterId'] : 0;
$gameVip = array_values(array_filter(\Sam\Domain\GameEvents::vipFor((string) $user['userId']), static fn ($r) => $r['vip_level'] > 0 || $r['total_cash'] > 0));
usort($gameVip, static fn ($a, $b) => ($b['cluster_id'] === $mainCluster) <=> ($a['cluster_id'] === $mainCluster) ?: $b['vip_level'] <=> $a['vip_level']);
$classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
$kindIcon = ['purchase' => '&#128722;', 'case_open' => '&#127873;', 'send_to_char' => '&#128236;', 'sell' => '&#128176;'];
?>
<div class="ccards">
    <section class="card ccard">
        <h2 class="ccard__title">&#128081; <?= e(t('ccard.status')) ?></h2>
        <dl class="ccard__list">
            <div><dt>VIP</dt><dd><?= (int) $vip['level'] > 0 ? e('VIP ' . (int) $vip['level'] . ' · ' . \Sam\Domain\Vip::title((int) $vip['level'])) : e(t('ccard.vip_none')) ?></dd></div>
            <?php if ((int) $vip['discount'] > 0): ?><div><dt><?= e(t('ccard.discount')) ?></dt><dd>&minus;<?= (int) $vip['discount'] ?>%</dd></div><?php endif; ?>
            <div><dt><?= e(t('ccard.vip_next')) ?></dt><dd><?= $vip['next_at'] !== null ? e(number($vip['next_at'] - $vip['total'])) : e(t('cabinet.vip_max')) ?></dd></div>
            <?php foreach (array_slice($gameVip, 0, 3) as $gv): ?>
                <div><dt><?= e(t('ccard.game_vip')) ?><?php if (count($gameVip) > 1): ?> <small class="muted"><?= e((string) (\Sam\Core\Config::get('servers.' . $gv['cluster_id']) ?? '#' . $gv['cluster_id'])) ?></small><?php endif; ?></dt>
                    <dd title="<?= e(t('ccard.game_vip_hint', ['t' => ltime_text($gv['updated_at'])])) ?>"><?= e(t('ccard.game_vip_row', ['vip' => $gv['vip_level'], 'cash' => number($gv['total_cash'])])) ?></dd></div>
            <?php endforeach; ?>
            <div><dt><?= e(t('cabinet.premium')) ?></dt><dd><?= $premiumOn ? '&#128081; ' . e(premium_left($user['premium_until'] ?? null)) . ($user['premium_until'] ? ' <small class="muted">' . e(t('ccard.until', ['d' => ltime_text((string) $user['premium_until'], 'd.m.Y H:i')])) . '</small>' : '') : e(t('ccard.premium_off')) ?></dd></div>
        </dl>
        <?php if ($vip['next_at'] !== null):
            $pct = (int) min(100, max(0, round(($vip['total'] - $vip['current_at']) / max(1, $vip['next_at'] - $vip['current_at']) * 100))); ?>
            <progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
        <?php endif; ?>
        <p class="ccard__more"><a href="/cabinet/vip-rewards"><?= e(t('vip.rewards_title')) ?> &rarr;</a></p>
    </section>

    <?php if ($prog['pass'] || $prog['streak'] || $prog['badges']): ?>
    <section class="card ccard">
        <h2 class="ccard__title">&#128200; <?= e(t('ccard.progress')) ?></h2>
        <?php if ($p = $prog['pass']): ?>
            <p class="ccard__row"><a href="/bonuses#pass"><?= e(t('bp.title')) ?></a> <strong><?= e(t('ccard.level_of', ['n' => $p['level'], 'of' => $p['max']])) ?></strong></p>
            <progress class="progress" value="<?= (int) $p['pct'] ?>" max="100"><?= (int) $p['pct'] ?>%</progress>
            <small class="muted"><?= e($p['to'] !== null ? t('ccard.xp_to', ['n' => number($p['xp']), 'to' => number($p['to'])]) : t('ccard.xp_max', ['n' => number($p['xp'])])) ?></small>
        <?php endif; ?>
        <?php if ($s = $prog['streak']): ?>
            <p class="ccard__row"><span>&#128293; <?= e(t('streak.title')) ?></span> <strong><?= e(t('streak.days', ['n' => $s['days']])) ?></strong> <small class="muted"><?= e(t('streak.best', ['n' => $s['best']])) ?></small></p>
        <?php endif; ?>
        <?php if ($b = $prog['badges']): ?>
            <p class="ccard__row"><a href="/cabinet/badges">&#127941; <?= e(t('badge.title')) ?></a> <strong><?= (int) $b['n'] ?> / <?= (int) $b['of'] ?></strong></p>
            <?php if ($b['last']): ?><p class="ccard__badges"><?php foreach ($b['last'] as $bd): ?><span class="ccard__badge" title="<?= e($bd['name']) ?>"><?= $bd['icon'] ?></span><?php endforeach; ?></p><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($guild): ?>
    <section class="card ccard">
        <h2 class="ccard__title">&#9873; <?= e(t('ccard.guild')) ?></h2>
        <p class="ccard__guild"><a class="guild-link guild-c--<?= e($guild['color']) ?>" href="<?= e($guild['href']) ?>"><?= e($guild['name']) ?></a> <small class="muted"><?= e(t('guild.rank_' . $guild['rank'])) ?></small></p>
        <p class="muted"><?= e($guild['territories'] ? t('ccard.territories', ['list' => implode(', ', $guild['territories'])]) : t('ccard.no_territory')) ?></p>
        <p class="ccard__more"><a href="<?= e($guild['href']) ?>"><?= e(t('ccard.guild_page')) ?> &rarr;</a> · <a href="/cabinet/guild-rewards"><?= e(t('gbonus.title')) ?> &rarr;</a></p>
    </section>
    <?php endif; ?>

    <section class="card ccard">
        <h2 class="ccard__title">&#129485; <?= e(t('ccard.characters')) ?></h2>
        <?php if (!$chars): ?>
            <p class="muted"><?= e(t('mainchar.no_chars')) ?></p>
        <?php else: ?>
            <ul class="ccard__chars">
                <?php foreach ($chars as $c): $cl = (int) $c['ServerClusterId']; $prof = (int) ($c['Profession'] ?? 0); ?>
                    <li>
                        <?php if (isset($classKeys[$prof])): ?><img src="<?= e(asset('img/class/icon-' . $prof . '.webp')) ?>" alt="<?= e(t('class.' . $classKeys[$prof])) ?>" width="28" height="28"><?php else: ?><span class="ccard__noclass" aria-hidden="true">&#129485;</span><?php endif; ?>
                        <span><a href="/character/<?= $cl ?>/<?= e((string) $c['CharacterId']) ?>"><?= e(char_name($c)) ?></a><?php if (\Sam\Repo\CharacterRepo::ref($c) === $mainRef): ?> <span class="badge"><?= e(t('ccard.main')) ?></span><?php endif; ?>
                            <small class="muted"><?= e(t('cabinet.level') . ' ' . (($c['HostPlayerLevel'] ?: $c['Level']) ?: '—') . ' · ' . ($c['ServerName'] ?: '#' . $cl)) ?></small></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="ccard__more"><a href="/cabinet/characters"><?= e(t('ccard.all_chars', ['n' => count($characters)])) ?> &rarr;</a></p>
    </section>

    <section class="card ccard">
        <h2 class="ccard__title">&#128230; <?= e(t('ccard.activity')) ?></h2>
        <?php if (!$activity): ?>
            <p class="muted"><?= e(t('ccard.activity_none')) ?></p>
        <?php else: ?>
            <ul class="ccard__acts">
                <?php foreach ($activity as $a): ?>
                    <li class="ccard__act ccard__act--<?= e($a['status']) ?>">
                        <span aria-hidden="true"><?= $kindIcon[$a['kind']] ?? '&#8226;' ?></span>
                        <span class="ccard__act-main"><?= e(t('ccard.k_' . $a['kind'])) ?>: <strong><?= e($a['name']) ?></strong><?= $a['qty'] > 1 ? ' <span class="muted">&times;' . e(number($a['qty'])) . '</span>' : '' ?>
                            <small class="muted"><?= ltime($a['at'], 'd.m H:i') ?><?php if ($a['price'] > 0 && $a['kind'] === 'purchase'): ?> · <?= e(number($a['price'])) ?> <?= e(currency_short($a['currency'])) ?><?php endif; ?></small></span>
                        <?php if ($a['kind'] === 'send_to_char'): ?><span class="badge <?= $a['status'] === 'delivered' ? 'badge--ok' : ($a['status'] === 'failed' ? 'badge--danger' : 'badge--warn') ?>"><?= e(t('ccard.s_' . $a['status'])) ?></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="ccard__more"><a href="/inventory"><?= e(t('nav.inventory')) ?> &rarr;</a><?php if (\Sam\Domain\SendQueue::enabled()): ?> · <a href="/inventory#send-queue"><?= e(t('sendq.title')) ?> &rarr;</a><?php endif; ?></p>
    </section>

    <section class="card ccard">
        <h2 class="ccard__title">&#128274; <?= e(t('ccard.security')) ?></h2>
        <p class="ccard__row"><span><?= e(t('settings.2fa')) ?></span>
            <?php $tf = (int) $user['two_factor_method']; ?><span class="badge <?= $tf > 0 ? 'badge--ok' : 'badge--warn' ?>"><?= e(t('settings.2fa_m' . min(2, max(0, $tf)))) ?></span></p>
        <?php if ($signIns): ?>
            <p class="field__hint"><?= e(t('ccard.last_logins')) ?></p>
            <ul class="ccard__logins">
                <?php foreach ($signIns as $l): ?><li><span><?= ltime($l['at'], 'd.m.Y H:i') ?></span> <span><?= e($l['device']) ?></span> <small class="muted"><?= e($l['ip']) ?></small></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="ccard__more"><a href="/settings#security"><?= e(t('ccard.security_settings')) ?> &rarr;</a></p>
    </section>
</div>
