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

<?php if (!empty($news)): ?>
<section class="container section">
    <div class="section__head">
        <h2 class="section__title"><?= e(t('news.latest')) ?></h2>
        <a href="/news"><?= e(t('news.all')) ?> &rarr;</a>
    </div>
    <div class="news-grid">
        <?php foreach ($news as $p): ?>
            <article class="card news-card">
                <time class="news-card__date"><?= e(date('d.m.Y', strtotime((string) $p['created_at']))) ?></time>
                <h3 class="news-card__title"><a href="/news/<?= (int) $p['id'] ?>"><?= e($p['title'] ?: t('news.untitled')) ?></a></h3>
                <p class="news-card__excerpt"><?= e($p['excerpt']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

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
