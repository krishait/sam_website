<?php use Sam\Auth\Auth; $isAdmin = (int) Auth::user()['usertype'] === 2; ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('admin.title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <?php if (!empty($unwritable)): ?>
        <div class="alert alert--error alert--wide" role="alert">
            <span><?= e(t('admin.unwritable', ['dirs' => implode(', ', $unwritable)])) ?>
                <code>chown -R www:www <?= e(BASE_PATH) ?>/storage <?= e(BASE_PATH) ?>/public/uploads</code></span>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <?php foreach ($stats as $k => $v): ?>
            <div class="stat card <?= $k === 'stuck' && $v > 0 ? 'stat--warn' : '' ?>">
                <small><?= e(t('admin.stat_' . $k)) ?></small>
                <strong><?= e(number($v)) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <form class="search search--wide" method="get" action="/admin/users" role="search">
        <input class="input" type="search" name="q" placeholder="<?= e(t('admin.search_hint')) ?>" aria-label="<?= e(t('admin.search_hint')) ?>">
        <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
    </form>

    <?php if (\Sam\Admin\ModPerms::allowed('mass_cases')): /* admins, and moderators with the section on (Права модераторів) */ ?>
        <section class="section" id="mass-cases">
            <h2 class="section__title"><?= e(t('admin.mass_title')) ?></h2>
            <form method="post" action="/admin/mass-cases" class="card admin-form form--inline">
                <?= csrf_field() ?>
                <select class="input input--select" name="case_type">
                    <?php foreach (['daily', 'weekly', 'premium'] as $c): ?><option value="<?= $c ?>"><?= e(t('cases.' . $c)) ?></option><?php endforeach; ?>
                </select>
                <input class="input" type="number" name="count" value="1" min="1" max="50" aria-label="<?= e(t('admin.count')) ?>">
                <input class="input" type="text" name="confirm" placeholder="<?= e(t('admin.type_yes')) ?>" autocomplete="off" required>
                <button class="btn btn--primary" type="submit"><?= e(t('admin.mass_btn')) ?></button>
                <p class="field__hint admin-form__hint"><?= e(t('admin.mass_hint')) ?></p>
            </form>
        </section>
    <?php endif; ?>

    <?php if (\Sam\Admin\ModPerms::allowed('mass_credit')): ?>
        <section class="section" id="mass-credit">
            <h2 class="section__title"><?= e(t('admin.mc_title')) ?></h2>
            <?php if (!$mcReady): ?>
                <div class="alert alert--warn"><span><?= e(t('admin.mc_no_table')) ?></span></div>
            <?php else: ?>
                <form method="post" action="/admin/mass-credit" class="card admin-form form">
                    <?= csrf_field() ?>
                    <div class="form--inline">
                        <label class="field"><span class="field__label"><?= e(t('admin.mc_currency')) ?></span>
                            <select class="input input--select" name="currency">
                                <?php foreach (['goldcoins', ...\Sam\Domain\Servers::activeColumns()] as $c): ?><option value="<?= e($c) ?>"><?= e(currency_label($c)) ?></option><?php endforeach; ?>
                            </select></label>
                        <label class="field"><span class="field__label"><?= e(t('admin.mc_amount')) ?></span>
                            <input class="input" type="number" name="amount" min="1" max="<?= \Sam\Admin\MassCredit::MAX_AMOUNT ?>" required></label>
                        <label class="field"><span class="field__label"><?= e(t('promo.server')) ?></span>
                            <select class="input input--select" name="server">
                                <option value="0"><?= e(t('admin.mc_any_server')) ?></option>
                                <?php foreach ($servers as $n => $name): ?><option value="<?= (int) $n ?>"><?= e($name) ?></option><?php endforeach; ?>
                            </select></label>
                        <label class="field"><span class="field__label"><?= e(t('admin.mc_since')) ?></span>
                            <input class="input" type="date" name="since"></label>
                    </div>
                    <label class="field"><span class="field__label"><?= e(t('admin.mc_reason')) ?></span>
                        <input class="input" type="text" name="reason" maxlength="200" required></label>
                    <label class="field"><span class="field__label"><?= e(t('admin.mc_list')) ?></span>
                        <textarea class="input" name="list" rows="3" placeholder="<?= e(t('admin.mc_list_hint')) ?>"></textarea></label>
                    <p class="field__hint"><?= e(t('admin.mc_hint', ['n' => \Sam\Admin\MassCredit::BATCH])) ?></p>
                    <button class="btn btn--ghost" type="submit"><?= e(t('admin.mc_preview')) ?></button>
                </form>
                <?php if ($mcJobs): ?>
                    <div class="card table-card">
                        <table class="table table--compact">
                            <thead><tr><th>#</th><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('admin.mc_amount')) ?></th><th><?= e(t('admin.mc_reason')) ?></th><th><?= e(t('admin.mc_who')) ?></th><th class="num"><?= e(t('admin.mc_progress')) ?></th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($mcJobs as $j): $f = $j['filters']; $open = in_array($j['status'], ['draft', 'running'], true); ?>
                                <tr class="<?= $open ? '' : 'muted' ?>">
                                    <td><?= (int) $j['id'] ?></td>
                                    <td class="nowrap"><?= e((string) $j['created_at']) ?><br><small><?= e((string) $j['admin']) ?></small></td>
                                    <td class="nowrap"><?= e(number((int) $j['amount'])) ?> <?= e(t('currency.' . $j['currency'])) ?><br><small>Σ <?= e(number((int) $j['amount'] * (int) $j['total'])) ?></small></td>
                                    <td><?= e((string) $j['reason']) ?></td>
                                    <td><small><?= e(isset($f['list']) ? t('admin.mc_who_list', ['n' => $f['list']])
                                        : t('admin.mc_who_all') . (isset($f['server']) ? ' · ' . ($servers[$f['server']] ?? '#' . $f['server']) : '') . (isset($f['since']) ? ' · ≥ ' . $f['since'] : '')) ?></small></td>
                                    <td class="num nowrap"><?= (int) $j['counts']['done'] ?> / <?= (int) $j['total'] ?><?php if ($j['counts']['failed']): ?><br><small class="text-danger"><?= e(t('admin.mc_failed', ['n' => $j['counts']['failed']])) ?></small><?php endif; ?><br><small><?= e(t('admin.mc_st_' . $j['status'])) ?></small></td>
                                    <td>
                                        <?php if ($open): ?>
                                            <form method="post" action="/admin/mass-credit/run" class="form--inline" data-confirm="<?= e(t('admin.mc_sure', ['n' => number((int) $j['counts']['pending']), 'amount' => number((int) $j['amount']), 'currency' => t('currency.' . $j['currency'])])) ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="job" value="<?= (int) $j['id'] ?>">
                                                <label class="check"><input type="checkbox" name="confirm" value="1" required> <span><?= e(t('admin.mc_confirm')) ?></span></label>
                                                <button class="btn btn--primary btn--sm" type="submit"><?= e(t('admin.mc_run', ['n' => number(min((int) $j['counts']['pending'], \Sam\Admin\MassCredit::BATCH))])) ?></button>
                                            </form>
                                            <form method="post" action="/admin/mass-credit/run" data-confirm="<?= e(t('admin.sure')) ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="job" value="<?= (int) $j['id'] ?>">
                                                <input type="hidden" name="cancel" value="1">
                                                <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('admin.mc_cancel')) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!empty($watch)): ?><div id="watch"><?= \Sam\Core\View::partial('admin_activity', ['report' => $watch]) ?></div><?php endif; ?>

    <section class="section">
        <h2 class="section__title"><?= e(t('admin.recent_actions')) ?></h2>
        <?= \Sam\Core\View::partial('admin_audit', ['rows' => $audit]) ?>
    </section>
</div>
