<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Shop settings from admin → Shop, saved in storage/data/shop.json (default: config.php shop.per_page).
 * per_page = item slots on one page of the shop and of the inventory.
 * view / views = how the items are shown (grid: cards, list: one row per item, compact: small cards): the view a new
 * visitor gets and the ones players may switch to (only one allowed = no switch, everybody sees that one).
 */
final class ShopSettings
{
    public const PER_PAGE_MIN = 12;
    public const PER_PAGE_MAX = 120;
    public const VIEWS = ['grid', 'list', 'compact'];

    private static ?array $data = null;

    public static function perPage(): int
    {
        return self::clamp((int) (self::data()['per_page'] ?? Config::get('shop.per_page', 48)));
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