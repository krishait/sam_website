<?php
/** /bonuses: everything the account can take now (BonusCenter), grouped; «Забрати все» for the one-click ones. */
use Sam\Controller\BattlePassController;
use Sam\Repo\ShopRepo;

$icon = static function (array $r): string {
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="32" height="32" loading="lazy">';
    }
    return reward_symbol($r);
};
$groups = [];
foreach ($entries as $e) {
    $groups[$e['group']][] = $e;
}
$order = ['bcenter.g_daily', 'bcenter.g_special', 'bcenter.g_progress', 'bcenter.g_guild'];
uksort($groups, static fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
$auto = count(array_filter($entries, static fn ($e) => $e['auto']));
?>
<div class="container cabinet bcenter">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127873; <?= e(t('bcenter.title')) ?></h1>
            <p class="page-sub"><?= e(t('bcenter.sub')) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/cabinet">&larr; <?= e(t('nav.cabinet')) ?></a>
    </header>

    <?php if ($summary): ?>
        <section class="card bcenter__summary">
            <h2 class="bcenter__summary-title"><?= e(t('bcenter.summary')) ?></h2>
            <ul>
                <?php foreach ($summary as $s): ?>
                    <li class="<?= $s['ok'] ? 'is-ok' : 'is-fail' ?>"><?= $s['ok'] ? '&#10004;' : '&#10006;' ?> <strong><?= e($s['title']) ?></strong> — <?= e($s['text']) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (!$entries): ?>
        <div class="empty card"><p><?= e(t('bcenter.empty')) ?></p><p class="muted"><a href="/cabinet"><?= e(t('nav.cabinet')) ?> &rarr;</a></p></div>
    <?php else: ?>
        <?php if ($auto > 0): ?>
            <form method="post" action="/bonuses/claim-all" class="bcenter__all">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn--primary btn--lg" data-busy-text="<?= e(t('bcenter.claiming')) ?>">&#127873; <?= e(t('bcenter.claim_all', ['n' => $auto])) ?></button>
                <span class="muted"><?= e(t('bcenter.claim_all_hint')) ?></span>
            </form>
        <?php endif; ?>
        <?php foreach ($groups as $group => $list): ?>
            <h2 class="page-title page-title--sub"><?= e(t($group)) ?></h2>
            <ul class="bcenter__list">
                <?php foreach ($list as $e): ?>
                    <li class="card bcenter__item <?= $e['claim'] !== null ? 'is-ready' : '' ?>">
                        <span class="bcenter__icon" aria-hidden="true"><?= $e['icon'] ?></span>
                        <div class="bcenter__body">
                            <strong class="bcenter__name"><?= e($e['title']) ?></strong>
                            <?php if ($e['rewards']): ?>
                                <span class="vip-lvl__gifts"><?php foreach ($e['rewards'] as $rw): ?><span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $icon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
                            <?php endif; ?>
                            <?php if ($e['note']): ?><small class="muted"><?= e($e['note']) ?></small><?php endif; ?>
                        </div>
                        <div class="bcenter__act">
                            <?php if ($e['claim'] !== null): ?>
                                <form method="post" action="/bonuses/claim"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($e['id']) ?>">
                                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                            <?php endif; ?>
                            <a class="btn btn--ghost btn--sm" href="<?= e($e['href']) ?>"><?= e(t($e['claim'] !== null ? 'bcenter.open' : 'bcenter.go')) ?></a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
