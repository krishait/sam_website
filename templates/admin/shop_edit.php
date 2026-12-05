<?php
use Sam\Core\Lang;
use Sam\Repo\BalanceRepo;
use Sam\Repo\ItemNames;
use Sam\Repo\ShopRepo;

$it = $item ?? [
    'id' => null, 'itemid' => '', 'name_key' => '', 'description_key' => '', 'icon' => 'items/default.png', 'price' => 100,
    'max_stack' => 1, 'category' => 'equipment', 'rarity' => 'common', 'quantity_per_price' => 1, 'daily_limit' => 0,
    'allowed_currencies' => ShopRepo::DEFAULT_CURRENCIES, 'is_visible' => 1, 'is_visible_in_shop' => 1,
    'is_visible_in_inventory' => 1, 'can_be_sent_to_char' => 1, 'can_sell' => 1, 'vip_discount' => 1, 'discount' => 0,
];
$it += ['vip_discount' => 1, 'discount' => 0]; // columns from sql_vip_rewards.sql may not exist yet
$allowed = array_map('trim', explode(',', (string) $it['allowed_currencies']));
$check = static fn (string $name) => '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . ((int) $it[$name] ? ' checked' : '') . '> <span>' . e(t('admin.f_' . $name)) . '</span></label>';
$names = $it['name_key'] !== '' ? ItemNames::get((string) $it['name_key']) : array_fill_keys(ItemNames::LANGS, '');
$descs = $it['description_key'] !== '' ? ItemNames::get((string) $it['description_key']) : array_fill_keys(ItemNames::LANGS, '');
$iconPath = ShopRepo::iconPath((string) $it['icon']) ?? (string) $it['icon'];
?>
<div class="container store admin">
    <header class="store__head">
        <div class="product__head rarity--<?= e($it['rarity']) ?>">
            <span class="item__icon item__icon--lg"><img src="<?= e(ShopRepo::iconUrl($it['icon'])) ?>" alt="" width="76" height="76" data-icon-preview></span>
            <div>
                <h1 class="page-title"><?= e($it['id'] ? Lang::item((string) $it['name_key']) : t('admin.item_new')) ?></h1>
                <?php if ($it['id']): ?><p class="page-sub">id <?= (int) $it['id'] ?> · itemid <?= e($it['itemid']) ?></p><?php endif; ?>
            </div>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/shop">&larr; <?= e(t('admin.shop')) ?></a>
    </header>
    <?php if (empty($panel)): ?><?= \Sam\Core\View::partial('admin_nav') ?><?php endif; ?>

    <form method="post" action="/admin/shop/save" class="card admin-form form" data-shop-item-form>
        <?php if (!empty($panel)): ?><input type="hidden" name="panel" value="1"><?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">

        <fieldset class="texts">
            <legend class="field__label"><?= e(t('admin.item_texts')) ?></legend>
            <?php foreach (ItemNames::LANGS as $n => $lang): ?>
                <input class="texts__radio" type="radio" name="_texts_tab" id="texts-<?= e($lang) ?>" <?= $n === 0 ? 'checked' : '' ?>>
            <?php endforeach; ?>
            <div class="texts__tabs">
                <?php foreach (ItemNames::LANGS as $lang): ?>
                    <label class="chip texts__tab texts__tab--<?= e($lang) ?>" for="texts-<?= e($lang) ?>"><?= e(strtoupper($lang)) ?><?= $names[$lang] === '' ? ' ·' : '' ?></label>
                <?php endforeach; ?>
            </div>
            <?php foreach (ItemNames::LANGS as $lang): ?>
                <div class="texts__panel texts__panel--<?= e($lang) ?>">
                    <label class="field"><span class="field__label"><?= e(t('admin.item_name')) ?> (<?= e(strtoupper($lang)) ?>)</span>
                        <input class="input" name="name[<?= e($lang) ?>]" value="<?= e($names[$lang]) ?>" maxlength="120" lang="<?= e($lang) ?>"></label>
                    <label class="field"><span class="field__label"><?= e(t('admin.item_desc')) ?> (<?= e(strtoupper($lang)) ?>)</span>
                        <textarea class="input texts__desc" name="desc[<?= e($lang) ?>]" maxlength="2000" rows="4" lang="<?= e($lang) ?>"><?= e($descs[$lang]) ?></textarea></label>
                </div>
            <?php endforeach; ?>
            <p class="field__hint"><?= e(t('admin.item_texts_hint')) ?></p>
        </fieldset>

        <div class="form-grid">
            <?php $gameItem = ctype_digit((string) $it['itemid']) ? \Sam\Repo\GameItems::find((int) $it['itemid']) : null; ?>
            <label class="field"><span class="field__label">itemid (<?= e(t('admin.in_game')) ?>)</span><input class="input" name="itemid" value="<?= e($it['itemid']) ?>" required pattern="-?[0-9]{1,10}|premium:[0-9]{1,4}|(money|cash|bindcash|exp|vipexp):[0-9]{1,10}" data-item-pick placeholder="<?= e(t('admin.item_pick_hint')) ?>">
                <?php if ($gameItem): ?><span class="field__hint"><?= e(t('admin.game_name')) ?>: <?= e($gameItem['name']) ?> · <?= e(t('rarity.' . $gameItem['rarity'])) ?> · ×<?= (int) $gameItem['stack'] ?></span><?php endif; ?>
                <span class="field__hint"><?= e(t('shopx.premium_item_hint')) ?></span>
                <span class="field__hint"><?= e(t('gcur.hint')) ?></span>
                <span class="gcur-fill"><?php foreach (array_keys(\Sam\Domain\GameCurrency::KINDS) as $k): ?><button type="button" class="chip" data-itemid-fill="<?= $k ?>:1000"><?= e(t('gcur.' . $k)) ?></button><?php endforeach; ?></span>
                <?php if ($gc = \Sam\Domain\GameCurrency::parse((string) $it['itemid'])): ?><span class="field__hint"><?= e(t('gcur.is', ['what' => \Sam\Domain\GameCurrency::label($gc['kind'], $gc['amount']), 'n' => number(\Sam\Domain\GameCurrency::perLetter($gc))])) ?></span><?php endif; ?>
                <span class="field__hint"><?= e(t('admin.game_fill_hint')) ?> <button type="button" class="btn btn--ghost btn--sm" data-game-fill <?= $gameItem ? '' : 'hidden' ?>><?= e(t('admin.game_fill')) ?></button></span></label>
            <label class="field"><span class="field__label">name_key</span><input class="input" name="name_key" value="<?= e($it['name_key']) ?>" pattern="[A-Za-z0-9_.\-]{1,50}" <?= $it['id'] ? 'required' : 'placeholder="' . e(t('admin.key_auto')) . '"' ?>></label>
            <label class="field"><span class="field__label">description_key</span><input class="input" name="description_key" value="<?= e($it['description_key']) ?>" pattern="[A-Za-z0-9_.\-]{0,100}" placeholder="<?= e(t('admin.key_auto')) ?>"></label>
            <div class="field">
                <span class="field__label"><?= e(t('admin.icon')) ?></span>
                <div class="icon-field">
                    <input class="input" name="icon" value="<?= e($iconPath) ?>" required data-icon-input>
                    <button type="button" class="btn btn--ghost btn--sm" data-icon-picker-open><?= e(t('admin.icon_pick')) ?></button>
                </div>
            </div>
            <label class="field"><span class="field__label"><?= e(t('shop.categories')) ?></span>
                <select class="input input--select input--full" name="category"><?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?><option value="<?= e($c) ?>" <?= $c === $it['category'] ? 'selected' : '' ?>><?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?></select></label>
            <?php $autoGrp = \Sam\Repo\ShopGroups::gameGroup((string) ($it['itemid'] ?? '')) ?? (\Sam\Domain\GameCurrency::is((string) ($it['itemid'] ?? '')) ? \Sam\Repo\ShopGroups::CURRENCY : \Sam\Repo\ShopGroups::SITE); ?>
            <label class="field"><span class="field__label"><?= e(t('grp.own')) ?></span>
                <?php if (ShopRepo::hasGroups()): $own = (string) ($it['item_group'] ?? ''); ?>
                    <select class="input input--select input--full" name="item_group">
                        <option value=""><?= e(t('grp.auto_is', ['g' => \Sam\Repo\ShopGroups::label($autoGrp)])) ?></option>
                        <?php foreach (\Sam\Repo\ShopGroups::keys() as $g): if ($g === $autoGrp) { continue; } ?><option value="<?= e($g) ?>" <?= $g === $own ? 'selected' : '' ?>><?= e(\Sam\Repo\ShopGroups::label($g)) ?></option><?php endforeach; ?>
                    </select>
                    <span class="field__hint"><?= e(t('grp.own_hint')) ?></span>
                <?php else: ?>
                    <input class="input" value="<?= e(\Sam\Repo\ShopGroups::label($autoGrp)) ?>" disabled><span class="field__hint"><?= e(t('grp.need_sql')) ?></span>
                <?php endif; ?></label>
            <label class="field"><span class="field__label"><?= e(t('admin.rarity')) ?></span>
                <select class="input input--select input--full" name="rarity" data-rarity-select><?php foreach (['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'] as $r): ?><option value="<?= $r ?>" <?= $r === $it['rarity'] ? 'selected' : '' ?>><?= e(t('rarity.' . $r)) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('shop.price_pack')) ?> (0 = <?= e(t('shop.free')) ?>)</span><input class="input" type="number" name="price" value="<?= (int) $it['price'] ?>" min="0"></label>
            <?php if (ShopRepo::hasDualPrices()): ?>
                <label class="field"><span class="field__label"><?= e(t('shopx.price_b')) ?></span><input class="input" type="number" name="price_b" value="<?= e((string) ($it['price_b'] ?? '')) ?>" min="0" placeholder="<?= e(t('shopx.price_b_same')) ?>"><span class="field__hint"><?= e(t('shopx.price_b_hint')) ?></span></label>
            <?php endif; ?>
            <label class="field"><span class="field__label"><?= e(t('shop.pack')) ?></span><input class="input" type="number" name="quantity_per_price" value="<?= (int) $it['quantity_per_price'] ?>" min="1" max="<?= ShopRepo::MAX_PACK ?>"><span class="field__hint"><?= e(t('admin.pack_hint', ['max' => number(ShopRepo::MAX_PACK)])) ?></span></label>
            <label class="field"><span class="field__label">max_stack (<?= e(t('admin.per_letter')) ?>)</span><input class="input" type="number" name="max_stack" value="<?= (int) $it['max_stack'] ?>" min="1"></label>
            <label class="field"><span class="field__label"><?= e(t('shop.limit')) ?> (0 = ∞)</span><input class="input" type="number" name="daily_limit" value="<?= (int) $it['daily_limit'] ?>" min="0"></label>
            <?php if (ShopRepo::hasDiscounts()): ?>
                <label class="field"><span class="field__label"><?= e(t('shop.own_discount', ['max' => ShopRepo::MAX_DISCOUNT])) ?></span><input class="input" type="number" name="discount" value="<?= (int) $it['discount'] ?>" min="0" max="<?= ShopRepo::MAX_DISCOUNT ?>"></label>
            <?php endif; ?>
        </div>
        <fieldset class="field currency-pick">
            <legend class="field__label"><?= e(t('shop.pay_with')) ?></legend>
            <?php foreach (ShopRepo::currencyOptions() as $c): ?>
                <label class="currency-pick__opt"><input type="checkbox" name="allowed_currencies[]" value="<?= e($c) ?>" <?= in_array($c, $allowed, true) ? 'checked' : '' ?>><span><?= e(currency_label($c)) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="admin-checks">
            <?= $check('is_visible_in_shop') ?><?= $check('is_visible_in_inventory') ?><?= $check('is_visible') ?><?= $check('can_be_sent_to_char') ?><?= $check('can_sell') ?><?= ShopRepo::hasDiscounts() ? $check('vip_discount') : '' ?>
        </div>
        <p class="field__hint"><?= e(ShopRepo::hasDiscounts() ? t('shop.discount_rule') : t('shop.discount_sql')) ?></p>
        <?php if (ShopRepo::hasNewBadge()): $nb = isset($it['new_badge']) && $it['new_badge'] !== null ? (string) (int) $it['new_badge'] : ''; ?>
            <label class="field">
                <span class="field__label"><?= e(t('shop.new_badge')) ?></span>
                <select class="input input--select" name="new_badge">
                    <option value="" <?= $nb === '' ? 'selected' : '' ?>><?= e(t('shop.new_auto', ['n' => ShopRepo::NEW_DAYS])) ?></option>
                    <option value="1" <?= $nb === '1' ? 'selected' : '' ?>><?= e(t('shop.new_always')) ?></option>
                    <option value="0" <?= $nb === '0' ? 'selected' : '' ?>><?= e(t('shop.new_never')) ?></option>
                </select>
            </label>
        <?php else: ?>
            <p class="field__hint"><?= e(t('shop.new_auto', ['n' => ShopRepo::NEW_DAYS])) ?>. <?= e(t('shop.new_sql')) ?> <code>ALTER TABLE shop_items ADD COLUMN new_badge TINYINT NULL;</code></p>
        <?php endif; ?>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php if ($it['id']): /* the same game item in another shop: a copy of this one there */ ?>
        <form method="post" action="/admin/shop/bulk" class="card admin-box form--inline shop-copy">
            <?= csrf_field() ?><input type="hidden" name="action" value="copy"><input type="hidden" name="open" value="1">
            <input type="hidden" name="ids[]" value="<?= (int) $it['id'] ?>"><input type="hidden" name="back" value="/admin/shop/<?= (int) $it['id'] ?>">
            <label class="field"><span class="field__label">&#128203; <?= e(t('shopx.copy_title')) ?></span>
                <select class="input input--select" name="category"><?php foreach (\Sam\Repo\ShopCategories::keys() as $c): if ($c === $it['category']) { continue; } ?><option value="<?= e($c) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?></select></label>
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('shopx.copy_btn')) ?></button>
            <p class="field__hint"><?= e(t('shopx.copy_hint')) ?></p>
        </form>
    <?php endif; ?>

    <dialog class="sheet icon-picker" data-icon-picker aria-label="<?= e(t('admin.icon_pick')) ?>">
        <button type="button" class="sheet__close" data-icon-picker-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <h2 class="settings-card__title"><?= e(t('admin.icon_pick')) ?></h2>
        <input class="input" type="search" placeholder="<?= e(t('admin.icon_search')) ?>" data-icon-search>
        <p class="field__hint" data-icon-count></p>
        <div class="icon-grid" data-icon-grid>
            <?php foreach ($icons as $path): ?>
                <button type="button" class="icon-grid__btn<?= $path === $iconPath ? ' is-active' : '' ?>" data-icon="<?= e($path) ?>" title="<?= e($path) ?>"><img src="/assets/<?= e($path) ?>" alt="" loading="lazy" width="48" height="48"></button>
            <?php endforeach; ?>
        </div>
    </dialog>
</div>
