<?php
/** Admin → Обслуговування: what a fresh start would clear (preview only: it runs from the server's command line), deleted accounts. */
$labels = ['clear' => 'maint.a_clear', 'zero_bc' => 'maint.a_zero_bc', 'zero_all' => 'maint.a_zero_all', 'delete_bc' => 'maint.a_delete_bc',
    'delete_all' => 'maint.a_delete_all', 'anonymize' => 'maint.a_anonymize', 'players' => 'maint.a_players', 'keep' => 'maint.a_keep', 'unknown' => 'maint.a_unknown'];
$groups = [];
foreach ($plan as $r) {
    $groups[$r['action']][] = $r;
}
$changed = array_sum(array_map(static fn ($r) => in_array($r['action'], ['keep', 'unknown'], true) ? 0 : $r['rows'], $plan));
?>
<div class="container admin">
    <h1 class="page-title"><?= e(t('maint.title')) ?></h1>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <h2 class="page-title page-title--sub"><?= e(t('maint.wipe_title')) ?></h2>
    <div class="alert alert--warn"><span><?= e(t('maint.wipe_warn')) ?></span></div>
    <form method="get" action="/admin/maintenance" class="card admin-form form--inline">
        <label class="field"><span class="field__label"><?= e(t('maint.preset')) ?></span>
            <select class="input input--select" name="preset" onchange="this.form.submit()">
                <?php foreach (\Sam\Admin\SiteWipe::PRESETS as $p): ?>
                    <option value="<?= e($p) ?>" <?= $p === $preset ? 'selected' : '' ?>><?= e(t('maint.p_' . $p)) ?></option>
                <?php endforeach; ?>
            </select></label>
        <noscript><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('maint.show')) ?></button></noscript>
    </form>
    <p class="field__hint"><?= e(t('maint.p_' . $preset . '_hint')) ?> <?= e(t('maint.payments_kept')) ?></p>
    <p><?= e(t('maint.total', ['n' => number($changed)])) ?></p>

    <div class="card table-card">
        <table class="table table--compact maint-plan">
            <thead><tr><th><?= e(t('maint.action')) ?></th><th><?= e(t('maint.tables')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($labels as $a => $key): if (empty($groups[$a])) { continue; } ?>
                <tr class="maint-plan__<?= e($a) ?>"><th><?= e(t($key)) ?></th>
                    <td><?php foreach ($groups[$a] as $r): ?><span class="chip"><?= e($r['table']) ?><?php if (!in_array($a, ['keep', 'unknown'], true)): ?> · <?= number($r['rows']) ?><?php else: ?> <small class="muted">(<?= number($r['total']) ?>)</small><?php endif; ?></span> <?php endforeach; ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <section class="card admin-form">
        <h3><?= e(t('maint.how_title')) ?></h3>
        <p><?= $allowed ? '<span class="badge badge--warn">' . e(t('maint.allowed_on')) . '</span>' : '<span class="badge">' . e(t('maint.allowed_off')) . '</span>' ?></p>
        <ol class="maint-steps">
            <li><?= e(t('maint.step_stop')) ?></li>
            <li><?= e(t('maint.step_flag')) ?><pre class="maint-code">'maintenance' => ['allow_wipe' => true],</pre></li>
            <li><?= e(t('maint.step_preview')) ?><pre class="maint-code">php bin/site_wipe.php --preset=<?= e($preset) ?></pre></li>
            <li><?= e(t('maint.step_run', ['phrase' => $phrase])) ?><pre class="maint-code">php bin/site_wipe.php --preset=<?= e($preset) ?> --execute</pre></li>
            <li><?= e(t('maint.step_off')) ?></li>
        </ol>
        <p class="field__hint"><?= e(t('maint.how_hint')) ?></p>
    </section>

    <h2 class="page-title page-title--sub"><?= e(t('udel.list_title')) ?></h2>
    <?php if (!$deleteReady): ?>
        <div class="alert alert--warn"><span><?= e(t('udel.err_not_ready')) ?></span></div>
    <?php elseif (!$deleted): ?>
        <p class="muted"><?= e(t('udel.none')) ?></p>
    <?php else: ?>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('udel.when')) ?></th><th><?= e(t('udel.account')) ?></th><th><?= e(t('udel.reason')) ?></th><th><?= e(t('udel.by')) ?></th><th><?= e(t('udel.snapshot')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($deleted as $d): ?>
                <tr><td><?= ltime((string) $d['created_at']) ?></td>
                    <td><a href="/admin/users/<?= (int) $d['user_id'] ?>">#<?= (int) $d['user_id'] ?></a> <?= e((string) $d['username']) ?></td>
                    <td><?= e((string) $d['reason']) ?></td><td><?= e((string) $d['admin_name']) ?></td><td><?= number((int) $d['bytes']) ?> B</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
