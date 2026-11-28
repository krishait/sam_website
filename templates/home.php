<?php
use Sam\Auth\Auth;
use Sam\Core\Config;

$classes = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
$difficulty = [1 => 2, 2 => 5, 3 => 3, 4 => 1, 5 => 3, 6 => 5];
$site = \Sam\Repo\SiteSettings::all();
$hero = \Sam\Repo\HeroSettings::settings();
?>
<section class="<?= e(\Sam\Repo\HeroSettings::classes()) ?>" id="home-top" data-home-block>
    <?php if (($heroVideo = \Sam\Repo\SiteBackground::videoUrl()) !== ''): // src is set by app.js (not on phones / reduced motion) ?>
        <video class="hero__video" data-hero-video data-src="<?= e($heroVideo) ?>" data-mobile="<?= \Sam\Repo\SiteBackground::settings()['video_mobile'] ? '1' : '0' ?>"
               poster="<?= e(\Sam\Repo\SiteBackground::imageUrl()) ?>" muted autoplay loop playsinline preload="none" aria-hidden="true" tabindex="-1"></video>
    <?php endif; ?>
    <?php if ($hero['chars']): ?>
        <div class="hero__art hero__art--left" aria-hidden="true"><img src="<?= e(asset('img/class/1.webp')) ?>" alt="" width="560" height="616"></div>
        <div class="hero__art hero__art--right" aria-hidden="true"><img src="<?= e(asset('img/class/3.webp')) ?>" alt="" width="560" height="407"></div>
    <?php endif; ?>
    <div class="container hero__inner">
        <?php // .hero__main: the logo and the text, placed by the H / V settings (HeroSettings); the download link stays centred. ?>
        <div class="hero__main">
        <?php // The h1 stays for screen readers and search engines when the logo is hidden (.hero--no-logo). ?>
        <h1 class="hero__logo<?= $hero['logo_show'] ? '' : ' sr-only' ?>">
            <img src="<?= e(\Sam\Repo\HeroSettings::logoUrl()) ?>" alt="Sword &amp; Magic" width="560" height="280">
        </h1>
        <div class="hero__text">
        <p class="eyebrow"><?= e(t('home.eyebrow')) ?></p>
        <p class="hero__lead"><?= e(t('home.lead')) ?></p>
        <div class="hero__actions">
            <?php // One main button for everyone: play in the browser. Then a smaller one: guests — create an account,
            // signed in — the cabinet. «Увійти» is in the top bar. Without a web version the account / cabinet button leads.
            $heroPlay = ($webUrl = \Sam\Repo\HeroSettings::webUrl()) !== '' && !game_mode(); ?>
            <?php if ($heroPlay): ?>
                <a href="<?= e($webUrl) ?>" class="btn btn--play btn--lg" target="_blank" rel="noopener">&#9654; <?= e(t('home.cta_play_web')) ?></a>
            <?php endif; ?>
            <?php if (Auth::check()): ?>
                <a href="/cabinet" class="btn <?= $heroPlay ? 'btn--ghost' : 'btn--primary btn--lg' ?>"><?= e(t('home.cta_cabinet')) ?></a>
            <?php else: ?>
                <a href="/register" class="btn <?= $heroPlay ? 'btn--ghost' : 'btn--primary btn--lg' ?>"><?= e(t('home.cta_register')) ?></a>
            <?php endif; ?>
        </div>
        <?php $online = \Sam\Domain\Online::widget(); ?>
        <?php if ($online['servers'] !== [] || $online['accounts'] !== null): ?>
            <div class="online" role="group" aria-label="<?= e(t('home.online_label')) ?>">
                <?php if ($online['servers'] !== []): ?>
                    <span class="online__now"><span class="online__dot" aria-hidden="true"></span><?= e(t('home.online_now')) ?>:</span>
                    <?php foreach ($online['servers'] as $s): ?>
                        <span class="online__srv"><?= e($s['name']) ?> <b><?= e(number($s['n'])) ?></b></span>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($online['accounts'] !== null): ?>
                    <span class="online__today"<?php if ($online['peak'] !== null): ?> title="<?= e(t('home.online_peak', ['n' => number($online['peak'])])) ?>"<?php endif; ?>><?= e(t('home.online_today', ['n' => number($online['accounts'])])) ?></span>
                <?php endif; ?>
                <a class="online__link" href="/status"><?= e(t('status.link')) ?> &rarr;</a>
            </div>
        <?php endif; ?>
        <?= \Sam\Core\View::partial('launch_strip') ?>
        </div>
        </div>
        <a class="hero__download" href="#download"><?= e(t('home.download_game')) ?> &darr;</a>
    </div>
</section>

<?php
/*
 * The home page is five screen-high blocks (.home-block): 1 the hero (logo, video, launch strip), 2 download
 * (+ «how to start»), 3 hero classes, 4 the game world (+ wings / mounts, + cases and rewards), 5 screenshots
 * (+ latest news). Each block ends with the same previous / next links; on wide screens a block map on the right
 * (a line with dots, app.js marks the current block) appears from the second block on.
 */
$blocks = ['home-top' => t('home.b_top'), 'download' => t('home.b_download'), 'classes' => t('home.b_classes'), 'world' => t('home.b_world'), 'screens' => t('home.b_screens')];
$ids = array_keys($blocks);
$blockNav = static function (string $id) use ($blocks, $ids): string {
    $i = array_search($id, $ids, true);
    $html = '<nav class="home-nav" aria-label="' . e(t('home.blocks_nav')) . '">';
    if ($i > 0) {
        $html .= '<a class="home-nav__link" href="#' . $ids[$i - 1] . '">&uarr; ' . e($blocks[$ids[$i - 1]]) . '</a>';
    }
    if ($i < count($ids) - 1) {
        $html .= '<a class="home-nav__link home-nav__link--next" href="#' . $ids[$i + 1] . '">' . e($blocks[$ids[$i + 1]]) . ' &darr;</a>';
    }
    return $html . '</nav>';
};
?>

<?php if ($launch = \Sam\Core\View::partial('launch_banner')): // the full pre-registration banner: a modal (strip «Детальніше», /#launch) ?>
    <dialog class="sheet launch-dialog" id="launch-modal" aria-labelledby="launch-title">
        <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <?= $launch ?>
    </dialog>
<?php endif; ?>

<nav class="home-map" data-home-map aria-label="<?= e(t('home.blocks_nav')) ?>">
    <ol class="home-map__list">
        <?php foreach ($blocks as $id => $label): ?>
            <li><a class="home-map__dot" href="#<?= $id ?>" data-home-map-dot="<?= $id ?>"><span class="home-map__label"><?= e($label) ?></span></a></li>
        <?php endforeach; ?>
    </ol>
</nav>

<section class="home-block home-block--download" id="download" data-home-block aria-labelledby="download-title">
    <div class="container home-block__inner">
        <h2 class="section__title section__title--ornate" id="download-title"><?= e(t('home.download_title')) ?></h2>
        <div class="downloads">
            <?php if ($site['trailer'] !== ''): ?>
                <div class="trailer" data-trailer="<?= e($site['trailer']) ?>">
                    <a class="trailer__poster" href="https://www.youtube.com/watch?v=<?= e($site['trailer']) ?>" target="_blank" rel="noopener" data-trailer-play>
                        <img src="https://i.ytimg.com/vi/<?= e($site['trailer']) ?>/hqdefault.jpg" alt="<?= e(t('home.trailer')) ?>" loading="lazy" width="480" height="360">
                        <span class="trailer__play" aria-hidden="true">&#9654;</span>
                        <span class="trailer__label"><?= e(t('home.trailer')) ?></span>
                    </a>
                </div>
            <?php endif; ?>
            <?php
            // Platform cards: buttons only for filled links (none = «Скоро»), ⓘ opens the install steps (SiteSettings::help).
            $platforms = [
                'android' => ['Android', 'android.svg', $site['android_version'], [
                    [$site['android_play'], '&#9654; Google Play', true, true], [$site['android_apk'], '&#11015; APK', false, false]]],
                'windows' => ['Windows', 'windows.svg', $site['windows_version'], [
                    [$site['windows_url'], '&#11015; ' . e(t('home.download')), true, false]]],
                'ios' => ['iPhone / iPad', 'apple.svg', $site['ios_version'], [
                    [$site['ios_store'], e(t('home.ios_store')), true, true], [$site['ios_ipa'], '&#11015; ' . e(t('home.ios_ipa')), false, false]]],
            ];
            ?>
            <div class="dl-cards">
                <?php foreach ($platforms as $pf => [$pfTitle, $pfIcon, $pfVer, $pfButtons]): $pfButtons = array_filter($pfButtons, static fn ($b) => $b[0] !== ''); ?>
                    <article class="dl-card">
                        <span class="dl-card__icon" aria-hidden="true"><img src="<?= e(asset('img/platform/' . $pfIcon)) ?>" alt="" width="34" height="34"></span>
                        <div class="dl-card__body">
                            <h3 class="dl-card__title"><?= e($pfTitle) ?></h3>
                            <p class="dl-card__ver"><?= $pfVer !== '' ? e(t('home.version', ['v' => $pfVer])) : '&nbsp;' ?></p>
                            <div class="dl-card__btns">
                                <?php foreach ($pfButtons as [$url, $label, $primary, $external]): ?>
                                    <a class="btn <?= $primary ? 'btn--primary' : 'btn--ghost' ?> btn--sm" href="<?= e($url) ?>"<?= $external ? ' target="_blank"' : '' ?> rel="noopener"><?= $label ?></a>
                                <?php endforeach; ?>
                                <?php if ($pfButtons === []): ?><span class="badge badge--warn"><?= e(t('home.soon')) ?></span><?php endif; ?>
                            </div>
                        </div>
                        <button type="button" class="dl-card__info" data-dialog-open="install-<?= $pf ?>" aria-label="<?= e(t('home.install_title', ['p' => $pfTitle])) ?>" title="<?= e(t('home.install_how')) ?>">i</button>
                        <dialog class="sheet install-dialog" id="install-<?= $pf ?>" aria-labelledby="install-<?= $pf ?>-title">
                            <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
                            <h3 class="install-dialog__title" id="install-<?= $pf ?>-title"><img src="<?= e(asset('img/platform/' . $pfIcon)) ?>" alt="" width="28" height="28"> <?= e(t('home.install_title', ['p' => $pfTitle])) ?></h3>
                            <ol class="install-dialog__steps">
                                <?php foreach (\Sam\Repo\SiteSettings::help($pf) as $step): ?><li><?= e($step) ?></li><?php endforeach; ?>
                            </ol>
                        </dialog>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="steps home-block__end">
            <h2 class="section__title"><?= e(t('home.steps_title')) ?></h2>
            <?php // Each step with its button; a signed-in player sees what is done (✓): account, a character in the game.
            $me = Auth::user();
            $hasChar = $me !== null && \Sam\Repo\CharacterRepo::forAccount((string) $me['userId']) !== [];
            $playUrl = \Sam\Repo\HeroSettings::webUrl(); ?>
            <ol class="steps__list">
                <li class="<?= $me ? 'is-done' : '' ?>"><strong><?= e(t('home.s1_title')) ?></strong><span><?= e(t('home.s1_text')) ?></span>
                    <span class="steps__btns">
                        <?php if ($me): ?><span class="badge badge--ok">&#10004; <?= e(t('home.step_done')) ?></span>
                        <?php else: ?><a class="btn btn--primary btn--sm" href="/register"><?= e(t('home.cta_register')) ?></a><?php endif; ?>
                    </span></li>
                <li class="<?= $hasChar ? 'is-done' : '' ?>"><strong><?= e(t('home.s2_title')) ?></strong><span><?= e(t('home.s2_text')) ?></span>
                    <span class="steps__btns">
                        <?php if ($hasChar): ?><span class="badge badge--ok">&#10004; <?= e(t('home.step_done')) ?></span><?php endif; ?>
                        <a class="btn btn--ghost btn--sm" href="#download-title">&#11015; <?= e(t('home.step_download')) ?></a>
                        <?php if ($playUrl !== '' && !game_mode()): ?><a class="btn btn--play btn--sm" href="<?= e($playUrl) ?>" target="_blank" rel="noopener">&#9654; <?= e(t('home.cta_play_web')) ?></a><?php endif; ?>
                    </span></li>
                <li><strong><?= e(t('home.s3_title')) ?></strong><span><?= e(t('home.s3_text')) ?></span>
                    <span class="steps__btns">
                        <a class="btn btn--primary btn--sm" href="<?= $me ? '/bonuses' : '/login' ?>">&#127873; <?= e(t('home.step_bonus')) ?></a>
                    </span></li>
            </ol>
        </div>
    </div>
    <?= $blockNav('download') ?>
</section>

<section class="home-block classes" id="classes" data-home-block aria-labelledby="classes-title">
    <div class="container home-block__inner">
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
            <?php $cv = \Sam\Repo\ClassVideos::forClass($n); ?>
            <article class="class-panel class-panel--<?= $n ?><?= $cv ? ' class-panel--video' : '' ?>">
                <div class="class-panel__art"><img src="<?= e(asset('img/class/' . $n . '.webp')) ?>" alt="<?= e(t('class.' . $key)) ?>" loading="lazy"></div>
                <div class="class-panel__body">
                    <h3 class="class-panel__name"><?= e(t('class.' . $key)) ?></h3>
                    <p class="class-panel__tagline"><?= e(t('class.' . $key . '_tagline')) ?></p>
                    <p class="class-panel__text"><?= e(t('class.' . $key . '_text')) ?></p>
                    <p class="class-panel__diff">
                        <?= e(t('class.difficulty')) ?>:
                        <span class="stars" aria-label="<?= $difficulty[$n] ?>/5"><?= str_repeat('★', $difficulty[$n]) ?><span class="stars__off"><?= str_repeat('★', 5 - $difficulty[$n]) ?></span></span>
                    </p>
                <?php if ($cv): // videos under the text: src set by app.js (lazy, selected class only) ?>
                    <?php $poster = $cv['main']['poster'] !== '' ? $cv['main']['poster'] : asset('img/class/' . $n . '.webp'); ?>
                    <div class="class-video" data-class-video="<?= $n ?>" data-videos="<?= e(json_encode($cv, JSON_UNESCAPED_SLASHES)) ?>" data-fallback-poster="<?= e($poster) ?>">
                        <div class="class-video__frame">
                            <video class="class-video__player" muted playsinline preload="none" poster="<?= e($poster) ?>" aria-label="<?= e(t('class.' . $key)) ?>"></video>
                            <button type="button" class="class-video__play" data-cv-play hidden aria-label="<?= e(t('cv.play')) ?>">&#9654;</button>
                        </div>
                        <div class="class-video__controls" data-cv-controls hidden>
                            <button type="button" class="btn btn--ghost btn--sm is-active" data-cv-slot="main"><?= e(t('cv.look')) ?></button>
                            <?php foreach (['a1', 'a2'] as $slot): if (!isset($cv[$slot])) { continue; } ?>
                                <button type="button" class="btn btn--ghost btn--sm" data-cv-slot="<?= $slot ?>"><?= e($cv[$slot]['element'] === 'none' ? t('cv.attack_n', ['n' => substr($slot, 1)]) : t('cv.attack', ['el' => t('el.' . $cv[$slot]['element'])])) ?></button>
                            <?php endforeach; ?>
                            <button type="button" class="btn btn--ghost btn--sm class-video__sound" data-cv-sound aria-pressed="false" title="<?= e(t('cv.sound')) ?>">&#128263;</button>
                        </div>
                    </div>
                <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    </div>
    <?= $blockNav('classes') ?>
</section>

<section class="home-block" id="world" data-home-block aria-labelledby="world-title">
    <div class="container home-block__inner">
        <div class="showcase">
            <img class="showcase__img" src="<?= e(asset('img/ui/feature-2.webp')) ?>" alt="" width="640" height="259" loading="lazy">
            <div class="showcase__body">
                <h2 class="section__title" id="world-title"><?= e(t('home.world_title')) ?></h2>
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
        <div class="feature-grid home-block__end">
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
    </div>
    <?= $blockNav('world') ?>
</section>

<section class="home-block" id="screens" data-home-block aria-labelledby="screens-title">
    <div class="container home-block__inner">
        <h2 class="section__title section__title--ornate" id="screens-title"><?= e(t('home.gallery_title')) ?></h2>
        <div class="gallery" data-lightbox-group>
            <?php /* Thumbnails: 12 on wide screens, 4 on phones (CSS); the lightbox still pages through all of them. */
            $shown = 0;
            for ($n = 0; $n <= 16; $n++): if (!is_file(BASE_PATH . '/public/assets/img/shots/full/' . $n . '.webp')) continue; $shown++; ?>
                <a class="gallery__item <?= $shown > 4 ? 'gallery__item--wide' : '' ?>" href="<?= e(asset('img/shots/full/' . $n . '.webp')) ?>" target="_blank" rel="noopener" data-lightbox <?= $shown > 12 ? 'hidden' : '' ?>>
                    <img src="<?= e(asset('img/shots/' . $n . '.webp')) ?>" alt="<?= e(t('home.screenshot', ['n' => $n + 1])) ?>" loading="lazy" width="960" height="540">
                </a>
            <?php endfor; ?>
        </div>
        <dialog class="lightbox" data-lightbox-dialog aria-label="<?= e(t('home.gallery_title')) ?>">
            <button type="button" class="lightbox__close" data-lb-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
            <button type="button" class="lightbox__nav lightbox__nav--prev" data-lb-prev aria-label="&larr;">&#10094;</button>
            <img class="lightbox__img" alt="" data-lb-img>
            <button type="button" class="lightbox__nav lightbox__nav--next" data-lb-next aria-label="&rarr;">&#10095;</button>
            <p class="lightbox__count" data-lb-count></p>
        </dialog>
        <?php if (!empty($news) && \Sam\Repo\CommunityPages::shown('news')): ?>
            <div class="home-block__end home-news">
                <div class="section__head">
                    <h2 class="section__title"><?= e(t('news.latest')) ?></h2>
                    <a href="/news"><?= e(t('news.all')) ?> &rarr;</a>
                </div>
                <div class="news-grid">
                    <?php foreach ($news as $p): ?>
                        <article class="card news-card <?= !empty($p['image']) && str_starts_with((string) $p['image'], '/') ? 'news-card--pic' : '' ?>">
                            <?php if (!empty($p['image']) && str_starts_with((string) $p['image'], '/')): /* the post's first picture (own site only: CSP) */ ?>
                                <a class="news-card__pic" href="/news/<?= (int) $p['id'] ?>" tabindex="-1" aria-hidden="true"><img src="<?= e((string) $p['image']) ?>" alt="" loading="lazy" decoding="async"></a>
                            <?php endif; ?>
                            <time class="news-card__date"><?= ltime(strtotime((string) $p['created_at']), 'd.m.Y') ?></time>
                            <h3 class="news-card__title"><a href="/news/<?= (int) $p['id'] ?>"><?= e($p['title'] ?: t('news.untitled')) ?></a></h3>
                            <p class="news-card__excerpt"><?= e($p['excerpt']) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?= $blockNav('screens') ?>
</section>
