<?php use Sam\Core\Session; ?>
<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('auth.login_title')) ?></h1>
        <p class="card__subtitle"><?= e(t('auth.login_subtitle')) ?></p>

        <form method="post" action="/login" class="form" novalidate>
            <?= csrf_field() ?>
            <label class="field">
                <span class="field__label"><?= e(t('auth.login_field')) ?></span>
                <input class="input" type="text" name="login" value="<?= e(Session::old('login')) ?>"
                       autocomplete="username" required autofocus maxlength="100">
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('auth.password')) ?></span>
                <span class="input-wrap">
                    <input class="input" type="password" name="password" autocomplete="current-password" required maxlength="72">
                    <button type="button" class="input-wrap__btn" data-toggle-password aria-label="<?= e(t('auth.show_password')) ?>">&#128065;</button>
                </span>
            </label>
            <div class="form__row">
                <label class="check">
                    <input type="checkbox" name="remember" value="1">
                    <span><?= e(t('auth.remember')) ?></span>
                </label>
                <a class="form__link" href="/forgot"><?= e(t('auth.forgot')) ?></a>
            </div>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('auth.login_button')) ?></button>
        </form>

        <?= \Sam\Core\View::partial('social_buttons') ?>
        <p class="auth__switch"><?= e(t('auth.no_account')) ?> <a href="/register"><?= e(t('auth.register_link')) ?></a></p>
    </div>
</section>
