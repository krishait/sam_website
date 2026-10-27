<?php
use Sam\Domain\Guilds;

$classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
?>
<div class="container narrow">
    <article class="card char-page">
        <header class="char__head">
            <span class="avatar guild-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(Guilds::label($g), 0, 1))) ?></span>
            <div>
                <h1 class="char-page__name guild-c--<?= Guilds::color($g) ?>"><?= e(Guilds::label($g)) ?></h1>
                <p class="char__server"><?= e($serverName) ?> · <?= e(t('guild.title')) ?><?php if ($g['level'] > 0): ?> · <?= e(t('guild.level_n', ['n' => $g['level']])) ?><?php endif; ?></p>
            </div>
        </header>
        <dl class="char__stats">
            <div><dt><?= e(t('guild.leader')) ?></dt><dd><?php if ($g['leader'] !== ''): ?><a href="/character/<?= $cluster ?>/<?= e($g['leader']) ?>"><?= e($g['leader_name'] !== '' ? $g['leader_name'] : '#' . $g['leader']) ?></a><?php else: ?>—<?php endif; ?></dd></div>
            <div><dt><?= e(t('guild.members')) ?></dt><dd><?= (int) $g['count'] ?></dd></div>
            <div><dt><?= e(t('guild.power')) ?></dt><dd><?= $g['power'] > 0 ? e(number((int) $g['power'])) : '—' ?></dd></div>
            <div><dt><?= e(t('guild.avg_power')) ?></dt><dd><?= $g['avg'] > 0 ? e(number((int) $g['avg'])) : '—' ?></dd></div>
        </dl>

        <?php if (!empty($g['terr'])): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title"><?= e(t('guild.territories')) ?></h2>
                <p class="guild-terr"><?php foreach ($g['terr'] as $tn): ?><span class="tag guild-terr__item">&#9873; <?= e($tn) ?></span><?php endforeach; ?></p>
            </section>
        <?php endif; ?>
        <?php // What the members can claim this period for what the guild holds (Admin → Guild bonuses).
        $gs = \Sam\Domain\GuildRewards::settings();
        $gives = [];
        foreach (\Sam\Domain\Guilds::terrKeys($g) ?: [\Sam\Domain\GuildRewards::NONE] as $k) {
            $row = $gs['rows'][(string) $k] ?? null;
            if ($row && $row['on'] && $row['rewards']) {
                $gives[\Sam\Domain\GuildRewards::rowName((string) $k)] = $row['rewards'];
            }
        }
        $rewardIcon = static function (array $r): string {
            $row = $r['type'] === 'item' ? \Sam\Controller\BattlePassController::item((int) $r['item']) : null;
            return $row !== null
                ? '<img src="' . e(\Sam\Repo\ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="28" height="28" loading="lazy">'
                : (['coins' => '&#9673;', 'premium' => '&#9813;'][$r['type']] ?? '&#127873;');
        }; ?>
        <?php if ($gives && \Sam\Domain\GuildRewards::ready()): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title"><?= e(t('gbonus.title')) ?></h2>
                <?php foreach ($gives as $rowName => $rewards): ?>
                    <p class="guild-gives"><strong><?= e($rowName) ?>:</strong>
                        <?php foreach ($rewards as $rw): ?><span class="vip-gift" title="<?= e(\Sam\Controller\BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $rewardIcon($rw) ?></span><span class="vip-gift__label"><?= e(\Sam\Controller\BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?>
                    </p>
                <?php endforeach; ?>
                <p class="field__hint"><?= e(t('gbonus.guild_hint', ['period' => t('gbonus.period_' . $gs['period']), 'days' => $gs['min_days']])) ?> <a href="/cabinet/guild-rewards"><?= e(t('gbonus.title')) ?> &rarr;</a></p>
            </section>
        <?php endif; ?>
        <section class="char-wallet">
            <h2 class="char-wallet__title"><?= e(t('guild.members')) ?></h2>
            <?php if (!$g['members']): ?><p class="muted"><?= e(t('guild.no_members')) ?></p><?php endif; ?>
            <ul class="guild-members">
                <?php foreach ($g['members'] as $rid => $m):
                    $rid = (string) $rid;
                    $c = $chars[$rid] ?? null;
                    $name = $c ? char_name($c) : ($m['n'] !== '' ? $m['n'] : '#' . $rid);
                    $rank = Guilds::rank((int) $m['c']); ?>
                    <li class="guild-member guild-member--<?= e($rank) ?>">
                        <?php if (isset($classKeys[(int) $m['p']])): ?>
                            <img class="guild-member__class" src="<?= e(asset('img/class/icon-' . (int) $m['p'] . '.webp')) ?>" alt="<?= e(t('class.' . $classKeys[(int) $m['p']])) ?>" title="<?= e(t('class.' . $classKeys[(int) $m['p']])) ?>" width="30" height="30" loading="lazy">
                        <?php endif; ?>
                        <div class="guild-member__main">
                            <a class="guild-member__name" href="/character/<?= $cluster ?>/<?= e($rid) ?>"><?= e($name) ?></a>
                            <?php if ($c && ($owner = $owners[(string) $c['AccountID']] ?? 0)): ?><a class="char-link" href="/u/<?= (int) $owner ?>" data-profile title="<?= e(t('charpage.owner_profile')) ?>">&#9432;</a><?php endif; ?>
                            <span class="tag guild-rank"><?= e(t('guild.rank_' . $rank)) ?></span>
                            <small class="muted guild-member__meta">
                                <?= e(t('cabinet.level')) ?> <?= (int) $m['l'] ?> · <?= e(t('cabinet.power')) ?> <?= e(number((int) $m['f'])) ?>
                                · <?= e(t('guild.contribution')) ?> <?= e(number((int) $m['w'])) ?> / <?= e(number((int) $m['t'])) ?>
                                <?php if ($m['j'] > 0): ?>· <?= e(t('guild.joined', ['d' => date('d.m.Y', (int) $m['j'])])) ?><?php endif; ?>
                            </small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($updated): ?><p class="field__hint"><?= e(t('guild.updated', ['t' => date('d.m.Y H:i', $updated)])) ?></p><?php endif; ?>
        </section>
    </article>
    <p class="sheet-page__back"><a href="/rating?<?= e(http_build_query(['server' => $serverName, 'sort' => 'guilds'])) ?>">&larr; <?= e(t('guild.rating')) ?></a></p>
</div>
