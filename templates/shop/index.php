<?php
use Sam\Repo\ShopRepo;

$qs = static function (array $change) use ($cat, $q, $sort, $dir): string {
    $p = array_merge(['cat' => $cat, 'q' => $q, 'sort' => $sort, 'dir' => $dir], $change);
    return '/shop?' . http_build_query(array_filter($p, static fn ($v) => $v !== '' && $v !== null));
};
$back = $qs(['page' => $page > 1 ? $page : null]);
$sortLink = static function (string $key) use ($qs, $sort, $dir): string {
    return $qs(['sort' => $key, 'dir' => $sort === $key && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]);
};
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('shop.title')) ?></h1>
            <?php if ($discount > 0): ?>
                <p class="page-sub"><?= e(t('shop.vip_discount', ['n' => $discount])) ?></p>
            <?php endif; ?>
        </div>
        <?php if (!game_mode()): /* in the game the site coins are shown in the game's own currency bar */ ?>
        <div class="wallet">
            <?php foreach ($balances as $cur => $b): if ($b['balance'] === 0 && $cur !== 'goldcoins') continue; ?>
                <span class="wallet__item <?= $cur === 'goldcoins' ? 'wallet__item--gold' : '' ?>">
                    <small><?= e(currency_label($cur)) ?></small><strong><?= e(number($b['balance'])) ?></strong>
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </header>

    <div class="toolbar">
        <form class="search" method="get" action="/shop" role="search">
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('shop.search')) ?>" maxlength="50" aria-label="<?= e(t('shop.search')) ?>">
            <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </form>
        <div class="sorts" role="group" aria-label="<?= e(t('shop.sort')) ?>">
            <?php foreach (['price', 'name', 'new', 'discount'] as $key): ?>
                <a class="chip <?= $sort === $key ? 'is-active' : '' ?>" href="<?= e($sortLink($key)) ?>">
                    <?= e(t('shop.sort_' . $key)) ?><?php if ($sort === $key): ?> <span aria-hidden="true"><?= $dir === 'asc' ? '&uarr;' : '&darr;' ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php $views = \Sam\Repo\ShopSettings::views(); ?>
    <div class="shop-layout <?= $q === '' ? 'shop-layout--side' : '' ?>">
    <?php if ($q === ''): /* wide screens: the categories in a column on the left; phones: the strip on top */ ?>
        <nav class="tabs shop-cats" aria-label="<?= e(t('shop.categories')) ?>">
            <?php foreach ($categories as $c): ?>
                <a class="tab <?= $c === $cat ? 'is-active' : '' ?>" href="<?= e($qs(['cat' => $c, 'page' => null])) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?><?php if (\Sam\Repo\ShopCategories::restricted($c)): ?> <span class="tab__lock" title="<?= e(t('shopcat.need', ['need' => \Sam\Repo\ShopCategories::requirement($c)])) ?>">&#128274;</span><?php endif; ?><?php if (isset($newIn[$c])): ?><span class="tab__new" title="<?= e(t('shop.new_in_category')) ?>"><span class="sr-only"><?= e(t('shop.new_in_category')) ?></span></span><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <div class="shop-main">
    <?php if ($q !== ''): ?>
        <p class="page-sub"><?= e(t('shop.found', ['n' => $total, 'q' => $q])) ?> · <a href="<?= e($qs(['q' => null, 'page' => null])) ?>"><?= e(t('shop.clear_search')) ?></a></p>
    <?php endif; ?>
    <?= \Sam\Core\View::partial('item_views', ['scope' => 'shop']) ?>

    <?php if (!$items): ?>
        <div class="empty card"><p><?= e(t('shop.empty')) ?></p></div>
    <?php else: ?>
        <div class="item-grid item-grid--<?= e($views['default']) ?>" data-view-grid="shop" data-per-device="<?= \Sam\Repo\ShopSettings::isPhone() ? 'p' : 'd' ?>" data-per-cols="<?= \Sam\Repo\ShopSettings::columns() ?>" data-per-pages="<?= (int) $pages ?>">
            <?php foreach ($items as $it):
                $tileCur = in_array('goldcoins', ShopRepo::currencies($it), true) ? 'goldcoins' : (ShopRepo::currencies($it)[0] ?? null);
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
                            <span class="item__now"><?= e(number($price)) ?></span><img class="coin" src="<?= e(price_icon((string) $it['allowed_currencies'])) ?>" alt="" width="16" height="16">
                            <?php if ($price < $basePrice): ?><span class="item__sale">&minus;<?= ShopRepo::discountFor($it, $discount) ?>%</span><?php endif; ?>
                        <?php endif; ?>
                    </span>
                    <?php // List view: the price in the other coin too (G-Coins and B-Coins items) and a buy button.
                    $alt = array_values(array_diff(ShopRepo::currencies($it), [$tileCur]))[0] ?? null;
                    if ($alt !== null && $price > 0): $altPrice = ShopRepo::priceFor($it, $discount, $alt); ?>
                        <span class="item__price2"><?= e(t('shopview.or')) ?> <?= e(number($altPrice)) ?><img class="coin" src="<?= e(currency_icon($alt)) ?>" alt="" width="14" height="14"></span>
                    <?php endif; ?>
                    <span class="item__buy"><?= e($left === 0 ? t('shopview.sold_out') : t('shopview.buy')) ?></span>
                    <?php /* The daily limit is shown in the item window only; a sold-out tile is just dimmed (is-sold-out). */ ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?= pager($page, $pages, static fn (int $p) => $qs(['page' => $p])) ?>
    <?php endif; ?>
    </div>
    </div>
</div>

<dialog class="sheet" data-sheet aria-label="<?= e(t('shop.item')) ?>">
    <button type="button" class="sheet__close" data-sheet-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <div data-sheet-body></div>
</dialog>
