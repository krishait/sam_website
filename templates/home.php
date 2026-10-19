<?php
use Sam\Auth\Auth;
use Sam\Core\Config;

$classes = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
$difficulty = [1 => 2, 2 => 5, 3 => 3, 4 => 1, 5 => 3, 6 => 5];
?>
<section class="hero">
    <div class="hero__art hero__art--left" aria-hidden="true"><img src="<?= e(asset('img/class/1.webp')) ?>" alt="" width="560" height="616"></div>
    <div class="hero__art hero__art--right" aria-hidden="true"><img src="<?= e(asset('img/class/3.webp')) ?>" alt="" width="560" height="407"></div>
    <div class="container hero__inner">
        <h1 class="hero__logo">
            <img src="<?= e(asset('img/logo.webp')) ?>" alt="Sword &amp; Magic" width="560" height="280">
        </h1>
        <p class="eyebrow"><?= e(t('home.eyebrow')) ?></p>
        <p class="hero__lead"><?= e(t('home.lead')) ?></p>
        <div class="hero__actions">
            <?php if (Auth::check()): ?>
                <a href="/cabinet" class="btn btn--primary btn--lg"><?= e(t('home.cta_cabinet')) ?></a>
                <a href="/shop" class="btn btn--ghost btn--lg"><?= e(t('nav.shop')) ?></a>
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
            <img class="feature__img" src="<?= e(asset('img/ui/chest-daily.webp')) ?>" alt="" width="220" height="192" loading="lazy">
            <h2><?= e(t('home.f2_title')) ?></h2>
            <p><?= e(t('home.f2_text')) ?></p>
        </article>
        <article class="feature">
            <img class="feature__img" src="<?= e(asset('img/ui/premium.webp')) ?>" alt="" width="512" height="512" loading="lazy">
            <h2><?= e(t('home.f3_title')) ?></h2>
            <p><?= e(t('home.f3_text')) ?></p>
        </article>
        <article class="feature">
            <img class="feature__img" src="<?= e(asset('img/ui/chest-mystery.webp')) ?>" alt="" width="220" height="205" loading="lazy">
            <h2><?= e(t('home.f1_title')) ?></h2>
            <p><?= e(t('home.f1_text')) ?></p>
        </article>
    </div>
</section>

<section class="container section classes" aria-labelledby="classes-title">
    <h2 class="section__title section__title--ornate" id="classes-title"><?= e(t('home.classes_title')) ?></h2>
    <?php foreach ($classes as $n => $key): ?>
        <input class="classes__radio" type="radio" name="cls" id="cls-<?= $n ?>" <?= $n === 1 ? 'checked' : '' ?>>
    <?php endforeach; ?>
    <div class="classes__tabs">
        <?php foreach ($classes as $n => $key): ?>
            <label class="classes__tab classes__tab--<?= $n ?>" for="cls-<?= $n ?>">
                <img src="<?= e(asset('img/class/icon-' . $n . '.webp')) ?>" alt="" width="54" height="53">
                <span><?= e(t('class.' . $key)) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
    <div class="classes__panels">
        <?php foreach ($classes as $n => $key): ?>
            <article class="class-panel class-panel--<?= $n ?>">
                <div class="class-panel__art"><img src="<?= e(asset('img/class/' . $n . '.webp')) ?>" alt="<?= e(t('class.' . $key)) ?>" loading="lazy"></div>
                <div class="class-panel__body">
                    <h3 class="class-panel__name"><?= e(t('class.' . $key)) ?></h3>
                    <p class="class-panel__tagline"><?= e(t('class.' . $key . '_tagline')) ?></p>
                    <p class="class-panel__text"><?= e(t('class.' . $key . '_text')) ?></p>
                    <p class="class-panel__diff">
                        <?= e(t('class.difficulty')) ?>:
                        <span class="stars" aria-label="<?= $difficulty[$n] ?>/5"><?= str_repeat('★', $difficulty[$n]) ?><span class="stars__off"><?= str_repeat('★', 5 - $difficulty[$n]) ?></span></span>
                    </p>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="container section">
    <div class="showcase">
        <img class="showcase__img" src="<?= e(asset('img/ui/feature-2.webp')) ?>" alt="" width="640" height="259" loading="lazy">
        <div class="showcase__body">
            <h2 class="section__title"><?= e(t('home.world_title')) ?></h2>
            <p class="muted"><?= e(t('home.world_text')) ?></p>
        </div>
    </div>
    <div class="showcase showcase--reverse">
        <img class="showcase__img" src="<?= e(asset('img/ui/feature-3.webp')) ?>" alt="" width="640" height="259" loading="lazy">
        <div class="showcase__body">
            <h2 class="section__title"><?= e(t('home.pets_title')) ?></h2>
            <p class="muted"><?= e(t('home.pets_text')) ?></p>
        </div>
    </div>
</section>

<section class="container section">
    <h2 class="section__title section__title--ornate"><?= e(t('home.gallery_title')) ?></h2>
    <div class="gallery">
        <?php for ($n = 0; $n < 8; $n++): ?>
            <a class="gallery__item" href="<?= e(asset('img/shots/' . $n . '.webp')) ?>" target="_blank" rel="noopener">
                <img src="<?= e(asset('img/shots/' . $n . '.webp')) ?>" alt="<?= e(t('home.screenshot', ['n' => $n + 1])) ?>" loading="lazy" width="960" height="540">
            </a>
        <?php endfor; ?>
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
