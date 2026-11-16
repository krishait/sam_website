<?php
/** Admin → Сайт → Ефекти: falling particles (SnowSettings): settings, own pictures, a live preview. */
$sn = \Sam\Repo\SnowSettings::all();
$imgs = \Sam\Repo\SnowSettings::imageUrls();
?>
<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title">&#10024; <?= e(t('fx.title')) ?></h1>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <section class="card admin-box" id="snow">
        <h2 class="admin-box__title">&#10052; <?= e(t('snow.title')) ?></h2>
        <p class="muted"><?= e(t('snow.hint')) ?></p>
        <div class="fx-preview">
            <canvas class="fx-preview__canvas" data-fx-preview data-images="<?= e(json_encode(array_values($imgs))) ?>" aria-hidden="true"></canvas>
            <span class="fx-preview__label"><?= e(t('snow.preview')) ?></span>
        </div>
        <form method="post" action="/admin/effects" class="form" data-fx-form>
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="on" value="1" <?= $sn['on'] ? 'checked' : '' ?>> <span><?= e(t('snow.on')) ?></span></label>
            <fieldset class="field fx-shapes"><legend class="field__label"><?= e(t('snow.shape')) ?></legend>
                <?php foreach (\Sam\Repo\SnowSettings::SHAPES as $sh): ?>
                    <label class="fx-shape"><input type="radio" name="shape" value="<?= $sh ?>" <?= $sn['shape'] === $sh ? 'checked' : '' ?>> <span><?= e(t('snow.shape_' . $sh)) ?></span></label>
                <?php endforeach; ?>
            </fieldset>
            <label class="check"><input type="checkbox" name="spin" value="1" <?= $sn['spin'] ? 'checked' : '' ?>> <span><?= e(t('snow.spin')) ?></span></label>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('snow.from')) ?></span><input class="input" type="date" name="from" value="<?= e($sn['from']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.to')) ?></span><input class="input" type="date" name="to" value="<?= e($sn['to']) ?>"><span class="field__hint"><?= e(t('snow.dates_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.count')) ?></span><input class="input" type="number" name="count" min="5" max="400" value="<?= (int) $sn['count'] ?>"><span class="field__hint"><?= e(t('snow.count_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.size')) ?></span>
                    <span class="snow-admin__pair"><input class="input" type="number" name="size_min" min="1" max="48" value="<?= (int) $sn['size_min'] ?>" aria-label="min"> – <input class="input" type="number" name="size_max" min="1" max="48" value="<?= (int) $sn['size_max'] ?>" aria-label="max"></span>
                    <span class="field__hint"><?= e(t('snow.size_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.speed')) ?>: <b data-range-out><?= e((string) $sn['speed']) ?></b></span><input type="range" name="speed" min="0.1" max="5" step="0.1" value="<?= e((string) $sn['speed']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.wind')) ?>: <b data-range-out><?= e((string) $sn['wind']) ?></b></span><input type="range" name="wind" min="-3" max="3" step="0.1" value="<?= e((string) $sn['wind']) ?>"><span class="field__hint"><?= e(t('snow.wind_hint')) ?></span></label>
                <label class="field"><span class="field__label"><?= e(t('snow.opacity')) ?>: <b data-range-out><?= e((string) $sn['opacity']) ?></b></span><input type="range" name="opacity" min="0.1" max="1" step="0.05" value="<?= e((string) $sn['opacity']) ?>"></label>
                <label class="field"><span class="field__label"><?= e(t('snow.color')) ?></span><input class="input snow-admin__color" type="color" name="color" value="<?= e($sn['color']) ?>"><span class="field__hint"><?= e(t('snow.color_hint')) ?></span></label>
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

    <section class="card admin-box" id="fx-images">
        <h2 class="admin-box__title">&#128444; <?= e(t('snow.images')) ?></h2>
        <p class="muted"><?= e(t('snow.images_hint', ['n' => \Sam\Repo\SnowSettings::MAX_IMAGES])) ?></p>
        <?php if ($imgs): ?>
            <ul class="fx-images">
                <?php foreach ($imgs as $id => $url): ?>
                    <li class="fx-images__item">
                        <img src="<?= e($url) ?>" alt="" width="48" height="48">
                        <form method="post" action="/admin/effects/image" data-confirm="<?= e(t('admin.sure')) ?>"><?= csrf_field() ?>
                            <input type="hidden" name="do" value="remove"><input type="hidden" name="id" value="<?= e($id) ?>">
                            <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('admin.delete')) ?></button></form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (count($imgs) < \Sam\Repo\SnowSettings::MAX_IMAGES): ?>
            <form method="post" action="/admin/effects/image" enctype="multipart/form-data" class="inline-form fx-upload">
                <?= csrf_field() ?><input type="hidden" name="do" value="upload">
                <input class="input" type="file" name="image" accept="image/png,image/webp,image/gif,image/jpeg" required>
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('snow.upload')) ?></button>
            </form>
        <?php endif; ?>
    </section>
</div>
