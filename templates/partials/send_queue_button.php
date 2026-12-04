<?php
/**
 * «Черга» button of the shop / inventory toolbar and its window (SendQueue). The badge counts stacks still queued or
 * being sent (none: no badge); the window loads GET /inventory/queue when opened and refreshes while anything runs.
 */
if (!\Sam\Domain\SendQueue::enabled() || !\Sam\Auth\Auth::check()) {
    return;
}
$sqActive = \Sam\Domain\SendQueue::activeCount((int) \Sam\Auth\Auth::id());
?>
<button type="button" class="btn btn--ghost btn--sm sendq-btn" data-sendq-open data-active="<?= $sqActive ?>" title="<?= e(t('sendq.title')) ?>">
    &#128230; <span class="sendq-btn__label"><?= e(t('sendq.button')) ?></span>
    <span class="nav__badge" data-sendq-count <?= $sqActive > 0 ? '' : 'hidden' ?>><?= $sqActive ?></span>
</button>
<dialog class="sheet rules-dialog sendq-dialog" id="send-queue" data-sendq-dialog aria-labelledby="sendq-title">
    <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <h2 class="sendq__title" id="sendq-title">&#128230; <?= e(t('sendq.title')) ?></h2>
    <div data-sendq-body><p class="sheet__loading">…</p></div>
    <p class="sendq__more"><a href="/inventory">&#128230; <?= e(t('nav.inventory')) ?> &rarr;</a></p>
</dialog>
