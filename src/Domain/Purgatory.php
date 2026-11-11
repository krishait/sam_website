<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Purgatory Island (maps 9 and 52): its guild battle is on Sunday, once every two weeks, unlike the other territories
 * (their war is weekly). The admin gives one battle Sunday and the battle time (Admin → Бонуси гільдій), every other
 * battle is that Sunday ± 14 days. Used by the predictions (picks only in a battle week, judged after the battle) and
 * the guild bonuses (one claim per two-week cycle, from battle to battle).
 * Settings: storage/data/purgatory.json {"ref": "YYYY-MM-DD", "time": "HH:MM"}; empty ref = not set (the old weekly
 * rules stay and the admin page warns).
 */
final class Purgatory
{
    /** Purgatory Island stage 1 (40+) and stage 2 (60+). */
    public const KEYS = [9, 52];
    /** The schedule until the admin saves one (a battle given by the game team: Sunday 22.11.2026 at 20:05 server time). */
    private const DEFAULT_REF = '2026-11-22';
    private const DEFAULT_TIME = '20:05';

    private static ?array $settings = null;

    /** @return array{ref: string, time: string} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $saved = is_array($s);
            $ref = (string) ($saved ? ($s['ref'] ?? '') : self::DEFAULT_REF);
            $time = (string) ($saved ? ($s['time'] ?? self::DEFAULT_TIME) : self::DEFAULT_TIME);
            self::$settings = [
                'ref' => self::validRef($ref) ? $ref : '',
                'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : self::DEFAULT_TIME,
            ];
        }
        return self::$settings;
    }

    public static function isSet(): bool
    {
        return self::settings()['ref'] !== '';
    }

    public static function isPurgatory(int|string $key): bool
    {
        return in_array((int) $key, self::KEYS, true);
    }

    /** @return list<string> bad fields */
    public static function save(string $ref, string $time): array
    {
        $ref = trim($ref);
        $time = trim($time);
        $bad = [];
        if ($ref !== '' && !self::validRef($ref)) {
            $bad[] = t('purg.ref');
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $bad[] = t('purg.time');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['ref' => $ref, 'time' => $time]), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** The battle at or before $now (null when not set). */
    public static function lastBattle(?int $now = null): ?DateTimeImmutable
    {
        $ref = self::refBattle();
        if ($ref === null) {
            return null;
        }
        $now ??= time();
        $cycles = (int) floor(($now - $ref->getTimestamp()) / (14 * 86400));
        $b = $ref->modify(sprintf('%+d days', $cycles * 14)); // on the site calendar: a DST change keeps the hour
        while ($b->getTimestamp() > $now) {
            $b = $b->modify('-14 days');
        }
        while ($b->modify('+14 days')->getTimestamp() <= $now) {
            $b = $b->modify('+14 days');
        }
        return $b;
    }

    /** The next battle after $now (null when not set). */
    public static function nextBattle(?int $now = null): ?DateTimeImmutable
    {
        return self::lastBattle($now)?->modify('+14 days');
    }

    /** The battle of an ISO week ("2026-W46"), or null when that week has none (or the schedule is not set). */
    public static function battleInWeek(string $week): ?DateTimeImmutable
    {
        $ref = self::refBattle();
        if ($ref === null || !preg_match('/^(\d{4})-W(\d{2})$/', $week, $m)) {
            return null;
        }
        [$h, $i] = array_map('intval', explode(':', self::settings()['time']));
        $sunday = (new DateTimeImmutable('now', app_tz()))->setISODate((int) $m[1], (int) $m[2], 7)->setTime($h, $i);
        $days = (int) round(($sunday->setTime(12, 0)->getTimestamp() - $ref->setTime(12, 0)->getTimestamp()) / 86400);
        return $days % 14 === 0 ? $sunday : null;
    }

    /** Guild bonus period of the Purgatory rows: the battle that started the current cycle, "C20261108" (fits VARCHAR(10)). */
    public static function cycleKey(?int $now = null): ?string
    {
        $b = self::lastBattle($now);
        return $b === null ? null : 'C' . $b->format('Ymd');
    }

    private static function refBattle(): ?DateTimeImmutable
    {
        $s = self::settings();
        if ($s['ref'] === '') {
            return null;
        }
        [$h, $i] = array_map('intval', explode(':', $s['time']));
        return (new DateTimeImmutable($s['ref'], app_tz()))->setTime($h, $i);
    }

    /** A real date that is a Sunday. */
    private static function validRef(string $ref): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ref, app_tz());
        return $d !== false && $d->format('Y-m-d') === $ref && $d->format('N') === '7';
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/purgatory.json';
    }
}
