<?php
/** Admin → Магазин → Предмети з гри: make shop items (category «test») of game items, ticked ones or all that match. */
$qs = static fn (array $p): string => '/admin/shop/import' . (($p = array_filter(array_merge(['cat' => $cat === 'test' ? null : $cat, 'q' => $q, 'type' => $type, 'rarity' => $rarity, 'all' => $onlyNew ? null : '1'], $p), static fn ($v) => $v !== null && $v !== '')) ? '?' . http_build_query($p) : '');
$back = $qs(['page' => $page > 1 ? $page : null]);
?>
<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title">&#11015; <?= e(t('gimp.title')) ?></h1>
        <a class="btn btn--ghost btn--sm" href="/admin/shop">&larr; <?= e(t('admin.shop')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <p class="muted"><?= e(t('gimp.hint')) ?></p>
    <form class="toolbar" method="get" action="/admin/shop/import">
        <div class="search">
            <select class="input input--select" name="cat" title="<?= e(t('gimp.into')) ?>"><?php foreach (\Sam\Repo\ShopCategories::keys() as $c): ?><option value="<?= e($c) ?>" <?= $c === $cat ? 'selected' : '' ?>><?= e(t('gimp.into')) ?>: <?= e(\Sam\Repo\ShopCategories::label($c)) ?></option><?php endforeach; ?></select>
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('gimp.search')) ?>">
            <select class="input input--select" name="type"><option value=""><?= e(t('gimp.all_types')) ?></option><?php foreach ($types as $tp => $n): ?><option value="<?= e($tp) ?>" <?= $tp === $type ? 'selected' : '' ?>><?= e(\Sam\Repo\ShopGroups::label($tp)) ?> (<?= (int) $n ?>)</option><?php endforeach; ?></select>
            <select class="input input--select" name="rarity"><option value=""><?= e(t('gimp.all_rarities')) ?></option><?php foreach (['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'] as $r): ?><option value="<?= $r ?>" <?= $r === $rarity ? 'selected' : '' ?>><?= e(t('rarity.' . $r)) ?></option><?php endforeach; ?></select>
            <label class="check"><input type="checkbox" name="all" value="1" <?= $onlyNew ? '' : 'checked' ?>> <span><?= e(t('gimp.show_all')) ?></span></label>
            <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </div>
    </form>

    <form method="post" action="/admin/shop/import" class="card admin-box gimp-filter" data-confirm="<?= e(t('gimp.confirm_all', ['n' => $total, 'shop' => \Sam\Repo\ShopCategories::label($cat)])) ?>">
        <?= csrf_field() ?><input type="hidden" name="mode" value="filter"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>">
        <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="rarity" value="<?= e($rarity) ?>">
        <span><?= e(t('gimp.found', ['n' => number($total)])) ?></span>
        <button type="submit" class="btn btn--primary btn--sm" <?= $total === 0 ? 'disabled' : '' ?>><?= e(t('gimp.create_all')) ?></button>
    </form>

    <?php if ($rows): ?>
    <form method="post" action="/admin/shop/import" id="gimp-form" data-bulk>
        <?= csrf_field() ?><input type="hidden" name="mode" value="selected"><input type="hidden" name="back" value="<?= e($back) ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>">
        <div class="card table-card">
            <table class="table table--compact">
                <thead><tr><th><input type="checkbox" data-bulk-all aria-label="<?= e(t('shopx.select_all')) ?>"></th><th></th><th>itemid</th><th><?= e(t('rating.name')) ?></th><th><?= e(t('gimp.type')) ?></th><th><?= e(t('admin.rarity')) ?></th><th>×</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $g): $in = isset($have[(string) $g['id']]); ?>
                    <tr class="<?= $in ? 'row--muted' : '' ?>">
                        <td><?php if (!$in): ?><input type="checkbox" name="ids[]" value="<?= (int) $g['id'] ?>" data-bulk-item aria-label="<?= e($g['name']) ?>"><?php else: ?><span title="<?= e(t('gimp.in_shop')) ?>">&#10004;</span><?php endif; ?></td>
                        <td><img src="<?= e($g['icon']) ?>" alt="" width="32" height="32" loading="lazy"></td>
                        <td><code><?= (int) $g['id'] ?></code></td>
                        <td><?= e($g['name']) ?><?php if ($g['alt'] !== ''): ?><br><small class="muted"><?= e($g['alt']) ?></small><?php endif; ?></td>
                        <td><?= e(\Sam\Repo\ShopGroups::label((string) $g['type'])) ?></td>
                        <td><span class="rarity--<?= e($g['rarity']) ?>"><?= e(t('rarity.' . $g['rarity'])) ?></span></td>
                        <td class="num"><?= (int) $g['stack'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="bulk-bar card">
            <span class="bulk-bar__count"><?= e(t('shopx.selected')) ?>: <strong data-bulk-count>0</strong></span>
            <button type="submit" class="btn btn--primary btn--sm" data-bulk-submit disabled><?= e(t('gimp.create_selected')) ?></button>
        </div>
    </form>
    <?= pager($page, $pages, static fn (int $p) => $qs(['page' => $p > 1 ? $p : null])) ?>
    <?php else: ?>
        <div class="empty card"><p><?= e(t('gimp.none')) ?></p></div>
    <?php endif; ?>
</div>