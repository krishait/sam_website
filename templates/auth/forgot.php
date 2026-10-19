<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('reset.title')) ?></h1>
        <p class="card__subtitle"><?= e(t('reset.subtitle')) ?></p>
        <form method="post" action="/forgot" class="form">
            <?= csrf_field() ?>
            <label class="field">
                <span class="field__label"><?= e(t('auth.email')) ?></span>
                <input class="input" type="email" name="email" autocomplete="email" required maxlength="50" autofocus>
            </label>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('reset.send')) ?></button>
        </form>
        <p class="auth__switch"><a href="/login"><?= e(t('reset.back')) ?></a></p>
    </div>
</section>
