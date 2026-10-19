<?php use Sam\Repo\ShopRepo; ?>
<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('admin.shop')) ?> <small class="muted">(<?= count($items) ?>)</small></h1>
        <a class="btn btn--primary btn--sm" href="/admin/shop/new">+ <?= e(t('admin.item_new')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form class="toolbar" method="get" action="/admin/shop">
        <div class="search">
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('admin.item_search')) ?>">
            <select class="input input--select" name="cat">
                <option value=""><?= e(t('inventory.all')) ?></option>
                <?php foreach (ShopRepo::CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $c === $cat ? 'selected' : '' ?>><?= e(t('category.' . $c)) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </div>
    </form>
    <div class="card table-card">
        <table class="table table--compact">
            <thead><tr><th></th><th>itemid</th><th><?= e(t('rating.name')) ?></th><th><?= e(t('shop.categories')) ?></th><th class="num"><?= e(t('shop.sort_price')) ?></th><th><?= e(t('admin.flags')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr class="<?= (int) $it['is_visible_in_shop'] ? '' : 'row--muted' ?>">
                    <td><img src="<?= e(ShopRepo::iconUrl($it['icon'])) ?>" alt="" width="32" height="32" loading="lazy"></td>
                    <td><code><?= e($it['itemid']) ?></code></td>
                    <td><a href="/admin/shop/<?= (int) $it['id'] ?>"><?= e($it['name']) ?></a></td>
                    <td><?= e(t('category.' . $it['category'])) ?></td>
                    <td class="num"><?= e(number($it['price'])) ?><?= (int) $it['quantity_per_price'] > 1 ? ' / ×' . (int) $it['quantity_per_price'] : '' ?></td>
                    <td class="nowrap">
                        <?= (int) $it['is_visible_in_shop'] ? '<span class="tag tag--magic">shop</span>' : '<span class="tag">hidden</span>' ?>
                        <?= (int) $it['can_be_sent_to_char'] ? '<span class="tag">game</span>' : '' ?>
                        <?= (int) $it['daily_limit'] > 0 ? '<span class="tag">' . (int) $it['daily_limit'] . '/d</span>' : '' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
