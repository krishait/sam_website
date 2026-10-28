<?php
use Sam\Controller\BattlePassController;
use Sam\Domain\GuildRewards;
use Sam\Domain\Guilds;

$classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
// What the members can claim this period for what the guild holds (Admin → Guild bonuses).
$gs = GuildRewards::settings();
$gives = [];
foreach (Guilds::terrKeys($g) ?: [GuildRewards::NONE] as $k) {
    $row = $gs['rows'][(string) $k] ?? null;
    if ($row && $row['on'] && $row['rewards']) {
        $gives[GuildRewards::rowName((string) $k)] = $row['rewards'];
    }
}
$gives = GuildRewards::ready() ? $gives : [];
$rewardIcon = static function (array $r): string {
    $row = $r['type'] === 'item' ? BattlePassController::item((int) $r['item']) : null;
    return $row !== null
        ? '<img src="' . e(\Sam\Repo\ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="28" height="28" loading="lazy">'
        : (['coins' => '&#9673;', 'premium' => '&#9813;'][$r['type']] ?? '&#127873;');
};
?>
<div class="container page-wide">
    <article class="card char-page char-page--wide">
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
            <?php if ($g['level'] > 0): ?><div><dt><?= e(t('cabinet.level')) ?></dt><dd><?= (int) $g['level'] ?></dd></div><?php endif; ?>
            <?php if (!empty($g['terr'])): ?><div><dt><?= e(t('guild.territories')) ?></dt><dd><?= count($g['terr']) ?></dd></div><?php endif; ?>
        </dl>

        <?php if (!empty($g['terr'])): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title"><?= e(t('guild.territories')) ?></h2>
                <p class="guild-terr"><?php foreach ($g['terr'] as $tn): ?><span class="tag guild-terr__item">&#9873; <?= e($tn) ?></span><?php endforeach; ?></p>
            </section>
        <?php endif; ?>

        <?php if ($gives): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title"><?= e(t('gbonus.title')) ?></h2>
                <div class="guild-bonuses">
                    <?php foreach ($gives as $rowName => $rewards): ?>
                        <div class="guild-bonus">
                            <h3 class="guild-bonus__name">&#9873; <?= e($rowName) ?></h3>
                            <p class="guild-gives">
                                <?php foreach ($rewards as $rw): ?><span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $rewardIcon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="field__hint"><?= e(t('gbonus.guild_hint', ['period' => t('gbonus.period_' . $gs['period']), 'days' => $gs['min_days']])) ?> <a href="/cabinet/guild-rewards"><?= e(t('gbonus.title')) ?> &rarr;</a></p>
            </section>
        <?php endif; ?>

        <?php if (\Sam\Domain\GuildGoals::enabled()): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title">&#127919; <?= e(t('ggoal.title')) ?></h2>
                <?= \Sam\Core\View::partial('guild_goals', ['goals' => \Sam\Domain\GuildGoals::progress($cluster, (string) $g['id'])]) ?>
                <p class="field__hint"><?= e(t('ggoal.guild_hint', ['days' => \Sam\Domain\GuildGoals::settings()['min_days']])) ?> <a href="/cabinet/guild-rewards#goals"><?= e(t('gbonus.title')) ?> &rarr;</a></p>
            </section>
        <?php endif; ?>

        <?php if ($treasury !== null): ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title">&#128176; <?= e(t('treasury.title')) ?></h2>
                <?php if ($treasury): ?>
                    <p class="guild-gives">
                        <?php foreach (array_slice($treasury, 0, 24) as $lot): ?><span class="vip-gift" title="<?= e(t('treasury.from', ['name' => $lot['donor_name'], 'date' => date('d.m.Y', strtotime((string) $lot['created_at']))])) ?>"><span class="pass__icon"><img src="<?= e(\Sam\Repo\ShopRepo::iconUrl((string) $lot['icon'])) ?>" alt="" width="28" height="28" loading="lazy"></span><span class="vip-gift__label"><?= e($lot['name']) ?> &times;<?= e(number((int) $lot['quantity'])) ?></span></span><?php endforeach; ?>
                    </p>
                <?php else: ?>
                    <p class="muted"><?= e(t('treasury.empty')) ?></p>
                <?php endif; ?>
                <p class="field__hint"><?= e(t('treasury.guild_hint')) ?> <a href="/cabinet/guild-rewards#treasury"><?= e(t('treasury.title')) ?> &rarr;</a></p>
            </section>
        <?php endif; ?>

        <section class="char-wallet">
            <h2 class="char-wallet__title"><?= e(t('guild.members')) ?></h2>
            <?php if (!$g['members']): ?><p class="muted"><?= e(t('guild.no_members')) ?></p><?php else: ?>
            <?php // Cards on phones; on wide screens the same rows line up as a table (CSS grid with the header row).
            $cols = ['l' => t('cabinet.level'), 'f' => t('cabinet.power'), 'w' => t('guild.contribution'), 'j' => t('guild.joined_col')]; ?>
            <ul class="guild-members">
                <li class="guild-member guild-member--head" aria-hidden="true">
                    <span></span><span><?= e(t('rating.name')) ?></span>
                    <?php foreach ($cols as $label): ?><span class="gm-cell"><?= e($label) ?></span><?php endforeach; ?>
                </li>
                <?php foreach ($g['members'] as $rid => $m):
                    $rid = (string) $rid;
                    $c = $chars[$rid] ?? null;
                    $name = $c ? char_name($c) : ($m['n'] !== '' ? $m['n'] : '#' . $rid);
                    $rank = Guilds::rank((int) $m['c']); ?>
                    <li class="guild-member guild-member--<?= e($rank) ?>">
                        <?php if (isset($classKeys[(int) $m['p']])): ?>
                            <img class="guild-member__class" src="<?= e(asset('img/class/icon-' . (int) $m['p'] . '.webp')) ?>" alt="<?= e(t('class.' . $classKeys[(int) $m['p']])) ?>" title="<?= e(t('class.' . $classKeys[(int) $m['p']])) ?>" width="30" height="30" loading="lazy">
                        <?php else: ?><span></span><?php endif; ?>
                        <div class="guild-member__main">
                            <a class="guild-member__name" href="/character/<?= $cluster ?>/<?= e($rid) ?>"><?= e($name) ?></a>
                            <?php if ($c && ($owner = $owners[(string) $c['AccountID']] ?? 0)): ?><a class="char-link" href="/u/<?= (int) $owner ?>" data-profile title="<?= e(t('charpage.owner_profile')) ?>">&#9432;</a><?php endif; ?>
                            <span class="tag guild-rank"><?= e(t('guild.rank_' . $rank)) ?></span>
                        </div>
                        <span class="gm-cell" data-l="<?= e($cols['l']) ?>"><?= (int) $m['l'] ?></span>
                        <span class="gm-cell" data-l="<?= e($cols['f']) ?>"><?= e(number((int) $m['f'])) ?></span>
                        <span class="gm-cell" data-l="<?= e($cols['w']) ?>"><?= e(number((int) $m['w'])) ?> / <?= e(number((int) $m['t'])) ?></span>
                        <span class="gm-cell" data-l="<?= e($cols['j']) ?>"><?= $m['j'] > 0 ? e(date('d.m.Y', (int) $m['j'])) : '—' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if ($updated): ?><p class="field__hint"><?= e(t('guild.updated', ['t' => date('d.m.Y H:i', $updated)])) ?></p><?php endif; ?>
        </section>
    </article>
    <p class="sheet-page__back"><a href="/rating?<?= e(http_build_query(['server' => $serverName, 'sort' => 'guilds'])) ?>">&larr; <?= e(t('guild.rating')) ?></a></p>
</div>
