<div class="container narrow">
    <div class="card sheet-page mock-pay">
        <p class="badge badge--warn"><?= e(t('topup.mock_badge')) ?></p>
        <h1 class="card__title">PayPal</h1>
        <p class="card__subtitle"><?= e(t('topup.mock_text', ['coins' => number($pending['coins']), 'usd' => $pending['amount']])) ?></p>
        <form method="post" action="/topup/paypal/mock?token=<?= e(rawurlencode($token)) ?>" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <button type="submit" name="decision" value="approve" class="btn btn--primary btn--block"><?= e(t('topup.mock_approve')) ?></button>
            <button type="submit" name="decision" value="cancel" class="btn btn--ghost btn--block"><?= e(t('topup.mock_cancel')) ?></button>
        </form>
    </div>
</div>
