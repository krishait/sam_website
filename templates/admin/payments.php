<?php
use Sam\Core\Config;
use Sam\Repo\PaymentSettings;

$v = PaymentSettings::current();
$input = static fn (string $m, string $f, string $type = 'text', string $extra = '') =>
    '<label class="field"><span class="field__label">' . e(t("pay.f_$f")) . '</span><input class="input" type="' . $type . '" name="' . e("{$m}[{$f}]") . '" value="' . e((string) $v[$m][$f]) . '" ' . $extra . '></label>';
$toggle = static fn (string $m) =>
    '<label class="check"><input type="checkbox" name="' . e("{$m}[enabled]") . '" value="1"' . ($v[$m]['enabled'] ? ' checked' : '') . '> <span>' . e(t('pay.enabled')) . '</span></label>';
$note = static fn (string $m) =>
    '<label class="field"><span class="field__label">' . e(t('pay.f_note')) . '</span><textarea class="input input--area" name="' . e("{$m}[note]") . '" rows="3" maxlength="1000">' . e((string) $v[$m]['note']) . '</textarea></label>';
$secret = static fn (string $key) => (string) Config::get($key, '') !== '';
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('pay.admin_title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/payments" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('pay.admin_hint')) ?></p>

        <fieldset class="send-block">
            <legend class="field__label">FunPay</legend>
            <?= $toggle('funpay') ?>
            <div class="form-grid">
                <?= $input('funpay', 'lot_url', 'url', 'placeholder="https://funpay.com/lots/offer?id=…"') ?>
                <?= $input('funpay', 'title_contains') ?>
            </div>
            <?= $note('funpay') ?>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label">PayPal</legend>
            <?= $toggle('paypal') ?>
            <div class="form-grid">
                <?= $input('paypal', 'price_per_coin', 'number', 'step="0.0001" min="0.0001"') ?>
                <?= $input('paypal', 'min', 'number', 'min="1"') ?>
                <?= $input('paypal', 'max', 'number', 'min="1"') ?>
            </div>
            <p class="field__hint"><?= e(t('pay.secrets', ['keys' => 'topup.paypal.client_id, topup.paypal.secret, topup.paypal.mode'])) ?>
                <?= $secret('topup.paypal.client_id') && $secret('topup.paypal.secret') ? '&#10004; ' . e(t('pay.secrets_set')) : '&#9888; ' . e(t('pay.secrets_missing')) ?></p>
            <?= $note('paypal') ?>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label">Monobank (банка)</legend>
            <?= $toggle('monobank') ?>
            <div class="form-grid">
                <?= $input('monobank', 'jar_url', 'url', 'placeholder="https://send.monobank.ua/jar/…"') ?>
                <?= $input('monobank', 'coins_per_uah', 'number', 'step="0.01" min="0.01"') ?>
                <?= $input('monobank', 'min_uah', 'number', 'min="1"') ?>
            </div>
            <p class="field__hint"><?= e(t('pay.secrets', ['keys' => 'topup.monobank.token'])) ?>
                <?= $secret('topup.monobank.token') ? '&#10004; ' . e(t('pay.secrets_set')) : '&#9888; ' . e(t('pay.secrets_missing')) ?>
                <br><?= ($jar = \Sam\Domain\Monobank::resolvedJar()) !== null ? '&#10004; ' . e(t('pay.jar_found')) : '&#8230; ' . e(t('pay.jar_pending')) ?></p>
            <?= $note('monobank') ?>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('pay.premium_bonus')) ?></legend>
            <div class="form-grid">
                <?= $input('premium_bonus', 'min_coins', 'number', 'min="0"') ?>
                <?= $input('premium_bonus', 'days', 'number', 'min="0"') ?>
            </div>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
