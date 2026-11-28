<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Domain\WebPush;

/**
 * Installable site (PWA): the manifest, and web push for the bell (subscribe / unsubscribe from Settings, and the
 * newest message the service worker shows after a push). The service worker itself is the static public/sw.js.
 */
final class PwaController
{
    /** GET /manifest.webmanifest */
    public function manifest(Request $request): void
    {
        $icons = [];
        $id = \Sam\Repo\SiteIcon::id();
        $dir = \Sam\Repo\SiteBackground::DIR;
        if ($id !== '' && is_file(BASE_PATH . '/public' . $dir . "/fav_{$id}_512.png")) { // Admin → Іконка сайту (uploaded after this)
            foreach ([192, 512] as $s) {
                $icons[] = ['src' => $dir . "/fav_{$id}_{$s}.png", 'sizes' => "{$s}x{$s}", 'type' => 'image/png'];
            }
        } else {
            foreach ([192, 512] as $s) {
                $icons[] = ['src' => asset("img/pwa/icon-{$s}.png"), 'sizes' => "{$s}x{$s}", 'type' => 'image/png'];
            }
        }
        $icons[] = ['src' => asset('img/pwa/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];
        $name = (string) Config::get('app.name', 'Sword and Magic');
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => t('meta.description'),
            'lang' => \Sam\Core\Lang::locale(),
            'start_url' => '/cabinet?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#0b0d14',
            'theme_color' => '#0b0d14',
            'icons' => $icons,
            'shortcuts' => [
                ['name' => t('bcenter.title'), 'url' => '/bonuses'],
                ['name' => t('nav.shop'), 'url' => '/shop'],
                ['name' => t('nav.inventory'), 'url' => '/inventory'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** POST /push/subscribe: endpoint, p256dh, auth (from PushManager.subscribe in app.js). */
    public function subscribe(Request $request): void
    {
        header('Content-Type: application/json');
        try {
            WebPush::subscribe((int) Auth::id(), $request->input('endpoint'), $request->input('p256dh'), $request->input('auth'), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
    }

    /** POST /push/unsubscribe: endpoint. */
    public function unsubscribe(Request $request): void
    {
        WebPush::unsubscribe((int) Auth::id(), $request->input('endpoint'));
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
    }

    /** POST /push/test: a bell message for the player themself, so a push goes to every device where it is on. */
    public function test(Request $request): void
    {
        $id = (int) Auth::id();
        $n = WebPush::ready() ? (int) Db::get()->value('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$id]) : 0;
        if ($n === 0) {
            \Sam\Core\Session::flash('warn', t('push.test_none'));
        } else {
            \Sam\Domain\Notifications::notify($id, 'info', 'push.test_msg', [], '/settings#push');
            \Sam\Core\Session::flash('success', t('push.test_sent', ['n' => $n]));
        }
        redirect('/settings#push');
    }

    /** GET /push/latest: the newest unread bell message, for the notification the service worker shows. */
    public function latest(Request $request): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $row = \Sam\Domain\Notifications::ready() ? Db::get()->one(
            'SELECT message, link FROM user_notifications WHERE user_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT 1', [(int) Auth::id()]) : null;
        echo json_encode([
            'title' => (string) Config::get('app.name', 'Sword and Magic'),
            'body' => $row !== null ? (string) $row['message'] : t('push.default'),
            'url' => $row !== null && is_string($row['link']) && str_starts_with($row['link'], '/') ? $row['link'] : '/notifications',
            'icon' => asset('img/pwa/icon-192.png'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
