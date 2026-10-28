<?php
/** Admin → Конкурси робіт: the contests and the form for a new one or the one being edited. */
use Sam\Domain\ArtContests;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
// The form: what was just sent (when it had errors), else the contest being edited, else a new one (submissions for a
// week from tomorrow, voting the 3 days after).
if (is_array($form)) {
    $v = $form;
} elseif ($edit !== null) {
    $v = $edit;
    foreach (['submit_from' => 'submit_start', 'submit_until' => 'submit_end', 'vote_from' => 'vote_start', 'vote_until' => 'vote_end'] as $k => $ts) {
        $v[$k] = date('Y-m-d\TH:i', $edit[$ts]);
    }
    foreach ($edit['prizes'] as $place => $rewards) {
        $v['prizes'][$place] = array_map(static fn ($r) => ['item' => isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : ''] + $r, $rewards);
    }
} else {
    $start = strtotime('tomorrow 10:00');
    $v = ['enabled' => 1, 'submit_from' => date('Y-m-d\TH:i', $start), 'submit_until' => date('Y-m-d\TH:i', $start + 7 * 86400),
        'vote_from' => date('Y-m-d\TH:i', $start + 7 * 86400), 'vote_until' => date('Y-m-d\TH:i', $start + 10 * 86400)];
}
$v += ['id' => 0, 'enabled' => 0, 'prizes' => [], 'title_uk' => '', 'title_en' => '', 'title_ru' => '', 'text_uk' => '', 'text_en' => '', 'text_ru' => ''];
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('art.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('art.admin_hint')) ?> <a href="/art-contests"><?= e(t('art.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('art.not_ready')) ?></span></div>
    <?php else: ?>
        <?php if ($contests): ?>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('art.title_field')) ?></th><th><?= e(t('art.submissions')) ?></th><th><?= e(t('art.voting')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($contests as $c): ?>
                    <tr>
                        <td><a href="/admin/art-contests/<?= (int) $c['id'] ?>"><strong><?= e($c['title_uk']) ?></strong></a><br><small class="muted"><?= e(t('art.entries_n', ['n' => (int) $c['entries']])) ?> · <?= e(t('art.votes_n', ['n' => (int) $c['votes']])) ?></small></td>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', $c['submit_start'])) ?> &ndash;<br><?= e(date('d.m.Y H:i', $c['submit_end'])) ?></td>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', $c['vote_start'])) ?> &ndash;<br><?= e(date('d.m.Y H:i', $c['vote_end'])) ?></td>
                        <td><span class="badge <?= $c['enabled'] && $c['phase'] === 'open' ? 'badge--ok' : '' ?>"><?= e(!(int) $c['enabled'] ? t('event.st_off') : t('art.phase_' . ($c['phase'] === 'open' ? ($c['phase_vote'] === 'open' ? 'vote' : 'submit') : $c['phase']))) ?></span></td>
                        <td class="nowrap">
                            <a class="btn btn--ghost btn--sm" href="/admin/art-contests/<?= (int) $c['id'] ?>"><?= e(t('art.entries')) ?></a>
                            <a class="btn btn--ghost btn--sm" href="/admin/art-contests?edit=<?= (int) $c['id'] ?>#form"><?= e(t('event.edit')) ?></a>
                            <form method="post" action="/admin/art-contests/delete" class="inline-form" data-confirm="<?= e(t('art.delete_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('event.delete')) ?></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php else: ?>
            <div class="empty card"><p><?= e(t('art.none')) ?></p></div>
        <?php endif; ?>

        <h2 class="page-title page-title--sub" id="form"><?= e((int) $v['id'] > 0 ? t('event.edit') . ' #' . (int) $v['id'] : t('art.new')) ?></h2>
        <form method="post" action="/admin/art-contests/save" class="card admin-form form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= (int) $v['enabled'] ? 'checked' : '' ?>> <span><?= e(t('art.enabled')) ?></span></label>
            <div class="form-grid">
                <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                    <label class="field"><span class="field__label"><?= e(t('art.title_field')) ?> (<?= $lbl ?>)</span><input class="input" type="text" name="title_<?= $l ?>" value="<?= e((string) $v['title_' . $l]) ?>" maxlength="120" <?= $l === 'uk' ? 'required' : 'placeholder="' . e(t('event.title_fallback')) . '"' ?>></label>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                    <label class="field"><span class="field__label"><?= e(t('art.text_field')) ?> (<?= $lbl ?>)</span><textarea class="input" name="text_<?= $l ?>" rows="5" maxlength="5000"><?= e((string) $v['text_' . $l]) ?></textarea></label>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <?php foreach (['submit_from', 'submit_until', 'vote_from', 'vote_until'] as $k): ?>
                    <label class="field"><span class="field__label"><?= e(t('art.' . $k)) ?></span><input class="input" type="datetime-local" name="<?= $k ?>" value="<?= e((string) ($v[$k] ?? '')) ?>" required></label>
                <?php endforeach; ?>
            </div>
            <div class="bp-edit" role="table">
                <?php for ($place = 1; $place <= ArtContests::PLACES; $place++): ?>
                    <div class="bp-edit__row ref-edit__row" role="row">
                        <strong><?= e(t('art.place_n', ['n' => $place])) ?></strong>
                        <?php for ($k = 0; $k < ArtContests::MAX_REWARDS; $k++): $r = $v['prizes'][$place][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                            <div class="bp-edit__reward">
                                <select class="input input--select" name="prizes[<?= $place ?>][<?= $k ?>][type]" aria-label="<?= e(t('art.place_n', ['n' => $place])) ?>"><?php foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                                <input class="input" type="number" min="1" name="prizes[<?= $place ?>][<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                                <input class="input" type="text" name="prizes[<?= $place ?>][<?= $k ?>][item]" value="<?= e((string) ($r['item'] ?? '')) ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="art-items" autocomplete="off">
                            </div>
                        <?php endfor; ?>
                    </div>
                <?php endfor; ?>
            </div>
            <datalist id="art-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
            <p class="field__hint"><?= e(t('art.admin_rules', ['mb' => intdiv(ArtContests::MAX_BYTES, 1024 * 1024)])) ?></p>
            <div class="event-actions">
                <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
                <?php if ((int) $v['id'] > 0): ?><a class="btn btn--ghost" href="/admin/art-contests"><?= e(t('art.new')) ?></a><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
