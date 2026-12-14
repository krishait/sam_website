<?php
/** Cabinet → Guild bonuses: rewards for the account's guild characters, by the territories their guilds hold. */
use Sam\Controller\BattlePassController;
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;
use Sam\Repo\ShopRepo;

// Same icons as the VIP rewards page: the shop item's icon, a symbol for G-Coins / premium.
$icon = static function (array $r): string {
    if ($r['type'] === 'item') {
        $row = BattlePassController::item((int) $r['item']);
        if ($row !== null) {
            return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="36" height="36" loading="lazy">';
        }
    }
    return reward_symbol($r);
};
?>
<div class="container cabinet vip-page">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('gbonus.title')) ?></h1>
            <p class="page-sub"><?= e(t('gbonus.sub', ['period' => t('gbonus.period_' . $settings['period']), 'days' => $settings['min_days']])) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('guild_rewards', 'bonuses'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('gbonus.off')) ?></span></div>
    <?php elseif (!$rows): ?>
        <div class="empty card"><p><?= e(t('gbonus.none')) ?></p><p class="muted"><a href="/rating?sort=guilds"><?= e(t('guild.rating')) ?> &rarr;</a></p></div>
    <?php else: ?>
        <ol class="vip-levels gbonus">
            <?php foreach ($rows as $r): $server = (string) (Config::get('servers.' . $r['server']) ?? '#' . $r['server']); ?>
                <li class="vip-lvl <?= $r['claimed'] === null && $r['chars'] ? 'is-reached' : '' ?>">
                    <span class="vip-lvl__meta">
                        <strong><?= e($r['name']) ?></strong>
                        <span class="muted"><?= e($server) ?></span>
                        <?php if (\Sam\Domain\Purgatory::isPurgatory($r['key']) && ($nb = \Sam\Domain\Purgatory::nextBattle())): ?>
                            <small class="muted"><?= t_html('purg.cycle_hint', ['t' => ltime($nb, 'd.m H:i')]) ?></small>
                        <?php endif; ?>
                    </span>
                    <span class="vip-lvl__gifts">
                        <?php foreach ($r['rewards'] as $rw): ?>
                            <span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $icon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span>
                        <?php endforeach; ?>
                    </span>
                    <span class="vip-lvl__state gbonus__state">
                        <?php if ($r['claimed'] !== null): ?>
                            <span class="badge badge--ok" title="<?= e(ltime_text((string) $r['claimed'])) ?>">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                        <?php elseif ($r['chars']): ?>
                            <form method="post" action="/cabinet/guild-rewards/claim" class="gbonus__form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="row" value="<?= e($r['key']) ?>">
                                <select class="input input--select" name="character" aria-label="<?= e(t('vip.send_items_to')) ?>">
                                    <?php foreach ($r['chars'] as $c): ?>
                                        <option value="<?= e(CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c) . ' · ' . $c['guild']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn--primary btn--sm" data-busy-text="<?= e(t('inventory.sending')) ?>"><?= e(t('bp.claim')) ?></button>
                            </form>
                        <?php else: $w = $r['waiting'][0] ?? null; ?>
                            <span class="muted">&#128274; <?= e(isset($w['why']['level'])
                                ? t('gbonus.wait_level', ['name' => char_name($w), 'n' => $w['why']['level']])
                                : t('gbonus.wait_days', ['name' => char_name($w), 'n' => $w['why']['days'] ?? 0])) ?></span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <p class="field__hint"><?= t_html('gbonus.hint', ['t' => ltime($reset, 'd.m.Y H:i')]) ?></p>

    <?php if ($fund): ?>
        <section id="fund" class="treasury">
            <h2 class="treasury__title">&#129689; <?= e(t('gfund.title')) ?></h2>
            <p class="page-sub"><?= e(t(\Sam\Domain\GuildFund::settings()['territory_once'] ? 'gfund.sub_once' : (\Sam\Domain\GuildFund::settings()['first_only'] ? 'gfund.sub_first' : 'gfund.sub'))) ?></p>
            <?php foreach ($fund as $f): $server = (string) (Config::get('servers.' . $f['server']) ?? '#' . $f['server']); $unit = ['type' => $f['reward']['type'], 'amount' => $f['share']]; ?>
                <article class="card treasury__guild gfund">
                    <header class="treasury__head">
                        <div>
                            <h3 class="treasury__name"><a href="/guild/<?= (int) $f['server'] ?>/<?= e((string) $f['guild']['id']) ?>"><?= e($f['guild']['name']) ?></a></h3>
                            <span class="muted"><?= e($server) ?></span>
                        </div>
                    </header>
                    <dl class="gfund__nums">
                        <div><dt><?= e(t('gfund.pool')) ?></dt><dd><?= reward_symbol($f['reward']) ?> <?= e(BattlePassController::rewardLabel(['type' => $f['reward']['type'], 'amount' => $f['pool']])) ?></dd></div>
                        <div><dt><?= e(t('gfund.members')) ?></dt><dd><?= number($f['members']) ?></dd></div>
                        <div><dt><?= e(t('gfund.share')) ?></dt><dd><?= e(BattlePassController::rewardLabel($unit)) ?></dd></div>
                    </dl>
                    <div class="gfund__state">
                        <?php if ($f['claimed'] !== null): ?>
                            <span class="badge badge--ok" title="<?= e(ltime_text((string) $f['claimed'])) ?>">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                        <?php elseif ($f['chars'] && $f['amount'] > 0): ?>
                            <form method="post" action="/cabinet/guild-rewards/fund" class="gbonus__form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="character" value="<?= e(CharacterRepo::ref($f['chars'][0])) ?>">
                                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('gfund.take', ['reward' => BattlePassController::rewardLabel($f['reward'])])) ?></button>
                            </form>
                            <?php if (count($f['chars']) > 1): ?><small class="muted"><?= e(t('gfund.chars', ['n' => count($f['chars']), 'names' => implode(', ', array_map('char_name', $f['chars']))])) ?></small><?php endif; ?>
                        <?php elseif ($f['chars']): ?>
                            <span class="muted"><?= e(t('gfund.small')) ?></span>
                        <?php else: $w = $f['waiting'][0] ?? null; ?>
                            <span class="muted">&#128274; <?= e(isset($w['why']['level'])
                                ? t('gbonus.wait_level', ['name' => char_name($w), 'n' => $w['why']['level']])
                                : t('gbonus.wait_days', ['name' => char_name($w), 'n' => $w['why']['days'] ?? 0])) ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($fundGc): $gs = $fundGcSettings; ?>
        <section id="fund-gc" class="treasury">
            <h2 class="treasury__title">&#129689; <?= e(t('gfgc.title')) ?></h2>
            <p class="page-sub"><?= e(t('gfgc.sub', ['days' => $gs['min_days'], 'active' => $gs['active_days']])) ?></p>
            <?php foreach ($fundGc as $g): $server = (string) (Config::get('servers.' . $g['server']) ?? '#' . $g['server']); ?>
                <article class="card treasury__guild gfund">
                    <header class="treasury__head">
                        <div>
                            <h3 class="treasury__name"><a href="/guild/<?= (int) $g['server'] ?>/<?= e((string) $g['guild']['id']) ?>"><?= e($g['guild']['name']) ?></a></h3>
                            <span class="muted"><?= e($server) ?></span>
                        </div>
                    </header>
                    <dl class="gfund__nums">
                        <div><dt><?= e(t('gfgc.waiting')) ?></dt><dd><?= number($g['waiting'] + $g['carried']) ?> GC</dd></div>
                        <div><dt><?= e(t('gfgc.active')) ?></dt><dd><?= number($g['active']) ?></dd></div>
                        <div><dt><?= e(t('gfgc.next')) ?></dt><dd><?= ltime($g['next']->getTimestamp(), 'd.m H:i') ?></dd></div>
                        <?php if ($g['last']): ?>
                            <div><dt><?= e(t('gfgc.last')) ?></dt><dd><?= (int) $g['last']['share'] > 0 ? e(t('gfgc.last_share', ['n' => number((int) $g['last']['share']), 'm' => (int) $g['last']['members']])) : '—' ?></dd></div>
                            <div><dt><?= e(t('gfgc.mine')) ?></dt><dd><?= $g['mine'] !== null ? number((int) $g['mine']) . ' BC' : '—' ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($g['last'] && $g['mine'] !== null && (int) $g['mine'] < (int) $g['last']['share']): ?>
                        <p class="field__hint"><?= e(t('gfgc.mine_split', ['n' => number((int) $g['last']['share'])])) ?></p>
                    <?php endif; ?>
                    <?php if ($g['given']): ?>
                        <p class="alert alert--info"><span><?= str_replace(':t', (string) ltime($g['next']->getTimestamp(), 'd.m H:i'), e(t('gfgc.given', ['t' => ':t']))) /* the viewer's local time, like «Наступна виплата» */ ?></span></p>
                    <?php else: ?>
                    <form method="post" action="/cabinet/guild-fund/donate" class="treasury__donate" data-confirm="<?= e(t('gfgc.confirm')) ?>">
                        <?= csrf_field() ?>
                        <?php if (count($g['chars']) > 1): ?>
                            <select class="input input--select" name="character" aria-label="<?= e(t('gfgc.as')) ?>">
                                <?php foreach ($g['chars'] as $c): ?>
                                    <option value="<?= e(CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="hidden" name="character" value="<?= e(CharacterRepo::ref($g['chars'][0])) ?>">
                        <?php endif; ?>
                        <input class="input" type="number" name="amount" min="<?= $gs['min_amount'] ?>" max="<?= $gs['max_amount'] ?>" step="1" required placeholder="<?= e(t('gfgc.amount')) ?>" aria-label="<?= e(t('gfgc.amount')) ?>">
                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('gfgc.donate')) ?></button>
                    </form>
                    <?php endif; ?>
                    <p class="field__hint"><?= e(t('gfgc.hint', ['min' => $gs['min_amount']])) ?></p>
                    <?php if ($g['leader']): ?>
                        <details class="user-fold">
                            <summary class="btn btn--ghost btn--sm"><?= e(t('gfgc.donors', ['n' => count($g['donations'])])) ?></summary>
                            <?php if (!$g['donations']): ?><p class="muted">—</p><?php else: ?>
                                <div class="table-card"><table class="table table--compact">
                                    <thead><tr><th><?= e(t('gfgc.when')) ?></th><th><?= e(t('gfgc.who')) ?></th><th>GC</th><th><?= e(t('gfgc.state')) ?></th></tr></thead>
                                    <tbody>
                                    <?php foreach ($g['donations'] as $d): ?>
                                        <tr><td><?= ltime((string) $d['created_at'], 'd.m H:i') ?></td><td><?= e((string) $d['character_name']) ?></td><td><?= number((int) $d['amount']) ?></td>
                                            <td><?= e(t('gfgc.st_' . \Sam\Domain\GuildFundGc::stateOf($d))) ?></td></tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table></div>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($goals): ?>
        <section id="goals" class="treasury">
            <h2 class="treasury__title">&#127919; <?= e(t('ggoal.title')) ?></h2>
            <p class="page-sub"><?= t_html('ggoal.sub', ['days' => $goalDays, 't' => ltime(\Sam\Domain\Snapshots::end('week', \Sam\Domain\Snapshots::weekKey()) - 60, 'd.m H:i')]) ?></p>
            <?php foreach ($goals as $g): $server = (string) (Config::get('servers.' . $g['server']) ?? '#' . $g['server']); ?>
                <article class="card treasury__guild">
                    <header class="treasury__head">
                        <div>
                            <h3 class="treasury__name"><a href="/guild/<?= (int) $g['server'] ?>/<?= e((string) $g['guild']['id']) ?>"><?= e($g['guild']['name']) ?></a></h3>
                            <span class="muted"><?= e($server) ?></span>
                        </div>
                        <?php if ($g['char'] === null): ?><span class="muted">&#128274; <?= e(t('ggoal.wait', ['n' => $g['wait']])) ?></span><?php endif; ?>
                    </header>
                    <?= \Sam\Core\View::partial('guild_goals', ['goals' => $g['goals'], 'char' => $g['char']]) ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($treasuryOn): $ts = $treasurySettings; $me = (int) \Sam\Auth\Auth::user()['id']; ?>
        <section id="treasury" class="treasury">
            <h2 class="treasury__title">&#128176; <?= e(t('treasury.title')) ?></h2>
            <p class="page-sub"><?= e(t('treasury.sub', ['pct' => $ts['threshold'], 'days' => $ts['min_days'], 'n' => $ts['daily_takes']])) ?></p>
            <?php $tClosing = \Sam\Domain\GuildTreasury::closing(); $tClosed = \Sam\Domain\GuildTreasury::closed(); ?>
            <?php if ($tClosing): /* winding down: the closing date, what still works */ ?>
                <div class="alert alert--warn"><span><?= e(t($tClosed ? 'treasury.closed_note' : 'treasury.closing_note', ['date' => ltime_text($ts['closing_at'], 'd.m.Y')])) ?></span></div>
            <?php endif; ?>
            <?php if (!$treasury): ?>
                <div class="empty card"><p><?= e(t('treasury.no_guild')) ?></p></div>
            <?php endif; ?>
            <?php foreach ($treasury as $g): $server = (string) (Config::get('servers.' . $g['server']) ?? '#' . $g['server']); ?>
                <article class="card treasury__guild">
                    <header class="treasury__head">
                        <div>
                            <h3 class="treasury__name"><a href="/guild/<?= (int) $g['server'] ?>/<?= e((string) $g['guild']['id']) ?>"><?= e($g['guild']['name']) ?></a></h3>
                            <span class="muted"><?= e($server) ?> · <?= e(t('treasury.avg_power', ['n' => number($g['avg'])])) ?></span>
                        </div>
                        <span class="treasury__status">
                            <?php if ($g['taker'] !== null): ?>
                                <span class="badge badge--ok"><?= e(t('treasury.can_take', ['name' => implode(', ', array_map(static fn ($c) => (string) ($c['member']['n'] ?? '') !== '' ? $c['member']['n'] : char_name($c), ($g['takers'] ?? []) ?: [$g['taker']])), 'n' => $g['takes_left']])) ?></span>
                            <?php else: $why = $g['why'] ?? []; ?>
                                <span class="muted">&#128274; <?= e(match (true) {
                                    isset($why['limit']) => t('treasury.why_limit', ['n' => $why['limit']]),
                                    isset($why['days']) => t('treasury.why_days', ['n' => $why['days']]),
                                    default => t('treasury.why_power', ['n' => number((int) ($why['power'] ?? 0))]),
                                }) ?></span>
                            <?php endif; ?>
                        </span>
                    </header>

                    <?php if ($g['lots']): ?>
                        <ul class="treasury__lots">
                            <?php foreach ($g['lots'] as $lot): $own = (int) $lot['donor_user_id'] === $me; ?>
                                <li class="treasury__lot">
                                    <img class="treasury__icon" src="<?= e(ShopRepo::iconUrl((string) $lot['icon'])) ?>" alt="" width="36" height="36" loading="lazy">
                                    <span class="treasury__item">
                                        <strong><?= e($lot['name']) ?></strong> <span class="treasury__qty">&times;<?= e(number((int) $lot['quantity'])) ?></span>
                                        <small class="muted"><?= t_html('treasury.from', ['name' => $lot['donor_name'], 'date' => ltime(strtotime((string) $lot['created_at']), 'd.m.Y H:i')]) ?></small>
                                    </span>
                                    <?php if ($own): ?>
                                        <form method="post" action="/cabinet/guild-treasury/withdraw" class="treasury__form" data-confirm="<?= e(t('treasury.withdraw_confirm')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="lot" value="<?= (int) $lot['id'] ?>">
                                            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('treasury.withdraw')) ?></button>
                                        </form>
                                    <?php elseif ($g['taker'] !== null): $max = $ts['take_max'] > 0 ? min($ts['take_max'], (int) $lot['quantity']) : (int) $lot['quantity']; ?>
                                        <?php if (!$tClosed): ?>
                                        <form method="post" action="/cabinet/guild-treasury/take" class="treasury__form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="lot" value="<?= (int) $lot['id'] ?>">
                                            <?php if ($max > 1): ?><input class="input treasury__num" type="number" name="qty" min="1" max="<?= $max ?>" value="1" aria-label="<?= e(t('treasury.qty')) ?>"><?php else: ?><input type="hidden" name="qty" value="1"><?php endif; ?>
                                            <?php $takers = $g['takers'] ?? []; if (count($takers) > 1): /* the items are bound to the character they are taken for */ ?>
                                                <select class="input input--select treasury__for" name="for" aria-label="<?= e(t('treasury.for')) ?>" title="<?= e(t('treasury.for_hint')) ?>">
                                                    <?php foreach ($takers as $tc): ?><option value="<?= e((string) $tc['CharacterId']) ?>"><?= e((string) ($tc['member']['n'] ?? '') !== '' ? $tc['member']['n'] : char_name($tc)) ?></option><?php endforeach; ?>
                                                </select>
                                            <?php elseif ($takers): ?><input type="hidden" name="for" value="<?= e((string) $takers[0]['CharacterId']) ?>"><?php endif; ?>
                                            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('treasury.take')) ?></button>
                                        </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="muted"><?= e(t('treasury.empty')) ?></p>
                    <?php endif; ?>

                    <?php if ($tClosing): ?>
                    <?php elseif ($donatable): ?>
                        <form method="post" action="/cabinet/guild-treasury/donate" class="treasury__donate" data-confirm="<?= e(t('treasury.donate_confirm')) ?>">
                            <?= csrf_field() ?>
                            <?php if (count($g['chars']) > 1): ?>
                                <select class="input input--select" name="character" aria-label="<?= e(t('treasury.as_char')) ?>">
                                    <?php foreach ($g['chars'] as $c): ?><option value="<?= e(CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c)) ?></option><?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="character" value="<?= e(CharacterRepo::ref($g['chars'][0])) ?>">
                            <?php endif; ?>
                            <select class="input input--select treasury__slot" name="slot_id" aria-label="<?= e(t('treasury.item')) ?>" required>
                                <?php foreach ($donatable as $s): ?><option value="<?= (int) $s['slot_id'] ?>"><?= e($s['name'] . ' ×' . number((int) $s['quantity'])) ?></option><?php endforeach; ?>
                            </select>
                            <input class="input treasury__num" type="number" name="qty" min="1" value="1" aria-label="<?= e(t('treasury.qty')) ?>" required>
                            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('treasury.donate')) ?></button>
                        </form>
                    <?php else: ?>
                        <p class="field__hint"><?= e(t($ts['allow_free'] ? 'treasury.nothing_to_give' : 'treasury.nothing_to_give_paid')) ?> <a href="/inventory"><?= e(t('inventory.title')) ?> &rarr;</a></p>
                    <?php endif; ?>

                    <?php if ($g['log']): ?>
                        <details class="treasury__log">
                            <summary><?= e(t('treasury.activity')) ?></summary>
                            <ul>
                                <?php foreach ($g['log'] as $l): ?>
                                    <li><span class="muted"><?= ltime(strtotime((string) $l['created_at']), 'd.m H:i') ?></span>
                                        <?= e(t('treasury.log_' . $l['action'], ['name' => $l['character_name'], 'n' => number((int) $l['quantity']), 'item' => $l['name']])) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <p class="field__hint"><?= e(t('treasury.hint')) ?></p>
        </section>
    <?php endif; ?>
</div>
