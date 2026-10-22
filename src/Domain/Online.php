<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Game\Iweb;

/**
 * Players online for the home page.
 *
 * cron/online.php asks every server (IWEB AllLineRoleNum, read-only) every 5 minutes and keeps the last counts
 * and today's peak in storage/cache/online.json, plus the accounts that logged in today (characters.LastLoginTime).
 * Pages only read that file, so a slow or dead game server or a slow query never delays a page. The game
 * gives counts only (no list of who is online), so "today" comes from the role export, not from IWEB.
 */
final class Online
{
    /** Counts older than this are not shown (cron stopped). */
    private const FRESH_SECONDS = 1200;

    /** LineInfo is asked for lines 1..this (the game has up to 7 line servers per cluster). */
    private const MAX_LINES = 12;

    /** Servers with an IWEB port, in the order of config 'servers': cluster id => name. */
    public static function servers(): array
    {
        $out = [];
        foreach ((array) Config::get('servers', []) as $id => $name) {
            if (Iweb::server((int) $id) !== null) {
                $out[(int) $id] = (string) $name;
            }
        }
        return $out;
    }

    /**
     * Asks every server once and saves the result.
     * @return array<int, ?int> cluster id => count (null = no answer)
     */
    public static function sample(): array
    {
        $now = time();
        $today = date('Y-m-d', $now);
        $data = self::load();
        if (($data['date'] ?? '') !== $today) {
            $data = ['date' => $today, 'peak' => 0, 'peak_at' => 0];
        }

        $counts = [];
        $total = 0;
        foreach (self::servers() as $id => $name) {
            $n = Iweb::onlineCount($id);
            $counts[$id] = $n;
            if ($n !== null) {
                $total += $n;
                $data['servers'][(string) $id] = ['n' => $n, 'at' => $now, 'lines' => self::lines($id)];
            } else {
                // No answer: hidden on the page until it answers again.
                unset($data['servers'][(string) $id]);
            }
        }
        if (array_filter($counts, static fn ($n) => $n !== null) !== [] && $total >= (int) $data['peak']) {
            $data['peak'] = $total;
            $data['peak_at'] = $now;
        }
        try {
            $data['accounts'] = self::accountsSince(strtotime('today', $now));
            $data['accounts_at'] = $now;
        } catch (\Throwable $e) {
            // DB down: keep the last number, it drops out once stale.
        }

        $file = self::file();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $file);
        }
        return $counts;
    }

    /**
     * For the page: fresh counts per server (unreachable or stale servers left out), accounts in game today
     * and today's peak of players online at once.
     * @return array{servers: list<array{id: int, name: string, n: int, lines: list<array{line: int, n: int, closed: bool}>}>, accounts: ?int, peak: ?int}
     */
    public static function widget(): array
    {
        $data = self::load();
        $servers = [];
        foreach (self::servers() as $id => $name) {
            $s = $data['servers'][(string) $id] ?? null;
            if (is_array($s) && time() - (int) ($s['at'] ?? 0) <= self::FRESH_SECONDS) {
                $servers[] = ['id' => $id, 'name' => $name, 'n' => (int) $s['n'], 'lines' => array_values((array) ($s['lines'] ?? []))];
            }
        }
        $today = ($data['date'] ?? '') === date('Y-m-d');
        $peak = $today && (int) ($data['peak_at'] ?? 0) > 0 ? (int) $data['peak'] : null;
        $fresh = time() - (int) ($data['accounts_at'] ?? 0) <= self::FRESH_SECONDS;
        $accounts = $today && $fresh && isset($data['accounts']) ? (int) $data['accounts'] : null;
        return ['servers' => $servers, 'accounts' => $accounts, 'peak' => $peak];
    }

    /**
     * Accounts with a character that logged in since $since, all servers. LastLoginTime is a varchar filled by
     * the hourly role export and the IWEB character sync: unix seconds now, older rows also milliseconds or a
     * date string. Full scan of `characters`, fine every 5 minutes; pages never run it.
     */
    public static function accountsSince(int $since): int
    {
        return (int) Db::get()->value(
            "SELECT COUNT(DISTINCT AccountID) FROM characters
             WHERE AccountID IS NOT NULL AND AccountID <> '' AND (
                 (LastLoginTime REGEXP '^[0-9]{9,10}$' AND CAST(LastLoginTime AS UNSIGNED) >= ?)
                 OR (LastLoginTime REGEXP '^[0-9]{12,13}$' AND CAST(LastLoginTime AS UNSIGNED) >= ?)
                 OR (LastLoginTime REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' AND LastLoginTime >= ?)
             )",
            [$since, $since * 1000, date('Y-m-d H:i:s', $since)]
        );
    }

    /**
     * Lines of one server (LineInfo 1, 2, ... until "invalid line"), for the status page.
     * @return list<array{line: int, n: int, closed: bool}>
     */
    private static function lines(int $clusterId): array
    {
        $out = [];
        for ($line = 1; $line <= self::MAX_LINES; $line++) {
            $info = Iweb::lineInfo($clusterId, $line);
            if (!is_array($info)) {
                break;
            }
            $out[] = ['line' => $line] + $info;
        }
        return $out;
    }

    private static function load(): array
    {
        $data = json_decode((string) @file_get_contents(self::file()), true);
        return is_array($data) ? $data : [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/cache/online.json';
    }
}
