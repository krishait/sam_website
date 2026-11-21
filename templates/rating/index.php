<?php
$faction = static fn (?string $f): array => match ($f) {
    'CAMP_A' => ['bloodoath', t('rating.camp_a')],
    'CAMP_B' => ['holyguard', t('rating.camp_b')],
    default => ['none', '—'],
};
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('rating.title')) ?></h1>
            <p class="page-sub"><?= e(t('rating.subtitle')) ?></p>
        </div>
        <?php if (\Sam\Domain\Contests::enabled() && \Sam\Repo\ProfileButtons::rating('contests')): ?><a class="btn btn--ghost btn--sm" href="/contests">&#127942; <?= e(t('contest.title')) ?></a><?php endif; ?>
        <?php if (\Sam\Domain\Predictions::enabled() && \Sam\Repo\ProfileButtons::rating('predictions')): ?><a class="btn btn--ghost btn--sm" href="/predictions">&#128302; <?= e(t('pred.title')) ?></a><?php endif; ?>
    </header>

    <?php if (count($servers) > 1): ?>
        <nav class="tabs" aria-label="<?= e(t('rating.servers')) ?>">
            <?php foreach ($servers as $s): ?>
                <a class="tab <?= $s === $server ? 'is-active' : '' ?>" href="/rating?<?= e(http_build_query(['server' => $s, 'sort' => $sort])) ?>"><?= e($s) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="toolbar">
        <h2 class="section__title rating__server"><?= e($server) ?></h2>
        <div class="sorts" role="group" aria-label="<?= e(t('shop.sort')) ?>">
            <?php foreach (['power', 'level', 'flowers', ...($boards ?? [])] as $k): ?>
                <a class="chip <?= $sort === $k ? 'is-active' : '' ?>" href="/rating?<?= e(http_build_query(['server' => $server, 'sort' => $k])) ?>"><?= e(t('rating.by_' . $k)) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php $rrew = \Sam\Domain\RatingRewards::enabled() ? (\Sam\Domain\RatingRewards::settings()['boards'][$sort] ?? null) : null; ?>
    <?php if ($rrew && $rrew['on'] && $rrew['tiers']): /* weekly rewards for the top of this rating */ ?>
        <p class="rrew-note"><a href="/cabinet/rating-rewards">&#127894; <?= e(t('rrew.rating_note', ['n' => max(array_column($rrew['tiers'], 'to'))])) ?> &rarr;</a></p>
    <?php endif; ?>

    <?php if (!$rows): ?>
        <div class="empty card"><p><?= e(t('rating.empty')) ?></p></div>
    <?php elseif ($sort === 'guilds'): ?>
        <?php // Only held maps: each guild war line (1-5) has one active map, the alternates of a line never get an owner.
        $territories['list'] = array_values(array_filter($territories['list'] ?? [], static fn ($tr) => $tr['owner_name'] !== '')); ?>
        <?php if ($territories['list']): ?>
            <section class="card territories">
                <h3 class="territories__title"><?= e(t('guild.territories')) ?></h3>
                <ul class="territories__list">
                    <?php foreach ($territories['list'] as $tr): ?>
                        <li class="<?= $tr['owner_name'] === '' ? 'muted' : '' ?>">
                            <span class="territories__map"><?= e($tr['name']) ?></span>
                            <?php if ($tr['owner'] !== ''): ?><a class="guild-tag guild-c--<?= \Sam\Domain\Guilds::color(\Sam\Domain\Guilds::find((int) $cluster, $tr['owner']) ?? []) ?>" href="/guild/<?= (int) $cluster ?>/<?= e($tr['owner']) ?>"><?= e($tr['owner_name']) ?></a>
                            <?php elseif ($tr['owner_name'] !== ''): ?><span class="guild-tag"><?= e($tr['owner_name']) ?></span>
                            <?php else: ?><small><?= e(t('guild.territory_free')) ?></small><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($territories['at']): ?><p class="field__hint"><?= t_html('guild.updated', ['t' => ltime($territories['at'], 'd.m.Y H:i')]) ?></p><?php endif; ?>
            </section>
        <?php endif; ?>
        <p class="page-sub"><?= e(t('rating.board_guilds_hint')) ?><?php if (!empty($updated)): ?> <?= t_html('rating.updated', ['t' => ltime($updated, 'd.m.Y H:i')]) ?><?php endif; ?></p>
        <div class="card table-card">
            <table class="table rating">
                <thead>
                <tr>
                    <th class="num">#</th>
                    <th><?= e(t('guild.name')) ?></th>
                    <th class="hide-sm"><?= e(t('guild.leader')) ?></th>
                    <th class="num"><?= e(t('guild.members')) ?></th>
                    <th class="num"><?= e(t('guild.power')) ?></th>
                    <th class="num hide-sm"><?= e(t('guild.avg_power')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $g): ?>
                    <tr class="<?= $i < 3 ? 'rating__top rating__top--' . ($i + 1) : '' ?>">
                        <td class="num"><span class="place"><?= $i + 1 ?></span></td>
                        <td><a class="guild-link guild-c--<?= \Sam\Domain\Guilds::color($g) ?>" href="/guild/<?= (int) $cluster ?>/<?= e($g['id']) ?>"><?= e(\Sam\Domain\Guilds::label($g)) ?></a><?php if ($g['level'] > 0): ?> <small class="muted"><?= e(t('guild.level_n', ['n' => $g['level']])) ?></small><?php endif; ?>
                            <?php if (!empty($g['terr'])): ?><span class="terr-badge" title="<?= e(implode(', ', $g['terr'])) ?>">&#9873; <?= count($g['terr']) ?></span><?php endif; ?></td>
                        <td class="hide-sm"><?php if ($g['leader'] !== ''): ?><a href="/character/<?= (int) $cluster ?>/<?= e($g['leader']) ?>"><?= e($g['leader_name'] !== '' ? $g['leader_name'] : '#' . $g['leader']) ?></a><?php else: ?>—<?php endif; ?></td>
                        <td class="num"><?= (int) $g['count'] ?></td>
                        <td class="num"><strong><?= $g['power'] > 0 ? e(number((int) $g['power'])) : '—' ?></strong></td>
                        <td class="num hide-sm"><?= $g['avg'] > 0 ? e(number((int) $g['avg'])) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif (in_array($sort, $boards ?? [], true)): ?>
        <p class="page-sub"><?= e(t('rating.board_' . $sort . '_hint')) ?><?php if (!empty($updated)): ?> <?= t_html('rating.updated', ['t' => ltime($updated, 'd.m.Y H:i')]) ?><?php endif; ?></p>
        <div class="card table-card">
            <table class="table rating">
                <thead>
                <tr>
                    <th class="num">#</th>
                    <th><?= e(t('rating.name')) ?></th>
                    <?php if ($sort === 'mounts'): ?>
                        <th class="num"><?= e(t('rating.mount_total')) ?></th>
                        <th class="num"><?= e(t('rating.mount_count')) ?></th>
                        <th class="num hide-sm"><?= e(t('rating.mount_best')) ?></th>
                    <?php else: ?>
                        <th><?= e(t('rating.equipped')) ?></th>
                        <th class="num"><?= e(t('rating.equip_score')) ?></th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <tr class="<?= $i < 3 ? 'rating__top rating__top--' . ($i + 1) : '' ?>">
                        <td class="num"><span class="place"><?= $i + 1 ?></span></td>
                        <td>
                            <?= profile_link($owners[(string) $r['AccountID']] ?? 0, char_name($r)) ?>
                            <a class="char-link" href="/character/<?= (int) $r['ServerClusterId'] ?>/<?= e((string) $r['CharacterId']) ?>" title="<?= e(t('charpage.open')) ?>" aria-label="<?= e(t('charpage.open')) ?>">&#9432;</a>
                            <?= guild_tag((int) $r['ServerClusterId'], (string) $r['CharacterId']) ?>
                        </td>
                        <?php if ($sort === 'mounts'): ?>
                            <td class="num"><strong><?= e(number((int) $r['mounts']['total'])) ?></strong></td>
                            <td class="num"><?= (int) $r['mounts']['count'] ?></td>
                            <td class="num hide-sm"><?= (int) $r['mounts']['best'] ?><?php if ($r['mounts']['best_name']): ?> <small class="muted"><?= e($r['mounts']['best_name']) ?></small><?php endif; ?></td>
                        <?php else: ?>
                            <td><span class="equip-row"><?php foreach ($r['equip'] as $it): ?><span class="equip-icon rarity--<?= e($it['rarity']) ?>" title="<?= e(item_tip($it)) ?>"><?php if ($it['icon'] !== ''): ?><img src="<?= e($it['icon']) ?>" alt="<?= e($it['name']) ?>" width="28" height="28" loading="lazy"><?php endif; ?></span><?php endforeach; ?></span></td>
                            <td class="num"><strong><?= (int) $r['score'] ?></strong></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table rating">
                <thead>
                <tr>
                    <th class="num">#</th>
                    <th><?= e(t('rating.name')) ?></th>
                    <th class="num"><?= e(t('cabinet.level')) ?></th>
                    <th class="num"><?= e(t('cabinet.power')) ?></th>
                    <th class="hide-sm"><?= e(t('rating.faction')) ?></th>
                    <th class="num hide-sm"><?= e(t('rating.flowers')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r): [$fc, $fn] = $faction($r['HostPlayerCampFaction']); ?>
                    <tr class="<?= $i < 3 ? 'rating__top rating__top--' . ($i + 1) : '' ?>">
                        <td class="num"><span class="place"><?= $i + 1 ?></span></td>
                        <td>
                            <span class="gender" title="<?= (string) $r['Gender'] === '0' ? 'M' : 'F' ?>"><?= (string) $r['Gender'] === '0' ? '&#9794;' : '&#9792;' ?></span>
                            <?= profile_link($owners[(string) $r['AccountID']] ?? 0, char_name($r)) ?>
                            <a class="char-link" href="/character/<?= (int) $r['ServerClusterId'] ?>/<?= e((string) $r['CharacterId']) ?>" title="<?= e(t('charpage.open')) ?>" aria-label="<?= e(t('charpage.open')) ?>">&#9432;</a>
                            <?= guild_tag((int) $r['ServerClusterId'], (string) $r['CharacterId']) ?>
                            <?php if ($lv = $vip[(string) $r['AccountID']] ?? 0): ?>
                                <span class="<?= e(\Sam\Domain\Vip::frameClass((int) $lv)) ?>"><span class="vip-badge vip-badge--inline" title="<?= e(\Sam\Domain\Vip::title((int) $lv)) ?>">VIP <?= (int) $lv ?></span></span>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e($r['HostPlayerLevel']) ?></td>
                        <td class="num"><strong><?= e(number((int) $r['HostPlayerFightPower'])) ?></strong></td>
                        <td class="hide-sm"><span class="camp camp--<?= e($fc) ?>"><?= e($fn) ?></span></td>
                        <td class="num hide-sm"><?= e(number((int) $r['HostPlayerFlowers'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
