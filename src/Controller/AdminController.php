<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Admin\CharacterMail;
use Sam\Admin\MassCredit;
use Sam\Admin\Resend;
use Sam\Admin\ShopAdmin;
use Sam\Admin\UserAdmin;
use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Domain\TopUp;
use Sam\Game\Iweb;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;
use Sam\Repo\GameItems;
use Sam\Repo\NewsRepo;
use Sam\Repo\ShopRepo;

/** /admin/* - guarded by 'staff' (admins + moderators) or 'admin' in routes.php. */
final class AdminController
{
    public function dashboard(Request $request): void
    {
        $db = Db::get();
        render('admin/dashboard', [
            'title' => t('admin.title'),
            'stats' => [
                'users' => (int) $db->value('SELECT COUNT(*) FROM user'),
                'new_today' => (int) $db->value('SELECT COUNT(*) FROM user WHERE trn_date >= CURDATE()'),
                'active_today' => (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM login_history WHERE login_time >= CURDATE()'),
                'banned' => (int) $db->value('SELECT COUNT(*) FROM user WHERE ban = 1 AND (ban_until IS NULL OR ban_until > NOW())'),
                'coins_7d' => (int) $db->value('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE action IN (' . TopUp::in() . ') AND created_at >= NOW() - INTERVAL 7 DAY', TopUp::ACTIONS),
                'stuck' => count(ShopAdmin::stuckDeliveries()),
            ],
            'audit' => Audit::recent(15),
            'unwritable' => Audit::unwritableDirs(),
            'mcReady' => $mcReady = MassCredit::ready(),
            'mcJobs' => $mcReady ? MassCredit::jobs() : [],
            'servers' => Config::get('servers', []),
            // Top accounts and abnormal activity of the last 24 hours (admins only; counted at most every 5 minutes)
            'watch' => \Sam\Admin\ModPerms::allowed('watch') ? \Sam\Admin\ActivityWatch::report($request->query('watch') === 'fresh') : null,
        ]);
    }

    /** Admin → Сайт → Техпідтримка чату: who answers the support conversations. */
    /** GET /admin/effects: falling particles (SnowSettings). */
    public function effects(Request $request): void
    {
        render('admin/effects', ['title' => t('fx.title')]);
    }

    /** POST /admin/effects: the settings of the falling particles. */
    public function snowSave(Request $request): void
    {
        try {
            Audit::log('snow', null, \Sam\Repo\SnowSettings::save($_POST));
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/effects');
    }

    /** POST /admin/effects/image: do=upload (a picture for the shape «own pictures») or remove. */
    public function effectsImage(Request $request): void
    {
        try {
            if ($request->input('do') === 'remove') {
                \Sam\Repo\SnowSettings::removeImage($request->input('id'));
                Audit::log('snow_image', null, ['do' => 'remove', 'id' => $request->input('id')]);
            } else {
                Audit::log('snow_image', null, ['do' => 'upload', 'id' => \Sam\Repo\SnowSettings::upload($_FILES['image'] ?? [])]);
            }
            Session::flash('success', t('admin.done'));
        } catch (\RuntimeException $e) {
            $m = $e->getMessage();
            Session::flash('error', $m === 'limit' ? t('snow.err_limit', ['n' => \Sam\Repo\SnowSettings::MAX_IMAGES]) : (in_array($m, ['upload', 'size', 'type', 'not_found'], true) ? t('bg.err_' . $m, ['n' => 1]) : t('admin.action_failed', ['error' => mb_substr($m, 0, 200)])));
        }
        redirect('/admin/effects#fx-images');
    }

    public function chatSupportSave(Request $request): void
    {
        try {
            $unknown = \Sam\Domain\ChatSupport::save($_POST);
            if ($unknown) {
                Session::flash('error', t('chatsup.unknown', ['names' => implode(', ', array_slice($unknown, 0, 10))]));
            } else {
                $s = \Sam\Domain\ChatSupport::settings();
                Audit::log('chat_support', null, ['main' => \Sam\Domain\ChatSupport::mainName(), 'admins' => $s['admins'], 'moderators' => $s['moderators'], 'users' => implode(', ', array_column(\Sam\Domain\ChatSupport::chosen(), 'username'))]);
                Session::flash('success', t('chatsup.saved'));
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/site#chat-support');
    }

    // ---------- users ----------

    public function users(Request $request): void
    {
        $q = mb_substr($request->query('q'), 0, 60);
        render('admin/users', ['title' => t('admin.users'), 'q' => $q, 'users' => UserAdmin::search($q)]);
    }

    public function user(Request $request, string $id): void
    {
        $u = ctype_digit($id) ? UserAdmin::find((int) $id) : null;
        if ($u === null) {
            throw new HttpException(404);
        }
        // Item operations: the full history, filtered and paged (tx_* query fields, kept in the page links).
        $txFilter = ['action' => $request->query('tx_action'), 'q' => mb_substr($request->query('tx_q'), 0, 60), 'character' => $request->query('tx_char'),
            'server' => $request->query('tx_server'), 'from' => $request->query('tx_from'), 'to' => $request->query('tx_to')];
        render('admin/user', ['title' => $u['username'], 'u' => $u, 'd' => UserAdmin::dossier($u), 'isAdmin' => $this->isAdmin(),
            'txFilter' => $txFilter, 'txLog' => $txLog = UserAdmin::itemLog((int) $u['id'], $txFilter, max(1, (int) $request->query('tx_page'))),
            // «Відправити повторно» / «Повернути в «Не доставлені»» on sends to a character (Admin\DeliveryActions)
            'txActions' => $this->isAdmin() && \Sam\Admin\DeliveryActions::ready() ? \Sam\Admin\DeliveryActions::states(array_values(array_map(
                static fn ($r) => ($r['archived'] ? 'tlh:' : 'tl:') . $r['id'],
                array_filter($txLog['rows'], static fn ($r) => $r['action_type'] === 'send_to_char' && (int) $r['id'] > 0)))) : null,
            'servers' => Config::get('servers', []),
            // «Отримані бонуси»: every claim of every mechanic (b_src filter, b_page)
            'bonusSrc' => preg_match('/^[A-Za-z]{1,32}$/', $request->query('b_src')) ? $request->query('b_src') : '',
            'bonusHist' => \Sam\Admin\BonusHistory::forUser($u, preg_match('/^[A-Za-z]{1,32}$/', $request->query('b_src')) ? $request->query('b_src') : '', max(1, (int) $request->query('b_page'))),
            'bonusPage' => max(1, (int) $request->query('b_page')),
            // Asks the game servers only on request: one round trip per character and kind.
            'gameBans' => $request->query('game') === '1' ? \Sam\Admin\GameBans::status($u) : null]);
    }

    public function userAction(Request $request, string $id): void
    {
        $u = ctype_digit($id) ? UserAdmin::find((int) $id) : null;
        if ($u === null) {
            throw new HttpException(404);
        }
        $op = $request->input('op');
        $hours = (int) $request->input('hours');
        $reason = mb_substr($request->input('reason'), 0, 255);
        try {
            $game = match ($op) {
                'ban' => UserAdmin::ban($u, $hours, $reason),
                'unban' => UserAdmin::unban($u),
                'chatban' => UserAdmin::chatBan($u, $hours, $reason),
                'chatunban' => UserAdmin::chatUnban($u),
                'gameacc_ban' => \Sam\Admin\GameAdmin::banAccount($u, 'login', max(0, $hours), $reason),
                'gameacc_unban' => \Sam\Admin\GameAdmin::unbanAccount($u, 'login'),
                'trade_ban' => \Sam\Admin\GameAdmin::banAccount($u, 'trade', 0, $reason),
                'trade_unban' => \Sam\Admin\GameAdmin::unbanAccount($u, 'trade'),
                'balance' => UserAdmin::changeBalance($u, \Sam\Domain\Servers::spendable((string) $request->input('currency')) ? $request->input('currency') : 'goldcoins', (int) $request->input('amount'), $request->input('kind'), $reason),
                'balance_repair' => UserAdmin::repairBalance($u, $request->input('currency'), (int) $request->input('value'), $reason),
                'premium' => UserAdmin::setPremium($u, (int) $request->input('days')),
                'cases' => UserAdmin::changeCases($u, $request->input('case_type'), (int) $request->input('delta')),
                'role' => UserAdmin::setRole($u, (int) $request->input('usertype')),
                'verify' => UserAdmin::verifyEmail($u),
                'reset2fa' => UserAdmin::resetTwoFactor($u),
                default => throw new AccountException('admin_unknown'),
            };
            Session::flash('success', t('admin.done'));
            if (in_array($op, ['ban', 'unban', 'chatban', 'chatunban', 'gameacc_ban', 'gameacc_unban', 'trade_ban', 'trade_unban'], true)) {
                $this->flashGameBans(is_array($game) ? $game : []);
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (BalanceException $e) {
            Session::flash('error', t('balance.' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/users/' . (int) $u['id']);
    }

    // ---------- game servers: ban lists, announcements ----------

    public function game(Request $request): void
    {
        $servers = \Sam\Admin\GameAdmin::servers();
        $server = (int) $request->query('server');
        if (!isset($servers[$server])) {
            $server = (int) array_key_first($servers);
        }
        $what = $request->query('list') === 'accounts' ? 'accounts' : 'roles';
        $page = max(0, (int) $request->query('page'));
        // The list is asked only when the admin opens it: one IWEB call, plus two per banned character.
        $list = $server > 0 && $request->query('show') === '1' ? \Sam\Admin\GameAdmin::banList($server, $what, $page) : null;
        render('admin/game', ['title' => t('game.admin_title'), 'servers' => $servers, 'server' => $server, 'what' => $what, 'page' => $page,
            'list' => $list, 'asked' => $request->query('show') === '1', 'exports' => \Sam\Domain\GameExports::all()]);
    }

    public function gameAnnounce(Request $request): void
    {
        try {
            if ($request->input('confirm') !== '1') {
                throw new AccountException('game_announce_confirm');
            }
            $loop = $request->input('mode') === 'loop';
            $r = \Sam\Admin\GameAdmin::announce((int) $request->input('server'), $request->input('text'), $loop, (int) $request->input('interval'), (int) $request->input('count'));
            $this->flashServers($r);
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/game#announce');
    }

    public function gameAnnounceStop(Request $request): void
    {
        try {
            $this->flashServers(\Sam\Admin\GameAdmin::stopAnnouncements((int) $request->input('server')));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/game#announce');
    }

    /** @param list<array{server: int, status: string}> $r */
    private function flashServers(array $r): void
    {
        $names = (array) Config::get('servers', []);
        $bad = array_map(static fn ($x) => ($names[$x['server']] ?? $x['server']) . ' (' . $x['status'] . ')', array_filter($r, static fn ($x) => $x['status'] !== Iweb::OK));
        Session::flash($bad ? 'error' : 'success', $bad ? t('game.failed', ['list' => implode(', ', $bad)]) : t('admin.done'));
    }

    public function massCases(Request $request): void
    {
        try {
            if ($request->input('confirm') !== 'YES') {
                throw new AccountException('admin_confirm');
            }
            $n = UserAdmin::massCases($request->input('case_type'), (int) $request->input('count'));
            Session::flash('success', t('admin.mass_done', ['n' => $n]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin');
    }

    /** Mass coin credit, step 1: the job with its accounts (count + total shown, nothing credited yet). */
    public function massCreditCreate(Request $request): void
    {
        try {
            $r = MassCredit::create([
                'currency' => $request->input('currency'),
                'amount' => $request->input('amount'),
                'reason' => $request->input('reason'),
                'server' => $request->input('server'),
                'since' => $request->input('since'),
                'list' => $request->raw('list'),
            ], (string) (Auth::user()['username'] ?? '?'));
            $amount = (int) $request->input('amount');
            Session::flash('success', t('admin.mc_created', ['id' => $r['id'], 'n' => number($r['total']), 'sum' => number($r['total'] * $amount)])
                . ($r['unknown'] ? ' ' . t('admin.mc_unknown', ['list' => mb_substr(implode(', ', $r['unknown']), 0, 300)]) : ''));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin#mass-credit');
    }

    /** Step 2: credits the next batch of a job (run again until nothing is left), or drops it. */
    public function massCreditRun(Request $request): void
    {
        $job = (int) $request->input('job');
        try {
            if ($request->input('cancel') === '1') {
                MassCredit::cancel($job);
                Session::flash('success', t('admin.mc_cancelled', ['id' => $job]));
            } else {
                if ($request->input('confirm') !== '1') {
                    throw new AccountException('admin_confirm_box');
                }
                $r = MassCredit::run($job, (string) (Auth::user()['username'] ?? '?'));
                Session::flash($r['failed'] > 0 ? 'error' : 'success', t('admin.mc_result', ['id' => $job] + $r));
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin#mass-credit');
    }

    // ---------- news ----------

    public function news(Request $request): void
    {
        render('admin/news', ['title' => t('admin.news'), 'posts' => NewsRepo::page(1, 100)]);
    }

    public function newsEdit(Request $request, string $id): void
    {
        $post = $id === 'new' ? ['id' => null, 'title' => '', 'content' => ''] : (ctype_digit($id) ? NewsRepo::find((int) $id) : null);
        if ($post === null) {
            throw new HttpException(404);
        }
        render('admin/news_edit', ['title' => t('admin.news'), 'post' => $post]);
    }

    public function newsSave(Request $request): void
    {
        $id = (int) $request->input('id');
        $title = mb_substr($request->input('title'), 0, 255);
        $html = $request->raw('content');
        if ($title === '' || trim(strip_tags($html)) === '') {
            Session::flash('error', t('admin.news_empty'));
            redirect('/admin/news/' . ($id ?: 'new'));
        }
        if ($id > 0) {
            NewsRepo::update($id, $title, $html);
            Audit::log('news_update', null, ['post' => $id, 'title' => $title]);
            \Sam\Domain\ContentTranslate::forget('news', $id);
        } else {
            $id = NewsRepo::create($title, $html, (string) Auth::user()['username']);
            Audit::log('news_create', null, ['post' => $id, 'title' => $title]);
        }
        // Translations into every site language now, so readers never wait for them.
        \Sam\Domain\ContentTranslate::warm('news', NewsRepo::find($id) ?? ['id' => $id, 'title' => $title, 'content' => $html]);
        Session::flash('success', t('admin.done'));
        redirect('/admin/news');
    }

    public function newsDelete(Request $request): void
    {
        $id = (int) $request->input('id');
        NewsRepo::delete($id);
        \Sam\Domain\ContentTranslate::forget('news', $id);
        Audit::log('news_delete', null, ['post' => $id]);
        Session::flash('success', t('admin.done'));
        redirect('/admin/news');
    }

    // ---------- shop ----------

    public function shop(Request $request): void
    {
        $cat = in_array($request->query('cat'), \Sam\Repo\ShopCategories::keys(), true) ? $request->query('cat') : '';
        $q = mb_substr($request->query('q'), 0, 50);
        $grp = \Sam\Repo\ShopGroups::exists($request->query('grp')) ? $request->query('grp') : '';
        // A page of 50 at a time (the list was every item at once).
        $all = ShopAdmin::items($q, $cat, $grp);
        $pages = max(1, (int) ceil(count($all) / 50));
        $page = min($pages, max(1, (int) $request->query('page', '1')));
        render('admin/shop', ['title' => t('admin.shop'), 'items' => array_slice($all, ($page - 1) * 50, 50), 'total' => count($all), 'page' => $page, 'pages' => $pages,
            'cat' => $cat, 'grp' => $grp, 'q' => $q, 'perPage' => \Sam\Repo\ShopSettings::perPage()]);
    }

    /** GET /admin/shop/import: game items to make shop items of (filter, a page at a time). */
    public function shopImport(Request $request): void
    {
        $q = mb_substr(trim($request->query('q')), 0, 50);
        $type = mb_substr($request->query('type'), 0, 30);
        $rarity = mb_substr($request->query('rarity'), 0, 20);
        $onlyNew = $request->query('all') !== '1';
        $cat = in_array($request->query('cat'), \Sam\Repo\ShopCategories::keys(), true) ? $request->query('cat') : 'test'; // the shop to put them in
        $have = \Sam\Admin\GameImport::inShop($cat);
        $ids = \Sam\Admin\GameImport::matching($q, $type, $rarity, $onlyNew, $cat);
        $page = max(1, (int) $request->query('page', '1'));
        $pages = max(1, (int) ceil(count($ids) / 100));
        $page = min($page, $pages);
        render('admin/shop_import', [
            'title' => t('gimp.title'), 'cat' => $cat, 'q' => $q, 'type' => $type, 'rarity' => $rarity, 'onlyNew' => $onlyNew,
            'total' => count($ids), 'page' => $page, 'pages' => $pages, 'have' => $have, 'types' => \Sam\Repo\GameItems::types(),
            'rows' => array_values(array_filter(array_map([\Sam\Repo\GameItems::class, 'find'], array_slice($ids, ($page - 1) * 100, 100)))),
        ]);
    }

    /** POST /admin/shop/import: mode=selected (ids[]) or mode=filter (q, type, rarity: every game item that matches, not in the shop yet). */
    public function shopImportSave(Request $request): void
    {
        set_time_limit(300);
        $cat = in_array($request->input('cat'), \Sam\Repo\ShopCategories::keys(), true) ? $request->input('cat') : 'test';
        $ids = $request->input('mode') === 'filter'
            ? \Sam\Admin\GameImport::matching(mb_substr(trim($request->input('q')), 0, 50), mb_substr($request->input('type'), 0, 30), mb_substr($request->input('rarity'), 0, 20), true, $cat)
            : (array) ($_POST['ids'] ?? []);
        try {
            $r = \Sam\Admin\GameImport::create($ids, $cat);
            Audit::log('shop_import', null, $r);
            Session::flash($r['created'] > 0 ? 'success' : 'warn', t('gimp.done', ['n' => $r['created'], 'skip' => $r['skipped'], 'shop' => \Sam\Repo\ShopCategories::label($cat)]));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        $back = $request->input('back');
        redirect(preg_match('#^/admin/shop/import(\?[\w=&%.\-+]*)?$#', $back) ? $back : '/admin/shop/import');
    }

    public function shopSettings(Request $request): void
    {
        try {
            $n = \Sam\Repo\ShopSettings::savePerPage((int) $request->input('per_page'));
            $nm = \Sam\Repo\ShopSettings::savePerPageMobile((int) $request->input('per_page_mobile'));
            $v = \Sam\Repo\ShopSettings::saveViews($request->input('view'), (array) ($_POST['views'] ?? []));
            Audit::log('shop_settings', null, ['per_page' => $n, 'per_page_mobile' => $nm, 'view' => $v['default'], 'views' => implode(',', $v['allowed'])]);
            // Out-of-range numbers are pulled into the bounds: say so, with what was actually saved.
            if ($n !== (int) $request->input('per_page') || $nm !== (int) $request->input('per_page_mobile')) {
                Session::flash('warn', t('admin.shop_per_page_clamped', ['pc' => $n, 'ph' => $nm]));
            } else {
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/shop');
    }

    public function shopEdit(Request $request, string $id): void
    {
        $item = $id === 'new' ? null : (ctype_digit($id) ? ShopAdmin::find((int) $id) : null);
        if ($id !== 'new' && $item === null) {
            throw new HttpException(404);
        }
        $data = ['title' => t('admin.shop'), 'item' => $item, 'icons' => ShopRepo::allIcons()];
        if ($request->query('panel') === '1') { // the side panel of the shop list (an iframe of this site only)
            header('X-Frame-Options: SAMEORIGIN');
            csp_header(['frame-ancestors' => "'self'"]);
            echo \Sam\Core\View::render('admin/shop_edit', $data + ['panel' => true], 'layout_panel');
            return;
        }
        render('admin/shop_edit', $data);
    }

    /** POST /admin/shop/bulk: one change for every ticked item (ShopAdmin::bulk). */
    public function shopBulk(Request $request): void
    {
        $back = preg_match('#^/admin/shop(\?[\w=&%.\-+]*)?$#', $request->input('back')) ? $request->input('back') : '/admin/shop';
        try {
            $action = $request->input('action');
            if ($action === 'copy') { // into another shop: the same game item as a new shop item there
                $r = \Sam\Admin\ShopAdmin::copyTo((array) ($_POST['ids'] ?? []), $request->input('category'));
                Session::flash($r['created'] > 0 ? 'success' : 'warn', t('shopx.copied', ['n' => $r['created'], 'skip' => $r['skipped'], 'shop' => \Sam\Repo\ShopCategories::label($request->input('category'))]));
                redirect($r['created'] === 1 && count((array) ($_POST['ids'] ?? [])) === 1 && $request->input('open') === '1' ? '/admin/shop/' . $r['last'] : $back);
            }
            $value = match ($action) { 'category' => $request->input('category'), 'group' => $request->input('group'), default => $request->input('discount') };
            $r = \Sam\Admin\ShopAdmin::bulk((array) ($_POST['ids'] ?? []), $action, (string) $value);
            Session::flash($r['skipped'] > 0 ? 'warn' : 'success', t('shopx.done', ['n' => $r['done']]) . ($r['skipped'] > 0 ? ' ' . t('shopx.skipped_held', ['n' => $r['skipped']]) : ''));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect($back);
    }

    public function shopCategories(Request $request): void
    {
        render('admin/shop_categories', ['title' => t('shopcat.title')]);
    }

    /** POST /admin/shop/groups: do=save (names, order), add, remove (ShopGroups). */
    public function shopGroupsSave(Request $request): void
    {
        $g = \Sam\Repo\ShopGroups::class;
        try {
            match ($request->input('do')) {
                'add' => $g::add(trim($request->input('key')), (array) ($_POST['labels'] ?? [])),
                'remove' => $g::remove($request->input('key')),
                default => $g::save((array) ($_POST['labels'] ?? []), (array) ($_POST['pos'] ?? [])),
            };
            Audit::log('shop_groups', null, ['do' => $request->input('do'), 'key' => $request->input('key'), 'order' => $g::keys()]);
            Session::flash('success', t('admin.done'));
        } catch (\RuntimeException $e) {
            Session::flash('error', t('grp.err_' . $e->getMessage()));
        }
        redirect('/admin/shop/categories#groups');
    }

    /** POST /admin/shop/categories: do=save (names, order, VIP / premium rule), add, remove. */
    public function shopCategoriesSave(Request $request): void
    {
        $c = \Sam\Repo\ShopCategories::class;
        try {
            match ($request->input('do')) {
                'add' => $c::add(trim($request->input('key')), (array) ($_POST['labels'] ?? [])),
                'remove' => $c::remove($request->input('key')),
                default => $c::save((array) ($_POST['labels'] ?? []), (array) ($_POST['pos'] ?? []), (array) ($_POST['vip'] ?? []), (array) ($_POST['premium'] ?? [])),
            };
            Audit::log('shop_categories', null, ['do' => $request->input('do'), 'key' => $request->input('key'), 'order' => $c::keys()]);
            Session::flash('success', t('admin.done'));
        } catch (\RuntimeException $e) {
            Session::flash('error', t('shopcat.err_' . $e->getMessage()));
        }
        redirect('/admin/shop/categories');
    }

    public function shopSave(Request $request): void
    {
        $id = (int) $request->input('id');
        $panel = $request->input('panel') === '1' ? '?panel=1' : ''; // saved from the side panel: stay in it
        try {
            $id = ShopAdmin::save($id > 0 ? $id : null, $_POST);
            Session::flash('success', t('admin.done'));
            redirect('/admin/shop/' . $id . $panel);
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
            redirect('/admin/shop/' . ($id > 0 ? $id : 'new') . $panel);
        } catch (\Throwable $e) {
            $this->failed($e);
            redirect('/admin/shop/' . ($id > 0 ? $id : 'new') . $panel);
        }
    }

    // ---------- deliveries / in-game mail ----------

    public function deliveries(Request $request): void
    {
        // Promo activations the game did not answer (gift_logs in db_sam): the site account is found by userId.
        $promos = \Sam\Domain\Promo::uncertain();
        $ids = array_values(array_unique(array_map(static fn ($p) => (string) $p['userid'], $promos)));
        $users = [];
        if ($ids) {
            foreach (\Sam\Core\Db::get()->all('SELECT id, userId, username FROM user WHERE userId IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $u) {
                $users[(string) $u['userId']] = $u;
            }
        }
        render('admin/deliveries', [
            'title' => t('admin.deliveries'),
            'rows' => ShopAdmin::stuckDeliveries(),
            'promos' => $promos,
            'promoUsers' => $users,
            'servers' => Config::get('servers', []),
        ]);
    }

    public function resolveDelivery(Request $request): void
    {
        try {
            $decision = $request->input('decision') === 'return' ? 'return' : 'delivered';
            $request->input('kind') === 'promo'
                ? \Sam\Domain\Promo::resolveUncertain((int) $request->input('log'), $decision)
                : ShopAdmin::resolveDelivery((int) $request->input('log'), $decision);
            Session::flash('success', t('admin.done'));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin/deliveries');
    }

    public function mail(Request $request): void
    {
        $charId = $request->query('character');
        render('admin/mail', [
            'title' => t('admin.mail'),
            'character' => $charId !== '' ? CharacterMail::character($charId, (int) $request->query('server')) : null,
            'servers' => Config::get('servers', []),
            'itemsBuilt' => GameItems::all() !== [],
        ]);
    }

    public function mailSend(Request $request): void
    {
        $items = [];
        foreach ((array) ($_POST['items'] ?? []) as $row) {
            if (is_array($row)) {
                $items[] = ['id' => (string) ($row['id'] ?? ''), 'count' => (string) ($row['count'] ?? '')];
            }
        }
        $charId = $request->input('character');
        try {
            if ($request->input('confirm') !== '1') {
                throw new AccountException('admin_confirm_box');
            }
            $r = CharacterMail::send(
                $charId,
                (int) $request->input('server'),
                array_slice($items, 0, CharacterMail::MAX_ITEMS + 5),
                ['money' => (int) $request->input('money'), 'cash' => (int) $request->input('cash'), 'bindcash' => (int) $request->input('bindcash')],
                mb_substr($request->input('mail_title') ?: 'Sword and Magic', 0, 60),
                mb_substr($request->input('mail_text') ?: 'Gift from the administration', 0, 300)
            );
            $sent = count(array_filter($r['letters'], static fn ($l) => $l['status'] === Iweb::OK));
            Session::flash($r['ok'] ? 'success' : 'error', t($r['ok'] ? 'admin.send_ok' : 'admin.send_partial', [
                'name' => $r['character']['HostPlayerName'], 'sent' => $sent, 'total' => $r['planned'],
                'status' => $r['ok'] ? '' : (end($r['letters'])['status'] === Iweb::NO_ANSWER ? t('admin.status_no_answer') : (string) end($r['letters'])['status']),
            ]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\InvalidArgumentException) {
            Session::flash('error', t('account.err_send_items'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/mail' . (preg_match('/^\d{1,20}$/', $charId) ? '?character=' . $charId . '&server=' . (int) $request->input('server') : ''));
    }

    /** Re-send what the site mailed to a server's characters since a time (after the game DB was restored from a backup). */
    public function resend(Request $request): void
    {
        $server = (int) $request->query('server');
        $since = Resend::cutoff($request->query('since'));
        $ready = Resend::tableReady();
        render('admin/resend', [
            'title' => t('resend.title'),
            'servers' => Config::get('servers', []),
            'server' => $server,
            'sinceInput' => $request->query('since'),
            'since' => $since,
            'ready' => $ready,
            'rows' => $ready && $server > 0 && $since ? Resend::plan($server, $since) : null,
        ]);
    }

    public function resendSend(Request $request): void
    {
        $server = (int) $request->input('server');
        $sinceInput = $request->input('since');
        try {
            $since = Resend::cutoff($sinceInput);
            if ($request->input('complete') !== '1') {
                // The form's last field is missing: PHP cut the POST at max_input_vars (one field per row without JS).
                Session::flash('error', t('resend.truncated', ['n' => (int) ini_get('max_input_vars')]));
                redirect('/admin/resend?server=' . $server . '&since=' . rawurlencode($sinceInput));
            }
            if ($since === null || $server < 1) {
                throw new AccountException('admin_confirm_box');
            }
            if ($request->input('confirm') !== '1') {
                throw new AccountException('admin_confirm_box');
            }
            // The page packs the ticked rows into one field (keys_list); keys[] is the no-JS fallback.
            $list = $request->input('keys_list');
            $keys = $list !== '' ? explode(',', $list) : (array) ($_POST['keys'] ?? []);
            $keys = array_values(array_filter(array_map('strval', $keys), static fn ($k) => preg_match('/^[a-z]+:[0-9a-f]{1,20}$/', $k)));
            $r = Resend::send($server, $since, $keys, (string) (Auth::user()['username'] ?? '?'));
            Session::flash($r['failed'] + $r['uncertain'] > 0 ? 'error' : 'success', t('resend.result', array_diff_key($r, ['more' => 1])) . ($r['more'] ? ' ' . t('resend.more') : ''));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/resend?server=' . $server . '&since=' . rawurlencode($sinceInput));
    }

    /**
     * GET /admin/item-picker: the shared item picker modal (partials/item_picker.php). src=shop: shop items (rewards:
     * the leading number of «ID · name» is the shop item id); src=game: items of the game (itemid fields).
     * Filters: q (id or name), cat (shop category / game type), rarity, icon=1; 60 per page.
     */
    public function itemPicker(Request $request): void
    {
        $q = mb_substr(trim($request->query('q')), 0, 60);
        $cat = $request->query('cat');
        $rarity = $request->query('rarity');
        $icon = $request->query('icon') === '1';
        $page = max(1, (int) $request->query('page', '1'));
        $per = 60;
        if ($request->query('src') === 'game') {
            $r = GameItems::browse($q, $cat, $rarity, $icon, ($page - 1) * $per, $per);
            json_response(['total' => $r['total'], 'per' => $per, 'items' => array_map(static fn ($it) => [
                'id' => $it['id'], 'value' => (string) $it['id'], 'name' => $it['name'], 'alt' => $it['alt'], 'icon' => $it['icon'], 'rarity' => $it['rarity'], 'cat' => $it['type'], 'game' => $it,
            ], $r['items'])]);
            return;
        }
        $where = ["1 = 1"];
        $params = [];
        if (in_array($cat, \Sam\Repo\ShopCategories::keys(), true)) {
            $where[] = 'category = ?';
            $params[] = $cat;
        }
        if ($rarity !== '' && preg_match('/^[a-z]{3,12}$/', $rarity)) {
            $where[] = 'rarity = ?';
            $params[] = $rarity;
        }
        if ($icon) {
            $where[] = "icon IS NOT NULL AND icon <> '' AND icon <> 'items/default.png'";
        }
        $rows = \Sam\Core\Db::get()->all('SELECT id, itemid, name_key, icon, rarity, category, is_visible_in_inventory FROM shop_items WHERE ' . implode(' AND ', $where) . ' ORDER BY id', $params);
        if ($q !== '') {
            $ql = mb_strtolower($q);
            $rows = array_values(array_filter($rows, static function ($r) use ($ql): bool {
                if (str_starts_with((string) $r['id'], $ql) || str_starts_with((string) $r['itemid'], $ql)) {
                    return true;
                }
                foreach (\Sam\Repo\ItemNames::get((string) $r['name_key']) as $n) {
                    if (str_contains(mb_strtolower((string) $n), $ql)) {
                        return true;
                    }
                }
                return str_contains(mb_strtolower((string) $r['name_key']), $ql);
            }));
        }
        $items = [];
        foreach (array_slice($rows, ($page - 1) * $per, $per) as $r) {
            $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $r['name_key'])))) ?: [(string) $r['name_key']];
            $items[] = ['id' => (int) $r['id'], 'value' => (int) $r['id'] . ' · ' . implode(' / ', $names), 'name' => \Sam\Core\Lang::item((string) $r['name_key']),
                'alt' => 'itemid ' . $r['itemid'] . ((int) $r['is_visible_in_inventory'] === 1 ? '' : ' · ' . t('bp.hidden_in_inventory')),
                'icon' => \Sam\Repo\ShopRepo::iconUrl((string) $r['icon']), 'rarity' => (string) $r['rarity'], 'cat' => \Sam\Repo\ShopCategories::label((string) $r['category'])];
        }
        json_response(['total' => count($rows), 'per' => $per, 'items' => $items]);
    }

    /** JSON for the send form: items of the game by name or id. */
    public function gameItems(Request $request): void
    {
        json_response(['items' => GameItems::search($request->query('q'), 30)]);
    }

    /** JSON for the send form: characters by name or CharacterId. */
    public function characters(Request $request): void
    {
        $rows = CharacterMail::findCharacters($request->query('q'), (int) $request->query('server'));
        $servers = Config::get('servers', []);
        json_response(['characters' => array_map(static fn ($c) => [
            'id' => (string) $c['CharacterId'],
            'cluster' => (int) $c['ServerClusterId'],
            'name' => (string) $c['HostPlayerName'],
            'level' => (string) $c['HostPlayerLevel'],
            'server' => (string) ($servers[(int) $c['ServerClusterId']] ?? $c['ServerName'] ?? $c['ServerClusterId']),
            'account' => (string) ($c['username'] ?? ''),
        ], $rows)]);
    }

    public function audit(Request $request): void
    {
        render('admin/audit', ['title' => t('admin.audit'), 'rows' => Audit::recent(300)]);
    }

    // ---------- home page settings (trailer, versions, downloads) ----------

    public function site(Request $request): void
    {
        // Background previews may show an https video URL the admin entered.
        csp_header(['media-src' => "'self' https:"]);
        render('admin/site', ['title' => t('admin.site'), 's' => \Sam\Repo\SiteSettings::all()]);
    }

    public function siteSave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\SiteSettings::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.site_bad', ['fields' => implode(', ', array_map(static fn ($k) => t('admin.site_' . $k), $bad))]));
            } else {
                Audit::log('site_settings', null, \Sam\Repo\SiteSettings::all());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site');
    }

    /** POST /admin/site/background: background image (upload / pick / reset / delete) and the home video. */
    public function backgroundSave(Request $request): void
    {
        $bg = \Sam\Repo\SiteBackground::class;
        $do = (string) $request->input('do');
        $name = (string) $request->input('name');
        try {
            switch ($do) {
                case 'image_upload':
                    $details = ['image' => $bg::uploadImage($_FILES['image'] ?? [])];
                    break;
                case 'image_pick':
                    $bg::pickImage($name);
                    $details = ['image' => $name];
                    break;
                case 'image_reset':
                    $bg::resetImage();
                    $details = ['image' => 'hero.webp'];
                    break;
                case 'image_delete':
                    $bg::deleteImage($name);
                    $details = ['deleted' => $name];
                    break;
                case 'video_upload':
                    $details = ['video' => $bg::uploadVideo($_FILES['video'] ?? [])];
                    break;
                case 'video_url':
                    $bg::setVideoUrl((string) $request->input('url'));
                    $details = ['video' => trim((string) $request->input('url'))];
                    break;
                case 'video_remove':
                    $bg::removeVideo();
                    $details = ['video' => ''];
                    break;
                case 'video_mobile':
                    $bg::setVideoMobile($request->input('on') === '1');
                    $details = ['video_mobile' => $request->input('on') === '1'];
                    break;
                default:
                    $details = null;
            }
            if ($details !== null) {
                Audit::log('site_background', null, ['do' => $do] + $details);
                Session::flash('success', t('admin.done'));
            }
        } catch (\RuntimeException $e) {
            // Known codes (upload / size / type / not_found / in_use / url) have a text; anything else is logged.
            $code = $e->getMessage();
            if (in_array($code, ['upload', 'size', 'type', 'not_found', 'in_use', 'url'], true)) {
                Session::flash('error', t('bg.err_' . $code, ['n' => (int) floor($bg::phpUploadLimit() / 1048576)]));
            } else {
                $this->failed($e);
            }
        }
        redirect('/admin/site#background');
    }

    /** POST /admin/site/hero: home hero layout (logo show / position / size, characters, full screen) and the logo file. */
    public function heroSave(Request $request): void
    {
        $hero = \Sam\Repo\HeroSettings::class;
        $do = (string) $request->input('do');
        try {
            $details = match ($do) {
                'save' => $hero::save($_POST),
                'logo_upload' => ['logo' => $hero::uploadLogo($_FILES['logo'] ?? [])],
                'logo_reset' => (static function () use ($hero): array { $hero::resetLogo(); return ['logo' => 'default']; })(),
                // Navbar logo: a file in the form = own upload (mode 'own'), otherwise just the chosen mode.
                'header' => ($_FILES['header_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                    ? ['header' => 'own', 'header_logo' => $hero::uploadHeaderLogo($_FILES['header_logo'])]
                    : (static function () use ($hero, $request): array { $hero::setHeaderMode((string) $request->input('header')); return ['header' => $hero::settings()['header']]; })(),
                'header_reset' => (static function () use ($hero): array { $hero::resetHeader(); return ['header' => 'default']; })(),
                default => null,
            };
            if ($details !== null) {
                Audit::log('site_hero', null, ['do' => $do] + $details);
                Session::flash('success', t('admin.done'));
            }
        } catch (\RuntimeException $e) {
            if (in_array($e->getMessage(), ['upload', 'size', 'type'], true)) {
                $max = $do === 'header' ? \Sam\Repo\HeroSettings::HEADER_MAX : \Sam\Repo\HeroSettings::LOGO_MAX;
                Session::flash('error', t('bg.err_' . $e->getMessage(), ['n' => (int) floor(min($max, \Sam\Repo\SiteBackground::phpUploadLimit() ?: PHP_INT_MAX) / 1048576)]));
            } else {
                $this->failed($e);
            }
        }
        redirect('/admin/site#hero');
    }

    /** POST /admin/site/buttons: cabinet profile buttons (shown, category) and the rating page's extra buttons. */
    public function buttonsSave(Request $request): void
    {
        try {
            \Sam\Repo\ProfileButtons::save((array) ($_POST['profile'] ?? []), (array) ($_POST['rating'] ?? []));
            Audit::log('profile_buttons', null, ['profile' => $_POST['profile'] ?? [], 'rating' => $_POST['rating'] ?? []]);
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site#buttons');
    }

    /** POST /admin/site/community: which «Спільнота» pages are hidden (menus + 404, CommunityPages). */
    /** POST /admin/site/send-queue: inventory bulk send settings. */
    public function sendQueueSave(Request $request): void
    {
        try {
            \Sam\Domain\SendQueue::save($_POST);
            Audit::log('send_queue', null, \Sam\Domain\SendQueue::settings());
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site#send-queue');
    }

    /** POST /admin/site/reminders: «Нагорода згорить» reminders. */
    public function remindersSave(Request $request): void
    {
        try {
            \Sam\Domain\RewardReminders::save($_POST);
            Audit::log('reward_reminders', null, \Sam\Domain\RewardReminders::settings());
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site#reminders');
    }

    public function communitySave(Request $request): void
    {
        try {
            $shown = array_map('strval', (array) ($_POST['shown'] ?? []));
            $hidden = array_values(array_diff(array_keys(\Sam\Repo\CommunityPages::PAGES), $shown));
            \Sam\Repo\CommunityPages::save($hidden);
            Audit::log('community_pages', null, ['hidden' => $hidden]);
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site#community');
    }

    /** POST /admin/site/footer-links: the footer's social / download buttons (address + on/off). */
    public function footerLinksSave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\FooterLinks::save((array) ($_POST['links'] ?? []));
            Audit::log('footer_links', null, \Sam\Repo\FooterLinks::all());
            $bad ? Session::flash('error', t('flinks.bad', ['list' => implode(', ', array_map(static fn ($k) => t('links.' . $k), $bad))]))
                 : Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/site#footer-links');
    }

    /** POST /admin/site/favicon: upload (PNG / WebP / ICO → 16, 32, 48, 180 PNG + .ico) or reset to /favicon.svg. */
    public function faviconSave(Request $request): void
    {
        $do = (string) $request->input('do');
        try {
            if ($do === 'upload') {
                Audit::log('site_favicon', null, ['do' => 'upload', 'id' => \Sam\Repo\SiteIcon::upload($_FILES['icon'] ?? [])]);
                Session::flash('success', t('admin.done'));
            } elseif ($do === 'reset') {
                \Sam\Repo\SiteIcon::reset();
                Audit::log('site_favicon', null, ['do' => 'reset']);
                Session::flash('success', t('admin.done'));
            }
        } catch (\RuntimeException $e) {
            if (in_array($e->getMessage(), ['upload', 'size', 'type'], true)) {
                Session::flash('error', t('bg.err_' . $e->getMessage(), ['n' => 1]));
            } else {
                $this->failed($e);
            }
        }
        redirect('/admin/site#favicon');
    }

    /**
     * POST /admin/site/class-videos: a class video (upload / remove), the attack elements, or a poster frame (sent by
     * the «Створити постери» button from the admin's browser; answers JSON then).
     */
    public function classVideoSave(Request $request): void
    {
        $cv = \Sam\Repo\ClassVideos::class;
        $do = (string) $request->input('do');
        $class = (int) $request->input('class');
        $slot = (string) $request->input('slot');
        try {
            $details = match ($do) {
                'upload' => ['file' => (static function () use ($cv, $class, $slot): string {
                    $f = $_FILES['video'] ?? [];
                    $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
                    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                        throw new \RuntimeException('size');
                    }
                    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                        throw new \RuntimeException('upload');
                    }
                    return $cv::setVideo($class, $slot, (string) $f['tmp_name']);
                })()],
                'poster' => ['poster' => $cv::setPoster($class, $slot, $_FILES['poster'] ?? [])],
                'elements' => (static function () use ($cv, $class, $request): array {
                    $cv::setElement($class, 'a1', (string) $request->input('a1'));
                    $cv::setElement($class, 'a2', (string) $request->input('a2'));
                    return ['a1' => $request->input('a1'), 'a2' => $request->input('a2')];
                })(),
                'remove' => (static function () use ($cv, $class, $slot): array { $cv::remove($class, $slot); return []; })(),
                default => null,
            };
            if ($details !== null) {
                Audit::log('class_video', null, ['do' => $do, 'class' => $class, 'slot' => $slot] + $details);
                if ($do === 'poster') {
                    json_response(['ok' => true]);
                    return;
                }
                Session::flash('success', t('admin.done'));
            }
        } catch (\RuntimeException $e) {
            if ($do === 'poster') {
                json_response(['ok' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            if (in_array($e->getMessage(), ['upload', 'size', 'type'], true)) {
                Session::flash('error', t('bg.err_' . $e->getMessage(), ['n' => (int) floor(min(\Sam\Repo\ClassVideos::VIDEO_MAX, \Sam\Repo\SiteBackground::phpUploadLimit() ?: PHP_INT_MAX) / 1048576)]));
            } else {
                $this->failed($e);
            }
        }
        redirect('/admin/site#class-videos');
    }

    /** POST: a test letter through the mail transports; the flash says which one worked or every error. */
    public function mailTest(Request $request): void
    {
        $to = trim($request->input('to'));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', t('mailtest.bad_email'));
            redirect('/admin/site#mail-test');
        }
        $r = \Sam\Mail\Mailer::attempt($to, t('mailtest.subject'), '<p>' . e(t('mailtest.body', ['time' => date('d.m.Y H:i:s')])) . '</p>');
        $lines = array_map(static fn ($a) => $a['transport'] . ': ' . ($a['ok'] ? 'OK' : $a['error']), $r['attempts']);
        Audit::log('mail_test', null, ['to' => $to, 'via' => $r['via'], 'attempts' => $r['attempts']]);
        Session::flash($r['ok'] ? 'success' : 'error', ($r['ok'] ? t('mailtest.ok', ['via' => $r['via']]) : t('mailtest.failed')) . ' ' . implode(' · ', $lines));
        redirect('/admin/site#mail-test');
    }

    // ---------- payment methods (on/off, limits, rates, texts; secrets stay in config.php) ----------

    public function payments(Request $request): void
    {
        render('admin/payments', ['title' => t('pay.admin_title')]);
    }

    public function paymentsSave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\PaymentSettings::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                Audit::log('payment_settings', null, \Sam\Repo\PaymentSettings::current());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/payments');
    }

    /** Admin → Бонусні кейси: coins of the daily / weekly / premium case without and with premium. */
    public function cases(Request $request): void
    {
        render('admin/cases', ['title' => t('casecfg.title')]);
    }

    public function casesSave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\CaseSettings::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                Audit::log('case_settings', null, \Sam\Repo\CaseSettings::all());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/cases');
    }

    /** POST /admin/cases/mystery: what the mystery case drops (MysterySettings). */
    public function mysterySave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\MysterySettings::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('mystery_settings', null, \Sam\Repo\MysterySettings::all());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/cases#mystery');
    }

    /** POST /admin/payments/first: the gift for the first top-up. */
    public function firstTopUpSave(Request $request): void
    {
        try {
            $bad = \Sam\Domain\FirstTopUp::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('first_topup', null, \Sam\Domain\FirstTopUp::settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/payments#first');
    }

    /** Admin → Події → Розіграш GC: rules, the running raffle, the last 20 raffles with their winners. */
    public function giveaway(Request $request): void
    {
        $db = \Sam\Core\Db::get();
        $history = $db->all("SELECT id, end_time, prize_pool, winners_count FROM giveaways WHERE status = 'completed' ORDER BY end_time DESC LIMIT 20");
        $won = [];
        if ($history) {
            $ids = array_map(static fn ($h) => (int) $h['id'], $history);
            foreach ($db->all('SELECT giveaway_id, user_id, username, prize_amount FROM giveaway_winners WHERE giveaway_id IN (' . implode(',', $ids) . ') ORDER BY prize_amount DESC') as $w) {
                $won[(int) $w['giveaway_id']][] = $w;
            }
        }
        foreach ($history as &$h) {
            $h['winners'] = $won[(int) $h['id']] ?? [];
        }
        unset($h);
        render('admin/giveaway', ['title' => t('gw.title'), 'history' => $history]);
    }

    /** POST /admin/giveaway: the raffle rules (only the giveaway section of the payment settings). */
    public function giveawayRulesSave(Request $request): void
    {
        try {
            $bad = \Sam\Repo\PaymentSettings::save(['giveaway' => (array) ($_POST['giveaway'] ?? [])]);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', $bad)]));
            } else {
                Audit::log('giveaway_settings', null, \Sam\Repo\PaymentSettings::current()['giveaway']);
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            $this->failed($e);
        }
        redirect('/admin/giveaway');
    }

    /** POST /admin/payments/giveaway: the running giveaway's end, prize pool and places. */
    public function giveawaySave(Request $request): void
    {
        try {
            $before = \Sam\Domain\Giveaway::active();
            \Sam\Domain\Giveaway::updateActive((string) $request->input('end'), (int) $request->input('pool'), (int) $request->input('places'));
            Audit::log('giveaway_edit', null, ['id' => (int) ($before['id'] ?? 0), 'end' => $request->input('end'), 'pool' => (int) $request->input('pool'), 'places' => (int) $request->input('places'),
                'was' => [$before['end_time'] ?? null, $before['prize_pool'] ?? null, $before['winners_count'] ?? null]]);
            Session::flash('success', t('admin.done'));
        } catch (\RuntimeException $e) {
            Session::flash('error', t('pay.gw_err_' . $e->getMessage()));
        }
        redirect('/admin/giveaway#giveaway-now');
    }

    /** One line about the game side of a ban: how many characters got it, which servers did not answer. */
    private function flashGameBans(array $game): void
    {
        if ($game === []) {
            Session::flash('warn', t('admin.game_ban_none'));
            return;
        }
        $ok = array_filter($game, static fn ($g) => $g['status'] === Iweb::OK);
        $failed = array_map(static fn ($g) => $g['name'] . ' (' . $g['status'] . ')', array_filter($game, static fn ($g) => $g['status'] !== Iweb::OK));
        Session::flash($failed ? 'error' : 'success', t('admin.game_ban_result', ['ok' => count($ok), 'total' => count($game)]) . ($failed ? ' ' . t('admin.game_ban_failed', ['list' => implode(', ', $failed)]) : ''));
    }

    /** An unexpected error in an admin action: logged, and shown to the admin instead of a bare 500 page. */
    private function failed(\Throwable $e): void
    {
        ErrorHandler::log($e);
        Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
    }

    private function isAdmin(): bool
    {
        return (int) Auth::user()['usertype'] === 2;
    }
}
