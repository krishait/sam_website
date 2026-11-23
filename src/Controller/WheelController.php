<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Wheel;
use Sam\Repo\BalanceException;

/** /wheel: the wheel of fortune (spin by fetch with the animation, or a normal POST), and its admin page. */
final class WheelController
{
    public function index(Request $request): void
    {
        render('wheel/index', [
            'title' => t('wheel.title'),
            'enabled' => Wheel::enabled(),
            'settings' => Wheel::settings(),
            'state' => Wheel::enabled() ? Wheel::state((int) Auth::id()) : null,
            'chances' => Wheel::chances(),
            'history' => Wheel::enabled() ? Wheel::history((int) Auth::id()) : [],
        ]);
    }

    public function spin(Request $request): void
    {
        try {
            $r = Wheel::spin(Auth::user());
        } catch (BalanceException $e) {
            $this->fail($request, t('wheel.err_funds', ['n' => Wheel::settings()['price']]));
        } catch (\RuntimeException $e) {
            $this->fail($request, t('wheel.err_' . (in_array($e->getMessage(), ['off', 'none_left'], true) ? $e->getMessage() : 'other')));
        }
        $text = $r['reward'] !== null ? t('wheel.won', ['reward' => BattlePassController::rewardLabel($r['reward'])]) : t('wheel.empty_won');
        if ($request->wantsJson()) {
            // Spun by fetch the message is not a flash: kept in the notification center as read history (no toast).
            \Sam\Domain\Notifications::storeFlashes((int) Auth::id(), [['type' => $r['reward'] !== null ? 'success' : 'info', 'message' => t('wheel.title') . ': ' . $text]]);
            json_response(['ok' => true, 'sector' => $r['sector'], 'text' => $text, 'won' => $r['reward'] !== null, 'state' => $r['state'],
                'left' => self::leftText($r['state']),
                // the new line of the history list (escaped here, inserted as HTML by app.js)
                'row' => '<li class="' . ($r['reward'] !== null ? 'is-won' : '') . '"><span class="muted">' . e(date('d.m H:i')) . '</span> <strong>'
                    . e($r['reward'] !== null ? BattlePassController::rewardLabel($r['reward']) : t('wheel.empty')) . '</strong> <span class="muted">'
                    . e($r['paid'] > 0 ? t('bhist.paid', ['n' => $r['paid']]) : t('bhist.free')) . '</span></li>']);
            return;
        }
        Session::flash($r['reward'] !== null ? 'success' : 'info', $text);
        redirect('/wheel');
    }

    /** "Безкоштовних прокруток: 1 · платних: 9 по 50 GC" */
    public static function leftText(array $st): string
    {
        return t('wheel.left_free', ['n' => $st['free']]) . ($st['price'] > 0 ? ' · ' . t('wheel.left_paid', ['n' => $st['paid'], 'price' => number($st['price'])]) : '');
    }

    private function fail(Request $request, string $message): never
    {
        if ($request->wantsJson()) {
            json_response(['ok' => false, 'error' => $message], 422);
            exit;
        }
        Session::flash('error', $message);
        redirect('/wheel');
    }

    public function admin(Request $request): void
    {
        render('admin/wheel', [
            'title' => t('wheel.admin_title'),
            'ready' => Wheel::ready(),
            'settings' => Wheel::settings(),
            'chances' => Wheel::chances(),
            'today' => Wheel::todayStats(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Wheel::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('wheel', null, Wheel::settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/wheel');
    }
}
