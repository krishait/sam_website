<?php use Sam\Repo\ShopRepo; ?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('inventory.title')) ?></h1>
            <p class="page-sub"><?= e(t('inventory.subtitle', ['n' => number($count)])) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/shop"><?= e(t('inventory.to_shop')) ?></a>
    </header>

    <div class="shop-layout <?= $categories ? 'shop-layout--side' : '' ?>">
    <?php if ($categories): ?>
        <nav class="tabs shop-cats" aria-label="<?= e(t('shop.categories')) ?>">
            <a class="tab <?= $cat === 'all' ? 'is-active' : '' ?>" href="/inventory"><?= e(t('inventory.all')) ?></a>
            <?php foreach ($categories as $c): ?>
                <a class="tab <?= $c === $cat ? 'is-active' : '' ?>" href="/inventory?cat=<?= e(rawurlencode($c)) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="shop-main">
    <?= \Sam\Core\View::partial('item_views', ['scope' => 'inventory']) ?>

    <?php if (!$slots): ?>
        <div class="empty card">
            <p><?= e(t('inventory.empty')) ?></p>
            <p><a class="btn btn--primary btn--sm" href="/shop"><?= e(t('inventory.to_shop')) ?></a></p>
        </div>
    <?php else: ?>
        <div class="item-grid item-grid--<?= e(\Sam\Repo\ShopSettings::views()['default']) ?>" data-view-grid="inventory" data-per-device="<?= \Sam\Repo\ShopSettings::isPhone() ? 'p' : 'd' ?>" data-per-cols="<?= \Sam\Repo\ShopSettings::columns() ?>" data-per-pages="<?= (int) $pages ?>">
            <?php foreach ($slots as $s): ?>
                <a class="item rarity--<?= e($s['rarity']) ?>" href="/inventory/item/<?= (int) $s['slot_id'] ?>" data-modal>
                    <span class="item__icon"><img src="<?= e(ShopRepo::iconUrl($s['icon'])) ?>" alt="" loading="lazy" width="64" height="64"></span>
                    <span class="item__qty">&times;<?= e(number($s['quantity'])) ?></span>
                    <span class="item__name"><?= e($s['name']) ?></span>
                    <span class="item__tags">
                        <?php if ((int) $s['can_be_sent_to_char'] === 1): ?><span class="tag tag--magic"><?= e(t('inventory.tag_send')) ?></span><?php endif; ?>
                        <?php if ((float) $s['buy_price'] <= 0): ?><span class="tag"><?= e(t('inventory.tag_free')) ?></span><?php endif; ?>
                        <?php if (($bound = \Sam\Repo\InventoryRepo::boundServer((string) $s['currency_type'])) !== null): ?><span class="tag tag--bound"><?= e(t('inventory.only_for', ['server' => \Sam\Domain\ServerLaunch::serverName($bound)])) ?></span><?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?= pager($page, $pages, static fn (int $p) => '/inventory?' . http_build_query(array_filter(['cat' => $cat === 'all' ? null : $cat, 'page' => $p > 1 ? $p : null]))) ?>
    <?php endif; ?>
    </div>
    </div>
</div>

<dialog class="sheet" data-sheet aria-label="<?= e(t('inventory.item')) ?>">
    <button type="button" class="sheet__close" data-sheet-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <div data-sheet-body></div>
</dialog>
