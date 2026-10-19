<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('admin.mail')) ?></h1>
            <p class="page-sub"><?= e(t('admin.mail_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/mail" class="card admin-form form" data-confirm="<?= e(t('admin.sure')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label class="field"><span class="field__label">CharacterId</span><input class="input" name="character" required pattern="[0-9]{1,20}" inputmode="numeric"></label>
            <label class="field"><span class="field__label">itemid</span><input class="input" name="itemid" required pattern="[0-9]{1,10}" inputmode="numeric"></label>
            <label class="field"><span class="field__label"><?= e(t('admin.count')) ?></span><input class="input" type="number" name="count" value="1" min="1" max="1000000" required></label>
            <label class="field"><span class="field__label"><?= e(t('admin.mail_title')) ?></span><input class="input" name="mail_title" value="Sword and Magic" maxlength="60"></label>
        </div>
        <label class="field"><span class="field__label"><?= e(t('admin.mail_text')) ?></span><input class="input" name="mail_text" value="Gift from the administration" maxlength="300"></label>
        <button type="submit" class="btn btn--primary"><?= e(t('admin.mail_send')) ?></button>
    </form>
</div>
