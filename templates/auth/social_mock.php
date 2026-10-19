<section class="auth">
    <div class="card auth__card">
        <p class="badge badge--warn"><?= e(t('topup.mock_badge')) ?></p>
        <h1 class="card__title"><?= e(ucfirst($provider)) ?></h1>
        <p class="card__subtitle"><?= e(t('social.mock_hint')) ?></p>
        <form method="post" action="/auth/mock/<?= e($provider) ?>?state=<?= e(rawurlencode($state)) ?>" class="form">
            <?= csrf_field() ?>
            <label class="field"><span class="field__label">ID</span><input class="input" name="id" value="1000001" inputmode="numeric"></label>
            <label class="field"><span class="field__label"><?= e(t('settings.display_name')) ?></span><input class="input" name="name" value="Test Player"></label>
            <?php if ($provider === 'google'): ?>
                <label class="field"><span class="field__label">Email</span><input class="input" name="email" value="player@gmail.test"></label>
            <?php else: ?>
                <label class="field"><span class="field__label">@username</span><input class="input" name="username" value="tg_player"></label>
                <label class="field"><span class="field__label"><?= e(t('social.mock_age')) ?></span><input class="input" name="age" value="0" inputmode="numeric"></label>
            <?php endif; ?>
            <button type="submit" class="btn btn--primary btn--block"><?= e(t('topup.mock_approve')) ?></button>
        </form>
    </div>
</section>
