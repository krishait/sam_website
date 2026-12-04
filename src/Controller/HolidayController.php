<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\HolidayCalendar;
use Sam\Domain\QuestException;

/** Holiday calendar: taking today's gift, buying back a missed day, the grand prize (cabinet), and the admin settings. */
final class HolidayController
{
    public function take(Request $request): void
    {
        $this->run(static fn () => HolidayCalendar::take(Auth::user()), 'hcal.taken_ok');
    }

    public function buy(Request $request): void
    {
        $day = (int) $request->input('day');
        $this->run(static fn () => HolidayCalendar::buy(Auth::user(), $day), 'cal.bought_ok');
    }

    public function grand(Request $request): void
    {
        $this->run(static fn () => HolidayCalendar::claimGrand(Auth::user()), 'hcal.grand_ok');
    }

    private function run(callable $fn, string $ok): never
    {
        try {
            $reward = $fn();
            Session::flash('success', t($ok, ['reward' => $reward ? BattlePassController::rewardLabel($reward) : '—']));
        } catch (QuestException $e) {
            Session::flash('error', in_array($e->getMessage(), ['off', 'day'], true) ? t('hcal.err_' . $e->getMessage()) : t('cal.err_' . $e->getMessage(), ['n' => HolidayCalendar::settings()['price']]));
        }
        redirect('/bonuses#holiday');
    }

    public function admin(Request $request): void
    {
        render('admin/holiday', [
            'title' => t('hcal.admin_title'),
            'ready' => HolidayCalendar::ready(),
            'settings' => HolidayCalendar::settings(),
            'stats' => HolidayCalendar::stats(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = HolidayCalendar::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = HolidayCalendar::settings();
                Audit::log('holiday_calendar', null, ['on' => $s['on'], 'title' => $s['titles']['uk'], 'start' => $s['start'], 'end' => $s['end'], 'price' => $s['price'], 'days' => count($s['days'])]);
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/holiday');
    }
}
