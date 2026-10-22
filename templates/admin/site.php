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

    <section class="card admin-box" id="mail-test">
        <h2 class="admin-box__title"><?= e(t('mailtest.title')) ?></h2>
        <p class="muted"><?= e(t('mailtest.order', ['list' => implode(' → ', \Sam\Mail\Mailer::transports())])) ?></p>
        <form class="inline-form" method="post" action="/admin/mail-test">
            <?= csrf_field() ?>
            <input class="input" type="email" name="to" required maxlength="120" value="<?= e((string) (\Sam\Auth\Auth::user()['email'] ?? '')) ?>" aria-label="E-mail">
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('mailtest.send')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('mailtest.hint')) ?></p>
    </section>
</div>
