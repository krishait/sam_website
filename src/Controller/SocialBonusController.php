<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\SocialBonus;
use Sam\Domain\SocialBonusException;

/** Bonus for a post about the server: /cabinet/social (send a link, own list) and Admin → Пости в соцмережах. */
final class SocialBonusController
{
    public function index(Request $request): void
    {
        $uid = (int) Auth::id();
        render('cabinet/social', [
            'title' => t('sbonus.title'),
            'on' => SocialBonus::enabled(),
            'settings' => SocialBonus::settings(),
            'mine' => SocialBonus::ready() ? SocialBonus::mine($uid) : [],
            'used' => SocialBonus::ready() ? SocialBonus::usedNow($uid) : 0,
        ]);
    }

    public function submit(Request $request): void
    {
        try {
            SocialBonus::submit(Auth::user(), $request->input('platform'), $request->input('url'), $request->input('comment'));
            Session::flash('success', t('sbonus.sent'));
        } catch (SocialBonusException $e) {
            Session::withOld($_POST);
            $s = SocialBonus::settings();
            Session::flash('error', t('sbonus.err_' . $e->getMessage(), ['n' => $s['limit'], 'period' => t('sbonus.per_' . $s['period'])]));
        }
        redirect('/cabinet/social');
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected'], true) ? $request->query('status') : 'pending';
        render('admin/social', [
            'title' => t('sbonus.admin_title'),
            'ready' => SocialBonus::ready(),
            'settings' => SocialBonus::settings(),
            'status' => $status,
            'posts' => SocialBonus::ready() ? SocialBonus::list($status) : [],
            'counts' => SocialBonus::ready() ? SocialBonus::counts() : [],
            'isAdmin' => (int) Auth::user()['usertype'] === 2,
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    /** Settings: admins only (they decide what a post is worth); moderators review. */
    public function adminSave(Request $request): void
    {
        if ((int) Auth::user()['usertype'] !== 2) {
            Session::flash('error', t('sbonus.admin_only'));
            redirect('/admin/social');
        }
        try {
            $bad = SocialBonus::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = SocialBonus::settings();
                Audit::log('social_settings', null, ['on' => $s['on'], 'platforms' => $s['platforms'], 'limit' => $s['limit'] . '/' . $s['period'],
                    'rewards' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $s['rewards']))]);
                Session::flash('success', t('sbonus.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/social');
    }

    public function review(Request $request, string $id): void
    {
        $approve = $request->input('do') === 'approve';
        try {
            $p = SocialBonus::review((int) $id, (int) Auth::id(), $approve, $request->input('reason'));
            Audit::log($approve ? 'social_approve' : 'social_reject', ['id' => (int) $p['user_id'], 'username' => (string) \Sam\Core\Db::get()->value('SELECT username FROM user WHERE id = ?', [(int) $p['user_id']])],
                ['post' => (int) $p['id'], 'url' => mb_substr((string) $p['url'], 0, 200)] + ($approve ? [] : ['reason' => mb_substr($request->input('reason'), 0, 200)]));
            Session::flash('success', t($approve ? 'sbonus.approved' : 'sbonus.rejected'));
        } catch (SocialBonusException $e) {
            Session::flash('error', t('sbonus.err_' . $e->getMessage()));
        } catch (\Sam\Admin\ModPermException $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect('/admin/social');
    }
}
