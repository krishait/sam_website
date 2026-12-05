<?php use Sam\Repo\ShopRepo; ?>
<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e(t('admin.shop')) ?> <small class="muted">(<?= (int) $total ?>)</small></h1>
        <span class="store__actions"><a class="btn btn--ghost btn--sm" href="/admin/shop/import">&#11015; <?= e(t('gimp.title')) ?></a> <a class="btn btn--ghost btn--sm" href="/admin/shop/categories">&#128193; <?= e(t('shopcat.title')) ?></a>
        <a class="btn btn--primary btn--sm" href="/admin/shop/new">+ <?= e(t('admin.item_new')) ?></a></span>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form class="toolbar shop-admin-find" method="get" action="/admin/shop">
        <div class="search">
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('admin.item_search')) ?>">
            <select class="input input--select" name="cat">
                <option value=""><?= e(t('inventory.all')) ?></option>
                <?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?><option value="<?= e($c) ?>" <?= $c === $cat ? 'selected' : '' ?>><?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?>
            </select>
            <select class="input input--select" name="grp" aria-label="<?= e(t('grp.own')) ?>">
                <option value=""><?= e(t('grp.groups')) ?>: <?= e(t('grp.all')) ?></option>
                <?php foreach (\Sam\Repo\ShopGroups::keys() as $g): ?><option value="<?= e($g) ?>" <?= $g === $grp ? 'selected' : '' ?>><?= e(\Sam\Repo\ShopGroups::label($g)) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </div>
    </form>
    <?php $sv = \Sam\Repo\ShopSettings::views(); $ppMin = \Sam\Repo\ShopSettings::PER_PAGE_MIN; $ppMinM = \Sam\Repo\ShopSettings::PER_PAGE_MOBILE_MIN; $ppMax = \Sam\Repo\ShopSettings::PER_PAGE_MAX; ?>
    <details class="shop-admin-fold"><summary class="btn btn--ghost btn--sm">&#9881; <?= e(t('admin.shop_showcase')) ?></summary>
    <form class="shop-admin-settings" method="post" action="/admin/shop/settings">
        <?= csrf_field() ?>
        <div class="shop-admin-settings__grid">
            <fieldset class="field shop-views-admin"><legend class="field__label"><?= e(t('admin.shop_per_page_box')) ?></legend>
                <div class="shop-pp">
                    <label class="field"><span class="field__label">&#128187; <?= e(t('admin.shop_per_page_pc')) ?></span>
                        <input class="input" type="number" name="per_page" value="<?= (int) $perPage ?>" min="<?= $ppMin ?>" max="<?= $ppMax ?>" required inputmode="numeric">
                        <span class="field__hint"><?= e(t('admin.shop_per_page_range', ['min' => $ppMin, 'max' => $ppMax])) ?></span></label>
                    <label class="field"><span class="field__label">&#128241; <?= e(t('admin.shop_per_page_ph')) ?></span>
                        <input class="input" type="number" name="per_page_mobile" value="<?= \Sam\Repo\ShopSettings::perPageMobile() ?>" min="<?= $ppMinM ?>" max="<?= $ppMax ?>" required inputmode="numeric">
                        <span class="field__hint"><?= e(t('admin.shop_per_page_range', ['min' => $ppMinM, 'max' => $ppMax])) ?></span></label>
                </div>
                <span class="field__hint"><?= e(t('admin.shop_per_page_rows')) ?></span>
            </fieldset>
            <fieldset class="field shop-views-admin"><legend class="field__label"><?= e(t('shopview.admin')) ?></legend>
                <label class="field"><span class="field__label"><?= e(t('shopview.admin_default')) ?></span>
                    <select class="input input--select" name="view"><?php foreach (\Sam\Repo\ShopSettings::VIEWS as $vw): ?><option value="<?= $vw ?>" <?= $sv['default'] === $vw ? 'selected' : '' ?>><?= e(t('shopview.' . $vw)) ?></option><?php endforeach; ?></select></label>
                <span class="field__label"><?= e(t('shopview.admin_allowed')) ?></span>
                <div class="shop-views-admin__checks"><?php foreach (\Sam\Repo\ShopSettings::VIEWS as $vw): ?><label class="check"><input type="checkbox" name="views[]" value="<?= $vw ?>" <?= in_array($vw, $sv['allowed'], true) ? 'checked' : '' ?>> <span><?= e(t('shopview.' . $vw)) ?></span></label><?php endforeach; ?></div>
                <span class="field__hint"><?= e(t('shopview.admin_hint')) ?></span>
            </fieldset>
        </div>
        <button class="btn btn--primary btn--sm" type="submit"><?= e(t('settings.save')) ?></button>
    </form>
    </details>
    <form method="post" action="/admin/shop/bulk" class="card bulk-bar" id="bulk-form" data-bulk>
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/shop') ?>">
        <span class="bulk-bar__count"><?= e(t('shopx.selected')) ?>: <strong data-bulk-count>0</strong></span>
        <select class="input input--select" name="action" data-bulk-action aria-label="<?= e(t('shopx.action')) ?>">
            <option value="show"><?= e(t('shopx.a_show')) ?></option>
            <option value="hide"><?= e(t('shopx.a_hide')) ?></option>
            <option value="category"><?= e(t('shopx.a_category')) ?></option>
            <option value="copy"><?= e(t('shopx.a_copy')) ?></option>
            <?php if (ShopRepo::hasGroups()): ?><option value="group"><?= e(t('shopx.a_group')) ?></option><?php endif; ?>
            <?php if (ShopRepo::hasDiscounts()): ?><option value="discount"><?= e(t('shopx.a_discount')) ?></option><option value="vip_on"><?= e(t('shopx.a_vip_on')) ?></option><option value="vip_off"><?= e(t('shopx.a_vip_off')) ?></option><?php endif; ?>
            <option value="delete"><?= e(t('shopx.a_delete')) ?></option>
        </select>
        <select class="input input--select" name="category" data-bulk-for="category copy" hidden aria-label="<?= e(t('shop.categories')) ?>"><?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?><option value="<?= e($c) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?></select>
        <?php if (ShopRepo::hasGroups()): ?><select class="input input--select" name="group" data-bulk-for="group" hidden aria-label="<?= e(t('grp.own')) ?>"><option value=""><?= e(t('grp.auto')) ?></option><?php foreach (\Sam\Repo\ShopGroups::keys() as $g): ?><option value="<?= e($g) ?>"><?= e(\Sam\Repo\ShopGroups::label($g)) ?></option><?php endforeach; ?></select><?php endif; ?>
        <input class="input input--xs" type="number" name="discount" min="0" max="<?= ShopRepo::MAX_DISCOUNT ?>" value="0" data-bulk-for="discount" hidden aria-label="%">
        <button type="submit" class="btn btn--primary btn--sm" data-bulk-submit disabled data-confirm-delete="<?= e(t('shopx.confirm_delete')) ?>"><?= e(t('shopx.apply')) ?></button>
        <span class="field__hint"><?= e(t('shopx.delete_hint')) ?></span>
    </form>
    <div class="card table-card">
        <table class="table table--compact">
            <thead><tr><th><input type="checkbox" data-bulk-all aria-label="<?= e(t('shopx.select_all')) ?>"></th><th></th><th>itemid</th><th><?= e(t('rating.name')) ?></th><th><?= e(t('shop.categories')) ?></th><th class="num"><?= e(t('shop.sort_price')) ?></th><th><?= e(t('admin.flags')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr class="<?= (int) $it['is_visible_in_shop'] ? '' : 'row--muted' ?>">
                    <td><input type="checkbox" name="ids[]" value="<?= (int) $it['id'] ?>" form="bulk-form" data-bulk-item aria-label="<?= e($it['name']) ?>"></td>
                    <td><img src="<?= e(ShopRepo::iconUrl($it['icon'])) ?>" alt="" width="32" height="32" loading="lazy"></td>
                    <td><code><?= e($it['itemid']) ?></code></td>
                    <td><a href="/admin/shop/<?= (int) $it['id'] ?>" data-shop-panel><?= e($it['name']) ?></a></td>
                    <td><?= e(\Sam\Repo\ShopCategories::label((string) $it['category'])) ?><br><small class="muted"><?= e(\Sam\Repo\ShopGroups::label(\Sam\Repo\ShopGroups::of($it))) ?><?= (\Sam\Repo\ShopGroups::overrides()[(int) $it['id']] ?? '') !== '' ? ' ✎' : '' ?></small></td>
                    <td class="num"><?= e(number($it['price'])) ?><?= isset($it['price_b']) && (int) $it['price_b'] > 0 ? ' · B ' . e(number((int) $it['price_b'])) : '' ?><?= (int) $it['quantity_per_price'] > 1 ? ' / ×' . (int) $it['quantity_per_price'] : '' ?></td>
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
    <?php $qs = static fn (array $p): string => '/admin/shop' . (($p = array_filter(['q' => $q, 'cat' => $cat, 'grp' => $grp] + $p, static fn ($v) => $v !== null && $v !== '')) ? '?' . http_build_query($p) : ''); ?>
    <?= pager($page, $pages, static fn (int $p) => $qs(['page' => $p > 1 ? $p : null])) ?>
</div>
<?php // Editing in a side panel (the edit page in an iframe); a full page with Ctrl / middle click as before. ?>
<dialog class="sheet shop-panel" data-shop-panel-dialog aria-label="<?= e(t('admin.shop')) ?>">
    <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <iframe class="shop-panel__frame" title="<?= e(t('admin.shop')) ?>" data-shop-panel-frame></iframe>
</dialog>
