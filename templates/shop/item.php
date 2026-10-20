<?php
use Sam\Core\Lang;
use Sam\Repo\ShopRepo;

$price = ShopRepo::priceFor($item, $discount);
$perPack = max(1, (int) $item['quantity_per_price']);
$limit = (int) $item['daily_limit'];
$leftItems = $limit > 0 ? max(0, $limit - $bought) : null;
$maxPacks = $leftItems !== null ? intdiv($leftItems, $perPack) : 999;
$currencies = ShopRepo::currencies($item);
$desc = Lang::item((string) $item['description_key']);
?>
<?php if (!$partial): ?><div class="container narrow"><div class="card sheet-page"><?php endif; ?>

<div class="product rarity--<?= e($item['rarity']) ?>">
    <div class="product__head">
        <span class="item__icon item__icon--lg"><img src="<?= e(ShopRepo::iconUrl($item['icon'])) ?>" alt="" width="80" height="80"></span>
        <div>
            <h2 class="product__name"><?= e($item['name']) ?></h2>
            <p class="product__meta">
                <span class="rarity-tag"><?= e(t('rarity.' . $item['rarity'])) ?></span>
                · <?= e(t('category.' . $item['category'])) ?>
            </p>
        </div>
    </div>
    <?php if ($desc !== (string) $item['description_key']): ?>
        <p class="product__desc"><?= e($desc) ?></p>
    <?php endif; ?>

    <ul class="facts">
        <li><span><?= e(t('shop.pack')) ?></span><strong>&times;<?= $perPack ?></strong></li>
        <li><span><?= e(t('shop.price_pack')) ?></span><strong><?= $price === 0 ? e(t('shop.free')) : e(number($price)) . '<img class="coin" src="' . e(price_icon((string) $item['allowed_currencies'])) . '" alt="" width="16" height="16">' ?><?php if ($price > 0 && $price < (int) $item['price']): ?> <s><?= e(number($item['price'])) ?></s><?php endif; ?></strong></li>
        <?php if ($leftItems !== null): ?>
            <li><span><?= e(t('shop.limit')) ?></span><strong><?= e(t('shop.left_of', ['n' => $leftItems, 'max' => $limit])) ?></strong></li>
        <?php endif; ?>
        <li><span><?= e(t('shop.to_game')) ?></span><strong><?= (int) $item['can_be_sent_to_char'] === 1 ? e(t('common.yes')) : e(t('common.no')) ?></strong></li>
    </ul>

    <?php if ($maxPacks < 1): ?>
        <p class="alert alert--warn"><span><?= e(t('shop.sold_out_today')) ?></span></p>
    <?php elseif ($price > 0 && !$currencies): ?>
        <p class="alert alert--warn"><span><?= e(t('shop.err_bad_currency')) ?></span></p>
    <?php else: ?>
        <form method="post" action="/shop/buy" class="form buy-form" data-buy-form data-price="<?= $price ?>" data-per-pack="<?= $perPack ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">

            <label class="field">
                <span class="field__label"><?= e(t('shop.packs')) ?></span>
                <span class="stepper">
                    <button type="button" class="stepper__btn stepper__btn--edge" data-step="min" title="Min">Min</button><button type="button" class="stepper__btn" data-step="-1" aria-label="-1">&minus;</button>
                    <input class="input" type="number" name="packs" value="1" min="1" max="<?= (int) min($maxPacks, 999) ?>" required inputmode="numeric">
                    <button type="button" class="stepper__btn" data-step="1" aria-label="+1">+</button><button type="button" class="stepper__btn stepper__btn--edge" data-step="max" title="Max">Max</button>
                </span>
            </label>

            <?php if ($price > 0): ?>
                <fieldset class="field currency-pick">
                    <legend class="field__label"><?= e(t('shop.pay_with')) ?></legend>
                    <?php foreach ($currencies as $i => $cur): $bal = $balances[$cur]['balance'] ?? 0; ?>
                        <label class="currency-pick__opt">
                            <input type="radio" name="currency" value="<?= e($cur) ?>" <?= $i === 0 ? 'checked' : '' ?> data-balance="<?= (int) $bal ?>">
                            <span><img class="coin" src="<?= e(currency_icon($cur)) ?>" alt="" width="16" height="16"><?= e(currency_label($cur)) ?></span>
                            <small><?= e(number($bal)) ?></small>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endif; ?>

            <p class="buy-form__total">
                <?= e(t('shop.you_get')) ?> <strong data-total-items><?= $perPack ?></strong>
                <?php if ($price > 0): ?> · <?= e(t('shop.total')) ?> <strong data-total-price><?= e(number($price)) ?></strong><img class="coin" src="<?= e(price_icon((string) $item['allowed_currencies'])) ?>" alt="" width="16" height="16"><?php endif; ?>
            </p>
            <p class="buy-form__warn" data-no-funds hidden><?= e(t('shop.err_no_funds')) ?></p>
            <button type="submit" class="btn btn--primary btn--block"><?= e($price > 0 ? t('shop.buy') : t('shop.take_free')) ?></button>
        </form>
    <?php endif; ?>
</div>

<?php if (!$partial): ?>
    <p class="sheet-page__back"><a href="<?= e($back) ?>">&larr; <?= e(t('shop.back')) ?></a></p>
</div></div>
<?php endif; ?>
