<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\CharacterRepo;

/**
 * The cards under the cabinet profile (templates/partials/cabinet_cards.php): progress (battle pass, login streak,
 * badges), the main character's guild, characters, recent purchases and deliveries, security. Every part is cheap
 * (one indexed query or a cached file) and never breaks the cabinet: a failing part is just left out.
 */
final class CabinetCards
{
    /** Battle pass level, login streak, badges. @return array{pass: ?array, streak: ?array, badges: ?array} */
    public static function progress(array $user, ?array $pass): array
    {
        $out = ['pass' => null, 'streak' => null, 'badges' => null];
        if ($pass !== null) {
            $levels = array_values((array) $pass['levels']);
            $level = 0;
            foreach ($levels as $i => $def) {
                if ($pass['xp'] >= (int) ($def['xp'] ?? PHP_INT_MAX)) {
                    $level = $i + 1;
                }
            }
            $from = $level > 0 ? (int) $levels[$level - 1]['xp'] : 0;
            $to = isset($levels[$level]) ? (int) $levels[$level]['xp'] : null;
            $out['pass'] = ['level' => $level, 'max' => count($levels), 'xp' => (int) $pass['xp'], 'to' => $to,
                'pct' => $to === null ? 100 : (int) min(100, max(0, round(($pass['xp'] - $from) / max(1, $to - $from) * 100)))];
        }
        self::safe(static function () use (&$out, $user): void {
            if (LoginStreak::enabled()) {
                $s = LoginStreak::state((int) $user['id']);
                $out['streak'] = ['days' => $s['streak'], 'best' => $s['best']];
            }
        });
        self::safe(static function () use (&$out, $user): void {
            if (Badges::enabled()) {
                $earned = Badges::earned((int) $user['id']);
                $out['badges'] = ['n' => count($earned), 'of' => count(Badges::active()),
                    'last' => array_map(static fn ($b) => ['icon' => Badges::icon($b['badge']), 'name' => Badges::name($b['badge'])], array_slice($earned, 0, 4))];
            }
        });
        return $out;
    }

    /** The main character's guild: name, colour, rank, territories, link. */
    public static function guild(?array $main): ?array
    {
        if ($main === null) {
            return null;
        }
        $cluster = (int) $main['ServerClusterId'];
        $role = (string) $main['CharacterId'];
        return self::safe(static function () use ($cluster, $role): ?array {
            $g = Guilds::ofRole($cluster, $role);
            $m = Guilds::membership($cluster, $role);
            if ($g === null || $m === null) {
                return null;
            }
            return ['name' => $g['name'], 'color' => $g['color'], 'rank' => Guilds::rank($g['caste']),
                'href' => '/guild/' . $cluster . '/' . rawurlencode((string) $g['id']),
                'territories' => array_map([Guilds::class, 'territoryName'], $m['guild']['terr_keys'])];
        });
    }

    /** Up to $n characters, the main one first. @param list<array> $characters */
    public static function characters(array $characters, ?string $mainRef, int $n = 3): array
    {
        usort($characters, static fn ($a, $b) => (CharacterRepo::ref($b) === $mainRef) <=> (CharacterRepo::ref($a) === $mainRef)
            ?: (int) ($b['HostPlayerLevel'] ?: $b['Level']) <=> (int) ($a['HostPlayerLevel'] ?: $a['Level']));
        return array_slice($characters, 0, $n);
    }

    /**
     * The last purchases, case prizes, sales and sends (transaction_logs), newest first.
     * @return list<array{kind: string, name: string, qty: int, price: int, currency: string, status: string, at: string}>
     */
    public static function activity(int $userId, int $n = 5): array
    {
        return self::safe(static function () use ($userId, $n): array {
            $rows = Db::get()->all(
                "SELECT t.action_type, t.quantity, t.price_paid, t.currency_used, t.server_response, t.transaction_date, t.item_ingame_id, si.name_key
                   FROM transaction_logs t LEFT JOIN shop_items si ON si.id = t.item_id
                  WHERE t.user_id = ? AND t.action_type IN ('purchase', 'case_open', 'send_to_char', 'sell')
                  ORDER BY t.id DESC LIMIT " . max(1, $n),
                [$userId]
            );
            return array_map(static function (array $r): array {
                $resp = (string) $r['server_response'];
                $status = match (true) {
                    $r['action_type'] !== 'send_to_char' => 'done',
                    $resp === 'ok' => 'delivered',
                    $resp === 'pending' => 'sending',
                    default => 'failed',
                };
                return ['kind' => (string) $r['action_type'], 'name' => $r['name_key'] !== null ? Lang::item((string) $r['name_key']) : '#' . $r['item_ingame_id'],
                    'qty' => (int) $r['quantity'], 'price' => (int) $r['price_paid'], 'currency' => (string) $r['currency_used'],
                    'status' => $status, 'at' => (string) $r['transaction_date']];
            }, $rows);
        }) ?? [];
    }

    /** Recent sign-ins with a short device name and a masked address. @param list<array> $logins UserRepo::recentLogins */
    public static function logins(array $logins): array
    {
        return array_map(static fn (array $l): array => ['at' => (string) $l['login_time'], 'device' => self::device((string) $l['user_agent']),
            'ip' => self::maskIp((string) $l['ip_address'])], $logins);
    }

    /** "Chrome · Windows" from a user agent. */
    public static function device(string $ua): string
    {
        $browser = match (true) {
            $ua === '' => '',
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'YaBrowser') => 'Yandex',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => '',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };
        $out = implode(' · ', array_filter([$browser, $os]));
        return $out !== '' ? $out : t('ccard.device_unknown');
    }

    /** 93.12.x.x / 2a01:4f8:x */
    public static function maskIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $p = explode('.', $ip);
            return $p[0] . '.' . $p[1] . '.x.x';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return implode(':', array_slice(explode(':', $ip), 0, 2)) . ':x';
        }
        return '—';
    }

    private static function safe(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return null;
        }
    }
}
