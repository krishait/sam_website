<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e($guide['id'] ? t('guides.edit') : t('guides.new')) ?></h1>
        <a class="btn btn--ghost btn--sm" href="/admin/guides">&larr; <?= e(t('guides.title')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/guides/save" class="card admin-form form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $guide['id'] ?>">
        <label class="field">
            <span class="field__label"><?= e(t('admin.news_title')) ?></span>
            <input class="input" name="title" value="<?= e($guide['title']) ?>" maxlength="255" required>
        </label>
        <label class="field">
            <span class="field__label"><?= e(t('admin.news_body')) ?></span>
            <span class="editor-bar" data-editor-bar>
                <button type="button" data-wrap="strong">B</button><button type="button" data-wrap="em"><i>I</i></button>
                <button type="button" data-wrap="h2">H2</button><button type="button" data-wrap="p">¶</button>
                <button type="button" data-wrap="li">• </button><button type="button" data-link>link</button>
            </span>
            <textarea class="input input--area" name="content" rows="16" required data-editor><?= e($guide['content']) ?></textarea>
            <span class="field__hint"><?= e(t('admin.news_hint')) ?></span>
        </label>
        <div class="admin-row">
            <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
            <button type="button" class="btn btn--ghost" data-preview><?= e(t('admin.preview')) ?></button>
        </div>
        <div class="card article prose preview" data-preview-box hidden></div>
        <?php if ($guide['id']): ?><p class="sheet-page__back"><a href="/guides/<?= (int) $guide['id'] ?>" target="_blank"><?= e(t('admin.view')) ?> &rarr;</a></p><?php endif; ?>
    </form>
</div>
