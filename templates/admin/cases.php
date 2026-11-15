<?php
use Sam\Repo\CaseSettings;

$s = CaseSettings::all();
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('casecfg.title')) ?></h1>
            <p class="page-sub"><?= e(t('casecfg.hint')) ?></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/cases" class="card admin-form form">
        <?= csrf_field() ?>
        <div class="table-wrap">
            <table class="table table--compact casecfg">
                <thead><tr><th><?= e(t('casecfg.case')) ?></th><th><?= e(t('casecfg.normal')) ?></th><th><?= e(t('casecfg.with_premium')) ?></th></tr></thead>
                <tbody>
                <?php foreach (CaseSettings::TYPES as $type): ?>
                    <tr>
                        <td><strong><?= e(t('cases.' . $type)) ?></strong></td>
                        <?php foreach ([0, 1] as $p): [$min, $max] = $s['rewards'][$type][$p]; ?>
                            <td><span class="casecfg__range">
                                <input class="input" type="number" min="0" max="1000000" name="rewards[<?= $type ?>][<?= $p ?>][0]" value="<?= $min ?>" aria-label="min">
                                <span aria-hidden="true">–</span>
                                <input class="input" type="number" min="0" max="1000000" name="rewards[<?= $type ?>][<?= $p ?>][1]" value="<?= $max ?>" aria-label="max">
                            </span></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <label class="check"><input type="checkbox" name="best_of_two" value="1" <?= $s['best_of_two'] ? 'checked' : '' ?>> <span><?= e(t('casecfg.best_of_two')) ?></span></label>
        <p class="field__hint"><?= e(t('casecfg.rules')) ?></p>
        <p class="field__hint"><a href="/admin/payments#premium"><?= e(t('casecfg.premium_link')) ?> &rarr;</a> · <a href="/admin/vip"><?= e(t('vip.admin_title')) ?> &rarr;</a></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <?php
    $m = \Sam\Repo\MysterySettings::all();
    $mItems = \Sam\Core\Db::get()->all("SELECT id, name_key FROM shop_items WHERE category <> 'test' ORDER BY id");
    $mLabel = [];
    foreach ($mItems as $it) {
        $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
        $mLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names);
    }
    $mRows = [...$m['prizes'], ...array_fill(0, 4, null)];
    ?>
    <form method="post" action="/admin/cases/mystery" class="card admin-form form" id="mystery">
        <?= csrf_field() ?>
        <h2 class="admin-box__title"><?= e(t('mystery.title')) ?></h2>
        <p class="muted"><?= e(t('mystery.hint')) ?></p>
        <label class="check"><input type="radio" name="mode" value="auto" <?= $m['mode'] === 'auto' ? 'checked' : '' ?>> <span><?= e(t('mystery.mode_auto')) ?></span></label>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('mystery.exclude')) ?></legend>
            <div class="check-grid">
                <?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?>
                    <label class="check"><input type="checkbox" name="exclude[]" value="<?= e($c) ?>" <?= in_array($c, $m['exclude'], true) ? 'checked' : '' ?>> <span><?= e(\Sam\Repo\ShopCategories::label($c)) ?></span></label>
                <?php endforeach; ?>
            </div>
            <span class="field__label"><?= e(t('mystery.weights')) ?></span>
            <div class="form-grid">
                <?php foreach (\Sam\Repo\MysterySettings::RARITIES as $r): ?>
                    <label class="field"><span class="field__label"><?= e(t('rarity.' . $r)) ?></span><input class="input" type="number" min="0" name="weights[<?= $r ?>]" value="<?= (int) ($m['weights'][$r] ?? 0) ?>"></label>
                <?php endforeach; ?>
            </div>
            <p class="field__hint"><?= e(t('mystery.weights_hint')) ?></p>
        </fieldset>
        <label class="check"><input type="radio" name="mode" value="list" <?= $m['mode'] === 'list' ? 'checked' : '' ?>> <span><?= e(t('mystery.mode_list')) ?></span></label>
        <fieldset class="send-block">
            <legend class="field__label"><?= e(t('mystery.prizes')) ?></legend>
            <div class="mystery-rows">
                <?php foreach ($mRows as $i => $p): $type = $p['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward mystery-row">
                        <select class="input input--select" name="prizes[<?= $i ?>][type]" aria-label="<?= e(t('mystery.prize_n', ['n' => $i + 1])) ?>">
                            <?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                        <input class="input" type="number" min="1" name="prizes[<?= $i ?>][amount]" value="<?= e((string) ($p['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="number" min="1" name="prizes[<?= $i ?>][weight]" value="<?= e((string) ($p['weight'] ?? '')) ?>" placeholder="<?= e(t('mystery.weight')) ?>" title="<?= e(t('mystery.weight')) ?>">
                        <input class="input" type="text" name="prizes[<?= $i ?>][item]" value="<?= e(isset($p['item']) ? ($mLabel[(int) $p['item']] ?? (string) $p['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="mystery-items" autocomplete="off">
                    </div>
                <?php endforeach; ?>
            </div>
            <datalist id="mystery-items"><?php foreach ($mItems as $it): ?><option value="<?= e($mLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
            <p class="field__hint"><?= e(t('mystery.prizes_hint')) ?></p>
        </fieldset>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
</div>
