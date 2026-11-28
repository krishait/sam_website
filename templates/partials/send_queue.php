<?php
/** Inventory → «Черга відправки» (SendQueue): the account's queued / sent stacks. Also returned by GET /inventory/queue. */
$rows = $rows ?? [];
$badge = ['queued' => '', 'sending' => 'badge--warn', 'done' => 'badge--ok', 'partial' => 'badge--warn', 'full' => 'badge--danger',
    'failed' => 'badge--danger', 'check' => 'badge--warn', 'cancelled' => ''];
// Why a row stopped: its own text, else the shop error of the same key (wrong_server, character_gone ...).
$noteText = static function (string $n): string {
    foreach (['sendq.note_', 'shop.err_'] as $p) {
        if (($t = t($p . $n)) !== $p . $n) {
            return $t;
        }
    }
    return $n;
};
?>
<?php if ($rows): ?>
    <ul class="sendq__list">
        <?php foreach ($rows as $r): $st = (string) $r['status']; ?>
            <li class="sendq__row sendq__row--<?= e($st) ?>">
                <span class="sendq__item"><?= e($r['name']) ?> <span class="muted">&times;<?= e(number((int) $r['qty'])) ?></span></span>
                <span class="sendq__to muted">&rarr; <?= e($r['to_name']) ?></span>
                <span class="badge <?= $badge[$st] ?? '' ?>" title="<?= e($r['note'] !== '' ? $noteText((string) $r['note']) : '') ?>"><?= e(t('sendq.st_' . $st, ['n' => number((int) $r['sent'])])) ?></span>
                <?php if ($st === 'queued'): ?>
                    <form method="post" action="/inventory/queue/cancel" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('sendq.cancel')) ?></button></form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <p class="muted"><?= e(t('sendq.empty')) ?></p>
<?php endif; ?>
