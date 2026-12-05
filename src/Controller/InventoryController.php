<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Delivery;
use Sam\Domain\Shop;
use Sam\Domain\ShopException;
use Sam\Game\Iweb;
use Sam\Repo\CaseRepo;
use Sam\Repo\CharacterRepo;
use Sam\Repo\InventoryRepo;
use Sam\Repo\ShopRepo;

final class InventoryController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        $slots = InventoryRepo::forUser((int) $user['id']);
        // Split as the player chose (inventory_split()): by sub-category (ShopGroups: the admin's group, else the game type,
        // else site items), by the shop the item is sold in (ShopCategories), or not at all. ?grp= is the key in that split.
        $by = inventory_split();
        $keyOf = $by === 'shop' ? static fn (array $s): string => (string) $s['category'] : static fn (array $s): string => \Sam\Repo\ShopGroups::of($s);
        if ($by === 'shop') {
            $n = [];
            foreach ($slots as $s) {
                $n[$s['category']] = ($n[$s['category']] ?? 0) + (int) $s['quantity'];
            }
            $groups = array_intersect_key(array_replace(array_flip(\Sam\Repo\ShopCategories::keys()), $n), $n);
        } else {
            $groups = $by === 'grp' ? \Sam\Repo\ShopGroups::count($slots, 'quantity') : [];
        }
        $cat = $request->query('grp');
        if (!isset($groups[$cat])) {
            $cat = 'all';
        }

        // A page at a time (smart pager): big inventories no longer render every slot at once.
        $shown = $cat === 'all' ? $slots : array_values(array_filter($slots, static fn ($s) => $keyOf($s) === $cat));
        // Search by name or item id (inside the chosen category; "all" = the whole inventory).
        $q = mb_substr(trim($request->query('q')), 0, 50);
        if ($q !== '') {
            $shown = array_values(array_filter($shown, static fn ($s) => mb_stripos((string) $s['name'], $q) !== false
                || (ctype_digit($q) && ((string) $s['id'] === $q || (string) $s['itemid'] === $q))));
        }
        $perPage = \Sam\Repo\ShopSettings::perPageNow();
        $pages = max(1, (int) ceil(count($shown) / $perPage));
        $page = min($pages, max(1, (int) $request->query('page', '1')));

        $characters = \Sam\Domain\SendQueue::enabled() ? array_values(array_filter(
            CharacterRepo::forAccount((string) $user['userId']),
            static fn ($c) => Iweb::server((int) $c['ServerClusterId']) !== null
        )) : [];
        // «Відправити все»: to the main character when it is on a reachable server, else the player picks one.
        $mainRef = \Sam\Repo\MainCharacter::get((int) $user['id']);
        $main = null;
        foreach ($characters as $c) {
            if (CharacterRepo::ref($c) === $mainRef) {
                $main = $c;
            }
        }
        render('inventory/index', [
            'title' => t('inventory.title'),
            'slots' => array_slice($shown, ($page - 1) * $perPage, $perPage),
            'categories' => array_map('strval', array_keys($groups)),
            'splitBy' => $by,
            // Items per group (quantities), shown next to the group names; '' = all.
            'catCounts' => $groups + ['' => array_sum($groups)],
            'cat' => $cat,
            'q' => $q,
            'found' => count($shown),
            'page' => $page,
            'pages' => $pages,
            'count' => array_sum(array_column($slots, 'quantity')),
            // «Відправити вибране»: the characters on reachable servers, and the background queue
            'bulk' => \Sam\Domain\SendQueue::enabled(),
            'characters' => $characters,
            'main' => $main,
            'sendAllN' => $main !== null ? count(\Sam\Domain\SendQueue::sendableTo((int) $user['id'], $main)) : 0,
        ]);
    }

    public function item(Request $request, string $id): void
    {
        $user = Auth::user();
        $slot = ctype_digit($id) ? InventoryRepo::slot((int) $user['id'], (int) $id) : null;
        if ($slot === null || (int) $slot['quantity'] < 1) {
            throw new HttpException(404);
        }
        $data = [
            'title' => $slot['name'],
            'slot' => $slot,
            'back' => preg_match('#^/inventory(\?[\w=&%.\-+]*)?$#', $request->query('back')) ? $request->query('back') : '/inventory',
            'isMystery' => (string) $slot['itemid'] === CaseRepo::MYSTERY_ITEM_ID,
            'characters' => array_values(array_filter(
                CharacterRepo::forAccount((string) $user['userId']),
                static fn ($c) => Iweb::server((int) $c['ServerClusterId']) !== null
            )),
        ];
        if ($request->query('partial') === '1') {
            echo View::render('inventory/item', $data + ['partial' => true], null);
            return;
        }
        render('inventory/item', $data + ['partial' => false]);
    }

    /** POST /inventory/premium: uses premium items (itemid «premium:<days>») from a stack: premium for days × count. */
    public function premium(Request $request): void
    {
        try {
            $days = Shop::activatePremium(Auth::user(), (int) $request->input('slot_id'), max(1, (int) $request->input('qty', '1')));
            Session::flash('success', t('shopx.premium_on', ['n' => $days]));
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect($this->back($request));
    }

    public function sell(Request $request): void
    {
        try {
            $r = Shop::sell(Auth::user(), (int) $request->input('slot_id'), (int) $request->input('qty'));
            Session::flash('success', t('inventory.sold', ['n' => $r['qty'], 'sum' => number($r['refund']), 'cur' => currency_label($r['currency'])]));
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect($this->back($request));
    }

    public function send(Request $request): void
    {
        // The player closing the tab must not stop us half-way: unsent items are put back at the end.
        ignore_user_abort(true);
        set_time_limit(120);
        session_write_close();

        try {
            $r = Delivery::send(Auth::user(), (int) $request->input('slot_id'), (int) $request->input('qty'), $request->input('character'));
            [$type, $msg] = match (true) {
                $r['sent'] === $r['requested'] => ['success', t('inventory.sent', ['n' => $r['sent']])],
                $r['uncertain'] > 0 => ['warn', t('inventory.uncertain', ['n' => $r['sent'], 'check' => $r['uncertain'], 'back' => $r['returned']])],
                $r['status'] === Iweb::MAILBOX_FULL => ['error', t('inventory.mailbox_full', ['n' => $r['sent'], 'back' => $r['returned']])],
                $r['sent'] > 0 => ['warn', t('inventory.partial', ['n' => $r['sent'], 'total' => $r['requested'], 'back' => $r['returned']])],
                default => ['error', t('inventory.send_failed')],
            };
        } catch (ShopException $e) {
            [$type, $msg] = ['error', t('shop.err_' . $e->getMessage(), $e->params)];
        }
        session_start();
        Session::flash($type, $msg);
        redirect($this->back($request));
    }

    /** POST /inventory/send-bulk: slot[] (whole stacks) to one character, through the background queue. */
    public function sendBulk(Request $request): void
    {
        try {
            $n = \Sam\Domain\SendQueue::enqueue(Auth::user(), (array) ($_POST['slot'] ?? []), $request->input('character'));
            Session::flash('success', t('sendq.queued', ['n' => $n]));
            \Sam\Domain\SendQueue::kickAfterResponse();
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect($this->back($request) . '#send-queue');
    }

    /**
     * POST /inventory/send-all: character (the main one by default). Every stack that may go to it, into the send queue,
     * up to the queue limit (the rest: press again once those are sent).
     */
    public function sendAll(Request $request): void
    {
        $user = Auth::user();
        $char = CharacterRepo::ownedBy((string) $user['userId'], $request->input('character'));
        $ids = $char !== null ? \Sam\Domain\SendQueue::sendableTo((int) $user['id'], $char) : [];
        $take = array_slice($ids, 0, \Sam\Domain\SendQueue::room((int) $user['id']));
        try {
            if ($ids !== [] && $take === []) {
                throw new ShopException('sendq_too_many', ['max' => \Sam\Domain\SendQueue::settings()['max_items']]);
            }
            $n = \Sam\Domain\SendQueue::enqueue($user, $take, $request->input('character'));
            Session::flash('success', t('sendq.queued', ['n' => $n]) . (count($ids) > $n ? ' ' . t('sendq.rest', ['n' => count($ids) - $n]) : ''));
            \Sam\Domain\SendQueue::kickAfterResponse();
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect($this->back($request) . '#send-queue');
    }

    /** POST /inventory/queue/cancel: id (a row still queued). */
    public function queueCancel(Request $request): void
    {
        \Sam\Domain\SendQueue::cancel((int) Auth::id(), (int) $request->input('id'))
            ? Session::flash('success', t('sendq.cancelled'))
            : Session::flash('warn', t('sendq.cancel_late'));
        redirect('/inventory#send-queue');
    }

    /** GET /inventory/queue: the queue panel (HTML) and whether it still runs, for the page's live refresh. */
    public function queue(Request $request): void
    {
        $userId = (int) Auth::id();
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(['active' => \Sam\Domain\SendQueue::activeCount($userId),
            'html' => View::partial('send_queue', ['rows' => \Sam\Domain\SendQueue::rows($userId)])], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Where to go after sending / selling / premium: the list the item window was opened from (group, search, page),
     * when it is an inventory address; an emptied group or page falls back on its own (index()).
     */
    private function back(Request $request): string
    {
        $back = $request->input('back');
        return preg_match('#^/inventory(\?[\w=&%.\-+]*)?$#', $back) ? $back : '/inventory';
    }
}
