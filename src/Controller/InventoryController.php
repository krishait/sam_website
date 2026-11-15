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
        $categories = array_values(array_intersect(\Sam\Repo\ShopCategories::keys(), array_unique(array_column($slots, 'category'))));
        $cat = $request->query('cat');
        if ($cat !== 'all' && !in_array($cat, $categories, true)) {
            $cat = 'all';
        }

        // A page at a time (smart pager): big inventories no longer render every slot at once.
        $shown = $cat === 'all' ? $slots : array_values(array_filter($slots, static fn ($s) => $s['category'] === $cat));
        // Search by name or item id (inside the chosen category; "all" = the whole inventory).
        $q = mb_substr(trim($request->query('q')), 0, 50);
        if ($q !== '') {
            $shown = array_values(array_filter($shown, static fn ($s) => mb_stripos((string) $s['name'], $q) !== false
                || (ctype_digit($q) && ((string) $s['id'] === $q || (string) $s['itemid'] === $q))));
        }
        $perPage = \Sam\Repo\ShopSettings::perPageNow();
        $pages = max(1, (int) ceil(count($shown) / $perPage));
        $page = min($pages, max(1, (int) $request->query('page', '1')));

        render('inventory/index', [
            'title' => t('inventory.title'),
            'slots' => array_slice($shown, ($page - 1) * $perPage, $perPage),
            'categories' => $categories,
            // Items per category (quantities), shown next to the category names; '' = all.
            'catCounts' => array_reduce($slots, static function (array $c, array $s): array {
                $c[$s['category']] = ($c[$s['category']] ?? 0) + (int) $s['quantity'];
                $c[''] = ($c[''] ?? 0) + (int) $s['quantity'];
                return $c;
            }, []),
            'cat' => $cat,
            'q' => $q,
            'found' => count($shown),
            'page' => $page,
            'pages' => $pages,
            'count' => array_sum(array_column($slots, 'quantity')),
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
        redirect('/inventory');
    }

    public function sell(Request $request): void
    {
        try {
            $r = Shop::sell(Auth::user(), (int) $request->input('slot_id'), (int) $request->input('qty'));
            Session::flash('success', t('inventory.sold', ['n' => $r['qty'], 'sum' => number($r['refund']), 'cur' => currency_label($r['currency'])]));
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect('/inventory');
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
        redirect('/inventory');
    }
}
