<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\GuildRewardException;
use Sam\Domain\RatingRewards;
use Sam\Repo\BalanceException;

/** Weekly rating rewards: the cabinet page (what was won last week, what can be won) and the admin settings. */
final class RatingRewardController
{
    public function index(Request $request): void
    {
        try {
            RatingRewards::freezeDue();
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        }
        render('cabinet/rating_rewards', [
            'title' => t('rrew.title'),
            'ready' => RatingRewards::ready(),
            'enabled' => RatingRewards::enabled(),
            'settings' => RatingRewards::settings(),
            'won' => RatingRewards::won(Auth::user()),
            'week' => RatingRewards::lastWeek(),
            'frozen' => RatingRewards::results(RatingRewards::lastWeek()) !== null,
            'ends' => \Sam\Domain\Snapshots::end('week', \Sam\Domain\Snapshots::weekKey()),
        ]);
    }

    public function claim(Request $request): void
    {
        try {
            $r = RatingRewards::claim(Auth::user(), (int) $request->input('server'), $request->input('board'));
            Session::flash('success', t('rrew.claimed', ['board' => RatingRewards::boardName($r['board']), 'place' => $r['place'],
                'reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r['rewards']))]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t('rrew.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/rating-rewards');
    }

    public function admin(Request $request): void
    {
        render('admin/rating_rewards', [
            'title' => t('rrew.admin_title'),
            'ready' => RatingRewards::ready(),
            'settings' => RatingRewards::settings(),
            'last' => RatingRewards::lastResults(),
            'week' => RatingRewards::lastWeek(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = RatingRewards::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = RatingRewards::settings();
                Audit::log('rating_rewards', null, ['on' => $s['on'], 'boards' => array_keys(array_filter($s['boards'], static fn ($b) => $b['on'] && $b['tiers']))]);
                Session::flash('success', t('rrew.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/rating-rewards');
    }
}
