<?php
$faction = static fn (?string $f): array => match ($f) {
    'CAMP_A' => ['bloodoath', t('rating.camp_a')],
    'CAMP_B' => ['holyguard', t('rating.camp_b')],
    default => ['none', '—'],
};
?>
<div class="container store">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('rating.title')) ?></h1>
            <p class="page-sub"><?= e(t('rating.subtitle')) ?></p>
        </div>
    </header>

    <?php if (count($servers) > 1): ?>
        <nav class="tabs" aria-label="<?= e(t('rating.servers')) ?>">
            <?php foreach ($servers as $s): ?>
                <a class="tab <?= $s === $server ? 'is-active' : '' ?>" href="/rating?<?= e(http_build_query(['server' => $s, 'sort' => $sort])) ?>"><?= e($s) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="toolbar">
        <h2 class="section__title rating__server"><?= e($server) ?></h2>
        <div class="sorts" role="group" aria-label="<?= e(t('shop.sort')) ?>">
            <?php foreach (['power', 'level', 'flowers'] as $k): ?>
                <a class="chip <?= $sort === $k ? 'is-active' : '' ?>" href="/rating?<?= e(http_build_query(['server' => $server, 'sort' => $k])) ?>"><?= e(t('rating.by_' . $k)) ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!$rows): ?>
        <div class="empty card"><p><?= e(t('rating.empty')) ?></p></div>
    <?php else: ?>
        <div class="card table-card">
            <table class="table rating">
                <thead>
                <tr>
                    <th class="num">#</th>
                    <th><?= e(t('rating.name')) ?></th>
                    <th class="num"><?= e(t('cabinet.level')) ?></th>
                    <th class="num"><?= e(t('cabinet.power')) ?></th>
                    <th class="hide-sm"><?= e(t('rating.faction')) ?></th>
                    <th class="num hide-sm"><?= e(t('rating.flowers')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r): [$fc, $fn] = $faction($r['HostPlayerCampFaction']); ?>
                    <tr class="<?= $i < 3 ? 'rating__top rating__top--' . ($i + 1) : '' ?>">
                        <td class="num"><span class="place"><?= $i + 1 ?></span></td>
                        <td>
                            <span class="gender" title="<?= (string) $r['Gender'] === '0' ? 'M' : 'F' ?>"><?= (string) $r['Gender'] === '0' ? '&#9794;' : '&#9792;' ?></span>
                            <?= profile_link($owners[(string) $r['AccountID']] ?? 0, (string) $r['HostPlayerName']) ?>
                            <a class="char-link" href="/character/<?= (int) $r['ServerClusterId'] ?>/<?= e((string) $r['CharacterId']) ?>" title="<?= e(t('charpage.open')) ?>" aria-label="<?= e(t('charpage.open')) ?>">&#9432;</a>
                            <?php if ($lv = $vip[(string) $r['AccountID']] ?? 0): ?>
                                <span class="vip-level-<?= (int) $lv ?>"><span class="vip-badge vip-badge--inline" title="<?= e(t('vip.title_' . $lv)) ?>">VIP <?= (int) $lv ?></span></span>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e($r['HostPlayerLevel']) ?></td>
                        <td class="num"><strong><?= e(number((int) $r['HostPlayerFightPower'])) ?></strong></td>
                        <td class="hide-sm"><span class="camp camp--<?= e($fc) ?>"><?= e($fn) ?></span></td>
                        <td class="num hide-sm"><?= e(number((int) $r['HostPlayerFlowers'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
