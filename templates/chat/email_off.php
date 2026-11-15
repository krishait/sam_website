<?php /** /chat/email-off/{token}: turn off the chat letters from the link in a letter (no sign-in). */ ?>
<div class="container store">
    <section class="card admin-box chatmail-off">
        <h1 class="page-title">&#9993; <?= e(t('chatmail.off_title')) ?></h1>
        <?php if ((int) $p['enabled'] === 1): ?>
            <p><?= e(t('chatmail.off_text', ['name' => $p['username']])) ?></p>
            <form method="post" action="/chat/email-off/<?= e($token) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn--primary"><?= e(t('chatmail.off_btn')) ?></button>
            </form>
        <?php else: ?>
            <p><?= e(t('chatmail.off_done')) ?></p>
        <?php endif; ?>
        <p class="field__hint"><?= e(t('chatmail.off_hint')) ?> <a href="/settings#profile"><?= e(t('nav.settings')) ?></a></p>
    </section>
</div>