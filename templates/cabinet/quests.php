<?php
/** Cabinet → Quests: today's and this week's quests with progress and the claim buttons. */
use Sam\Controller\BattlePassController;
use Sam\Controller\QuestController;
use Sam\Repo\ShopRepo;

$icon = static function (array $r): string {
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="30" height="30" loading="lazy">';
    }
    return reward_symbol($r);
};
?>
<div class="container cabinet quests-page">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('quest.title')) ?></h1>
            <p class="page-sub"><?= e(t('quest.sub')) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('quests', 'bonuses'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?= \Sam\Core\View::partial('checkin_calendar') ?>
    <?php if (!$on): ?>
        <?php if (!\Sam\Domain\CheckinCalendar::enabled()): ?><div class="empty card"><p><?= e(t('quest.off')) ?></p></div><?php endif; ?>
    <?php else: ?>
        <?php foreach (['daily' => $resetDaily, 'weekly' => $resetWeekly, 'monthly' => \Sam\Domain\Quests::resetAt('monthly')] as $period => $reset): if (empty($quests[$period])) { continue; } ?>
            <section class="quests">
                <h2 class="quests__title"><?= e(t('quest.' . $period)) ?> <small class="muted"><?= t_html('quest.resets', ['t' => ltime($reset, 'd.m H:i')]) ?></small></h2>
                <ul class="quests__list">
                    <?php foreach ($quests[$period] as $q): $pct = (int) min(100, floor($q['progress'] * 100 / max(1, $q['target']))); ?>
                        <li class="quest card <?= $q['claimed'] !== null ? 'is-claimed' : ($q['done'] ? 'is-done' : '') ?>">
                            <div class="quest__main">
                                <strong class="quest__name"><?= e(QuestController::title($q)) ?></strong>
                                <div class="quest__bar"><progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
                                    <span class="quest__count"><?= e(number(min($q['progress'], $q['target'])) . ' / ' . number($q['target'])) ?></span></div>
                                <span class="quest__gifts">
                                    <?php foreach ($q['rewards'] as $rw): ?><span class="vip-gift" title="<?= e(BattlePassController::rewardLabel($rw)) ?>"><span class="pass__icon"><?= $icon($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?>
                                    <?php if ($q['xp'] > 0 && \Sam\Domain\BattlePass::enabled()): ?><span class="vip-gift"><span class="pass__icon">&#11088;</span><span class="vip-gift__label"><?= e(t('quest.xp', ['n' => $q['xp']])) ?></span></span><?php endif; ?>
                                </span>
                            </div>
                            <div class="quest__state">
                                <?php if ($q['claimed'] !== null): ?>
                                    <span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                                <?php elseif ($q['done']): ?>
                                    <form method="post" action="/cabinet/quests/claim">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="quest" value="<?= e($q['id']) ?>">
                                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted"><?= e(t('quest.in_progress')) ?></span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        <p class="field__hint"><?= t_html('quest.hint', ['t' => ltime(new \DateTimeImmutable('tomorrow', app_tz()), 'H:i')]) ?></p>
    <?php endif; ?>
</div>
