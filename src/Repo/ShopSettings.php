<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Shop settings from admin → Shop, saved in storage/data/shop.json (default: config.php shop.per_page).
 * per_page = item slots on one page of the shop and of the inventory.
 */
final class ShopSettings
{
    public const PER_PAGE_MIN = 12;
    public const PER_PAGE_MAX = 120;

    public static function perPage(): int
    {
        static $n = null;
        if ($n === null) {
            $saved = json_decode((string) @file_get_contents(self::file()), true);
            $n = self::clamp((int) ($saved['per_page'] ?? Config::get('shop.per_page', 48)));
        }
        return $n;
    }

    /** Out-of-range values are pulled into the bounds. Returns what was saved. */
    public static function savePerPage(int $n): int
    {
        $n = self::clamp($n);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['per_page' => $n]), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        return $n;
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
