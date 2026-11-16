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
        $groups = $q === '' ? \Sam\Repo\ShopGroups::count($items) : [];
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
        try {
            $r = Shop::buy(Auth::user(), (int) $request->input('item_id'), (int) $request->input('packs', '1'), $request->input('currency'));
            \Sam\Domain\BattlePass::addXp(Auth::user(), 'shop'); // battle pass XP
            Session::flash('success', $r['cost'] > 0
                ? t('shop.bought', ['n' => $r['items'], 'cost' => number($r['cost']), 'cur' => currency_label($r['currency'])])
                : t('shop.bought_free', ['n' => $r['items']]));
        } catch (ShopException $e) {
            Session::flash('error', t('shop.err_' . $e->getMessage(), $e->params));
        }
        redirect($back);
    }

    /** Only shop / inventory paths are accepted as a return address. */
    private function safeBack(string $back): string
    {
        return preg_match('#^/(shop|inventory)(\?[\w=&%.\-+]*)?$#', $back) ? $back : '/shop';
    }
}
