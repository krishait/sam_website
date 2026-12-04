<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\BattlePass;
use Sam\Domain\BattlePassException;
use Sam\Repo\BalanceException;

/** Battle pass: daily check-in and claiming rewards (cabinet → Bonuses), and its admin page. */
final class BattlePassController
{
    public function checkIn(Request $request): void
    {
        try {
            $done = BattlePass::checkIn(Auth::user());
            Session::flash($done ? 'success' : 'warn', $done ? t('bp.checked_in', ['n' => BattlePass::settings()['xp_checkin']]) : t('bp.already_checked_in'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('bp.err_off'));
        }
        redirect('/bonuses#pass');
    }

    public function claim(Request $request): void
    {
        try {
            $r = BattlePass::claim(Auth::user(), (int) $request->input('level'), $request->input('track'));
            Session::flash('success', t('bp.claimed', ['reward' => self::rewardLabel($r)]));
        } catch (BattlePassException $e) {
            Session::flash('error', t('bp.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/bonuses#pass');
    }

    public static function rewardLabel(array $r): string
    {
        $currency = BattlePass::rewardCurrency((string) $r['type']);
        if ($currency !== null) { // "50 G-Coins" / "50 B-Coins · S1-4 Lumina"
            return number((int) $r['amount']) . ' ' . currency_label($currency);
        }
        return match ($r['type']) {
            'premium' => t('bp.premium_days', ['n' => (int) $r['amount']]),
            'item' => \Sam\Core\Lang::item((string) (self::item((int) $r['item'])['name_key'] ?? '?')) . ' ×' . (int) $r['amount'],
            default => '?',
        };
    }

    /** Shop item row (name_key, icon) for rewards, cached for the request. */
    public static function item(int $id): ?array
    {
        static $rows = [];
        return array_key_exists($id, $rows) ? $rows[$id] : ($rows[$id] = \Sam\Core\Db::get()->one('SELECT id, name_key, icon, rarity FROM shop_items WHERE id = ?', [$id]));
    }

    /** POST /cabinet/pass/buy: the paid track for this month for G-Coins (paid_mode buy). */
    public function buy(Request $request): void
    {
        try {
            $price = BattlePass::buyPaid(Auth::user());
            Session::flash('success', t('bp.paid_bought', ['n' => number($price)]));
        } catch (\Sam\Domain\BattlePassException $e) {
            Session::flash('error', t('bp.err_' . $e->getMessage(), ['n' => number((int) BattlePass::settings()['paid_price'])]));
        }
        redirect('/bonuses#pass');
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/battlepass', [
            'title' => t('bp.admin_title'),
            's' => BattlePass::settings(),
            'ready' => BattlePass::ready(),
            // Every site item (rewards go to the site inventory, which needs a shop_items row), hidden ones included;
            // only the 'test' category is left out. Items hidden in the inventory are marked in the list.
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = BattlePass::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                $saved = BattlePass::savedLevels();
                Audit::log('battlepass', null, ['enabled' => !empty($_POST['enabled']), 'levels' => $saved]);
                Session::flash('success', t('bp.saved', ['n' => $saved])); // the number shows at once if rows were skipped
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/battlepass');
    }
}
