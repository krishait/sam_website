<?php
/** Cabinet → Bonuses: the monthly battle pass. $p = BattlePass::state(). */
use Sam\Controller\BattlePassController;
use Sam\Repo\ShopRepo;

$month = (int) substr($p['season'], 5, 2);
$maxXp = max(1, (int) (end($p['levels'])['xp'] ?? 1));
$itemIcon = static function (array $r): ?string {
    if ($r['type'] !== 'item') {
        return null;
    }
    $row = BattlePassController::item((int) $r['item']);
    return $row !== null ? ShopRepo::iconUrl((string) $row['icon']) : null;
};
$cell = static function (int $lvl, string $track, ?array $r, array $def) use ($p, $itemIcon): string {
    if ($r === null) {
        return '<div class="pass__reward pass__reward--empty" aria-hidden="true">—</div>';
    }
    $reached = $p['xp'] >= (int) $def['xp'];
    $claimed = isset($p['claimed'][$track . ':' . $lvl]);
    $locked = $track === 'paid' && !$p['paid_open'];
    $icon = $itemIcon($r);
    $sym = ['coins' => '&#9673;', 'premium' => '&#9813;', 'item' => '&#127873;'][$r['type']] ?? '?';
    $html = '<div class="pass__reward pass__reward--' . e($r['type']) . ($claimed ? ' is-claimed' : ($reached && !$locked ? ' is-ready' : '')) . ($locked ? ' is-locked' : '') . '">';
    $html .= '<span class="pass__icon">' . ($icon ? '<img src="' . e($icon) . '" alt="" width="36" height="36" loading="lazy">' : $sym) . '</span>';
    $html .= '<span class="pass__label">' . e(BattlePassController::rewardLabel($r)) . '</span>';
    if ($claimed) {
        $html .= '<span class="pass__state">&#10004;</span>';
    } elseif ($locked) {
        $html .= '<span class="pass__state" title="' . e(t('bp.paid_locked_hint')) . '">&#128274;</span>';
    } elseif ($reached) {
        $html .= '<form method="post" action="/cabinet/pass/claim" class="pass__claim">' . csrf_field()
            . '<input type="hidden" name="level" value="' . $lvl . '"><input type="hidden" name="track" value="' . e($track) . '">'
            . '<button type="submit" class="btn btn--primary btn--sm">' . e(t('bp.claim')) . '</button></form>';
    }
    return $html . '</div>';
};
?>
<section class="section pass" id="pass">
    <div class="section__head">
        <h2 class="section__title"><?= e(t('bp.title')) ?> · <?= e(t('month.' . $month)) ?></h2>
        <span class="muted"><?= e(t('bp.days_left', ['n' => $p['days_left']])) ?></span>
    </div>

    <div class="card pass__top">
        <div class="pass__xp">
            <span class="finance__label"><?= e(t('bp.xp')) ?></span>
            <strong><?= e(number($p['xp'])) ?></strong>
            <progress class="progress" value="<?= min($p['xp'], $maxXp) ?>" max="<?= $maxXp ?>"></progress>
        </div>
        <form method="post" action="/cabinet/pass/checkin" class="pass__checkin">
            <?= csrf_field() ?>
            <button type="submit" class="btn <?= $p['checked_in'] ? 'btn--ghost' : 'btn--primary' ?> btn--sm" <?= $p['checked_in'] ? 'disabled' : '' ?>>
                <?= e($p['checked_in'] ? t('bp.checked_today') : t('bp.checkin')) ?>
            </button>
        </form>
        <p class="muted pass__how"><?= e(t('bp.how', ['c' => \Sam\Domain\BattlePass::settings()['xp_checkin'], 'k' => \Sam\Domain\BattlePass::settings()['xp_case'], 's' => \Sam\Domain\BattlePass::settings()['xp_shop']])) ?></p>
        <p class="pass__paid <?= $p['paid_open'] ? 'is-open' : '' ?>">
            <?php if ($p['paid_open']): ?>
                &#10004; <?= e(t('bp.paid_open')) ?>
            <?php else: ?>
                &#128274; <?= e(t('bp.paid_closed', ['need' => number($p['threshold']), 'have' => number($p['topped_up'])])) ?> <a href="/topup"><?= e(t('nav.topup')) ?> &rarr;</a>
            <?php endif; ?>
        </p>
    </div>

    <?php /* The track labels sit in their own column; only the levels scroll, so no slot ever slides under a label. */ ?>
    <div class="pass__track">
        <div class="pass__legend" aria-hidden="true">
            <span class="pass__lvl pass__lvl--blank"></span>
            <span class="pass__row-label"><?= e(t('bp.free')) ?></span>
            <span class="pass__row-label pass__row-label--paid"><?= e(t('bp.paid')) ?></span>
        </div>
        <div class="pass__levels" role="list">
            <?php foreach ($p['levels'] as $i => $def): $lvl = $i + 1; ?>
                <div class="pass__col <?= $p['xp'] >= (int) $def['xp'] ? 'is-reached' : '' ?>" role="listitem">
                    <span class="pass__lvl"><b><?= $lvl ?></b><small><?= e(number((int) $def['xp'])) ?> XP</small></span>
                    <?= $cell($lvl, 'free', $def['free'] ?? null, $def) ?>
                    <?= $cell($lvl, 'paid', $def['paid'] ?? null, $def) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
