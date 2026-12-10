<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;

/**
 * What the site's tables hold, for deleting one account (AccountDeletion) and for clearing the site for a fresh start
 * (SiteWipe). The game logs in with the site's `user` / `auth_tokens` rows (game/samapi/Login.php): a site account is
 * the game account (user.userId = the game's AccountID).
 */
final class SiteData
{
    /** Columns that point at an account: by site id (user.id) or, for the game ones, by user.userId. */
    private const ID_COLUMNS = ['user_id', 'sender_id', 'receiver_id', 'referred_id', 'referrer_id', 'donor_user_id', 'student_user_id', 'mentor_user_id'];
    private const ACCOUNT_COLUMNS = ['AccountID', 'account_id'];

    /**
     * Rows an account keeps when it is deleted (shown as «Видалений акаунт #id»): money, accounting and audit, history
     * other players are part of, and what it gave away (treasury lots belong to the guild now).
     */
    public const KEEP_ON_DELETE = ['payments', 'transaction_logs', 'transaction_logs_history', 'bonus_ledger', 'billnotable', 'billnotable_history',
        'gifts', 'mass_credit_log', 'delivery_actions', 'ban_history', 'referral_earnings', 'moderator_rewards', 'contest_results', 'art_prizes',
        'giveaway_winners', 'guild_treasury', 'guild_treasury_log', 'guild_fund_gc', 'guild_fund_gc_shares', 'deleted_accounts', 'account_deletion_queue'];

    /**
     * Fresh start, table by table. 'keep' = untouched; 'clear' = every row removed; 'accounts' = accounts, balances and
     * logins, handled by the preset (SiteWipe). A table not listed here is never touched (the preview shows it).
     */
    public const WIPE = [
        // settings and content
        'shop_items' => 'keep', 'server_settings' => 'keep', 'server_bonuses' => 'keep', 'site_events' => 'keep', 'launch_campaigns' => 'keep',
        'elections' => 'keep', 'art_contests' => 'keep', 'art_prizes' => 'keep', 'contest_weeks' => 'keep', 'posts' => 'keep', 'gallery' => 'keep',
        'guids' => 'keep', 'giveaways' => 'keep', 'giveaway_winners' => 'keep',
        // money, accounting, audit: always kept
        'payments' => 'keep', 'transaction_logs' => 'keep', 'transaction_logs_history' => 'keep', 'bonus_ledger' => 'keep', 'billnotable' => 'keep',
        'billnotable_history' => 'keep', 'gifts' => 'keep', 'mass_credit_jobs' => 'keep', 'mass_credit_log' => 'keep', 'delivery_actions' => 'keep',
        'ban_history' => 'keep', 'referral_earnings' => 'keep', 'moderator_rewards' => 'keep', 'deleted_accounts' => 'keep', 'account_deletion_queue' => 'keep',
        // accounts, balances, logins: by preset
        'user' => 'accounts', 'user_balances' => 'accounts', 'legacy_balances' => 'accounts', 'user_sessions' => 'accounts', 'auth_tokens' => 'accounts',
        'push_subscriptions' => 'accounts', 'user_prefs' => 'accounts', 'chat_email_prefs' => 'accounts',
        // player progress and economy
        'user_inventory' => 'clear', 'user_case_status' => 'clear', 'send_queue' => 'clear', 'resend_log' => 'clear', 'daily_purchase_history' => 'clear',
        'server_gc_spend' => 'clear', 'bp_progress' => 'clear', 'bp_claims' => 'clear', 'bp_paid' => 'clear', 'bp_game_xp' => 'clear',
        'vip_reward_claims' => 'clear', 'checkin_days' => 'clear', 'checkin_bonus' => 'clear', 'login_streaks' => 'clear', 'login_streak_rewards' => 'clear',
        'quest_claims' => 'clear', 'first_steps_claims' => 'clear', 'newbie_bonus_claims' => 'clear', 'comeback_claims' => 'clear',
        'account_birthday_claims' => 'clear', 'hero_path_claims' => 'clear', 'holiday_claims' => 'clear', 'wheel_spins' => 'clear',
        'predictions' => 'clear', 'prediction_results' => 'clear', 'topup_ladder_claims' => 'clear', 'rating_reward_claims' => 'clear',
        'server_goal_claims' => 'clear', 'server_bonus_claims' => 'clear', 'guild_reward_claims' => 'clear', 'guild_goal_claims' => 'clear',
        'guild_treasury' => 'clear', 'guild_treasury_log' => 'clear', 'guild_fund_gc' => 'clear', 'guild_fund_gc_payouts' => 'clear', 'guild_fund_gc_shares' => 'clear',
        'mentors' => 'clear', 'mentorships' => 'clear', 'mentorship_claims' => 'clear', 'referrals' => 'clear', 'referral_claims' => 'clear',
        'reward_reminders' => 'clear', 'user_badges' => 'clear', 'art_entries' => 'clear', 'art_votes' => 'clear', 'election_votes' => 'clear',
        'election_candidates' => 'clear', 'contest_results' => 'clear', 'launch_preregs' => 'clear', 'site_event_opens' => 'clear', 'social_posts' => 'clear',
        // from the game (filled again by the sync once the servers run)
        'characters' => 'clear', 'char_snapshots' => 'clear', 'account_activity' => 'clear', 'game_account_vip' => 'clear', 'game_login' => 'clear',
        'gw_channel_kpi' => 'clear', 'gw_chat_log' => 'clear', 'gw_infinite_realm_stats' => 'clear', 'gw_payments' => 'clear', 'gw_player_sessions' => 'clear',
        'gw_pvp_matches' => 'clear', 'gw_server_kpi' => 'clear', 'gw_server_status' => 'clear',
        // chat, notifications, logs
        'messages' => 'clear', 'chat_groups' => 'clear', 'chat_group_members' => 'clear', 'chat_group_reads' => 'clear', 'chat_support_replies' => 'clear',
        'chat_email_queue' => 'clear', 'chat_email_sent' => 'clear', 'typing_status' => 'clear', 'comments' => 'clear', 'comment_reactions' => 'clear',
        'post_reactions' => 'clear', 'user_notifications' => 'clear', 'login_history' => 'clear', 'login_attempts' => 'clear',
    ];

    /** Every base table of the site's database. @return list<string> */
    public static function tables(): array
    {
        return array_column(Db::get()->all(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        ), 'TABLE_NAME');
    }

    /**
     * Columns pointing at an account, in every table but `user`.
     * @return list<array{table: string, column: string, by: 'id'|'account'}>
     */
    public static function userRefs(): array
    {
        $cols = [...self::ID_COLUMNS, ...self::ACCOUNT_COLUMNS];
        $in = implode(',', array_fill(0, count($cols), '?'));
        $out = [];
        foreach (Db::get()->all("SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c
                JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE'
                WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME IN ($in) AND c.TABLE_NAME <> 'user' ORDER BY c.TABLE_NAME, c.COLUMN_NAME", $cols) as $r) {
            $out[] = ['table' => (string) $r['t'], 'column' => (string) $r['c'], 'by' => in_array($r['c'], self::ACCOUNT_COLUMNS, true) ? 'account' : 'id'];
        }
        return $out;
    }

    /** Tables with a `username` column besides `user` (names written at the time: payments, gifts, posts ...). @return list<string> */
    public static function usernameTables(): array
    {
        return array_column(Db::get()->all("SELECT c.TABLE_NAME t FROM information_schema.COLUMNS c
                JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE'
                WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'username' AND c.TABLE_NAME NOT IN ('user', 'deleted_accounts') ORDER BY c.TABLE_NAME"), 't');
    }

    /** The name a deleted account shows everywhere. */
    public static function deletedName(int $id): string
    {
        return 'Видалений акаунт #' . $id;
    }

    public static function isDeleted(array $user): bool
    {
        return (string) ($user['username'] ?? '') === self::deletedName((int) $user['id']);
    }
}
