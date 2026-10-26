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
                · <?= e(t('admin.registered')) ?> <?= e(date('d.m.Y', strtotime((string) $u['trn_date']))) ?>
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

        <section class="card admin-box">
            <h2 class="admin-box__title"><?= e(t('cabinet.balances')) ?></h2>
            <table class="table table--compact">
                <?php foreach ($d['balances'] as $cur => $b): ?>
                    <tr><td><?= e(currency_label($cur)) ?></td><td class="num"><strong><?= e(number($b['balance'])) ?></strong><?= $b['valid'] ? '' : ' <span class="balance__warn">&#9888;</span>' ?></td></tr>
                <?php endforeach; ?>
            </table>
            <?php if ($isAdmin): ?>
                <?php
                $opts = '';
                foreach (BalanceRepo::CURRENCIES as $c) { $opts .= '<option value="' . e($c) . '">' . e(currency_label($c)) . '</option>'; }
                ?>
                <?= $action('balance',
                    '<select class="input input--select" name="currency">' . $opts . '</select>'
                    . '<input class="input" type="number" name="amount" placeholder="+100 / -100" required>'
                    . '<select class="input input--select" name="kind"><option value="compensation">' . e(t('admin.kind_comp')) . '</option><option value="donation">' . e(t('admin.kind_donation')) . '</option></select>'
                    . '<input class="input" name="reason" placeholder="' . e(t('admin.reason')) . '" required maxlength="255">',
                    t('admin.apply'), 'btn--primary', t('admin.sure')) ?>
                <p class="field__hint"><?= e(t('admin.balance_hint')) ?></p>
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
            </section>
        <?php endif; ?>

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
        'tx' => [t('admin.transactions'), ['transaction_date', 'action_type', 'item_ingame_id', 'quantity', 'currency_used', 'price_paid', 'character_id', 'server_response']],
        'inventory' => [t('inventory.title'), ['itemid', 'name_key', 'quantity', 'currency_type']],
        'logins' => [t('cabinet.security'), ['login_time', 'ip_address', 'user_agent']],
        'bans' => [t('admin.ban_history'), ['created_at', 'action', 'message', 'ban_until', 'chatban_until', 'admin']],
    ];
    foreach ($tables as $key => [$label, $cols]):
    ?>
        <section class="section">
            <h2 class="section__title"><?= e($label) ?> <small class="muted">(<?= count($d[$key]) ?>)</small></h2>
            <?php if (!$d[$key]): ?><p class="muted">—</p><?php else: ?>
                <div class="card table-card">
                    <table class="table table--compact">
                        <thead><tr><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><?php if ($key === 'characters' && $isAdmin): ?><th></th><?php endif; ?></tr></thead>
                        <tbody>
                        <?php foreach ($d[$key] as $row): ?>
                            <tr><?php foreach ($cols as $c):
                                $v = $row[$c] ?? '';
                                if ($c === 'LastLoginTime') { $ts = CharacterRepo::lastLogin($v); $v = $ts ? date('d.m.Y H:i', $ts) : '—'; }
                            ?><td class="<?= in_array($c, ['user_agent', 'server_response', 'message'], true) ? 'table__details' : '' ?>"><?= e((string) $v) ?></td><?php endforeach; ?><?php if ($key === 'characters' && $isAdmin): ?><td><a class="btn btn--ghost btn--sm" href="/admin/mail?character=<?= e(rawurlencode((string) $row['CharacterId'])) ?>&amp;server=<?= (int) $row['ServerClusterId'] ?>">&#9993; <?= e(t('admin.send_link')) ?></a></td><?php endif; ?></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('admin.recent_actions')) ?></h2>
        <?= \Sam\Core\View::partial('admin_audit', ['rows' => $d['audit']]) ?>
    </section>
</div>
