<?php
use Sam\Core\Session;
use Sam\Repo\GalleryRepo;

$shownTabs = \Sam\Repo\GalleryCatalogs::visible();
$sel = Session::old('tab') ?: (in_array($tab, $shownTabs, true) ? $tab : ($shownTabs[0] ?? ''));
?>
<div class="container narrow">
    <form method="post" action="/gallery" enctype="multipart/form-data" class="card form sheet-page">
        <h1 class="page-title"><?= e(t('gallery.add')) ?></h1>
        <p class="muted"><?= e(t('gallery.add_hint')) ?></p>
        <?= csrf_field() ?>
        <label class="field"><span class="field__label"><?= e(t('admin.news_title')) ?></span><input class="input" name="title" value="<?= e(Session::old('title')) ?>" maxlength="100" required></label>
        <label class="field"><span class="field__label"><?= e(t('gallery.description')) ?></span><textarea class="input" name="description" rows="3" maxlength="1000"><?= e(Session::old('description')) ?></textarea></label>
        <label class="field"><span class="field__label"><?= e(t('gallery.tab')) ?></span>
            <select class="input input--select input--full" name="tab"><?php foreach ($shownTabs as $k): ?><option value="<?= e($k) ?>" <?= $k === $sel ? 'selected' : '' ?>><?= e(\Sam\Repo\GalleryCatalogs::label($k)) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span class="field__label"><?= e(t('gallery.image')) ?></span><input class="input input--file" type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp">
            <span class="field__hint"><?= e(t('gallery.image_hint')) ?></span></label>
        <label class="field"><span class="field__label"><?= e(t('gallery.youtube')) ?></span><input class="input" name="youtube" maxlength="200" placeholder="https://youtu.be/…">
            <span class="field__hint"><?= e(t('gallery.youtube_hint')) ?></span></label>
        <button type="submit" class="btn btn--primary"><?= e(t('gallery.publish')) ?></button>
        <p class="sheet-page__back"><a href="/gallery">&larr; <?= e(t('gallery.all')) ?></a></p>
    </form>
</div>
