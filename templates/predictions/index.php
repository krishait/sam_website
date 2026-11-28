<?php
/**
 * /predictions: guild war predictions. Several servers: first the server cards; a server: its held territories, each with
 * the votes and a pick (stakes mode: a guild plus a B-Coin stake of that server, once per week), the guild rating dialog
 * (who holds what, strongest guilds) and last week's results.
 */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\Contests;
use Sam\Domain\Guilds;
use Sam\Domain\Predictions;

$rewardText = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards));
$x = rtrim(rtrim(number_format((float) $settings['multiplier'], 2, '.', ''), '0'), '.');
$sub = $stakes && Predictions::oddsOn() ? t('pred.sub_odds', ['min' => $settings['stake_min'], 'max' => $settings['stake_max']]) : ($stakes ? t('pred.sub_stakes', ['min' => $settings['stake_min'], 'max' => $settings['stake_max'], 'x' => $x]) : t('pred.sub', ['reward' => $rewardText]));
?>
<div class="container store contests-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128302; <?= e(t('pred.title')) ?></h1>
            <?php if ($on): ?><p class="page-sub"><?= e($sub) ?></p><?php endif; ?>
        </div>
        <?php if ($on && $b !== null && count($servers) > 1): ?>
            <a class="btn btn--ghost btn--sm" href="/predictions">&larr; <?= e(t('pred.servers_back')) ?></a>
        <?php else: ?>
            <?php [$backHref, $backLabel] = back_link('predictions'); ?>
            <a class="btn btn--ghost btn--sm" href="<?= e($backHref === '/rating' ? '/rating?sort=guilds' : $backHref) ?>">&larr; <?= e($backHref === '/rating' ? t('guild.rating') : $backLabel) ?></a>
        <?php endif; ?>
    </header>
    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('pred.off')) ?></p></div>
    <?php elseif ($b === null): // server cards ?>
        <h2 class="quests__title"><?= e(t('pred.choose_server')) ?></h2>
        <div class="pred-servers">
            <?php foreach ($cards as $c): $cb = $c['board']; $open = array_filter($cb['territories'], static fn ($t) => $t['open'] ?? false); $myN = count($cb['mine']); ?>
                <a class="card pred-server" href="/predictions?server=<?= (int) $c['id'] ?>">
                    <span class="pred-server__icon" aria-hidden="true">&#9876;</span>
                    <span class="pred-server__name"><?= e(Contests::serverName((int) $c['id'])) ?></span>
                    <span class="pred-server__meta"><?= e(t('pred.server_terr', ['n' => count($cb['territories'])])) ?><?php if ($myN): ?> &middot; <?= e(t('pred.server_mine', ['n' => $myN])) ?><?php endif; ?></span>
                    <span class="pred-server__state <?= $open ? 'is-open' : '' ?>"><?= $open ? t_html('pred.server_open', ['t' => ltime($cb['round']['close'], 'd.m H:i')]) : e(t('pred.server_closed')) ?></span>
                    <?php if ($stakes && Auth::check() && ($cur = Predictions::currency((int) $c['id'])) !== null): ?>
                        <span class="pred-server__bal"><?= e(t('pred.balance', ['n' => number((int) ($balances[$cur]['balance'] ?? 0))])) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e($stakes ? (Predictions::oddsOn() ? t('pred.hint_odds') : t('pred.hint_stakes', ['x' => $x])) : t('pred.hint')) ?></p>
    <?php else: $round = $b['round']; $names = array_column($b['guilds'], 'name', 'id'); $cur = Predictions::currency($cluster); $bal = $cur !== null ? (int) ($balances[$cur]['balance'] ?? 0) : 0; ?>
        <?php if (count($servers) > 1): ?>
            <nav class="tabs"><?php foreach ($servers as $s): ?><a class="tab <?= $s === $cluster ? 'is-active' : '' ?>" href="/predictions?server=<?= (int) $s ?>"><?= e(Contests::serverName($s)) ?></a><?php endforeach; ?></nav>
        <?php endif; ?>
        <div class="pred-bar">
            <p class="contest__timer"><?= $round['open'] ? t_html('pred.open_until', ['t' => ltime($round['close'], 'd.m H:i')]) : ($round['resolved'] ? e(t('pred.resolved')) : t_html('pred.closed', ['t' => ltime($round['resolve'], 'd.m H:i')])) ?></p>
            <button type="button" class="pred-rating-btn" data-dialog-open="pred-rating">&#127942; <?= e(t('pred.guild_rating')) ?></button>
        </div>
        <?php if ($stakes && Auth::check() && $cur !== null): ?><p class="pred-balance">&#128176; <?= e(t('pred.balance', ['n' => number($bal)])) ?></p><?php endif; ?>
        <?php if (!$b['territories']): ?>
            <div class="empty card"><p><?= e(t('pred.no_territories')) ?></p></div>
        <?php endif; ?>
        <div class="contests">
            <?php foreach ($b['territories'] as $tr): $key = (int) $tr['key']; $mine = $b['mine'][$key] ?? null; $votes = $b['votes'][$key] ?? []; arsort($votes); $total = array_sum($votes);
                $mineText = $mine === null ? '' : ((int) $mine['stake'] > 0
                    ? t('pred.your_stake', ['n' => number((int) $mine['stake']), 'guild' => $names[$mine['league_id']] ?? '#' . $mine['league_id'], 'win' => number((int) floor((int) $mine['stake'] * ((float) ($mine['multiplier'] ?? 0) > 0 ? (float) $mine['multiplier'] : (float) $settings['multiplier'])))])
                    : t('pred.your_pick', ['guild' => $names[$mine['league_id']] ?? '#' . $mine['league_id']])); ?>
                <section class="card contest pred-terr <?= $mine ? 'has-pick' : '' ?>">
                    <h2 class="contest__title">&#9873; <?= e($tr['name']) ?></h2>
                    <p class="muted"><?= e(t('pred.holds', ['guild' => $tr['owner_name']])) ?></p>
                    <?php if (!empty($tr['purgatory'])): // battle every other Sunday ?>
                        <p class="field__hint"><?= $tr['battle'] ? t_html('purg.pred_battle', ['t' => ltime($tr['battle'], 'H:i')]) : t_html('purg.pred_no_battle', ['t' => ltime($tr['next'], 'd.m H:i')]) ?></p>
                    <?php endif; ?>
                    <?php if ($votes): ?>
                        <ol class="contest__list">
                            <?php foreach (array_slice($votes, 0, 5, true) as $gid => $n): ?>
                                <li class="contest__row contest__row--pct <?= $mine && (string) $mine['league_id'] === (string) $gid ? 'is-me' : '' ?>"><span class="contest__place"><?= (int) round($n * 100 / max(1, $total)) ?>%</span><span class="contest__name"><?= e($names[$gid] ?? '#' . $gid) ?></span><span class="contest__value muted"><?php if (!empty($tr['odds'][$gid])): ?><span class="pred-odds" title="<?= e(t('pred.odds_title')) ?>">&times;<?= e(rtrim(rtrim(number_format((float) $tr['odds'][$gid], 2, '.', ''), '0'), '.')) ?></span> &middot; <?php endif; ?><?= (int) $n ?><?php if ($stakes && $cur !== null && ($bc = (int) ($b['staked'][$key][$gid] ?? 0)) > 0): ?> &middot; <span class="pred-staked" title="<?= e(t('pred.staked_total', ['n' => number($bc)])) ?>"><?= e(number_short($bc)) ?><?= coin_img($cur, 14) ?></span><?php endif; ?></span></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                    <?php if (!Auth::check()): ?>
                        <p class="field__hint"><a href="/login"><?= e(t('pred.login')) ?></a></p>
                    <?php elseif (($tr['open'] ?? $round['open']) && !($stakes && $mine)): ?>
                        <form method="post" action="/predictions" class="pred-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="server" value="<?= (int) $cluster ?>"><input type="hidden" name="territory" value="<?= $key ?>">
                            <select class="input input--select" name="guild" aria-label="<?= e(t('pred.pick')) ?>">
                                <?php foreach ($b['guilds'] as $g): $gx = $tr['odds'][$g['id']] ?? null; ?><option value="<?= e($g['id']) ?>" <?= ($mine['league_id'] ?? (string) $tr['owner']) === $g['id'] ? 'selected' : '' ?><?= $gx !== null ? ' data-odds="' . e((string) $gx) . '"' : '' ?>><?= e($g['name'] . ($gx !== null ? ' — ×' . rtrim(rtrim(number_format((float) $gx, 2, '.', ''), '0'), '.') : '')) ?></option><?php endforeach; ?>
                            </select>
                            <?php if ($stakes): ?>
                                <input class="input pred-form__stake" type="number" name="stake" min="<?= (int) $settings['stake_min'] ?>" max="<?= (int) $settings['stake_max'] ?>" step="1" required
                                       value="<?= (int) min($settings['stake_max'], max($settings['stake_min'], min(50, $bal))) ?>" aria-label="<?= e(t('pred.stake')) ?>" title="<?= e(t('pred.stake')) ?>">
                                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('pred.stake_btn')) ?></button>
                                <?php if (!empty($tr['odds'])): ?><span class="pred-win muted" data-pred-win data-text="<?= e(t('pred.potential_win')) ?>"></span><?php endif; ?>
                            <?php else: ?>
                                <button type="submit" class="btn btn--primary btn--sm"><?= e($mine ? t('pred.change') : t('pred.pick')) ?></button>
                            <?php endif; ?>
                        </form>
                        <?php if ($mine): ?><p class="contest__me"><?= e($mineText) ?></p><?php endif; ?>
                    <?php elseif ($mine): ?>
                        <p class="contest__me"><?= e($mineText) ?></p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <?php if ($b['last']['week'] !== ''): ?>
            <section class="contest-last">
                <h2 class="quests__title"><?= e(t('pred.last', ['w' => $b['last']['week']])) ?></h2>
                <ul class="contest__prizes">
                    <?php foreach ($b['last']['owners'] as $o): $lm = $b['last']['mine'][(int) $o['terr_key']] ?? null; $st = $lm['status'] ?? null; $stake = (int) ($lm['stake'] ?? 0); ?>
                        <li><span class="contest__range"><?= e(Guilds::territoryName((int) $o['terr_key'])) ?>:</span> <?= e($o['league_id'] === '' ? t('pred.no_owner') : ($names[$o['league_id']] ?? (($g = Guilds::find($cluster, (string) $o['league_id'])) ? Guilds::label($g) : '#' . $o['league_id']))) ?>
                            <?php if ($st === 'won'): ?> <span class="badge badge--ok">&#10004; <?= e($stake > 0 ? t('pred.won_stake', ['n' => number((int) $lm['payout'])]) : t('pred.won')) ?></span>
                            <?php elseif ($st === 'lost'): ?> <span class="muted">&middot; &#10007; <?= e($stake > 0 ? t('pred.lost_stake', ['n' => number($stake)]) : t('pred.lost')) ?></span>
                            <?php elseif ($st === 'refunded'): ?> <span class="muted">&middot; &#8617; <?= e(t('pred.refunded', ['n' => number($stake)])) ?></span><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <p class="field__hint"><?= e($stakes ? (Predictions::oddsOn() ? t('pred.hint_odds') : t('pred.hint_stakes', ['x' => $x])) : t('pred.hint')) ?></p>

        <?php // Guild rating: who holds each territory now, and the strongest guilds with their territories.
        $held = [];
        foreach ($b['territories'] as $tr) {
            $held[(string) $tr['owner']] = ($held[(string) $tr['owner']] ?? 0) + 1;
        }
        $at = Guilds::territories($cluster)['at']; ?>
        <dialog class="sheet rules-dialog pred-rating" id="pred-rating" aria-labelledby="pred-rating-title">
            <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
            <h2 class="pay-card__title" id="pred-rating-title">&#127942; <?= e(t('pred.guild_rating')) ?> &middot; <?= e(Contests::serverName($cluster)) ?></h2>
            <h3 class="pred-rating__sub"><?= e(t('pred.rating_terr')) ?></h3>
            <ul class="pred-rating__terr">
                <?php foreach ($b['territories'] as $tr): ?>
                    <li><span>&#9873; <?= e($tr['name']) ?></span><strong><?= e($tr['owner_name']) ?></strong></li>
                <?php endforeach; ?>
                <?php if (!$b['territories']): ?><li class="muted"><?= e(t('pred.no_territories')) ?></li><?php endif; ?>
            </ul>
            <h3 class="pred-rating__sub"><?= e(t('pred.rating_top')) ?></h3>
            <ol class="pred-rating__top">
                <?php foreach (array_slice($b['guilds'], 0, 10) as $i => $g): ?>
                    <li class="<?= $i < 3 ? 'is-top' : '' ?>"><span class="pred-rating__place"><?= $i + 1 ?></span><span class="pred-rating__name"><?= e($g['name']) ?></span>
                        <span class="muted"><?= e(t('pred.rating_power', ['p' => number($g['power']), 'n' => $g['count']])) ?><?php if (!empty($held[$g['id']])): ?> &middot; <?= e(t('pred.rating_held', ['n' => $held[$g['id']]])) ?><?php endif; ?></span></li>
                <?php endforeach; ?>
            </ol>
            <?php if ($at > 0): ?><p class="field__hint"><?= e(t('pred.rating_at', ['t' => ltime_text($at, 'd.m H:i')])) ?></p><?php endif; ?>
        </dialog>
    <?php endif; ?>
</div>
