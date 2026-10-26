<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;

/**
 * In-game mail to every character of a server, using the old site's tables
 * (sam_db.mass_mail_jobs / mass_mail_log) and its payload format, so jobs from
 * both panels show up in both.
 *
 * Differences from the old worker:
 *  - recipients are walked in CharacterId order with a saved cursor (the old LIMIT/OFFSET
 *    without ORDER BY could skip or repeat players, and restarted from scratch);
 *  - title/text are XML-escaped and numbers validated (Iweb::mail);
 *  - one worker at a time (DB lock), limited run time, so cron can call it every minute;
 *  - "retry failed" makes a new job for exactly the players that failed (mailbox full etc.).
 */
final class MassMail
{
    private const MAX_ITEMS = 5;

    private static function db(): Db
    {
        return Db::get('db_sam');
    }

    /** Validated payload from the form. */
    public static function payload(array $in): array
    {
        $int = static fn (string $k, int $max): int => min($max, max(0, (int) ($in[$k] ?? 0)));
        $items = [];
        foreach ((array) ($in['item_id'] ?? []) as $i => $id) {
            $id = trim((string) $id);
            $num = (int) (($in['item_num'] ?? [])[$i] ?? 0);
            if ($id === '') {
                continue;
            }
            if (!preg_match('/^\d{1,10}$/', $id) || $num < 1 || $num > 1_000_000) {
                throw new AccountException('mass_fields');
            }
            $items[] = ['id' => $id, 'num' => $num];
        }
        $p = [
            'title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 60),
            'body' => mb_substr(trim((string) ($in['body'] ?? '')), 0, 500),
            'items' => array_slice($items, 0, self::MAX_ITEMS),
            'exp' => $int('exp', 2_000_000_000),
            'gold' => $int('gold', 2_000_000_000),
            'bdiamond' => $int('bdiamond', 100_000_000),
            'ydiamond' => $int('ydiamond', 100_000_000),
            'vipexp' => $int('vipexp', 100_000_000),
            'min_level' => $int('min_level', 1000),
        ];
        if ($p['title'] === '' || $p['body'] === '') {
            throw new AccountException('mass_fields');
        }
        return $p;
    }

    public static function recipients(int $server, int $minLevel): int
    {
        return (int) Db::get()->value(
            'SELECT COUNT(DISTINCT CharacterId) FROM characters WHERE ServerClusterId = ? AND CAST(COALESCE(HostPlayerLevel, Level, 0) AS UNSIGNED) >= ?',
            [$server, $minLevel]
        );
    }

    /** Creates a job. $confirm must equal the number of recipients (protects against a misclick on "everyone"). */
    public static function create(int $server, array $payload, string $confirm, ?array $onlyPlayers = null): int
    {
        if (Iweb::server($server) === null) {
            throw new AccountException('mass_server');
        }
        $total = $onlyPlayers !== null ? count($onlyPlayers) : self::recipients($server, (int) $payload['min_level']);
        if ($total === 0) {
            throw new AccountException('mass_nobody');
        }
        if ($onlyPlayers === null && trim($confirm) !== (string) $total) {
            throw new AccountException('mass_confirm');
        }
        $payload['cursor'] = '0';
        $payload['created_by'] = (string) (Auth::user()['username'] ?? '?');
        if ($onlyPlayers !== null) {
            $payload['players'] = array_values($onlyPlayers);
        }
        $db = self::db();
        $db->exec(
            "INSERT INTO mass_mail_jobs (server_id, payload, total_players, status, control_status) VALUES (?, ?, ?, 'in_progress', 'running')",
            [$server, json_encode($payload, JSON_UNESCAPED_UNICODE), $total]
        );
        $id = $db->lastId();
        Audit::log('mass_mail_create', null, ['job' => $id, 'server' => $server, 'recipients' => $total, 'title' => $payload['title'],
            'items' => $payload['items'], 'gold' => $payload['gold'], 'diamonds' => $payload['ydiamond'], 'retry' => $onlyPlayers !== null]);
        return $id;
    }

    /** @return list<array<string, mixed>> */
    public static function jobs(int $limit = 30): array
    {
        $db = self::db();
        $jobs = $db->all('SELECT * FROM mass_mail_jobs ORDER BY id DESC LIMIT ?', [$limit]);
        foreach ($jobs as &$j) {
            $j['payload_data'] = json_decode((string) $j['payload'], true) ?: [];
            $j['ok'] = (int) $db->value("SELECT COUNT(*) FROM mass_mail_log WHERE job_id = ? AND status = 'success'", [(int) $j['id']]);
            $j['failed'] = count(self::retryStarts($j));
            $j['uncertain'] = (int) $db->value("SELECT COUNT(*) FROM mass_mail_log WHERE job_id = ? AND status = 'no_response'", [(int) $j['id']]);
        }
        return $jobs;
    }

    public static function control(int $jobId, string $action): void
    {
        $map = ['pause' => 'paused', 'resume' => 'running', 'stop' => 'stopped'];
        if (!isset($map[$action])) {
            throw new AccountException('admin_unknown');
        }
        $n = self::db()->exec(
            "UPDATE mass_mail_jobs SET control_status = ? WHERE id = ? AND status IN ('pending', 'in_progress')",
            [$map[$action], $jobId]
        );
        if ($action === 'stop' && $n === 1) {
            self::db()->exec("UPDATE mass_mail_jobs SET status = 'failed', completed_at = NOW() WHERE id = ?", [$jobId]);
        }
        Audit::log('mass_mail_' . $action, null, ['job' => $jobId]);
    }

    /**
     * Players a retry would send to, with the index of the first letter each still needs.
     * Letters go out in order and stop at the first failure, so the number of successful letters of a player = the
     * index of the first letter they still need: the retry sends exactly the missing letters (no gold twice).
     * A letter the game did not answer (no_response) may have arrived: that player waits for the admin
     * (resolveUncertain: "delivered" counts it as success, "send again" as failed). A player is retried when a letter
     * failed, or when letters are still missing after one the admin confirmed.
     * @return array<string, int> player id => first letter to send
     */
    private static function retryStarts(array $job): array
    {
        $payload = is_array($job['payload_data'] ?? null) ? $job['payload_data'] : (json_decode((string) $job['payload'], true) ?: []);
        $letters = max(1, count((array) ($payload['items'] ?? [])));
        $out = [];
        foreach (self::db()->all(
            "SELECT player_id, SUM(status = 'success') AS ok, SUM(status = 'failed') AS bad, SUM(status = 'no_response') AS unsure
               FROM mass_mail_log WHERE job_id = ? GROUP BY player_id",
            [(int) $job['id']]
        ) as $r) {
            $pid = (string) $r['player_id'];
            $done = (int) $r['ok'] + (int) ($payload['start_at'][$pid] ?? 0);
            if ((int) $r['unsure'] === 0 && ((int) $r['bad'] > 0 || $done < $letters)) {
                $out[$pid] = $done;
            }
        }
        return $out;
    }

    /** Letters the game did not answer, for the admin to decide. @return list<array<string, mixed>> */
    public static function uncertain(int $limit = 200): array
    {
        $rows = self::db()->all(
            "SELECT l.id, l.job_id, l.player_id, l.response_data, l.timestamp, j.server_id, j.payload
               FROM mass_mail_log l JOIN mass_mail_jobs j ON j.id = l.job_id
              WHERE l.status = 'no_response' ORDER BY l.id DESC LIMIT " . (int) $limit
        );
        foreach ($rows as &$r) {
            $r['title'] = (string) ((json_decode((string) $r['payload'], true) ?: [])['title'] ?? '');
            unset($r['payload']);
            $r['name'] = (string) (Db::get()->value(
                'SELECT HostPlayerName FROM characters WHERE CharacterId = ? AND ServerClusterId = ?',
                [(string) $r['player_id'], (string) $r['server_id']]
            ) ?? '');
        }
        return $rows;
    }

    /**
     * 'delivered': the letter counts as sent (a retry continues with the next letter). 'resend': it counts as failed,
     * so "retry failed" sends it again. Once per letter (only no_response rows), audited.
     */
    public static function resolveUncertain(int $logId, string $decision): void
    {
        $n = self::db()->exec(
            "UPDATE mass_mail_log SET status = ?, response_data = LEFT(CONCAT(?, COALESCE(response_data, '')), 255) WHERE id = ? AND status = 'no_response'",
            $decision === 'delivered' ? ['success', 'confirmed by admin: ', $logId] : ['failed', 'resend by admin: ', $logId]
        );
        if ($n !== 1) {
            throw new AccountException('admin_not_pending');
        }
        Audit::log('mass_mail_uncertain_' . $decision, null, ['log' => $logId]);
    }

    /** New job for the players of $jobId whose mail failed. */
    public static function retryFailed(int $jobId): int
    {
        $db = self::db();
        $job = $db->one('SELECT * FROM mass_mail_jobs WHERE id = ?', [$jobId]);
        if ($job === null || !in_array($job['status'], ['completed', 'failed'], true)) {
            throw new AccountException('mass_not_finished');
        }
        $startAt = self::retryStarts($job);
        if (!$startAt) {
            throw new AccountException('mass_nobody');
        }
        $payload = json_decode((string) $job['payload'], true) ?: [];
        unset($payload['cursor'], $payload['players']);
        $payload['start_at'] = $startAt;
        return self::create((int) $job['server_id'], $payload, '', array_keys($startAt));
    }

    // ---------- worker ----------

    /**
     * Processes pending jobs for at most $seconds. Returns a short report.
     * Called by cron/mass_mail.php; safe to run often (a second copy exits at once).
     */
    public static function work(int $seconds = 50): string
    {
        $db = self::db();
        if (!$db->lock('sam3_mass_mail', 0)) {
            return 'another worker is running';
        }
        $started = time();
        $sent = 0;
        $report = [];
        try {
            while (time() - $started < $seconds) {
                $job = $db->one(
                    "SELECT * FROM mass_mail_jobs WHERE status IN ('pending', 'in_progress') AND control_status = 'running'
                        AND JSON_EXISTS(payload, '$.cursor') ORDER BY id LIMIT 1"
                );
                if ($job === null) {
                    break;
                }
                $id = (int) $job['id'];
                if ($job['status'] === 'pending') {
                    $db->exec("UPDATE mass_mail_jobs SET status = 'in_progress' WHERE id = ?", [$id]);
                }
                $done = self::batch($job, $sent);
                if ($done) {
                    $db->exec("UPDATE mass_mail_jobs SET status = 'completed', completed_at = NOW() WHERE id = ? AND status = 'in_progress'", [$id]);
                    $report[] = "job $id completed";
                }
            }
        } finally {
            $db->unlock('sam3_mass_mail');
        }
        return "letters sent: $sent" . ($report ? '; ' . implode(', ', $report) : '');
    }

    /** One batch of recipients. @return bool true when the job has no recipients left */
    private static function batch(array $job, int &$sent): bool
    {
        $db = self::db();
        $id = (int) $job['id'];
        $p = json_decode((string) $job['payload'], true) ?: [];
        $server = (int) $job['server_id'];
        $cursor = (string) ($p['cursor'] ?? '0');
        $size = max(1, (int) Config::get('mass_mail.batch', 50));

        if (isset($p['players'])) {
            $all = array_values(array_filter($p['players'], static fn ($pid) => (int) $pid > (int) $cursor));
            sort($all, SORT_NUMERIC);
            $players = array_slice($all, 0, $size);
        } else {
            $players = array_column(Db::get()->all(
                'SELECT DISTINCT CharacterId FROM characters
                  WHERE ServerClusterId = ? AND CAST(CharacterId AS UNSIGNED) > ? AND CharacterId REGEXP \'^[0-9]+$\'
                    AND CAST(COALESCE(HostPlayerLevel, Level, 0) AS UNSIGNED) >= ?
                  ORDER BY CAST(CharacterId AS UNSIGNED) LIMIT ?',
                [$server, (int) $cursor, (int) ($p['min_level'] ?? 0), $size]
            ), 'CharacterId');
        }
        if (!$players) {
            return true;
        }

        $letters = [];
        $currency = ['exp' => (int) ($p['exp'] ?? 0), 'money' => (int) ($p['gold'] ?? 0), 'bindcash' => (int) ($p['bdiamond'] ?? 0),
            'cash' => (int) ($p['ydiamond'] ?? 0), 'attachvipexp' => (int) ($p['vipexp'] ?? 0)];
        foreach ($p['items'] ?? [] as $i => $item) {
            // Like the old worker: one letter per item, currencies go with the first letter.
            $letters[] = ['itemid' => (string) $item['id'], 'itemnum' => (int) $item['num']] + ($i === 0 ? $currency : []);
        }
        if (!$letters) {
            $letters[] = ['itemid' => '-1'] + $currency;
        }

        $pause = (int) Config::get('mass_mail.pause_ms', 50) * 1000;
        foreach ($players as $pid) {
            $pid = (string) $pid;
            $skip = (int) ($p['start_at'][$pid] ?? 0); // retry jobs: letters this player already got
            foreach ($letters as $n => $attach) {
                if ($n < $skip) {
                    continue;
                }
                try {
                    $r = Iweb::mail($server, $pid, (string) $p['title'], (string) $p['body'], $attach);
                } catch (\Throwable $e) {
                    $r = ['status' => Iweb::REJECTED, 'raw' => $e->getMessage()];
                }
                $status = match ($r['status']) {
                    Iweb::OK => 'success',
                    Iweb::UNREACHABLE, Iweb::NO_ANSWER => 'no_response',
                    default => 'failed',
                };
                $db->exec(
                    'INSERT INTO mass_mail_log (job_id, player_id, status, response_data) VALUES (?, ?, ?, ?)',
                    [$id, (int) $pid, $status, mb_substr($r['status'] . ' ' . $r['raw'], 0, 255)]
                );
                if ($status === 'success') {
                    $sent++;
                } else {
                    break; // the rest of this player's letters would fail the same way
                }
                if ($pause > 0) {
                    usleep($pause);
                }
            }
            $p['cursor'] = $pid;
        }

        // Save progress after every batch: a crash or "pause" continues from here.
        $db->exec(
            'UPDATE mass_mail_jobs SET payload = ?, processed_players = processed_players + ? WHERE id = ?',
            [json_encode($p, JSON_UNESCAPED_UNICODE), count($players), $id]
        );
        // Finished jobs are detected on the next pass (empty batch); pause/stop is honoured
        // because the next pass only picks jobs whose control_status is still 'running'.
        return false;
    }
}
