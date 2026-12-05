<?php /** Admin → Усі нагороди (Admin\AllRewards). @var array $groups @var int $days */ ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title">&#127873; <?= e(t('allrew.title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <p class="muted"><?= e(t('allrew.hint', ['n' => $days])) ?> <a href="/admin/bonus-stats"><?= e(t('bstat.title')) ?> &rarr;</a></p>
    <?php if (!\Sam\Domain\BonusLedger::ready()): ?><div class="alert alert--warn"><span><?= e(t('allrew.no_ledger')) ?></span></div><?php endif; ?>
    <?php foreach ($groups as $group => $rows): ?>
        <h2 class="page-title page-title--sub"><?= e(t('allrew.g_' . $group)) ?></h2>
        <div class="table-card">
            <table class="table table--compact allrew">
                <thead><tr>
                    <th><?= e(t('allrew.mechanic')) ?></th><th><?= e(t('allrew.state')) ?></th>
                    <th class="num"><?= e(t('allrew.accounts')) ?></th><th class="num">GC</th><th class="num">BC</th>
                    <th class="num"><?= e(t('allrew.premium')) ?></th><th class="num"><?= e(t('allrew.items')) ?></th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $r): $g = $r['given']; ?>
                    <tr class="<?= $r['on'] === false ? 'is-off' : '' ?>">
                        <td><strong><?= e($r['label']) ?></strong></td>
                        <td><?php if ($r['on'] === true): ?><span class="badge badge--ok"><?= e(t('allrew.on')) ?></span><?php elseif ($r['on'] === false): ?><span class="badge"><?= e(t('allrew.off')) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                        <td class="num"><?= $g['accounts'] ? e(number($g['accounts'])) : '<span class="muted">0</span>' ?></td>
                        <td class="num"><?= $g['gc'] ? e(number($g['gc'])) : '<span class="muted">0</span>' ?></td>
                        <td class="num"><?= $g['bc'] ? e(number($g['bc'])) : '<span class="muted">0</span>' ?></td>
                        <td class="num"><?= $g['premium'] ? e(number($g['premium'])) : '<span class="muted">0</span>' ?></td>
                        <td class="num"><?= $g['items'] ? e(number($g['items'])) : '<span class="muted">0</span>' ?></td>
                        <td><a class="btn btn--ghost btn--sm" href="<?= e($r['href']) ?>"><?= e(t('allrew.settings')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</div>
