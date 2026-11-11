<?php
/** @var array<int, string> $servers */
$qs = static fn (array $p): string => '/admin/game?' . http_build_query($p + ['server' => $server, 'list' => $what, 'show' => 1]);
$kindLabel = ['login' => t('admin.game_ban_login'), 'talk' => t('admin.game_ban_chat'), 'trade' => t('game.kind_trade')];
?>
<div class="container admin">
    <h1 class="page-title"><?= e(t('game.admin_title')) ?></h1>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <?php if (!$servers): ?>
        <div class="empty card"><p><?= e(t('game.no_servers')) ?></p></div>
    <?php else: ?>
    <section class="card admin-box">
        <h2 class="admin-box__title"><?= e(t('game.bans_title')) ?></h2>
        <form class="toolbar" method="get" action="/admin/game">
            <input type="hidden" name="show" value="1">
            <div class="search search--wrap">
                <select class="input input--select" name="server" aria-label="<?= e(t('promo.server')) ?>">
                    <?php foreach ($servers as $id => $name): ?><option value="<?= $id ?>" <?= $id === $server ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                </select>
                <select class="input input--select" name="list" aria-label="<?= e(t('game.bans_title')) ?>">
                    <option value="roles" <?= $what === 'roles' ? 'selected' : '' ?>><?= e(t('game.list_roles')) ?></option>
                    <option value="accounts" <?= $what === 'accounts' ? 'selected' : '' ?>><?= e(t('game.list_accounts')) ?></option>
                </select>
                <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('game.show')) ?></button>
            </div>
        </form>
        <?php if ($asked && $list === null): ?>
            <p class="alert alert--warn"><span><?= e(t('game.no_answer')) ?></span></p>
        <?php elseif ($list !== null): ?>
            <p class="muted"><?= e(t('game.total', ['n' => $list['total']])) ?></p>
            <?php if ($list['rows']): ?>
                <div class="table-card">
                <table class="table table--compact">
                    <thead><tr><th><?= e($what === 'roles' ? t('rating.name') : t('admin.users')) ?></th><th><?= e(t('game.kind')) ?></th><th><?= e(t('game.left')) ?></th><th><?= e(t('admin.reason')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($list['rows'] as $row): ?>
                        <?php foreach ($row['bans'] ?: [['kind' => '?', 'active' => null, 'minutes_left' => null, 'reason' => '']] as $i => $b): ?>
                            <tr>
                                <td><?php if ($i === 0): ?>
                                    <?= e($row['name'] ?? '—') ?> <small class="muted"><?= e($row['id']) ?></small>
                                    <?php if ($row['user_id']): ?><br><a href="/admin/users/<?= (int) $row['user_id'] ?>"><?= e($row['username']) ?></a><?php endif; ?>
                                <?php endif; ?></td>
                                <td><?= e($kindLabel[$b['kind']] ?? '?') ?></td>
                                <td><?= $b['kind'] === 'trade' ? e(t('game.until_lifted')) : ($b['minutes_left'] === null ? '?' : (($b['minutes_left'] > 2_000_000) ? e(t('admin.forever')) : e(t('admin.game_ban_left', ['m' => $b['minutes_left']])))) ?></td>
                                <td><?= e((string) ($b['reason'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
            <p class="pager">
                <?php if ($page > 0): ?><a class="btn btn--ghost btn--sm" href="<?= e($qs(['page' => $page - 1])) ?>">&larr;</a><?php endif; ?>
                <span class="muted"><?= e(t('game.page', ['n' => $page + 1])) ?></span>
                <?php if ($list['rows'] && ($page + 1) * count($list['rows']) < $list['total']): ?><a class="btn btn--ghost btn--sm" href="<?= e($qs(['page' => $page + 1])) ?>">&rarr;</a><?php endif; ?>
            </p>
        <?php endif; ?>
        <p class="field__hint"><?= e(t('game.bans_hint')) ?></p>
    </section>

    <section class="card admin-box" id="announce">
        <h2 class="admin-box__title"><?= e(t('game.announce_title')) ?></h2>
        <form class="form" method="post" action="/admin/game/announce" data-confirm="<?= e(t('game.announce_confirm')) ?>">
            <?= csrf_field() ?>
            <label class="field">
                <span class="field__label"><?= e(t('promo.server')) ?></span>
                <select class="input input--select" name="server">
                    <option value="0"><?= e(t('game.all_servers')) ?></option>
                    <?php foreach ($servers as $id => $name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('game.text')) ?></span>
                <textarea class="input" name="text" rows="2" maxlength="200" required></textarea>
            </label>
            <fieldset class="field announce-mode">
                <legend class="field__label"><?= e(t('game.mode')) ?></legend>
                <label><input type="radio" name="mode" value="once" checked> <?= e(t('game.mode_once')) ?></label>
                <label><input type="radio" name="mode" value="loop"> <?= e(t('game.mode_loop')) ?></label>
            </fieldset>
            <div class="announce-loop">
                <label class="field"><span class="field__label"><?= e(t('game.interval')) ?></span><input class="input" type="number" name="interval" min="30" max="86400" value="300"></label>
                <label class="field"><span class="field__label"><?= e(t('game.count')) ?></span><input class="input" type="number" name="count" min="2" max="500" value="6"></label>
            </div>
            <label class="check"><input type="checkbox" name="confirm" value="1" required> <?= e(t('game.announce_check')) ?></label>
            <button class="btn btn--primary" type="submit"><?= e(t('game.send')) ?></button>
        </form>
        <form class="inline-form" method="post" action="/admin/game/announce-stop" data-confirm="<?= e(t('admin.sure')) ?>">
            <?= csrf_field() ?>
            <select class="input input--select" name="server" aria-label="<?= e(t('promo.server')) ?>">
                <option value="0"><?= e(t('game.all_servers')) ?></option>
                <?php foreach ($servers as $id => $name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('game.stop_loops')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('game.announce_hint')) ?></p>
    </section>
    <?php endif; ?>

    <section class="card admin-box">
        <h2 class="admin-box__title"><?= e(t('game.exports_title')) ?></h2>
        <?php if (!$exports): ?>
            <p class="muted"><?= e(t('game.exports_none')) ?></p>
        <?php endif; ?>
        <?php foreach ($exports as $x): ?>
            <details class="game-export">
                <summary><strong><?= e((string) (\Sam\Core\Config::get('servers.' . $x['cluster']) ?? $x['cluster'])) ?> · <?= e($x['kind']) ?></strong>
                    <small class="muted"><?= ltime($x['at'], 'd.m.Y H:i') ?> · <?= e(number(intdiv($x['bytes'], 1024))) ?> KB</small></summary>
                <pre class="game-export__head"><?= e(implode("\n", $x['head'])) ?></pre>
            </details>
        <?php endforeach; ?>
        <p class="field__hint"><?= e(t('game.exports_hint')) ?></p>
        <h3 class="admin-box__title"><?= e(t('guild.admin_title')) ?></h3>
        <ul class="guild-status">
            <?php foreach ((array) \Sam\Core\Config::get('servers', []) as $n => $sname): $s = \Sam\Domain\Guilds::status((int) $n); ?>
                <li><strong><?= e((string) $sname) ?></strong>:
                    <?= $s['at'] ? t_html('guild.admin_status', ['g' => $s['guilds'], 'm' => $s['members'], 't' => ltime($s['at'], 'd.m.Y H:i'),
                        'r' => $s['members_at'] ? ltime($s['members_at'], 'd.m.Y H:i') : '—']) : e(t('guild.admin_none')) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
