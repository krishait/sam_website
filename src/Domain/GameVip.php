<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Game\Iweb;

/**
 * The game's own VIP level and charge total per server (IWEB QueryChargeAndVipLevel, read-only), for the cabinet.
 * Separate from the site VIP: the game counts only payments made through its own billing.
 * Each answer is cached per account and server in storage/cache/gamevip/ for a few minutes; the cabinet loads it
 * with a separate request (/cabinet/game-vip), so a slow game server never delays the page.
 */
final class GameVip
{
    private const CACHE_SECONDS = 300;
    private const CACHE_FAIL_SECONDS = 120;

    /**
     * @param list<array<string, mixed>> $characters the account's characters (ServerClusterId)
     * @return list<array{server: string, ok: bool, vip: int, charge: int}>
     */
    public static function forAccount(string $accountId, array $characters): array
    {
        $names = (array) Config::get('servers', []);
        $clusters = array_unique(array_map(static fn ($c) => (int) $c['ServerClusterId'], $characters));
        sort($clusters);
        $out = [];
        foreach ($clusters as $cluster) {
            if (Iweb::server($cluster) === null || $accountId === '') {
                continue;
            }
            $r = self::cached($cluster, $accountId);
            $out[] = ['server' => (string) ($names[$cluster] ?? $cluster), 'ok' => $r !== null, 'vip' => (int) ($r['vip'] ?? 0), 'charge' => (int) ($r['charge'] ?? 0)];
        }
        return $out;
    }

    /** @return array{charge: int, vip: int}|null */
    private static function cached(int $cluster, string $accountId): ?array
    {
        $file = BASE_PATH . '/storage/cache/gamevip/' . sha1($cluster . ':' . $accountId) . '.json';
        $c = json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && time() - (int) ($c['at'] ?? 0) < (($c['r'] ?? null) === null ? self::CACHE_FAIL_SECONDS : self::CACHE_SECONDS)) {
            return $c['r'] ?? null;
        }
        try {
            $r = Iweb::chargeAndVip($cluster, $accountId);
        } catch (\InvalidArgumentException) {
            $r = null;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @file_put_contents($file, json_encode(['at' => time(), 'r' => $r]), LOCK_EX);
        return $r;
    }
}
