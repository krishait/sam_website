<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('admin.audit')) ?></h1>
            <p class="page-sub"><?= e(t('admin.audit_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?= \Sam\Core\View::partial('admin_audit', ['rows' => $rows]) ?>
</div>
