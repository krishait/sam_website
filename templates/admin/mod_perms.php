<?php
/** Admin → Права модераторів: per-section checkboxes (Sam\Admin\ModPerms). */
use Sam\Admin\ModPerms;
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('modperm.title')) ?></h1>
            <p class="page-sub"><?= e(t('modperm.hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/mod-perms" class="card admin-form form">
        <?= csrf_field() ?>
        <?php foreach (ModPerms::SECTIONS as $key => [$label, , $href]): ?>
            <label class="check"><input type="checkbox" name="perm[<?= e($key) ?>]" value="1" <?= !empty($perms[$key]) ? 'checked' : '' ?>> <span><?= e(t($label)) ?> <small class="muted"><?= e($href) ?></small></span></label>
        <?php endforeach; ?>
        <p class="muted"><?= e(t('modperm.always_admin')) ?></p>
        <p class="muted"><?= e(t('modperm.self_hint')) ?></p>
        <button class="btn btn--primary" type="submit"><?= e(t('settings.save')) ?></button>
    </form>
</div>
