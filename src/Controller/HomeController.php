<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Repo\UserRepo;

final class HomeController
{
    public function index(Request $request): void
    {
        // Trailer poster from YouTube's image host; the player itself loads only after a click.
        // The hero video may be a direct https URL (Admin → Налаштування сайту → Фон).
        csp_header(['img-src' => "'self' data: https://i.ytimg.com", 'frame-src' => 'https://www.youtube-nocookie.com', 'media-src' => "'self' https:"]);
        \Sam\Domain\ServerLaunch::notifyDue(30); // launch notices in case cron/launch.php does not run
        render('home', ['title' => Config::get('app.name'), 'news' => \Sam\Domain\ContentTranslate::forList('news', \Sam\Repo\NewsRepo::page(1, 3), \Sam\Core\Lang::locale())[0]]);
    }

    /** GET /status - servers and lines from the cron cache (cron/online.php); never asks the game itself. */
    public function status(Request $request): void
    {
        $online = \Sam\Domain\Online::widget();
        render('status', [
            'title' => t('status.title'),
            'online' => $online,
            'all' => \Sam\Domain\Online::servers(),
            'byId' => array_column($online['servers'], null, 'id'),
        ]);
    }

    /** GET /lang/{code}?back=/path - only switches language, nothing else. */
    public function lang(Request $request, string $code): void
    {
        if (in_array($code, Config::get('app.langs', []), true)) {
            Session::put('lang', $code);
            setcookie('sam3_lang', $code, [
                'expires' => time() + 86400 * 365,
                'path' => '/',
                'secure' => $request->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            Lang::set($code);
            if (Auth::check()) {
                UserRepo::setLang((int) Auth::id(), $code);
            }
        }
        redirect($request->query('back', '/'));
    }

    /** POST /cookies - remembers that the cookie notice was accepted (one year). */
    public function cookies(Request $request): void
    {
        setcookie('sam3_cookies', '1', [
            'expires' => time() + 86400 * 365,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        if ($request->wantsJson()) {
            json_response(['ok' => true]);
            return;
        }
        redirect($request->input('back', '/'));
    }
}
