<?php
use Sam\Controller\BattlePassController;
use Sam\Domain\Contests;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $cat, string $range, int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (['none' => t('bp.r_none'), 'coins' => 'G-Coins', 'premium' => t('bp.r_premium'), 'item' => t('bp.r_item')] as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $name = "categories[$cat][rewards][$range][$k]";
    return '<div class="bp-edit__reward">'
        . '<select class="input input--select" name="' . $name . '[type]" aria-label="' . e(t('vip.reward_n', ['n' => $k + 1])) . '">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') . '" placeholder="' . e(t('bp.r_item_id')) . '" list="contest-items" autocomplete="off">'
        . '</div>';
};
$prizeText = static fn (array $rewards): string => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards));
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('contest.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('contest.admin_hint')) ?> <a href="/contests"><?= e(t('contest.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('contest.not_ready')) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/admin/contests" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('contest.on')) ?></span></label>
        <div class="form--inline">
            <fieldset class="field"><legend class="field__label"><?= e(t('contest.servers')) ?></legend>
                <?php foreach ($servers as $n => $sname): ?><label class="check"><input type="checkbox" name="servers[]" value="<?= (int) $n ?>" <?= in_array((int) $n, $settings['servers'], true) ? 'checked' : '' ?>> <span><?= e($sname) ?></span></label><?php endforeach; ?>
            </fieldset>
            <label class="field"><span class="field__label"><?= e(t('contest.min_level')) ?></span>
                <input class="input" type="number" min="0" max="1000" name="min_level" value="<?= (int) $settings['min_level'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('contest.excluded')) ?></span>
                <input class="input" type="text" name="excluded" value="<?= e(implode(', ', $excludedNames)) ?>" placeholder="login1, login2"></label>
        </div>
        <?php foreach ($settings['categories'] as $cat => $c): ?>
            <fieldset class="contest-edit">
                <legend><label class="check"><input type="checkbox" name="categories[<?= e($cat) ?>][on]" value="1" <?= $c['on'] ? 'checked' : '' ?>> <strong><?= e(t('contest.cat_' . $cat)) ?></strong></label></legend>
                <div class="bp-edit" role="table">
                    <?php foreach (array_keys(Contests::RANGES) as $range): ?>
                        <div class="bp-edit__row contest-edit__row" role="row">
                            <span class="gbonus-edit__name"><?= e(t('contest.place_range', ['r' => $range])) ?></span>
                            <?php for ($k = 0; $k < Contests::MAX_REWARDS; $k++): ?><?= $rewardFields($cat, $range, $k, $c['rewards'][$range][$k] ?? null) ?><?php endfor; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <datalist id="contest-items">
            <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?>
        </datalist>
        <p class="field__hint"><?= e(t('contest.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php foreach ($live as $cluster => $cats): ?>
        <h2 class="page-title page-title--sub"><?= e(t('contest.live', ['w' => $week, 's' => Contests::serverName((int) $cluster)])) ?></h2>
        <div class="contests">
            <?php foreach ($cats as $cat => $rows): ?>
                <div class="card contest">
                    <h3 class="contest__title"><?= e(t('contest.cat_' . $cat)) ?></h3>
                    <?php if (!$rows): ?><p class="muted"><?= e(t('contest.empty')) ?></p><?php else: ?>
                        <ol class="contest__list"><?php foreach ($rows as $r): ?><li class="contest__row"><span class="contest__place"><?= $r['place'] ?></span><span class="contest__name"><a href="/admin/users/<?= (int) $r['user_id'] ?>"><?= e($r['name']) ?></a></span><span class="contest__gain">+<?= e(number($r['gain'])) ?></span></li><?php endforeach; ?></ol>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <h2 class="page-title page-title--sub"><?= e(t('contest.finished')) ?></h2>
    <?php if (!$frozen): ?><p class="muted"><?= e(t('contest.no_finished')) ?></p><?php endif; ?>
    <?php foreach ($frozen as $w): $open = $w['delivered_at'] === null; ?>
        <section id="w-<?= e($w['week']) ?>" class="card contest-week">
            <header class="treasury__head">
                <h3 class="treasury__name"><?= e($w['week'] . ' · ' . Contests::serverName((int) $w['cluster'])) ?></h3>
                <?php if ($open): ?>
                    <form method="post" action="/admin/contests/deliver" data-confirm="<?= e(t('contest.deliver_confirm', ['w' => $w['week']])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="week" value="<?= e($w['week']) ?>"><input type="hidden" name="cluster" value="<?= (int) $w['cluster'] ?>">
                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('contest.deliver')) ?></button>
                    </form>
                <?php else: ?>
                    <span class="badge badge--ok">&#10004; <?= e(t('contest.delivered_at', ['t' => date('d.m.Y H:i', strtotime((string) $w['delivered_at'])), 'by' => (string) $w['delivered_by']])) ?></span>
                <?php endif; ?>
            </header>
            <div class="card table-card">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('contest.category')) ?></th><th>#</th><th><?= e(t('inventory.character')) ?></th><th><?= e(t('admin.users')) ?></th><th class="num"><?= e(t('contest.gain')) ?></th><th><?= e(t('contest.prize')) ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($w['results'] as $cat => $rows): foreach ($rows as $r): if ($r['status'] === 'none' && (int) $r['place'] > 10) { continue; } ?>
                        <tr class="<?= $r['status'] === 'excluded' ? 'muted' : '' ?>">
                            <td><?= e(t('contest.cat_' . $cat)) ?></td>
                            <td><?= (int) $r['place'] ?></td>
                            <td><?= e((string) $r['character_name']) ?> <small class="muted"><?= e((string) $r['character_id']) ?></small></td>
                            <td><a href="/admin/users/<?= (int) $r['user_id'] ?>"><?= e((string) ($r['username'] ?? '#' . $r['user_id'])) ?></a></td>
                            <td class="num">+<?= e(number((int) $r['gain'])) ?></td>
                            <td><?= e($prizeText($r['rewards'])) ?> <small class="muted"><?= e(t('contest.st_' . $r['status'])) ?></small></td>
                            <td>
                                <?php if ($open && in_array($r['status'], ['pending', 'excluded'], true)): ?>
                                    <form method="post" action="/admin/contests/exclude">
                                        <?= csrf_field() ?>
                                        <?php foreach (['week' => $w['week'], 'cluster' => (int) $w['cluster'], 'category' => $cat, 'place' => (int) $r['place'], 'excluded' => $r['status'] === 'pending' ? '1' : '0'] as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
                                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t($r['status'] === 'pending' ? 'contest.exclude' : 'contest.include')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
</div>
