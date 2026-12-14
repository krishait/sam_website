<?php
use Sam\Domain\GuildRewards;

// "123 · Назва / Name / Название": searchable by ID or by the name in any language (the save reads the ID), as in the VIP editor.
$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $row, int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "rows[$row][rewards][$k]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('vip.reward_n', ['n' => $k + 1])) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="gbonus-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('gbonus.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('gbonus.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('gbonus.not_ready')) ?></span></div>
    <?php endif; ?>

    <?php $purg = \Sam\Domain\Purgatory::settings(); $nb = \Sam\Domain\Purgatory::nextBattle(); ?>
    <?php if (!\Sam\Domain\Purgatory::isSet()): ?>
        <div class="alert alert--warn" id="purgatory-warn"><span><?= e(t('purg.not_set')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/purgatory" class="card admin-form form" id="purgatory">
        <?= csrf_field() ?>
        <h2 class="admin-box__title"><?= e(t('purg.title')) ?></h2>
        <p class="muted"><?= e(t('purg.hint')) ?></p>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('purg.ref')) ?></span>
                <input class="input" type="date" name="ref" value="<?= e($purg['ref']) ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('purg.time')) ?></span>
                <input class="input" type="time" name="time" value="<?= e($purg['time']) ?>" required></label>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </div>
        <?php if ($nb): ?><p><?= t_html('purg.next', ['t' => ltime($nb, 'd.m.Y H:i')]) ?></p><?php endif; ?>
    </form>

    <form method="post" action="/admin/guild-rewards" class="card admin-form form">
        <?= csrf_field() ?>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('gbonus.period')) ?></span>
                <select class="input input--select" name="period">
                    <?php foreach (['weekly', 'daily'] as $p): ?><option value="<?= $p ?>" <?= $settings['period'] === $p ? 'selected' : '' ?>><?= e(t('gbonus.period_' . $p)) ?></option><?php endforeach; ?>
                </select></label>
            <label class="field"><span class="field__label"><?= e(t('gbonus.min_days')) ?></span>
                <input class="input" type="number" min="0" max="365" name="min_days" value="<?= (int) $settings['min_days'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('gbonus.min_level')) ?></span>
                <input class="input" type="number" min="0" max="1000" name="min_level" value="<?= (int) $settings['min_level'] ?>"></label>
        </div>

        <div class="bp-edit gbonus-edit" role="table">
            <div class="bp-edit__row gbonus-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('gbonus.on')) ?></span><span><?= e(t('gbonus.row')) ?></span>
                <?php for ($k = 0; $k < GuildRewards::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php foreach (GuildRewards::rowKeys() as $key): $row = $settings['rows'][$key]; ?>
                <div class="bp-edit__row gbonus-edit__row" role="row">
                    <input type="checkbox" name="rows[<?= e($key) ?>][on]" value="1" <?= $row['on'] ? 'checked' : '' ?> aria-label="<?= e(t('gbonus.on')) ?>">
                    <span class="gbonus-edit__name"><?= e(GuildRewards::rowName($key)) ?></span>
                    <?php for ($k = 0; $k < GuildRewards::MAX_REWARDS; $k++): ?><?= $rewardFields($key, $k, $row['rewards'][$k] ?? null) ?><?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <datalist id="gbonus-items">
            <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?>
        </datalist>
        <p class="field__hint"><?= e(t('gbonus.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="fund" class="page-title page-title--sub"><?= e(t('gfund.title')) ?></h2>
    <form method="post" action="/admin/guild-fund" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('gfund.admin_hint')) ?></p>
        <div class="form--inline">
            <label class="check"><input type="checkbox" name="on" value="1" <?= $fund['on'] ? 'checked' : '' ?>> <span><?= e(t('gfund.on')) ?></span></label>
            <label class="field"><span class="field__label"><?= e(t('gfund.currency')) ?></span>
                <select class="input input--select" name="currency">
                    <option value="coins" <?= $fund['currency'] === 'coins' ? 'selected' : '' ?>>G-Coins</option>
                    <option value="bcoins" <?= $fund['currency'] === 'bcoins' ? 'selected' : '' ?>><?= e(t('gfund.cur_bcoins')) ?></option>
                </select></label>
        </div>
        <label class="check"><input type="checkbox" name="first_only" value="1" <?= $fund['first_only'] ? 'checked' : '' ?>> <span><?= e(t('gfund.first_only')) ?></span></label>
        <p class="field__hint"><?= e(t('gfund.first_only_hint')) ?></p>
        <label class="check"><input type="checkbox" name="territory_once" value="1" <?= $fund['territory_once'] ? 'checked' : '' ?>> <span><?= e(t('gfund.territory_once')) ?></span></label>
        <p class="field__hint"><?= e(t('gfund.territory_once_hint')) ?></p>
        <div class="table-wrap">
            <table class="table table--compact gfund-table">
                <thead><tr><th><?= e(t('gbonus.row')) ?></th><th><?= e(t('gfund.amount')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($fund['amounts'] as $tk => $amount): ?>
                    <tr><td><?= e(\Sam\Domain\Guilds::territoryName((int) $tk)) ?></td>
                        <td><input class="input" type="number" min="0" max="<?= \Sam\Domain\GuildFund::MAX_AMOUNT ?>" name="amounts[<?= e((string) $tk) ?>]" value="<?= $amount ?: '' ?>" placeholder="0" aria-label="<?= e(t('gfund.amount')) ?>"></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="field__hint"><?= e(t('gfund.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="fund-gc" class="page-title page-title--sub"><?= e(t('gfgc.title')) ?></h2>
    <?php if (!$fundGcReady): ?>
        <div class="alert alert--warn"><span><?= e(t('gfgc.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/guild-fund-gc" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('gfgc.admin_hint')) ?></p>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $fundGc['on'] ? 'checked' : '' ?>> <span><?= e(t('gfgc.on')) ?></span></label>
        <div class="form--inline">
            <?php foreach (['min_days' => [0, 365], 'active_days' => [1, 90], 'min_amount' => [1, \Sam\Domain\GuildFundGc::MAX_AMOUNT], 'max_amount' => [1, \Sam\Domain\GuildFundGc::MAX_AMOUNT]] as $k => [$lo, $hi]): ?>
                <label class="field"><span class="field__label"><?= e(t('gfgc.' . $k)) ?></span>
                    <input class="input" type="number" name="<?= $k ?>" min="<?= $lo ?>" max="<?= $hi ?>" value="<?= (int) $fundGc[$k] ?>" required></label>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('gfgc.admin_period', ['period' => t('gbonus.period_' . \Sam\Domain\GuildFundGc::period())])) ?></p>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('gfgc.twin_mode')) ?></span>
                <select class="input input--select" name="twin_mode">
                    <?php foreach (\Sam\Domain\GuildFundGc::TWIN_MODES as $tm): ?>
                        <option value="<?= $tm ?>" <?= $fundGc['twin_mode'] === $tm ? 'selected' : '' ?>><?= e(t('gfgc.twin_' . $tm)) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php foreach (['twin_days' => [1, 180], 'twin_ip_max' => [2, 100], 'twin_group_max' => [0, 1000]] as $k => [$lo, $hi]): ?>
                <label class="field"><span class="field__label"><?= e(t('gfgc.' . $k)) ?></span>
                    <input class="input" type="number" name="<?= $k ?>" min="<?= $lo ?>" max="<?= $hi ?>" value="<?= (int) $fundGc[$k] ?>" required></label>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('gfgc.twin_hint')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
    <?php if ($fundGcLinked || $fundGcNotTwins): ?>
        <details class="user-fold" id="fund-gc-linked" open>
            <summary class="btn btn--ghost btn--sm"><?= e(t('gfgc.linked', ['n' => array_sum(array_map(static fn ($g) => count($g['groups']), $fundGcLinked))])) ?></summary>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('gfgc.guild')) ?></th><th><?= e(t('gfgc.linked_accounts')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($fundGcLinked as $lg): foreach ($lg['groups'] as $grp): ?>
                    <tr><td><a href="/guild/<?= $lg['server'] ?>/<?= e($lg['league']) ?>"><?= e($lg['name']) ?></a></td>
                        <td><?php foreach ($grp as $acc): ?>
                            <div class="gfgc-acc"><a href="/admin/users/<?= $acc['id'] ?>"><?= e($acc['username']) ?></a> <span class="muted">#<?= $acc['id'] ?></span>
                                <details class="gfgc-nt"><summary class="btn btn--ghost btn--sm"><?= e(t('gfgc.nt_btn')) ?></summary>
                                    <form method="post" action="/admin/guild-fund-gc/not-twin" class="form--inline">
                                        <?= csrf_field() ?><input type="hidden" name="user" value="<?= $acc['id'] ?>">
                                        <input class="input" name="reason" required maxlength="300" placeholder="<?= e(t('gfgc.nt_reason')) ?>">
                                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('gfgc.nt_save')) ?></button>
                                    </form></details></div>
                        <?php endforeach; ?></td></tr>
                <?php endforeach; endforeach; ?>
                </tbody>
            </table></div>
            <p class="field__hint"><?= e(t('gfgc.nt_hint')) ?></p>
            <?php if ($fundGcNotTwins): ?>
                <h3 class="page-title page-title--sub"><?= e(t('gfgc.nt_list', ['n' => count($fundGcNotTwins)])) ?></h3>
                <div class="card table-card"><table class="table table--compact">
                    <tbody>
                    <?php foreach ($fundGcNotTwins as $uid => $nt): ?>
                        <tr><td><a href="/admin/users/<?= (int) $uid ?>">#<?= (int) $uid ?></a></td><td><?= e($nt['reason']) ?></td>
                            <td class="muted"><?= e($nt['by']) ?> · <?= ltime($nt['at'], 'd.m.Y H:i') ?></td>
                            <td><form method="post" action="/admin/guild-fund-gc/not-twin"><?= csrf_field() ?><input type="hidden" name="user" value="<?= (int) $uid ?>"><input type="hidden" name="remove" value="1">
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('gfgc.nt_undo')) ?></button></form></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </details>
    <?php endif; ?>
    <?php if ($fundGcPayouts): ?>
        <details class="user-fold" open>
            <summary class="btn btn--ghost btn--sm"><?= e(t('gfgc.payouts', ['n' => count($fundGcPayouts)])) ?></summary>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('gfgc.when')) ?></th><th><?= e(t('gfgc.guild')) ?></th><th><?= e(t('gfgc.pool')) ?></th><th><?= e(t('gfgc.active')) ?></th><th><?= e(t('gfgc.share')) ?></th><th><?= e(t('gfgc.carried')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($fundGcPayouts as $p): $pg = \Sam\Domain\Guilds::find((int) $p['server_id'], (string) $p['league_id']); ?>
                    <tr><td><?= ltime((string) $p['created_at'], 'd.m.Y H:i') ?></td>
                        <td><a href="/guild/<?= (int) $p['server_id'] ?>/<?= e((string) $p['league_id']) ?>"><?= e((string) ($pg['name'] ?? $p['league_id'])) ?></a></td>
                        <td><?= number((int) $p['pool']) ?></td><td><?= number((int) $p['members']) ?></td><td><?= number((int) $p['share']) ?></td><td><?= number((int) $p['carried']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    <?php endif; ?>
    <?php if ($fundGcDonations): ?>
        <details class="user-fold">
            <summary class="btn btn--ghost btn--sm"><?= e(t('gfgc.donations', ['n' => count($fundGcDonations)])) ?></summary>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('gfgc.when')) ?></th><th><?= e(t('gfgc.guild')) ?></th><th><?= e(t('gfgc.who')) ?></th><th>GC</th><th><?= e(t('gfgc.state')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($fundGcDonations as $d): $dg = \Sam\Domain\Guilds::find((int) $d['server_id'], (string) $d['league_id']); ?>
                    <tr><td><?= ltime((string) $d['created_at'], 'd.m.Y H:i') ?></td>
                        <td><?= e((string) ($dg['name'] ?? $d['league_id'])) ?></td>
                        <td><a href="/admin/users/<?= (int) $d['user_id'] ?>"><?= e((string) ($d['username'] ?? '#' . $d['user_id'])) ?></a> · <?= e((string) $d['character_name']) ?></td>
                        <td><?= number((int) $d['amount']) ?></td><td><?= e(t('gfgc.st_' . \Sam\Domain\GuildFundGc::stateOf($d))) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </details>
    <?php endif; ?>

    <h2 id="goals" class="page-title page-title--sub"><?= e(t('ggoal.title')) ?></h2>
    <?php if (!$goalsReady): ?>
        <div class="alert alert--warn"><span><?= e(t('ggoal.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/guild-goals" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $goals['on'] ? 'checked' : '' ?>> <span><?= e(t('ggoal.on')) ?></span></label>
        <label class="field"><span class="field__label"><?= e(t('gbonus.min_days')) ?></span>
            <input class="input" type="number" min="0" max="365" name="min_days" value="<?= (int) $goals['min_days'] ?>"></label>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row ggoal-edit__row bp-edit__row--head" role="row">
                <span><?= e(t('gbonus.on')) ?></span><span><?= e(t('quest.type')) ?></span><span><?= e(t('quest.target')) ?></span>
                <?php for ($k = 0; $k < \Sam\Domain\GuildGoals::MAX_REWARDS; $k++): ?><span><?= e(t('vip.reward_n', ['n' => $k + 1])) ?></span><?php endfor; ?>
            </div>
            <?php foreach ([...$goals['goals'], ...array_fill(0, 2, null)] as $i => $goal): ?>
                <div class="bp-edit__row ggoal-edit__row" role="row">
                    <input type="hidden" name="goals[<?= $i ?>][id]" value="<?= e((string) ($goal['id'] ?? '')) ?>">
                    <input type="checkbox" name="goals[<?= $i ?>][on]" value="1" <?= !empty($goal['on']) ? 'checked' : '' ?> aria-label="<?= e(t('gbonus.on')) ?>">
                    <select class="input input--select" name="goals[<?= $i ?>][type]" aria-label="<?= e(t('quest.type')) ?>">
                        <option value="none">—</option>
                        <?php foreach (\Sam\Domain\GuildGoals::TYPES as $type): ?><option value="<?= $type ?>" <?= ($goal['type'] ?? '') === $type ? 'selected' : '' ?>><?= e(t('ggoal.type_' . $type)) ?></option><?php endforeach; ?>
                    </select>
                    <input class="input" type="number" min="1" name="goals[<?= $i ?>][target]" value="<?= e((string) ($goal['target'] ?? 1)) ?>" aria-label="<?= e(t('quest.target')) ?>">
                    <?php for ($k = 0; $k < \Sam\Domain\GuildGoals::MAX_REWARDS; $k++): ?><?= str_replace(['rows[goal' . $i . '][rewards]', 'list="gbonus-items"'], ['goals[' . $i . '][rewards]', 'list="gbonus-items"'], $rewardFields('goal' . $i, $k, $goal['rewards'][$k] ?? null)) ?><?php endfor; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('ggoal.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 id="treasury" class="page-title page-title--sub"><?= e(t('treasury.title')) ?></h2>
    <?php if (!$treasuryReady): ?>
        <div class="alert alert--warn"><span><?= e(t('treasury.not_ready')) ?></span></div>
    <?php endif; ?>
    <form method="post" action="/admin/guild-treasury" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $treasury['on'] ? 'checked' : '' ?>> <?= e(t('treasury.on')) ?></label>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('treasury.threshold')) ?></span>
                <input class="input" type="number" min="1" max="1000" name="threshold" value="<?= (int) $treasury['threshold'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('treasury.min_days')) ?></span>
                <input class="input" type="number" min="0" max="365" name="min_days" value="<?= (int) $treasury['min_days'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('treasury.daily_takes')) ?></span>
                <input class="input" type="number" min="0" max="100" name="daily_takes" value="<?= (int) $treasury['daily_takes'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('treasury.take_max')) ?></span>
                <input class="input" type="number" min="0" name="take_max" value="<?= (int) $treasury['take_max'] ?>"></label>
        </div>
        <label class="check"><input type="checkbox" name="allow_free" value="1" <?= $treasury['allow_free'] ? 'checked' : '' ?>> <?= e(t('treasury.allow_free')) ?></label>
        <p class="field__hint"><?= e(t('treasury.admin_rules')) ?></p>
        <fieldset class="field">
            <legend class="field__label"><?= e(t('treasury.wind_title')) ?></legend>
            <label class="check"><input type="checkbox" name="closing" value="1" <?= $treasury['closing_at'] > 0 ? 'checked' : '' ?>> <?= e(t('treasury.closing')) ?></label>
            <label class="field"><span class="field__label"><?= e(t('treasury.closing_date')) ?></span>
                <input class="input" type="date" name="closing_date" value="<?= $treasury['closing_at'] > 0 ? e((new DateTimeImmutable('@' . $treasury['closing_at']))->setTimezone(app_tz())->format('Y-m-d')) : '' ?>"></label>
            <span class="field__hint"><?= e(t('treasury.closing_hint')) ?></span>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
    <?php $left = \Sam\Domain\GuildTreasury::leftovers(); ?>
    <?php if ($treasuryReady && ($left['lots'] > 0 || $treasury['closing_at'] > 0)): ?>
        <form method="post" action="/admin/guild-treasury/return-all" class="card admin-form form" data-confirm="<?= e(t('treasury.return_all_confirm', ['lots' => $left['lots'], 'n' => number($left['items'])])) ?>">
            <?= csrf_field() ?>
            <p><?= e(t('treasury.leftovers', ['lots' => $left['lots'], 'n' => number($left['items'])])) ?></p>
            <p class="field__hint"><?= e(t('treasury.return_all_hint')) ?></p>
            <button type="submit" class="btn btn--ghost" <?= $left['lots'] > 0 ? '' : 'disabled' ?>>&#8617; <?= e(t('treasury.return_all')) ?></button>
        </form>
    <?php endif; ?>

    <?php if ($treasuryReady): ?>
    <section class="card admin-box" id="treasury-loophole">
        <h3 class="admin-box__title">&#128269; <?= e(t('treasury.loop_title')) ?></h3>
        <p class="muted"><?= e(t('treasury.loop_hint')) ?></p>
        <?php if ($loophole === null): ?>
            <a class="btn btn--ghost btn--sm" href="/admin/guild-rewards?loophole=1#treasury-loophole"><?= e(t('treasury.loop_show')) ?></a>
        <?php elseif ($loophole === []): ?>
            <p class="alert alert--success"><span><?= e(t('treasury.loop_none')) ?></span></p>
        <?php else: ?>
            <p><?= e(t('treasury.loop_found', ['n' => count($loophole)])) ?></p>
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('admin.users')) ?></th><th><?= e(t('treasury.loop_take')) ?></th><th><?= e(t('treasury.loop_sent_to')) ?></th><th class="num"><?= e(t('treasury.loop_suspect')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($loophole as $u): foreach ($u['takes'] as $i => $tk): ?>
                        <tr>
                            <?php if ($i === 0): ?><td rowspan="<?= count($u['takes']) ?>"><a href="/admin/users/<?= (int) $u['user_id'] ?>"><?= e($u['username']) ?></a><br><small class="muted"><?= e(t('treasury.loop_total', ['n' => number($u['suspect']), 'of' => number($u['taken'])])) ?></small></td><?php endif; ?>
                            <td><?= ltime(strtotime((string) $tk['created_at']), 'd.m.Y H:i') ?> · <?= e($tk['item']) ?> ×<?= (int) $tk['quantity'] ?><br>
                                <small class="muted"><?= e(t('treasury.loop_for', ['name' => $tk['character_name'] !== '' ? $tk['character_name'] : '#' . $tk['character_id']])) ?> · S<?= (int) $tk['server_id'] ?> · <?= e(t('treasury.loop_guild')) ?> <?= e($tk['league_id']) ?></small></td>
                            <td><?php foreach ($tk['sends'] as $s): ?><?= e(($s['name'] ?? '') !== '' ? (string) $s['name'] : '#' . $s['character_id']) ?><?= $s['cluster'] ? ' · S' . (int) $s['cluster'] : '' ?> — ×<?= (int) $s['qty'] ?> <small class="muted">(<?= ltime(strtotime((string) $s['first_at']), 'd.m.Y') ?>)</small><br><?php endforeach; ?></td>
                            <td class="num"><?= number(min((int) $tk['quantity'], (int) $tk['sent'])) ?></td>
                        </tr>
                    <?php endforeach; endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
