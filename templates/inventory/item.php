<?php
use Sam\Core\Config;
use Sam\Core\Lang;
use Sam\Repo\ShopRepo;

$qty = (int) $slot['quantity'];
$gameCur = \Sam\Domain\GameCurrency::parse((string) $slot['itemid']); // gold, diamonds ... sent as a letter attachment
$stack = $gameCur !== null ? \Sam\Domain\GameCurrency::perLetter($gameCur) : max(1, (int) $slot['max_stack']);
$sendMax = min($qty, $stack * (int) Config::get('shop.send_max_batches', 20));
$canSend = (int) $slot['can_be_sent_to_char'] === 1 && ($gameCur !== null || preg_match('/^\d+$/', (string) $slot['itemid']));
$price = (float) $slot['buy_price'];
$canSell = (int) $slot['can_sell'] !== 0 && $price >= 1e-12 && $slot['currency_type'] !== 'free';
$desc = Lang::item((string) $slot['description_key']);
// A new server bonus stack goes only to characters on its server.
$bound = \Sam\Repo\InventoryRepo::boundServer((string) $slot['currency_type']);
if ($bound !== null) {
    $characters = array_values(array_filter($characters, static fn ($c) => (int) $c['ServerClusterId'] === $bound));
}
// Taken from a guild treasury for one character: only that character.
$boundChar = \Sam\Repo\InventoryRepo::boundChar((string) $slot['currency_type']);
if ($boundChar !== null) {
    $characters = array_values(array_filter($characters, static fn ($c) => (string) $c['CharacterId'] === $boundChar));
}
?>
<?php if (!$partial): ?><div class="container narrow"><div class="card sheet-page"><?php endif; ?>

<div class="product rarity--<?= e($slot['rarity']) ?>">
    <div class="product__head">
        <span class="item__icon item__icon--lg"><img src="<?= e(ShopRepo::iconUrl($slot['icon'])) ?>" alt="" width="80" height="80"></span>
        <div>
            <h2 class="product__name"><?= e($slot['name']) ?></h2>
            <p class="product__meta"><span class="rarity-tag"><?= e(t('rarity.' . $slot['rarity'])) ?></span> · <?= e(t('inventory.have', ['n' => number($qty)])) ?></p>
        </div>
    </div>
    <?php if ($boundChar !== null): ?>
        <p class="product__bound"><span class="tag tag--bound"><?= e(t('inventory.only_char', ['name' => $characters ? char_name($characters[0]) : '#' . $boundChar])) ?></span></p>
    <?php elseif ($bound !== null): ?>
        <p class="product__bound"><span class="tag tag--bound"><?= e(t('inventory.only_for', ['server' => \Sam\Domain\ServerLaunch::serverName($bound)])) ?></span></p>
    <?php endif; ?>
    <?php if ($desc !== (string) $slot['description_key']): ?>
        <p class="product__desc"><?= e($desc) ?></p>
    <?php endif; ?>

    <?php if (($premDays = \Sam\Domain\Shop::premiumDays($slot)) > 0): ?>
        <form method="post" action="/inventory/premium" class="form action-box">
            <?= csrf_field() ?><input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
            <h3 class="action-box__title">&#128081; <?= e(t('shopx.premium_title', ['n' => $premDays])) ?></h3>
            <label class="field"><span class="field__label"><?= e(t('inventory.qty_max', ['n' => $qty])) ?></span><input class="input" type="number" name="qty" value="1" min="1" max="<?= $qty ?>"></label>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('shopx.premium_activate')) ?></button>
        </form>
    <?php endif; ?>
    <?php if ($isMystery): ?>
        <a class="btn btn--primary btn--block" href="/cabinet#cases"><?= e(t('inventory.open_in_cabinet')) ?></a>
    <?php endif; ?>

    <?php if ($canSend): ?>
        <section class="action-box">
            <h3 class="action-box__title"><?= e(t('inventory.send_title')) ?></h3>
            <?php if (!$characters): ?>
                <p class="muted"><?= e($bound !== null ? t('inventory.no_chars_on', ['server' => \Sam\Domain\ServerLaunch::serverName($bound)]) : t('inventory.no_chars')) ?></p>
            <?php else: ?>
                <form method="post" action="/inventory/send" class="form" data-send-form>
                    <?= csrf_field() ?>
                    <input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
                    <label class="field">
                        <span class="field__label"><?= e(t('inventory.character')) ?></span>
                        <select class="input input--select input--full" name="character" required>
                            <?php foreach ($characters as $c): ?>
                                <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>"><?= e(($c['HostPlayerName'] ?: $c['CharacterName']) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field__label"><?= e(t('inventory.qty_max', ['n' => $sendMax])) ?></span>
                        <span class="stepper">
                            <button type="button" class="stepper__btn stepper__btn--edge" data-step="min" title="Min">Min</button><button type="button" class="stepper__btn" data-step="-1" aria-label="-1">&minus;</button>
                            <input class="input" type="number" name="qty" value="1" min="1" max="<?= $sendMax ?>" required inputmode="numeric">
                            <button type="button" class="stepper__btn" data-step="1" aria-label="+1">+</button><button type="button" class="stepper__btn stepper__btn--edge" data-step="max" title="Max">Max</button>
                        </span>
                    </label>
                    <p class="field__hint"><?= e(t('inventory.send_hint', ['n' => $stack])) ?></p>
                    <button type="submit" class="btn btn--primary btn--block" data-busy-text="<?= e(t('inventory.sending')) ?>"><?= e(t('inventory.send')) ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php elseif (!$isMystery && $premDays === 0): ?>
        <p class="muted"><?= e(t('inventory.not_sendable')) ?></p>
    <?php endif; ?>

    <?php if ($canSell): ?>
        <section class="action-box action-box--sell">
            <h3 class="action-box__title"><?= e(t('inventory.sell_title')) ?></h3>
            <form method="post" action="/inventory/sell" class="form" data-sell-form data-unit="<?= e((string) $price) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="slot_id" value="<?= (int) $slot['slot_id'] ?>">
                <label class="field">
                    <span class="field__label"><?= e(t('inventory.qty_max', ['n' => $qty])) ?></span>
                    <span class="stepper">
                        <button type="button" class="stepper__btn stepper__btn--edge" data-step="min" title="Min">Min</button><button type="button" class="stepper__btn" data-step="-1" aria-label="-1">&minus;</button>
                        <input class="input" type="number" name="qty" value="1" min="1" max="<?= $qty ?>" required inputmode="numeric">
                        <button type="button" class="stepper__btn" data-step="1" aria-label="+1">+</button><button type="button" class="stepper__btn stepper__btn--edge" data-step="max" title="Max">Max</button>
                    </span>
                </label>
                <p class="buy-form__total"><?= e(t('inventory.refund')) ?> <strong data-refund><?= e(number(floor($price))) ?></strong> <?= e(currency_label($slot['currency_type'])) ?></p>
                <button type="submit" class="btn btn--ghost btn--block btn--danger"><?= e(t('inventory.sell')) ?></button>
            </form>
        </section>
    <?php endif; ?>
</div>

<?php if (!$partial): ?>
    <p class="sheet-page__back"><a href="/inventory">&larr; <?= e(t('inventory.back')) ?></a></p>
</div></div>
<?php endif; ?>
