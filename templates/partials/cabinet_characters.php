<?php
use Sam\Core\Config;
use Sam\Domain\CharacterSync;
use Sam\Repo\CharacterRepo;

$serverNames = Config::get('servers', []);
$syncServers = CharacterSync::servers();
// The characters' in-game VIP (the game's own system, not the site VIP) and topazes per server, from hestia (GameEvents).
$gameVip = [];
foreach ($characters ? \Sam\Domain\GameEvents::vipFor((string) (\Sam\Auth\Auth::user()['userId'] ?? '')) : [] as $gv) {
    if ($gv['vip_level'] > 0 || $gv['total_cash'] > 0) {
        $gameVip[$gv['cluster_id']] = $gv;
    }
}
// «Шлях героя»: the next level step of each character and the steps it already got.
$heroOn = \Sam\Domain\HeroPath::enabled();
$heroSteps = $heroOn ? \Sam\Domain\HeroPath::settings()['steps'] : [];
$heroClaims = $heroOn ? \Sam\Domain\HeroPath::claims((int) (\Sam\Auth\Auth::user()['id'] ?? 0)) : [];
?>
<div class="section__head">
    <h2 class="section__title"><?= e(t('cabinet.characters')) ?></h2>
    <form method="post" action="/cabinet/characters/sync" class="inline-form" data-char-sync>
        <?= csrf_field() ?>
        <button type="submit" class="btn btn--ghost btn--sm" title="<?= e(t('chars.sync_hint')) ?>">&#8635; <?= e(t('chars.sync')) ?></button>
    </form>
</div>
<p class="muted chars__status" data-char-status hidden></p>
<?php if (!$characters): ?>
    <div class="empty card">
        <p><?= e(t('cabinet.no_characters')) ?></p>
    </div>
<?php else: ?>
    <div class="char-grid">
        <?php foreach ($characters as $c):
            $last = CharacterRepo::lastLogin($c['LastLoginTime']);
            $name = char_name($c);
            $level = $c['HostPlayerLevel'] ?: ($c['Level'] ?: '—');
            $cluster = (int) $c['ServerClusterId'];
        ?>
            <article class="char card">
                <header class="char__head">
                    <?php $prof = (int) ($c['Profession'] ?? 0); $classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade']; ?>
                    <?php if (isset($classKeys[$prof])): ?>
                        <img class="char__class" loading="lazy" decoding="async" src="<?= e(asset('img/class/icon-' . $prof . '.webp')) ?>" alt="<?= e(t('class.' . $classKeys[$prof])) ?>" title="<?= e(t('class.' . $classKeys[$prof])) ?>" width="38" height="38">
                    <?php else: ?>
                        <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $name, 0, 1))) ?></span>
                    <?php endif; ?>
                    <div>
                        <h3 class="char__name"><a href="/character/<?= $cluster ?>/<?= e((string) $c['CharacterId']) ?>"><?= e($name) ?></a> <?= guild_tag($cluster, (string) $c['CharacterId']) ?></h3>
                        <p class="char__server"><?= e($c['ServerName'] ?: ($serverNames[$cluster] ?? t('cabinet.server_n', ['n' => $cluster]))) ?> · ID <?= e((string) $c['CharacterId']) ?></p>
                        <?php $gm = \Sam\Domain\Guilds::membership($cluster, (string) $c['CharacterId']); ?>
                        <?php if (isset($classKeys[$prof]) || $gm): ?>
                            <p class="char__sub">
                                <?php if (isset($classKeys[$prof])): ?><?= e(t('class.' . $classKeys[$prof])) ?><?php endif; ?>
                                <?php if ($gm): $days = $gm['member']['j'] > 0 ? (int) floor((time() - (int) $gm['member']['j']) / 86400) : null; ?>
                                    <?= isset($classKeys[$prof]) ? '·' : '' ?> <?= e(t('guild.rank_' . \Sam\Domain\Guilds::rank((int) $gm['member']['c']))) ?><?php if ($days !== null): ?>, <?= e(t('chars.guild_days', ['n' => $days])) ?><?php endif; ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="/cabinet/characters/remove" class="inline-form char__remove" data-confirm="<?= e(t('chars.remove_confirm', ['name' => $name])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="server" value="<?= $cluster ?>"><input type="hidden" name="char" value="<?= e((string) $c['CharacterId']) ?>">
                        <button type="submit" class="msg__del-btn" title="<?= e(t('chars.remove')) ?>" aria-label="<?= e(t('chars.remove')) ?>">&times;</button>
                    </form>
                </header>
                <dl class="char__stats">
                    <div><dt><?= e(t('cabinet.level')) ?></dt><dd><?= e($level) ?></dd></div>
                    <div><dt><?= e(t('cabinet.power')) ?></dt><dd><?= (int) $c['HostPlayerFightPower'] > 0 ? e(number((int) $c['HostPlayerFightPower'])) : '—' ?></dd></div>
                    <div><dt><?= e(t('cabinet.last_seen')) ?></dt><dd><?= $last ? ltime($last, 'd.m.Y H:i') : '—' ?></dd></div>
                    <?php if (isset($gameVip[$cluster])): $gv = $gameVip[$cluster]; ?>
                        <div class="char__stat--wide" title="<?= e(t('ccard.game_vip_hint', ['t' => ltime_text($gv['updated_at'])])) ?>"><dt><?= e(t('chars.game_vip')) ?></dt><dd><?= (int) $gv['vip_level'] ?> <small class="muted"><?= e(t('chars.topazes', ['n' => number($gv['total_cash'])])) ?></small></dd></div>
                    <?php endif; ?>
                </dl>
                <?php if ($heroOn):
                    $lvl = (int) $level;
                    $got = count($heroClaims[$cluster . ':' . $c['CharacterId']] ?? []);
                    $next = null;
                    foreach ($heroSteps as $hs) {
                        if ((int) $hs['level'] > $lvl) { $next = $hs; break; }
                    } ?>
                    <p class="char__where">&#129517; <?= e(t('hero.title')) ?>: <?= $next !== null
                        ? e(t('hero.next', ['n' => (int) $next['level'], 'reward' => \Sam\Domain\HeroPath::label($next['rewards'])]))
                        : e(t('hero.all_done')) ?><?php if ($got > 0): ?> <small class="muted">(<?= e(t('hero.got', ['n' => $got])) ?>)</small><?php endif; ?></p>
                <?php endif; ?>
                <?php if (!empty($c['GameWorldInstInfoName'])): ?>
                    <p class="char__where"><?= e(t('cabinet.location')) ?>: <?= e($c['GameWorldInstInfoName']) ?></p>
                <?php endif; ?>
                <?php $gear = \Sam\Domain\GameRankings::forRole($cluster, (string) $c['CharacterId']); ?>
                <?php if ($gear['equip']): ?>
                    <p class="char__gear">
                        <span class="char__gear-label"><?= e(t('charpage.equip')) ?></span>
                        <?php foreach ($gear['equip'] as $it): ?><span class="gear-dot rarity--<?= e($it['rarity']) ?>" title="<?= e(item_tip($it)) ?>"></span><?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <?php if ($gear['mounts'] || $gear['charged'] > 0): ?>
                    <p class="char__where">
                        <?php if ($gear['mounts']): ?><?= e(t('chars.mounts', ['n' => $gear['mounts']['count'], 'best' => $gear['mounts']['best']])) ?><?php if ($gear['mounts']['best_name']): ?> (<?= e($gear['mounts']['best_name']) ?>)<?php endif; ?><?php endif; ?>
                        <?php if ($gear['mounts'] && $gear['charged'] > 0): ?> · <?php endif; ?>
                        <?php if ($gear['charged'] > 0): ?><?= e(t('chars.charged', ['n' => number($gear['charged'])])) ?><?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php // The owner's own view: game wallet and the role list's extra values (as of the last hourly export).
                $rs = \Sam\Domain\RoleStats::forRole($cluster, (string) $c['CharacterId']);
                $wallet = $gear['wallet'] ?? null;
                $gold = $wallet['money'] ?? ($rs['mo'] ?? 0);
                $bound = $wallet['bind_cash'] ?? ($rs['bc'] ?? 0); ?>
                <?php if ($gold > 0 || $bound > 0 || ($wallet['cash'] ?? 0) > 0): ?>
                    <p class="char__wallet">
                        <span title="<?= e(t('promo.gold')) ?>">&#129689; <?= e(number((int) $gold)) ?></span>
                        <?php if ($wallet !== null): ?><span title="<?= e(t('promo.diamonds')) ?>">&#128142; <?= e(number((int) $wallet['cash'])) ?></span><?php endif; ?>
                        <span title="<?= e(t('promo.bound_diamonds')) ?>">&#128311; <?= e(number((int) $bound)) ?></span>
                    </p>
                <?php endif; ?>
                <?php if ($rs): ?>
                    <details class="char__details">
                        <summary><?= e(t('chars.details')) ?></summary>
                        <dl class="char__stats char__stats--small">
                            <?php foreach (['fe' => 'chars.fv_equip', 'fs' => 'chars.fv_skill', 'fm' => 'chars.fv_mount', 'fw' => 'chars.fv_wing', 'fp' => 'chars.fv_servant'] as $k => $label): if (empty($rs[$k])) continue; ?>
                                <div><dt><?= e(t($label)) ?></dt><dd><?= e(number((int) $rs[$k])) ?></dd></div>
                            <?php endforeach; ?>
                            <?php if (!empty($rs['ap'])): ?><div><dt><?= e(t('chars.achievements')) ?></dt><dd><?= e(number((int) $rs['ap'])) ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['um'])): ?><div><dt><?= e(t('chars.mounts_unlocked')) ?></dt><dd><?= (int) $rs['um'] ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['uw'])): ?><div><dt><?= e(t('chars.wings_unlocked')) ?></dt><dd><?= (int) $rs['uw'] ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['sv'])): ?><div><dt><?= e(t('chars.servants')) ?></dt><dd><?= (int) $rs['sv'] ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['tu'])): ?><div><dt><?= e(t('chars.played')) ?></dt><dd><?= e(t('chars.hours', ['n' => number(intdiv((int) $rs['tu'], 3600))])) ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['pk'])): ?><div><dt>PK</dt><dd><?= (int) $rs['pk'] ?></dd></div><?php endif; ?>
                            <?php if (!empty($rs['ct'])): ?><div><dt><?= e(t('chars.created')) ?></dt><dd><?= ltime((int) $rs['ct'], 'd.m.Y') ?></dd></div><?php endif; ?>
                            <?php if ($gm): ?><div><dt><?= e(t('guild.contribution')) ?></dt><dd><?= e(number((int) $gm['member']['w'])) ?> / <?= e(number((int) $gm['member']['t'])) ?></dd></div><?php endif; ?>
                        </dl>
                        <p class="field__hint"><?= t_html('chars.details_hint', ['t' => ltime(\Sam\Domain\RoleStats::updatedAt($cluster), 'd.m.Y H:i')]) ?></p>
                    </details>
                <?php endif; ?>
                <div class="char__foot">
                    <a class="char__more" href="/character/<?= $cluster ?>/<?= e((string) $c['CharacterId']) ?>"><?= e(t('chars.more')) ?> &rarr;</a>
                    <?php if (\Sam\Repo\MainCharacter::ready()): ?>
                        <?php if (\Sam\Repo\MainCharacter::selected($c) !== ''): ?>
                            <span class="badge badge--ok">&#9733; <?= e(t('mainchar.is_main')) ?></span>
                        <?php else: ?>
                            <form method="post" action="/cabinet/main-character" class="inline-form"><?= csrf_field() ?><input type="hidden" name="character" value="<?= e(CharacterRepo::ref($c)) ?>"><button type="submit" class="btn btn--ghost btn--sm">&#9734; <?= e(t('mainchar.make_main')) ?></button></form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($syncServers): ?>
    <details class="chars__add">
        <summary><?= e(t('chars.add_title')) ?></summary>
        <form method="post" action="/cabinet/characters/add" class="form--inline">
            <?= csrf_field() ?>
            <select class="input input--select" name="server" aria-label="<?= e(t('promo.server')) ?>">
                <?php foreach ($syncServers as $id => $sname): ?><option value="<?= (int) $id ?>"><?= e($sname) ?></option><?php endforeach; ?>
            </select>
            <input class="input" name="char" required pattern="[0-9]{1,20}" inputmode="numeric" placeholder="<?= e(t('chars.id_placeholder')) ?>">
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('chars.add')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('chars.add_hint')) ?></p>
    </details>
<?php endif; ?>
