<?php
/** Admin → Нагороди за рейтинг: on/off, per rating board the place tiers with their rewards, last week's winners. */
use Sam\Core\Config;
use Sam\Domain\RatingRewards;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $name, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('rrew.reward')) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="rrew-items" autocomplete="off">'
        . '</div>';
};
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('rrew.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('rrew.admin_hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('rrew.not_ready')) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/rating-rewards" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('rrew.on')) ?></span></label>
        <?php foreach ($settings['boards'] as $board => $b): ?>
            <fieldset class="send-block rrew-edit">
                <legend class="field__label"><label class="check"><input type="checkbox" name="boards[<?= $board ?>][on]" value="1" <?= $b['on'] ? 'checked' : '' ?>> <span><?= e(RatingRewards::boardName($board)) ?></span></label></legend>
                <?php for ($i = 0; $i < RatingRewards::MAX_TIERS; $i++): $tier = $b['tiers'][$i] ?? null; ?>
                    <div class="rrew-edit__row">
                        <label class="field rrew-edit__to"><span class="field__label"><?= e(t('rrew.to')) ?></span>
                            <input class="input" type="number" min="1" max="<?= RatingRewards::MAX_PLACE ?>" name="boards[<?= $board ?>][tiers][<?= $i ?>][to]" value="<?= e((string) ($tier['to'] ?? '')) ?>"></label>
                        <?php for ($k = 0; $k < RatingRewards::MAX_REWARDS; $k++): ?>
                            <?= $rewardFields("boards[$board][tiers][$i][rewards][$k]", $tier['rewards'][$k] ?? null) ?>
                        <?php endfor; ?>
                    </div>
                <?php endfor; ?>
            </fieldset>
        <?php endforeach; ?>
        <datalist id="rrew-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <p class="field__hint"><?= e(t('rrew.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <h2 class="page-title page-title--sub"><?= e(t('rrew.admin_last', ['week' => $week])) ?></h2>
    <?php if (!$last): ?>
        <div class="empty card"><p><?= e(t('rrew.admin_no_results')) ?></p></div>
    <?php else: ?>
        <?php foreach ($last as $l): ?>
            <div class="card table-card">
                <h3 class="admin-box__title"><?= e(RatingRewards::boardName($l['board'])) ?> · <?= e((string) (Config::get('servers.' . $l['server']) ?? '#' . $l['server'])) ?>
                    <small class="muted"><?= e(t('rrew.admin_claims', ['n' => $l['claims']])) ?></small></h3>
                <table class="table table--compact">
                    <tbody>
                    <?php foreach ($l['winners'] as $w): ?>
                        <tr><td>#<?= (int) $w['place'] ?></td><td><?= e($w['name']) ?><?php if (isset($w['members'])): ?> <small class="muted">(<?= e(t('rrew.members', ['n' => count($w['members'])])) ?>)</small><?php endif; ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
