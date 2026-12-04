<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Servers;

/** Admin → Сервери: launch date, «new» period, merge rate, G-Coins limit per server; wallet totals; merge now. */
final class ServersController
{
    public function admin(Request $request): void
    {
        $totals = [];
        foreach (Servers::all() as $id => $s) {
            if ($s['can_own']) {
                $totals[$id] = Db::get()->one('SELECT COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum FROM user_balances WHERE currency_type = ? AND balance > 0', ['coins' . $id]);
            }
        }
        render('admin/servers', ['title' => t('srv.admin_title'), 'servers' => Servers::all(), 'ready' => Servers::ready(), 'totals' => $totals]);
    }

    public function adminSave(Request $request): void
    {
        $id = (int) $request->input('server');
        if ($request->input('do') === 'merge') {
            $r = Servers::merge($id, true);
            Session::flash('success', t('srv.merged', ['accounts' => $r['accounts'], 'moved' => number($r['moved']), 'credited' => number($r['credited'])]));
            redirect('/admin/servers');
        }
        $bad = Servers::save($id, $_POST);
        if ($bad) {
            Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
        } else {
            Audit::log('server_settings', null, ['server' => $id] + array_intersect_key(Servers::get($id) ?? [], array_flip(['launch_at', 'new_days', 'merge_rate', 'gc_daily_limit'])));
            Session::flash('success', t('admin.done'));
        }
        redirect('/admin/servers');
    }
}
