<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\PredictionException;
use Sam\Domain\Predictions;

/** Guild war predictions: /predictions (territories, picks, last results) and Admin → Прогнози. */
final class PredictionController
{
    public function index(Request $request): void
    {
        $on = Predictions::enabled();
        if ($on) {
            Predictions::resolveDue();
        }
        $servers = $on ? Predictions::settings()['servers'] : [];
        $cluster = in_array((int) $request->query('server'), $servers, true) ? (int) $request->query('server') : ($servers[0] ?? 0);
        render('predictions/index', [
            'title' => t('pred.title'),
            'on' => $on,
            'servers' => $servers,
            'cluster' => $cluster,
            'b' => $on ? Predictions::board($cluster, Auth::id()) : null,
            'rewards' => Predictions::settings()['rewards'],
        ]);
    }

    public function pick(Request $request): void
    {
        $cluster = (int) $request->input('server');
        try {
            Predictions::pick(Auth::user(), $cluster, (int) $request->input('territory'), $request->input('guild'));
            Session::flash('success', t('pred.saved_pick'));
        } catch (PredictionException $e) {
            Session::flash('error', t('pred.err_' . $e->getMessage()));
        }
        redirect('/predictions?server=' . $cluster);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/predictions', [
            'title' => t('pred.admin_title'),
            'settings' => Predictions::settings(),
            'ready' => Predictions::ready(),
            'round' => Predictions::round(),
            'servers' => (array) \Sam\Core\Config::get('servers', []),
            'stats' => Predictions::ready() ? \Sam\Core\Db::get()->all('SELECT server_id, week, status, COUNT(*) AS n FROM predictions GROUP BY server_id, week, status ORDER BY week DESC LIMIT 30') : [],
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Predictions::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = Predictions::settings();
                Audit::log('predictions', null, ['on' => $s['on'], 'servers' => $s['servers'], 'close' => $s['close_day'] . ' ' . $s['close_hour'] . 'h', 'resolve_after' => $s['resolve_after']]);
                Session::flash('success', t('pred.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/predictions');
    }
}
