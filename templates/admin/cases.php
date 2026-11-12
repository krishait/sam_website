<?php
use Sam\Repo\CaseSettings;

$s = CaseSettings::all();
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('casecfg.title')) ?></h1>
            <p class="page-sub"><?= e(t('casecfg.hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/cases" class="card admin-form form">
        <?= csrf_field() ?>
        <div class="table-wrap">
            <table class="table table--compact casecfg">
                <thead><tr><th><?= e(t('casecfg.case')) ?></th><th><?= e(t('casecfg.normal')) ?></th><th><?= e(t('casecfg.with_premium')) ?></th></tr></thead>
                <tbody>
                <?php foreach (CaseSettings::TYPES as $type): ?>
                    <tr>
                        <td><strong><?= e(t('cases.' . $type)) ?></strong></td>
                        <?php foreach ([0, 1] as $p): [$min, $max] = $s['rewards'][$type][$p]; ?>
                            <td><span class="casecfg__range">
                                <input class="input" type="number" min="0" max="1000000" name="rewards[<?= $type ?>][<?= $p ?>][0]" value="<?= $min ?>" aria-label="min">
                                <span aria-hidden="true">–</span>
                                <input class="input" type="number" min="0" max="1000000" name="rewards[<?= $type ?>][<?= $p ?>][1]" value="<?= $max ?>" aria-label="max">
                            </span></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <label class="check"><input type="checkbox" name="best_of_two" value="1" <?= $s['best_of_two'] ? 'checked' : '' ?>> <span><?= e(t('casecfg.best_of_two')) ?></span></label>
        <p class="field__hint"><?= e(t('casecfg.rules')) ?></p>
        <p class="field__hint"><a href="/admin/payments#premium"><?= e(t('casecfg.premium_link')) ?> &rarr;</a> · <a href="/admin/vip"><?= e(t('vip.admin_title')) ?> &rarr;</a></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
