<?php
/**
 * Group chips inside a shop / the inventory: «Усе» + each group present, with counts. Shown when there are 2+ groups.
 * @var array<string, int> $groups group => count, in order;  string $grp the chosen one ('' = all);  callable $url group => link
 */
if (count($groups) < 2) {
    return;
}
?>
<nav class="shop-grps" aria-label="<?= e(t('grp.groups')) ?>">
    <a class="chip <?= $grp === '' ? 'is-active' : '' ?>" href="<?= e($url('')) ?>"><?= e(t('grp.all')) ?> <span class="chip__n"><?= e(number_short(array_sum($groups))) ?></span></a>
    <?php foreach ($groups as $g => $n): ?>
        <a class="chip <?= $grp === $g ? 'is-active' : '' ?>" href="<?= e($url((string) $g)) ?>"><?= e(\Sam\Repo\ShopGroups::label((string) $g)) ?> <span class="chip__n" title="<?= e(number($n)) ?>"><?= e(number_short($n)) ?></span></a>
    <?php endforeach; ?>
</nav>