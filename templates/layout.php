<?php
use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Session;

$current = Request::current()?->path ?? '/';
$me = Auth::user();
$flashes = Session::takeFlashes();
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(($title ?? '') !== Config::get('app.name') && !empty($title) ? $title . ' · ' . Config::get('app.name') : Config::get('app.name')) ?></title>
    <meta name="description" content="<?= e(t('meta.description')) ?>">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body>
<a class="skip-link" href="#main"><?= e(t('nav.skip')) ?></a>

<header class="topbar">
    <div class="container topbar__inner">
        <a class="brand" href="/">
            <img class="brand__logo" src="<?= e(asset('img/logo.webp')) ?>" alt="Sword &amp; Magic" width="112" height="56">
        </a>

        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="main-nav" data-nav-toggle>
            <span></span><span></span><span></span>
            <span class="sr-only"><?= e(t('nav.menu')) ?></span>
        </button>

        <nav class="nav" id="main-nav" data-nav>
            <a href="/" class="nav__link <?= $current === '/' ? 'is-active' : '' ?>"><?= e(t('nav.home')) ?></a>
            <a href="/news" class="nav__link <?= str_starts_with($current, '/news') ? 'is-active' : '' ?>"><?= e(t('nav.news')) ?></a>
            <a href="/rating" class="nav__link <?= str_starts_with($current, '/rating') ? 'is-active' : '' ?>"><?= e(t('nav.rating')) ?></a>
            <?php if ($me): ?>
                <a href="/cabinet" class="nav__link <?= str_starts_with($current, '/cabinet') ? 'is-active' : '' ?>"><?= e(t('nav.cabinet')) ?></a>
                <a href="/shop" class="nav__link <?= str_starts_with($current, '/shop') ? 'is-active' : '' ?>"><?= e(t('nav.shop')) ?></a>
                <a href="/inventory" class="nav__link <?= str_starts_with($current, '/inventory') ? 'is-active' : '' ?>"><?= e(t('nav.inventory')) ?></a>
                <a href="/topup" class="nav__link <?= str_starts_with($current, '/topup') ? 'is-active' : '' ?>"><?= e(t('nav.topup')) ?></a>
            <?php endif; ?>

            <?php if ($me && in_array((int) $me['usertype'], [2, 4], true)): ?>
                <a href="/admin" class="nav__link nav__link--admin <?= str_starts_with($current, '/admin') ? 'is-active' : '' ?>"><?= e(t('nav.admin')) ?></a>
            <?php endif; ?>

            <div class="nav__spacer"></div>

            <div class="lang-switch" role="group" aria-label="<?= e(t('nav.language')) ?>">
                <?php foreach (Config::get('app.langs', []) as $code): ?>
                    <a href="/lang/<?= e($code) ?>?back=<?= e(rawurlencode($current)) ?>"
                       class="lang-switch__item <?= Lang::locale() === $code ? 'is-active' : '' ?>"
                       hreflang="<?= e($code) ?>"><?= e(strtoupper($code)) ?></a>
                <?php endforeach; ?>
            </div>

            <?php if ($me): ?>
                <a href="/settings" class="nav__user <?= str_starts_with($current, '/settings') ? 'is-active' : '' ?>" title="<?= e(t('nav.settings')) ?>">
                    <?php $myAvatar = \Sam\Domain\Account::avatarUrl($me['photo'] ?? null); ?>
                    <?php if ($myAvatar): ?>
                        <img class="avatar avatar--sm avatar--img" src="<?= e($myAvatar) ?>" alt="">
                    <?php else: ?>
                        <span class="avatar avatar--sm" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $me['username'], 0, 1))) ?></span>
                    <?php endif; ?>
                    <span class="nav__username"><?= e($me['username']) ?></span>
                </a>
                <form method="post" action="/logout" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('nav.logout')) ?></button>
                </form>
            <?php else: ?>
                <a href="/login" class="btn btn--ghost btn--sm"><?= e(t('nav.login')) ?></a>
                <a href="/register" class="btn btn--primary btn--sm"><?= e(t('nav.register')) ?></a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main id="main" class="main">
    <?php if ($flashes): ?>
        <div class="container flashes" aria-live="polite">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert--<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>">
                    <span><?= e($f['message']) ?></span>
                    <button type="button" class="alert__close" data-dismiss aria-label="<?= e(t('common.close')) ?>">&times;</button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?= $content ?>
</main>

<footer class="footer">
    <div class="container footer__inner">
        <div class="footer__brand">
            <img class="footer__logo" src="<?= e(asset('img/logo.webp')) ?>" alt="" width="120" height="60" loading="lazy">
            <div>
                <strong>Sword &amp; Magic</strong>
                <p><?= e(t('footer.tagline')) ?></p>
            </div>
        </div>
        <ul class="footer__links">
            <?php foreach (Config::get('links', []) as $name => $href): ?>
                <li><a href="<?= e($href) ?>" rel="noopener" target="_blank"><?= e(t('links.' . $name)) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <p class="footer__copy">&copy; <?= date('Y') ?> Sword &amp; Magic. <?= e(t('footer.rights')) ?></p>
    </div>
</footer>
</body>
</html>
