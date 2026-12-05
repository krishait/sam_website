<?php
/** Cabinet → Invite a friend: the account's link, the friends it invited and their progress, who invited it. */
use Sam\Controller\BattlePassController;

$rewards = static fn (array $r): string => $r ? implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r)) : '—';
$claim = static fn (int $friend): string => '<form method="post" action="/cabinet/referrals" class="inline-form">' . csrf_field()
    . '<input type="hidden" name="friend" value="' . $friend . '"><button type="submit" class="btn btn--primary btn--sm">' . e(t('bp.claim')) . '</button></form>';
?>
<div class="container cabinet">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128140; <?= e(t('ref.title')) ?></h1>
            <p class="page-sub"><?= e(t('ref.sub', ['n' => $settings['level']])) ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('referrals', 'cabinet'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>
    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('ref.off')) ?></p></div>
    <?php else: $link = $base . '/r/' . $r['link']; ?>
        <section class="card streak">
            <h2 class="treasury__title"><?= e(t('ref.your_link')) ?></h2>
            <div class="treasury__donate">
                <input class="input treasury__slot" type="text" value="<?= e($link) ?>" readonly aria-label="<?= e(t('ref.your_link')) ?>">
                <button type="button" class="btn btn--primary btn--sm" data-copy="<?= e($link) ?>"><?= e(t('ref.copy')) ?></button>
            </div>
            <ul class="contest__prizes">
                <li><span class="contest__range"><?= e(t('ref.side_referrer')) ?>:</span> <?= e($rewards($settings['referrer'])) ?></li>
                <li><span class="contest__range"><?= e(t('ref.side_friend')) ?>:</span> <?= e($rewards($settings['friend'])) ?></li>
            </ul>
            <p class="field__hint"><?= e(t('ref.limit', ['m' => $settings['monthly'], 'used' => $r['used']])) ?></p>
            <?php if (\Sam\Domain\Referrals::shareOn()): $good = \Sam\Domain\Referrals::goodFriends((int) \Sam\Auth\Auth::id()); $pct = \Sam\Domain\Referrals::percent($good);
                $nextAt = $pct < $settings['share_max'] ? (intdiv($good, $settings['share_per']) + 1) * $settings['share_per'] : null; ?>
                <div class="ref-share">
                    <strong class="ref-share__pct"><?= e(rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.')) ?>%</strong>
                    <span><?= e(t('ref.share_text')) ?><?php if ($nextAt !== null): ?> <?= e(t('ref.share_next', ['n' => $nextAt - $good, 'pct' => rtrim(rtrim(number_format(\Sam\Domain\Referrals::percent($nextAt), 2, '.', ''), '0'), '.')])) ?><?php endif; ?></span>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($r['invitedBy']): $b = $r['invitedBy']; ?>
            <section class="card streak">
                <h2 class="treasury__title"><?= e(t('ref.invited_by', ['name' => $b['realName'] ?: $b['username']])) ?></h2>
                <div class="treasury__head">
                    <span><?= e(t('ref.progress', ['n' => $b['level'], 'need' => $settings['level']])) ?></span>
                    <?php if ($b['claimed'] !== null): ?><span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                    <?php elseif ((int) $b['suspicious'] === 1): ?><span class="muted"><?= e(t('ref.err_suspicious')) ?></span>
                    <?php elseif ($b['level'] >= $settings['level'] && $settings['friend']): ?><?= $claim((int) $b['referred_id']) ?><?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="treasury">
            <?php $earned = \Sam\Domain\Referrals::earnedByFriend((int) \Sam\Auth\Auth::id()); ?>
            <h2 class="treasury__title"><?= e(t('ref.friends', ['n' => count($r['friends'])])) ?><?php if (\Sam\Domain\Referrals::shareReady() && $earned !== []): ?> · <span class="ref-total"><?= e(t('ref.earned_total', ['n' => number(array_sum($earned))])) ?></span><?php endif; ?></h2>
            <?php if (!$r['friends']): ?><p class="muted"><?= e(t('ref.no_friends')) ?></p><?php else: ?>
                <ul class="treasury__lots">
                    <?php foreach ($r['friends'] as $f): ?>
                        <li class="treasury__lot">
                            <span class="treasury__item"><strong><?= e($f['realName'] ?: $f['username']) ?></strong>
                                <small class="muted"><?= e(t('ref.progress', ['n' => $f['level'], 'need' => $settings['level']])) ?> · <?= ltime(strtotime((string) $f['created_at']), 'd.m.Y') ?><?php if (\Sam\Domain\Referrals::shareReady()): ?> · <?= e(t('ref.earned', ['n' => number($earned[(int) $f['referred_id']] ?? 0)])) ?><?php endif; ?></small></span>
                            <?php if ($f['claimed'] !== null): ?><span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                            <?php elseif ((int) $f['suspicious'] === 1): ?><span class="muted"><?= e(t('ref.suspicious_short')) ?></span>
                            <?php elseif ($f['level'] >= $settings['level'] && $settings['referrer']): ?><?= $claim((int) $f['referred_id']) ?>
                            <?php else: ?><span class="muted"><?= e(t('quest.in_progress')) ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
