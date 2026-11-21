<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountBirthday;
use Sam\Domain\GuildRewardException;
use Sam\Domain\ServerGoals;
use Sam\Repo\BalanceException;

/** Account birthday gifts and server goals: claiming in the cabinet, and their admin pages. */
final class CommunityRewardController
{
    public function birthdayClaim(Request $request): void
    {
        try {
            $c = AccountBirthday::claim(Auth::user());
            Session::flash('success', t('bday.claimed', ['n' => $c['years'], 'reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $c['rewards']))]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t($e->getMessage() === 'claimed' ? 'rrew.err_claimed' : 'bday.err_off'));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet#birthday');
    }

    public function goalClaim(Request $request): void
    {
        try {
            $g = ServerGoals::claim(Auth::user(), (int) $request->input('server'), $request->input('goal'));
            Session::flash('success', t('sgoal.claimed', ['goal' => self::goalTitle($g), 'reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $g['rewards']))]));
        } catch (GuildRewardException $e) {
            Session::flash('error', t('sgoal.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet#server-goals');
    }

    /** "Сервер разом: +5 000 000 сили" */
    public static function goalTitle(array $g): string
    {
        return t('sgoal.type_' . $g['type'], ['n' => number((int) $g['target'])]);
    }

    public function admin(Request $request): void
    {
        $servers = array_map('intval', array_keys((array) \Sam\Core\Config::get('servers', [])));
        render('admin/community_rewards', [
            'title' => t('sgoal.admin_title'),
            'goalsReady' => ServerGoals::ready(),
            'goals' => ServerGoals::settings(),
            'progress' => ServerGoals::enabled() ? array_combine($servers, array_map([ServerGoals::class, 'progress'], $servers)) : [],
            'bdayReady' => AccountBirthday::ready(),
            'bday' => AccountBirthday::settings(),
            'bdayStats' => AccountBirthday::stats(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminGoalsSave(Request $request): void
    {
        $this->save(static fn () => ServerGoals::save($_POST), 'server_goals', static fn () => ServerGoals::settings(), '#server-goals');
    }

    public function adminBirthdaySave(Request $request): void
    {
        $this->save(static fn () => AccountBirthday::save($_POST), 'account_birthday', static fn () => AccountBirthday::settings(), '#birthday');
    }

    private function save(callable $fn, string $action, callable $settings, string $anchor): never
    {
        try {
            $bad = $fn();
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log($action, null, $settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/community-rewards' . $anchor);
    }
}
