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

        <fieldset class="send-block" id="premium">
            <legend class="field__label"><?= e(t('pay.premium_bonus')) ?></legend>
            <div class="form-grid">
                <?= $input('premium_bonus', 'min_coins', 'number', 'min="0"') ?>
                <?= $input('premium_bonus', 'days', 'number', 'min="0"') ?>
            </div>
        </fieldset>
        <fieldset class="send-block" id="topup-page">
            <legend class="field__label"><?= e(t('pay.page')) ?></legend>
            <label class="check"><input type="checkbox" name="page[show_finance]" value="1" <?= $v['page']['show_finance'] ? 'checked' : '' ?>> <span><?= e(t('pay.f_show_finance')) ?></span></label>
            <label class="check"><input type="checkbox" name="page[show_history]" value="1" <?= $v['page']['show_history'] ? 'checked' : '' ?>> <span><?= e(t('pay.f_show_history')) ?></span></label>
            <label class="field"><span class="field__label"><?= e(t('pay.f_intro')) ?></span><textarea class="input input--area" name="page[intro]" rows="3" maxlength="1000"><?= e((string) $v['page']['intro']) ?></textarea></label>
        </fieldset>

        <fieldset class="send-block" id="x2">
            <legend class="field__label"><?= e(t('pay.x2')) ?></legend>
            <label class="check"><input type="checkbox" name="x2[enabled]" value="1" <?= $v['x2']['enabled'] ? 'checked' : '' ?>> <span><?= e(t('pay.f_x2_enabled')) ?></span></label>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('pay.f_start')) ?> (<?= e(t('time.server')) ?>)</span><input class="input" type="datetime-local" name="x2[start]" value="<?= e((string) $v['x2']['start']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('pay.f_end')) ?> (<?= e(t('time.server')) ?>)</span><input class="input" type="datetime-local" name="x2[end]" value="<?= e((string) $v['x2']['end']) ?>"></label>
            </div>
            <p class="field__hint"><?= e(t('pay.x2_hint')) ?> <?= \Sam\Domain\TopUp::x2Active() ? '&#10004; ' . e(t('pay.x2_running')) : '' ?></p>
        </fieldset>

        <fieldset class="send-block" id="giveaway">
            <legend class="field__label"><?= e(t('gw.title')) ?></legend>
            <label class="check"><input type="checkbox" name="giveaway[enabled]" value="1" <?= $v['giveaway']['enabled'] ? 'checked' : '' ?>> <span><?= e(t('pay.f_gw_enabled')) ?></span></label>
            <div class="form-grid">
                <?php foreach (['days' => 'min="1" max="60"', 'pool_percent' => 'min="0" max="1000"', 'min_pool' => 'min="0"', 'coins_per_winner' => 'min="1"', 'min_winners' => 'min="1" max="500"', 'max_winners' => 'min="1" max="500"'] as $gf => $gx): ?>
                    <label class="field"><span class="field__label"><?= e(t($gf === 'days' ? 'pay.f_gw_days' : 'pay.f_' . $gf)) ?></span>
                        <input class="input" type="number" name="giveaway[<?= $gf ?>]" value="<?= e((string) $v['giveaway'][$gf]) ?>" <?= $gx ?>></label>
                <?php endforeach; ?>
            </div>
            <p class="field__hint"><?= e(t('pay.gw_hint')) ?></p>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php if (($gwNow = \Sam\Domain\Giveaway::active()) !== null): ?>
        <form method="post" action="/admin/payments/giveaway" class="card admin-form form" id="giveaway-now">
            <?= csrf_field() ?>
            <h2 class="admin-box__title"><?= e(t('pay.gw_now', ['n' => (int) $gwNow['id']])) ?></h2>
            <p class="muted"><?= t_html('pay.gw_now_hint', ['t' => ltime((string) $gwNow['start_time'])]) ?></p>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('pay.f_end')) ?> (<?= e(t('time.server')) ?>)</span>
                    <input class="input" type="datetime-local" name="end" required value="<?= e(date('Y-m-d\TH:i', strtotime((string) $gwNow['end_time']))) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('gw.pool')) ?></span><input class="input" type="number" name="pool" min="1" required value="<?= (int) $gwNow['prize_pool'] ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('gw.places')) ?></span><input class="input" type="number" name="places" min="1" max="500" required value="<?= (int) $gwNow['winners_count'] ?>"></label>
            </div>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    <?php endif; ?>
    <?php $ft = \Sam\Domain\FirstTopUp::settings(); $ftOpts = reward_options(); ?>
    <form method="post" action="/admin/payments/first" class="card admin-form form" id="first">
        <?= csrf_field() ?>
        <h2 class="admin-box__title">&#127873; <?= e(t('first.title')) ?></h2>
        <p class="muted"><?= e(t('first.admin_hint', ['n' => \Sam\Domain\FirstTopUp::given()])) ?></p>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $ft['on'] ? 'checked' : '' ?>> <span><?= e(t('first.on')) ?></span></label>
        <div class="form-grid">
            <label class="field"><span class="field__label"><?= e(t('first.percent', ['max' => \Sam\Domain\FirstTopUp::MAX_PERCENT])) ?></span><input class="input" type="number" name="percent" min="0" max="<?= \Sam\Domain\FirstTopUp::MAX_PERCENT ?>" value="<?= (int) $ft['percent'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('first.min')) ?></span><input class="input" type="number" name="min" min="0" value="<?= (int) $ft['min'] ?>"></label>
        </div>
        <?php for ($k = 0; $k < \Sam\Domain\FirstTopUp::MAX_REWARDS; $k++): $fr = $ft['rewards'][$k] ?? null; $ftype = $fr['type'] ?? 'none'; ?>
            <span class="field__label"><?= e(t('first.gift_n', ['n' => $k + 1])) ?></span>
            <div class="bp-edit__reward">
                <select class="input input--select" name="rewards[<?= $k ?>][type]" aria-label="<?= e(t('first.gift_n', ['n' => $k + 1])) ?>"><?php foreach ($ftOpts as $key => $label): ?><option value="<?= $key ?>" <?= $ftype === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                <input class="input" type="number" min="1" name="rewards[<?= $k ?>][amount]" value="<?= e((string) ($fr['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                <input class="input" type="text" name="rewards[<?= $k ?>][item]" value="<?= e((string) ($fr['item'] ?? '')) ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" autocomplete="off">
            </div>
        <?php endfor; ?>
        <p class="field__hint"><?= e(t('first.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
    <?php $ld = \Sam\Domain\TopUpLadder::settings(); ?>
    <form method="post" action="/admin/payments/ladder" class="card admin-form form" id="ladder">
        <?= csrf_field() ?>
        <h2 class="admin-box__title">&#128200; <?= e(t('ladder.title')) ?></h2>
        <p class="muted"><?= e(t('ladder.admin_hint')) ?></p>
        <?php if (!\Sam\Domain\TopUpLadder::ready()): ?><div class="alert alert--warn"><span><?= e(t('rrew.not_ready')) ?></span></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $ld['on'] ? 'checked' : '' ?>> <span><?= e(t('ladder.on')) ?></span></label>
        <?php for ($i = 0; $i < \Sam\Domain\TopUpLadder::MAX_STEPS; $i++): $st = $ld['steps'][$i] ?? null; ?>
            <div class="rrew-edit__row">
                <label class="field rrew-edit__to"><span class="field__label"><?= e(t('ladder.amount')) ?></span><input class="input" type="number" min="1" name="steps[<?= $i ?>][amount]" value="<?= e((string) ($st['amount'] ?? '')) ?>"></label>
                <?php for ($k = 0; $k < \Sam\Domain\TopUpLadder::MAX_REWARDS; $k++): $lr = $st['rewards'][$k] ?? null; $ltype = $lr['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="steps[<?= $i ?>][rewards][<?= $k ?>][type]" aria-label="<?= e(t('rrew.reward')) ?>"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $ltype === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="steps[<?= $i ?>][rewards][<?= $k ?>][amount]" value="<?= e((string) ($lr['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="steps[<?= $i ?>][rewards][<?= $k ?>][item]" value="<?= e((string) ($lr['item'] ?? '')) ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        <?php endfor; ?>
        <p class="field__hint"><?= e(t('ladder.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
</div>
