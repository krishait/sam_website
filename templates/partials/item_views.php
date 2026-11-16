<?php
/**
 * Grid / list / compact switch above the shop and inventory items (Admin → Магазин: default and allowed views).
 * The page is rendered with the player's choice (cookie, ShopSettings::view) or the default; app.js keeps the cookie.
 * @var string $scope shop|inventory
 */
$v = \Sam\Repo\ShopSettings::views();
$cur = \Sam\Repo\ShopSettings::view($scope);
$icons = ['grid' => '&#9638;', 'list' => '&#9776;', 'compact' => '&#9641;'];
?>
<?php if (count($v['allowed']) > 1): ?>
    <div class="view-switch" role="group" aria-label="<?= e(t('shopview.label')) ?>" data-item-views="<?= e($scope) ?>" data-allowed="<?= e(implode(',', $v['allowed'])) ?>" data-default="<?= e($cur) ?>">
        <?php foreach ($v['allowed'] as $view): ?>
            <button type="button" class="view-switch__btn <?= $view === $cur ? 'is-active' : '' ?>" data-view-set="<?= e($view) ?>" aria-pressed="<?= $view === $cur ? 'true' : 'false' ?>" title="<?= e(t('shopview.' . $view)) ?>">
                <span aria-hidden="true"><?= $icons[$view] ?></span><span class="view-switch__text"><?= e(t('shopview.' . $view)) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>