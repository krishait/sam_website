<?php
use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Session;

$current = Request::current()?->path ?? '/';
$me = Auth::user();
// Opened from the game client (/game/sso): game tabs instead of the site header, no footer / phone tab bar.
$gameUi = game_mode();
$flashes = Session::takeFlashes();
// Messages pop up as toasts; for a signed-in player they are also kept in the notification center (the bell), with
// background events (top-up credited, giveaway win, ...) that were not shown yet.
$toasts = $flashes;
$notifUnread = 0;
if ($me) {
    \Sam\Domain\Notifications::storeFlashes((int) $me['id'], $flashes);
    $toasts = [...$flashes, ...\Sam\Domain\Notifications::takeToasts((int) $me['id'])];
    $notifUnread = \Sam\Domain\Notifications::unreadCount((int) $me['id']);
}
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>" data-days-fmt="<?= e(t('time.days_fmt')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <title><?= e(($title ?? '') !== Config::get('app.name') && !empty($title) ? $title . ' · ' . Config::get('app.name') : Config::get('app.name')) ?></title>
    <meta name="description" content="<?= e(t('meta.description')) ?>">
    <?php /* Admin → Головна сторінка → Іконка сайту (default /favicon.svg) */ foreach (\Sam\Repo\SiteIcon::links() as $icon): ?>
    <link rel="<?= e($icon['rel']) ?>" href="<?= e($icon['href']) ?>"<?= isset($icon['type']) ? ' type="' . e($icon['type']) . '"' : '' ?><?= isset($icon['sizes']) ? ' sizes="' . e($icon['sizes']) . '"' : '' ?>>
    <?php endforeach; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
    <meta name="theme-color" content="#0b0d14">
    <link rel="manifest" href="/manifest.webmanifest"><?php /* installable site: PwaController::manifest, public/sw.js */ ?>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <?php /* Same URL as the background in app.css / site-bg.css: fetched early, then reused from cache on every page. */ ?>
    <link rel="preload" as="image" href="<?= e(\Sam\Repo\SiteBackground::imageUrl()) ?>" fetchpriority="high">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?php if ($bgCss = \Sam\Repo\SiteBackground::cssUrl()): ?><link rel="stylesheet" href="<?= e($bgCss) ?>"><?php endif; ?>
    <?php if ($gameUi): ?><link rel="stylesheet" href="<?= e(asset('css/game.css')) ?>"><?php endif; ?>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body<?= $me ? ' data-uid="' . (int) $me['id'] . '"' : '' ?><?= $me && \Sam\Domain\WebPush::ready() ? ' data-push-key="' . e(\Sam\Domain\WebPush::publicKey()) . '"' : '' ?><?= $gameUi ? ' class="is-game"' : '' ?>>
<a class="skip-link" href="#main"><?= e(t('nav.skip')) ?></a>

<?php if ($gameUi): ?>
<header class="gamebar">
    <?php if ($me):
        $gameBonusCount = \Sam\Controller\CabinetController::bonusCount($me);
        $gameUnread = \Sam\Domain\Chat::unreadCount((int) $me['id']);
        $invWaiting = \Sam\Repo\InventoryRepo::waitingCount((int) $me['id']);
        $onBonus = str_starts_with($current, '/game/bonuses') || str_starts_with($current, '/cabinet/') || str_starts_with($current, '/promo');
        $gameTabs = [
            ['/game/bonuses', 'nav.bonuses', '<rect x="4" y="10" width="16" height="10" rx="1"/><path d="M3 7h18v3H3zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0"/>', $onBonus, $gameBonusCount],
            ['/shop', 'nav.shop', '<path d="M5 8h14l-1.2 11.2a1 1 0 0 1-1 .8H7.2a1 1 0 0 1-1-.8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>', str_starts_with($current, '/shop'), 0],
            // «Не доставлені» only while something waits there (or on that page)
            ...($invWaiting > 0 || str_starts_with($current, '/inventory') ? [['/inventory', 'nav.inventory', '<rect x="4" y="7" width="16" height="13" rx="2"/><path d="M9 7V5h6v2M4 12h16M11 12v2h2v-2"/>', str_starts_with($current, '/inventory'), $invWaiting]] : []),
            ['/chat', 'nav.chat', '<path d="M4 5h16v11H9l-5 4z"/>', str_starts_with($current, '/chat'), $gameUnread],
            ['/topup', 'nav.topup_short', '<circle cx="12" cy="12" r="8"/><path d="M12 8v8M8 12h8"/>', str_starts_with($current, '/topup'), 0],
            ['/cabinet', 'nav.cabinet', '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-6 8-6s6.5 2 8 6"/>', $current === '/cabinet', 0],
        ];
    ?>
        <nav class="gamebar__tabs" aria-label="<?= e(t('nav.menu')) ?>">
            <?php foreach ($gameTabs as [$href, $key, $icon, $active, $count]): ?>
                <a class="gamebar__tab <?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                    <svg class="gamebar__icon" viewBox="0 0 24 24" aria-hidden="true"><?= $icon ?></svg>
                    <span><?= e(t($key)) ?></span>
                    <?php if ($count > 0): ?><span class="gamebar__badge"><?= $count > 99 ? '99+' : (int) $count ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php elseif (!game_mode_by_ua()): ?>
        <nav class="gamebar__tabs"><a class="gamebar__tab" href="/game/exit">&#8599; <?= e(t('game.exit')) ?></a></nav>
    <?php endif; ?>
</header>
<?php else: ?>
<header class="topbar">
    <div class="container topbar__inner">
        <a class="brand" href="/">
            <img class="brand__logo" src="<?= e(\Sam\Repo\HeroSettings::headerLogoUrl()) ?>" alt="Sword &amp; Magic" width="112" height="56">
        </a>

        <?php if ($me):
            // Balances in the top bar: G-Coins and the B-Coins of the bonus server (Кабінет → Бонусний сервер).
            $navBal = \Sam\Repo\BalanceRepo::forUser((int) $me['id']);
            $navB = \Sam\Repo\BalanceRepo::coinColumnForServer((int) ($me['bonus_svr'] ?? 1));
            $navG = (int) ($navBal['goldcoins']['balance'] ?? 0);
            $navBv = (int) ($navBal[$navB]['balance'] ?? 0); ?>
            <a class="nav-wallet" href="/topup" aria-label="<?= e(t('navwallet.label')) ?>">
                <span class="nav-wallet__item nav-wallet__item--g" title="<?= e(currency_label('goldcoins') . ': ' . number($navG)) ?>"><?= coin_img('goldcoins', 18) ?><span class="nav-wallet__tag">GC:</span> <strong data-balance="goldcoins" data-short><?= e(number_short($navG)) ?></strong></span>
                <span class="nav-wallet__item nav-wallet__item--b" title="<?= e(currency_label($navB) . ': ' . number($navBv)) ?>"><?= coin_img($navB, 18) ?><span class="nav-wallet__tag">BC:</span> <strong data-balance="<?= e($navB) ?>" data-short><?= e(number_short($navBv)) ?></strong></span>
            </a>
            <button type="button" class="bell" data-bell aria-haspopup="dialog" aria-label="<?= e(t('notif.title')) ?>" title="<?= e(t('notif.title')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
                <span class="bell__count" data-bell-count <?= $notifUnread > 0 ? '' : 'hidden' ?>><?= $notifUnread > 99 ? '99+' : $notifUnread ?></span>
            </button>
        <?php endif; ?>
        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="main-nav" data-nav-toggle>
            <span></span><span></span><span></span>
            <span class="sr-only"><?= e(t('nav.menu')) ?></span>
        </button>

        <nav class="nav" id="main-nav" data-nav>
            <?php
            $community = \Sam\Repo\CommunityPages::menu(); // without the pages the admin hid
            $inCommunity = (bool) array_filter(array_keys($community), static fn ($p) => str_starts_with($current, $p));
            ?>
            <?php if ($community !== []): ?>
            <details class="nav__drop <?= $inCommunity ? 'is-active' : '' ?>" data-nav-drop>
                <summary class="nav__link"><?= e(t('nav.community')) ?> <span aria-hidden="true">&#9662;</span></summary>
                <div class="nav__menu">
                    <?php foreach ($community as $href => $label): ?>
                        <a href="<?= e($href) ?>" class="nav__link <?= str_starts_with($current, $href) ? 'is-active' : '' ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <?php endif; ?>
            <?php if ($me): ?>
                <?php
                // The same indicators as the phone tab bar below (one source for both): unread chat, bonus cases ready, new shop items.
                $unread = \Sam\Domain\Chat::unreadCount((int) $me['id']);
                $caseSum = \Sam\Repo\CaseRepo::summary((int) $me['id']);
                $casesReady = $caseSum['daily'] + $caseSum['weekly'] + $caseSum['premium'] + $caseSum['mystery'];
                // Everything the bonus center has to take (cases included; cached a minute), cases alone when it fails.
                $casesReady = max($casesReady, \Sam\Controller\CabinetController::bonusCount($me));
                $shopNew = \Sam\Repo\ShopRepo::hasNewItems();
                $invWaiting = \Sam\Repo\InventoryRepo::waitingCount((int) $me['id']); // «Не доставлені»: the button shows only while something waits there
                ?>
                <a href="/chat" class="nav__link <?= str_starts_with($current, '/chat') ? 'is-active' : '' ?>"><?= e(t('nav.chat')) ?><?php if ($unread > 0): ?><span class="nav__badge" title="<?= e(t('chat.unread')) ?>"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
                <a href="/cabinet" class="nav__link <?= str_starts_with($current, '/cabinet') ? 'is-active' : '' ?>"><?= e(t('nav.cabinet')) ?><?php if ($casesReady > 0): ?><span class="nav__badge nav__badge--ok" title="<?= e(t('bcenter.cta', ['n' => $casesReady])) ?>"><?= $casesReady > 99 ? '99+' : $casesReady ?></span><?php endif; ?></a>
                <a href="/shop" class="nav__link <?= str_starts_with($current, '/shop') ? 'is-active' : '' ?>"><?= e(t('nav.shop')) ?><?php if ($shopNew): ?><span class="nav__dot" title="<?= e(t('shop.new_in_category')) ?>"></span><?php endif; ?></a>
                <?php if ($invWaiting > 0 || str_starts_with($current, '/inventory')): ?><a href="/inventory" class="nav__link <?= str_starts_with($current, '/inventory') ? 'is-active' : '' ?>"><?= e(t('nav.inventory')) ?><?php if ($invWaiting > 0): ?><span class="nav__badge" title="<?= e(t('nav.inventory')) ?>"><?= $invWaiting > 99 ? '99+' : $invWaiting ?></span><?php endif; ?></a><?php endif; ?>
                <a href="/topup" class="nav__link <?= str_starts_with($current, '/topup') ? 'is-active' : '' ?>"><?= e(t('nav.topup')) ?></a>
                <?php if (in_array((int) $me['usertype'], [2, 4], true)): /* staff: the admin panel right after the page links */ ?>
                    <a href="/admin" class="nav__link nav__link--admin <?= str_starts_with($current, '/admin') ? 'is-active' : '' ?>"><?= e(t('nav.admin')) ?><?php if (($adminN = \Sam\Admin\AdminAttention::total()) > 0): ?><span class="nav__badge" title="<?= e(t('anav.attention')) ?>"><?= $adminN > 99 ? '99+' : $adminN ?></span><?php endif; ?></a>
                <?php endif; ?>
            <?php endif; ?>

            <div class="nav__spacer"></div>

            <?php $langNames = ['uk' => 'Українська', 'en' => 'English', 'ru' => 'Русский']; ?>
            <details class="lang-drop<?= $me ? ' nav__classic' : '' ?>" data-nav-drop>
                <summary class="lang-drop__current" aria-label="<?= e(t('nav.language')) ?>"><span aria-hidden="true">&#127760;</span> <?= e(strtoupper(Lang::locale())) ?> <span aria-hidden="true">&#9662;</span></summary>
                <div class="lang-drop__menu">
                    <?php foreach (Config::get('app.langs', []) as $code): ?>
                        <a href="/lang/<?= e($code) ?>?back=<?= e(rawurlencode($current)) ?>"
                           class="lang-drop__item <?= Lang::locale() === $code ? 'is-active' : '' ?>"
                           hreflang="<?= e($code) ?>" lang="<?= e($code) ?>"><b><?= e(strtoupper($code)) ?></b> <?= e($langNames[$code] ?? $code) ?></a>
                    <?php endforeach; ?>
                </div>
            </details>

            <?php if ($me): ?>
                <a href="/settings" class="nav__user nav__classic <?= str_starts_with($current, '/settings') ? 'is-active' : '' ?>" title="<?= e(t('nav.settings')) ?>">
                    <img class="avatar avatar--sm avatar--img" src="<?= e(\Sam\Domain\Account::avatarOrDefault($me)) ?>" alt="" width="28" height="28" data-my-avatar>
                    <span class="nav__username"><?= e(($me['realName'] ?? '') ?: $me['username']) ?></span>
                    <span class="nav__gear" aria-hidden="true">&#9881;</span>
                </a>
                <a href="/cabinet/characters" class="nav__link nav__classic <?= str_starts_with($current, '/cabinet/characters') ? 'is-active' : '' ?>">&#129485; <?= e(t('cabinet.characters')) ?></a>
                <form method="post" action="/logout" class="inline-form nav__classic">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('nav.logout')) ?></button>
                </form>
                <?php /* Computers: one avatar button; its menu holds the name, settings, language and logout (the phone menu keeps the items above). */ ?>
                <details class="user-drop" data-nav-drop>
                    <summary class="user-drop__btn <?= str_starts_with($current, '/settings') ? 'is-active' : '' ?>" aria-label="<?= e(t('nav.account')) ?>" title="<?= e(t('nav.account')) ?>">
                        <img class="avatar avatar--sm avatar--img" src="<?= e(\Sam\Domain\Account::avatarOrDefault($me)) ?>" alt="" width="30" height="30" data-my-avatar>
                        <span class="user-drop__caret" aria-hidden="true">&#9662;</span>
                    </summary>
                    <div class="user-drop__menu">
                        <div class="user-drop__head">
                            <img class="avatar avatar--img" src="<?= e(\Sam\Domain\Account::avatarOrDefault($me)) ?>" alt="" width="40" height="40" data-my-avatar>
                            <span><b><?= e(($me['realName'] ?? '') ?: $me['username']) ?></b><small>@<?= e($me['username']) ?></small></span>
                        </div>
                        <a class="user-drop__item <?= str_starts_with($current, '/cabinet/characters') ? 'is-active' : '' ?>" href="/cabinet/characters"><span aria-hidden="true">&#129485;</span> <?= e(t('cabinet.characters')) ?></a>
                        <a class="user-drop__item <?= str_starts_with($current, '/settings') ? 'is-active' : '' ?>" href="/settings"><span aria-hidden="true">&#9881;</span> <?= e(t('nav.settings')) ?></a>
                        <div class="user-drop__langs" role="group" aria-label="<?= e(t('nav.language')) ?>"><span aria-hidden="true">&#127760;</span>
                            <?php foreach (Config::get('app.langs', []) as $code): ?><a href="/lang/<?= e($code) ?>?back=<?= e(rawurlencode($current)) ?>" class="<?= Lang::locale() === $code ? 'is-active' : '' ?>" hreflang="<?= e($code) ?>" lang="<?= e($code) ?>" title="<?= e($langNames[$code] ?? $code) ?>"><?= e(strtoupper($code)) ?></a><?php endforeach; ?>
                        </div>
                        <form method="post" action="/logout">
                            <?= csrf_field() ?>
                            <button type="submit" class="user-drop__item user-drop__out"><span aria-hidden="true">&#8618;</span> <?= e(t('nav.logout')) ?></button>
                        </form>
                    </div>
                </details>
            <?php else: ?>
                <a href="/login" class="btn btn--ghost btn--sm"><?= e(t('nav.login')) ?></a>
                <a href="/register" class="btn btn--primary btn--sm"><?= e(t('nav.register')) ?></a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php endif; ?>

<main id="main" class="main">
    <?php /* Pop-up toasts (app.js hides them after a few seconds; without JS they stay until closed). */ ?>
    <div class="toasts" data-toasts aria-live="polite">
        <?php foreach ($toasts as $f): ?>
            <div class="alert alert--<?= e($f['type']) ?> toast" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>" data-toast="<?= e($f['type']) ?>">
                <span><?php if (!empty($f['link'])): ?><a href="<?= e((string) $f['link']) ?>"><?= e($f['message']) ?></a><?php else: ?><?= e($f['message']) ?><?php endif; ?></span>
                <button type="button" class="alert__close" data-dismiss aria-label="<?= e(t('common.close')) ?>">&times;</button>
            </div>
        <?php endforeach; ?>
    </div>

    <?= \Sam\Core\View::partial('event_banner') ?>
    <?= $content ?>
</main>

<?php if (!$gameUi): ?>
<footer class="footer">
    <div class="container footer__inner">
        <ul class="footer__links">
            <?php foreach (\Sam\Repo\FooterLinks::shown() as $name => $href): /* Admin → Сайт → Посилання у футері */ ?>
                <li><a href="<?= e($href) ?>" rel="noopener" target="_blank"><?= e(t('links.' . $name)) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <ul class="footer__links footer__info">
            <?php foreach (\Sam\Repo\InfoPages::PAGES as $page): ?>
                <li><a href="/info/<?= e($page) ?>" data-info><?= e(t('info.' . $page)) ?></a></li>
            <?php endforeach; ?>
            <?php if (\Sam\Repo\CommunityPages::shown('finance')): ?><li><a href="/finance"><?= e(t('finance.title')) ?></a></li><?php endif; ?>
        </ul>
        <p class="footer__copy">&copy; <?= date('Y') ?> Sword &amp; Magic. <?= e(t('footer.rights')) ?></p>
    </div>
</footer>
<?php endif; ?>
<?php if ($me && !$gameUi): ?>
    <?php
    // Phones/tablets: a fixed bottom bar with the account's main sections (hidden on wide screens by CSS).
    $tabs = [
        // The cabinet first: opens at the top of the page (the badge = bonus cases ready).
        ['/cabinet', 'nav.cabinet', '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-6 8-6s6.5 2 8 6"/>', str_starts_with($current, '/cabinet')],
        ['/chat', 'nav.chat', '<path d="M4 5h16v11H9l-5 4z"/>', str_starts_with($current, '/chat')],
        ['/topup', 'nav.topup_short', '<circle cx="12" cy="12" r="8"/><path d="M12 8v8M8 12h8"/>', str_starts_with($current, '/topup')],
        ['/shop', 'nav.shop', '<path d="M5 8h14l-1.2 11.2a1 1 0 0 1-1 .8H7.2a1 1 0 0 1-1-.8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>', str_starts_with($current, '/shop')],
        // the last slot: «Не доставлені» while something waits there, else the bonus center
        $invWaiting > 0 || str_starts_with($current, '/inventory')
            ? ['/inventory', 'nav.inventory', '<rect x="4" y="7" width="16" height="13" rx="2"/><path d="M9 7V5h6v2M4 12h16M11 12v2h2v-2"/>', str_starts_with($current, '/inventory')]
            : ['/bonuses', 'nav.bonuses', '<rect x="4" y="10" width="16" height="10" rx="1"/><path d="M3 7h18v3H3zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0"/>', str_starts_with($current, '/bonuses')],
    ];
    $badges = ['/chat' => (int) $unread, '/cabinet' => $casesReady, '/inventory' => $invWaiting]; // computed with the header nav above
    ?>
    <nav class="tabbar" aria-label="<?= e(t('nav.menu')) ?>">
        <?php foreach ($tabs as [$href, $key, $icon, $active]): ?>
            <a class="tabbar__item <?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><?= $icon ?></svg>
                <span class="tabbar__label"><?= e(t($key)) ?></span>
                <?php if (($badges[$href] ?? 0) > 0): ?><span class="tabbar__badge <?= in_array($href, ['/chat', '/inventory'], true) ? '' : 'tabbar__badge--ok' ?>"><?= $badges[$href] > 99 ? '99+' : $badges[$href] ?></span><?php endif; ?>
                <?php if ($href === '/shop' && $shopNew): ?><span class="tabbar__dot" title="<?= e(t('shop.new_in_category')) ?>"></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
<button type="button" class="to-top" data-to-top hidden aria-label="<?= e(t('common.to_top')) ?>" title="<?= e(t('common.to_top')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg></button>
<?php if ($me): ?>
    <dialog class="sheet notif-dialog" data-notif-dialog aria-labelledby="notif-title">
        <button type="button" class="sheet__close" data-notif-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <h2 class="settings-card__title" id="notif-title"><?= e(t('notif.title')) ?></h2>
        <div class="notif-dialog__bar">
            <label class="check"><input type="checkbox" data-notif-sound checked> <span><?= e(t('notif.sound')) ?></span></label>
            <button type="button" class="btn btn--ghost btn--sm btn--danger" data-notif-clear data-confirm-text="<?= e(t('notif.clear_confirm')) ?>"><?= e(t('notif.clear')) ?></button>
        </div>
        <div class="notif-list" data-notif-list aria-live="polite"><p class="muted notif__empty">…</p></div>
    </dialog>
<?php endif; ?>
<?php /* Rules / Privacy / About open here (links with data-info); the links also work as normal pages. */ ?>
<dialog class="sheet info-dialog" data-info-dialog aria-labelledby="info-title">
    <button type="button" class="sheet__close" data-info-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <div data-info-body></div>
</dialog>
<?php if (empty($_COOKIE['sam3_cookies']) && !$gameUi): ?>
    <div class="cookie-bar" role="region" aria-label="Cookies" data-cookie-bar>
        <p class="cookie-bar__text">&#127850; <?= e(t('cookies.text')) ?></p>
        <form method="post" action="/cookies" class="inline-form" data-cookie-form>
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($current) ?>">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('cookies.accept')) ?></button>
        </form>
    </div>
<?php endif; ?>
<?php if (str_starts_with($current, '/admin') && $me && in_array((int) $me['usertype'], [2, 4], true)): ?>
    <?= \Sam\Core\View::partial('item_picker') ?>
<?php endif; ?>
<?php if ($snow = \Sam\Repo\SnowSettings::forPage($current, $gameUi)): /* falling snow (Admin → Сайт → Сніг), drawn by app.js */ ?>
    <canvas class="snow" data-snow="<?= e(json_encode($snow)) ?>" aria-hidden="true"></canvas>
    <?php if ($snow['toggle']): ?><button type="button" class="snow-toggle" data-snow-toggle data-on="<?= e(t('snow.turn_off')) ?>" data-off="<?= e(t('snow.turn_on')) ?>" title="<?= e(t('snow.turn_off')) ?>" aria-label="<?= e(t('snow.turn_off')) ?>">&#10052;</button><?php endif; ?>
<?php endif; ?>
</body>
</html>
