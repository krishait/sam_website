<?php
use Sam\Core\Lang;
use Sam\Repo\ShopCategories;

$counts = array_map('intval', array_column(\Sam\Core\Db::get()->all('SELECT category, COUNT(*) n FROM shop_items GROUP BY category'), 'n', 'category'));
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('shopcat.title')) ?></h1>
            <p class="page-sub"><?= e(t('shopcat.hint')) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/shop">&larr; <?= e(t('admin.shop')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <section class="card admin-box">
        <form method="post" action="/admin/shop/categories" id="shopcat-form"><?= csrf_field() ?><input type="hidden" name="do" value="save"></form>
        <div class="table-wrap">
            <table class="table table--compact gcat">
                <thead><tr><th><?= e(t('gcat.pos')) ?></th><th><?= e(t('shopcat.key')) ?></th><th>UA</th><th>EN</th><th>RU</th><th><?= e(t('shopcat.vip_min')) ?></th><th><?= e(t('cabinet.premium')) ?></th><th><?= e(t('shopcat.items')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach (ShopCategories::keys() as $i => $k): $rule = ShopCategories::rule($k); ?>
                    <tr>
                        <td><input class="input input--xs" type="number" name="pos[<?= e($k) ?>]" value="<?= $i + 1 ?>" min="1" max="99" form="shopcat-form" aria-label="<?= e(t('gcat.pos')) ?>"></td>
                        <td><code><?= e($k) ?></code><?php if (!ShopCategories::isCustom($k)): ?><br><small class="muted"><?= e(t('category.' . $k)) ?></small><?php endif; ?></td>
                        <?php foreach (['uk', 'en', 'ru'] as $l): ?>
                            <td><input class="input" name="labels[<?= e($k) ?>][<?= $l ?>]" value="<?= e(ShopCategories::ownLabel($k, $l)) ?>" maxlength="40" form="shopcat-form"
                                       placeholder="<?= e(Lang::locale() === $l && !ShopCategories::isCustom($k) ? t('category.' . $k) : '') ?>" aria-label="<?= e($k . ' ' . strtoupper($l)) ?>"></td>
                        <?php endforeach; ?>
                        <td><input class="input input--xs" type="number" name="vip[<?= e($k) ?>]" value="<?= $rule['vip_min'] ?>" min="0" max="100" form="shopcat-form" aria-label="<?= e(t('shopcat.vip_min')) ?>"></td>
                        <td><input type="checkbox" name="premium[<?= e($k) ?>]" value="1" <?= $rule['premium'] ? 'checked' : '' ?> form="shopcat-form" aria-label="<?= e(t('cabinet.premium')) ?>"></td>
                        <td class="num"><?= (int) ($counts[$k] ?? 0) ?></td>
                        <td><?php if (ShopCategories::isCustom($k) && (int) ($counts[$k] ?? 0) === 0): ?>
                            <form method="post" action="/admin/shop/categories" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>"><?= csrf_field() ?>
                                <input type="hidden" name="do" value="remove"><input type="hidden" name="key" value="<?= e($k) ?>">
                                <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('admin.delete')) ?></button></form>
                        <?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="field__hint"><?= e(t('shopcat.rules')) ?></p>
        <div><button type="submit" class="btn btn--primary btn--sm" form="shopcat-form"><?= e(t('settings.save')) ?></button></div>
    </section>

    <section class="card admin-box">
        <h2 class="admin-box__title"><?= e(t('shopcat.add')) ?></h2>
        <?php if (!ShopCategories::customAllowed()): ?>
            <div class="alert alert--warn"><span><?= e(t('shopcat.need_sql')) ?></span></div>
        <?php else: ?>
            <form method="post" action="/admin/shop/categories" class="form">
                <?= csrf_field() ?><input type="hidden" name="do" value="add">
                <div class="form-grid">
                    <label class="field"><span class="field__label"><?= e(t('shopcat.key')) ?></span><input class="input" name="key" required pattern="[a-z][a-z0-9_]{1,29}" placeholder="mounts"><span class="field__hint"><?= e(t('shopcat.key_hint')) ?></span></label>
                    <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $ln): ?>
                        <label class="field"><span class="field__label"><?= e(t('shopcat.name')) ?> <?= $ln ?></span><input class="input" name="labels[<?= $l ?>]" maxlength="40" <?= $l === 'uk' ? 'required' : '' ?>></label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn--primary btn--sm">+ <?= e(t('shopcat.add')) ?></button>
            </form>
        <?php endif; ?>
    </section>
</div>
