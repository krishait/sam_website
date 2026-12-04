<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ServerLaunch;
use Sam\Domain\ServerLaunchException;
use Sam\Repo\BalanceException;

/** New server launch: pre-registration and the bonus (banner on the home page / in the cabinet), Admin → Новий сервер. */
final class ServerLaunchController
{
    /** Where the banner form came from: the home page or the cabinet. */
    private static function back(Request $request): string
    {
        return $request->input('back') === 'cabinet' ? '/bonuses#launch-rewards' : '/#launch';
    }

    /** GET /launch/login: a guest's «Передреєструватися» - log in (or register), then back to the banner. */
    public function guest(Request $request): void
    {
        if (Auth::check()) {
            redirect('/#launch');
        }
        Session::put('intended', '/#launch');
        redirect($request->query('to') === 'register' ? '/register' : '/login');
    }

    public function register(Request $request): void
    {
        try {
            $c = ServerLaunch::register(Auth::user(), $request->ip());
            Session::flash('success', t('launch.registered', ['server' => $c['server_name']]));
        } catch (ServerLaunchException $e) {
            Session::flash('error', t('launch.err_' . $e->getMessage()));
        }
        redirect(self::back($request));
    }

    public function claim(Request $request): void
    {
        try {
            $rewards = ServerLaunch::claim(Auth::user());
            Session::flash('success', t('launch.claimed', ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))]));
        } catch (ServerLaunchException $e) {
            Session::flash('error', t('launch.err_' . $e->getMessage()));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect(self::back($request));
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        $id = (int) $request->query('id');
        $c = $id > 0 ? ServerLaunch::campaign($id) : null;
        if ($id > 0 && $c === null) {
            throw new HttpException(404);
        }
        $list = ServerLaunch::campaigns();
        // Without ?id the page edits the active campaign (or the newest); ?id=new is an empty form.
        if ($c === null && $request->query('id') !== 'new' && $list !== []) {
            $c = ServerLaunch::active() ?? ServerLaunch::campaign($list[0]['id']);
        }
        render('admin/launch', [
            'title' => t('launch.admin_title'),
            'ready' => ServerLaunch::ready(),
            'list' => $list,
            'c' => $c,
            'regs' => $c !== null ? ServerLaunch::registrations($c['id'], 300) : [],
            'regCount' => $c !== null ? ServerLaunch::count($c['id']) : 0,
            'servers' => (array) Config::get('servers', []),
            'items' => Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            $r = ServerLaunch::save($id, $_POST);
            if ($r['bad']) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($r['bad'], 0, 10))]));
                redirect('/admin/launch' . ($id > 0 ? '?id=' . $id : '?id=new'));
            }
            $c = ServerLaunch::campaign($r['id']);
            Audit::log('server_launch', null, ['id' => $r['id'], 'new' => $id === 0, 'server' => $c['server_name'], 'launch_at' => date('Y-m-d H:i', $c['launch_at']),
                'claim_until' => $c['claim_until'] !== null ? date('Y-m-d H:i', $c['claim_until']) : null, 'target' => $c['target_server'],
                'active' => $c['active'], 'email' => $c['email'], 'rewards' => array_map([BattlePassController::class, 'rewardLabel'], $c['rewards'])]);
            Session::flash('success', t('admin.done'));
            redirect('/admin/launch?id=' . $r['id']);
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/launch' . ($id > 0 ? '?id=' . $id : ''));
    }

    /** POST /admin/launch/image: banner image upload / remove. */
    public function adminImage(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            if ($request->input('do') === 'remove') {
                ServerLaunch::removeImage($id);
                Audit::log('server_launch_image', null, ['id' => $id, 'image' => '']);
            } else {
                Audit::log('server_launch_image', null, ['id' => $id, 'image' => ServerLaunch::uploadImage($id, $_FILES['image'] ?? [])]);
            }
            Session::flash('success', t('admin.done'));
        } catch (\RuntimeException $e) {
            if (in_array($e->getMessage(), ['upload', 'size', 'type'], true)) {
                Session::flash('error', t('bg.err_' . $e->getMessage(), ['n' => (int) floor(min(ServerLaunch::IMAGE_MAX, \Sam\Repo\SiteBackground::phpUploadLimit() ?: PHP_INT_MAX) / 1048576)]));
            } else {
                ErrorHandler::log($e);
                Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
            }
        }
        redirect('/admin/launch?id=' . $id);
    }

    /** GET /admin/launch/{id}/csv: every pre-registered account of a campaign. */
    public function adminCsv(Request $request, string $id): void
    {
        $c = ctype_digit($id) ? ServerLaunch::campaign((int) $id) : null;
        if ($c === null) {
            throw new HttpException(404);
        }
        $rows = ServerLaunch::registrations($c['id']);
        Audit::log('server_launch_csv', null, ['id' => $c['id'], 'rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="preregistration_' . $c['id'] . '_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 with a BOM
        fputcsv($out, ['user_id', 'username', 'email', 'email_confirmed', 'ip', 'same_ip', 'registered', 'notified', 'claimed'], ';');
        foreach ($rows as $r) {
            // A leading = + - @ would be a formula in a spreadsheet.
            $safe = static fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : (string) $v;
            fputcsv($out, [(int) $r['user_id'], $safe($r['username'] ?? ''), $safe($r['email'] ?? ''), (int) ($r['verified'] ?? 0), $r['ip'], (int) $r['ip_n'],
                $r['created_at'], (string) ($r['notified_at'] ?? ''), (string) ($r['claimed_at'] ?? '')], ';');
        }
        fclose($out);
    }
}
