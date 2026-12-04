<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\QuestException;
use Sam\Domain\Quests;
use Sam\Repo\BalanceException;

/** Daily and weekly quests: cabinet → Quests (progress, claim) and Admin → Quests (the list, rewards). */
final class QuestController
{
    public function index(Request $request): void
    {
        render('cabinet/quests', [
            'title' => t('quest.title'),
            'on' => Quests::enabled(),
            'quests' => Quests::enabled() ? Quests::overview(Auth::user()) : ['daily' => [], 'weekly' => [], 'monthly' => []],
            'resetDaily' => Quests::resetAt('daily'),
            'resetWeekly' => Quests::resetAt('weekly'),
        ]);
    }

    public function claim(Request $request): void
    {
        try {
            $r = Quests::claim(Auth::user(), $request->input('quest'));
            $parts = array_map([BattlePassController::class, 'rewardLabel'], $r['rewards']);
            if ($r['xp'] > 0) {
                $parts[] = t('quest.xp', ['n' => $r['xp']]);
            }
            Session::flash('success', t('quest.claimed', ['quest' => self::title($r['quest']), 'reward' => implode(', ', $parts)]));
        } catch (QuestException $e) {
            Session::flash('error', t('quest.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/quests');
    }

    /** Calendar: mark today. */
    public function calendarMark(Request $request): void
    {
        $this->calendar(static fn () => \Sam\Domain\CheckinCalendar::mark(Auth::user()), 'cal.marked_ok');
    }

    /** Calendar: buy back a missed day of this month for G-Coins. */
    public function calendarBuy(Request $request): void
    {
        $day = (int) $request->input('day');
        $this->calendar(static fn () => \Sam\Domain\CheckinCalendar::buy(Auth::user(), $day), 'cal.bought_ok');
    }

    /** Calendar: an extra reward for marked days. */
    public function calendarBonus(Request $request): void
    {
        $days = (int) $request->input('days');
        $this->calendar(static fn () => \Sam\Domain\CheckinCalendar::claimBonus(Auth::user(), $days), 'cal.bonus_ok');
    }

    private function calendar(callable $fn, string $ok): never
    {
        try {
            $reward = $fn();
            Session::flash('success', t($ok, ['reward' => $reward ? BattlePassController::rewardLabel($reward) : '—']));
        } catch (QuestException $e) {
            Session::flash('error', t('cal.err_' . $e->getMessage(), ['n' => \Sam\Domain\CheckinCalendar::settings()['price']]));
        }
        redirect('/cabinet/quests#calendar');
    }

    public function adminCalendarSave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\CheckinCalendar::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = \Sam\Domain\CheckinCalendar::settings();
                Audit::log('checkin_calendar', null, ['on' => $s['on'], 'price' => $s['price'], 'days' => count($s['days']), 'bonuses' => array_column($s['bonuses'], 'days')]);
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/quests#calendar');
    }

    /** "Play 60 minutes" - the quest's text from its type and target. */
    public static function title(array $q): string
    {
        return t('quest.t_' . $q['type'] . ($q['period'] === 'weekly' && in_array($q['type'], ['login'], true) ? '_week' : ''), ['n' => number((int) $q['target'])]);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/quests', [
            'title' => t('quest.admin_title'),
            'settings' => Quests::settings(),
            'ready' => Quests::ready(),
            'streak' => \Sam\Domain\LoginStreak::settings(),
            'streakReady' => \Sam\Domain\LoginStreak::ready(),
            'comeback' => \Sam\Domain\Comeback::settings(),
            'comebackReady' => \Sam\Domain\Comeback::ready(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Quests::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = Quests::settings();
                Audit::log('quests', null, ['on' => $s['on'], 'quests' => array_map(static fn ($q) => $q['period'] . ':' . $q['type'] . ':' . $q['target'] . ($q['on'] ? '' : ':off'), $s['quests'])]);
                Session::flash('success', t('quest.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/quests');
    }

    /** The welcome-back gift (cabinet block). */
    public function comebackClaim(Request $request): void
    {
        try {
            $rewards = \Sam\Domain\Comeback::claim(Auth::user());
            Session::flash('success', t('comeback.claimed', ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))]));
        } catch (\Sam\Domain\ComebackException $e) {
            Session::flash('error', t('comeback.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/bonuses#comeback');
    }

    public function adminComebackSave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\Comeback::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = \Sam\Domain\Comeback::settings();
                Audit::log('comeback', null, ['on' => $s['on'], 'window' => $s['window'], 'cooldown' => $s['cooldown'], 'tiers' => array_column($s['tiers'], 'days')]);
                Session::flash('success', t('comeback.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/quests#comeback');
    }

    public function adminStreakSave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\LoginStreak::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = \Sam\Domain\LoginStreak::settings();
                Audit::log('login_streak', null, ['on' => $s['on'], 'days' => array_column($s['milestones'], 'day')]);
                Session::flash('success', t('streak.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/quests#streak');
    }
}
