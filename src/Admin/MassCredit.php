<?php
declare(strict_types=1);

namespace Sam\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Domain\Notifications;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;

/**
 * Admin → Overview: credits the same amount of a site currency to many accounts (compensation, events).
 *
 *  1. create(): the admin's choice is saved as a job and its accounts are fixed in mass_credit_log (one 'pending' row
 *     each), so the preview shows exactly who gets it: count and total.
 *  2. run(): credits up to BATCH pending rows per click. Each account is one transaction: its log row is locked and must
 *     still be 'pending', the balance changes through BalanceRepo (signed rows), the row becomes 'done'. A double click,
 *     a retry or two admins never credit an account twice. G-Coins also get a payments row (balance history, not counted
 *     as a donation, like Admin → user → compensation); every account gets a notification with the reason.
 *
 * Who: all active accounts (players and moderators, verified, not banned), optionally only those with a character on a
 * server and/or a login since a date - or a pasted list of logins, emails, account ids or game account ids.
 */
final class MassCredit
{
    public const BATCH = 1000;
    public const MAX_AMOUNT = 10_000_000;
    private const MAX_LIST = 5000;

    public static function ready(): bool
    {
        try {
            Db::get()->value('SELECT 1 FROM mass_credit_log LIMIT 1');
            Db::get()->value('SELECT 1 FROM mass_credit_jobs LIMIT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Saves a job with its accounts. $f: currency, amount, reason, server (0 = any), since (Kyiv "Y-m-d" or ""), list.
     * @return array{id: int, total: int, unknown: list<string>}
     */
    public static function create(array $f, string $admin): array
    {
        $currency = (string) ($f['currency'] ?? '');
        $amount = (int) ($f['amount'] ?? 0);
        $reason = trim(mb_substr((string) ($f['reason'] ?? ''), 0, 200));
        if (!in_array($currency, BalanceRepo::CURRENCIES, true) || $amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new AccountException('admin_amount');
        }
        if ($reason === '') {
            throw new AccountException('admin_reason');
        }
        [$ids, $unknown, $filters] = self::targets((int) ($f['server'] ?? 0), (string) ($f['since'] ?? ''), (string) ($f['list'] ?? ''));
        if ($ids === []) {
            throw new AccountException('admin_mass_nobody');
        }
        $id = Db::get()->transaction(static function (Db $db) use ($currency, $amount, $reason, $filters, $ids, $admin): int {
            $db->exec(
                "INSERT INTO mass_credit_jobs (currency, amount, reason, filters, total, status, admin, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'draft', ?, NOW(), NOW())",
                [$currency, $amount, $reason, json_encode($filters, JSON_UNESCAPED_UNICODE), count($ids), $admin]
            );
            $id = $db->lastId();
            foreach (array_chunk($ids, 500) as $chunk) {
                $db->exec('INSERT IGNORE INTO mass_credit_log (job_id, user_id) VALUES ' . implode(',', array_fill(0, count($chunk), '(?, ?)')),
                    array_merge(...array_map(static fn ($u) => [$id, $u], $chunk)));
            }
            return $id;
        });
        Audit::log('mass_credit_new', null, ['job' => $id, 'currency' => $currency, 'amount' => $amount, 'accounts' => count($ids), 'reason' => $reason] + $filters);
        return ['id' => $id, 'total' => count($ids), 'unknown' => $unknown];
    }

    /**
     * Credits the next BATCH pending accounts of a job.
     * @return array{done: int, failed: int, left: int}
     */
    public static function run(int $jobId, string $admin): array
    {
        $db = Db::get();
        $job = $db->one('SELECT * FROM mass_credit_jobs WHERE id = ?', [$jobId]);
        if ($job === null || !in_array($job['status'], ['draft', 'running'], true)) {
            throw new AccountException('admin_mass_job');
        }
        $db->exec("UPDATE mass_credit_jobs SET status = 'running', updated_at = NOW() WHERE id = ?", [$jobId]);
        $currency = (string) $job['currency'];
        $amount = (int) $job['amount'];
        $out = ['done' => 0, 'failed' => 0, 'left' => 0];
        $users = $db->all("SELECT l.user_id, u.username FROM mass_credit_log l LEFT JOIN user u ON u.id = l.user_id
                            WHERE l.job_id = ? AND l.status = 'pending' ORDER BY l.user_id LIMIT " . self::BATCH, [$jobId]);
        foreach ($users as $u) {
            $uid = (int) $u['user_id'];
            try {
                $credited = $db->transaction(static function (Db $db) use ($jobId, $uid, $u, $currency, $amount): bool {
                    $st = $db->value('SELECT status FROM mass_credit_log WHERE job_id = ? AND user_id = ? FOR UPDATE', [$jobId, $uid]);
                    if ($st !== 'pending') {
                        return false; // another click got it
                    }
                    $new = BalanceRepo::change($db, $uid, $currency, $amount);
                    if ($currency === 'goldcoins') {
                        $db->exec(
                            "INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, 'admin_comp', ?, NOW())",
                            [$uid, (string) ($u['username'] ?? ''), $amount, 'MASS-' . $jobId . '-' . $uid]
                        );
                    }
                    $db->exec("UPDATE mass_credit_log SET status = 'done', new_balance = ?, updated_at = NOW() WHERE job_id = ? AND user_id = ?", [$new, $jobId, $uid]);
                    return true;
                });
            } catch (\Throwable $e) {
                // A broken balance row (checksum) or a gone account: that one is skipped, the rest go on.
                $err = $e instanceof BalanceException ? $e->getMessage() : 'error';
                $db->exec("UPDATE mass_credit_log SET status = 'failed', error = ?, updated_at = NOW() WHERE job_id = ? AND user_id = ? AND status = 'pending'",
                    [mb_substr($err, 0, 100), $jobId, $uid]);
                $out['failed']++;
                continue;
            }
            if ($credited) {
                $out['done']++;
                Notifications::notify($uid, 'success', 'notif.ev_mass_credit', ['n' => number($amount), 'currency' => t('currency.' . $currency), 'reason' => (string) $job['reason']], '/cabinet');
            }
        }
        $out['left'] = (int) $db->value("SELECT COUNT(*) FROM mass_credit_log WHERE job_id = ? AND status = 'pending'", [$jobId]);
        if ($out['left'] === 0) {
            $db->exec("UPDATE mass_credit_jobs SET status = 'done', updated_at = NOW() WHERE id = ?", [$jobId]);
        }
        Audit::log('mass_credit_run', null, ['job' => $jobId, 'by' => $admin] + $out);
        return $out;
    }

    /** A job nobody has started (or the rest of a started one) is dropped: its pending accounts get nothing. */
    public static function cancel(int $jobId): void
    {
        $n = Db::get()->exec("UPDATE mass_credit_jobs SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND status IN ('draft', 'running')", [$jobId]);
        if ($n === 1) {
            Audit::log('mass_credit_cancel', null, ['job' => $jobId]);
        }
    }

    /** Recent jobs with their counts by state. */
    public static function jobs(int $limit = 10): array
    {
        $db = Db::get();
        $jobs = $db->all('SELECT * FROM mass_credit_jobs ORDER BY id DESC LIMIT ' . max(1, $limit));
        foreach ($jobs as &$j) {
            $j['counts'] = ['pending' => 0, 'done' => 0, 'failed' => 0];
            foreach ($db->all('SELECT status, COUNT(*) n FROM mass_credit_log WHERE job_id = ? GROUP BY status', [(int) $j['id']]) as $c) {
                $j['counts'][(string) $c['status']] = (int) $c['n'];
            }
            $j['filters'] = json_decode((string) $j['filters'], true) ?: [];
        }
        unset($j);
        return $jobs;
    }

    /**
     * @return array{0: list<int>, 1: list<string>, 2: array<string, mixed>} account ids, list entries not found, filters as saved
     */
    private static function targets(int $server, string $since, string $list): array
    {
        $db = Db::get();
        $entries = array_values(array_unique(array_filter(preg_split('/[\s,;]+/u', trim($list)) ?: [], static fn ($s) => $s !== '')));
        if ($entries !== []) {
            if (count($entries) > self::MAX_LIST) {
                throw new AccountException('admin_mass_list');
            }
            $found = [];
            $unknown = [];
            foreach (array_chunk($entries, 500) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $rows = $db->all("SELECT id, username, email, userId FROM user WHERE username IN ($in) OR email IN ($in) OR userId IN ($in) OR id IN ($in)",
                    [...$chunk, ...$chunk, ...$chunk, ...array_map(static fn ($s) => ctype_digit($s) ? (int) $s : -1, $chunk)]);
                foreach ($chunk as $s) {
                    $hit = array_filter($rows, static fn ($r) => strcasecmp((string) $r['username'], $s) === 0 || strcasecmp((string) $r['email'], $s) === 0
                        || (string) $r['userId'] === $s || (ctype_digit($s) && (int) $r['id'] === (int) $s));
                    if ($hit === []) {
                        $unknown[] = $s;
                    }
                    foreach ($hit as $r) {
                        $found[(int) $r['id']] = true;
                    }
                }
            }
            return [array_keys($found), $unknown, ['list' => count($entries)]];
        }
        $sql = 'SELECT u.id FROM user u WHERE u.usertype IN (1, 4) AND u.verified = 1 AND u.ban = 0';
        $params = [];
        $filters = ['who' => 'all'];
        if ($server > 0) {
            $sql .= ' AND EXISTS (SELECT 1 FROM characters c WHERE c.AccountID = u.userId AND c.ServerClusterId = ?)';
            $params[] = (string) $server;
            $filters['server'] = $server;
        }
        if ($since !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $since, new DateTimeZone('Europe/Kyiv'));
            if (!$d) {
                throw new AccountException('admin_mass_since');
            }
            $sql .= ' AND EXISTS (SELECT 1 FROM login_history h WHERE h.user_id = u.id AND h.login_time >= ?)';
            $params[] = $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
            $filters['since'] = $since;
        }
        return [array_map('intval', array_column($db->all($sql . ' ORDER BY u.id', $params), 'id')), [], $filters];
    }
}
