<section class="container error-page">
    <p class="error-page__code"><?= (int) $status ?></p>
    <h1 class="error-page__title"><?= e($message) ?></h1>
    <a href="/" class="btn btn--primary"><?= e(t('error.home')) ?></a>
    <?php if (!empty($debug)): ?>
        <pre class="error-page__debug"><?= e($debug) ?></pre>
    <?php endif; ?>
</section>
