<?php
/** /contests: this week's growth contests of a server (live top, prizes, the viewer's place) and last week's winners. */
use Sam\Controller\BattlePassController;
use Sam\Domain\Contests;

$left = max(0, $ends - time());
$prizeText = static fn (array $rewards): string => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards));
?>
<div class="container store contests-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127942; <?= e(t('contest.title')) ?></h1>
            <p class="page-sub"><?= t_html('contest.sub', ['n' => $minLevel, 'from' => ltime(\Sam\Domain\Snapshots::start('week', \Sam\Domain\Snapshots::weekKey()), 'D H:i'), 'to' => ltime(\Sam\Domain\Snapshots::end('week', \Sam\Domain\Snapshots::weekKey()) - 60, 'D H:i')]) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_link('contests'); ?>
        <a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('contest.off')) ?></p></div>
    <?php else: ?>
        <?php if (count($servers) > 1): ?>
            <nav class="tabs" aria-label="<?= e(t('rating.servers')) ?>">
                <?php foreach ($servers as $s): ?><a class="tab <?= $s === $cluster ? 'is-active' : '' ?>" href="/contests?server=<?= (int) $s ?>"><?= e(Contests::serverName($s)) ?></a><?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <p class="contest__timer"><?= e(Contests::serverName($cluster)) ?> · <?= t_html('contest.ends', ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 't' => ltime($ends - 60, 'd.m H:i')]) ?></p>

        <div class="contests">
            <?php foreach ($boards as $cat => $b): ?>
                <section class="card contest">
                    <h2 class="contest__title"><?= e(t('contest.cat_' . $cat)) ?></h2>
                    <?php $prizes = array_filter($b['prizes']); if ($prizes): ?>
                        <ul class="contest__prizes">
                            <?php foreach ($prizes as $range => $rw): ?><li><span class="contest__range"><?= e(t('contest.place_range', ['r' => $range])) ?></span> <?= e($prizeText($rw)) ?></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($b['me']): ?>
                        <p class="contest__me"><?= e(t('contest.my_place', ['place' => $b['me']['place'], 'n' => $b['count'], 'gain' => number($b['me']['gain']), 'name' => $b['me']['name']])) ?></p>
                    <?php endif; ?>
                    <?php if (!$b['top']): ?>
                        <p class="muted"><?= e(t('contest.empty')) ?></p>
                    <?php else: ?>
                        <ol class="contest__list">
                            <?php foreach ($b['top'] as $r): ?>
                                <li class="contest__row <?= $b['me'] && $b['me']['user_id'] === $r['user_id'] ? 'is-me' : '' ?> <?= $r['place'] <= 3 ? 'is-top' : '' ?>">
                                    <span class="contest__place"><?= $r['place'] ?></span>
                                    <span class="contest__name"><?= e($r['name']) ?></span>
                                    <span class="contest__gain">+<?= e(number($r['gain'])) ?></span>
                                    <span class="contest__value muted"><?= e(number($r['value'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <?php if ($last && array_filter($last['results'])): ?>
            <section class="contest-last">
                <h2 class="quests__title"><?= e(t('contest.last_week', ['w' => $last['week']])) ?></h2>
                <div class="contests">
                    <?php foreach ($last['results'] as $cat => $rows): ?>
                        <div class="card contest">
                            <h3 class="contest__title"><?= e(t('contest.cat_' . $cat)) ?></h3>
                            <ol class="contest__list">
                                <?php foreach (array_slice($rows, 0, 3) as $r): ?>
                                    <li class="contest__row is-top"><span class="contest__place"><?= (int) $r['place'] ?></span><span class="contest__name"><?= e($r['character_name']) ?></span><span class="contest__gain">+<?= e(number((int) $r['gain'])) ?></span></li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
        <p class="field__hint"><?= e(t('contest.hint')) ?></p>
    <?php endif; ?>
</div>
