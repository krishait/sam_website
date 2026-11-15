<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

/**
 * Weekly giveaway, same rules as the old site:
 *  - tickets = G-Coins bought since the giveaway started (every payment method, TopUp::ACTIONS);
 *  - only players and moderators (usertype 1 and 4, not banned) who logged in during the last 7 days take part;
 *  - winners are drawn by weight, prizes follow an arithmetic progression (1st gets the most);
 *  - the next giveaway's pool = 110% of what was bought (min 500), 1 winner per 500 coins (3..100).
 *
 * Fixes: the draw uses cumulative weights + random_int (the old one built an array with one
 * element per coin and used mt_rand), and the whole finish runs in one transaction after the
 * status is switched atomically, so two visitors can never pay the prizes twice.
 */
final class Giveaway
{
    /** Players and moderators (usertype 1, 4) who are not banned; admins (2) and frozen accounts (3) never. */
    private const ELIGIBLE = "u.usertype IN (1, 4) AND u.ban = 0
        AND u.id IN (SELECT DISTINCT user_id FROM login_history WHERE login_time >= NOW() - INTERVAL 7 DAY)";

    /** Admin → Оплата → Розіграш: off = hidden and not drawn (a giveaway that ends meanwhile is drawn once it is on again). */
    /** How many of the biggest contributions the page lists. */
    public const TOP = 10;

    public static function enabled(): bool
    {
        return (bool) \Sam\Repo\PaymentSettings::giveaway()['enabled'];
    }

    /**
     * Admin: the running giveaway's end (site time "YYYY-MM-DDTHH:MM"), prize pool and places.
     * Throws RuntimeException: none, fields.
     */
    public static function updateActive(string $end, int $pool, int $places): void
    {
        $g = self::active() ?? throw new \RuntimeException('none');
        $ts = \Sam\Repo\PaymentSettings::time($end);
        if ($ts === null || $ts <= time() || $pool < 1 || $pool > 100_000_000 || $places < 1 || $places > 500) {
            throw new \RuntimeException('fields');
        }
        // payments / giveaways use the DB server's NOW(); the site time zone is the same (config app.timezone).
        Db::get()->exec("UPDATE giveaways SET end_time = ?, prize_pool = ?, winners_count = ? WHERE id = ? AND status = 'active'",
            [date('Y-m-d H:i:s', $ts), $pool, $places, (int) $g['id']]);
    }

    public static function active(): ?array
    {
        return Db::get()->one(
            "SELECT *, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), end_time)) AS seconds_left
               FROM giveaways WHERE status = 'active' ORDER BY id DESC LIMIT 1"
        );
    }

    /** @return list<array<string, mixed>> */
    public static function lastWinners(): array
    {
        $id = Db::get()->value("SELECT id FROM giveaways WHERE status = 'completed' ORDER BY end_time DESC LIMIT 1");
        if ($id === null) {
            return [];
        }
        return Db::get()->all(
            'SELECT gw.username, gw.user_id AS id, u.userId AS account, u.realName, gw.prize_amount FROM giveaway_winners gw
               LEFT JOIN user u ON u.id = gw.user_id
              WHERE gw.giveaway_id = ? ORDER BY gw.prize_amount DESC',
            [(int) $id]
        );
    }

    /** @return list<array{id: int, username: string, account: string, realName: ?string, total: int}> */
    public static function candidates(string $since): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'username' => (string) $r['username'], 'account' => (string) $r['userId'], 'realName' => $r['realName'], 'total' => (int) $r['total']],
            Db::get()->all(
                'SELECT u.id, u.username, u.userId, u.realName, SUM(p.amount) AS total
                   FROM payments p JOIN user u ON u.id = p.user_id
                  WHERE p.created_at >= ? AND p.action IN (' . TopUp::in() . ') AND ' . self::ELIGIBLE . '
                  GROUP BY u.id HAVING total > 0 ORDER BY total DESC',
                [$since, ...TopUp::ACTIONS]
            ));
    }

    /** What the giveaway section shows for one player. */
    public static function forUser(array $giveaway, int $userId): array
    {
        $db = Db::get();
        $since = (string) $giveaway['start_time'];
        $mine = (int) $db->value(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ? AND action IN (' . TopUp::in() . ') AND created_at >= ?',
            [$userId, ...TopUp::ACTIONS, $since]
        );
        $active = $db->value('SELECT 1 FROM login_history WHERE user_id = ? AND login_time >= NOW() - INTERVAL 7 DAY LIMIT 1', [$userId]) !== null;
        $isPlayer = in_array((int) $db->value('SELECT usertype FROM user WHERE id = ?', [$userId]), [1, 4], true);

        $cands = self::candidates($since);
        $total = array_sum(array_column($cands, 'total'));
        $rank = null;
        foreach ($cands as $i => $c) {
            if ($c['id'] === $userId) {
                $rank = $i + 1;
            }
        }
        return [
            'bought' => $mine,
            'eligible' => $mine > 0 && $active && $isPlayer,
            'active' => $active,
            'chance' => ($mine > 0 && $total > 0) ? round($mine / $total * 100, 2) : 0.0,
            'rank' => $rank,
            'participants' => count($cands),
            'top' => array_slice($cands, 0, self::TOP),
            'pool_now' => $total,
        ];
    }

    /** Finishes an expired giveaway and starts the next one. Safe to call from every page view and from cron. */
    public static function processDue(): ?string
    {
        if (!self::enabled()) {
            return null;
        }
        $db = Db::get();
        $g = $db->one("SELECT * FROM giveaways WHERE status = 'active' AND end_time <= NOW() ORDER BY id LIMIT 1");
        if ($g === null) {
            return null;
        }
        // Atomic switch: only one request gets past this line.
        if ($db->exec("UPDATE giveaways SET status = 'processing' WHERE id = ? AND status = 'active'", [(int) $g['id']]) !== 1) {
            return null;
        }

        $won = [];
        try {
            $report = $db->transaction(static function (Db $db) use ($g, &$won): string {
                $since = (string) $g['start_time'];
                $cands = self::candidates($since);
                $count = min((int) $g['winners_count'], count($cands));
                $winners = self::draw($cands, $count);

                $parts = $count * ($count + 1) / 2;
                foreach ($winners as $i => $w) {
                    $prize = $parts > 0 ? (int) floor((int) $g['prize_pool'] / $parts * ($count - $i)) : 0;
                    if ($prize <= 0) {
                        continue;
                    }
                    BalanceRepo::change($db, $w['id'], 'goldcoins', $prize);
                    $won[] = [(int) $w['id'], $i + 1, $prize];
                    $db->exec(
                        'INSERT INTO giveaway_winners (giveaway_id, user_id, username, prize_amount, bought_amount) VALUES (?, ?, ?, ?, ?)',
                        [(int) $g['id'], $w['id'], $w['username'], $prize, $w['total']]
                    );
                    $db->exec(
                        "INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, 'giveaway_win', ?, NOW())",
                        [$w['id'], $w['username'], $prize, 'GW-' . $g['id'] . '-' . ($i + 1)]
                    );
                }
                $db->exec("UPDATE giveaways SET status = 'completed' WHERE id = ?", [(int) $g['id']]);

                $bought = (int) $db->value('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE created_at >= ? AND action IN (' . TopUp::in() . ')', [$since, ...TopUp::ACTIONS]);
                $cfg = \Sam\Repo\PaymentSettings::giveaway(); // Admin → Оплата (defaults: config.php 'giveaway')
                $pool = max((int) floor($bought * ((int) $cfg['pool_percent'] / 100)), (int) $cfg['min_pool']);
                $next = max((int) $cfg['min_winners'], min((int) $cfg['max_winners'], intdiv($pool, max(1, (int) $cfg['coins_per_winner']))));
                if (!$cands) {
                    $pool = (int) $cfg['min_pool'];
                    $next = (int) $cfg['min_winners'];
                }
                $db->exec(
                    "INSERT INTO giveaways (start_time, end_time, prize_pool, winners_count, status) VALUES (NOW(), DATE_ADD(NOW(), INTERVAL ? DAY), ?, ?, 'active')",
                    [(int) $cfg['days'], $pool, $next]
                );
                return sprintf('giveaway %d: %d winner(s); next pool %d, %d places', $g['id'], count($winners), $pool, $next);
            });
        } catch (\Throwable $e) {
            $db->exec("UPDATE giveaways SET status = 'active' WHERE id = ? AND status = 'processing'", [(int) $g['id']]);
            throw $e;
        }
        foreach ($won as [$userId, $place, $prize]) {
            Notifications::notify($userId, 'success', 'notif.ev_giveaway', ['place' => $place, 'n' => number($prize)], '/cabinet');
        }
        return $report;
    }

    /** Weighted draw without replacement. @return list<array> in draw order (first = biggest prize) */
    public static function draw(array $cands, int $count): array
    {
        $winners = [];
        for ($n = 0; $n < $count && $cands; $n++) {
            $sum = array_sum(array_column($cands, 'total'));
            $roll = random_int(1, $sum);
            foreach ($cands as $k => $c) {
                $roll -= $c['total'];
                if ($roll <= 0) {
                    $winners[] = $c;
                    unset($cands[$k]);
                    break;
                }
            }
        }
        return $winners;
    }
}
