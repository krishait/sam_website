<?php
/** Cabinet → Друзі → Бонус за пост: send a link to a video / post about the server, see own submissions. */
use Sam\Controller\BattlePassController;
use Sam\Core\Session;
use Sam\Domain\SocialBonus;

$rewardText = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $settings['rewards']));
$left = max(0, $settings['limit'] - $used);
?>
<div class="container cabinet">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128227; <?= e(t('sbonus.title')) ?></h1>
            <?php if ($on): ?><p class="page-sub"><?= e(t('sbonus.sub', ['reward' => $rewardText])) ?></p><?php endif; ?>
        </div>
        <?php [$backHref, $backLabel] = back_to('social', 'cabinet'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>
    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('sbonus.off')) ?></p></div>
    <?php else: ?>
        <section class="card social-form">
            <h2 class="treasury__title"><?= e(t('sbonus.send_title')) ?></h2>
            <?php if (($text = SocialBonus::text()) !== ''): ?><p class="social-form__text"><?= nl2br(e($text), false) ?></p><?php endif; ?>
            <ul class="contest__prizes">
                <li><span class="contest__range"><?= e(t('sbonus.reward')) ?>:</span> <?= e($rewardText) ?></li>
                <li><span class="contest__range"><?= e(t('sbonus.platforms')) ?>:</span> <?= e(implode(', ', array_map([SocialBonus::class, 'platformLabel'], $settings['platforms']))) ?></li>
                <li><span class="contest__range"><?= e(t('sbonus.limit')) ?>:</span> <?= e(t('sbonus.limit_text', ['n' => $settings['limit'], 'period' => t('sbonus.per_' . $settings['period']), 'left' => $left])) ?></li>
            </ul>
            <?php if ($left > 0): ?>
                <form method="post" action="/cabinet/social" class="form social-form__form">
                    <?= csrf_field() ?>
                    <label class="field"><span class="field__label"><?= e(t('sbonus.platform')) ?></span>
                        <select class="input input--select" name="platform" required>
                            <?php foreach ($settings['platforms'] as $p): ?><option value="<?= e($p) ?>" <?= Session::old('platform') === $p ? 'selected' : '' ?>><?= e(SocialBonus::platformLabel($p)) ?></option><?php endforeach; ?>
                        </select></label>
                    <label class="field"><span class="field__label"><?= e(t('sbonus.url')) ?></span>
                        <input class="input" type="url" name="url" required maxlength="500" placeholder="https://" value="<?= e(Session::old('url')) ?>" inputmode="url" autocomplete="off"></label>
                    <label class="field social-form__wide"><span class="field__label"><?= e(t('sbonus.comment')) ?></span>
                        <textarea class="input" name="comment" rows="2" maxlength="500" placeholder="<?= e(t('sbonus.comment_hint')) ?>"><?= e(Session::old('comment')) ?></textarea></label>
                    <button type="submit" class="btn btn--primary social-form__wide"><?= e(t('sbonus.send')) ?></button>
                </form>
            <?php else: ?>
                <p class="contest__me"><?= e(t('sbonus.limit_reached')) ?></p>
            <?php endif; ?>
            <p class="field__hint"><?= e(t('sbonus.hint')) ?></p>
        </section>

        <h2 class="quests__title"><?= e(t('sbonus.mine')) ?></h2>
        <?php if (!$mine): ?>
            <div class="empty card"><p><?= e(t('sbonus.mine_empty')) ?></p></div>
        <?php else: ?>
            <ul class="social-list">
                <?php foreach ($mine as $m): ?>
                    <li class="card social-item social-item--<?= e($m['status']) ?>">
                        <div class="social-item__head">
                            <strong><?= e(SocialBonus::platformLabel((string) $m['platform'])) ?></strong>
                            <span class="badge <?= $m['status'] === 'approved' ? 'badge--ok' : ($m['status'] === 'rejected' ? 'badge--warn' : '') ?>"><?= e(t('sbonus.st_' . $m['status'])) ?></span>
                        </div>
                        <a class="social-item__url" href="<?= e((string) $m['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) $m['url']) ?></a>
                        <span class="muted social-item__date"><?= ltime((string) $m['created_at'], 'd.m.Y H:i') ?></span>
                        <?php if ($m['status'] === 'approved' && $m['rewards'] !== ''): ?>
                            <span class="social-item__reward">&#127873; <?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], (array) json_decode((string) $m['rewards'], true)))) ?></span>
                        <?php elseif ($m['status'] === 'rejected' && $m['reason'] !== ''): ?>
                            <span class="social-item__reason"><?= e(t('sbonus.reason', ['r' => $m['reason']])) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</div>
