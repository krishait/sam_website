<?php
use Sam\Core\Lang;
use Sam\Repo\ShopRepo;

$currencies = ShopRepo::currenciesForBuyer($item, $balances, $discount); // the preselected coin first
// Bought for a character: the B-Coins of each character's server may be needed (a new server has its own), app.js shows the right one.
if (ShopRepo::allowsServerBc($item) && !empty($characters) && (int) $item['can_be_sent_to_char'] === 1) {
    foreach ($characters as $c) {
        $w = \Sam\Repo\BalanceRepo::coinColumnForServer((int) $c['ServerClusterId']);
        if (!in_array($w, $currencies, true)) {
            $currencies[] = $w;
        }
    }
}
$price = ShopRepo::priceFor($item, $discount, $currencies[0] ?? null);
$base = ShopRepo::basePrice($item, $currencies[0] ?? null);
// Admin → Магазин → Категорії: who may buy here (a minimum VIP level and / or premium)
$me = \Sam\Auth\Auth::user();
$catOpen = \Sam\Repo\ShopCategories::allows((string) $item['category'], (int) \Sam\Domain\Vip::info(\Sam\Domain\Vip::totalDonated((string) $me['username']))['level'], \Sam\Domain\CaseOpener::premiumActive($me));
$perPack = max(1, (int) $item['quantity_per_price']);
$limit = (int) $item['daily_limit'];
$leftItems = $limit > 0 ? max(0, $limit - $bought) : null;
$maxPacks = $leftItems !== null ? intdiv($leftItems, $perPack) : 999;
$desc = Lang::item((string) $item['description_key']);
?>
<?php if (!$partial): ?><div class="container narrow"><div class="card sheet-page"><?php endif; ?>

<div class="product rarity--<?= e($item['rarity']) ?>">
    <div class="product__head">
        <?php $off = $price > 0 && $price < $base ? ShopRepo::discountFor($item, $discount) : 0; ?>
        <span class="item__icon item__icon--lg product__icon"><img src="<?= e(ShopRepo::iconUrl($item['icon'])) ?>" alt="" width="80" height="80">
            <?php if ($perPack > 1): ?><span class="item__pack" title="<?= e(t('shop.pack') . ': ' . number($perPack)) ?>">&times;<?= e($perPack > 999 ? number_short($perPack) : (string) $perPack) ?></span><?php endif; ?>
            <?php if ($off > 0): ?><span class="item__sale product__sale" title="<?= e(t('shop.discount')) ?><?= (int) ($item['vip_discount'] ?? 1) === 1 && $discount > 0 && $off === $discount ? ' · VIP' : '' ?>">&minus;<?= $off ?>%</span><?php endif; ?>
        </span>
        <div>
            <h2 class="product__name"><?= e($item['name']) ?></h2>
            <p class="product__meta">
                <span class="rarity-tag"><?= e(t('rarity.' . $item['rarity'])) ?></span>
                · <?= e(\Sam\Repo\ShopCategories::label((string) $item['category'])) ?>
            </p>
        </div>
    </div>
    <?php if ($desc !== (string) $item['description_key']): ?>
        <p class="product__desc"><?= e($desc) ?></p>
    <?php endif; ?>

    <ul class="facts">
        <li><span><?= e(t('shop.price_pack')) ?></span><strong><?= $price === 0 ? e(t('shop.free')) : e(number($price)) . coin_img($currencies[0] ?? 'coins', 16, 'js-pay-coin') . '<small class="cur-tag" data-pay-tag>' . currency_short($currencies[0] ?? 'coins') . '</small>' ?><?php if ($price > 0 && $price < $base): ?> <s><?= e(number($base)) ?></s><?php endif; ?></strong></li>
        <?php if ($leftItems !== null): ?>
            <li><span><?= e(t('shop.limit')) ?></span><strong><?= e(t('shop.left_of', ['n' => $leftItems, 'max' => $limit])) ?></strong></li>
        <?php endif; ?>
    </ul>

    <?php if (!$catOpen): ?>
        <p class="alert alert--warn"><span>&#128274; <?= e(t('shopcat.need', ['need' => \Sam\Repo\ShopCategories::requirement((string) $item['category'])])) ?></span></p>
    <?php elseif ($maxPacks < 1): ?>
        <p class="alert alert--warn"><span><?= e(t('shop.sold_out_today')) ?></span></p>
    <?php elseif ($price > 0 && !$currencies): ?>
        <p class="alert alert--warn"><span><?= e(t('shop.err_bad_currency')) ?></span></p>
    <?php else: ?>
        <?php $fid = 'buy-' . (int) $item['id']; ?>
        <form method="post" action="/shop/buy" class="form buy-form" id="<?= $fid ?>" data-buy-form data-price="<?= $price ?>" data-per-pack="<?= $perPack ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">

            <p class="buy-form__total">
                <?= e(t('shop.you_get')) ?> <strong data-total-items><?= $perPack ?></strong>
                <?php if ($price > 0): ?> · <?= e(t('shop.total')) ?> <strong data-total-price><?= e(number($price)) ?></strong><?= coin_img($currencies[0] ?? 'coins', 16, 'js-pay-coin') ?><small class="cur-tag" data-pay-tag><?= currency_short($currencies[0] ?? 'coins') ?></small><?php endif; ?>
            </p>
            <p class="buy-form__warn" data-no-funds hidden><?= e(t('shop.err_no_funds')) ?></p>

        </form>
            <?php /* One row pinned to the bottom of the item window: what to pay with, and the buy button with the total.
                     Outside the form (form="…" keeps them in it) so it can stay at the bottom while the whole window scrolls. */ ?>
            <div class="buy-form__bar buy-form__bar--rows" data-buy-bar>
            <div class="buy-form__row">
            <?php if (!empty($characters)): /* where the items go: the site inventory or a character (remembered) */ ?>
                <label class="buy-form__to">
                    <span class="sr-only"><?= e(t('shop.buy_to')) ?></span>
                    <?php /* Bought straight to a character (the main one first); each character's B-Coins are its server's
                             (data-wallet): app.js shows only that coin and G-Coins in the currency list. */ ?>
                    <select class="input input--select" name="to" form="<?= $fid ?>" data-buy-to data-direct title="<?= e(t('shop.buy_to')) ?>">
                        <?php foreach ($characters as $c): ?>
                            <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>" data-wallet="<?= e(\Sam\Repo\BalanceRepo::coinColumnForServer((int) $c['ServerClusterId'])) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>>&#129485; <?= e(t('shop.to_char', ['name' => ($c['HostPlayerName'] ?: $c['CharacterName']) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
                <span class="stepper buy-form__qty" title="<?= e(t('shop.packs')) ?>">
                    <button type="button" class="stepper__btn" data-step="-1" aria-label="-1" title="<?= e(t('stepper.minus')) ?>">&minus;</button>
                    <input class="input" type="number" name="packs" form="<?= $fid ?>" value="1" min="1" max="<?= (int) min($maxPacks, 999) ?>" required inputmode="numeric" aria-label="<?= e(t('shop.packs')) ?>">
                    <button type="button" class="stepper__btn" data-step="1" aria-label="+1" title="<?= e(t('stepper.plus')) ?>">+</button>
                </span>
            </div>
            <div class="buy-form__row">
            <?php if ($price > 0): ?>
                <label class="buy-form__pay">
                    <span class="sr-only"><?= e(t('shop.pay_with')) ?></span>
                    <select class="input currency-select" name="currency" form="<?= $fid ?>" data-currency-select title="<?= e(t('shop.pay_with')) ?>">
                        <?php foreach ($currencies as $i => $cur): $bal = $balances[$cur]['balance'] ?? 0; ?>
                            <option value="<?= e($cur) ?>" <?= $i === 0 ? 'selected' : '' ?> data-balance="<?= (int) $bal ?>" data-icon="<?= e(currency_icon($cur)) ?>" data-tag="<?= currency_short($cur) ?>" data-price="<?= ShopRepo::priceFor($item, $discount, $cur) ?>"><?= e(currency_label($cur)) ?> — <?= e(number($bal)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
                <button type="submit" form="<?= $fid ?>" class="btn btn--primary buy-form__btn"><span><?= e($price > 0 ? t('shop.buy') : t('shop.take_free')) ?></span><?php if ($price > 0): ?><span class="buy-form__btn-price"><span data-total-price><?= e(number($price)) ?></span><?= coin_img($currencies[0] ?? 'coins', 16, 'js-pay-coin') ?><small class="cur-tag" data-pay-tag><?= currency_short($currencies[0] ?? 'coins') ?></small></span><?php endif; ?></button>
            </div>
            </div>
    <?php endif; ?>
</div>

<?php if (!$partial): ?>
    <p class="sheet-page__back"><a href="<?= e($back) ?>">&larr; <?= e(t('shop.back')) ?></a></p>
</div></div>
<?php endif; ?>
