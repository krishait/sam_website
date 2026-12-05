<?php
declare(strict_types=1);

use Sam\Core\Config;
use Sam\Core\Csrf;
use Sam\Core\Lang;
use Sam\Core\View;

/** HTML-escape. The only way user data may reach a template. */
function e(mixed $value): string
{
    if ($value instanceof \Sam\Core\Html) {
        return (string) $value; // site-built markup (ltime, tz_label), already escaped
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The site's time zone (config app.timezone): days, weeks, resets, schedules are counted in it. */
function app_tz(): \DateTimeZone
{
    static $tz = null;
    return $tz ??= new \DateTimeZone(date_default_timezone_get());
}

/**
 * A moment for the page: <time datetime="ISO" data-local="FORMAT">server-formatted text</time>. app.js shows it in the
 * visitor's own time zone and language (Intl); without JS the server time stays. $v: unix time, a DB date string or
 * a DateTimeInterface; FORMAT uses the PHP letters d m Y H i (D = weekday). Empty / invalid → "—".
 */
function ltime(int|string|\DateTimeInterface|null $v, string $format = 'd.m.Y H:i'): \Sam\Core\Html
{
    $ts = match (true) {
        $v instanceof \DateTimeInterface => $v->getTimestamp(),
        is_int($v) => $v,
        is_string($v) && $v !== '' => ctype_digit($v) ? (int) $v : (strtotime($v) ?: 0),
        default => 0,
    };
    if ($ts <= 0) {
        return new \Sam\Core\Html('—');
    }
    $d = (new \DateTimeImmutable('@' . $ts))->setTimezone(app_tz());
    return new \Sam\Core\Html('<time datetime="' . e($d->format(DATE_ATOM)) . '" data-local="' . e($format) . '">' . e($d->format($format)) . '</time>');
}

/** The visitor's time zone name (app.js, Intl), «за часом сервера» without JS. */
/** A date as plain text in site time, for attributes (title="…") where ltime()'s <time> markup cannot go. */
function ltime_text(int|string|null $v, string $format = 'd.m.Y H:i'): string
{
    $ts = is_int($v) ? $v : (is_string($v) && $v !== '' ? (ctype_digit($v) ? (int) $v : (strtotime($v) ?: 0)) : 0);
    return $ts > 0 ? (new \DateTimeImmutable('@' . $ts))->setTimezone(app_tz())->format($format) : '—';
}

function tz_label(): \Sam\Core\Html
{
    return new \Sam\Core\Html('<span class="tz" data-tz>' . e(t('time.server')) . '</span>');
}

/**
 * t() for a line that carries markup params (ltime(), tz_label()): the text is escaped, the Html params are put in
 * as they are. A ":tz" in the line without a tz param gets tz_label(). Returns HTML.
 */
function t_html(string $key, array $params = []): string
{
    if (!isset($params['tz']) && str_contains(Lang::get($key), ':tz')) {
        $params['tz'] = tz_label();
    }
    $html = [];
    foreach ($params as $name => $value) {
        if ($value instanceof \Sam\Core\Html) {
            $token = "\u{E000}" . count($html) . "\u{E001}";
            $html[$token] = (string) $value;
            $params[$name] = $token;
        }
    }
    return strtr(e(t($key, $params)), $html);
}

function t(string $key, array $params = []): string
{
    return Lang::get($key, $params);
}

function csrf_field(): string
{
    return Csrf::field();
}

function csrf_token(): string
{
    return Csrf::token();
}

function url(string $path = '/'): string
{
    return rtrim((string) Config::get('app.url', ''), '/') . '/' . ltrim($path, '/');
}

/**
 * Absolute URL on the domain the visitor is on, when it is one of the site's own domains (app.url plus
 * config 'app.domains' => ['snmo.fun', 'www.snmo.fun', 'other.example']), else on app.url. For sign-in callbacks
 * (Google): the browser comes back to the domain it started on, where its session (and the OAuth state) lives.
 * The Host header is never trusted beyond that list.
 */
function url_here(string $path = '/'): string
{
    $req = \Sam\Core\Request::current();
    $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '');
    $base = (string) Config::get('app.url', '');
    $allowed = array_map('strtolower', array_filter(array_merge([(string) parse_url($base, PHP_URL_HOST)], (array) Config::get('app.domains', []))));
    if ($req !== null && $host !== '' && in_array($host, $allowed, true)) {
        return ($req->isSecure() || parse_url($base, PHP_URL_SCHEME) === 'https' ? 'https' : 'http') . '://' . $host . '/' . ltrim($path, '/');
    }
    return url($path);
}

/** Asset URL with a version suffix so browsers pick up changes. */
function asset(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function render(string $template, array $data = [], int $status = 200): void
{
    http_response_code($status);
    echo View::render($template, $data);
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
}

/**
 * Site opened from the game client (in-game webview on Android, Edge window on PC):
 * compact layout with the game tabs (templates/layout.php). Turned on by /game/sso.
 */
function game_mode(): bool
{
    return ($_COOKIE['sam3_game'] ?? '') === '1'
        || str_contains((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'SAMGame/');
}

/** In-game webview on Android (user agent suffix " SAMGame/1"): game mode can not be switched off there. */
function game_mode_by_ua(): bool
{
    return str_contains((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'SAMGame/');
}

/** Back to the normal site (link on the in-game cabinet for people who got there not from the game). */
function clear_game_mode(): void
{
    setcookie('sam3_game', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => \Sam\Core\Request::current()?->isSecure() ?? false,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE['sam3_game']);
}

function set_game_mode(): void
{
    setcookie('sam3_game', '1', [
        'expires' => time() + 86400 * 365,
        'path' => '/',
        'secure' => \Sam\Core\Request::current()?->isSecure() ?? false,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['sam3_game'] = '1';
}

/** Redirects only to local paths, so ?next=https://evil can never be used. */
function redirect(string $path): never
{
    if (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
        $path = '/';
    }
    // Reward blocks live on «Бонуси» (/bonuses; in the game /game/bonuses): old cabinet anchors and claims go there.
    if (preg_match('~^/cabinet(#(?:cases|pass|mod-reward|comeback|launch|launch-rewards|server-bonus|birthday|server-goals|holiday|promos))$~', $path, $m)) {
        $path = '/bonuses' . $m[1];
    }
    if (game_mode() && preg_match('~^/bonuses(#[a-z\-]+)?$~', $path, $m)) {
        $path = '/game/bonuses' . ($m[1] ?? '');
    }
    header('Location: ' . $path, true, 303);
    exit;
}

/** Redirect to a payment / login provider. Only https URLs on the hosts listed below (or local paths). */
function redirect_external(string $url): never
{
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
        redirect($url);
    }
    $host = parse_url($url, PHP_URL_HOST);
    $allowed = ['www.paypal.com', 'www.sandbox.paypal.com', 'accounts.google.com', 'oauth.telegram.org',
        // the site's own domains (the Telegram relay goes through the main one)
        (string) parse_url((string) Config::get('app.url', ''), PHP_URL_HOST), strtolower((string) Config::get('social.telegram.domain', '')), ...array_map('strtolower', (array) Config::get('app.domains', []))];
    if (parse_url($url, PHP_URL_SCHEME) !== 'https' || !in_array($host, $allowed, true)) {
        throw new \RuntimeException('Refusing redirect to ' . $host);
    }
    header('Location: ' . $url, true, 303);
    exit;
}

/** "G-Coins" or "B-Coins · <server name>" - one naming everywhere on the site. */
function currency_label(string $currency): string
{
    if ($currency === 'goldcoins') {
        return 'GC';
    }
    // the common B-Coins: plain BC; a new server's wallet 'srv:<id>': BC · its name; an old per-server balance: Old BC (coinsN)
    if ($currency === \Sam\Domain\Servers::common()) {
        return 'BC';
    }
    if (($n = \Sam\Domain\Servers::walletServer($currency)) !== null) {
        return 'BC · ' . (Config::get('servers.' . $n) ?? t('cabinet.server_n', ['n' => $n]));
    }
    if ($currency === 'coins' || preg_match('/^coins\d+$/', $currency)) {
        return t('srv.legacy_col', ['col' => $currency]);
    }
    return t('currency.' . $currency);
}

function number(int|float|null $n): string
{
    return number_format((float) ($n ?? 0), 0, ',', ' ');
}

/** Short number for tight places: 950, 1,2k, 15k, 1,2M (decimal mark and suffixes from the language). */
function number_short(int $n): string
{
    $dec = t('num.decimal');
    $fmt = static fn (float $v, string $suffix): string => ($v < 10 ? str_replace('.', $dec, rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.')) : (string) (int) floor($v)) . $suffix;
    return match (true) {
        $n >= 1_000_000 => $fmt($n / 1_000_000, t('num.m')),
        $n >= 1_000 => $fmt($n / 1_000, t('num.k')),
        default => (string) $n,
    };
}

/** "just now", "5 min ago", "3 h ago", "2 d ago", then the date (short units: no plural forms needed in uk/ru). */
function ago(int $seconds): string
{
    return match (true) {
        $seconds < 60 => t('time.just_now'),
        $seconds < 3600 => t('time.min_ago', ['n' => intdiv($seconds, 60)]),
        $seconds < 86400 => t('time.hours_ago', ['n' => intdiv($seconds, 3600)]),
        $seconds < 30 * 86400 => t('time.days_ago', ['n' => intdiv($seconds, 86400)]),
        default => date('d.m.Y', time() - $seconds),
    };
}

/**
 * Page links: ‹ 1 … 4 5 [6] 7 8 … 20 › (first, last, current ±2). $url(int $page) builds each link;
 * $attrs is added to every link (e.g. data-avatar-nav). Empty when there is one page.
 */
function pager(int $page, int $pages, callable $url, string $attrs = ''): string
{
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($pages, $page));
    $show = array_unique(array_filter([1, $pages, ...range(max(1, $page - 2), min($pages, $page + 2))]));
    sort($show);
    foreach ($show as $i => $p) { // an ellipsis never hides just one page: show that page instead
        if ($i > 0 && $p - $show[$i - 1] === 2) {
            $show[] = $p - 1;
        }
    }
    sort($show);
    $link = static fn (int $p, string $label, string $class = '', string $aria = '') =>
        '<a class="pager__page ' . $class . '" href="' . e($url($p)) . '" ' . $attrs . ($aria !== '' ? ' aria-label="' . e($aria) . '"' : '')
        . ($p === $page && $class === 'is-active' ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    $html = $page > 1 ? $link($page - 1, '&lsaquo;', 'pager__arrow', t('pager.prev')) : '';
    $prev = 0;
    foreach ($show as $p) {
        if ($p - $prev > 1) {
            $html .= '<span class="pager__gap" aria-hidden="true">&hellip;</span>';
        }
        $html .= $link($p, (string) $p, $p === $page ? 'is-active' : '');
        $prev = $p;
    }
    $html .= $page < $pages ? $link($page + 1, '&rsaquo;', 'pager__arrow', t('pager.next')) : '';
    return '<nav class="pager" aria-label="' . e(t('shop.pages')) . '">' . $html . '</nav>';
}

/**
 * Display names for logins stored as text (news, guides, gallery authors): realName when set, else the login.
 * Call with every login of a list first (one query), then person() per row.
 * @param list<string> $logins
 * @return array<string, array{id: int, name: string}> lower-case login => person
 */
function people(array $logins): array
{
    static $cache = [];
    $missing = array_values(array_unique(array_filter(array_map(static fn ($l) => mb_strtolower(trim((string) $l)), $logins),
        static fn ($l) => $l !== '' && !array_key_exists($l, $cache))));
    if ($missing) {
        foreach ($missing as $l) {
            $cache[$l] = null;
        }
        $in = implode(',', array_fill(0, count($missing), '?'));
        foreach (\Sam\Core\Db::get()->all("SELECT id, username, realName FROM user WHERE username IN ($in)", $missing) as $u) {
            $cache[mb_strtolower((string) $u['username'])] = ['id' => (int) $u['id'], 'name' => (string) ($u['realName'] ?: $u['username'])];
        }
    }
    return array_filter($cache);
}

/** @return array{id: int, name: string} the account behind a stored login (id 0 when there is none) */
function person(string $login): array
{
    $key = mb_strtolower(trim($login));
    return people([$login])[$key] ?? ['id' => 0, 'name' => $login];
}

/** A player's name that opens their mini profile (rating, comments, chat, authors). */
function profile_link(int $userId, string $name, string $class = ''): string
{
    if ($userId <= 0) {
        return '<span class="' . e($class) . '">' . e($name) . '</span>';
    }
    return '<a class="profile-link ' . e($class) . '" href="/u/' . $userId . '" data-profile>' . e($name) . '</a>';
}

/**
 * Comment text. The old site stored comments as editor HTML ("<p>Hi</p>"): those go through the same whitelist
 * as news (scripts, styles and event handlers removed). Plain text is shown like chat text.
 */
function comment_html(string $text): string
{
    if (preg_match('~</?(p|br|b|strong|i|em|u|s|a|span|div|ul|ol|li|blockquote|img|h[2-6])\b[^>]*>~i', $text)) {
        return \Sam\Security\HtmlSanitizer::clean($text);
    }
    return chat_text($text);
}

/** Chat / comment text: escaped, line breaks kept, http(s) links clickable (rel=nofollow). */
function chat_text(string $text): string
{
    $html = nl2br(e($text), false);
    return (string) preg_replace_callback(
        '~\bhttps?://[^\s<>"\']{2,300}~i',
        static function (array $m): string {
            $url = rtrim($m[0], '.,:!?)');
            $tail = substr($m[0], strlen($url));
            return '<a href="' . $url . '" target="_blank" rel="nofollow noopener ugc">' . $url . '</a>' . $tail;
        },
        $html
    );
}

/**
 * Sends the Content-Security-Policy. Pages with admin-written content (guides, gallery) widen single directives,
 * e.g. csp_header(['img-src' => "'self' data: https:", 'frame-src' => 'https://www.youtube-nocookie.com']).
 */
function csp_header(array $extra = []): void
{
    $policy = array_merge([
        'default-src' => "'self'",
        'img-src' => "'self' data:",
        'style-src' => "'self' https://fonts.googleapis.com",
        'font-src' => 'https://fonts.gstatic.com',
        'script-src' => "'self'",
        'form-action' => "'self' https://www.paypal.com https://www.sandbox.paypal.com",
        'frame-ancestors' => "'none'",
        'base-uri' => "'self'",
    ], $extra);
    $parts = [];
    foreach ($policy as $k => $v) {
        $parts[] = $k . ' ' . $v;
    }
    header('Content-Security-Policy: ' . implode('; ', $parts));
}

/** Coin picture for a currency (goldcoins = G-Coins, coins/coinsN = B-Coins). */
function currency_icon(string $currency): string
{
    // B-Coins: the blue coin (img/ui/coins_b.webp, the same picture in the top bar and on every page)
    return asset($currency === 'goldcoins' ? 'img/ui/gold.webp' : 'img/ui/coins_b.webp');
}

/** Reward type select of the admin forms: none, G-Coins, B-Coins of each server, premium, item. */
function reward_options(): array
{
    return \Sam\Domain\BattlePass::rewardOptions();
}

/** Symbol of a reward without its own picture: coins (G-Coins or B-Coins), premium, item. */
function reward_symbol(array $r): string
{
    if (\Sam\Domain\BattlePass::isCoins((string) ($r['type'] ?? ''))) { // the coin of that currency, as in the top bar
        return coin_img((string) \Sam\Domain\BattlePass::rewardCurrency((string) $r['type']), 28, 'coin--reward');
    }
    return ['premium' => '&#9813;', 'item' => '&#127873;'][$r['type'] ?? ''] ?? '?';
}

/** Coin picture for an item price: G-Coins only when the item can be bought with nothing else. */
function price_icon(string $allowedCurrencies): string
{
    $list = array_values(array_filter(array_map('trim', explode(',', $allowedCurrencies))));
    return currency_icon($list === ['goldcoins'] ? 'goldcoins' : 'coins');
}

/**
 * Character name for display. The role export leaves names it cannot convert empty (fancy Unicode); until the name
 * comes from IWEB (cron/sync_characters.php) the character shows as #id.
 */
/** Short guild tag of a character linking to its guild page ('' when not in a guild). */
function guild_tag(int $cluster, string $roleId): string
{
    $g = \Sam\Domain\Guilds::ofRole($cluster, $roleId);
    if ($g === null) {
        return '';
    }
    $short = mb_strlen($g['name']) > 14 ? mb_substr($g['name'], 0, 13) . '…' : $g['name'];
    return '<a class="guild-tag guild-c--' . $g['color'] . '" href="/guild/' . $cluster . '/' . e($g['id']) . '" title="' . e(t('guild.tag_title', ['name' => $g['name']])) . '">' . e($short) . '</a>';
}

function char_name(array $c): string
{
    $name = trim((string) ($c['HostPlayerName'] ?? ''));
    if ($name === '') {
        $name = trim((string) ($c['CharacterName'] ?? ''));
    }
    return $name !== '' ? $name : '#' . (string) ($c['CharacterId'] ?? '?');
}

/**
 * Tooltip text of a game item (GameItems::find): name, quality and, for equipment, the base stats of its template
 * from data_base.bytes, plus the soul in that slot (listroleequipsoul). Enhancement of the player's own copy is not
 * known: no db list has it.
 */
function item_tip(array $it): string
{
    $lines = [$it['name'] . ' (' . t('rarity.' . $it['rarity']) . ')'];
    $s = $it['stats'] ?? null;
    if (is_array($s)) {
        $add = static function (string $key, string $value) use (&$lines): void {
            $lines[] = t('gear.' . $key) . ': ' . $value;
        };
        if ((int) $s['rl'] > 1) {
            $add('req_level', (string) $s['rl']);
        }
        if ((int) $s['dmax'] > 0) {
            $add('damage', number((int) $s['dmin']) . '–' . number((int) $s['dmax']));
        }
        foreach (['hp', 'mp', 'def', 'hit', 'dodge', 'fp'] as $k) {
            if ((int) $s[$k] > 0) {
                $add($k, number((int) $s[$k]));
            }
        }
        if ((int) $s['gems'] > 0) {
            $add('gems', (string) $s['gems']);
        }
        if (($s['suit_name'] ?? '') !== '') {
            $add('suit', (string) $s['suit_name']);
        }
    }
    if (!empty($it['soul'])) {
        $lines[] = t('gear.soul', ['name' => $it['soul']['name'], 'stars' => $it['soul']['stars'], 'level' => $it['soul']['level']]);
    }
    return implode("\n", $lines);
}

/**
 * Time left for every timer on the site: "6 дн 13:15:49" / "6d 13:15:49" / "13:15:49" (days in the page language,
 * time.days_fmt). countdown() wraps it for app.js, which keeps counting down in the same format (the format comes
 * from <html data-days-fmt>).
 */
function duration_text(int $seconds): string
{
    $s = max(0, $seconds);
    $hms = sprintf('%02d:%02d:%02d', intdiv($s % 86400, 3600), intdiv($s % 3600, 60), $s % 60);
    $d = intdiv($s, 86400);
    return $d > 0 ? t('time.days_fmt', ['n' => $d]) . ' ' . $hms : $hms;
}

/** A live countdown: <strong data-countdown="seconds">6 дн 13:15:49</strong>. */
function countdown(int $seconds, string $class = ''): \Sam\Core\Html
{
    $seconds = max(0, $seconds);
    return new \Sam\Core\Html('<strong' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' data-countdown="' . $seconds . '">' . e(duration_text($seconds)) . '</strong>');
}

/** Premium time left for the cabinet: «10 дн», under a day «5 год», no end date «Преміум». */
function premium_left(?string $until): string
{
    $ts = $until !== null && $until !== '' ? strtotime($until) : false;
    if ($ts === false) {
        return t('cabinet.premium');
    }
    $left = max(0, $ts - time());
    return $left >= 86400 ? t('time.days_fmt', ['n' => intdiv($left, 86400)]) : t('time.hours_fmt', ['n' => max(1, (int) ceil($left / 3600))]);
}

/**
 * Where the back button of a page opened from the cabinet or the rating leads: [href, label]. ?from=cabinet (the cabinet
 * buttons add it) is remembered for this page in the session, so it survives tabs and form redirects; ?from=rating or
 * coming from /rating switches back. Only these two places, nothing taken from the URL as an address.
 */
/**
 * «← Назад» of a page you can reach from several places: [href, label]. Only two known origins, never a URL from the
 * request (no open redirect): «Бонуси» (/bonuses, in the game /game/bonuses) or «Кабінет» (/cabinet). The origin comes
 * from ?from=bonuses|cabinet or the same-site referrer and is kept in the session for this page, so the page's own
 * forms (POST → back to the page) keep it; else $default.
 */
function back_to(string $page, string $default = 'bonuses'): array
{
    $key = 'back_to.' . $page;
    $from = (string) ($_GET['from'] ?? '');
    if (!in_array($from, ['bonuses', 'cabinet'], true)) {
        $from = '';
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string) parse_url($ref, PHP_URL_HOST);
        if ($ref !== '' && strcasecmp($host, (string) parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0) {
            $path = rtrim((string) parse_url($ref, PHP_URL_PATH), '/');
            $from = match (true) {
                $path === '/bonuses' || $path === '/game/bonuses' => 'bonuses',
                $path === '/cabinet' || $path === '/game/cabinet' => 'cabinet',
                default => '',
            };
        }
    }
    if ($from !== '') {
        \Sam\Core\Session::put($key, $from);
    }
    $to = \Sam\Core\Session::get($key) ?: $default;
    return $to === 'cabinet' ? ['/cabinet', t('nav.cabinet')] : [game_mode() ? '/game/bonuses' : '/bonuses', t('nav.bonuses')];
}
function back_link(string $page): array
{
    $key = 'back.' . $page;
    $from = (string) ($_GET['from'] ?? '');
    $ref = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    if ($from === 'cabinet') {
        \Sam\Core\Session::put($key, 'cabinet');
    } elseif ($from === 'rating' || str_starts_with($ref, '/rating')) {
        \Sam\Core\Session::forget($key);
    }
    return \Sam\Core\Session::get($key) === 'cabinet' ? ['/cabinet', t('cabinet.title')] : ['/rating', t('rating.title')];
}
/** GC for G-Coins, BC for B-Coins of any server (prices and the navbar). */
function currency_short(string $currency): string
{
    return $currency === 'goldcoins' ? 'GC' : 'BC';
}

/** The coin icon of a currency: G-Coins gold with a crown, B-Coins a blue-tinted stack (coin--b), with its name. */
function coin_img(string $currency, int $size = 16, string $extra = ''): string
{
    $b = $currency !== 'goldcoins';
    return '<img class="coin ' . ($b ? 'coin--b' : 'coin--g') . ($extra !== '' ? ' ' . e($extra) : '') . '" src="' . e(currency_icon($currency)) . '" alt="'
        . e(currency_short($currency)) . '" title="' . e(currency_label($currency)) . '" width="' . $size . '" height="' . $size . '">';
}

/** A price with its coin and the GC / BC tag: 120 [icon] GC. */
function price_html(int $amount, string $currency): string
{
    return '<span class="price-tag">' . e(number($amount)) . coin_img($currency) . '<small class="cur-tag cur-tag--' . (currency_short($currency) === 'GC' ? 'g' : 'b') . '">'
        . currency_short($currency) . '</small></span>';
}
/**
 * Shop / inventory pages fixed on the screen: on computers the usual pager as a column on the right edge, on phones a
 * bar above the bottom tabs with ‹  [3 / 12 ▾]  › (the list picks any page). Links go to the top of the items (#items).
 */
function pager_dock(int $page, int $pages, callable $url): string
{
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($pages, $page));
    $to = static fn (int $p): string => $url($p) . '#items';
    $opts = '';
    for ($p = 1; $p <= $pages; $p++) {
        $opts .= '<option value="' . e($to($p)) . '"' . ($p === $page ? ' selected' : '') . '>' . $p . ' / ' . $pages . '</option>';
    }
    $arrow = static fn (int $p, string $label, string $aria, bool $on) => $on
        ? '<a class="page-dock__arrow" href="' . e($to($p)) . '" aria-label="' . e($aria) . '">' . $label . '</a>'
        : '<span class="page-dock__arrow is-off" aria-hidden="true">' . $label . '</span>';
    return '<div class="page-dock">' . pager($page, $pages, $to)
        . '<nav class="page-dock__m" aria-label="' . e(t('shop.pages')) . '">' . $arrow($page - 1, '&lsaquo;', t('pager.prev'), $page > 1)
        . '<label class="page-dock__pick"><span class="sr-only">' . e(t('shop.pages')) . '</span><select class="input input--select" data-nav-select>' . $opts . '</select></label>'
        . $arrow($page + 1, '&rsaquo;', t('pager.next'), $page < $pages) . '</nav></div>';
}
/**
 * Shop / inventory: the player may turn the groups (sub-categories) off; then a shop shows all its items and the
 * inventory everything at once. Kept in a cookie per page (sam_nogrp_shop / sam_nogrp_inventory).
 */
function groups_off(string $scope): bool
{
    return ($_COOKIE['sam_nogrp_' . $scope] ?? '') === '1';
}

/** The switch above the category menu: turns the groups on / off and comes back to the page (without a group). */
function groups_switch(string $scope, string $back): string
{
    $off = groups_off($scope);
    $href = '/prefs/groups?' . http_build_query(['scope' => $scope, 'on' => $off ? '1' : '0', 'back' => $back]);
    return '<a class="grp-switch' . ($off ? '' : ' is-on') . '" href="' . e($href) . '" rel="nofollow" role="switch" aria-checked="' . ($off ? 'false' : 'true') . '" title="'
        . e(t($off ? 'grp.switch_on' : 'grp.switch_off')) . '"><span class="grp-switch__track" aria-hidden="true"></span>' . e(t('grp.switch')) . '</a>';
}
/**
 * Inventory: how the items are split — 'grp' by sub-category (ShopGroups), 'shop' by the shop they are sold in
 * (ShopCategories), 'none' = everything at once. The player's choice (sam_inv_by cookie); an older «sub-categories off»
 * (sam_nogrp_inventory) means 'none'.
 */
function inventory_split(): string
{
    $by = (string) ($_COOKIE['sam_inv_by'] ?? '');
    return in_array($by, ['grp', 'shop', 'none'], true) ? $by : (groups_off('inventory') ? 'none' : 'grp');
}

/** The three-way switch above the inventory menu (Підкатегорії · Магазини · Усе); keeps the search. */
function inventory_split_switch(string $q): string
{
    $cur = inventory_split();
    $back = '/inventory' . ($q !== '' ? '?' . http_build_query(['q' => $q]) : '');
    $out = '<span class="inv-split" role="group" aria-label="' . e(t('invsplit.label')) . '">';
    foreach (['grp' => ['invsplit.grp', '&#128450;'], 'shop' => ['invsplit.shop', '&#127978;'], 'none' => ['invsplit.none', '&#9776;']] as $by => [$key, $icon]) {
        $out .= '<a class="inv-split__opt' . ($by === $cur ? ' is-active' : '') . '" href="' . e('/prefs/inventory?' . http_build_query(['by' => $by, 'back' => $back]))
            . '" rel="nofollow" title="' . e(t($key)) . '"' . ($by === $cur ? ' aria-current="true"' : '') . '><span class="inv-split__i" aria-hidden="true">' . $icon . '</span><span class="inv-split__t">' . e(t($key)) . '</span></a>';
    }
    return $out . '</span>';
}