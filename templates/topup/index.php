<?php
use Sam\Core\Config;
use Sam\Core\Session;

$labels = ['funpay_claim' => 'FunPay', 'paypal_topup' => 'PayPal', 'monobank_jar' => 'Monobank', 'add' => t('topup.src_admin'), 'admin_add' => t('topup.src_admin'), \Sam\Domain\TopUp::X2_ACTION => t('topup.src_x2'), \Sam\Domain\TopUp::HAPPY_ACTION => t('topup.src_happy'), \Sam\Domain\FirstTopUp::ACTION => t('first.src'), \Sam\Domain\Referrals::SHARE_ACTION => t('topup.src_ref')];
// Page settings (Admin → Оплата → Сторінка поповнення); missing = shown, as before these settings.
$showFinance = (bool) Config::get('topup.page.show_finance', true);
$showHistory = (bool) Config::get('topup.page.show_history', true);
$intro = trim((string) Config::get('topup.page.intro', ''));
$price = (float) Config::get('topup.paypal.price_per_coin', 0.05);
$min = (int) Config::get('topup.paypal.min', 100);
$max = (int) Config::get('topup.paypal.max', 50000);
$bonusMin = (int) Config::get('topup.premium_bonus.min_coins', 100);
$bonusDays = (int) Config::get('topup.premium_bonus.days', 7);
// Text the admin wrote for each method (admin → Payments), shown under its card.
$note = static fn (string $m) => ($t = trim((string) Config::get("topup.$m.note", ''))) !== '' ? '<p class="field__hint pay-card__note">' . nl2br(e($t)) . '</p>' : '';
$acceptFirst = '<p class="alert alert--warn"><span><a href="#rules">' . e(t('topup.accept_first')) . '</a></span></p>';
?>
<div class="container store">
    <h1 class="sr-only"><?= e(t('topup.title')) ?></h1>

    <?php if ($intro !== ''): ?>
        <div class="card topup-intro"><p><?= nl2br(e($intro), false) ?></p></div>
    <?php endif; ?>

    <?php if (!empty($firstOffer)): /* the account never topped up: the first top-up gift */ ?>
        <section class="card x2-banner is-on first-offer" id="first">
            <span class="x2-banner__badge" aria-hidden="true">&#127873;</span>
            <div class="x2-banner__body">
                <h2 class="x2-banner__title"><?= e(t('first.title')) ?></h2>
                <p class="x2-banner__text"><?= e(implode(' + ', array_merge($firstOffer['percent'] > 0 ? [t('first.offer_percent', ['n' => $firstOffer['percent']])] : [],
                    array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $firstOffer['rewards'])))) ?></p>
                <p class="x2-banner__when"><?= e($firstOffer['min'] > 0 ? t('first.offer_min', ['n' => number($firstOffer['min'])]) : t('first.offer_any')) ?></p>
            </div>
        </section>
    <?php endif; ?>

    <?= \Sam\Core\View::partial('topup_ladder') /* Admin → Оплата → Накопичувальне поповнення */ ?>

    <?php if (!empty($x2) && time() < $x2['end']): $x2on = time() >= $x2['start']; $x2left = $x2on ? $x2['end'] - time() : $x2['start'] - time(); ?>
        <section class="card x2-banner<?= $x2on ? ' is-on' : '' ?>" id="x2">
            <span class="x2-banner__badge" aria-hidden="true">x2</span>
            <div class="x2-banner__body">
                <h2 class="x2-banner__title"><?= e(t($x2on ? 'topup.x2_on' : 'topup.x2_soon')) ?></h2>
                <p class="x2-banner__text"><?= e(t('topup.x2_text')) ?></p>
                <p class="x2-banner__when"><?= t_html($x2on ? 'topup.x2_until' : 'topup.x2_from', ['t' => ltime($x2on ? $x2['end'] : $x2['start'])]) ?></p>
            </div>
            <div class="x2-banner__timer"><small><?= e(t($x2on ? 'topup.x2_ends_in' : 'topup.x2_starts_in')) ?></small>
                <?= countdown($x2left) ?></div>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <ul class="rules-card__list">
            <li><?= e(t('topup.agreement')) ?></li>
            <li><?= e(t('topup.rule_account')) ?></li>
            <li><?= e(t('topup.rule_order')) ?></li>
            <li><?= e(t('topup.rule_support')) ?></li>
        </ul>
    <?php $rulesList = ob_get_clean(); ?>
    <?php if ($agreed): ?>
        <!-- Already accepted: only a chip; the rules open in a modal. -->
        <p class="rules-chip-row" id="rules"><button type="button" class="rules-chip" data-dialog-open="rules-modal" title="<?= e(t('topup.rules_accepted')) ?>">&#10004; · <?= e(t('topup.rules_title')) ?></button>
            <button type="button" class="topup-info-btn" data-dialog-open="topup-info" aria-label="<?= e(t('topup.info')) ?>" title="<?= e(t('topup.info')) ?>">i</button></p>
        <dialog class="sheet rules-dialog" id="rules-modal" aria-labelledby="rules-modal-title">
            <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
            <h2 class="pay-card__title" id="rules-modal-title"><?= e(t('topup.rules_title')) ?></h2>
            <?= $rulesList ?>
        </dialog>
    <?php else: ?>
    <section class="card rules-card" id="rules">
        <h2 class="pay-card__title"><?= e(t('topup.rules_title')) ?></h2>
        <?= $rulesList ?>
        <form method="post" action="/topup/agree" class="form--inline rules-card__form">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="agree" value="1" required> <span><?= e(t('topup.agree_label')) ?></span></label>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('topup.agree_btn')) ?></button>
            <button type="button" class="topup-info-btn" data-dialog-open="topup-info" aria-label="<?= e(t('topup.info')) ?>" title="<?= e(t('topup.info')) ?>">i</button>
        </form>
    </section>
    <?php endif; ?>
    <dialog class="sheet rules-dialog" id="topup-info" aria-labelledby="topup-info-title">
        <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <h2 class="pay-card__title" id="topup-info-title"><?= e(t('topup.info')) ?></h2>
        <p><?= e(t('topup.subtitle')) ?><?php if ($bonusMin > 0): ?> <?= e(t('topup.bonus_hint', ['n' => $bonusMin, 'd' => $bonusDays])) ?><?php endif; ?></p>
    </dialog>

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
                <?= $note('funpay') ?>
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
                <?= $note('paypal') ?>
            </section>
        <?php endif; ?>

        <?php if ($monoOn): $rate = (float) Config::get('topup.monobank.coins_per_uah', 1); $monoMin = (int) Config::get('topup.monobank.min_uah', 1); ?>
            <section class="card pay-card" id="monobank">
                <h2 class="pay-card__title">Monobank</h2>
                <p class="muted"><?= e(t('topup.mono_text', ['rate' => rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.'), 'min' => $monoMin])) ?></p>
                <?php if (!$agreed): ?>
                    <?= $acceptFirst ?>
                <?php else: ?>
                    <ol class="pay-steps">
                        <li>
                            <span><?= e(t('topup.mono_step1')) ?></span>
                            <span class="mono-code"><code data-copy-text><?= e($monoCode) ?></code>
                                <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($monoCode) ?>" title="<?= e(t('promo.copy')) ?>">&#128203;</button></span>
                        </li>
                        <li>
                            <span><?= e(t('topup.mono_step2')) ?></span>
                            <a class="btn btn--primary btn--sm" href="<?= e(\Sam\Domain\Monobank::payUrl((int) \Sam\Auth\Auth::id())) ?>" target="_blank" rel="noopener"><?= e(t('topup.mono_open')) ?> &#8599;</a>
                        </li>
                        <li><span><?= e(t('topup.mono_step3')) ?></span></li>
                    </ol>
                    <form method="post" action="/topup/monobank/check" class="form">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn--ghost btn--block"><?= e(t('topup.mono_check')) ?></button>
                    </form>
                    <p class="field__hint"><?= e(t('topup.mono_note')) ?></p>
                <?php endif; ?>
                <?= $note('monobank') ?>
            </section>
        <?php endif; ?>

        <?php if (!$funpayOn && !$paypalOn && !$monoOn): ?>
            <div class="empty card"><p><?= e(t('topup.none')) ?></p></div>
        <?php endif; ?>
    </div>

    <?php if ($showFinance): $fin = \Sam\Domain\Finance::stats(); ?>
    <a class="card finance-mini" href="/finance">
        <span class="finance-mini__main">
            <span class="finance__label"><?= e(t('finance.goal')) ?></span>
            <strong><?= e(number($fin['month_total'])) ?> / <?= e(number($fin['goal'])) ?> GC</strong>
            <progress class="progress" value="<?= (int) $fin['percent'] ?>" max="100"><?= (int) $fin['percent'] ?>%</progress>
        </span>
        <span class="finance-mini__side">
            <span class="finance__label"><?= e(t('finance.reserve')) ?></span>
            <strong>$<?= e(number($fin['reserve_usd'])) ?></strong>
            <small class="muted"><?= e(t('finance.reserve_months', ['n' => $fin['reserve_months']])) ?></small>
        </span>
        <span class="finance-mini__more"><?= e(t('finance.more')) ?> &rarr;</span>
    </a>
    <?php endif; ?>

    <?php if (\Sam\Domain\Giveaway::enabled()): ?>
        <p class="gw-note card">&#127922; <?= e(t('gw.topup_note')) ?> <a href="/cabinet#giveaway"><?= e(t('nav.cabinet')) ?> &rarr;</a></p>
    <?php endif; ?>

    <?php if ($showHistory): ?>
    <section class="section">
        <h2 class="section__title"><?= e(t('topup.history')) ?></h2>
        <?php if (!$history): ?>
            <div class="empty card"><p><?= e(t('topup.history_empty')) ?></p></div>
        <?php else: ?>
            <div class="card table-card">
                <table class="table">
                    <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('topup.h_source')) ?></th><th><?= e(t('topup.h_order')) ?></th><th class="num">GC</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td><?= ltime(strtotime((string) $h['created_at']), 'd.m.Y H:i') ?></td>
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
    <?php endif; ?>
</div>
