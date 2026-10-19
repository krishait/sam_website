<?php
use Sam\Auth\Auth;
use Sam\Core\Config;
?>
<section class="hero">
    <div class="hero__glow" aria-hidden="true"></div>
    <div class="container hero__inner">
        <p class="eyebrow"><?= e(t('home.eyebrow')) ?></p>
        <h1 class="hero__title">Sword <span>&amp;</span> Magic</h1>
        <p class="hero__lead"><?= e(t('home.lead')) ?></p>
        <div class="hero__actions">
            <?php if (Auth::check()): ?>
                <a href="/cabinet" class="btn btn--primary btn--lg"><?= e(t('home.cta_cabinet')) ?></a>
            <?php else: ?>
                <a href="/register" class="btn btn--primary btn--lg"><?= e(t('home.cta_register')) ?></a>
                <a href="/login" class="btn btn--ghost btn--lg"><?= e(t('home.cta_login')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (Config::get('links.download_apk')): ?>
            <a class="hero__download" href="<?= e(Config::get('links.download_apk')) ?>" rel="noopener">
                <?= e(t('home.download_apk')) ?> &rarr;
            </a>
        <?php endif; ?>
    </div>
</section>

<section class="container section">
    <div class="feature-grid">
        <article class="feature">
            <div class="feature__icon" aria-hidden="true">&#9876;</div>
            <h2><?= e(t('home.f1_title')) ?></h2>
            <p><?= e(t('home.f1_text')) ?></p>
        </article>
        <article class="feature">
            <div class="feature__icon" aria-hidden="true">&#10022;</div>
            <h2><?= e(t('home.f2_title')) ?></h2>
            <p><?= e(t('home.f2_text')) ?></p>
        </article>
        <article class="feature">
            <div class="feature__icon" aria-hidden="true">&#9813;</div>
            <h2><?= e(t('home.f3_title')) ?></h2>
            <p><?= e(t('home.f3_text')) ?></p>
        </article>
    </div>
</section>

<section class="container section">
    <div class="steps">
        <h2 class="section__title"><?= e(t('home.steps_title')) ?></h2>
        <ol class="steps__list">
            <li><strong><?= e(t('home.s1_title')) ?></strong><span><?= e(t('home.s1_text')) ?></span></li>
            <li><strong><?= e(t('home.s2_title')) ?></strong><span><?= e(t('home.s2_text')) ?></span></li>
            <li><strong><?= e(t('home.s3_title')) ?></strong><span><?= e(t('home.s3_text')) ?></span></li>
        </ol>
    </div>
</section>
