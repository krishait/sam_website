<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ServerBonus;
use Sam\Repo\BalanceException;

/** Server bonuses and the new player bonus: claiming in the cabinet, Admin → Бонуси серверів. */
final class ServerBonusController
{
    /** POST /cabinet/server-bonus: id = a server bonus, or «newbie». */
    public function claim(Request $request): void
    {
        $user = Auth::user();
        try {
            $rewards = $request->input('id') === 'newbie' ? ServerBonus::claimNewbie($user) : ServerBonus::claim($user, (int) $request->input('id'));
            Session::flash('success', t('sbon.claimed', ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))]));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        } catch (\RuntimeException $e) {
            Session::flash('error', t(in_array($e->getMessage(), ['none', 'claimed'], true) ? 'sbon.err_' . $e->getMessage() : 'admin.action_failed', ['error' => '']));
        }
        redirect('/cabinet#server-bonus');
    }

    public function admin(Request $request): void
    {
        $edit = ctype_digit($request->query('edit')) ? ServerBonus::find((int) $request->query('edit')) : null;
        $draft = json_decode(Session::old('sbon_draft'), true); // a form that did not save, as it was typed
        render('admin/server_bonuses', [
            'title' => t('sbon.admin_title'),
            'ready' => ServerBonus::ready(),
            'bonuses' => ServerBonus::all(),
            'edit' => $edit,
            'draft' => is_array($draft) ? $draft : null,
            'newbie' => ServerBonus::newbie(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    /** POST /admin/server-bonuses: do=save (id: edit), delete, newbie. */
    public function adminSave(Request $request): void
    {
        $do = $request->input('do');
        $back = '/admin/server-bonuses';
        if ($do === 'delete') {
            ServerBonus::delete((int) $request->input('id'));
            Audit::log('server_bonus_delete', null, ['id' => (int) $request->input('id')]);
            Session::flash('success', t('admin.done'));
        } elseif ($do === 'newbie') {
            $bad = ServerBonus::saveNewbie($_POST);
            if ($bad) {
                Session::flash('error', t('sbon.bad', ['rows' => implode('; ', array_slice($bad, 0, 8))]));
            } else {
                Audit::log('newbie_bonus', null, ServerBonus::newbie());
                Session::flash('success', t('admin.done'));
            }
            $back .= '#newbie';
        } else {
            $id = (int) $request->input('id');
            $r = ServerBonus::save($id > 0 ? $id : null, $_POST, (string) Auth::user()['username']);
            if ($r['bad'] || $r['unknown']) {
                Session::flash('error', implode(' ', array_filter([
                    $r['bad'] ? t('sbon.bad', ['rows' => implode('; ', array_slice($r['bad'], 0, 8))]) : '',
                    $r['unknown'] ? t('sbon.unknown', ['names' => implode(', ', array_slice($r['unknown'], 0, 10))]) : '',
                ])));
                Session::withOld(['sbon_draft' => json_encode($_POST, JSON_UNESCAPED_UNICODE)]); // the form comes back as typed
                $back .= $id > 0 ? '?edit=' . $id : '';
            } else {
                Audit::log($id > 0 ? 'server_bonus_update' : 'server_bonus_create', null, ['id' => $r['id']]);
                Session::flash('success', t('admin.done'));
            }
        }
        redirect($back);
    }
}
