<?php use Sam\Core\Session; ?>
<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('auth.register_title')) ?></h1>
        <p class="card__subtitle"><?= e(t('auth.register_subtitle')) ?></p>

        <form method="post" action="/register" class="form" data-register-form>
            <?= csrf_field() ?>
            <div class="hp" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <label class="field">
                <span class="field__label"><?= e(t('auth.username')) ?></span>
                <input class="input" type="text" name="username" value="<?= e(Session::old('username')) ?>"
                       autocomplete="username" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_\-]{3,20}">
                <span class="field__hint"><?= e(t('auth.username_hint')) ?></span>
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('auth.email')) ?></span>
                <input class="input" type="email" name="email" value="<?= e(Session::old('email')) ?>"
                       autocomplete="email" required maxlength="50">
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('auth.password')) ?></span>
                <span class="input-wrap">
                    <input class="input" type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72" data-password>
                    <button type="button" class="input-wrap__btn" data-toggle-password aria-label="<?= e(t('auth.show_password')) ?>">&#128065;</button>
                </span>
                <span class="strength" data-strength aria-hidden="true"><span></span></span>
                <span class="field__hint"><?= e(t('auth.password_hint')) ?></span>
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('auth.password_confirm')) ?></span>
                <input class="input" type="password" name="password_confirm" autocomplete="new-password" required minlength="8" maxlength="72">
            </label>
            <label class="check">
                <input type="checkbox" name="rules" value="1" required>
                <span><?= strtr(e(t('auth.rules_accept_links')), [
                    ':rules' => '<a href="/info/rules" data-info target="_blank">' . e(t('auth.rules_link')) . '</a>',
                    ':privacy' => '<a href="/info/privacy" data-info target="_blank">' . e(t('auth.privacy_link')) . '</a>',
                ]) ?></span>
            </label>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('auth.register_button')) ?></button>
        </form>

        <?= \Sam\Core\View::partial('social_buttons') ?>
        <p class="auth__switch"><?= e(t('auth.have_account')) ?> <a href="/login"><?= e(t('auth.login_link')) ?></a></p>
    </div>
</section>
