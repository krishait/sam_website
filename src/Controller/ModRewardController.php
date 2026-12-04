<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ModRewardException;
use Sam\Domain\ModRewards;
use Sam\Repo\BalanceException;

/** Daily moderator reward: the claim from the cabinet block and Admin → Модератори (settings and a 30-day report). */
final class ModRewardController
{
    public function claim(Request $request): void
    {
        try {
            $rewards = ModRewards::claim((int) Auth::id());
            Session::flash('success', t('modr.claimed', ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))]));
        } catch (ModRewardException $e) {
            Session::flash('error', t('modr.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/bonuses#mod-reward');
    }

    public function admin(Request $request): void
    {
        render('admin/moderators', [
            'title' => t('modr.admin_title'),
            'ready' => ModRewards::ready(),
            'settings' => ModRewards::settings(),
            'report' => ModRewards::report(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = ModRewards::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = ModRewards::settings();
                Audit::log('mod_rewards', null, ['on' => $s['on'], 'admins' => $s['admins'], 'rewards' => $s['rewards']]);
                Session::flash('success', t('modr.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/moderators');
    }
}
