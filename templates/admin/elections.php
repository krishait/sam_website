<?php
/** Admin → Вибори модераторів: the elections and the form for a new one or the one being edited. */
// The form: what was just sent (when it had errors), else the election being edited, else a new one (applications for a
// week from tomorrow, voting the 5 days after).
if (is_array($form)) {
    $v = $form;
} elseif ($edit !== null) {
    $v = $edit;
    foreach (['apply_from' => 'apply_start', 'apply_until' => 'apply_end', 'vote_from' => 'vote_start', 'vote_until' => 'vote_end'] as $k => $ts) {
        $v[$k] = date('Y-m-d\TH:i', $edit[$ts]);
    }
} else {
    $start = strtotime('tomorrow 10:00');
    $v = ['enabled' => 1, 'seats' => 2, 'apply_days' => 30, 'apply_level' => 50, 'vote_days' => 7, 'vote_level' => 30,
        'apply_from' => date('Y-m-d\TH:i', $start), 'apply_until' => date('Y-m-d\TH:i', $start + 7 * 86400),
        'vote_from' => date('Y-m-d\TH:i', $start + 7 * 86400), 'vote_until' => date('Y-m-d\TH:i', $start + 12 * 86400)];
}
$v += ['id' => 0, 'enabled' => 0, 'title_uk' => '', 'title_en' => '', 'title_ru' => '', 'text_uk' => '', 'text_en' => '', 'text_ru' => '',
    'seats' => '', 'apply_days' => '', 'apply_level' => '', 'vote_days' => '', 'vote_level' => ''];
$phase = static fn (array $el) => !(int) $el['enabled'] ? t('event.st_off')
    : t('elect.phase_' . ($el['phase'] === 'open' ? ($el['phase_vote'] === 'open' ? 'vote' : ($el['phase_apply'] === 'open' ? 'apply' : 'wait')) : $el['phase']));
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('elect.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('elect.admin_hint')) ?> <a href="/elections"><?= e(t('elect.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('elect.not_ready')) ?></span></div>
    <?php else: ?>
        <?php if ($elections): ?>
            <div class="card table-card"><table class="table table--compact">
                <thead><tr><th><?= e(t('elect.title_field')) ?></th><th><?= e(t('elect.applications')) ?></th><th><?= e(t('elect.voting')) ?></th><th><?= e(t('admin.delivery_state')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($elections as $el): ?>
                    <tr>
                        <td><a href="/admin/elections/<?= (int) $el['id'] ?>"><strong><?= e($el['title_uk']) ?></strong></a><br><small class="muted"><?= e(t('elect.seats_n', ['n' => (int) $el['seats']])) ?> · <?= e(t('elect.candidates_n', ['n' => (int) $el['candidates']])) ?><?= (int) $el['pending'] > 0 ? ' · ' . e(t('elect.pending_n', ['n' => (int) $el['pending']])) : '' ?> · <?= e(t('art.votes_n', ['n' => (int) $el['votes']])) ?></small></td>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', $el['apply_start'])) ?> &ndash;<br><?= e(date('d.m.Y H:i', $el['apply_end'])) ?></td>
                        <td class="nowrap"><?= e(date('d.m.Y H:i', $el['vote_start'])) ?> &ndash;<br><?= e(date('d.m.Y H:i', $el['vote_end'])) ?></td>
                        <td><span class="badge <?= $el['enabled'] && $el['phase'] === 'open' ? 'badge--ok' : '' ?>"><?= e($phase($el)) ?></span></td>
                        <td class="nowrap">
                            <a class="btn btn--ghost btn--sm" href="/admin/elections/<?= (int) $el['id'] ?>"><?= e(t('elect.manage')) ?></a>
                            <a class="btn btn--ghost btn--sm" href="/admin/elections?edit=<?= (int) $el['id'] ?>#form"><?= e(t('event.edit')) ?></a>
                            <form method="post" action="/admin/elections/delete" class="inline-form" data-confirm="<?= e(t('elect.delete_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $el['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('event.delete')) ?></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php else: ?>
            <div class="empty card"><p><?= e(t('elect.none')) ?></p></div>
        <?php endif; ?>

        <h2 class="page-title page-title--sub" id="form"><?= e((int) $v['id'] > 0 ? t('event.edit') . ' #' . (int) $v['id'] : t('elect.new')) ?></h2>
        <form method="post" action="/admin/elections/save" class="card admin-form form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
            <label class="check"><input type="checkbox" name="enabled" value="1" <?= (int) $v['enabled'] ? 'checked' : '' ?>> <span><?= e(t('elect.enabled')) ?></span></label>
            <div class="form-grid">
                <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                    <label class="field"><span class="field__label"><?= e(t('elect.title_field')) ?> (<?= $lbl ?>)</span><input class="input" type="text" name="title_<?= $l ?>" value="<?= e((string) $v['title_' . $l]) ?>" maxlength="120" <?= $l === 'uk' ? 'required' : 'placeholder="' . e(t('event.title_fallback')) . '"' ?>></label>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lbl): ?>
                    <label class="field"><span class="field__label"><?= e(t('elect.text_field')) ?> (<?= $lbl ?>)</span><textarea class="input" name="text_<?= $l ?>" rows="5" maxlength="5000"><?= e((string) $v['text_' . $l]) ?></textarea></label>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <?php foreach (['apply_from', 'apply_until', 'vote_from', 'vote_until'] as $k): ?>
                    <label class="field"><span class="field__label"><?= e(t('elect.' . $k)) ?></span><input class="input" type="datetime-local" name="<?= $k ?>" value="<?= e((string) ($v[$k] ?? '')) ?>" required></label>
                <?php endforeach; ?>
            </div>
            <div class="form-grid">
                <?php foreach (['seats' => [1, 20], 'apply_days' => [0, 3650], 'apply_level' => [0, 200], 'vote_days' => [0, 3650], 'vote_level' => [0, 200]] as $k => [$min, $max]): ?>
                    <label class="field"><span class="field__label"><?= e(t('elect.' . $k)) ?></span><input class="input" type="number" name="<?= $k ?>" min="<?= $min ?>" max="<?= $max ?>" value="<?= e((string) $v[$k]) ?>" required></label>
                <?php endforeach; ?>
            </div>
            <p class="field__hint"><?= e(t('elect.admin_rules')) ?></p>
            <div class="event-actions">
                <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
                <?php if ((int) $v['id'] > 0): ?><a class="btn btn--ghost" href="/admin/elections"><?= e(t('elect.new')) ?></a><?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
