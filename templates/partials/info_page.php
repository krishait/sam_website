<h2 class="info-page__title" id="info-title"><?= e($title) ?></h2>
<div class="prose info-page__text">
    <?php if (trim($html) === ''): ?>
        <p class="muted"><?= e(t('info.empty')) ?></p>
    <?php else: ?>
        <?= $html /* cleaned by HtmlSanitizer */ ?>
    <?php endif; ?>
</div>
