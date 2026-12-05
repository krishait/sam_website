<?php
/** Cabinet → Mentorship: offer to mentor, students and their requests, ask a mentor, the account's own mentorship. */
use Sam\Controller\BattlePassController;
use Sam\Core\Config;
use Sam\Repo\CharacterRepo;

$server = static fn (int $n): string => (string) (Config::get('servers.' . $n) ?? '#' . $n);
$rewards = static fn (array $r): string => $r ? implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $r)) : '—';
$form = static function (string $do, array $fields, string $label, string $class = 'btn--ghost', string $confirm = ''): string {
    $html = '<form method="post" action="/cabinet/mentor" class="inline-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="do" value="' . e($do) . '">';
    foreach ($fields as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    }
    return $html . '<button type="submit" class="btn ' . $class . ' btn--sm">' . e($label) . '</button></form>';
};
// Milestones of one mentorship for one side: level, reached, the side's rewards, its claim button.
$milestones = static function (array $ms, string $side) use ($rewards, $form): string {
    $html = '<ul class="quests__list mentor__milestones">';
    foreach ($ms['milestones'] as $x) {
        $claimed = $x['claimed'][$side];
        $early = $x['opens_at'] !== null && $x['opens_at'] > time();
        $state = $claimed !== null ? match ($x['state'][$side]) {
                'review' => '<span class="badge badge--warn">' . e(t('mentor.st_review')) . '</span>',
                'rejected' => '<span class="muted">' . e(t('mentor.st_rejected')) . '</span>',
                default => '<span class="badge badge--ok">&#10004; ' . e(t('vip.claimed_badge')) . '</span>',
            }
            : ($x['reached'] && $ms['status'] === 'active' ? ($early ? '<span class="muted">' . t_html('mentor.opens_at', ['t' => ltime($x['opens_at'], 'd.m H:i')]) . '</span>'
                : $form('claim', ['id' => $ms['id'], 'milestone' => $x['key']], t('bp.claim'), 'btn--primary'))
            : '<span class="muted">' . e(implode(' · ', array_filter([ // progress to each requirement of the stage
                $x['level'] > 0 ? t('mentor.level_now', ['n' => $ms['level'], 'need' => $x['level']]) : '',
                $x['power'] > 0 ? t('mentor.power_now', ['n' => number($ms['power']), 'need' => number($x['power'])]) : '']))) . '</span>');
        $html .= '<li class="quest card ' . ($claimed !== null ? 'is-claimed' : ($x['reached'] ? 'is-done' : '')) . '"><div class="quest__main"><strong class="quest__name">'
            . e(t('mentor.reach_stage', ['stage' => \Sam\Domain\Mentorship::stageLabel($x)])) . '</strong><span class="muted">' . e($rewards($x[$side])) . '</span></div><div class="quest__state">' . $state . '</div></li>';
    }
    return $html . '</ul>';
};
?>
<div class="container cabinet mentor-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#129309; <?= e(t('mentor.title')) ?></h1>
            <p class="page-sub"><?= e(t('mentor.sub', ['mentor' => $settings['mentor_level'], 'student' => $settings['student_max_level'], 'days' => $settings['days']])) ?><?php if ($settings['mentor_power'] > 0): ?> <?= e(t('mentor.sub_mentor_power', ['n' => number($settings['mentor_power'])])) ?><?php endif; ?><?php if ($settings['student_max_power'] > 0): ?> <?= e(t('mentor.sub_student_power', ['n' => number($settings['student_max_power'])])) ?><?php endif; ?></p>
        </div>
        <?php [$backHref, $backLabel] = back_to('mentor', 'cabinet'); ?><a class="btn btn--ghost btn--sm" href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a>
    </header>

    <?php if (!$on): ?>
        <div class="empty card"><p><?= e(t('mentor.off')) ?></p></div>
    <?php else: ?>
        <?php if ($m['ban'] !== null): $mb = $m['ban']; ?>
            <div class="alert alert--error"><span><?= e(t('mentor.you_banned', ['roles' => implode(', ', array_filter([$mb['mentor'] ? t('mentor.side_mentor') : '', $mb['student'] ? t('mentor.side_student') : ''])), 'until' => \Sam\Domain\Mentorship::untilText($mb['until']), 'reason' => $mb['reason']])) ?></span></div>
        <?php endif; ?>
        <?php if ($m['mine']): $x = $m['mine']; ?>
            <section class="treasury">
                <h2 class="treasury__title"><?= e(t('mentor.my_mentor')) ?></h2>
                <article class="card treasury__guild">
                    <header class="treasury__head">
                        <div><strong><?= e($x['mentor_name']) ?></strong> <span class="muted">· <?= e($server((int) $x['server_id'])) ?> · <?= e(t('mentor.you_as', ['name' => $x['student_name'], 'n' => $x['level']])) ?></span></div>
                        <span class="muted"><?= e(t('mentor.st_' . $x['status'])) ?><?= $x['ends_at'] ? ' · ' . t_html('mentor.until', ['t' => ltime((int) $x['ends_at'], 'd.m.Y')]) : '' ?></span>
                    </header>
                    <?php if ($x['status'] === 'active'): ?><?= $milestones($x, 'student') ?><?php endif; ?>
                    <?php if (in_array($x['status'], ['pending', 'active'], true)): ?><?= $form('end', ['id' => $x['id']], t('mentor.end'), 'btn--ghost', t('mentor.end_confirm')) ?><?php endif; ?>
                </article>
            </section>
        <?php elseif ($m['studentChars']): ?>
            <section class="treasury">
                <h2 class="treasury__title"><?= e(t('mentor.find')) ?></h2>
                <?php foreach ($m['studentChars'] as $c): $list = $m['mentors'][(int) $c['ServerClusterId']] ?? []; ?>
                    <article class="card treasury__guild">
                        <header class="treasury__head"><div><strong><?= e(char_name($c)) ?></strong> <span class="muted">· <?= e($server((int) $c['ServerClusterId'])) ?> · <?= e(t('profile.level', ['n' => (int) ($c['HostPlayerLevel'] ?: $c['Level'])])) ?></span></div></header>
                        <?php if (!$list): ?><p class="muted"><?= e(t('mentor.no_mentors')) ?></p><?php else: ?>
                            <ul class="treasury__lots">
                                <?php foreach ($list as $o): ?>
                                    <li class="treasury__lot">
                                        <span class="treasury__item"><strong><?= e(char_name($o)) ?></strong><small class="muted"><?= e(t('profile.level', ['n' => (int) ($o['HostPlayerLevel'] ?: $o['Level'])]) . ' · ' . t('cabinet.power') . ' ' . number((int) $o['HostPlayerFightPower'])) ?></small></span>
                                        <?= $form('ask', ['character' => CharacterRepo::ref($c), 'mentor' => $o['user_id']], t('mentor.ask'), 'btn--primary', t('mentor.ask_confirm')) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <p class="field__hint"><?= e(t('mentor.once')) ?></p>
            </section>
        <?php endif; ?>

        <?php if ($m['mentorChars'] || $m['students']): ?>
            <section class="treasury">
                <h2 class="treasury__title"><?= e(t('mentor.as_mentor')) ?></h2>
                <article class="card treasury__guild">
                    <?php foreach ($m['offers'] as $srv => $o): ?>
                        <p class="treasury__head"><span>&#10004; <?= e(t('mentor.offering', ['s' => $server((int) $srv)])) ?></span><?= $form('stop', ['server' => $srv], t('mentor.stop')) ?></p>
                    <?php endforeach; ?>
                    <?php $free = array_filter($m['mentorChars'], static fn ($c) => !isset($m['offers'][(int) $c['ServerClusterId']])); if ($free): ?>
                        <form method="post" action="/cabinet/mentor" class="treasury__donate">
                            <?= csrf_field() ?><input type="hidden" name="do" value="offer">
                            <select class="input input--select" name="character" aria-label="<?= e(t('inventory.character')) ?>">
                                <?php foreach ($free as $c): ?><option value="<?= e(CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c) . ' · ' . $server((int) $c['ServerClusterId'])) ?></option><?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('mentor.offer')) ?></button>
                        </form>
                    <?php endif; ?>
                </article>
                <?php foreach ($m['students'] as $x): ?>
                    <article class="card treasury__guild">
                        <header class="treasury__head">
                            <div><strong><?= e($x['student_name']) ?></strong> <span class="muted">· <?= e($server((int) $x['server_id'])) ?> · <?= e(t('profile.level', ['n' => $x['level']])) ?></span></div>
                            <?php if ($x['status'] === 'pending'): ?>
                                <span><?= $form('accept', ['id' => $x['id']], t('mentor.accept'), 'btn--primary') ?> <?= $form('decline', ['id' => $x['id']], t('mentor.decline')) ?></span>
                            <?php else: ?>
                                <span class="muted"><?= $x['ends_at'] ? t_html('mentor.until', ['t' => ltime((int) $x['ends_at'], 'd.m.Y')]) : '' ?></span>
                            <?php endif; ?>
                        </header>
                        <?php if ($x['status'] === 'active'): ?><?= $milestones($x, 'mentor') ?><?= $form('end', ['id' => $x['id']], t('mentor.end'), 'btn--ghost', t('mentor.end_confirm')) ?><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if (!$m['mine'] && !$m['studentChars'] && !$m['mentorChars'] && !$m['students']): ?>
            <div class="empty card"><p><?= e(t('mentor.nothing')) ?></p></div>
        <?php endif; ?>
        <section class="treasury">
            <h2 class="treasury__title"><?= e(t('mentor.rewards')) ?></h2>
            <ul class="contest__prizes"><?php foreach ($settings['milestones'] as $x): ?><li><span class="contest__range"><?= e(t('mentor.reach', ['n' => $x['level']])) ?>:</span> <?= e(t('mentor.side_mentor')) ?> — <?= e($rewards($x['mentor'])) ?>; <?= e(t('mentor.side_student')) ?> — <?= e($rewards($x['student'])) ?></li><?php endforeach; ?></ul>
        </section>
    <?php endif; ?>
</div>
