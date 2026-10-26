<?php
use Sam\Admin\CharacterMail;

$c = $character ?? null;
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('admin.mail')) ?></h1>
            <p class="page-sub"><?= e(t('admin.mail_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$itemsBuilt): ?>
        <div class="alert alert--warn"><span><?= e(t('admin.items_not_built')) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/mail" class="card admin-form form send-form" data-send-form data-confirm="<?= e(t('admin.sure')) ?>">
        <?= csrf_field() ?>

        <fieldset class="send-block">
            <legend class="field__label">1. <?= e(t('admin.send_to')) ?></legend>
            <div class="send-pick" data-char-picker>
                <div class="form--inline">
                    <select class="input input--select" data-char-server aria-label="<?= e(t('promo.server')) ?>">
                        <option value="0"><?= e(t('admin.all_servers')) ?></option>
                        <?php foreach ($servers as $n => $name): ?><option value="<?= (int) $n ?>"><?= e($name) ?></option><?php endforeach; ?>
                    </select>
                    <input class="input" type="search" placeholder="<?= e(t('admin.char_search')) ?>" data-char-search autocomplete="off">
                </div>
                <ul class="pick-list" data-char-results hidden></ul>
            </div>
            <label class="field"><span class="field__label">CharacterId</span>
                <input class="input" name="character" required pattern="[0-9]{1,20}" inputmode="numeric" value="<?= e($c['CharacterId'] ?? '') ?>" data-char-id></label>
            <input type="hidden" name="server" value="<?= (int) ($c['ServerClusterId'] ?? 0) ?>" data-char-cluster>
            <p class="send-target" data-char-label <?= $c ? '' : 'hidden' ?>>
                <?php if ($c): ?>
                    <strong><?= e($c['HostPlayerName']) ?></strong> · <?= e(t('cabinet.level')) ?> <?= e($c['HostPlayerLevel']) ?> · <?= e($servers[(int) $c['ServerClusterId']] ?? $c['ServerName']) ?><?php if ($c['username']): ?> · @<?= e($c['username']) ?><?php endif; ?>
                <?php endif; ?>
            </p>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label">2. <?= e(t('admin.send_items')) ?> (<?= e(t('admin.up_to', ['n' => CharacterMail::MAX_ITEMS])) ?>)</legend>
            <div class="send-pick" data-item-picker>
                <input class="input" type="search" placeholder="<?= e(t('admin.item_search_game')) ?>" data-item-search autocomplete="off">
                <ul class="pick-list pick-list--items" data-item-results hidden></ul>
            </div>
            <div class="send-items" data-item-rows>
                <div class="send-item" data-item-row>
                    <span class="item__icon item__icon--sm"><img src="/assets/items/default.png" alt="" width="40" height="40" data-row-icon></span>
                    <span class="send-item__name" data-row-name>—</span>
                    <label class="send-item__field"><span class="field__hint">itemid</span><input class="input" name="items[0][id]" pattern="[0-9]{1,10}" inputmode="numeric" data-row-id></label>
                    <label class="send-item__field"><span class="field__hint"><?= e(t('admin.count')) ?></span><input class="input" type="number" name="items[0][count]" value="1" min="1" max="1000000" data-row-count></label>
                    <button type="button" class="btn btn--ghost btn--sm" data-row-remove aria-label="<?= e(t('admin.delete')) ?>">&times;</button>
                </div>
            </div>
            <p class="field__hint"><?= e(t('admin.send_items_hint')) ?></p>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label">3. <?= e(t('admin.send_currency')) ?></legend>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('promo.gold')) ?></span><input class="input" type="number" name="money" value="0" min="0" max="2000000000"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.diamonds')) ?></span><input class="input" type="number" name="cash" value="0" min="0" max="100000000"></label>
                <label class="field"><span class="field__label"><?= e(t('promo.bound_diamonds')) ?></span><input class="input" type="number" name="bindcash" value="0" min="0" max="100000000"></label>
            </div>
        </fieldset>

        <fieldset class="send-block">
            <legend class="field__label">4. <?= e(t('admin.send_letter')) ?></legend>
            <label class="field"><span class="field__label"><?= e(t('admin.mail_title')) ?></span><input class="input" name="mail_title" value="Sword and Magic" maxlength="60"></label>
            <label class="field"><span class="field__label"><?= e(t('admin.mail_text')) ?></span><input class="input" name="mail_text" value="Gift from the administration" maxlength="300"></label>
        </fieldset>

        <label class="check"><input type="checkbox" name="confirm" value="1" required> <span><?= e(t('admin.send_confirm')) ?></span></label>
        <button type="submit" class="btn btn--primary"><?= e(t('admin.mail_send')) ?></button>
    </form>

    <template data-item-row-template>
        <div class="send-item" data-item-row>
            <span class="item__icon item__icon--sm"><img src="/assets/items/default.png" alt="" width="40" height="40" data-row-icon></span>
            <span class="send-item__name" data-row-name>—</span>
            <label class="send-item__field"><span class="field__hint">itemid</span><input class="input" pattern="[0-9]{1,10}" inputmode="numeric" data-row-id></label>
            <label class="send-item__field"><span class="field__hint"><?= e(t('admin.count')) ?></span><input class="input" type="number" value="1" min="1" max="1000000" data-row-count></label>
            <button type="button" class="btn btn--ghost btn--sm" data-row-remove aria-label="<?= e(t('admin.delete')) ?>">&times;</button>
        </div>
    </template>
</div>
