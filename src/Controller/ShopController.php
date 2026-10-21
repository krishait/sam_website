<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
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
    private const SORTS = ['price', 'name', 'new'];

    public function index(Request $request): void
    {
        $all = ShopRepo::catalog(Auth::isStaff());
        $categories = array_values(array_intersect(ShopRepo::CATEGORIES, array_unique(array_column($all, 'category'))));
        // Categories with at least one "New" item get a dot on their tab.
        $newIn = array_fill_keys(array_unique(array_column(array_filter($all, [ShopRepo::class, 'isNew']), 'category')), true);

        $q = mb_substr($request->query('q'), 0, 50);
        $cat = $request->query('cat');
        if (!in_array($cat, $categories, true)) {
            $cat = $categories[0] ?? '';
        }
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'price';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        // Searching looks through every category; otherwise show the chosen one.
        $items = array_values(array_filter($all, static fn (array $i): bool => $q !== ''
            ? mb_stripos((string) $i['name'], $q) !== false
            : $i['category'] === $cat));

        usort($items, static function (array $a, array $b) use ($sort, $dir): int {
            $r = match ($sort) {
                'name' => strcoll((string) $a['name'], (string) $b['name']),
                'new' => strcmp((string) $b['created_at'], (string) $a['created_at']),
                default => (int) $a['price'] <=> (int) $b['price'],
            };
            return $dir === 'desc' ? -$r : $r;
        });

        $perPage = (int) Config::get('shop.per_page', 48);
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
