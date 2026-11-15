<?php
/**
 * Shared admin item picker (app.js [data-ip]): a ☰ button next to every reward item field (shop items, «ID · name»)
 * and every in-game itemid field (data-item-pick) opens this modal: search, category / type, quality, «has icon»,
 * a page of 60 with icons; a click fills the field. Data: GET /admin/item-picker.
 */
use Sam\Repo\GameItems;
use Sam\Repo\ShopRepo;

$rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];
?>
<dialog class="sheet item-picker" id="item-picker" data-ip aria-labelledby="item-picker-title">
    <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <h2 class="item-picker__title" id="item-picker-title"><?= e(t('ip.title')) ?></h2>
    <div class="item-picker__filters">
        <input class="input" type="search" data-ip-q placeholder="<?= e(t('ip.search')) ?>" aria-label="<?= e(t('ip.search')) ?>">
        <select class="input input--select" data-ip-cat data-src="shop" aria-label="<?= e(t('ip.category')) ?>">
            <option value=""><?= e(t('ip.all_categories')) ?></option>
            <?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?><option value="<?= e($c) ?>"><?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?>
        </select>
        <select class="input input--select" data-ip-cat data-src="game" aria-label="<?= e(t('ip.type')) ?>" hidden>
            <option value=""><?= e(t('ip.all_types')) ?></option>
            <?php foreach (GameItems::types() as $type => $n): ?><option value="<?= e($type) ?>"><?= e($type) ?> (<?= (int) $n ?>)</option><?php endforeach; ?>
        </select>
        <select class="input input--select" data-ip-rarity aria-label="<?= e(t('ip.quality')) ?>">
            <option value=""><?= e(t('ip.all_qualities')) ?></option>
            <?php foreach ($rarities as $r): ?><option value="<?= $r ?>"><?= e(t('rarity.' . $r)) ?></option><?php endforeach; ?>
        </select>
        <label class="check"><input type="checkbox" data-ip-icon value="1"> <span><?= e(t('ip.with_icon')) ?></span></label>
    </div>
    <p class="muted item-picker__count" data-ip-count></p>
    <div class="item-picker__grid" data-ip-list></div>
    <div class="item-picker__pager">
        <button type="button" class="btn btn--ghost btn--sm" data-ip-prev>&larr;</button>
        <span data-ip-page></span>
        <button type="button" class="btn btn--ghost btn--sm" data-ip-next>&rarr;</button>
    </div>
</dialog>
