<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\LegacyBalances;
use Sam\Domain\Servers;

/**
 * Admin → Сервери: launch date, «new» period, merge rate, G-Coins limit per server; new servers' wallet totals; merge
 * now; legacy balances (old servers' columns): clear with a backup / restore.
 */
final class ServersController
{
    public function admin(Request $request): void
    {
        $totals = [];
        foreach (Servers::all() as $id => $s) {
            $totals[$id] = Db::get()->one('SELECT COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum FROM user_balances WHERE currency_type = ? AND balance > 0', [Servers::walletOf($id)]);
        }
        render('admin/servers', [
            'title' => t('srv.admin_title'), 'servers' => Servers::all(), 'ready' => Servers::ready(), 'totals' => $totals,
            'legacyReady' => LegacyBalances::ready(), 'legacy' => LegacyBalances::current(), 'backups' => LegacyBalances::backups(),
        ]);
    }

    public function adminSave(Request $request): void
    {
        $do = (string) $request->input('do');
        $by = (string) (Auth::user()['username'] ?? '?');
        if ($do === 'clear' || $do === 'restore') {
            $cur = (string) $request->input('currency');
            try {
                if ($do === 'clear') {
                    $r = LegacyBalances::clear($cur, $by);
                    Session::flash('success', t('srv.cleared', ['cur' => $cur, 'accounts' => $r['accounts'], 'sum' => number($r['sum'])]));
                } else {
                    $r = LegacyBalances::restore($cur, $by);
                    Session::flash('success', t('srv.restored', ['cur' => $cur, 'accounts' => $r['accounts'], 'sum' => number($r['sum']), 'skipped' => $r['skipped']]));
                }
            } catch (\InvalidArgumentException) {
                Session::flash('error', t('srv.not_legacy', ['cur' => $cur]));
            }
            redirect('/admin/servers#legacy');
        }
        $id = (int) $request->input('server');
        if ($do === 'merge') {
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
