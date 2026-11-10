<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Contests;
use Sam\Domain\Snapshots;

/** Weekly growth contests: /contests (live standings, prizes, last week's winners) and Admin → Змагання. */
final class ContestController
{
    public function index(Request $request): void
    {
        $on = Contests::enabled();
        if ($on) {
            Contests::freezeDue();
        }
        $servers = $on ? Contests::settings()['servers'] : [];
        $cluster = in_array((int) $request->query('server'), $servers, true) ? (int) $request->query('server') : ($servers[0] ?? 0);
        $week = Snapshots::weekKey();
        $boards = [];
        foreach ($on ? Contests::categories() : [] as $c) {
            $all = Contests::standings($cluster, $week, $c);
            $boards[$c] = ['top' => array_slice($all, 0, Contests::SHOWN), 'me' => Auth::check() ? Contests::placeOf($all, (int) Auth::id()) : null,
                'count' => count($all), 'prizes' => Contests::settings()['categories'][$c]['rewards']];
        }
        $last = $on ? (Contests::frozen($cluster, 1)[0] ?? null) : null;
        render('contests/index', [
            'title' => t('contest.title'),
            'on' => $on,
            'servers' => $servers,
            'cluster' => $cluster,
            'week' => $week,
            'ends' => Snapshots::end('week', $week),
            'boards' => $boards,
            'last' => $last,
            'minLevel' => Contests::settings()['min_level'],
        ]);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        if (Contests::enabled()) {
            Contests::freezeDue();
        }
        $s = Contests::settings();
        $week = Snapshots::weekKey();
        $live = [];
        foreach (Contests::ready() ? $s['servers'] : [] as $cluster) {
            foreach (Contests::categories() as $c) {
                $live[$cluster][$c] = array_slice(Contests::standings($cluster, $week, $c), 0, 10);
            }
        }
        render('admin/contests', [
            'title' => t('contest.admin_title'),
            'settings' => $s,
            'ready' => Contests::ready(),
            'week' => $week,
            'live' => $live,
            'frozen' => Contests::frozen(null, 12),
            'servers' => (array) \Sam\Core\Config::get('servers', []),
            'excludedNames' => $s['excluded'] ? array_column(\Sam\Core\Db::get()->all(
                'SELECT username FROM user WHERE id IN (' . implode(',', array_map('intval', $s['excluded'])) . ')'), 'username') : [],
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Contests::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = Contests::settings();
                Audit::log('contests', null, ['on' => $s['on'], 'servers' => $s['servers'], 'min_level' => $s['min_level'], 'excluded' => $s['excluded'], 'categories' => Contests::categories()]);
                Session::flash('success', t('contest.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/contests');
    }

    public function adminExclude(Request $request): void
    {
        $week = (string) $request->input('week');
        $excluded = $request->input('excluded') === '1';
        try {
            Contests::setExcluded($week, (int) $request->input('cluster'), (string) $request->input('category'), (int) $request->input('place'), $excluded);
            Audit::log('contest_exclude', null, ['week' => $week, 'cluster' => (int) $request->input('cluster'), 'category' => $request->input('category'),
                'place' => (int) $request->input('place'), 'excluded' => $excluded]);
        } catch (\Sam\Admin\ModPermException $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect('/admin/contests#w-' . rawurlencode($week));
    }

    public function adminDeliver(Request $request): void
    {
        $week = (string) $request->input('week');
        $cluster = (int) $request->input('cluster');
        try {
            $n = Contests::deliver($week, $cluster, (string) (Auth::user()['username'] ?? ''));
            Audit::log('contest_deliver', null, ['week' => $week, 'cluster' => $cluster, 'prizes' => $n]);
            Session::flash('success', t('contest.delivered', ['n' => $n, 'week' => $week]));
        } catch (\Sam\Admin\ModPermException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/contests#w-' . rawurlencode($week));
    }
}
