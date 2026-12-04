<?php /** Admin → Події → Розіграш GC: rules for the next raffles (stored with the payment settings, section giveaway), the running one, history. */ ?>
<?php $v = ['giveaway' => \Sam\Repo\PaymentSettings::current()['giveaway']]; ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title">&#127922; <?= e(t('gw.title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/giveaway" class="card admin-form form">
        <?= csrf_field() ?>
        <fieldset class="send-block" id="rules">
            <legend class="field__label"><?= e(t('gw.admin_rules')) ?></legend>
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

    <section class="section" id="history">
        <h2 class="section__title"><?= e(t('gw.admin_history')) ?></h2>
        <?php if (!$history): ?><p class="muted"><?= e(t('gw.admin_history_none')) ?></p><?php else: ?>
        <div class="table-wrap"><table class="table table--compact">
            <thead><tr><th>#</th><th><?= e(t('pay.f_end')) ?></th><th class="num"><?= e(t('gw.pool')) ?></th><th class="num"><?= e(t('gw.places')) ?></th><th><?= e(t('gw.admin_winners')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr><td><?= (int) $h['id'] ?></td><td><?= ltime((string) $h['end_time'], 'd.m.Y H:i') ?></td><td class="num"><?= e(number((int) $h['prize_pool'])) ?></td><td class="num"><?= (int) $h['winners_count'] ?></td>
                    <td><?= $h['winners'] ? implode(', ', array_map(static fn ($w) => '<a href="/admin/users/' . (int) $w['user_id'] . '">' . e((string) $w['username']) . '</a> ' . e(number((int) $w['prize_amount'])), array_slice($h['winners'], 0, 10))) . ' <small class="muted">' . e(t('gw.winners_total', ['n' => count($h['winners'])])) . '</small>' : '<span class="muted">—</span>' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
</div>
