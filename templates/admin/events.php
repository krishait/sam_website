<?php
/** Admin → Події: the list of scheduled events and the form for a new one or the one being edited. */
use Sam\Controller\BattlePassController;
use Sam\Domain\Events;
use Sam\Repo\ShopRepo;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
// The form: what was just sent (when it had errors), else the event being edited, else a new one (tomorrow 18:00 - 23:59).
if (is_array($form)) {
    $v = $form;
} elseif ($edit !== null) {
    $v = ['id' => $edit['id'], 'type' => $edit['type'], 'title_uk' => $edit['title_uk'], 'title_en' => $edit['title_en'], 'title_ru' => $edit['title_ru'],
        'starts_at' => date('Y-m-d\TH:i', $edit['start']), 'ends_at' => date('Y-m-d\TH:i', $edit['end']), 'enabled' => (int) $edit['enabled'],
        'categories' => $edit['params']['categories'],
        'prizes' => array_map(static fn ($p) => ['item' => isset($p['item']) ? ($itemLabel[(int) $p['item']] ?? (string) $p['item']) : ''] + $p, $edit['params']['prizes'])];
    // The other types' fields get the new-event defaults (switching the type then starts from sane values).
    $v += match ($edit['type']) {
        'xp' => ['mult' => $edit['params']['mult']],
        'discount' => ['percent' => $edit['params']['percent']],
        default => ['limit' => $edit['params']['limit'], 'price' => $edit['params']['price']],
    } + ['mult' => 2, 'percent' => 20, 'limit' => 1, 'price' => 0];
} else {
    $v = ['type' => 'xp', 'starts_at' => date('Y-m-d\T18:00', strtotime('+1 day')), 'ends_at' => date('Y-m-d\T23:59', strtotime('+1 day')), 'enabled' => 1, 'mult' => 2, 'percent' => 20, 'limit' => 1, 'price' => 0];
}
$v += ['id' => 0, 'title_uk' => '', 'title_en' => '', 'title_ru' => '', 'categories' => [], 'prizes' => [], 'mult' => '', 'percent' => '', 'limit' => '', 'price' => 0, 'enabled' => 0];
$now = time();
$status = static fn (array $e) => !(int) $e['enabled'] ? 'off' : ($e['end'] <= $now ? 'over' : ($e['start'] > $now ? 'soon' : 'live'));
$describe = static function (array $e): string {
    $p = $e['params'];
    return match ($e['type']) {
        'xp' => t('event.xp_short', ['m' => rtrim(rtrim(number_format((float) $p['mult'], 2, '.', ''), '0'), '.')]),
        'discount' => t('event.discount_short', ['n' => (int) $p['percent']]) . ($p['categories'] ? ' (' . implode(', ', array_map(static fn ($c) => t('category.' . $c), $p['categories'])) . ')' : ''),
        'case' => t('event.case_short', ['n' => (int) $p['limit'], 'price' => (int) $p['price'] > 0 ? number((int) $p['price']) . ' G-Coins' : t('shop.free')])
            . ': ' . implode(', ', array_map(static fn ($c) => BattlePassController::rewardLabel($c['prize']) . ' ' . $c['chance'] . '%', Events::chances($e))),
        default => '',
    };
};
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('event.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('event.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('event.not_ready')) ?></span></div>
    <?php else: ?>
        <?php if ($events): ?>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('event.title_field')) ?></th><th><?= e(t('event.type')) ?></th><th><?= e(t('event.period')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($events as $e): $st = $status($e); ?>
                    <tr>
                        <td><strong><?= e($e['title_uk']) ?></strong><br><small class="muted"><?= e($describe($e)) ?><?php if ($e['type'] === 'case' && $e['opens']['n'] > 0): ?> · <?= e(t('event.opened', ['n' => number((int) $e['opens']['n']), 'u' => number((int) $e['opens']['users']), 'paid' => number((int) $e['opens']['paid'])])) ?><?php endif; ?></small></td>
                        <td><?= e(t('event.t_' . $e['type'])) ?></td>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', $e['start'])) ?> &ndash;<br><?= e(date('d.m.Y H:i', $e['end'])) ?></td>
                        <td><span class="badge <?= $st === 'live' ? 'badge--ok' : '' ?>"><?= e(t('event.st_' . $st)) ?></span></td>
                        <td class="nowrap">
                            <a class="btn btn--ghost btn--sm" href="/admin/events?edit=<?= (int) $e['id'] ?>#form"><?= e(t('event.edit')) ?></a>
                            <form method="post" action="/admin/events/delete" class="inline-form" data-confirm="<?= e(t('event.delete_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $e['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('event.delete')) ?></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php else: ?>
            <div class="empty card"><p><?= e(t('event.none')) ?></p></div>
        <?php endif; ?>

        <h2 class="page-title page-title--sub" id="form"><?= e((int) $v['id'] > 0 ? t('event.edit') . ' #' . (int) $v['id'] : t('event.new')) ?></h2>
        <form method="post" action="/admin/events/save" class="card admin-form form" data-event-form>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= (int) $v['enabled'] ? 'checked' : '' ?>> <span><?= e(t('event.enabled')) ?></span></label>
            <div class="form-grid">
                <label class="field"><span class="field__label"><?= e(t('event.type')) ?></span>
                    <select class="input input--select input--full" name="type" data-event-type><?php foreach (Events::TYPES as $t): ?><option value="<?= $t ?>" <?= $v['type'] === $t ? 'selected' : '' ?>><?= e(t('event.t_' . $t)) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span class="field__label"><?= e(t('event.starts')) ?></span><input class="input" type="datetime-local" name="starts_at" value="<?= e((string) $v['starts_at']) ?>" required></label>
                <label class="field"><span class="field__label"><?= e(t('event.ends')) ?></span><input class="input" type="datetime-local" name="ends_at" value="<?= e((string) $v['ends_at']) ?>" required></label>
            </div>
            <div class="form-grid">
                <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                    <label class="field"><span class="field__label"><?= e(t('event.title_field')) ?> (<?= $lbl ?>)</span><input class="input" type="text" name="title_<?= $l ?>" value="<?= e((string) $v['title_' . $l]) ?>" maxlength="100" <?= $l === 'uk' ? 'required' : 'placeholder="' . e(t('event.title_fallback')) . '"' ?>></label>
                <?php endforeach; ?>
            </div>

            <fieldset class="field event-params" data-event-params="xp"><legend class="field__label"><?= e(t('event.t_xp')) ?></legend>
                <label class="field"><span class="field__label"><?= e(t('event.mult')) ?></span><input class="input" type="number" name="mult" step="0.1" min="1.1" max="<?= Events::MAX_XP ?>" value="<?= e((string) $v['mult']) ?>"></label>
                <p class="field__hint"><?= e(t('event.mult_hint')) ?></p>
            </fieldset>

            <fieldset class="field event-params" data-event-params="discount"><legend class="field__label"><?= e(t('event.t_discount')) ?></legend>
                <label class="field"><span class="field__label"><?= e(t('event.percent', ['max' => ShopRepo::MAX_DISCOUNT])) ?></span><input class="input" type="number" name="percent" min="1" max="<?= ShopRepo::MAX_DISCOUNT ?>" value="<?= e((string) $v['percent']) ?>"></label>
                <div class="event-cats"><?php foreach (array_diff(ShopRepo::CATEGORIES, ['test', 'siteitem']) as $c): ?><label class="check"><input type="checkbox" name="categories[]" value="<?= $c ?>" <?= in_array($c, (array) $v['categories'], true) ? 'checked' : '' ?>> <span><?= e(t('category.' . $c)) ?></span></label><?php endforeach; ?></div>
                <p class="field__hint"><?= e(t('event.discount_hint')) ?></p>
            </fieldset>

            <fieldset class="field event-params" data-event-params="case"><legend class="field__label"><?= e(t('event.t_case')) ?></legend>
                <div class="form-grid">
                    <label class="field"><span class="field__label"><?= e(t('event.limit')) ?></span><input class="input" type="number" name="limit" min="1" max="100" value="<?= e((string) $v['limit']) ?>"></label>
                    <label class="field"><span class="field__label"><?= e(t('event.price')) ?></span><input class="input" type="number" name="price" min="0" value="<?= e((string) $v['price']) ?>"></label>
                </div>
                <div class="bp-edit" role="table">
                    <?php for ($k = 0; $k < Events::MAX_PRIZES; $k++): $r = $v['prizes'][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                        <div class="bp-edit__reward event-prize">
                            <select class="input input--select" name="prizes[<?= $k ?>][type]" aria-label="<?= e(t('event.prize_n', ['n' => $k + 1])) ?>"><?php foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                            <input class="input" type="number" min="1" name="prizes[<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                            <input class="input" type="text" name="prizes[<?= $k ?>][item]" value="<?= e((string) ($r['item'] ?? '')) ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="event-items" autocomplete="off">
                            <input class="input" type="number" min="1" name="prizes[<?= $k ?>][weight]" value="<?= e((string) ($r['weight'] ?? '')) ?>" placeholder="<?= e(t('event.weight')) ?>">
                        </div>
                    <?php endfor; ?>
                </div>
                <p class="field__hint"><?= e(t('event.case_hint')) ?></p>
            </fieldset>
            <datalist id="event-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
            <p class="field__hint"><?= e(t('event.time_hint')) ?></p>
            <div class="event-actions">
                <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
                <?php if ((int) $v['id'] > 0): ?><a class="btn btn--ghost" href="/admin/events"><?= e(t('event.new')) ?></a><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
