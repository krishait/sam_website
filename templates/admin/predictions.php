<?php
use Sam\Domain\Predictions;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$days = [1 => t('pred.d1'), 2 => t('pred.d2'), 3 => t('pred.d3'), 4 => t('pred.d4'), 5 => t('pred.d5'), 6 => t('pred.d6'), 7 => t('pred.d7')];
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('pred.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('pred.admin_hint')) ?> <a href="/predictions"><?= e(t('pred.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('pred.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/predictions" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('pred.on')) ?></span></label>
        <div class="form--inline">
            <fieldset class="field"><legend class="field__label"><?= e(t('contest.servers')) ?></legend>
                <?php foreach ($servers as $n => $sname): ?><label class="check"><input type="checkbox" name="servers[]" value="<?= (int) $n ?>" <?= in_array((int) $n, $settings['servers'], true) ? 'checked' : '' ?>> <span><?= e($sname) ?></span></label><?php endforeach; ?>
            </fieldset>
            <label class="field"><span class="field__label"><?= e(t('pred.close')) ?></span>
                <select class="input input--select" name="close_day"><?php foreach ($days as $d => $label): ?><option value="<?= $d ?>" <?= $settings['close_day'] === $d ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.close_hour')) ?></span><input class="input" type="number" min="0" max="23" name="close_hour" value="<?= (int) $settings['close_hour'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.resolve_after')) ?></span><input class="input" type="number" min="1" max="72" name="resolve_after" value="<?= (int) $settings['resolve_after'] ?>"></label>
        </div>
        <?php if (!$stakesReady): ?><div class="alert alert--warn"><span><?= e(t('pred.stakes_not_ready')) ?></span></div><?php endif; ?>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('pred.mode')) ?></span>
                <select class="input input--select" name="mode">
                    <option value="stakes" <?= $settings['mode'] === 'stakes' ? 'selected' : '' ?>><?= e(t('pred.mode_stakes')) ?></option>
                    <option value="free" <?= $settings['mode'] === 'free' ? 'selected' : '' ?>><?= e(t('pred.mode_free')) ?></option>
                </select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.stake_min')) ?></span><input class="input" type="number" min="1" name="stake_min" value="<?= (int) $settings['stake_min'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.stake_max')) ?></span><input class="input" type="number" min="1" name="stake_max" value="<?= (int) $settings['stake_max'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.multiplier')) ?></span><input class="input" type="number" min="1" max="10" step="0.1" name="multiplier" value="<?= e((string) $settings['multiplier']) ?>"></label>
        </div>
        <p class="field__hint"><?= e(t('pred.mode_hint')) ?></p>
        <?php if (!\Sam\Domain\Predictions::oddsReady()): ?><div class="alert alert--warn"><span><?= e(t('pred.odds_not_ready')) ?></span></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="odds" value="1" <?= !empty($settings['odds']) ? 'checked' : '' ?>> <span><?= e(t('pred.odds_on')) ?></span></label>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('pred.odds_min')) ?></span><input class="input" type="number" min="1" max="100" step="0.05" name="odds_min" value="<?= e((string) $settings['odds_min']) ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.odds_max')) ?></span><input class="input" type="number" min="1" max="100" step="0.05" name="odds_max" value="<?= e((string) $settings['odds_max']) ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.odds_margin')) ?></span><input class="input" type="number" min="0" max="50" step="1" name="odds_margin" value="<?= (int) $settings['odds_margin'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.holder_weight')) ?></span><input class="input" type="number" min="1" max="10" step="0.1" name="holder_weight" value="<?= e((string) $settings['holder_weight']) ?>"></label>
        </div>
        <p class="field__hint"><?= e(t('pred.odds_hint')) ?></p>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row ref-edit__row" role="row">
                <strong><?= e(t('pred.reward')) ?></strong>
                <?php for ($k = 0; $k < Predictions::MAX_REWARDS; $k++): $r = $settings['rewards'][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="rewards[<?= $k ?>][type]"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="rewards[<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="rewards[<?= $k ?>][item]" value="<?= e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="pred-items" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <datalist id="pred-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= t_html('pred.admin_rules', ['close' => ltime($round['close'], 'd.m H:i'), 'resolve' => ltime($round['resolve'], 'd.m H:i')]) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
    <?php if ($stakesReady): $fmtX = static fn ($x) => $x === null || (float) $x <= 0 ? '×' . rtrim(rtrim(number_format((float) $settings['multiplier'], 2, '.', ''), '0'), '.') : '×' . rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.'); ?>
        <h2 class="page-title page-title--sub" id="stakes"><?= e(t('pred.open_stakes', ['week' => $round['week']])) ?></h2>
        <form method="get" action="/admin/predictions#stakes" class="card form form--inline">
            <?php if ($filter['sort'] !== ''): ?><input type="hidden" name="sort" value="<?= e($filter['sort']) ?>"><input type="hidden" name="dir" value="<?= e($filter['dir']) ?>"><?php endif; ?>
            <label class="field"><span class="field__label"><?= e(t('contest.servers')) ?></span>
                <select class="input input--select" name="server"><option value=""><?= e(t('pred.all')) ?></option>
                    <?php foreach ($servers as $sid => $sname): ?><option value="<?= (int) $sid ?>" <?= $filter['server'] === (int) $sid ? 'selected' : '' ?>><?= e($sname) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.territory')) ?></span>
                <select class="input input--select" name="terr"><option value=""><?= e(t('pred.all')) ?></option>
                    <?php foreach (\Sam\Domain\Guilds::TERRITORIES as $tk => $tn): ?><option value="<?= (int) $tk ?>" <?= $filter['terr'] === (int) $tk ? 'selected' : '' ?>><?= e(\Sam\Domain\Guilds::territoryName((int) $tk)) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('pred.guild_id')) ?></span><input class="input" name="guild" value="<?= e($filter['guild']) ?>" maxlength="20" inputmode="numeric"></label>
            <label class="field"><span class="field__label"><?= e(t('pred.player')) ?></span><input class="input" name="player" value="<?= e($filter['player']) ?>" maxlength="40"></label>
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('shop.search_btn')) ?></button>
        </form>
        <?php if (!$openStakes): ?>
            <p class="muted"><?= e(t('pred.no_open_stakes')) ?></p>
        <?php else: ?>
            <div class="card table-card"><table class="table table--compact">
                <?php // Sort links keep the filters; a second click on the same column reverses it. Default: time, newest first.
                $sortTh = static function (string $key, string $label, string $cls = '') use ($filter): string {
                    $cur = $filter['sort'] !== '' ? $filter['sort'] : 'time';
                    $curDir = $filter['sort'] !== '' ? $filter['dir'] : 'desc';
                    $dir = $cur === $key && $curDir === 'asc' ? 'desc' : ($cur === $key ? 'asc' : ($key === 'time' || $key === 'stake' || $key === 'x' ? 'desc' : 'asc'));
                    $q = http_build_query(array_filter(['server' => $filter['server'] ?: null, 'terr' => $filter['terr'] ?: null, 'guild' => $filter['guild'], 'player' => $filter['player'], 'sort' => $key, 'dir' => $dir], static fn ($v) => $v !== null && $v !== ''));
                    $arrow = $cur === $key ? ($curDir === 'asc' ? ' ▲' : ' ▼') : '';
                    return '<th' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ' aria-sort="' . ($cur === $key ? ($curDir === 'asc' ? 'ascending' : 'descending') : 'none') . '"><a href="/admin/predictions?' . e($q) . '#stakes">' . e($label) . $arrow . '</a></th>';
                }; ?>
                <thead><tr><?= $sortTh('player', t('pred.player')) ?><?= $sortTh('server', t('contest.servers')) ?><?= $sortTh('terr', t('pred.territory')) ?><?= $sortTh('guild', t('pred.guild')) ?><?= $sortTh('stake', 'BC', 'num') ?><?= $sortTh('x', '×', 'num') ?><?= $sortTh('time', t('pred.time')) ?><th></th></tr></thead>
                <tbody>
                <?php foreach ($openStakes as $p): $gname = \Sam\Domain\Guilds::find((int) $p['server_id'], (string) $p['league_id']); ?>
                    <tr>
                        <td><a href="/admin/users/<?= (int) $p['user_id'] ?>"><?= e($p['username']) ?></a></td>
                        <td><?= e(\Sam\Domain\Contests::serverName((int) $p['server_id'])) ?></td>
                        <td><?= e(\Sam\Domain\Guilds::territoryName((int) $p['terr_key'])) ?></td>
                        <td><?= e($gname !== null ? \Sam\Domain\Guilds::label($gname) : '#' . $p['league_id']) ?></td>
                        <td class="num"><?= number((int) $p['stake']) ?></td>
                        <td class="num"><?= e($fmtX($p['multiplier'])) ?></td>
                        <td><?= ltime((string) $p['created_at'], 'd.m H:i') ?></td>
                        <td>
                            <form method="post" action="/admin/predictions/cancel" class="inline-form" data-confirm="<?= e(t('pred.cancel_confirm', ['n' => number((int) $p['stake']), 'name' => $p['username']])) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user" value="<?= (int) $p['user_id'] ?>"><input type="hidden" name="server" value="<?= (int) $p['server_id'] ?>">
                                <input type="hidden" name="week" value="<?= e($p['week']) ?>"><input type="hidden" name="territory" value="<?= (int) $p['terr_key'] ?>">
                                <?php foreach ($filter as $fk => $fv): ?><input type="hidden" name="f_<?= e($fk) ?>" value="<?= e((string) $fv) ?>"><?php endforeach; ?>
                                <input class="input" name="reason" maxlength="200" placeholder="<?= e(t('pred.cancel_reason')) ?>" aria-label="<?= e(t('pred.cancel_reason')) ?>">
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('pred.cancel_stake')) ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($stats): ?>
        <h2 class="page-title page-title--sub"><?= e(t('pred.stats')) ?></h2>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('contest.servers')) ?></th><th><?= e(t('pred.week')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th class="num">#</th><th class="num"><?= e(t('pred.staked')) ?></th><th class="num"><?= e(t('pred.paid')) ?></th></tr></thead>
            <tbody><?php foreach ($stats as $s): ?><tr><td><?= e(\Sam\Domain\Contests::serverName((int) $s['server_id'])) ?></td><td><?= e($s['week']) ?></td><td><?= e(t('pred.st_' . $s['status'])) ?></td><td class="num"><?= (int) $s['n'] ?></td><td class="num"><?= number((int) $s['staked']) ?></td><td class="num"><?= number((int) $s['paid']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</div>
