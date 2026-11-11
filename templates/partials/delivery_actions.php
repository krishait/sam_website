<?php
/**
 * Admin → player → item operations, one send to a character: what was done with it (re-sent / returned / Повторна
 * видача) or the two buttons. $r: the row, $uid: the player, $state: DeliveryActions::states() entry, $filter / $page.
 */
$key = ($r['archived'] ? 'tlh:' : 'tl:') . (int) $r['id'];
$a = $state['action'] ?? null;
$note = (string) ($r['server_response'] ?? '');
$by = static fn (array $a): \Sam\Core\Html => new \Sam\Core\Html(t_html('admin.delivery_by', ['admin' => (string) $a['admin'], 't' => ltime((string) $a['updated_at'], 'd.m.Y H:i')]));
$button = static function (string $do, string $label, string $confirm, string $class) use ($key, $uid, $filter, $page): string {
    return '<form method="post" action="/admin/users/' . $uid . '/delivery" class="inline-form" data-confirm="' . e($confirm) . '">' . csrf_field()
        . '<input type="hidden" name="key" value="' . e($key) . '"><input type="hidden" name="do" value="' . $do . '">'
        . '<input type="hidden" name="tx_action" value="' . e((string) ($filter['action'] ?? '')) . '"><input type="hidden" name="tx_page" value="' . (int) $page . '">'
        . '<button type="submit" class="btn ' . $class . ' btn--sm">' . e($label) . '</button></form>';
};
if (!empty($state['resent'])) {
    echo '<span class="badge">' . e(t('admin.delivery_st_resend_tool')) . '</span>';
    return;
}
if ($a !== null && $a['status'] !== 'failed') {
    echo match ($a['status']) {
        'ok' => '<span class="badge badge--ok">&#10004; ' . e(t('admin.delivery_st_resent', ['n' => (int) $a['done_qty']])) . '</span>',
        'returned' => '<span class="badge">&#8617; ' . e(t('admin.delivery_st_returned', ['n' => (int) $a['quantity'] - (int) $a['done_qty']])) . '</span>',
        'uncertain' => '<span class="badge badge--warn">? ' . e(t('admin.delivery_st_uncertain')) . '</span>',
        default => '<span class="badge badge--warn">&hellip; ' . e(t('admin.delivery_st_sending')) . '</span>',
    } . '<br><small class="muted">' . e($by($a)) . '</small>';
    return;
}
// Nothing reached the game (quantity 0: the items went back at once), or Admin → Deliveries already returned it.
if ((int) $r['quantity'] < 1 || str_starts_with($note, 'returned')) {
    return;
}
if ($a !== null) { // a failed re-send: the rest can be tried again or returned
    echo '<span class="badge badge--warn">&#10007; ' . e(t('admin.delivery_st_failed', ['n' => (int) $a['done_qty'], 'total' => (int) $a['quantity']])) . '</span><br><small class="muted">'
        . $by($a) . ' · ' . e(mb_substr((string) $a['response'], 0, 60)) . '</small><br>';
}
$qty = $a !== null ? (int) $a['quantity'] - (int) $a['done_qty'] : (int) $r['quantity'];
echo '<span class="tx-actions__buttons">'
    . $button('resend', t('admin.delivery_resend'), t('admin.delivery_resend_confirm', ['n' => $qty, 'item' => (string) $r['item_name'], 'char' => (string) $r['character_id']]), 'btn--primary')
    . $button('return', t('admin.delivery_return'), t('admin.delivery_return_confirm', ['n' => $qty, 'item' => (string) $r['item_name']]), 'btn--ghost')
    . '</span>';
