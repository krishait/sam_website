<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\GuildRewardException;
use Sam\Domain\GuildRewards;
use Sam\Game\Iweb;
use Sam\Repo\BalanceException;

/** Guild bonuses: cabinet → Guild bonuses (claim) and Admin → Guild bonuses (rewards per territory, period, rules). */
final class GuildRewardController
{
    public function rewards(Request $request): void
    {
        render('cabinet/guild_rewards', [
            'title' => t('gbonus.title'),
            'rows' => GuildRewards::overview(Auth::user()),
            'settings' => GuildRewards::settings(),
            'ready' => GuildRewards::ready(),
            'reset' => GuildRewards::nextReset(),
        ]);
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

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/guild_rewards', [
            'title' => t('gbonus.admin_title'),
            'settings' => GuildRewards::settings(),
            'ready' => GuildRewards::ready(),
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
}
