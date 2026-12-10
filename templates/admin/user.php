<?php
use Sam\Repo\BalanceRepo;
use Sam\Repo\CharacterRepo;

$id = (int) $u['id'];
$banned = (int) $u['ban'] === 1 && ($u['ban_until'] === null || strtotime((string) $u['ban_until']) > time());
$chatBanned = (int) $u['chatban'] === 1 && ($u['chatban_until'] === null || strtotime((string) $u['chatban_until']) > time());
$action = static fn (string $op, string $body, string $btn, string $cls = 'btn--ghost', string $confirm = ''): string =>
    '<form method="post" action="/admin/users/' . $id . '" class="form--inline admin-act"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
    . csrf_field() . '<input type="hidden" name="op" value="' . e($op) . '">' . $body
    . '<button type="submit" class="btn btn--sm ' . $cls . '">' . e($btn) . '</button></form>';
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e($u['username']) ?> <small class="muted">#<?= $id ?></small></h1>
            <p class="page-sub">
                <?= e($u['email'] ?: '—') ?> · userId <code><?= e($u['userId']) ?></code> · <?= e(t('admin.role_' . (int) $u['usertype'])) ?>
                · <?= e(t('admin.registered')) ?> <?= ltime(strtotime((string) $u['trn_date']), 'd.m.Y') ?>
            </p>
            <div class="badges">
                <?php if ($banned): ?><span class="badge badge--warn"><?= e(t('admin.banned')) ?> <?= $u['ban_until'] ? e(t('cabinet.until', ['date' => $u['ban_until']])) : e(t('admin.forever')) ?></span><?php endif; ?>
                <?php if ($chatBanned): ?><span class="badge badge--warn"><?= e(t('admin.chat_banned')) ?></span><?php endif; ?>
                <?php if ((int) $u['verified'] === 1): ?><span class="badge badge--ok"><?= e(t('cabinet.verified')) ?></span><?php else: ?><span class="badge"><?= e(t('cabinet.not_verified')) ?></span><?php endif; ?>
                <?php if ((int) $u['premium'] === 1): ?><span class="badge badge--premium"><?= e(t('cabinet.premium')) ?> <?= e((string) $u['premium_until']) ?></span><?php endif; ?>
                <?php if ((int) $u['two_factor_method'] > 0): ?><span class="badge badge--ok">2FA</span><?php endif; ?>
                <?php if ($u['google_id']): ?><span class="badge">Google</span><?php endif; ?>
                <?php if ($u['telegram_id']): ?><span class="badge">Telegram</span><?php endif; ?>
            </div>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/users">&larr; <?= e(t('admin.users')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <?php // Jump bar (stays on top while scrolling): the sections of this long page. ?>
    <nav class="user-jump" aria-label="<?= e(t('ujump.label')) ?>">
        <?php foreach (['balance' => t('cabinet.balances'), 'characters' => t('cabinet.characters'), 'payments' => t('admin.payments'), 'inventory' => t('inventory.title'),
            'bonuses' => t('bhist.title'), 'tx' => t('admin.transactions'), 'actions' => t('admin.recent_actions')] as $anchor => $label): ?>
            <a class="chip" href="#<?= $anchor ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="admin-grid">
        <section class="card admin-box">
            <h2 class="admin-box__title"><?= e(t('admin.moderation')) ?></h2>
            <?php if ($banned): ?>
                <?= $action('unban', '', t('admin.unban'), 'btn--primary') ?>
            <?php else: ?>
                <?= $action('ban', '<input class="input" type="number" name="hours" min="0" value="24" aria-label="h" title="' . e(t('admin.hours_hint')) . '"><input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required maxlength="255">', t('admin.ban'), 'btn--danger', t('admin.sure')) ?>
            <?php endif; ?>
            <?php if ($chatBanned): ?>
                <?= $action('chatunban', '', t('admin.chat_unban')) ?>
            <?php else: ?>
                <?= $action('chatban', '<input class="input" type="number" name="hours" min="0" value="24" aria-label="h"><input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required maxlength="255">', t('admin.chat_ban'), 'btn--danger') ?>
            <?php endif; ?>
            <p class="field__hint"><?= e(t('admin.hours_hint')) ?></p>
            <?php if ($u['message']): ?><p class="muted"><?= e(t('admin.last_reason')) ?>: <?= e($u['message']) ?></p><?php endif; ?>
            <p class="field__hint"><?= e(t('admin.game_ban_hint')) ?></p>
            <h3 class="admin-box__sub"><?= e(t('game.account_bans')) ?></h3>
            <?= $action('gameacc_ban', '<input class="input" type="number" name="hours" min="0" value="24" aria-label="h" title="' . e(t('admin.hours_hint')) . '"><input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required maxlength="100">', t('game.acc_ban'), 'btn--danger', t('admin.sure')) ?>
            <?= $action('gameacc_unban', '', t('game.acc_unban')) ?>
            <?= $action('trade_ban', '<input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" maxlength="100">', t('game.trade_ban'), 'btn--danger', t('admin.sure')) ?>
            <?= $action('trade_unban', '', t('game.trade_unban')) ?>
            <p class="field__hint"><?= e(t('game.account_bans_hint')) ?></p>
            <p><a class="btn btn--ghost btn--sm" href="/admin/users/<?= (int) $u['id'] ?>?game=1#game-bans"><?= e(t('admin.game_ban_check')) ?></a></p>
            <?php if ($gameBans !== null): ?>
                <div id="game-bans">
                    <?php if (!$gameBans): ?>
                        <p class="muted"><?= e(t('admin.game_ban_none')) ?></p>
                    <?php else: ?>
                        <table class="table table--compact">
                            <thead><tr><th><?= e(t('rating.name')) ?></th><th><?= e(t('promo.server')) ?></th><th><?= e(t('admin.game_ban_login')) ?></th><th><?= e(t('admin.game_ban_chat')) ?></th></tr></thead>
                            <tbody>
                            <?php
                            $state = static fn (array $s): string => match ($s['active']) {
                                true => '⛔ ' . (($s['minutes_left'] ?? 0) > 2_000_000 ? t('admin.forever') : t('admin.game_ban_left', ['m' => $s['minutes_left'] ?? '?'])) . ($s['reason'] !== '' ? ' · ' . $s['reason'] : ''),
                                false => '—',
                                null => '? ' . $s['status'],
                            };
                            foreach ($gameBans as $g): ?>
                                <tr><td><?= e($g['name']) ?> <small class="muted"><?= e($g['id']) ?></small></td><td><?= e((string) (\Sam\Core\Config::get('servers.' . $g['server']) ?? $g['server'])) ?></td><td><?= e($state($g['login'])) ?></td><td><?= e($state($g['talk'])) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card admin-box" id="balance">
            <h2 class="admin-box__title"><?= e(t('cabinet.balances')) ?></h2>
            <table class="table table--compact">
                <?php foreach ($d['balances'] as $cur => $b): $old = !\Sam\Domain\Servers::spendable($cur); if ($old && $b['balance'] === 0 && $b['valid']) continue; /* an empty old balance: nothing to show */ ?>
                    <tr<?= $old ? ' class="muted"' : '' ?>><td><?= e(currency_label($cur)) ?><?php if ($old): ?> <small title="<?= e(t('srv.legacy_hint')) ?>">&#9432;</small><?php endif; ?></td><td class="num"><strong><?= e(number($b['balance'])) ?></strong><?= $b['valid'] ? '' : ' <span class="balance__warn">&#9888;</span>' ?></td></tr>
                <?php endforeach; ?>
            </table>
            <?php if ($isAdmin): ?>
                <?php
                $opts = '';
                foreach (['goldcoins', ...\Sam\Domain\Servers::activeColumns()] as $c) { $opts .= '<option value="' . e($c) . '">' . e(currency_label($c)) . '</option>'; }
                ?>
                <?= $action('balance',
                    '<select class="input input--select" name="currency">' . $opts . '</select>'
                    . '<input class="input" type="number" name="amount" placeholder="+100 / -100" required>'
                    . '<select class="input input--select" name="kind"><option value="compensation">' . e(t('admin.kind_comp')) . '</option><option value="donation">' . e(t('admin.kind_donation')) . '</option></select>'
                    . '<input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required maxlength="255">',
                    t('admin.apply'), 'btn--primary', t('admin.sure')) ?>
                <p class="field__hint"><?= e(t('admin.balance_hint')) ?></p>
                <?php foreach ($d['balances'] as $cur => $b): if ($b['valid']) continue; /* a broken check: confirm the value, write it with a fresh check */ ?>
                    <div class="alert alert--warn balance-repair">
                        <span>&#9888; <?= e(t('admin.repair_title', ['cur' => currency_label($cur), 'n' => number($b['balance'])])) ?></span>
                        <?= $action('balance_repair',
                            '<input type="hidden" name="currency" value="' . e($cur) . '">'
                            . '<label class="field"><span class="field__label">' . e(t('admin.repair_value')) . '</span><input class="input" type="number" name="value" min="0" value="' . (int) $b['balance'] . '" required></label>'
                            . '<input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required minlength="5" maxlength="255">',
                            t('admin.repair_btn'), 'btn--primary', t('admin.repair_confirm', ['cur' => currency_label($cur)])) ?>
                        <p class="field__hint"><?= e(t('admin.repair_hint')) ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <?php if ($isAdmin): ?>
            <section class="card admin-box">
                <h2 class="admin-box__title"><?= e(t('admin.account')) ?></h2>
                <?= $action('premium', '<input class="input" type="number" name="days" value="7" min="0" max="3650" title="0 = ' . e(t('admin.remove')) . '">', t('admin.premium_btn')) ?>
                <?= $action('cases', '<select class="input input--select" name="case_type"><option value="daily">' . e(t('cases.daily')) . '</option><option value="weekly">' . e(t('cases.weekly')) . '</option><option value="premium">' . e(t('cases.premium')) . '</option></select><input class="input" type="number" name="delta" value="1" min="-1000" max="1000">', t('admin.cases_btn')) ?>
                <?= $action('role', '<select class="input input--select" name="usertype">' . implode('', array_map(static fn ($r) => '<option value="' . $r . '"' . ((int) $u['usertype'] === $r ? ' selected' : '') . '>' . e(t('admin.role_' . $r)) . '</option>', [1, 4, 2, 3])) . '</select>', t('admin.role_btn'), 'btn--ghost', t('admin.sure')) ?>
                <div class="admin-row">
                    <?php if ((int) $u['verified'] !== 1): ?><?= $action('verify', '', t('admin.verify_btn')) ?><?php endif; ?>
                    <?php if ((int) $u['two_factor_method'] > 0): ?><?= $action('reset2fa', '', t('admin.reset2fa_btn'), 'btn--danger', t('admin.sure')) ?><?php endif; ?>
                </div>
                <p class="field__hint"><?= e(t('admin.premium_hint')) ?></p>
                <?php if (!\Sam\Admin\SiteData::isDeleted($u)): /* Admins only: a new login (Admin\AccountRename) */ ?>
                    <details class="udel">
                        <summary class="btn btn--ghost btn--sm">&#9998; <?= e(t('urename.btn')) ?></summary>
                        <form method="post" action="/admin/users/<?= (int) $u['id'] ?>/rename" class="form udel__form urename__form" data-confirm="<?= e(t('urename.confirm_js')) ?>">
                            <?= csrf_field() ?>
                            <p class="field__hint"><?= e(t('urename.hint')) ?></p>
                            <label class="field"><span class="field__label"><?= e(t('urename.new')) ?></span>
                                <input class="input" name="login" required autocomplete="off" minlength="6" maxlength="20" pattern="[A-Za-z0-9_]{6,20}" value="<?= e((string) $u['username']) ?>"></label>
                            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('urename.submit')) ?></button>
                        </form>
                    </details>
                <?php endif; ?>
                <?php if (\Sam\Admin\SiteData::isDeleted($u)): ?>
                    <p class="badge badge--warn">&#128465; <?= e(t('udel.is_deleted')) ?></p>
                <?php elseif (\Sam\Admin\AccountDeletion::ready() && !in_array((int) $u['usertype'], [2, 4], true) && (int) $u['id'] !== (int) \Sam\Auth\Auth::id()): ?>
                    <?php /* Admins only: anonymises the account (Admin\AccountDeletion); the login / id typed again and a reason. */ ?>
                    <details class="udel">
                        <summary class="btn btn--danger btn--sm">&#128465; <?= e(t('udel.btn')) ?></summary>
                        <form method="post" action="/admin/users/<?= (int) $u['id'] ?>/delete" class="form udel__form" data-confirm="<?= e(t('udel.confirm_js')) ?>">
                            <?= csrf_field() ?>
                            <p class="field__hint"><?= e(t('udel.hint')) ?></p>
                            <label class="field"><span class="field__label"><?= e(t('udel.type_login', ['login' => (string) $u['username'], 'id' => (int) $u['id']])) ?></span>
                                <input class="input" name="confirm" required autocomplete="off" maxlength="100"></label>
                            <label class="field"><span class="field__label"><?= e(t('udel.reason')) ?></span>
                                <input class="input" name="reason" required minlength="3" maxlength="500"></label>
                            <button type="submit" class="btn btn--danger btn--sm"><?= e(t('udel.submit')) ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php
        // Live data from the game (hestia → GameEvents): in-game VIP and recharged topazes per server, last login.
        $gameVip = \Sam\Domain\GameEvents::vipFor((string) $u['userId']);
        $lastChar = null;
        foreach ($d['characters'] as $c) {
            $ts = CharacterRepo::lastLogin($c['LastLoginTime'] ?? null);
            if ($ts && ($lastChar === null || $ts > $lastChar[1])) {
                $lastChar = [$c, $ts];
            }
        }
        ?>
        <section class="card admin-box" id="game-data">
            <h2 class="admin-box__title">&#128225; <?= e(t('hestia.title')) ?></h2>
            <p><?= $lastChar ? e(t('hestia.last_login', ['name' => char_name($lastChar[0]), 'server' => (string) ($lastChar[0]['ServerName'] ?: '#' . $lastChar[0]['ServerClusterId']), 't' => ltime_text($lastChar[1])])) : '<span class="muted">' . e(t('hestia.no_login')) . '</span>' ?></p>
            <?php if (!$gameVip): ?>
                <p class="muted"><?= e(t('hestia.vip_none')) ?></p>
            <?php else: ?>
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('hestia.c_server')) ?></th><th class="num"><?= e(t('hestia.c_vip')) ?></th><th class="num"><?= e(t('hestia.c_cash')) ?></th><th><?= e(t('hestia.c_updated')) ?></th></tr></thead>
                    <?php foreach ($gameVip as $gv): ?>
                        <tr><td><?= e((string) (\Sam\Core\Config::get('servers.' . $gv['cluster_id']) ?? '#' . $gv['cluster_id'])) ?></td><td class="num"><?= (int) $gv['vip_level'] ?></td><td class="num"><?= e(number($gv['total_cash'])) ?></td><td class="muted"><?= e(ltime_text($gv['updated_at'])) ?></td></tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
            <?= \Sam\Core\View::partial('hestia_status') ?>
        </section>

        <section class="card admin-box">
            <h2 class="admin-box__title"><?= e(t('cabinet.cases')) ?></h2>
            <?php if (!$d['cases']): ?><p class="muted">—</p><?php else: ?>
                <table class="table table--compact">
                    <?php foreach ($d['cases'] as $c): ?>
                        <tr><td><?= e($c['case_type']) ?></td><td class="num"><?= (int) $c['available_count'] ?></td><td class="muted"><?= e($c['last_opened_at'] ?? '—') ?></td></tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </section>
    </div>

    <?php
    $tables = [
        'characters' => [t('cabinet.characters'), ['CharacterId', 'HostPlayerName', 'ServerName', 'HostPlayerLevel', 'HostPlayerFightPower', 'LastLoginTime']],
        'payments' => [t('admin.payments'), ['created_at', 'action', 'amount', 'order_id']],
        'logins' => [t('cabinet.security'), ['login_time', 'ip_address', 'user_agent']],
        'bans' => [t('admin.ban_history'), ['created_at', 'action', 'message', 'ban_until', 'chatban_until', 'admin']],
    ];
    foreach ($tables as $key => [$label, $cols]):
    ?>
        <section class="section" id="<?= e($key) ?>">
            <h2 class="section__title"><?= e($label) ?> <small class="muted">(<?= count($d[$key]) ?>)</small></h2>
            <?php if (!$d[$key]): ?><p class="muted">—</p><?php else: ?>
                <?php $fold = count($d[$key]) > 8; /* long tables folded */ ?>
                <?php if ($fold): ?><details class="user-fold"><summary class="btn btn--ghost btn--sm"><?= e(t('ujump.show', ['n' => count($d[$key])])) ?></summary><?php endif; ?>
                <div class="card table-card">
                    <table class="table table--compact">
                        <thead><tr><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><?php if ($key === 'characters' && $isAdmin): ?><th></th><?php endif; ?></tr></thead>
                        <tbody>
                        <?php foreach ($d[$key] as $row): ?>
                            <tr><?php foreach ($cols as $c):
                                $v = $row[$c] ?? '';
                                if ($c === 'LastLoginTime') { $ts = CharacterRepo::lastLogin($v); $v = ltime($ts ?: null, 'd.m.Y H:i'); }
                            ?><td class="<?= in_array($c, ['user_agent', 'server_response', 'message'], true) ? 'table__details' : '' ?>"><?= e($v instanceof \Sam\Core\Html ? $v : (string) $v) ?></td><?php endforeach; ?><?php if ($key === 'characters' && $isAdmin): ?><td><a class="btn btn--ghost btn--sm" href="/admin/mail?character=<?= e(rawurlencode((string) $row['CharacterId'])) ?>&amp;server=<?= (int) $row['ServerClusterId'] ?>">&#9993; <?= e(t('admin.send_link')) ?></a></td><?php endif; ?></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($fold): ?></details><?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

    <?php // Item operations: the full history (both log tables), filtered and paged; the filters stay in the query string.
    $txUrl = static fn (array $extra) => '/admin/users/' . (int) $u['id'] . '?' . http_build_query(array_filter([
        'tx_action' => $txFilter['action'], 'tx_q' => $txFilter['q'], 'tx_char' => $txFilter['character'], 'tx_server' => $txFilter['server'],
        'tx_from' => $txFilter['from'], 'tx_to' => $txFilter['to'],
    ] + $extra, static fn ($v) => $v !== '' && $v !== null && $v !== 1)) . '#tx'; ?>
    <section class="section" id="tx">
        <h2 class="section__title"><?= e(t('admin.transactions')) ?> <small class="muted">(<?= number($txLog['total']) ?>)</small></h2>
        <form method="get" action="/admin/users/<?= (int) $u['id'] ?>#tx" class="card admin-form form--inline tx-filter">
            <select class="input input--select" name="tx_action" aria-label="<?= e(t('admin.tx_action')) ?>">
                <option value=""><?= e(t('admin.tx_all_actions')) ?></option>
                <?php foreach (\Sam\Admin\UserAdmin::TX_ACTIONS as $a): ?><option value="<?= $a ?>" <?= $txFilter['action'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
                <option value="resend" <?= $txFilter['action'] === 'resend' ? 'selected' : '' ?>><?= e(t('resend.title')) ?></option>
                <option value="treasury" <?= $txFilter['action'] === 'treasury' ? 'selected' : '' ?>><?= e(t('treasury.title')) ?></option>
                <option value="contest" <?= $txFilter['action'] === 'contest' ? 'selected' : '' ?>><?= e(t('contest.title')) ?></option>
                <option value="mod_reward" <?= $txFilter['action'] === 'mod_reward' ? 'selected' : '' ?>><?= e(t('modr.title')) ?></option>
            </select>
            <input class="input" type="search" name="tx_q" value="<?= e($txFilter['q']) ?>" placeholder="<?= e(t('admin.tx_item')) ?>">
            <select class="input input--select" name="tx_char" aria-label="<?= e(t('inventory.character')) ?>">
                <option value=""><?= e(t('admin.tx_all_chars')) ?></option>
                <?php foreach ($d['characters'] as $c): ?><option value="<?= e((string) $c['CharacterId']) ?>" <?= $txFilter['character'] === (string) $c['CharacterId'] ? 'selected' : '' ?>><?= e(($c['HostPlayerName'] ?: '#' . $c['CharacterId']) . ' · ' . $c['ServerName']) ?></option><?php endforeach; ?>
            </select>
            <select class="input input--select" name="tx_server" aria-label="<?= e(t('promo.server')) ?>">
                <option value=""><?= e(t('admin.tx_all_servers')) ?></option>
                <?php foreach ($servers as $n => $sname): ?><option value="<?= (int) $n ?>" <?= (string) $txFilter['server'] === (string) $n ? 'selected' : '' ?>><?= e($sname) ?></option><?php endforeach; ?>
            </select>
            <input class="input" type="date" name="tx_from" value="<?= e($txFilter['from']) ?>" aria-label="<?= e(t('admin.tx_from')) ?>" title="<?= e(t('admin.tx_from')) ?>">
            <input class="input" type="date" name="tx_to" value="<?= e($txFilter['to']) ?>" aria-label="<?= e(t('admin.tx_to')) ?>" title="<?= e(t('admin.tx_to')) ?>">
            <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
            <a class="btn btn--ghost btn--sm" href="/admin/users/<?= (int) $u['id'] ?>#tx"><?= e(t('admin.tx_reset')) ?></a>
        </form>
        <?php if (!$txLog['rows']): ?><p class="muted">—</p><?php else: ?>
            <div class="card table-card">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('admin.tx_action')) ?></th><th><?= e(t('admin.tx_item_col')) ?></th><th class="num"><?= e(t('admin.tx_qty')) ?></th><th><?= e(t('admin.tx_price')) ?></th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><?php if ($txActions !== null): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($txLog['rows'] as $r): ?>
                        <tr class="<?= $r['archived'] ? 'muted' : '' ?>">
                            <td class="nowrap"><?= e((string) $r['transaction_date']) ?></td>
                            <td><?php if ($r['action_type'] === 'resend'): ?><span class="tag tag--magic"><?= e(t('resend.title')) ?></span><br><small class="muted"><?= e(t('resend.src_' . $r['source'])) ?></small><?php elseif ($r['action_type'] === 'treasury'): ?><span class="tag tag--magic"><?= e(t('treasury.title')) ?></span><br><small class="muted"><?= e(t('treasury.act_' . $r['source'])) ?></small><?php elseif ($r['action_type'] === 'contest'): ?><span class="tag tag--magic"><?= e(t('contest.title')) ?></span><br><small class="muted"><?= e(t('contest.cat_' . $r['source'])) ?></small><?php elseif (in_array($r['action_type'], ['admin_penalty', 'admin_recovery'], true) && str_starts_with((string) $r['server_response'], 'inventory ')): ?><span class="tag tag--magic"><?= e(t('admin.inv_tx')) ?></span><br><small class="muted"><?= e(t($r['action_type'] === 'admin_penalty' ? 'admin.inv_tx_less' : 'admin.inv_tx_more')) ?></small><?php elseif ($r['action_type'] === 'mod_reward'): ?><span class="tag tag--magic"><?= e(t('modr.title')) ?></span><br><small class="muted"><?= e(t('modr.role_' . $r['source'])) ?></small><?php else: ?><?= e((string) $r['action_type']) ?><?php endif; ?></td>
                            <td><span class="tx-item"><?php if ($r['item_icon'] !== ''): ?><img src="<?= e($r['item_icon']) ?>" alt="" width="26" height="26" loading="lazy"><?php endif; ?><span><?= e($r['item_name']) ?> <small class="muted"><?= implode(' / ', array_filter([(int) $r['item_id'] > 0 ? '#' . (int) $r['item_id'] : '', !in_array((string) $r['item_ingame_id'], ['', '0'], true) ? e((string) $r['item_ingame_id']) : ''])) ?></small></span></span></td>
                            <td class="num"><?= (int) $r['quantity'] !== 0 || $r['action_type'] !== 'resend' ? e(number((int) $r['quantity'])) : '—' ?></td>
                            <td class="nowrap"><?= $r['price_paid'] !== null && (int) $r['price_paid'] !== 0 ? e(number((int) $r['price_paid']) . ' ' . $r['currency_used']) : e((string) ($r['currency_used'] ?? '')) ?></td>
                            <td><?= e((string) ($r['character_id'] ?? '')) ?></td>
                            <td class="table__details"><?= e((string) ($r['server_response'] ?? '')) ?></td>
                            <?php if ($txActions !== null): ?><td class="tx-actions"><?= $r['action_type'] === 'send_to_char' && (int) $r['id'] > 0
                                ? \Sam\Core\View::partial('delivery_actions', ['r' => $r, 'uid' => (int) $u['id'], 'state' => $txActions[($r['archived'] ? 'tlh:' : 'tl:') . $r['id']] ?? null, 'filter' => $txFilter, 'page' => $txLog['page']]) : '' ?></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= pager($txLog['page'], $txLog['pages'], static fn (int $p) => $txUrl(['tx_page' => $p])) ?>
        <?php endif; ?>
    </section>

    <?php if ($isAdmin && \Sam\Domain\Mentorship::ready()): $mb = \Sam\Domain\Mentorship::banOf((int) $u['id']); ?>
        <section class="section" id="mentor-ban">
            <h2 class="section__title"><?= e(t('mentor.ban_title')) ?></h2>
            <?php if ($mb !== null): ?>
                <div class="alert alert--warn"><span><?= e(t('mentor.ban_now', ['roles' => implode(', ', array_filter([$mb['mentor'] ? t('mentor.side_mentor') : '', $mb['student'] ? t('mentor.side_student') : ''])), 'until' => \Sam\Domain\Mentorship::untilText($mb['until']), 'reason' => $mb['reason'], 'admin' => $mb['admin']])) ?></span>
                    <form method="post" action="/admin/mentor/action" class="inline-form" data-confirm="<?= e(t('mentor.unban_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="unban"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="back" value="/admin/users/<?= (int) $u['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('mentor.unban')) ?></button></form></div>
            <?php else: ?>
                <details><summary class="btn btn--ghost btn--sm"><?= e(t('mentor.ban')) ?></summary><?= \Sam\Core\View::partial('mentor_ban_form', ['userId' => (int) $u['id'], 'back' => '/admin/users/' . (int) $u['id']]) ?></details>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="section" id="inventory">
        <h2 class="section__title"><?= e(t('inventory.title')) ?> <small class="muted">(<?= count($d['inventory']) ?>)</small></h2>
        <?php if (!$d['inventory']): ?><p class="muted">—</p><?php else: ?>
            <div class="card table-card">
                <table class="table table--compact">
                    <thead><tr><?php if ($isAdmin): ?><th><input type="checkbox" data-check-all="inv" aria-label="<?= e(t('admin.inv_pick_all')) ?>"></th><?php endif; ?><th><?= e(t('admin.tx_item_col')) ?></th><th class="num"><?= e(t('admin.tx_qty')) ?></th><th><?= e(t('admin.inv_currency')) ?></th><th class="num"><?= e(t('admin.inv_price')) ?></th><?php if ($isAdmin): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($d['inventory'] as $r): $v = \Sam\Admin\UserAdmin::itemView((int) $r['id'], (string) $r['itemid']); $slot = (int) $r['slot_id']; $qty = (int) $r['quantity']; ?>
                        <tr>
                            <?php if ($isAdmin): ?><td><input type="checkbox" name="pick[<?= $slot ?>]" value="1" form="inv-bulk" data-check="inv" aria-label="<?= e($v['item_name']) ?>"><input type="hidden" name="expected[<?= $slot ?>]" value="<?= $qty ?>" form="inv-bulk"></td><?php endif; ?>
                            <td><span class="tx-item"><?php if ($v['item_icon'] !== ''): ?><img src="<?= e($v['item_icon']) ?>" alt="" width="26" height="26" loading="lazy"><?php endif; ?><span><?= e($v['item_name']) ?> <small class="muted">#<?= (int) $r['id'] ?> / <?= e((string) $r['itemid']) ?></small></span></span></td>
                            <td class="num"><?= e(number($qty)) ?></td>
                            <td><?= e((string) $r['currency_type']) ?></td>
                            <td class="num"><?= (float) $r['buy_price'] > 0 ? e(rtrim(rtrim(number_format((float) $r['buy_price'], 6, '.', ''), '0'), '.')) : '—' ?></td>
                            <?php if ($isAdmin): ?><td>
                                <details class="inv-admin">
                                    <summary class="btn btn--ghost btn--sm"><?= e(t('admin.inv_actions')) ?></summary>
                                    <form method="post" action="/admin/users/<?= (int) $u['id'] ?>/inventory" class="inv-admin__form" data-inv-form data-confirm=""
                                          data-confirm-set="<?= e(t('admin.inv_confirm_set', ['item' => $v['item_name'], 'from' => $qty])) ?>" data-confirm-destroy="<?= e(t('admin.inv_confirm_destroy', ['item' => $v['item_name'], 'n' => $qty])) ?>">
                                        <?= csrf_field() ?><input type="hidden" name="slot" value="<?= $slot ?>"><input type="hidden" name="expected" value="<?= $qty ?>">
                                        <label class="field"><span class="field__label"><?= e(t('admin.inv_new_qty')) ?></span><input class="input" type="number" name="quantity" min="0" value="<?= $qty ?>" required></label>
                                        <label class="field"><span class="field__label"><?= e(t('admin.inv_reason')) ?></span><input class="input" type="text" name="reason" maxlength="120" required></label>
                                        <label class="check"><input type="checkbox" name="notify" value="1" checked> <span><?= e(t('admin.inv_notify')) ?></span></label>
                                        <span class="tx-actions__buttons"><button type="submit" name="do" value="set" class="btn btn--primary btn--sm"><?= e(t('admin.inv_set')) ?></button><button type="submit" name="do" value="destroy" class="btn btn--ghost btn--sm"><?= e(t('admin.inv_destroy')) ?></button></span>
                                    </form>
                                </details>
                            </td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($isAdmin): ?>
                <form method="post" action="/admin/users/<?= (int) $u['id'] ?>/inventory" id="inv-bulk" class="inv-admin__bulk" data-confirm="<?= e(t('admin.inv_confirm_bulk')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="do" value="bulk">
                    <input class="input" type="text" name="reason" maxlength="120" placeholder="<?= e(t('admin.inv_reason')) ?>" required>
                    <label class="check"><input type="checkbox" name="notify" value="1" checked> <span><?= e(t('admin.inv_notify')) ?></span></label>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('admin.inv_destroy_picked')) ?></button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="section" id="bonuses">
        <h2 class="section__title">&#127873; <?= e(t('bhist.title')) ?> <small class="muted">(<?= number($bonusHist['total']) ?>)</small></h2>
        <?php $bUrl = static fn (array $q) => '/admin/users/' . (int) $u['id'] . '?' . http_build_query(array_filter($q, static fn ($v) => $v !== '' && $v !== 1)) . '#bonuses'; ?>
        <?php if ($bonusHist['sources']): ?>
            <div class="sorts" role="group">
                <a class="chip <?= $bonusSrc === '' ? 'is-active' : '' ?>" href="<?= e($bUrl([])) ?>"><?= e(t('bhist.all')) ?></a>
                <?php foreach ($bonusHist['sources'] as $src => $cnt): ?>
                    <a class="chip <?= $bonusSrc === $src ? 'is-active' : '' ?>" href="<?= e($bUrl(['b_src' => $src])) ?>"><?= e(\Sam\Controller\BonusStatsController::sourceName($src)) ?> <small>(<?= (int) $cnt ?>)</small></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if (!$bonusHist['rows']): ?>
            <p class="muted">—</p>
        <?php else: ?>
            <div class="card table-card"><div class="table-wrap"><table class="table table--compact">
                <thead><tr><th><?= e(t('bhist.when')) ?></th><th><?= e(t('bstat.source')) ?></th><th><?= e(t('bhist.detail')) ?></th><th><?= e(t('bhist.reward')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($bonusHist['rows'] as $br): ?>
                    <tr><td class="nowrap"><?= ltime($br['at'] ?: null, 'd.m.Y H:i') ?></td><td><?= e(\Sam\Controller\BonusStatsController::sourceName($br['source'])) ?></td>
                        <td class="table__details"><?= e($br['detail']) ?></td><td><?= e(\Sam\Admin\BonusHistory::label($br['rewards'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div></div>
            <?php $bPages = (int) ceil($bonusHist['total'] / \Sam\Admin\BonusHistory::PER_PAGE); if ($bPages > 1): ?>
                <p class="pager">
                    <?php if ($bonusPage > 1): ?><a class="btn btn--ghost btn--sm" href="<?= e($bUrl(['b_src' => $bonusSrc, 'b_page' => $bonusPage - 1])) ?>">&larr;</a><?php endif; ?>
                    <span class="muted"><?= $bonusPage ?> / <?= $bPages ?></span>
                    <?php if ($bonusPage < $bPages): ?><a class="btn btn--ghost btn--sm" href="<?= e($bUrl(['b_src' => $bonusSrc, 'b_page' => $bonusPage + 1])) ?>">&rarr;</a><?php endif; ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
        <p class="field__hint"><?= e(t('bhist.hint')) ?></p>
    </section>

    <section class="section" id="actions">
        <h2 class="section__title"><?= e(t('admin.recent_actions')) ?></h2>
        <?= \Sam\Core\View::partial('admin_audit', ['rows' => $d['audit']]) ?>
    </section>
</div>
