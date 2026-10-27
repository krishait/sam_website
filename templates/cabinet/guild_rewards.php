<?php
/** Cabinet → Guild bonuses: rewards for the account's guild characters, by the territories their guilds hold. */
use Sam\Controller\BattlePassController;
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;
use Sam\Repo\ShopRepo;

// Same icons as the VIP rewards page: the shop item's icon, a symbol for G-Coins / premium.
$icon = static function (array $r): string {
    if ($r['type'] === 'item') {
        $row = BattlePassController::item((int) $r['item']);
        if ($row !== null) {
            return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="36" height="36" loading="lazy">';
        }
    }
    return ['coins' => '&#9673;', 'premium' => '&#9813;', 'item' => '&#127873;'][$r['type']] ?? '?';
};
?>
<div class="container cabinet vip-page">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('gbonus.title')) ?></h1>
            <p class="page-sub"><?= e(t('gbonus.sub', ['period' => t('gbonus.period_' . $settings['period']), 'days' => $settings['min_days']])) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/cabinet">&larr; <?= e(t('nav.cabinet')) ?></a>
    </header>

    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('gbonus.off')) ?></span></div>
    <?php elseif (!$rows): ?>
        <div class="empty card"><p><?= e(t('gbonus.none')) ?></p><p class="muted"><a href="/rating?sort=guilds"><?= e(t('guild.rating')) ?> &rarr;</a></p></div>
    <?php else: ?>
        <ol class="vip-levels gbonus">
            <?php foreach ($rows as $r): $server = (string) (Config::get('servers.' . $r['server']) ?? '#' . $r['server']); ?>
                <li class="vip-lvl <?= $r['claimed'] === null && $r['chars'] ? 'is-reached' : '' ?>">
                    <span class="vip-lvl__meta">
                        <strong><?= e($r['name']) ?></strong>
                        <span class="muted"><?= e($server) ?></span>
                    </span>
                    <span class="vip-lvl__gifts">
                        <?php foreach ($r['rewards'] as $rw): ?>
                            <span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $icon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span>
                        <?php endforeach; ?>
                    </span>
                    <span class="vip-lvl__state gbonus__state">
                        <?php if ($r['claimed'] !== null): ?>
                            <span class="badge badge--ok" title="<?= e(date('d.m.Y H:i', strtotime($r['claimed']))) ?>">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                        <?php elseif ($r['chars']): ?>
                            <form method="post" action="/cabinet/guild-rewards/claim" class="gbonus__form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="row" value="<?= e($r['key']) ?>">
                                <select class="input input--select" name="character" aria-label="<?= e(t('vip.send_items_to')) ?>">
                                    <?php foreach ($r['chars'] as $c): ?>
                                        <option value="<?= e(CharacterRepo::ref($c)) ?>"><?= e(char_name($c) . ' · ' . $c['guild']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn--primary btn--sm" data-busy-text="<?= e(t('inventory.sending')) ?>"><?= e(t('bp.claim')) ?></button>
                            </form>
                        <?php else: $w = $r['waiting'][0] ?? null; ?>
                            <span class="muted">&#128274; <?= e(isset($w['why']['level'])
                                ? t('gbonus.wait_level', ['name' => char_name($w), 'n' => $w['why']['level']])
                                : t('gbonus.wait_days', ['name' => char_name($w), 'n' => $w['why']['days'] ?? 0])) ?></span>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <p class="field__hint"><?= e(t('gbonus.hint', ['t' => $reset->format('d.m.Y H:i')])) ?></p>
</div>
