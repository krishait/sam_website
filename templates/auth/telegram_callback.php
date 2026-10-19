<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title">Telegram</h1>
        <p class="card__subtitle" data-tg-status data-failed="<?= e(t('social.err_failed')) ?>"><?= e(t('social.checking')) ?></p>
        <!-- app.js copies #tgAuthResult from the URL fragment into this form and submits it. -->
        <form method="post" action="/auth/telegram/verify" data-tg-form>
            <?= csrf_field() ?>
            <input type="hidden" name="state" value="<?= e($state) ?>">
            <input type="hidden" name="payload" value="">
            <noscript><p><?= e(t('social.need_js')) ?></p></noscript>
        </form>
        <p class="auth__switch"><a href="/login"><?= e(t('auth.2fa_back')) ?></a></p>
    </div>
</section>
