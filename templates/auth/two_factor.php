<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('auth.2fa_title')) ?></h1>
        <p class="card__subtitle"><?= e($method === 'totp' ? t('auth.2fa_totp_hint') : t('auth.2fa_email_hint')) ?></p>

        <form method="post" action="/login/2fa" class="form">
            <?= csrf_field() ?>
            <label class="field">
                <span class="field__label"><?= e(t('auth.2fa_code')) ?></span>
                <input class="input input--code" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}"
                       maxlength="6" autocomplete="one-time-code" required autofocus>
            </label>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('auth.2fa_button')) ?></button>
        </form>
        <p class="auth__switch"><a href="/login"><?= e(t('auth.2fa_back')) ?></a></p>
    </div>
</section>
