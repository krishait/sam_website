<?php
/**
 * Admin navigation: a grouped sidebar (sticky on the left on wide screens, a drawer behind «Меню» on narrow ones) with
 * a quick filter. Admins see everything; moderators the shared pages plus the sections Admin → Права модераторів gives
 * them (ModPerms), empty groups are hidden. Collapsed groups are remembered in the browser (app.js). URLs unchanged.
 */
use Sam\Admin\ModPerms;
use Sam\Auth\Auth;
use Sam\Core\Request;

$p = Request::current()?->path ?? '';
$isAdmin = (int) (Auth::user()['usertype'] ?? 0) === 2;
// [href, label, who]: 'all' = admins and moderators, 'admin' = admins only, a ModPerms section = admins + moderators with it
$groups = [
    'overview' => [['/admin', t('admin.dashboard'), 'all'], ['/admin/users', t('admin.users'), 'all']],
    'economy' => [['/admin/all-rewards', t('allrew.title'), 'admin'], ['/admin/payments', t('pay.admin_title'), 'admin'], ['/admin/bonus-stats', t('bstat.title'), 'admin'], ['/admin/shop', t('admin.shop'), 'admin'],
        ['/admin/cases', t('casecfg.title'), 'admin'], ['/admin/vip', t('vip.admin_title'), 'vip'], ['/admin/battlepass', t('bp.admin_title'), 'battlepass']],
    'delivery' => [['/admin/deliveries', t('admin.deliveries'), 'admin'], ['/admin/resend', t('resend.title'), 'admin'],
        ['/admin/mail', t('admin.mail'), 'admin'], ['/admin/mass-mail', t('mass.title'), 'admin'], ['/admin/promos', t('promo.admin_title'), 'admin']],
    'activities' => [['/admin/events', t('event.admin_title'), 'events'], ['/admin/giveaway', t('gw.title'), 'admin'], ['/admin/holiday', t('hcal.admin_title'), 'events'], ['/admin/hero-path', t('hero.admin_title'), 'events'], ['/admin/wheel', t('wheel.admin_title'), 'events'], ['/admin/community-rewards', t('sgoal.admin_title'), 'events'], ['/admin/quests', t('quest.admin_title'), 'quests'],
        ['/admin/contests', t('contest.admin_title'), 'contests'], ['/admin/art-contests', t('art.admin_title'), 'art'],
        ['/admin/predictions', t('pred.admin_title'), 'predictions'], ['/admin/badges', t('badge.admin_title'), 'badges'],
        ['/admin/mentor', t('mentor.admin_title'), 'mentor'], ['/admin/referrals', t('ref.admin_title'), 'referrals'], ['/admin/social', t('sbonus.admin_title'), 'social'],
        ['/admin/guild-rewards', t('gbonus.admin_title'), 'guild'], ['/admin/rating-rewards', t('rrew.admin_title'), 'rating'], ['/admin/server-bonuses', t('sbon.admin_title'), 'admin']],
    'community' => [['/admin/elections', t('elect.admin_title'), 'admin'], ['/admin/moderators', t('modr.admin_title'), 'admin'],
        ['/admin/mod-perms', t('modperm.title'), 'admin'], ['/admin/site#chat-support', t('chatsup.admin_title'), 'admin']],
    'site' => [['/admin/site', t('admin.site'), 'admin'], ['/admin/effects', t('fx.title'), 'admin'], ['/admin/servers', t('srv.admin_title'), 'admin'], ['/admin/launch', t('launch.admin_title'), 'admin'], ['/admin/pages', t('info.admin_title'), 'admin'], ['/admin/news', t('admin.news'), 'admin'],
        ['/admin/guides', t('nav.guides'), 'all'], ['/admin/gallery', t('nav.gallery'), 'all'], ['/admin/avatars', t('avatars.admin_title'), 'all']],
    'game' => [['/admin/game', t('game.admin_title'), 'admin']],
    'log' => [['/admin/audit', t('admin.audit'), 'admin'], ['/admin/maintenance', t('maint.title'), 'admin']],
];
$attention = \Sam\Admin\AdminAttention::forMe(); // href => what waits there (approvals, stuck letters, unread ...)
$visible = static fn (string $who): bool => $isAdmin || $who === 'all' || ($who !== 'admin' && ModPerms::allowed($who));
// The current item: the longest matching href ("/admin" only for the dashboard itself)
$current = '';
foreach ($groups as $items) {
    foreach ($items as [$href]) {
        if (($href === '/admin' ? $p === '/admin' : ($p === $href || str_starts_with($p, $href . '/'))) && strlen($href) > strlen($current)) {
            $current = $href;
        }
    }
}
?>
<?php // Fresh disk / backup alerts from the game hosts (tools/server/*.sh → /api/server/alert).
foreach (\Sam\Admin\ServerAlerts::active() as $al): ?>
    <div class="alert alert--<?= $al['level'] === 'crit' ? 'error' : 'warn' ?> alert--wide" role="alert">
        <span><strong><?= e($al['host']) ?></strong> · <?= ltime((int) $al['at'], 'd.m H:i') ?> · <?= e($al['text']) ?></span>
    </div>
<?php endforeach; ?>
<button type="button" class="btn btn--ghost btn--sm admin-side__open" data-admin-menu aria-controls="admin-side" aria-expanded="false">&#9776; <?= e(t('anav.menu')) ?></button>
<div class="admin-side__backdrop" data-admin-close hidden></div>
<aside class="admin-side" id="admin-side" data-admin-side aria-label="<?= e(t('admin.title')) ?>">
    <div class="admin-side__head">
        <input class="input admin-side__filter" type="search" placeholder="<?= e(t('anav.filter')) ?>" aria-label="<?= e(t('anav.filter')) ?>" data-admin-filter autocomplete="off">
        <button type="button" class="admin-side__close" data-admin-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    </div>
    <nav>
        <?php foreach ($groups as $key => $items): $items = array_values(array_filter($items, static fn ($i) => $visible($i[2]))); if (!$items) { continue; } ?>
            <details class="admin-side__group" data-group="<?= e($key) ?>" open>
                <?php $groupN = array_sum(array_map(static fn ($i) => $attention[$i[0]] ?? 0, $items)); ?>
                <summary><?= e(t('anav.' . $key)) ?><?php if ($groupN > 0): ?> <span class="anav-count" title="<?= e(t('anav.attention')) ?>"><?= $groupN > 99 ? '99+' : $groupN ?></span><?php endif; ?></summary>
                <?php foreach ($items as [$href, $label]): $on = $href === $current; $n = $attention[$href] ?? 0; ?>
                    <a class="admin-side__link<?= $on ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($n > 0): ?> <span class="anav-count" title="<?= e(t('anav.attention')) ?>"><?= $n > 99 ? '99+' : $n ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
        <p class="muted admin-side__none" data-admin-none hidden><?= e(t('anav.none')) ?></p>
    </nav>
</aside>
