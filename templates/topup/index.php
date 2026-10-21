<?php
use Sam\Core\Config;
use Sam\Core\Session;

$labels = ['funpay_claim' => 'FunPay', 'paypal_topup' => 'PayPal', 'add' => t('topup.src_admin'), 'admin_add' => t('topup.src_admin')];
$price = (float) Config::get('topup.paypal.price_per_coin', 0.05);
$min = (int) Config::get('topup.paypal.min', 100);
$max = (int) Config::get('topup.paypal.max', 50000);
$bonusMin = (int) Config::get('topup.premium_bonus.min_coins', 100);
$bonusDays = (int) Config::get('topup.premium_bonus.days', 7);
$acceptFirst = '<p class="alert alert--warn"><span><a href="#rules">' . e(t('topup.accept_first')) . '</a></span></p>';
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('topup.title')) ?></h1>
            <p class="page-sub"><?= e(t('topup.subtitle')) ?><?php if ($bonusMin > 0): ?> <?= e(t('topup.bonus_hint', ['n' => $bonusMin, 'd' => $bonusDays])) ?><?php endif; ?></p>
        </div>
    </header>

    <?php ob_start(); ?>
        <ul class="rules-card__list">
            <li><?= e(t('topup.agreement')) ?></li>
            <li><?= e(t('topup.rule_account')) ?></li>
            <li><?= e(t('topup.rule_order')) ?></li>
            <li><?= e(t('topup.rule_support')) ?></li>
        </ul>
    <?php $rulesList = ob_get_clean(); ?>
    <?php if ($agreed): ?>
        <!-- Already accepted: the rules stay one click away instead of taking the top of the page. -->
        <details class="card rules-card is-agreed" id="rules">
            <summary class="rules-card__summary">
                <span class="pay-card__title"><?= e(t('topup.rules_title')) ?></span>
                <span class="rules-card__ok">&#10004; <?= e(t('topup.rules_accepted')) ?></span>
            </summary>
            <?= $rulesList ?>
        </details>
    <?php else: ?>
    <section class="card rules-card" id="rules">
        <h2 class="pay-card__title"><?= e(t('topup.rules_title')) ?></h2>
        <?= $rulesList ?>
        <form method="post" action="/topup/agree" class="form--inline rules-card__form">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="agree" value="1" required> <span><?= e(t('topup.agree_label')) ?></span></label>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('topup.agree_btn')) ?></button>
        </form>
    </section>
    <?php endif; ?>

    <div class="pay-grid <?= $agreed ? '' : 'is-locked' ?>" id="methods">
        <?php if ($funpayOn): ?>
            <section class="card pay-card" id="funpay">
                <h2 class="pay-card__title">FunPay</h2>
                <p class="muted"><?= e(t('topup.funpay_text')) ?></p>
                <ol class="pay-steps">
                    <li>
                        <span><?= e(t('topup.funpay_step1')) ?></span>
                        <a class="btn btn--ghost btn--sm" href="<?= e(Config::get('topup.funpay.lot_url')) ?>" target="_blank" rel="noopener"><?= e(t('topup.funpay_open')) ?> &#8599;</a>
                    </li>
                    <li><span><?= e(t('topup.funpay_step2')) ?></span></li>
                    <li><span><?= e(t('topup.funpay_step3')) ?></span></li>
                </ol>
                <?php if (!$agreed): ?>
                    <?= $acceptFirst ?>
                <?php else: ?>
                    <form method="post" action="/topup/funpay" class="form">
                        <?= csrf_field() ?>
                        <label class="field">
                            <span class="field__label"><?= e(t('topup.order_id')) ?></span>
                            <input class="input input--mono" type="text" name="order_id" value="<?= e(Session::old('order_id')) ?>"
                                   placeholder="#KA6BS3P8" maxlength="21" required autocomplete="off" spellcheck="false">
                        </label>
                        <button type="submit" class="btn btn--primary btn--block"><?= e(t('topup.claim')) ?></button>
                    </form>
                    <p class="field__hint"><?= e(t('topup.funpay_note')) ?></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($paypalOn): ?>
            <section class="card pay-card" id="paypal">
                <h2 class="pay-card__title">PayPal</h2>
                <p class="muted"><?= e(t('topup.paypal_text')) ?></p>
                <?php if (!$agreed): ?>
                    <?= $acceptFirst ?>
                <?php else: ?>
                    <form method="post" action="/topup/paypal" class="form" data-paypal-form data-price="<?= e((string) $price) ?>">
                        <?= csrf_field() ?>
                        <div class="presets" role="group" aria-label="<?= e(t('topup.presets')) ?>">
                            <?php foreach ([100, 300, 500, 1000, 3000] as $p): if ($p < $min || $p > $max) continue; ?>
                                <button type="button" class="chip" data-coins="<?= $p ?>"><?= number($p) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <label class="field">
                            <span class="field__label"><?= e(t('topup.coins', ['min' => $min, 'max' => number($max)])) ?></span>
                            <input class="input" type="number" name="coins" value="<?= $min ?>" min="<?= $min ?>" max="<?= $max ?>" step="1" required inputmode="numeric">
                        </label>
                        <p class="buy-form__total"><?= e(t('topup.to_pay')) ?> <strong data-usd>$<?= e(number_format($min * $price, 2)) ?></strong></p>
                        <button type="submit" class="btn btn--primary btn--block"><?= e(t('topup.paypal_btn')) ?></button>
                    </form>
                    <p class="field__hint"><?= e(t('topup.paypal_note')) ?></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if (!$funpayOn && !$paypalOn): ?>
            <div class="empty card"><p><?= e(t('topup.none')) ?></p></div>
        <?php endif; ?>
    </div>

    <?php $fin = \Sam\Domain\Finance::stats(); ?>
    <a class="card finance-mini" href="/finance">
        <span class="finance-mini__main">
            <span class="finance__label"><?= e(t('finance.goal')) ?></span>
            <strong><?= e(number($fin['month_total'])) ?> / <?= e(number($fin['goal'])) ?> G-Coins</strong>
            <progress class="progress" value="<?= (int) $fin['percent'] ?>" max="100"><?= (int) $fin['percent'] ?>%</progress>
        </span>
        <span class="finance-mini__side">
            <span class="finance__label"><?= e(t('finance.reserve')) ?></span>
            <strong>$<?= e(number($fin['reserve_usd'])) ?></strong>
            <small class="muted"><?= e(t('finance.reserve_months', ['n' => $fin['reserve_months']])) ?></small>
        </span>
        <span class="finance-mini__more"><?= e(t('finance.more')) ?> &rarr;</span>
    </a>

    <?= \Sam\Core\View::partial('giveaway', ['giveaway' => $giveaway, 'gw' => $gw, 'lastWinners' => $lastWinners]) ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('topup.history')) ?></h2>
        <?php if (!$history): ?>
            <div class="empty card"><p><?= e(t('topup.history_empty')) ?></p></div>
        <?php else: ?>
            <div class="card table-card">
                <table class="table">
                    <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('topup.h_source')) ?></th><th><?= e(t('topup.h_order')) ?></th><th class="num">G-Coins</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td><?= e(date('d.m.Y H:i', strtotime((string) $h['created_at']))) ?></td>
                            <td><?= e($labels[$h['action']] ?? $h['action']) ?></td>
                            <td><code><?= e($h['order_id'] ?: '—') ?></code></td>
                            <td class="num">+<?= e(number($h['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
