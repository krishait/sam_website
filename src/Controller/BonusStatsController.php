<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\BonusLedger;
use Sam\Domain\GuildRewardException;
use Sam\Domain\TopUpLadder;
use Sam\Repo\BalanceException;

/** The monthly top-up ladder (claim, admin settings) and Admin → Статистика бонусів. */
final class BonusStatsController
{
    public const PERIODS = ['today' => 0, '7' => 7, '30' => 30, '90' => 90, 'month' => -1];

    public function ladderClaim(Request $request): void
    {
        try {
            $r = TopUpLadder::claim(Auth::user(), (int) $request->input('step'));
            Session::flash('success', t('ladder.claimed', ['n' => number((int) $request->input('step')), 'reward' => BonusCenterController::labels($r)]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t('ladder.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/topup#ladder');
    }

    public function adminLadderSave(Request $request): void
    {
        try {
            $bad = TopUpLadder::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('topup_ladder', null, TopUpLadder::settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/payments#ladder');
    }

    /** POST /admin/bonus-stats/cap: the daily cap of free G-Coins per account (0 = none). */
    public function capSave(Request $request): void
    {
        $gc = (int) $request->input('gc');
        if ($gc < 0 || $gc > 100_000_000) {
            Session::flash('error', t('admin.fields_bad', ['fields' => t('bcap.field')]));
        } else {
            try {
                BonusLedger::saveCap($gc);
                Audit::log('bonus_cap', null, ['gc' => $gc]);
                Session::flash('success', t('admin.done'));
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
                Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
            }
        }
        redirect('/admin/bonus-stats#cap');
    }

    /** GET /admin/bonus-stats?period=today|7|30|90|month */
    public function admin(Request $request): void
    {
        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : '7';
        $tz = app_tz();
        $today = new \DateTimeImmutable('today', $tz);
        $from = match ($period) {
            'today' => $today,
            'month' => $today->modify('first day of this month'),
            default => $today->modify('-' . (self::PERIODS[$period] - 1) . ' days'),
        };
        $to = $today->modify('+1 day');
        render('admin/bonus_stats', [
            'title' => t('bstat.title'),
            'period' => $period,
            'from' => $from->getTimestamp(),
            'to' => $to->getTimestamp(),
            'ready' => BonusLedger::ready(),
            'stats' => BonusLedger::stats($from->getTimestamp(), $to->getTimestamp()),
            'top' => BonusLedger::top($from->getTimestamp(), $to->getTimestamp()),
            'cap' => BonusLedger::cap(),
            'capHits' => BonusLedger::capHits(),
        ]);
    }

    /** Readable name of a ledger source (the mechanic's class). */
    public static function sourceName(string $source): string
    {
        $key = 'bstat.src_' . $source;
        $t = t($key);
        return $t !== $key ? $t : $source;
    }
}
