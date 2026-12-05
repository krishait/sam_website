<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Domain;

/**
 * Admin → Усі нагороди: every bonus mechanic on one page — on / off, what it gave in the last days (Domain\BonusLedger
 * stats, the same numbers as Admin → Статистика бонусів) and where its settings are. Read only: settings stay on
 * their own pages.
 */
final class AllRewards
{
    /**
     * key => [label (bstat.src_* key), ledger sources, on-check (?callable(): bool, null = always on / not switchable),
     * settings href, group]. Order: groups as the admin menu.
     */
    private static function mechanics(): array
    {
        return [
            'CaseOpener' => ['bstat.src_CaseOpener', ['CaseOpener', 'Cases'], null, '/admin/cases', 'daily'],
            'CheckinCalendar' => ['bstat.src_CheckinCalendar', ['CheckinCalendar', 'CheckinBonus'], [Domain\CheckinCalendar::class, 'enabled'], '/admin/quests#calendar', 'daily'],
            'LoginStreak' => ['bstat.src_LoginStreak', ['LoginStreak'], [Domain\LoginStreak::class, 'enabled'], '/admin/quests#streak', 'daily'],
            'Quests' => ['bstat.src_Quests', ['Quests'], [Domain\Quests::class, 'enabled'], '/admin/quests', 'daily'],
            'BattlePass' => ['bstat.src_BattlePass', ['BattlePass'], [Domain\BattlePass::class, 'enabled'], '/admin/battlepass', 'daily'],
            'Wheel' => ['bstat.src_Wheel', ['Wheel'], [Domain\Wheel::class, 'enabled'], '/admin/wheel', 'daily'],
            'HolidayCalendar' => ['bstat.src_HolidayCalendar', ['HolidayCalendar'], [Domain\HolidayCalendar::class, 'active'], '/admin/holiday', 'events'],
            'Events' => ['bstat.src_Events', ['Events'], [Domain\Events::class, 'active'], '/admin/events', 'events'],
            'Giveaway' => ['bstat.src_Giveaway', ['Giveaway'], [Domain\Giveaway::class, 'enabled'], '/admin/giveaway', 'events'],
            'HeroPath' => ['bstat.src_HeroPath', ['HeroPath'], [Domain\HeroPath::class, 'enabled'], '/admin/hero-path', 'game'],
            'ServerLaunch' => ['bstat.src_ServerLaunch', ['ServerLaunch'], [Domain\ServerLaunch::class, 'active'], '/admin/launch', 'game'],
            'ServerBonus' => ['bstat.src_ServerBonus', ['ServerBonus'], [Domain\ServerBonus::class, 'ready'], '/admin/server-bonuses', 'game'],
            'Newbie' => ['bstat.src_Newbie', ['Newbie'], null, '/admin/server-bonuses#newbie', 'game'],
            'FirstSteps' => ['fsteps.title', ['FirstSteps'], static fn (): bool => (bool) (Domain\FirstSteps::settings()['on'] ?? false), '/admin/server-bonuses#first-steps', 'game'],
            'Comeback' => ['bstat.src_Comeback', ['Comeback'], [Domain\Comeback::class, 'enabled'], '/admin/quests#comeback', 'game'],
            'AccountBirthday' => ['bstat.src_AccountBirthday', ['AccountBirthday'], [Domain\AccountBirthday::class, 'enabled'], '/admin/community-rewards#birthday', 'game'],
            'ServerGoals' => ['bstat.src_ServerGoals', ['ServerGoals'], [Domain\ServerGoals::class, 'enabled'], '/admin/community-rewards#server-goals', 'game'],
            'VipRewards' => ['bstat.src_VipRewards', ['VipRewards'], [Domain\VipRewards::class, 'ready'], '/admin/vip', 'pay'],
            'FirstTopUp' => ['bstat.src_FirstTopUp', ['FirstTopUp'], [Domain\FirstTopUp::class, 'enabled'], '/admin/payments#first', 'pay'],
            'TopUpLadder' => ['bstat.src_TopUpLadder', ['TopUpLadder'], [Domain\TopUpLadder::class, 'enabled'], '/admin/payments#ladder', 'pay'],
            'TopUpX2' => ['bstat.src_Payments', ['TopUpX2', 'HappyHours', 'Payments'], null, '/admin/payments#x2', 'pay'],
            'GuildRewards' => ['bstat.src_GuildRewards', ['GuildRewards'], [Domain\GuildRewards::class, 'ready'], '/admin/guild-rewards', 'guild'],
            'GuildGoals' => ['bstat.src_GuildGoals', ['GuildGoals'], [Domain\GuildGoals::class, 'enabled'], '/admin/guild-rewards', 'guild'],
            'GuildFund' => ['bstat.src_GuildFund', ['GuildFund'], [Domain\GuildFund::class, 'enabled'], '/admin/guild-rewards', 'guild'],
            'GuildFundGc' => ['bstat.src_GuildFundGc', ['GuildFundGc'], [Domain\GuildFundGc::class, 'enabled'], '/admin/guild-rewards#fund-gc', 'guild'],
            'RatingRewards' => ['bstat.src_RatingRewards', ['RatingRewards'], [Domain\RatingRewards::class, 'enabled'], '/admin/rating-rewards', 'guild'],
            'Contests' => ['bstat.src_Contests', ['Contests'], [Domain\Contests::class, 'enabled'], '/admin/contests', 'community'],
            'ArtContests' => ['bstat.src_ArtContests', ['ArtContests'], [Domain\ArtContests::class, 'ready'], '/admin/art-contests', 'community'],
            'Predictions' => ['bstat.src_Predictions', ['Predictions', 'PredictionStakes'], [Domain\Predictions::class, 'enabled'], '/admin/predictions', 'community'],
            'Badges' => ['bstat.src_Badges', ['Badges'], [Domain\Badges::class, 'enabled'], '/admin/badges', 'community'],
            'Referrals' => ['bstat.src_Referrals', ['Referrals', 'ReferralShare'], [Domain\Referrals::class, 'enabled'], '/admin/referrals', 'community'],
            'Mentorship' => ['bstat.src_Mentorship', ['Mentorship'], [Domain\Mentorship::class, 'enabled'], '/admin/mentor', 'community'],
            'SocialBonus' => ['bstat.src_SocialBonus', ['SocialBonus'], [Domain\SocialBonus::class, 'enabled'], '/admin/social', 'community'],
            'ModRewards' => ['bstat.src_ModRewards', ['ModRewards'], [Domain\ModRewards::class, 'enabled'], '/admin/moderators', 'community'],
        ];
    }

    /**
     * Rows for the page, grouped. Row: key, label, on (?bool: null = not switchable), href, given (accounts, gc, bc,
     * premium, items, times over the period). Ledger sources no mechanic claims go to one «Інше» row.
     * @return array{groups: array<string, list<array>>, days: int}
     */
    public static function overview(int $days = 7): array
    {
        $to = time();
        $stats = Domain\BonusLedger::stats($to - $days * 86400, $to + 1)['rows'];
        $bySource = [];
        foreach ($stats as $r) {
            $bySource[(string) $r['source']] = $r;
        }
        $zero = ['accounts' => 0, 'gc' => 0, 'bc' => 0, 'premium' => 0, 'items' => 0, 'times' => 0];
        $groups = [];
        $claimed = [];
        foreach (self::mechanics() as $key => [$label, $sources, $check, $href, $group]) {
            $given = $zero;
            foreach ($sources as $src) {
                $claimed[$src] = true;
                foreach ($zero as $k => $ignored) {
                    $given[$k] += (int) ($bySource[$src][$k] ?? 0);
                }
            }
            $groups[$group][] = ['key' => $key, 'label' => self::label($label, $key), 'on' => self::isOn($check), 'href' => $href, 'given' => $given];
        }
        $other = $zero;
        foreach ($bySource as $src => $r) {
            if (!isset($claimed[$src])) {
                foreach ($zero as $k => $ignored) {
                    $other[$k] += (int) ($r[$k] ?? 0);
                }
            }
        }
        if ($other['times'] > 0) {
            $groups['community'][] = ['key' => 'other', 'label' => t('bstat.src_other'), 'on' => null, 'href' => '/admin/bonus-stats', 'given' => $other];
        }
        return ['groups' => $groups, 'days' => $days];
    }

    private static function label(string $key, string $fallback): string
    {
        $t = t($key);
        return $t !== $key ? $t : $fallback;
    }

    /** null: always on / unknown (a broken check never breaks the page). */
    private static function isOn(?callable $check): ?bool
    {
        if ($check === null) {
            return null;
        }
        try {
            if (is_array($check) && (new \ReflectionMethod($check[0], $check[1]))->getNumberOfRequiredParameters() > 0) {
                return null;
            }
            return (bool) $check();
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return null;
        }
    }
}
