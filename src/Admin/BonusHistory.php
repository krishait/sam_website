<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;

/**
 * Admin → Користувачі → акаунт → «Отримані бонуси»: every bonus the account ever took that the database keeps, from the
 * claim table of each mechanic (only the tables that exist), newest first. Rewards: as the claim row stored them, else
 * the rows the shared reward code wrote to bonus_ledger at the same moment (claims older than the ledger then show none).
 * Row: at (unix), source (bstat.src_* key suffix), detail, rewards (list|null), coins (?array{amount, currency}).
 */
final class BonusHistory
{
    public const PER_PAGE = 50;
    private const MAX_PER_SOURCE = 500;

    /** @return array{rows: list<array>, total: int, sources: array<string, int>} */
    public static function forUser(array $user, string $source = '', int $page = 1): array
    {
        $rows = [];
        foreach (self::queries($user) as $src => $q) {
            if (!self::has($q[0])) {
                continue;
            }
            try {
                foreach (Db::get()->all($q[1] . ' LIMIT ' . self::MAX_PER_SOURCE, $q[2]) as $r) {
                    $rows[] = ($q[3])($r) + ['source' => $src];
                }
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e); // one table with another shape never hides the rest
            }
        }
        // Rewards from the ledger for the claims that do not keep them.
        $ledger = self::has('bonus_ledger') ? Db::get()->all('SELECT source, type, amount, item_id, created_at FROM bonus_ledger WHERE user_id = ? ORDER BY id', [(int) $user['id']]) : [];
        foreach ($rows as &$row) {
            if ($row['rewards'] === null && isset($row['ledger'])) {
                $found = [];
                foreach ($ledger as $l) {
                    if ($l['source'] === $row['ledger'] && abs(strtotime((string) $l['created_at']) - $row['at']) <= 2) {
                        $found[] = match ($l['type']) {
                            'gc' => ['type' => 'coins', 'amount' => (int) $l['amount']],
                            'bc' => ['type' => 'bc_any', 'amount' => (int) $l['amount']],
                            'premium' => ['type' => 'premium', 'amount' => (int) $l['amount']],
                            default => ['type' => 'item', 'amount' => (int) $l['amount'], 'item' => (int) $l['item_id']],
                        };
                    }
                }
                $row['rewards'] = $found ?: null;
            }
        }
        unset($row);
        $sources = array_count_values(array_column($rows, 'source'));
        arsort($sources);
        if ($source !== '') {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['source'] === $source));
        }
        usort($rows, static fn ($a, $b) => $b['at'] <=> $a['at']);
        return ['rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), 'total' => count($rows), 'sources' => $sources];
    }

    /** source => [table, SQL, params, fn(row): array{at, detail, rewards, ledger?, coins?}] */
    private static function queries(array $user): array
    {
        $id = (int) $user['id'];
        $at = static fn ($v): int => (int) strtotime((string) $v);
        $j = static fn ($v): ?array => self::rewards($v);
        return [
            'VipRewards' => ['vip_reward_claims', 'SELECT level, server_id, character_id, claimed_at FROM vip_reward_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => t('bhist.vip', ['n' => $r['level']]) . ($r['character_id'] ? ' → #' . $r['character_id'] : ''), 'rewards' => null, 'ledger' => 'VipRewards']],
            'BattlePass' => ['bp_claims', 'SELECT season, level, track, claimed_at FROM bp_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['season'] . ' · ' . t('bhist.level', ['n' => $r['level']]) . ' (' . t('bp.' . $r['track']) . ')', 'rewards' => null, 'ledger' => 'BattlePass']],
            'Quests' => ['quest_claims', 'SELECT period, quest_id, rewards, claimed_at FROM quest_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['period'] . ' · ' . $r['quest_id'], 'rewards' => $j($r['rewards'])]],
            'CheckinCalendar' => ['checkin_days', 'SELECT month, day, kind, price, rewards, created_at FROM checkin_days WHERE user_id = ? ORDER BY created_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => $r['month'] . '-' . str_pad((string) $r['day'], 2, '0', STR_PAD_LEFT) . ($r['kind'] === 'bought' ? ' · ' . t('bhist.bought', ['n' => $r['price']]) : ''), 'rewards' => $j($r['rewards'])]],
            'CheckinBonus' => ['checkin_bonus', 'SELECT month, days, rewards, claimed_at FROM checkin_bonus WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['month'] . ' · ' . t('cal.bonus_n', ['n' => $r['days']]), 'rewards' => $j($r['rewards'])]],
            'HolidayCalendar' => ['holiday_claims', 'SELECT cal, day, kind, price, claimed_at FROM holiday_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['cal'] . ' · ' . ((int) $r['day'] === 0 ? t('hcal.grand') : t('bhist.day', ['n' => $r['day']])) . ($r['kind'] === 'bought' ? ' · ' . t('bhist.bought', ['n' => $r['price']]) : ''), 'rewards' => null, 'ledger' => 'HolidayCalendar']],
            'LoginStreak' => ['login_streak_rewards', 'SELECT day, streak, rewards FROM login_streak_rewards WHERE user_id = ? ORDER BY day DESC', [$id],
                static fn ($r) => ['at' => $at($r['day']), 'detail' => t('bhist.streak', ['n' => $r['streak']]), 'rewards' => $j($r['rewards'])]],
            'Comeback' => ['comeback_claims', 'SELECT gap_days, rewards, claimed_at FROM comeback_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => t('bhist.gap', ['n' => $r['gap_days']]), 'rewards' => $j($r['rewards'])]],
            'ModRewards' => ['moderator_rewards', 'SELECT day, rewards, created_at FROM moderator_rewards WHERE user_id = ? ORDER BY created_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => (string) $r['day'], 'rewards' => $j($r['rewards'])]],
            'ServerBonus' => ['server_bonus_claims', 'SELECT bonus_id, rewards, claimed_at FROM server_bonus_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => '#' . $r['bonus_id'], 'rewards' => $j($r['rewards'])]],
            'Newbie' => ['newbie_bonus_claims', 'SELECT rewards, claimed_at FROM newbie_bonus_claims WHERE user_id = ?', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => '', 'rewards' => $j($r['rewards'])]],
            'ServerLaunch' => ['launch_preregs', 'SELECT campaign_id, rewards, claimed_at FROM launch_preregs WHERE user_id = ? AND claimed_at IS NOT NULL ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => '#' . $r['campaign_id'], 'rewards' => $j($r['rewards'])]],
            'GuildRewards' => ['guild_reward_claims', "SELECT server_id, row_key, period, character_id, claimed_at FROM guild_reward_claims WHERE user_id = ? AND row_key <> 'fund' ORDER BY claimed_at DESC", [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => 'S' . $r['server_id'] . ' · ' . ($r['row_key'] === 'none' ? t('gbonus.row_none') : \Sam\Domain\Guilds::territoryName((int) $r['row_key'])) . ' · ' . $r['period'], 'rewards' => null, 'ledger' => 'GuildRewards']],
            'GuildFund' => ['guild_reward_claims', "SELECT server_id, period, league_id, claimed_at FROM guild_reward_claims WHERE user_id = ? AND row_key = 'fund' ORDER BY claimed_at DESC", [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => 'S' . $r['server_id'] . ' · #' . $r['league_id'] . ' · ' . $r['period'], 'rewards' => null, 'ledger' => 'GuildFund']],
            'GuildGoals' => ['guild_goal_claims', 'SELECT server_id, week, goal_id, claimed_at FROM guild_goal_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => 'S' . $r['server_id'] . ' · ' . $r['week'] . ' · ' . $r['goal_id'], 'rewards' => null, 'ledger' => 'GuildGoals']],
            'ServerGoals' => ['server_goal_claims', 'SELECT server_id, week, goal_id, claimed_at FROM server_goal_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => 'S' . $r['server_id'] . ' · ' . $r['week'] . ' · ' . $r['goal_id'], 'rewards' => null, 'ledger' => 'ServerGoals']],
            'RatingRewards' => ['rating_reward_claims', 'SELECT server_id, board, week, place, claimed_at FROM rating_reward_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => 'S' . $r['server_id'] . ' · ' . t('rating.by_' . $r['board']) . ' · ' . t('rrew.place', ['n' => $r['place']]) . ' · ' . $r['week'], 'rewards' => null, 'ledger' => 'RatingRewards']],
            'AccountBirthday' => ['account_birthday_claims', 'SELECT years, claimed_at FROM account_birthday_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => t('bday.years_n', ['n' => $r['years']]), 'rewards' => null, 'ledger' => 'AccountBirthday']],
            'TopUpLadder' => ['topup_ladder_claims', 'SELECT month, step, claimed_at FROM topup_ladder_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['month'] . ' · ' . t('ladder.from', ['n' => number((int) $r['step'])]), 'rewards' => null, 'ledger' => 'TopUpLadder']],
            'Wheel' => ['wheel_spins', 'SELECT paid, prize, created_at FROM wheel_spins WHERE user_id = ? ORDER BY id DESC', [$id],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => (int) $r['paid'] > 0 ? t('bhist.paid', ['n' => $r['paid']]) : t('bhist.free'), 'rewards' => $r['prize'] !== '' ? $j($r['prize']) : []]],
            'Events' => ['site_event_opens', 'SELECT event_id, prize, paid, created_at FROM site_event_opens WHERE user_id = ? ORDER BY id DESC', [$id],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => '#' . $r['event_id'] . ((int) $r['paid'] > 0 ? ' · ' . t('bhist.paid', ['n' => $r['paid']]) : ''), 'rewards' => $j($r['prize'])]],
            'Predictions' => ['predictions', "SELECT server_id, week, terr_key, status, rewards, stake, payout, created_at FROM predictions WHERE user_id = ? AND status IN ('won', 'refunded') ORDER BY created_at DESC", [$id],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => 'S' . $r['server_id'] . ' · ' . $r['week'] . ' · ' . \Sam\Domain\Guilds::territoryName((int) $r['terr_key']) . ' · ' . t('bhist.pred_' . $r['status']),
                    'rewards' => (int) $r['stake'] > 0 ? [['type' => 'bc_any', 'amount' => (int) $r['payout']]] : $j($r['rewards'])]],
            'Contests' => ['contest_results', "SELECT week, cluster, category, place, rewards, status, delivered_at FROM contest_results WHERE user_id = ? AND status <> 'none' ORDER BY week DESC", [$id],
                static fn ($r) => ['at' => $at($r['delivered_at'] ?: $r['week']), 'detail' => 'S' . $r['cluster'] . ' · ' . $r['week'] . ' · ' . $r['category'] . ' · ' . t('rrew.place', ['n' => $r['place']]) . ' · ' . $r['status'], 'rewards' => $j($r['rewards'])]],
            'ArtContests' => ['art_prizes', 'SELECT contest_id, place, rewards, given_at FROM art_prizes WHERE user_id = ? ORDER BY given_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['given_at']), 'detail' => '#' . $r['contest_id'] . ' · ' . t('rrew.place', ['n' => $r['place']]), 'rewards' => $j($r['rewards'])]],
            'Badges' => ['user_badges', "SELECT badge, earned_at, rewards FROM user_badges WHERE user_id = ? AND rewards IS NOT NULL AND rewards <> '' AND rewards <> '[]' ORDER BY earned_at DESC", [$id],
                static fn ($r) => ['at' => $at($r['earned_at']), 'detail' => (string) $r['badge'], 'rewards' => $j($r['rewards'])]],
            'SocialBonus' => ['social_posts', "SELECT platform, status, rewards, reviewed_at, created_at FROM social_posts WHERE user_id = ? AND status = 'approved' ORDER BY id DESC", [$id],
                static fn ($r) => ['at' => $at($r['reviewed_at'] ?: $r['created_at']), 'detail' => (string) $r['platform'], 'rewards' => $j($r['rewards'])]],
            'Mentorship' => ['mentorship_claims', 'SELECT mentorship_id, milestone, side, status, rewards, claimed_at FROM mentorship_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => '#' . $r['mentorship_id'] . ' · ' . $r['side'] . ' · ' . $r['milestone'] . ' · ' . $r['status'], 'rewards' => $j($r['rewards'])]],
            'Referrals' => ['referral_claims', 'SELECT referred_id, side, claimed_at FROM referral_claims WHERE user_id = ? ORDER BY claimed_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['claimed_at']), 'detail' => $r['side'] . ' · #' . $r['referred_id'], 'rewards' => null, 'ledger' => 'Referrals']],
            'Payments' => ['payments', 'SELECT amount, action, order_id, created_at FROM payments WHERE user_id = ? AND action IN (?, ?, ?, ?) ORDER BY id DESC', [$id,
                \Sam\Domain\TopUp::X2_ACTION, \Sam\Domain\TopUp::HAPPY_ACTION, \Sam\Domain\FirstTopUp::ACTION, \Sam\Domain\Referrals::SHARE_ACTION],
                static fn ($r) => ['at' => $at($r['created_at']), 'detail' => t('bhist.pay_' . $r['action']) . ' · ' . $r['order_id'], 'rewards' => [['type' => 'coins', 'amount' => (int) $r['amount']]]]],
            'Giveaway' => ['giveaway_winners', 'SELECT giveaway_id, prize_amount, won_at FROM giveaway_winners WHERE user_id = ? ORDER BY won_at DESC', [$id],
                static fn ($r) => ['at' => $at($r['won_at']), 'detail' => '#' . $r['giveaway_id'], 'rewards' => [['type' => 'coins', 'amount' => (int) $r['prize_amount']]]]],
            'Cases' => ['gifts', 'SELECT gift_type, coins, Date FROM gifts WHERE username = ? ORDER BY id DESC', [(string) $user['username']],
                static fn ($r) => ['at' => $at($r['Date']), 'detail' => in_array((int) $r['gift_type'], [1, 2, 3, 4], true) ? t('bhist.case_' . (int) $r['gift_type']) : t('bhist.case_other', ['n' => (int) $r['gift_type']]), 'rewards' => [['type' => (int) $r['gift_type'] === 4 ? 'coins' : 'bc_any', 'amount' => (int) $r['coins']]]]],
            'MassCredit' => ['mass_credit_log', "SELECT j.id, j.currency, j.amount, j.reason, l.updated_at FROM mass_credit_log l JOIN mass_credit_jobs j ON j.id = l.job_id WHERE l.user_id = ? AND l.status = 'done' ORDER BY l.updated_at DESC", [$id],
                static fn ($r) => ['at' => $at($r['updated_at']), 'detail' => '#' . $r['id'] . ' · ' . $r['reason'], 'rewards' => [['type' => $r['currency'] === 'goldcoins' ? 'coins' : 'bc_any', 'amount' => (int) $r['amount']]]]],
        ];
    }

    /** Rewards from a stored JSON: a list, one reward, or {r: [...]} (quests); null when unknown. */
    private static function rewards(mixed $v): ?array
    {
        $d = is_string($v) ? json_decode($v, true) : $v;
        if (!is_array($d)) {
            return null;
        }
        if (isset($d['type'])) {
            return [$d];
        }
        if (isset($d['r']) && is_array($d['r'])) {
            return array_values(array_filter($d['r'], static fn ($x) => is_array($x) && isset($x['type'])));
        }
        return array_values(array_filter($d, static fn ($x) => is_array($x) && isset($x['type'])));
    }

    /** "100 GC, Преміум 3 дн." for a row's rewards ('bc_any' = B-Coins of a server not kept). */
    public static function label(?array $rewards): string
    {
        if ($rewards === null) {
            return '—';
        }
        if ($rewards === []) {
            return t('wheel.empty');
        }
        return implode(', ', array_map(static fn ($r) => $r['type'] === 'bc_any' ? number((int) $r['amount']) . ' BC'
            : \Sam\Controller\BattlePassController::rewardLabel($r), $rewards));
    }

    private static function has(string $table): bool
    {
        static $tables = null;
        $tables ??= array_flip(array_column(Db::get()->all('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 't'));
        return isset($tables[$table]);
    }
}
