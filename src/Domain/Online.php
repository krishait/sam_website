<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Game\Iweb;

/**
 * Players online for the home page.
 *
 * cron/online.php asks every server (IWEB AllLineRoleNum, read-only) every 5 minutes and keeps the last counts
 * and today's peak in storage/cache/online.json. Pages only read that file, so a slow or dead game server
 * never delays a page. The game gives counts only (no list of who is online), so "today" is the peak of
 * players online at the same time, summed over all servers.
 */
final class Online
{
    /** Counts older than this are not shown (cron stopped). */
    private const FRESH_SECONDS = 1200;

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
                $data['servers'][(string) $id] = ['n' => $n, 'at' => $now];
            } else {
                // No answer: hidden on the page until it answers again.
                unset($data['servers'][(string) $id]);
            }
        }
        if (array_filter($counts, static fn ($n) => $n !== null) !== [] && $total >= (int) $data['peak']) {
            $data['peak'] = $total;
            $data['peak_at'] = $now;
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
     * For the page: fresh counts per server (unreachable or stale servers left out) and today's peak.
     * @return array{servers: list<array{name: string, n: int}>, peak: ?int}
     */
    public static function widget(): array
    {
        $data = self::load();
        $servers = [];
        foreach (self::servers() as $id => $name) {
            $s = $data['servers'][(string) $id] ?? null;
            if (is_array($s) && time() - (int) ($s['at'] ?? 0) <= self::FRESH_SECONDS) {
                $servers[] = ['name' => $name, 'n' => (int) $s['n']];
            }
        }
        $peak = ($data['date'] ?? '') === date('Y-m-d') && (int) ($data['peak_at'] ?? 0) > 0 ? (int) $data['peak'] : null;
        return ['servers' => $servers, 'peak' => $peak];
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
