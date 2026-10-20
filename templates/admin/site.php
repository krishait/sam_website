<?php
$field = static fn (string $key, string $placeholder = '') =>
    '<label class="field"><span class="field__label">' . e(t('admin.site_' . $key)) . '</span><input class="input" name="' . e($key) . '" value="' . e($s[$key] ?? '') . '" maxlength="300" placeholder="' . e($placeholder) . '"></label>';
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('admin.site')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/site" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('admin.site_hint')) ?></p>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('home.trailer')) ?></legend>
            <?= $field('trailer', 'https://youtu.be/…') ?>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label">Android</legend>
            <div class="form-grid">
                <?= $field('android_version', '2.9.9') ?>
                <?= $field('android_apk', 'https://snmo.fun/download/apk/….apk') ?>
                <?= $field('android_play', 'https://play.google.com/store/apps/details?id=…') ?>
            </div>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label">Windows</legend>
            <div class="form-grid">
                <?= $field('windows_version') ?>
                <?= $field('windows_url', 'https://…') ?>
            </div>
            <p class="field__hint"><?= e(t('admin.site_windows_hint')) ?></p>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
