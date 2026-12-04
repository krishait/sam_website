<?php /** Admin → Сервери (Domain\Servers). */ ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('srv.admin_title')) ?></h1></header>
    <p class="muted"><?= e(t('srv.admin_hint')) ?></p>
    <?php if (!$ready): ?><div class="alert alert--warn"><span><?= e(t('srv.not_ready')) ?></span></div><?php endif; ?>
    <div class="admin-grid">
        <?php foreach ($servers as $id => $s): ?>
            <section class="card admin-box" id="srv-<?= (int) $id ?>">
                <h2 class="admin-box__title">#<?= (int) $id ?> · <?= e($s['name']) ?>
                    <?php if ($s['is_new']): ?><span class="badge badge--warn"><?= e(t('srv.is_new', ['d' => ltime_text((int) $s['new_until'], 'd.m.Y')])) ?></span>
                    <?php else: ?><span class="badge"><?= e(t('srv.common')) ?></span><?php endif; ?></h2>
                <p class="muted"><?= e($s['is_new'] ? t('srv.wallet_own', ['col' => $s['wallet']]) : t('srv.wallet_common')) ?></p>
                <?php if ($s['can_own'] && isset($totals[$id])): ?>
                    <p class="field__hint"><?= e(t('srv.totals', ['n' => (int) $totals[$id]['n'], 'sum' => number((int) $totals[$id]['sum']), 'col' => 'coins' . $id])) ?></p>
                <?php endif; ?>
                <?php if (!$s['can_own']): ?><p class="field__hint"><?= e(t('srv.cannot_own')) ?></p><?php endif; ?>
                <?php if ($ready): ?>
                    <form method="post" action="/admin/servers" class="form">
                        <?= csrf_field() ?><input type="hidden" name="server" value="<?= (int) $id ?>">
                        <label class="field"><span class="field__label"><?= e(t('srv.launch_at')) ?></span>
                            <input class="input" type="datetime-local" name="launch_at" value="<?= e($s['launch_at'] !== null ? date('Y-m-d\TH:i', strtotime($s['launch_at'])) : '') ?>" <?= $s['can_own'] ? '' : 'disabled' ?>></label>
                        <label class="field"><span class="field__label"><?= e(t('srv.new_days')) ?></span><input class="input" type="number" name="new_days" min="0" max="365" value="<?= (int) $s['new_days'] ?>"></label>
                        <label class="field"><span class="field__label"><?= e(t('srv.merge_rate')) ?></span><input class="input" type="number" name="merge_rate" min="0" max="100" step="0.001" value="<?= e((string) $s['merge_rate']) ?>"></label>
                        <label class="field"><span class="field__label"><?= e(t('srv.gc_limit')) ?></span><input class="input" type="number" name="gc_daily_limit" min="0" value="<?= (int) $s['gc_daily_limit'] ?>"></label>
                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
                    </form>
                    <?php if ($s['can_own'] && (int) ($totals[$id]['sum'] ?? 0) > 0): ?>
                        <form method="post" action="/admin/servers" data-confirm="<?= e(t('srv.merge_confirm', ['server' => $s['name'], 'rate' => (string) $s['merge_rate']])) ?>">
                            <?= csrf_field() ?><input type="hidden" name="server" value="<?= (int) $id ?>"><input type="hidden" name="do" value="merge">
                            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('srv.merge_now')) ?></button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
