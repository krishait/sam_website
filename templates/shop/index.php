<?php
use Sam\Repo\ShopRepo;

$qs = static function (array $change) use ($cat, $grp, $q, $sort, $dir): string {
    $p = array_merge(['cat' => $cat, 'grp' => $grp, 'q' => $q, 'sort' => $sort, 'dir' => $dir], $change);
    return '/shop?' . http_build_query(array_filter($p, static fn ($v) => $v !== '' && $v !== null));
};
$back = $qs(['page' => $page > 1 ? $page : null]);
$sortLink = static function (string $key) use ($qs, $sort, $dir): string {
    return $qs(['sort' => $key, 'dir' => $sort === $key && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]);
};
?>
<div class="container store">
    <h1 class="sr-only"><?= e(t('shop.title')) ?></h1>

    <?php $views = \Sam\Repo\ShopSettings::views(); ?>
    <div class="shop-layout <?= $q === '' ? 'shop-layout--side' : '' ?>">
    <?php if ($q === ''): /* wide screens: the shops in a column on the left, the open one with its groups under it;
        phones: the shops in a strip on top and the groups in a second strip */
        $grpLinks = '';
        if (count($groups) > 1) {
            $grpLinks = '<a class="tab tab--sub ' . ($grp === '' ? 'is-active' : '') . '" href="' . e($qs(['grp' => null, 'page' => null])) . '">' . e(t('grp.all')) . ' <span class="tab__count">' . e(number_short(array_sum($groups))) . '</span></a>';
            foreach ($groups as $g => $n) {
                $grpLinks .= '<a class="tab tab--sub ' . ($grp === $g ? 'is-active' : '') . '" href="' . e($qs(['grp' => $g, 'page' => null])) . '">' . e(\Sam\Repo\ShopGroups::label((string) $g)) . ' <span class="tab__count" title="' . e(number($n)) . '">' . e(number_short($n)) . '</span></a>';
            }
        } ?>
        <nav class="tabs shop-cats" aria-label="<?= e(t('shop.categories')) ?>">
            <?= groups_switch('shop', $qs(['grp' => null, 'page' => null])) ?>
            <?php foreach ($categories as $c): ?>
                <a class="tab <?= $c === $cat ? 'is-active' : '' ?>" href="<?= e($qs(['cat' => $c, 'grp' => null, 'page' => null])) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?><?php if (\Sam\Repo\ShopCategories::restricted($c)): ?> <span class="tab__lock" title="<?= e(t('shopcat.need', ['need' => \Sam\Repo\ShopCategories::requirement($c)])) ?>">&#128274;</span><?php endif; ?><?php if (isset($newIn[$c])): ?><span class="tab__new" title="<?= e(t('shop.new_in_category')) ?>"><span class="sr-only"><?= e(t('shop.new_in_category')) ?></span></span><?php endif; ?></a>
                <?php if ($c === $cat && $grpLinks !== ''): ?><div class="shop-subs" role="group" aria-label="<?= e(t('grp.groups')) ?>"><?= $grpLinks ?></div><?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php if ($grpLinks !== ''): ?><nav class="tabs shop-cats shop-cats--sub" aria-label="<?= e(t('grp.groups')) ?>"><?= $grpLinks ?></nav><?php endif; ?>
    <?php endif; ?>
    <div class="shop-main" id="items">
    <?php if ($q !== ''): ?>
        <p class="page-sub"><?= e(t('shop.found', ['n' => $total, 'q' => $q])) ?> · <a href="<?= e($qs(['q' => null, 'grp' => null, 'page' => null])) ?>"><?= e(t('shop.clear_search')) ?></a></p>
    <?php endif; ?>
    <div class="shop-tools">
        <?= \Sam\Core\View::partial('item_views', ['scope' => 'shop']) ?>
        <?= \Sam\Core\View::partial('send_queue_button') /* «Черга»: the bulk send queue in a window */ ?>
        <?php /* Computers: the search field and the sort buttons in the row of the view switch. */ ?>
        <div class="shop-tools__d">
            <form class="search shop-tools__find" method="get" action="/shop" role="search">
                <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('shop.search')) ?>" maxlength="50" aria-label="<?= e(t('shop.search')) ?>">
                <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
            </form>
            <div class="sorts" role="group" aria-label="<?= e(t('shop.sort')) ?>">
                <?php foreach (['price', 'name', 'new', 'discount'] as $key): ?>
                    <a class="chip <?= $sort === $key ? 'is-active' : '' ?>" href="<?= e($sortLink($key)) ?>"><?= e(t('shop.sort_' . $key)) ?><?php if ($sort === $key): ?> <span aria-hidden="true"><?= $dir === 'asc' ? '&uarr;' : '&darr;' ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php /* Phones: the search behind an icon (a window) and the sort as a list, in the row of the view switch. */ ?>
        <div class="shop-tools__m">
            <button type="button" class="shop-tools__search <?= $q !== '' ? 'is-active' : '' ?>" data-dialog-open="shop-search" aria-label="<?= e(t('shop.search')) ?>" title="<?= e(t('shop.search')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            </button>
            <label class="shop-tools__sort"><span class="sr-only"><?= e(t('shop.sort')) ?></span>
                <select class="input input--select" data-nav-select aria-label="<?= e(t('shop.sort')) ?>">
                    <?php foreach (['price' => ['asc', 'desc'], 'name' => ['asc', 'desc'], 'new' => ['asc'], 'discount' => ['asc']] as $key => $dirs): foreach ($dirs as $d): ?>
                        <option value="<?= e($qs(['sort' => $key, 'dir' => $d, 'page' => null])) ?>" <?= $sort === $key && $dir === $d ? 'selected' : '' ?>><?= e(t('shop.sort_' . $key)) ?><?= count($dirs) > 1 ? ' ' . ($d === 'asc' ? '↑' : '↓') : '' ?></option>
                    <?php endforeach; endforeach; ?>
                </select>
            </label>
        </div>
    </div>
    <dialog class="sheet rules-dialog shop-search" id="shop-search" aria-label="<?= e(t('shop.search')) ?>">
        <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <form class="search" method="get" action="/shop" role="search">
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('shop.search')) ?>" maxlength="50" aria-label="<?= e(t('shop.search')) ?>" data-autofocus>
            <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </form>
    </dialog>

    <?php if (!$items): ?>
        <div class="empty card"><p><?= e(t('shop.empty')) ?></p></div>
    <?php else: ?>
        <div class="item-grid item-grid--<?= e(\Sam\Repo\ShopSettings::view('shop')) ?>" data-view-grid="shop" data-per-device="<?= \Sam\Repo\ShopSettings::isPhone() ? 'p' : 'd' ?>" data-per-cols="<?= \Sam\Repo\ShopSettings::columns() ?>" data-per-pages="<?= (int) $pages ?>">
            <?php foreach ($items as $it):
                $tileCurs = ShopRepo::currenciesForBuyer($it, $balances, $discount); // the coin the item window preselects first
                $tileCur = $tileCurs[0] ?? null;
                $price = ShopRepo::priceFor($it, $discount, $tileCur);
                $basePrice = ShopRepo::basePrice($it, $tileCur);
                $limit = (int) $it['daily_limit'];
                $left = $limit > 0 ? max(0, $limit - ($boughtToday[(int) $it['id']] ?? 0)) : null;
                $perPack = max(1, (int) $it['quantity_per_price']);
            ?>
                <a class="item rarity--<?= e($it['rarity']) ?> <?= $left === 0 ? 'is-sold-out' : '' ?>"
                   href="/shop/item/<?= (int) $it['id'] ?>?back=<?= e(rawurlencode($back)) ?>" data-modal>
                    <span class="item__icon"><img src="<?= e(ShopRepo::iconUrl($it['icon'])) ?>" alt="" loading="lazy" width="64" height="64"></span>
                    <?php if ($perPack > 1): ?><span class="item__pack">&times;<?= $perPack ?></span><?php endif; ?>
                    <?php if (ShopRepo::isNew($it)): ?><span class="item__new"><?= e(t('shop.new')) ?></span><?php endif; ?>
                    <span class="item__name"><?= e($it['name']) ?></span>
                    <span class="item__price">
                        <?php if ($price === 0): ?>
                            <?= e(t('shop.free')) ?>
                        <?php else: ?>
                            <?php if ($price < $basePrice): ?><s class="item__old" title="<?= e(number($basePrice)) ?>" data-short="<?= e(number_short($basePrice)) ?>"><?= e(number($basePrice)) ?></s><?php endif; ?>
                            <span class="item__now"><?= e(number($price)) ?></span><?= coin_img((string) $tileCur) ?><small class="cur-tag cur-tag--<?= $tileCur === 'goldcoins' ? 'g' : 'b' ?>"><?= currency_short((string) $tileCur) ?></small>
                            <?php if ($price < $basePrice): ?><span class="item__sale">&minus;<?= ShopRepo::discountFor($it, $discount) ?>%</span><?php endif; ?>
                        <?php endif; ?>
                    </span>
                    <?php // List view: the price in the other coin too (G-Coins and B-Coins items) and a buy button.
                    $alt = $tileCurs[1] ?? null;
                    if ($alt !== null && $price > 0): $altPrice = ShopRepo::priceFor($it, $discount, $alt); ?>
                        <span class="item__price2"><?= e(t('shopview.or')) ?> <?= e(number($altPrice)) ?><?= coin_img($alt, 14) ?><small class="cur-tag cur-tag--b"><?= currency_short($alt) ?></small></span>
                    <?php endif; ?>
                    <span class="item__buy"><?= e($left === 0 ? t('shopview.sold_out') : t('shopview.buy')) ?></span>
                    <?php /* The daily limit is shown in the item window only; a sold-out tile is just dimmed (is-sold-out). */ ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?= pager_dock($page, $pages, static fn (int $p) => $qs(['page' => $p > 1 ? $p : null])) ?>
    <?php endif; ?>
    </div>
    </div>
</div>

<dialog class="sheet" data-sheet aria-label="<?= e(t('shop.item')) ?>">
    <button type="button" class="sheet__close" data-sheet-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <div data-sheet-body></div>
</dialog>
