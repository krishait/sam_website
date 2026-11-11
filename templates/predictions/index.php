<?php
/** /predictions: who holds each guild war territory after this week's war - pick, see the votes, last week's results. */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\Contests;
use Sam\Domain\Guilds;

$rewardText = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards));
?>
<div class="container store contests-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128302; <?= e(t('pred.title')) ?></h1>
            <?php if ($on): ?><p class="page-sub"><?= e(t('pred.sub', ['reward' => $rewardText])) ?></p><?php endif; ?>
        </div>
        <a class="btn btn--ghost btn--sm" href="/rating?sort=guilds">&larr; <?= e(t('guild.rating')) ?></a>
    </header>
    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('pred.off')) ?></p></div>
    <?php else: $round = $b['round']; $names = array_column($b['guilds'], 'name', 'id'); ?>
        <?php if (count($servers) > 1): ?>
            <nav class="tabs"><?php foreach ($servers as $s): ?><a class="tab <?= $s === $cluster ? 'is-active' : '' ?>" href="/predictions?server=<?= (int) $s ?>"><?= e(Contests::serverName($s)) ?></a><?php endforeach; ?></nav>
        <?php endif; ?>
        <p class="contest__timer"><?= $round['open'] ? t_html('pred.open_until', ['t' => ltime($round['close'], 'd.m H:i')]) : ($round['resolved'] ? e(t('pred.resolved')) : t_html('pred.closed', ['t' => ltime($round['resolve'], 'd.m H:i')])) ?></p>
        <?php if (!$b['territories']): ?>
            <div class="empty card"><p><?= e(t('pred.no_territories')) ?></p></div>
        <?php endif; ?>
        <div class="contests">
            <?php foreach ($b['territories'] as $tr): $key = (int) $tr['key']; $mine = $b['mine'][$key] ?? null; $votes = $b['votes'][$key] ?? []; arsort($votes); $total = array_sum($votes); ?>
                <section class="card contest">
                    <h2 class="contest__title">&#9873; <?= e($tr['name']) ?></h2>
                    <p class="muted"><?= e(t('pred.holds', ['guild' => $tr['owner_name']])) ?></p>
                    <?php if (!empty($tr['purgatory'])): // battle every other Sunday ?>
                        <p class="field__hint"><?= $tr['battle'] ? t_html('purg.pred_battle', ['t' => ltime($tr['battle'], 'H:i')]) : t_html('purg.pred_no_battle', ['t' => ltime($tr['next'], 'd.m H:i')]) ?></p>
                    <?php endif; ?>
                    <?php if ($votes): ?>
                        <ol class="contest__list">
                            <?php foreach (array_slice($votes, 0, 5, true) as $gid => $n): ?>
                                <li class="contest__row contest__row--pct <?= $mine && (string) $mine['league_id'] === (string) $gid ? 'is-me' : '' ?>"><span class="contest__place"><?= (int) round($n * 100 / max(1, $total)) ?>%</span><span class="contest__name"><?= e($names[$gid] ?? '#' . $gid) ?></span><span class="contest__value muted"><?= (int) $n ?></span></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                    <?php if (!Auth::check()): ?>
                        <p class="field__hint"><a href="/login"><?= e(t('pred.login')) ?></a></p>
                    <?php elseif ($tr['open'] ?? $round['open']): ?>
                        <form method="post" action="/predictions" class="treasury__donate">
                            <?= csrf_field() ?>
                            <input type="hidden" name="server" value="<?= (int) $cluster ?>"><input type="hidden" name="territory" value="<?= $key ?>">
                            <select class="input input--select treasury__slot" name="guild" aria-label="<?= e(t('pred.pick')) ?>">
                                <?php foreach ($b['guilds'] as $g): ?><option value="<?= e($g['id']) ?>" <?= ($mine['league_id'] ?? (string) $tr['owner']) === $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn--primary btn--sm"><?= e($mine ? t('pred.change') : t('pred.pick')) ?></button>
                        </form>
                        <?php if ($mine): ?><p class="contest__me"><?= e(t('pred.your_pick', ['guild' => $names[$mine['league_id']] ?? '#' . $mine['league_id']])) ?></p><?php endif; ?>
                    <?php elseif ($mine): ?>
                        <p class="contest__me"><?= e(t('pred.your_pick', ['guild' => $names[$mine['league_id']] ?? '#' . $mine['league_id']])) ?></p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <?php if ($b['last']['week'] !== ''): ?>
            <section class="contest-last">
                <h2 class="quests__title"><?= e(t('pred.last', ['w' => $b['last']['week']])) ?></h2>
                <ul class="contest__prizes">
                    <?php foreach ($b['last']['owners'] as $o): $st = $b['last']['mine'][(int) $o['terr_key']] ?? null; ?>
                        <li><span class="contest__range"><?= e(Guilds::territoryName((int) $o['terr_key'])) ?>:</span> <?= e($o['league_id'] === '' ? t('pred.no_owner') : ($names[$o['league_id']] ?? (($g = Guilds::find($cluster, (string) $o['league_id'])) ? Guilds::label($g) : '#' . $o['league_id']))) ?>
                            <?php if ($st === 'won'): ?> <span class="badge badge--ok">&#10004; <?= e(t('pred.won')) ?></span><?php elseif ($st === 'lost'): ?> <span class="muted">&middot; &#10007; <?= e(t('pred.lost')) ?></span><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <p class="field__hint"><?= e(t('pred.hint')) ?></p>
    <?php endif; ?>
</div>
