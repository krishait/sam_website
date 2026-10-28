<?php
/** A guild's weekly goals with progress ($goals from GuildGoals::progress / overview); claim buttons when $char may claim. */
use Sam\Controller\BattlePassController;
use Sam\Controller\GuildRewardController;
use Sam\Repo\CharacterRepo;

$char ??= null;
?>
<ul class="quests__list ggoals">
    <?php foreach ($goals as $goal): $pct = (int) min(100, floor($goal['progress'] * 100 / max(1, $goal['target']))); $claimed = $goal['claimed'] ?? null; ?>
        <li class="quest card <?= $claimed !== null ? 'is-claimed' : ($goal['done'] ? 'is-done' : '') ?>">
            <div class="quest__main">
                <strong class="quest__name"><?= e(GuildRewardController::goalTitle($goal)) ?></strong>
                <div class="quest__bar"><progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
                    <span class="quest__count"><?= e(number(min($goal['progress'], $goal['target'])) . ' / ' . number($goal['target'])) ?></span></div>
                <span class="quest__gifts"><?php foreach ($goal['rewards'] as $rw): ?><span class="vip-gift"><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
            </div>
            <?php if (array_key_exists('claimed', $goal)): ?>
                <div class="quest__state">
                    <?php if ($claimed !== null): ?>
                        <span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                    <?php elseif ($goal['done'] && $char !== null): ?>
                        <form method="post" action="/cabinet/guild-goals/claim">
                            <?= csrf_field() ?>
                            <input type="hidden" name="goal" value="<?= e($goal['id']) ?>">
                            <input type="hidden" name="character" value="<?= e(CharacterRepo::ref($char)) ?>">
                            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button>
                        </form>
                    <?php elseif (!$goal['done']): ?>
                        <span class="muted"><?= e(t('quest.in_progress')) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
