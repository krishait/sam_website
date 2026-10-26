<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Vip;
use Sam\Domain\VipException;
use Sam\Domain\VipRewards;
use Sam\Game\Iweb;
use Sam\Repo\BalanceException;
use Sam\Repo\CharacterRepo;

/** VIP rewards (cabinet → VIP rewards) and Admin → VIP (levels 1-100: totals, discounts, gifts). */
final class VipController
{
    public function rewards(Request $request): void
    {
        $user = Auth::user();
        $donated = Vip::totalDonated((string) $user['username']);
        render('cabinet/vip_rewards', [
            'title' => t('vip.rewards_title'),
            'vip' => Vip::info($donated) + ['total' => $donated],
            'levels' => Vip::levels(),
            'claimed' => VipRewards::claimed((int) $user['id']),
            'ready' => VipRewards::ready(),
            'characters' => array_values(array_filter(
                CharacterRepo::forAccount((string) $user['userId']),
                static fn ($c) => Iweb::server((int) $c['ServerClusterId']) !== null
            )),
        ]);
    }

    public function claim(Request $request): void
    {
        // Sending to the character may take a while: unsent items stay in the inventory either way.
        ignore_user_abort(true);
        set_time_limit(120);
        $level = (int) $request->input('level');
        try {
            $r = VipRewards::claim(Auth::user(), $level, $request->input('character'));
            $labels = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r['rewards']));
            $msg = t('vip.claimed', ['n' => $level, 'reward' => $labels]);
            if ($r['sent']) {
                $msg .= ' ' . t('vip.sent_to', ['name' => char_name($r['character'])]);
            }
            $kept = array_filter($r['kept'], static fn ($k) => $k['reason'] !== 'inventory');
            if (array_filter($kept, static fn ($k) => $k['reason'] === Iweb::NO_ANSWER)) {
                $msg .= ' ' . t('vip.uncertain');
            } elseif (array_filter($kept, static fn ($k) => $k['reason'] === Iweb::MAILBOX_FULL)) {
                $msg .= ' ' . t('vip.mailbox_full');
            } elseif ($kept) {
                $msg .= ' ' . t('vip.kept_in_inventory');
            } elseif ($r['kept']) {
                $msg .= ' ' . t('vip.in_inventory');
            }
            Session::flash($kept ? 'warn' : 'success', $msg);
        } catch (VipException $e) {
            Session::flash('error', t('vip.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/vip-rewards#lvl-' . max(1, $level));
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/vip', [
            'title' => t('vip.admin_title'),
            'levels' => Vip::levels(),
            'ready' => VipRewards::ready(),
            // Same item list as the battle pass editor: every site item but the 'test' category.
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        // The page posts its ~1 100 fields as one JSON field (PHP's max_input_vars is 1 000); plain fields still work.
        $in = $_POST;
        if (isset($_POST['payload'])) {
            $decoded = json_decode((string) $_POST['payload'], true);
            $in = is_array($decoded) ? $decoded : [];
        }
        try {
            $bad = Vip::save($in);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $levels = Vip::levels();
                Audit::log('vip_levels', null, ['levels' => count($levels), 'top' => end($levels)]);
                Session::flash('success', t('vip.saved', ['n' => count($levels)]));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/vip');
    }
}
