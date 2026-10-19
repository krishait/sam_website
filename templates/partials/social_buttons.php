<?php
use Sam\Auth\Social;

$google = Social::enabled('google');
$telegram = Social::enabled('telegram');
if (!$google && !$telegram) {
    return;
}
?>
<div class="social">
    <p class="social__or"><span><?= e(t('social.or')) ?></span></p>
    <div class="social__buttons">
        <?php if ($google): ?>
            <a class="btn btn--ghost social__btn social__btn--google" href="/auth/google"><span class="social__icon" aria-hidden="true">G</span> Google</a>
        <?php endif; ?>
        <?php if ($telegram): ?>
            <a class="btn btn--ghost social__btn social__btn--telegram" href="/auth/telegram"><span class="social__icon" aria-hidden="true">&#10148;</span> Telegram</a>
        <?php endif; ?>
    </div>
</div>
