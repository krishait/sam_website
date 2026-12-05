<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Shop;
use Sam\Domain\ShopException;
use Sam\Domain\Vip;
use Sam\Repo\BalanceRepo;
use Sam\Repo\ShopRepo;

final class ShopController
{
    private const SORTS = ['price', 'name', 'new', 'discount'];

    public function index(Request $request): void
    {
        $all = ShopRepo::catalog(Auth::isStaff());
        $categories = array_values(array_intersect(\Sam\Repo\ShopCategories::keys(), array_unique(array_column($all, 'category'))));
        // Categories with at least one "New" item get a dot on their tab.
        $newIn = array_fill_keys(array_unique(array_column(array_filter($all, [ShopRepo::class, 'isNew']), 'category')), true);

        // The last sort and category are remembered in this browser (per account); what the URL says wins.
        $cookie = 'sam3_shop_' . (int) Auth::id();
        [$savedSort, $savedDir, $savedCat] = explode('|', (string) ($_COOKIE[$cookie] ?? '')) + ['', '', ''];
        $q = mb_substr($request->query('q'), 0, 50);
        $cat = $request->query('cat') !== '' ? $request->query('cat') : $savedCat;
        if (!in_array($cat, $categories, true)) {
            $cat = $categories[0] ?? '';
        }
        $sortIn = $request->query('sort') !== '' ? $request->query('sort') : $savedSort;
        $sort = in_array($sortIn, self::SORTS, true) ? $sortIn : 'price';
        $dir = ($request->query('sort') !== '' ? $request->query('dir') : $savedDir) === 'desc' ? 'desc' : 'asc';
        $value = "$sort|$dir|$cat";
        if (($_COOKIE[$cookie] ?? '') !== $value) {
            setcookie($cookie, $value, [
                'expires' => time() + 180 * 86400, 'path' => '/shop', 'secure' => $request->isSecure(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }

        // Searching looks through every shop; otherwise show the chosen one, and in it one group (?grp=) or all of them.
        $items = array_values(array_filter($all, static fn (array $i): bool => $q !== ''
            ? mb_stripos((string) $i['name'], $q) !== false
            : $i['category'] === $cat));
        $groups = $q === '' && !groups_off('shop') ? \Sam\Repo\ShopGroups::count($items) : [];
        $grp = $request->query('grp');
        if (!isset($groups[$grp])) {
            $grp = '';
        }
        if ($grp !== '') {
            $items = array_values(array_filter($items, static fn (array $i): bool => \Sam\Repo\ShopGroups::of($i) === $grp));
        }

        // Discount: what this player really gets (the item's own, the VIP one or an event's, the biggest; as at purchase).
        $vipDiscount = Vip::info(Vip::totalDonated((string) Auth::user()['username']))['discount'];
        $off = static fn (array $i): int => ShopRepo::discountFor($i, $vipDiscount);
        usort($items, static function (array $a, array $b) use ($sort, $dir, $off): int {
            $r = match ($sort) {
                'name' => strcoll((string) $a['name'], (string) $b['name']),
                'new' => strcmp((string) $b['created_at'], (string) $a['created_at']),
                // biggest discount first (↑), then the cheaper; without a discount after them in price order
                'discount' => [$off($b), (int) $a['price']] <=> [$off($a), (int) $b['price']],
                default => (int) $a['price'] <=> (int) $b['price'],
            };
            return $dir === 'desc' ? -$r : $r;
        });

        $perPage = \Sam\Repo\ShopSettings::perPageNow(); // phones and computers can differ (Admin → Магазин)
        $pages = max(1, (int) ceil(count($items) / $perPage));
        $page = min($pages, max(1, (int) $request->query('page', '1')));

        $user = Auth::user();
        $discount = Vip::info(Vip::totalDonated((string) $user['username']))['discount'];

        render('shop/index', [
            'title' => t('shop.title'),
            'items' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'total' => count($items),
            'categories' => $categories,
            'newIn' => $newIn,
            'cat' => $cat,
            'groups' => $groups,
            'grp' => $grp,
            'q' => $q,
            'sort' => $sort,
            'dir' => $dir,
            'page' => $page,
            'pages' => $pages,
            'discount' => $discount,
            'boughtToday' => ShopRepo::boughtToday((int) $user['id']),
            'balances' => BalanceRepo::forUser((int) $user['id']),
        ]);
    }

    /** Item card with the buy form. ?partial=1 returns only the form (used by the page script). */
    public function item(Request $request, string $id): void
    {
        $item = ctype_digit($id) ? ShopRepo::forSale((int) $id) : null;
        if ($item === null || ($item['category'] === 'test' && !Auth::isStaff())) {
            throw new HttpException(404);
        }
        $user = Auth::user();
        $data = [
            'title' => $item['name'],
            'item' => $item,
            'discount' => Vip::info(Vip::totalDonated((string) $user['username']))['discount'],
            'bought' => ShopRepo::boughtToday((int) $user['id'])[(int) $item['id']] ?? 0,
            // "Buy to": the site inventory or straight to a character (items that can go into the game; servers we can reach)
            'characters' => (int) $item['can_be_sent_to_char'] === 1 ? array_values(array_filter(
                \Sam\Repo\CharacterRepo::forAccount((string) $user['userId']),
                static fn ($c) => \Sam\Game\Iweb::server((int) $c['ServerClusterId']) !== null
            )) : [],
            'balances' => BalanceRepo::forUser((int) $user['id']),
            'back' => $this->safeBack($request->query('back')),
        ];
        if ($request->query('partial') === '1') {
            echo View::render('shop/item', $data + ['partial' => true], null);
            return;
        }
        render('shop/item', $data + ['partial' => false]);
    }

    public function buy(Request $request): void
    {
        $back = $this->safeBack($request->input('back'));
        $to = $request->input('to'); // '' / 'inventory' = the site inventory, else a character ("cluster:roleId")
        $itemId = (int) $request->input('item_id');
        $currency = $request->input('currency');
        try {
            // Bought for a character: its server decides the B-Coins (Admin → Сервери: the common ones, or a new server's
            // own wallet) and how many G-Coins a day may go to a new server.
            $gcServer = \Sam\Domain\ServerShop::check(Auth::user(), $to, $currency, $itemId, (int) $request->input('packs', '1'));
            $r = Shop::buy(Auth::user(), $itemId, (int) $request->input('packs', '1'), $currency);
            if ($gcServer !== null && $r['currency'] === 'goldcoins') {
                \Sam\Domain\ServerShop::recordGc((int) Auth::id(), $gcServer, (int) $r['cost']);
            }
            \Sam\Domain\BattlePass::addXp(Auth::user(), 'shop'); // battle pass XP
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
            redirect($back);
        }
        $bought = $r['cost'] > 0
            ? t('shop.bought', ['n' => $r['items'], 'cost' => number($r['cost']), 'cur' => currency_label($r['currency'])])
            : t('shop.bought_free', ['n' => $r['items']]);
        // Premium days (itemid «premium:<days>») work at once, they do not wait in the inventory.
        if (($days = Shop::premiumDays(['itemid' => (string) (\Sam\Core\Db::get()->value('SELECT itemid FROM shop_items WHERE id = ?', [$itemId]) ?? '')])) > 0) {
            $slot = (int) \Sam\Core\Db::get()->value('SELECT id FROM user_inventory WHERE user_id = ? AND item_id = ? AND currency_type = ?', [(int) Auth::id(), $itemId, $r['currency']]);
            try {
                $total = Shop::activatePremium(Auth::user(), $slot, (int) $r['items']);
                Session::flash('success', $bought . ' ' . t('shopx.premium_on', ['n' => $total]));
            } catch (ShopException $e) {
                Session::flash('success', $bought);
            }
            redirect($back);
        }
        if ($to === '' || $to === 'inventory') {
            Session::flash('success', $bought);
            redirect($back);
        }

        // Straight to a character: the bought items are in the inventory now, the same delivery as Inventory → Send takes
        // them from there. Whatever does not arrive stays in the inventory (Delivery puts it back), and the player is told.
        $user = Auth::user();
        $slotId = (int) \Sam\Core\Db::get()->value('SELECT id FROM user_inventory WHERE user_id = ? AND item_id = ? AND currency_type = ?', [(int) $user['id'], $itemId, $r['currency']]);
        ignore_user_abort(true);
        set_time_limit(120);
        session_write_close();
        try {
            $head = t('shop.bought_short', ['n' => $r['items'], 'cost' => $r['cost'] > 0 ? number($r['cost']) . ' ' . currency_label($r['currency']) : t('shop.free')]);
            $d = \Sam\Domain\Delivery::send($user, $slotId, (int) $r['items'], $to, 'inventory', 'shop');
            [$type, $msg] = match (true) {
                $d['sent'] === $d['requested'] => ['success', t('shop.bought_sent', ['n' => $d['sent'], 'cost' => $r['cost'] > 0 ? number($r['cost']) . ' ' . currency_label($r['currency']) : t('shop.free')])],
                $d['uncertain'] > 0 => ['warn', $head . ' ' . t('inventory.uncertain', ['n' => $d['sent'], 'check' => $d['uncertain'], 'back' => $d['returned']])],
                $d['status'] === \Sam\Game\Iweb::MAILBOX_FULL => ['error', $head . ' ' . t('inventory.mailbox_full', ['n' => $d['sent'], 'back' => $d['returned']])],
                $d['sent'] > 0 => ['warn', $head . ' ' . t('inventory.partial', ['n' => $d['sent'], 'total' => $d['requested'], 'back' => $d['returned']])],
                default => ['error', $head . ' ' . t('shop.not_sent') . ' ' . t('shop.send_failed_kept')],
            };
        } catch (ShopException $e) {
            [$type, $msg] = ['error', t('shop.bought_short', ['n' => $r['items'], 'cost' => $r['cost'] > 0 ? number($r['cost']) . ' ' . currency_label($r['currency']) : t('shop.free')]) . ' ' . t('shop.not_sent') . ' ' . t('shop.err_' . $e->getMessage(), $e->params) . ' ' . t('shop.send_failed_kept')];
        }
        session_start();
        Session::flash($type, $msg);
        redirect($back);
    }

    /** Only shop / inventory paths are accepted as a return address. */
    private function safeBack(string $back): string
    {
        return preg_match('#^/(shop|inventory)(\?[\w=&%.\-+]*)?$#', $back) ? $back : '/shop';
    }
}
