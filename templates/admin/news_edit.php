<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title"><?= e($post['id'] ? t('admin.news_edit') : t('admin.news_new')) ?></h1>
        <a class="btn btn--ghost btn--sm" href="/admin/news">&larr; <?= e(t('admin.news')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/news/save" class="card admin-form form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
        <label class="field">
            <span class="field__label"><?= e(t('admin.news_title')) ?></span>
            <input class="input" name="title" value="<?= e($post['title']) ?>" maxlength="255" required>
        </label>
        <label class="field">
            <span class="field__label"><?= e(t('admin.news_body')) ?></span>
            <span class="editor-bar" data-editor-bar>
                <button type="button" data-wrap="strong">B</button><button type="button" data-wrap="em"><i>I</i></button>
                <button type="button" data-wrap="h2">H2</button><button type="button" data-wrap="p">¶</button>
                <button type="button" data-wrap="li">• </button><button type="button" data-link>link</button>
            </span>
            <textarea class="input input--area" name="content" rows="16" required data-editor><?= e($post['content']) ?></textarea>
            <span class="field__hint"><?= e(t('admin.news_hint')) ?></span>
        </label>
        <div class="admin-row">
            <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
            <button type="button" class="btn btn--ghost" data-preview><?= e(t('admin.preview')) ?></button>
        </div>
        <div class="card article prose preview" data-preview-box hidden></div>
    </form>
</div>
