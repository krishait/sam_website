<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;

/**
 * Case counters live in `user_case_status` and are refilled by MySQL events
 * (DayCaseUpdate / WeekCaseUpdate / RareCaseUpdate). Opening is done by Domain\CaseOpener.
 */
final class CaseRepo
{
    public const TYPES = ['daily', 'weekly', 'premium'];
    public const VIP_COOLDOWN = 604800; // 7 days, same as the old site
    public const MYSTERY_ITEM_ID = '10001';

    /** @return array{daily: int, weekly: int, premium: int, vip_last_opened: ?string, mystery: int} */
    public static function summary(int $userId): array
    {
        $db = Db::get();
        $out = ['daily' => 0, 'weekly' => 0, 'premium' => 0, 'vip_last_opened' => null, 'mystery' => 0];

        foreach ($db->all('SELECT case_type, available_count, last_opened_at FROM user_case_status WHERE user_id = ?', [$userId]) as $row) {
            $type = (string) $row['case_type'];
            if (in_array($type, self::TYPES, true)) {
                $out[$type] = max(0, (int) $row['available_count']);
            } elseif ($type === 'vip_weekly') {
                $out['vip_last_opened'] = $row['last_opened_at'];
            }
        }

        $out['mystery'] = (int) $db->value(
            'SELECT COALESCE(SUM(ui.quantity), 0) FROM user_inventory ui
               JOIN shop_items si ON si.id = ui.item_id
              WHERE ui.user_id = ? AND si.itemid = ?',
            [$userId, self::MYSTERY_ITEM_ID]
        );

        return $out;
    }

    /** Seconds until the VIP case can be opened again (0 = available now). */
    public static function vipCooldownLeft(?string $lastOpened): int
    {
        if ($lastOpened === null) {
            return 0;
        }
        $ts = strtotime($lastOpened);
        return $ts === false ? 0 : max(0, $ts + self::VIP_COOLDOWN - time());
    }
}
