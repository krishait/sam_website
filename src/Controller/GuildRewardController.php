<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\GuildRewardException;
use Sam\Domain\GuildFundGc;
use Sam\Domain\GuildGoals;
use Sam\Domain\GuildRewards;
use Sam\Domain\GuildTreasury;
use Sam\Domain\GuildTreasuryException;
use Sam\Game\Iweb;
use Sam\Repo\BalanceException;

/** Guild bonuses: cabinet → Guild bonuses (claim) and Admin → Guild bonuses (rewards per territory, period, rules). */
final class GuildRewardController
{
    public function rewards(Request $request): void
    {
        self::settleFundGc();
        render('cabinet/guild_rewards', [
            'title' => t('gbonus.title'),
            'rows' => GuildRewards::overview(Auth::user()),
            'fund' => \Sam\Domain\GuildFund::overview(Auth::user()),
            'settings' => GuildRewards::settings(),
            'ready' => GuildRewards::ready(),
            'reset' => GuildRewards::nextReset(),
            'goals' => GuildGoals::overview(Auth::user()),
            'goalDays' => GuildGoals::settings()['min_days'],
            'treasury' => GuildTreasury::enabled() ? GuildTreasury::overview(Auth::user()) : [],
            'treasuryOn' => GuildTreasury::enabled(),
            'treasurySettings' => GuildTreasury::settings(),
            'donatable' => GuildTreasury::enabled() ? GuildTreasury::donatable((int) Auth::user()['id']) : [],
            'fundGc' => GuildFundGc::overview(Auth::user()),
            'fundGcSettings' => GuildFundGc::settings(),
        ]);
    }

    // ---- G-Coins for the guild fund, shared equally ----

    /** POST /cabinet/guild-fund/donate: G-Coins of the account into the fund of a character's guild (final). */
    public function fundGcDonate(Request $request): void
    {
        try {
            $r = GuildFundGc::donate(Auth::user(), $request->input('character'), (int) $request->input('amount'));
            Session::flash('success', t('gfgc.donated', ['n' => $r['amount'], 'guild' => $r['guild'], 't' => ltime_text(GuildFundGc::nextPayout()->getTimestamp(), 'd.m H:i')]));
        } catch (GuildRewardException $e) {
            $s = GuildFundGc::settings();
            Session::flash('error', t('gfgc.err_' . $e->getMessage(), ['min' => $s['min_amount'], 'max' => $s['max_amount']]));
        } catch (BalanceException $e) {
            Session::flash('error', t($e->getMessage() === 'not_enough_funds' ? 'gfgc.err_funds' : 'balance.balance_integrity'));
        }
        redirect('/cabinet/guild-rewards#fund-gc');
    }

    /** Pays out finished periods when a guild page is opened (cron does it too); never breaks the page. */
    private static function settleFundGc(): void
    {
        try {
            GuildFundGc::settle();
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        }
    }

    /** POST /admin/guild-fund-gc: on/off, days in the guild, days since the last login, min / max donation. */
    public function adminFundGcSave(Request $request): void
    {
        try {
            $bad = GuildFundGc::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('guild_fund_gc', null, GuildFundGc::settings());
                Session::flash('success', t('gbonus.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#fund-gc');
    }

    /** POST /admin/guild-fund-gc/not-twin: user, reason (mark) or remove=1 (undo). */
    public function adminFundGcNotTwin(Request $request): void
    {
        $userId = (int) $request->input('user');
        $remove = $request->input('remove') !== '';
        $reason = trim($request->input('reason'));
        try {
            if ($userId < 1 || \Sam\Core\Db::get()->value('SELECT id FROM user WHERE id = ?', [$userId]) === null) {
                Session::flash('error', t('gfgc.nt_err_user'));
            } elseif (!$remove && $reason === '') {
                Session::flash('error', t('gfgc.nt_err_reason'));
            } else {
                $admin = Auth::user();
                GuildFundGc::setNotTwin($userId, $remove ? null : $reason, (string) ($admin['username'] ?? ''));
                Audit::log($remove ? 'guild_fund_gc_twin' : 'guild_fund_gc_not_twin', ['id' => $userId], $remove ? [] : ['reason' => $reason]);
                Session::flash('success', t($remove ? 'gfgc.nt_removed' : 'gfgc.nt_added'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#fund-gc-linked');
    }

    public function claim(Request $request): void
    {
        // Sending to the character may take a while: unsent items stay in the inventory either way.
        ignore_user_abort(true);
        set_time_limit(120);
        try {
            $r = GuildRewards::claim(Auth::user(), $request->input('row'), $request->input('character'));
            $labels = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r['rewards']));
            $msg = t('gbonus.claimed', ['row' => $r['name'], 'reward' => $labels]);
            if ($r['sent']) {
                $msg .= ' ' . t('vip.sent_to', ['name' => char_name($r['character'])]);
            }
            if (array_filter($r['kept'], static fn ($k) => $k['reason'] === Iweb::NO_ANSWER)) {
                $msg .= ' ' . t('vip.uncertain');
            } elseif (array_filter($r['kept'], static fn ($k) => $k['reason'] === Iweb::MAILBOX_FULL)) {
                $msg .= ' ' . t('vip.mailbox_full');
            } elseif ($r['kept']) {
                $msg .= ' ' . t('vip.kept_in_inventory');
            }
            Session::flash($r['kept'] ? 'warn' : 'success', $msg);
        } catch (GuildRewardException $e) {
            Session::flash('error', t('gbonus.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/guild-rewards');
    }

    /** POST /cabinet/guild-rewards/fund: the account's part of its guild's fund. */
    public function fundClaim(Request $request): void
    {
        try {
            $r = \Sam\Domain\GuildFund::claim(Auth::user(), $request->input('character'));
            Session::flash('success', t('gfund.claimed', ['reward' => BattlePassController::rewardLabel($r['reward']), 'guild' => $r['guild']]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t('gbonus.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/guild-rewards#fund');
    }

    /** POST /admin/guild-fund: on/off, currency, coins per territory. */
    public function adminFundSave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\GuildFund::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('guild_fund', null, \Sam\Domain\GuildFund::settings());
                Session::flash('success', t('gbonus.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#fund');
    }

    // ---- guild goals ----

    public function goalClaim(Request $request): void
    {
        try {
            $r = GuildGoals::claim(Auth::user(), $request->input('goal'), $request->input('character'));
            Session::flash('success', t('ggoal.claimed', ['goal' => self::goalTitle($r['goal']),
                'reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r['rewards']))]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t('gbonus.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/guild-rewards#goals');
    }

    /** "Guild: +3% power" from a goal's type and target. */
    public static function goalTitle(array $g): string
    {
        return t('ggoal.t_' . $g['type'], ['n' => number((int) $g['target'])]);
    }

    public function adminGoalsSave(Request $request): void
    {
        try {
            $bad = GuildGoals::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = GuildGoals::settings();
                Audit::log('guild_goals', null, ['on' => $s['on'], 'min_days' => $s['min_days'],
                    'goals' => array_map(static fn ($g) => $g['type'] . ':' . $g['target'] . ($g['on'] ? '' : ':off'), $s['goals'])]);
                Session::flash('success', t('ggoal.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#goals');
    }

    // ---- guild treasury ----

    public function treasuryDonate(Request $request): void
    {
        $this->treasury(static function () use ($request): string {
            $r = GuildTreasury::donate(Auth::user(), $request->input('character'), (int) $request->input('slot_id'), (int) $request->input('qty'));
            return t('treasury.donated', ['n' => $r['qty'], 'item' => $r['name'], 'guild' => $r['guild']]);
        });
    }

    public function treasuryTake(Request $request): void
    {
        $this->treasury(static function () use ($request): string {
            $r = GuildTreasury::take(Auth::user(), (int) $request->input('lot'), (int) $request->input('qty'), $request->input('for'));
            return t('treasury.taken', ['n' => $r['qty'], 'item' => $r['name']]);
        });
    }

    public function treasuryWithdraw(Request $request): void
    {
        $this->treasury(static function () use ($request): string {
            $r = GuildTreasury::withdraw(Auth::user(), (int) $request->input('lot'));
            return t('treasury.withdrawn', ['n' => $r['qty'], 'item' => $r['name']]);
        });
    }

    /** Runs one treasury action and flashes its result. */
    private function treasury(callable $fn): void
    {
        try {
            Session::flash('success', $fn());
        } catch (GuildTreasuryException $e) {
            $s = GuildTreasury::settings();
            Session::flash('error', t('treasury.err_' . $e->getMessage(), ['n' => $s['daily_takes'], 'max' => $s['take_max'], 'days' => $s['min_days']]));
        }
        redirect('/cabinet/guild-rewards#treasury');
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        self::settleFundGc();
        render('admin/guild_rewards', [
            'fundGc' => GuildFundGc::settings(),
            'fundGcReady' => GuildFundGc::ready(),
            'fundGcDonations' => GuildFundGc::recent(100),
            'fundGcPayouts' => GuildFundGc::payouts(50),
            'fundGcLinked' => GuildFundGc::linked(),
            'fundGcNotTwins' => GuildFundGc::notTwins(),
            'title' => t('gbonus.admin_title'),
            'settings' => GuildRewards::settings(),
            'ready' => GuildRewards::ready(),
            'treasury' => GuildTreasury::settings(),
            'treasuryReady' => GuildTreasury::ready(),
            // ?loophole=1: who may have sent treasury items to another character before the fix (counted on request only)
            'loophole' => $request->query('loophole') === '1' ? GuildTreasury::loopholeReport() : null,
            'goals' => GuildGoals::settings(),
            'fund' => \Sam\Domain\GuildFund::settings(),
            'goalsReady' => GuildGoals::ready(),
            // Same item list as the VIP / battle pass editors: every site item but the 'test' category.
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = GuildRewards::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = GuildRewards::settings();
                Audit::log('guild_rewards', null, ['period' => $s['period'], 'min_days' => $s['min_days'], 'min_level' => $s['min_level'],
                    'rows' => array_keys(array_filter($s['rows'], static fn ($r) => $r['on'] && $r['rewards']))]);
                Session::flash('success', t('gbonus.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards');
    }

    /** Admin → Бонуси гільдій → Purgatory Island schedule (one battle Sunday + time; every 14 days). */
    public function adminPurgatorySave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\Purgatory::save((string) $request->input('ref'), (string) $request->input('time'));
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                $s = \Sam\Domain\Purgatory::settings();
                Audit::log('purgatory_schedule', null, $s + ['next' => \Sam\Domain\Purgatory::nextBattle()?->format('Y-m-d H:i')]);
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#purgatory');
    }

    /** POST /admin/guild-treasury/return-all: every leftover back to its donor, the treasury off. */
    public function adminTreasuryReturnAll(Request $request): void
    {
        try {
            $r = GuildTreasury::returnAll();
            Audit::log('guild_treasury_return_all', null, $r);
            Session::flash('success', t('treasury.returned_all', ['lots' => $r['lots'], 'n' => $r['items'], 'donors' => $r['donors']]));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#treasury');
    }

    public function adminTreasurySave(Request $request): void
    {
        try {
            $bad = GuildTreasury::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                Audit::log('guild_treasury', null, GuildTreasury::settings());
                Session::flash('success', t('treasury.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/guild-rewards#treasury');
    }
}
