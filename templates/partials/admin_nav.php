<?php
use Sam\Auth\Auth;
use Sam\Core\Request;

$p = Request::current()?->path ?? '';
$isAdmin = (int) (Auth::user()['usertype'] ?? 0) === 2;
$links = [['/admin', t('admin.dashboard'), true], ['/admin/users', t('admin.users'), true], ['/admin/guides', t('nav.guides'), true], ['/admin/gallery', t('nav.gallery'), true], ['/admin/avatars', t('avatars.admin_title'), true]];
if ($isAdmin) {
    array_push($links,
        ['/admin/news', t('admin.news'), true],
        ['/admin/shop', t('admin.shop'), true],
        ['/admin/deliveries', t('admin.deliveries'), true],
        ['/admin/mail', t('admin.mail'), true],
        ['/admin/mass-mail', t('mass.title'), true],
        ['/admin/promos', t('promo.admin_title'), true],
        ['/admin/site', t('admin.site'), true],
        ['/admin/payments', t('pay.admin_title'), true],
        ['/admin/battlepass', t('bp.admin_title'), true],
        ['/admin/vip', t('vip.admin_title'), true],
        ['/admin/guild-rewards', t('gbonus.admin_title'), true],
        ['/admin/quests', t('quest.admin_title'), true],
        ['/admin/contests', t('contest.admin_title'), true],
        ['/admin/badges', t('badge.admin_title'), true],
        ['/admin/mentor', t('mentor.admin_title'), true],
        ['/admin/referrals', t('ref.admin_title'), true],
        ['/admin/predictions', t('pred.admin_title'), true],
        ['/admin/events', t('event.admin_title'), true],
        ['/admin/art-contests', t('art.admin_title'), true],
        ['/admin/elections', t('elect.admin_title'), true],
        ['/admin/moderators', t('modr.admin_title'), true],
        ['/admin/mod-perms', t('modperm.title'), true],
        ['/admin/pages', t('info.admin_title'), true],
        ['/admin/game', t('game.admin_title'), true],
        ['/admin/resend', t('resend.title'), true],
        ['/admin/audit', t('admin.audit'), true],
    );
} else {
    // Moderators: the sections Admin → Права модераторів turns on for them.
    array_push($links, ...\Sam\Admin\ModPerms::links());
}
?>
<?php // Fresh disk / backup alerts from the game hosts (tools/server/*.sh → /api/server/alert).
foreach (\Sam\Admin\ServerAlerts::active() as $al): ?>
    <div class="alert alert--<?= $al['level'] === 'crit' ? 'error' : 'warn' ?> alert--wide" role="alert">
        <span><strong><?= e($al['host']) ?></strong> · <?= e(date('d.m H:i', (int) $al['at'])) ?> · <?= e($al['text']) ?></span>
    </div>
<?php endforeach; ?>
<nav class="tabs admin-tabs" aria-label="<?= e(t('admin.title')) ?>">
    <?php foreach ($links as [$href, $label]): ?>
        <a class="tab <?= ($href === '/admin' ? $p === '/admin' : str_starts_with($p, $href)) ? 'is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
