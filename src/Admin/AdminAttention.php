<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Db;

/**
 * What waits for the staff, by admin section: the counters next to the admin menu items, their groups and the top bar's
 * «Адмінка». Each count is one small query, cached for a minute (storage/cache/admin_attention.json); a missing table
 * (its SQL not run yet) counts as 0. A moderator sees only the sections they may open.
 */
final class AdminAttention
{
    private const TTL = 60;

    /** href => [who may see it (as in the admin menu), query] */
    private const SOURCES = [
        '/admin/deliveries' => ['admin', "SELECT COUNT(*) FROM transaction_logs WHERE action_type = 'send_to_char'
            AND ((server_response = 'pending' AND transaction_date < NOW() - INTERVAL 5 MINUTE) OR server_response LIKE 'uncertain %')"],
        '/admin/social' => ['social', "SELECT COUNT(*) FROM social_posts WHERE status = 'pending'"],
        '/admin/elections' => ['admin', "SELECT COUNT(*) FROM election_candidates WHERE status = 'pending'"],
        '/admin/contests' => ['contests', 'SELECT COUNT(*) FROM contest_weeks WHERE delivered_at IS NULL'],
        '/admin/site#chat-support' => ['admin', null], // ChatSupport::unread()
    ];

    /** @var array<string, int>|null */
    private static ?array $all = null;

    /** Counts this staff member should see: href => n (only the ones above 0). @return array<string, int> */
    public static function forMe(): array
    {
        $user = Auth::user();
        $type = (int) ($user['usertype'] ?? 0);
        if (!in_array($type, [2, 4], true)) {
            return [];
        }
        $out = [];
        foreach (self::all() as $href => $n) {
            $who = self::SOURCES[$href][0] ?? 'admin';
            if ($n > 0 && ($type === 2 || ($who !== 'admin' && self::may($who)))) {
                $out[$href] = $n;
            }
        }
        return $out;
    }

    public static function total(): int
    {
        return array_sum(self::forMe());
    }

    /** @return array<string, int> */
    private static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $file = BASE_PATH . '/storage/cache/admin_attention.json';
        $c = json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && (int) ($c['at'] ?? 0) > time() - self::TTL && is_array($c['n'] ?? null)) {
            return self::$all = array_map('intval', $c['n']);
        }
        $n = [];
        foreach (self::SOURCES as $href => [, $sql]) {
            try {
                $n[$href] = $sql === null ? \Sam\Domain\ChatSupport::unread() : (int) Db::get()->value($sql);
            } catch (\Throwable $e) {
                $n[$href] = 0; // the feature's table is not there yet
            }
        }
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            @file_put_contents($file, json_encode(['at' => time(), 'n' => $n]), LOCK_EX);
        }
        return self::$all = $n;
    }

    /** Drop the cached counts (after an action that changes one). */
    public static function refresh(): void
    {
        self::$all = null;
        @unlink(BASE_PATH . '/storage/cache/admin_attention.json');
    }

    private static function may(string $section): bool
    {
        try {
            return ModPerms::allowed($section);
        } catch (\LogicException $e) {
            return false;
        }
    }
}
