<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('reset.new_title')) ?></h1>
        <p class="card__subtitle"><?= e(t('reset.new_subtitle')) ?></p>
        <form method="post" action="/reset" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <label class="field">
                <span class="field__label"><?= e(t('settings.new_password')) ?></span>
                <span class="input-wrap">
                    <input class="input" type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72" data-password autofocus>
                    <button type="button" class="input-wrap__btn" data-toggle-password aria-label="<?= e(t('auth.show_password')) ?>">&#128065;</button>
                </span>
                <span class="strength" data-strength aria-hidden="true"><span></span></span>
            </label>
            <label class="field">
                <span class="field__label"><?= e(t('auth.password_confirm')) ?></span>
                <input class="input" type="password" name="password_confirm" autocomplete="new-password" required minlength="8" maxlength="72">
            </label>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('reset.save')) ?></button>
        </form>
    </div>
</section>
