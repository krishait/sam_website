<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Shop settings from admin → Shop, saved in storage/data/shop.json (default: config.php shop.per_page).
 * per_page = item slots on one page of the shop and of the inventory on computers; per_page_mobile the same on phones
 * (told by the browser's user agent; not set = the same as per_page).
 * view / views = how the items are shown (grid: cards, list: one row per item, compact: small cards): the view a new
 * visitor gets and the ones players may switch to (only one allowed = no switch, everybody sees that one).
 */
final class ShopSettings
{
    public const PER_PAGE_MIN = 12;
    public const PER_PAGE_MAX = 120;
    public const PER_PAGE_MOBILE_MIN = 6;
    public const VIEWS = ['grid', 'list', 'compact'];

    private static ?array $data = null;

    public static function perPage(): int
    {
        return self::clamp((int) (self::data()['per_page'] ?? Config::get('shop.per_page', 48)));
    }

    public static function perPageMobile(): int
    {
        $n = self::data()['per_page_mobile'] ?? null;
        return $n === null ? self::perPage() : max(self::PER_PAGE_MOBILE_MIN, min(self::PER_PAGE_MAX, (int) $n));
    }

    /** Items per page for this visitor: the phone number on a phone, else the computer one. */
    public static function perPageNow(): int
    {
        $phone = self::isPhone();
        return self::fitRows($phone ? self::perPageMobile() : self::perPage(), self::columns(), $phone ? self::PER_PAGE_MOBILE_MIN : self::PER_PAGE_MIN);
    }

    /**
     * The admin's number turned into full rows of the grid the visitor sees: rounded down to a multiple of the columns,
     * or up when that would go below the minimum (and never less than one row). 48 on 5 columns = 45, on 7 = 42.
     */
    public static function fitRows(int $n, int $cols, int $min): int
    {
        if ($cols <= 1) {
            return $n;
        }
        $down = intdiv($n, $cols) * $cols;
        return $down >= max($min, $cols) ? $down : (int) (ceil(max($n, $min) / $cols) * $cols);
    }

    /** Columns of the item grid in the visitor's browser (sam_cols cookie set by the page script; 0 = not known yet). */
    public static function columns(): int
    {
        $c = (int) ($_COOKIE['sam_cols'] ?? 0);
        return $c >= 1 && $c <= 16 ? $c : 0;
    }

    /**
     * A phone: the screen width the page script keeps in the sam_vw cookie (p = narrower than 768 px, d = wider); on a
     * first visit without it, the user agent (tablets count as computers).
     */
    public static function isPhone(): bool
    {
        $vw = (string) ($_COOKIE['sam_vw'] ?? '');
        if ($vw === 'p' || $vw === 'd') {
            return $vw === 'p';
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return (bool) preg_match('/iPhone|iPod|Windows Phone|Android.*Mobile|Mobile.*Firefox|Opera Mini|IEMobile|BlackBerry/i', $ua);
    }

    public static function savePerPageMobile(int $n): int
    {
        $n = max(self::PER_PAGE_MOBILE_MIN, min(self::PER_PAGE_MAX, $n));
        self::write(['per_page_mobile' => $n] + self::data());
        return $n;
    }

    /**
     * The view the page is rendered with: the player's choice (sam_view_<scope> cookie, set by the page script) when the
     * admin allows it, else the admin's default. Rendering it on the server keeps the items from jumping between views.
     */
    public static function view(string $scope): string
    {
        $v = self::views();
        $own = (string) ($_COOKIE['sam_view_' . $scope] ?? '');
        return in_array($own, $v['allowed'], true) ? $own : $v['default'];
    }

    /** @return array{default: string, allowed: list<string>} */
    public static function views(): array
    {
        $d = self::data();
        $allowed = array_values(array_intersect(self::VIEWS, (array) ($d['views'] ?? self::VIEWS)));
        $allowed = $allowed ?: ['grid'];
        $default = in_array($d['view'] ?? '', $allowed, true) ? (string) $d['view'] : $allowed[0];
        return ['default' => $default, 'allowed' => $allowed];
    }

    /** Out-of-range values are pulled into the bounds. Returns what was saved. */
    public static function savePerPage(int $n): int
    {
        $n = self::clamp($n);
        self::write(['per_page' => $n] + self::data());
        return $n;
    }

    /** The default view and the allowed ones (the default is always allowed). */
    public static function saveViews(string $default, array $allowed): array
    {
        $allowed = array_values(array_intersect(self::VIEWS, $allowed));
        $default = in_array($default, self::VIEWS, true) ? $default : 'grid';
        if (!in_array($default, $allowed, true)) {
            $allowed[] = $default;
            $allowed = array_values(array_intersect(self::VIEWS, $allowed));
        }
        self::write(['view' => $default, 'views' => $allowed] + self::data());
        return self::views();
    }

    private static function data(): array
    {
        if (self::$data === null) {
            $d = json_decode((string) @file_get_contents(self::file()), true);
            self::$data = is_array($d) ? $d : [];
        }
        return self::$data;
    }

    private static function write(array $data): void
    {
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$data = null;
    }

    private static function clamp(int $n): int
    {
        return max(self::PER_PAGE_MIN, min(self::PER_PAGE_MAX, $n));
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/shop.json';
    }
}