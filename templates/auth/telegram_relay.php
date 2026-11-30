<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title">Telegram</h1>
        <p class="card__subtitle"><?= e(t('social.checking')) ?></p>
        <!-- app.js sends the browser on to the domain the sign-in started on, with Telegram's signed data (#tgAuthResult)
             in the URL fragment: that domain checks its own state and the signature. -->
        <span data-tg-relay="<?= e($to) ?>" hidden></span>
        <noscript><p><?= e(t('social.need_js')) ?></p></noscript>
    </div>
</section>
