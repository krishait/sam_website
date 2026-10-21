<?php
use Sam\Repo\InfoPages;

$langNames = ['uk' => 'Українська', 'en' => 'English', 'ru' => 'Русский'];
?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title"><?= e(t('info.admin_title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <form method="post" action="/admin/pages" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('info.admin_hint')) ?></p>
        <?php foreach (InfoPages::PAGES as $page): ?>
            <details class="send-block info-edit" <?= $page === 'rules' ? 'open' : '' ?>>
                <summary class="field__label"><?= e(t('info.' . $page)) ?> · <a href="/info/<?= e($page) ?>" target="_blank" rel="noopener">/info/<?= e($page) ?></a></summary>
                <?php foreach (InfoPages::LANGS as $l): ?>
                    <fieldset class="info-edit__lang">
                        <legend class="field__label"><?= e($langNames[$l]) ?></legend>
                        <label class="field">
                            <span class="field__label"><?= e(t('admin.news_title')) ?></span>
                            <input class="input" name="page[<?= e($page) ?>][<?= e($l) ?>][title]" value="<?= e($pages[$page][$l]['title']) ?>" maxlength="120">
                        </label>
                        <label class="field">
                            <span class="field__label">HTML</span>
                            <textarea class="input input--area info-edit__html" name="page[<?= e($page) ?>][<?= e($l) ?>][html]" rows="10"><?= e($pages[$page][$l]['html']) ?></textarea>
                        </label>
                    </fieldset>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <form method="post" action="/admin/pages/finance" class="card admin-form form" id="finance">
        <?= csrf_field() ?>
        <h2 class="settings-card__title"><?= e(t('finance.title')) ?> · <a href="/finance" target="_blank" rel="noopener">/finance</a></h2>
        <div class="form-grid">
            <?php foreach (['goal_usd' => 'number', 'gc_per_usd' => 'number', 'reserve_usd' => 'number', 'reserve_month' => 'month'] as $k => $type): ?>
                <label class="field">
                    <span class="field__label"><?= e(t('finance.f_' . $k)) ?></span>
                    <input class="input" type="<?= $type ?>" name="<?= $k ?>" value="<?= e((string) $fin[$k]) ?>" required>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="field__hint"><?= e(t('finance.reserve_hint')) ?></p>
        <label class="field">
            <span class="field__label"><?= e(t('finance.f_exclude')) ?></span>
            <input class="input" name="exclude" value="<?= e($fin['exclude']) ?>" maxlength="1000">
        </label>
        <label class="check"><input type="checkbox" name="show_names" value="1" <?= $fin['show_names'] ? 'checked' : '' ?>> <span><?= e(t('finance.f_show_names')) ?></span></label>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
