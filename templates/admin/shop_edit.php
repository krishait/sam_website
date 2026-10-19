<?php
use Sam\Core\Lang;
use Sam\Repo\BalanceRepo;
use Sam\Repo\ShopRepo;

$it = $item ?? [
    'id' => null, 'itemid' => '', 'name_key' => '', 'description_key' => '', 'icon' => 'items/default.png', 'price' => 100,
    'max_stack' => 1, 'category' => 'equipment', 'rarity' => 'common', 'quantity_per_price' => 1, 'daily_limit' => 0,
    'allowed_currencies' => 'goldcoins,coins,coins2,coins3,coins4,coins5', 'is_visible' => 1, 'is_visible_in_shop' => 1,
    'is_visible_in_inventory' => 1, 'can_be_sent_to_char' => 1, 'can_sell' => 1,
];
$allowed = array_map('trim', explode(',', (string) $it['allowed_currencies']));
$check = static fn (string $name) => '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . ((int) $it[$name] ? ' checked' : '') . '> <span>' . e(t('admin.f_' . $name)) . '</span></label>';
?>
<div class="container store admin">
    <header class="store__head">
        <div class="product__head">
            <span class="item__icon item__icon--lg"><img src="<?= e(ShopRepo::iconUrl($it['icon'])) ?>" alt="" width="76" height="76"></span>
            <div>
                <h1 class="page-title"><?= e($it['id'] ? Lang::item((string) $it['name_key']) : t('admin.item_new')) ?></h1>
                <?php if ($it['id']): ?><p class="page-sub">id <?= (int) $it['id'] ?> · itemid <?= e($it['itemid']) ?></p><?php endif; ?>
            </div>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/shop">&larr; <?= e(t('admin.shop')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <form method="post" action="/admin/shop/save" class="card admin-form form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
        <div class="form-grid">
            <label class="field"><span class="field__label">itemid (<?= e(t('admin.in_game')) ?>)</span><input class="input" name="itemid" value="<?= e($it['itemid']) ?>" required pattern="-?[0-9]{1,10}"></label>
            <label class="field"><span class="field__label">name_key</span><input class="input" name="name_key" value="<?= e($it['name_key']) ?>" required pattern="[A-Za-z0-9_.\-]{1,50}"></label>
            <label class="field"><span class="field__label">description_key</span><input class="input" name="description_key" value="<?= e($it['description_key']) ?>" pattern="[A-Za-z0-9_.\-]{0,100}"></label>
            <label class="field"><span class="field__label"><?= e(t('admin.icon')) ?> (public/assets/items)</span><input class="input" name="icon" value="<?= e(basename((string) $it['icon'])) ?>" required></label>
            <label class="field"><span class="field__label"><?= e(t('shop.categories')) ?></span>
                <select class="input input--select input--full" name="category"><?php foreach (ShopRepo::CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $c === $it['category'] ? 'selected' : '' ?>><?= e(t('category.' . $c)) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('admin.rarity')) ?></span>
                <select class="input input--select input--full" name="rarity"><?php foreach (['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'] as $r): ?><option value="<?= $r ?>" <?= $r === $it['rarity'] ? 'selected' : '' ?>><?= e(t('rarity.' . $r)) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('shop.price_pack')) ?> (0 = <?= e(t('shop.free')) ?>)</span><input class="input" type="number" name="price" value="<?= (int) $it['price'] ?>" min="0"></label>
            <label class="field"><span class="field__label"><?= e(t('shop.pack')) ?></span><input class="input" type="number" name="quantity_per_price" value="<?= (int) $it['quantity_per_price'] ?>" min="1"></label>
            <label class="field"><span class="field__label">max_stack (<?= e(t('admin.per_letter')) ?>)</span><input class="input" type="number" name="max_stack" value="<?= (int) $it['max_stack'] ?>" min="1"></label>
            <label class="field"><span class="field__label"><?= e(t('shop.limit')) ?> (0 = ∞)</span><input class="input" type="number" name="daily_limit" value="<?= (int) $it['daily_limit'] ?>" min="0"></label>
        </div>
        <fieldset class="field currency-pick">
            <legend class="field__label"><?= e(t('shop.pay_with')) ?></legend>
            <?php foreach (BalanceRepo::CURRENCIES as $c): ?>
                <label class="currency-pick__opt"><input type="checkbox" name="allowed_currencies[]" value="<?= e($c) ?>" <?= in_array($c, $allowed, true) ? 'checked' : '' ?>><span><?= e(currency_label($c)) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="admin-checks">
            <?= $check('is_visible_in_shop') ?><?= $check('is_visible_in_inventory') ?><?= $check('is_visible') ?><?= $check('can_be_sent_to_char') ?><?= $check('can_sell') ?>
        </div>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
