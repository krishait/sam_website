<?php
$field = static fn (string $key, string $placeholder = '') =>
    '<label class="field"><span class="field__label">' . e(t('admin.site_' . $key)) . '</span><input class="input" name="' . e($key) . '" value="' . e($s[$key] ?? '') . '" maxlength="300" placeholder="' . e($placeholder) . '"></label>';
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('admin.site')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <p class="card admin-box"><span>&#128640; <?= e(t('launch.site_link')) ?> <a href="/admin/launch"><?= e(t('launch.admin_title')) ?> &rarr;</a></span></p>
    <form method="post" action="/admin/site" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('admin.site_hint')) ?></p>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('home.trailer')) ?></legend>
            <?= $field('trailer', 'https://youtu.be/…') ?>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label">Android</legend>
            <div class="form-grid">
                <?= $field('android_version', '2.9.9') ?>
                <?= $field('android_apk', 'https://snmo.fun/download/apk/….apk') ?>
                <?= $field('android_play', 'https://play.google.com/store/apps/details?id=…') ?>
            </div>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label">Windows</legend>
            <div class="form-grid">
                <?= $field('windows_version') ?>
                <?= $field('windows_url', 'https://…') ?>
            </div>
            <p class="field__hint"><?= e(t('admin.site_windows_hint')) ?></p>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label">iPhone / iPad</legend>
            <div class="form-grid">
                <?= $field('ios_version') ?>
                <?= $field('ios_store', 'https://apps.apple.com/…') ?>
                <?= $field('ios_ipa', 'https://snmo.fun/download/ios/….ipa') ?>
            </div>
            <p class="field__hint"><?= e(t('admin.site_ios_hint')) ?></p>
        </fieldset>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('admin.site_help')) ?></legend>
            <p class="field__hint"><?= e(t('admin.site_help_hint')) ?></p>
            <?php foreach (\Sam\Repo\SiteSettings::PLATFORMS as $pf): ?>
                <div class="form-grid">
                    <?php foreach (\Sam\Repo\SiteSettings::HELP_LANGS as $hl): $hk = 'help_' . $pf . '_' . $hl; ?>
                        <label class="field"><span class="field__label"><?= e(t('admin.site_' . $hk)) ?></span>
                            <textarea class="input" name="<?= $hk ?>" rows="5" maxlength="2000" placeholder="<?= e(\Sam\Core\Lang::locale() === $hl ? t('home.help_' . $pf) : '') ?>"><?= e($s[$hk] ?? '') ?></textarea></label>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <section class="card admin-box" id="snow">
        <h2 class="admin-box__title">&#10052; <?= e(t('snow.title')) ?></h2>
        <p class="muted"><?= e(t('snow.hint')) ?></p>
        <?php $sn = \Sam\Repo\SnowSettings::all(); ?>
        <form method="post" action="/admin/site/snow" class="form">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="on" value="1" <?= $sn['on'] ? 'checked' : '' ?>> <span><?= e(t('snow.on')) ?></span></label>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('snow.from')) ?></span><input class="input" type="date" name="from" value="<?= e($sn['from']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.to')) ?></span><input class="input" type="date" name="to" value="<?= e($sn['to']) ?>"><span class="field__hint"><?= e(t('snow.dates_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.count')) ?></span><input class="input" type="number" name="count" min="5" max="400" value="<?= (int) $sn['count'] ?>"><span class="field__hint"><?= e(t('snow.count_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.size')) ?></span>
                    <span class="snow-admin__pair"><input class="input" type="number" name="size_min" min="1" max="20" value="<?= (int) $sn['size_min'] ?>" aria-label="min"> – <input class="input" type="number" name="size_max" min="1" max="20" value="<?= (int) $sn['size_max'] ?>" aria-label="max"></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.speed')) ?>: <b data-range-out><?= e((string) $sn['speed']) ?></b></span><input type="range" name="speed" min="0.1" max="5" step="0.1" value="<?= e((string) $sn['speed']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.wind')) ?>: <b data-range-out><?= e((string) $sn['wind']) ?></b></span><input type="range" name="wind" min="-3" max="3" step="0.1" value="<?= e((string) $sn['wind']) ?>"><span class="field__hint"><?= e(t('snow.wind_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.opacity')) ?>: <b data-range-out><?= e((string) $sn['opacity']) ?></b></span><input type="range" name="opacity" min="0.1" max="1" step="0.05" value="<?= e((string) $sn['opacity']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.color')) ?></span><input class="input snow-admin__color" type="color" name="color" value="<?= e($sn['color']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.where')) ?></span>
                    <select class="input input--select" name="where"><option value="all" <?= $sn['where'] === 'all' ? 'selected' : '' ?>><?= e(t('snow.where_all')) ?></option><option value="home" <?= $sn['where'] === 'home' ? 'selected' : '' ?>><?= e(t('snow.where_home')) ?></option></select></label>
            </div>
            <label class="check"><input type="checkbox" name="phones" value="1" <?= $sn['phones'] ? 'checked' : '' ?>> <span><?= e(t('snow.phones')) ?></span></label>
            <label class="check"><input type="checkbox" name="game" value="1" <?= $sn['game'] ? 'checked' : '' ?>> <span><?= e(t('snow.game')) ?></span></label>
            <label class="check"><input type="checkbox" name="toggle" value="1" <?= $sn['toggle'] ? 'checked' : '' ?>> <span><?= e(t('snow.toggle')) ?></span></label>
            <p class="field__hint"><?= e(t('snow.calm_hint')) ?></p>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    </section>

    <section class="card admin-box" id="chat-support">
        <h2 class="admin-box__title">&#128737; <?= e(t('chatsup.admin_title')) ?></h2>
        <p class="muted"><?= e(t('chatsup.admin_hint', ['id' => \Sam\Domain\Chat::supportUserId()])) ?></p>
        <?php if (!\Sam\Domain\ChatSupport::ready()): ?><div class="alert alert--warn"><span><?= e(t('chatsup.not_ready')) ?></span></div><?php endif; ?>
        <?php $sup = \Sam\Domain\ChatSupport::settings(); ?>
        <form method="post" action="/admin/site/chat-support" class="form">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="admins" value="1" <?= $sup['admins'] ? 'checked' : '' ?>> <span><?= e(t('chatsup.admins')) ?></span></label>
            <label class="check"><input type="checkbox" name="moderators" value="1" <?= $sup['moderators'] ? 'checked' : '' ?>> <span><?= e(t('chatsup.moderators')) ?></span></label>
            <label class="field"><span class="field__label"><?= e(t('chatsup.users')) ?></span>
                <input class="input" type="text" name="users" maxlength="1000" value="<?= e(implode(', ', array_column(\Sam\Domain\ChatSupport::chosen(), 'username'))) ?>" placeholder="login1, login2" autocomplete="off"></label>
            <p class="field__hint"><?= e(t('chatsup.rules')) ?></p>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    </section>

    <section class="card admin-box" id="buttons">
        <h2 class="admin-box__title"><?= e(t('pbtn.admin_title')) ?></h2>
        <p class="muted"><?= e(t('pbtn.admin_hint')) ?></p>
        <form method="post" action="/admin/site/buttons" class="form">
            <?= csrf_field() ?>
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('pbtn.button')) ?></th><th><?= e(t('pbtn.shown')) ?></th><th><?= e(t('pbtn.category')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach (\Sam\Repo\ProfileButtons::BUTTONS as $bk => [$bhref, $bicon, $blabel]): $bp = \Sam\Repo\ProfileButtons::profile($bk); ?>
                        <tr>
                            <td><?= $bicon ?> <?= e(t($blabel)) ?> <small class="muted"><?= e($bhref) ?></small></td>
                            <td><input type="checkbox" name="profile[<?= $bk ?>][on]" value="1" <?= $bp['on'] ? 'checked' : '' ?> aria-label="<?= e(t('pbtn.shown')) ?>"></td>
                            <td><select class="input input--select" name="profile[<?= $bk ?>][cat]" aria-label="<?= e(t('pbtn.category')) ?>">
                                <?php foreach (\Sam\Repo\ProfileButtons::CATEGORIES as $bc): ?><option value="<?= $bc ?>" <?= $bp['cat'] === $bc ? 'selected' : '' ?>><?= e(t('pbtn.cat_' . $bc)) ?></option><?php endforeach; ?>
                            </select></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <span class="field__label"><?= e(t('pbtn.rating')) ?></span>
            <label class="check"><input type="checkbox" name="rating[contests]" value="1" <?= \Sam\Repo\ProfileButtons::rating('contests') ? 'checked' : '' ?>> <span>&#127942; <?= e(t('contest.title')) ?></span></label>
            <label class="check"><input type="checkbox" name="rating[predictions]" value="1" <?= \Sam\Repo\ProfileButtons::rating('predictions') ? 'checked' : '' ?>> <span>&#128302; <?= e(t('pred.title')) ?></span></label>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    </section>

    <section class="card admin-box" id="community">
        <h2 class="admin-box__title"><?= e(t('community.admin_title')) ?></h2>
        <p class="muted"><?= e(t('community.admin_hint')) ?></p>
        <form method="post" action="/admin/site/community" class="form">
            <?= csrf_field() ?>
            <div class="check-grid">
                <?php foreach (\Sam\Repo\CommunityPages::PAGES as $ck => [$cpath, $clabel]): ?>
                    <label class="check"><input type="checkbox" name="shown[]" value="<?= $ck ?>" <?= \Sam\Repo\CommunityPages::shown($ck) ? 'checked' : '' ?>> <span><?= e(t($clabel)) ?> <small class="muted"><?= e($cpath) ?></small></span></label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    </section>

    <?php
    $bg = \Sam\Repo\SiteBackground::settings();
    $bgLimit = \Sam\Repo\SiteBackground::phpUploadLimit();
    $mb = static fn (int $b): string => number((int) floor($b / 1048576)) . ' MB';
    $videoUrl = \Sam\Repo\SiteBackground::videoUrl();
    ?>
    <?php $hero = \Sam\Repo\HeroSettings::settings(); $logoMax = min(\Sam\Repo\HeroSettings::LOGO_MAX, $bgLimit ?: PHP_INT_MAX); ?>
    <section class="card admin-box bg-admin" id="hero">
        <h2 class="admin-box__title"><?= e(t('hero.title')) ?></h2>
        <p class="muted"><?= e(t('hero.hint')) ?></p>
        <form method="post" action="/admin/site/hero" class="form">
            <?= csrf_field() ?><input type="hidden" name="do" value="save">
            <label class="check"><input type="checkbox" name="full" value="1" <?= $hero['full'] ? 'checked' : '' ?>> <span><?= e(t('hero.full')) ?></span></label>
            <label class="check"><input type="checkbox" name="logo_show" value="1" <?= $hero['logo_show'] ? 'checked' : '' ?>> <span><?= e(t('hero.logo_show')) ?></span></label>
            <label class="check"><input type="checkbox" name="chars" value="1" <?= $hero['chars'] ? 'checked' : '' ?>> <span><?= e(t('hero.chars')) ?></span></label>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('hero.pos_h')) ?></span>
                    <select class="input input--select" name="pos_h"><?php foreach (\Sam\Repo\HeroSettings::H_POSITIONS as $p): ?><option value="<?= $p ?>" <?= $hero['pos_h'] === $p ? 'selected' : '' ?>><?= e(t('hero.h_' . $p)) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span class="field__label"><?= e(t('hero.pos_v')) ?></span>
                    <select class="input input--select" name="pos_v"><?php foreach (\Sam\Repo\HeroSettings::V_POSITIONS as $p): ?><option value="<?= $p ?>" <?= $hero['pos_v'] === $p ? 'selected' : '' ?>><?= e(t('hero.v_' . $p)) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span class="field__label"><?= e(t('hero.logo_size')) ?></span>
                    <select class="input input--select" name="logo_size"><?php foreach (\Sam\Repo\HeroSettings::SIZES as $z): ?><option value="<?= $z ?>" <?= $hero['logo_size'] === $z ? 'selected' : '' ?>><?= e(t('hero.size_' . $z)) ?></option><?php endforeach; ?></select></label>
            </div>
            <p class="field__hint"><?= e(t('hero.mobile_hint')) ?></p>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>

        <h3 class="bg-admin__sub"><?= e(t('hero.logo')) ?></h3>
        <div class="bg-admin__current">
            <img class="bg-admin__logo" src="<?= e(\Sam\Repo\HeroSettings::logoUrl()) ?>" alt="<?= e(t('bg.current')) ?>" width="320" height="160" loading="lazy">
            <div>
                <p><strong><?= e(t('bg.current')) ?>:</strong> <?= e($hero['logo'] === '' ? t('hero.logo_default') : $hero['logo']) ?></p>
                <?php if ($hero['logo'] !== ''): ?>
                    <form method="post" action="/admin/site/hero"><?= csrf_field() ?><input type="hidden" name="do" value="logo_reset">
                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.reset')) ?></button></form>
                <?php endif; ?>
            </div>
        </div>
        <form method="post" action="/admin/site/hero" enctype="multipart/form-data" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="logo_upload">
            <input class="input" type="file" name="logo" accept="image/png,image/webp" required data-max-bytes="<?= $logoMax ?>" data-too-big="<?= e(t('bg.err_size', ['n' => (int) floor($logoMax / 1048576)])) ?>" aria-label="<?= e(t('hero.logo_upload')) ?>">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('hero.logo_upload')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('hero.logo_hint', ['max' => $mb($logoMax)])) ?></p>

        <?php $hdrMax = min(\Sam\Repo\HeroSettings::HEADER_MAX, $bgLimit ?: PHP_INT_MAX); ?>
        <h3 class="bg-admin__sub" id="header-logo"><?= e(t('hero.header_logo')) ?></h3>
        <div class="bg-admin__current">
            <span class="hdr-preview"><img class="brand__logo" src="<?= e(\Sam\Repo\HeroSettings::headerLogoUrl()) ?>" alt="<?= e(t('bg.current')) ?>" width="112" height="56"></span>
            <?php if ($hero['header'] !== 'default'): ?>
                <form method="post" action="/admin/site/hero"><?= csrf_field() ?><input type="hidden" name="do" value="header_reset">
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.reset')) ?></button></form>
            <?php endif; ?>
        </div>
        <form method="post" action="/admin/site/hero" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?><input type="hidden" name="do" value="header">
            <?php foreach (\Sam\Repo\HeroSettings::HEADER_MODES as $m): ?>
                <label class="check"><input type="radio" name="header" value="<?= $m ?>" <?= $hero['header'] === $m ? 'checked' : '' ?>> <span><?= e(t('hero.header_' . $m)) ?></span></label>
            <?php endforeach; ?>
            <label class="field"><span class="field__label"><?= e(t('hero.header_file')) ?></span>
                <input class="input" type="file" name="header_logo" accept="image/png,image/webp" data-max-bytes="<?= $hdrMax ?>" data-too-big="<?= e(t('bg.err_size', ['n' => (int) floor($hdrMax / 1048576)])) ?>"></label>
            <p class="field__hint"><?= e(t('hero.header_hint', ['max' => $mb($hdrMax)])) ?></p>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
        </form>
    </section>

    <?php
    $cvAll = \Sam\Repo\ClassVideos::all();
    $cvMax = min(\Sam\Repo\ClassVideos::VIDEO_MAX, $bgLimit ?: PHP_INT_MAX);
    $cvNames = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
    $cvNeed = 0;
    ?>
    <section class="card admin-box bg-admin cv-admin" id="class-videos">
        <h2 class="admin-box__title"><?= e(t('cv.title')) ?></h2>
        <p class="muted"><?= e(t('cv.hint', ['max' => $mb($cvMax)])) ?></p>
        <?php foreach (\Sam\Repo\ClassVideos::CLASSES as $c): $set = $cvAll[$c]; ?>
            <div class="cv-admin__class">
                <strong><?= e(t('class.' . $cvNames[$c])) ?></strong>
                <div class="cv-admin__slots">
                    <?php foreach (\Sam\Repo\ClassVideos::SLOTS as $slot): $v = $set[$slot]; $need = $v['file'] !== '' && $v['poster'] === ''; $cvNeed += $need ? 1 : 0; ?>
                        <div class="cv-admin__slot" <?php if ($v['file'] !== ''): ?>data-cv-video <?= $need ? 'data-cv-need-poster' : '' ?> data-class="<?= $c ?>" data-slot="<?= $slot ?>" data-src="<?= e(\Sam\Repo\ClassVideos::url($v['file'])) ?>"<?php endif; ?>>
                            <span class="field__label"><?= e(t('cv.slot_' . $slot)) ?><?= $slot !== 'main' && $v['file'] !== '' ? ' · ' . e(t('el.' . $v['element'])) : '' ?></span>
                            <?php if ($v['poster'] !== ''): ?>
                                <img src="<?= e(\Sam\Repo\ClassVideos::url($v['poster'])) ?>" alt="" width="260" height="146" loading="lazy">
                            <?php else: ?>
                                <span class="cv-admin__noposter"><?= e($v['file'] === '' ? t('cv.no_video') : t('cv.no_poster')) ?></span>
                            <?php endif; ?>
                            <?php if ($v['file'] !== ''): ?>
                                <small class="muted"><?= e($v['file']) ?> · <?= e(sprintf('%.1f', (int) @filesize(BASE_PATH . '/public' . \Sam\Repo\ClassVideos::url($v['file'])) / 1048576)) ?> MB</small>
                            <?php endif; ?>
                            <form method="post" action="/admin/site/class-videos" enctype="multipart/form-data">
                                <?= csrf_field() ?><input type="hidden" name="do" value="upload"><input type="hidden" name="class" value="<?= $c ?>"><input type="hidden" name="slot" value="<?= $slot ?>">
                                <input class="input" type="file" name="video" accept="video/mp4,video/webm" required data-max-bytes="<?= $cvMax ?>" data-too-big="<?= e(t('bg.err_size', ['n' => (int) floor($cvMax / 1048576)])) ?>" aria-label="<?= e(t('cv.upload')) ?>">
                                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('cv.upload')) ?></button>
                            </form>
                            <?php if ($v['file'] !== ''): ?>
                                <form method="post" action="/admin/site/class-videos" data-confirm="<?= e(t('cv.remove_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="class" value="<?= $c ?>"><input type="hidden" name="slot" value="<?= $slot ?>">
                                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('cv.remove')) ?></button></form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <form method="post" action="/admin/site/class-videos" class="inline-form">
                    <?= csrf_field() ?><input type="hidden" name="do" value="elements"><input type="hidden" name="class" value="<?= $c ?>">
                    <?php foreach (['a1', 'a2'] as $slot): ?>
                        <label><?= e(t('cv.slot_' . $slot)) ?>:
                            <select class="input input--select" name="<?= $slot ?>"><?php foreach (\Sam\Repo\ClassVideos::ELEMENTS as $el): ?><option value="<?= $el ?>" <?= $set[$slot]['element'] === $el ? 'selected' : '' ?>><?= e(t('el.' . $el)) ?></option><?php endforeach; ?></select></label>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('settings.save')) ?></button>
                </form>
            </div>
        <?php endforeach; ?>
        <p>
            <?php if ($cvNeed > 0): ?>
                <button type="button" class="btn btn--primary btn--sm" data-cv-posters="missing" data-url="/admin/site/class-videos" data-csrf="<?= e(csrf_token()) ?>"><?= e(t('cv.make_posters', ['n' => $cvNeed])) ?></button>
            <?php endif; ?>
            <button type="button" class="btn btn--ghost btn--sm" data-cv-posters="all" data-url="/admin/site/class-videos" data-csrf="<?= e(csrf_token()) ?>"><?= e(t('cv.redo_posters')) ?></button>
            <span class="muted" data-cv-posters-status></span>
        </p>
    </section>

    <?php $iconId = \Sam\Repo\SiteIcon::id(); ?>
    <section class="card admin-box bg-admin" id="favicon">
        <h2 class="admin-box__title"><?= e(t('fav.title')) ?></h2>
        <div class="bg-admin__current">
            <span class="fav-preview"><img src="<?= e(\Sam\Repo\SiteIcon::previewUrl()) ?>" alt="" width="64" height="64"><img src="<?= e(\Sam\Repo\SiteIcon::previewUrl()) ?>" alt="" width="32" height="32"><img src="<?= e(\Sam\Repo\SiteIcon::previewUrl()) ?>" alt="" width="16" height="16"></span>
            <div>
                <p><strong><?= e(t('bg.current')) ?>:</strong> <?= e($iconId === '' ? t('fav.default') : t('fav.own')) ?></p>
                <?php if ($iconId !== ''): ?>
                    <form method="post" action="/admin/site/favicon"><?= csrf_field() ?><input type="hidden" name="do" value="reset">
                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.reset')) ?></button></form>
                <?php endif; ?>
            </div>
        </div>
        <form method="post" action="/admin/site/favicon" enctype="multipart/form-data" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="upload">
            <input class="input" type="file" name="icon" accept="image/png,image/webp,image/x-icon,image/vnd.microsoft.icon,.ico" required data-max-bytes="<?= \Sam\Repo\SiteIcon::MAX ?>" data-too-big="<?= e(t('bg.err_size', ['n' => 1])) ?>" aria-label="<?= e(t('fav.upload')) ?>">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('fav.upload')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('fav.hint')) ?></p>
    </section>

    <section class="card admin-box bg-admin" id="background">
        <h2 class="admin-box__title"><?= e(t('bg.title')) ?></h2>
        <p class="muted"><?= e(t('bg.hint')) ?></p>

        <h3 class="bg-admin__sub"><?= e(t('bg.image')) ?></h3>
        <div class="bg-admin__current">
            <img src="<?= e(\Sam\Repo\SiteBackground::imageUrl()) ?>" alt="<?= e(t('bg.current')) ?>" width="320" height="180" loading="lazy">
            <div>
                <p><strong><?= e(t('bg.current')) ?>:</strong> <?= e($bg['image'] === '' ? t('bg.default') : $bg['image']) ?></p>
                <?php if ($bg['image'] !== ''): ?>
                    <form method="post" action="/admin/site/background"><?= csrf_field() ?><input type="hidden" name="do" value="image_reset">
                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.reset')) ?></button></form>
                <?php endif; ?>
            </div>
        </div>
        <form method="post" action="/admin/site/background" enctype="multipart/form-data" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="image_upload">
            <input class="input" type="file" name="image" accept="image/jpeg,image/png,image/webp" required data-max-bytes="<?= min(\Sam\Repo\SiteBackground::IMAGE_MAX, $bgLimit ?: PHP_INT_MAX) ?>" data-too-big="<?= e(t('bg.err_size', ['n' => (int) floor(min(\Sam\Repo\SiteBackground::IMAGE_MAX, $bgLimit ?: PHP_INT_MAX) / 1048576)])) ?>" aria-label="<?= e(t('bg.upload_image')) ?>">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bg.upload_image')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('bg.image_hint', ['max' => $mb(min(\Sam\Repo\SiteBackground::IMAGE_MAX, $bgLimit ?: PHP_INT_MAX))])) ?></p>
        <?php if ($images = \Sam\Repo\SiteBackground::images()): ?>
            <div class="bg-admin__list">
                <?php foreach ($images as $img): $isCur = $img === $bg['image']; ?>
                    <figure class="bg-admin__item<?= $isCur ? ' is-current' : '' ?>">
                        <img src="<?= e(\Sam\Repo\SiteBackground::DIR . '/' . $img) ?>" alt="" width="200" height="112" loading="lazy">
                        <figcaption>
                            <?php if ($isCur): ?><span class="badge"><?= e(t('bg.in_use')) ?></span><?php else: ?>
                                <form method="post" action="/admin/site/background"><?= csrf_field() ?><input type="hidden" name="do" value="image_pick"><input type="hidden" name="name" value="<?= e($img) ?>">
                                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.pick')) ?></button></form>
                                <form method="post" action="/admin/site/background" data-confirm="<?= e(t('bg.delete_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="image_delete"><input type="hidden" name="name" value="<?= e($img) ?>">
                                    <button type="submit" class="btn btn--ghost btn--sm">&times;</button></form>
                            <?php endif; ?>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h3 class="bg-admin__sub"><?= e(t('bg.video')) ?></h3>
        <?php if ($videoUrl !== ''): ?>
            <div class="bg-admin__current">
                <video src="<?= e($videoUrl) ?>" poster="<?= e(\Sam\Repo\SiteBackground::imageUrl()) ?>" muted loop playsinline controls preload="metadata" width="320" height="180"></video>
                <div>
                    <p><strong><?= e(t('bg.current')) ?>:</strong> <?= e($bg['video']) ?></p>
                    <form method="post" action="/admin/site/background"><?= csrf_field() ?><input type="hidden" name="do" value="video_remove">
                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.video_remove')) ?></button></form>
                </div>
            </div>
        <?php else: ?>
            <p class="muted"><?= e(t('bg.video_none')) ?></p>
        <?php endif; ?>
        <form method="post" action="/admin/site/background" enctype="multipart/form-data" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="video_upload">
            <input class="input" type="file" name="video" accept="video/mp4,video/webm" required data-max-bytes="<?= min(\Sam\Repo\SiteBackground::VIDEO_MAX, $bgLimit ?: PHP_INT_MAX) ?>" data-too-big="<?= e(t('bg.err_size', ['n' => (int) floor(min(\Sam\Repo\SiteBackground::VIDEO_MAX, $bgLimit ?: PHP_INT_MAX) / 1048576)])) ?>" aria-label="<?= e(t('bg.upload_video')) ?>">
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bg.upload_video')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('bg.video_hint', ['max' => $mb(min(\Sam\Repo\SiteBackground::VIDEO_MAX, $bgLimit ?: PHP_INT_MAX))])) ?></p>
        <form method="post" action="/admin/site/background" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="video_url">
            <input class="input" type="url" name="url" required maxlength="500" placeholder="https://…/background.mp4" value="<?= e(\Sam\Repo\SiteBackground::isVideoUrl($bg['video']) ? $bg['video'] : '') ?>" aria-label="<?= e(t('bg.video_url')) ?>">
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('bg.video_url')) ?></button>
        </form>
        <form method="post" action="/admin/site/background" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="video_mobile"><input type="hidden" name="on" value="<?= $bg['video_mobile'] ? '0' : '1' ?>">
            <span><?= e(t('bg.video_mobile')) ?>: <strong><?= e(t($bg['video_mobile'] ? 'bg.on' : 'bg.off')) ?></strong></span>
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t($bg['video_mobile'] ? 'bg.turn_off' : 'bg.turn_on')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('bg.video_fallback')) ?></p>
    </section>

    <section class="card admin-box" id="mail-test">
        <h2 class="admin-box__title"><?= e(t('mailtest.title')) ?></h2>
        <p class="muted"><?= e(t('mailtest.order', ['list' => implode(' → ', \Sam\Mail\Mailer::transports())])) ?></p>
        <form class="inline-form" method="post" action="/admin/mail-test">
            <?= csrf_field() ?>
            <input class="input" type="email" name="to" required maxlength="120" value="<?= e((string) (\Sam\Auth\Auth::user()['email'] ?? '')) ?>" aria-label="E-mail">
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('mailtest.send')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('mailtest.hint')) ?></p>
    </section>
</div>
