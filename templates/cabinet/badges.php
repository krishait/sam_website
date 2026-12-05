<?php
/** Cabinet → Badges: every badge that is on, earned ones first with their date, locked ones with the progress. */
use Sam\Domain\Badges;

usort($badges, static fn ($a, $b) => [$a['earned'] === null, $b['earned'] ?? ''] <=> [$b['earned'] === null, $a['earned'] ?? '']);
$earned = count(array_filter($badges, static fn ($b) => $b['earned'] !== null));
?>
<div class="container cabinet">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('badge.title')) ?></h1>
            <p class="page-sub"><?= e(t('badge.sub', ['n' => $earned, 'total' => count($badges)])) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('badges', 'cabinet'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>
    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('badge.off')) ?></p></div>
    <?php else: ?>
        <ul class="badges">
            <?php foreach ($badges as $b): $rewards = Badges::settings()['badges'][$b['key']]['rewards']; ?>
                <li class="badge-card card <?= $b['earned'] !== null ? 'is-earned' : '' ?>">
                    <span class="badge-card__icon" aria-hidden="true"><?= Badges::icon($b['key']) ?></span>
                    <span class="badge-card__text">
                        <strong><?= e(Badges::name($b['key'])) ?></strong>
                        <small class="muted"><?= e(Badges::describe($b['key'])) ?></small>
                        <?php if ($b['earned'] !== null): ?>
                            <small class="badge-card__date">&#10004; <?= ltime(strtotime($b['earned']), 'd.m.Y') ?></small>
                        <?php elseif ($b['top']): ?>
                            <small class="muted"><?= e($b['value'] > 0 ? t('badge.your_place', ['n' => number($b['value'])]) : t('badge.no_place')) ?></small>
                        <?php else: ?>
                            <small class="muted"><?= e(number(min($b['value'], $b['threshold'])) . ' / ' . number($b['threshold'])) ?></small>
                        <?php endif; ?>
                        <?php if ($rewards): ?><small class="badge-card__reward">&#127873; <?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards))) ?></small><?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="field__hint"><?= e(t('badge.hint')) ?></p>
    <?php endif; ?>
</div>
