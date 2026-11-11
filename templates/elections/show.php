<?php
/** /elections/{id}: the rules, the own application (apply / edit / withdraw), the candidates with votes, the results. */
use Sam\Auth\Auth;
use Sam\Domain\Account;
use Sam\Domain\Badges;
use Sam\Domain\Elections;

$el = $election;
$me = Auth::user();
$over = $el['phase'] === 'over';
$voting = $el['phase_vote'] === 'open';
$mineC = $mine['candidate'];
$f = $form ?? ($mineC !== null ? ['character' => $mineC['char_server'] . ':' . $mineC['char_id'], 'motivation' => $mineC['motivation'], 'online_hours' => $mineC['online_hours'], 'languages' => $mineC['languages']] : []);
$f += ['character' => '', 'motivation' => '', 'online_hours' => '', 'languages' => ''];
$limits = static fn (string $kind) => ['days' => (int) $el[$kind . '_days'], 'level' => (int) $el[$kind . '_level']];
[$nextLabel, $nextAt] = match (true) {
    $el['phase_apply'] === 'soon' => ['elect.apply_starts_in', $el['apply_start']],
    $el['phase_apply'] === 'open' => ['elect.apply_ends_in', $el['apply_end']],
    $el['phase_vote'] === 'soon' => ['elect.vote_starts_in', $el['vote_start']],
    $voting => ['elect.vote_ends_in', $el['vote_end']],
    default => [null, 0],
};
$left = max(0, $nextAt - time());
?>
<div class="container store art-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#128499; <?= e(Elections::title($el)) ?></h1>
            <p class="page-sub"><?= t_html('elect.dates_long', ['a1' => ltime($el['apply_start'], 'd.m H:i'), 'a2' => ltime($el['apply_end'], 'd.m H:i'), 'v1' => ltime($el['vote_start'], 'd.m H:i'), 'v2' => ltime($el['vote_end'], 'd.m H:i')]) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/elections">&larr; <?= e(t('elect.title')) ?></a>
    </header>

    <div class="art-top">
        <section class="card art-about">
            <?php if (Elections::text($el) !== ''): ?><div class="art-about__text"><?= nl2br(e(Elections::text($el))) ?></div><?php endif; ?>
            <p class="contest__timer"><?= $nextLabel !== null ? e(t($nextLabel)) . ' <strong data-countdown="' . $left . '">' . e(t('gw.time', ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60)])) . '</strong>' : e(t('elect.finished')) ?></p>
        </section>
        <section class="card art-prizes">
            <h2 class="quests__title"><?= e(t('elect.rules')) ?></h2>
            <ul class="contest__prizes">
                <li><?= e(t('elect.seats_n', ['n' => (int) $el['seats']])) ?></li>
                <li><?= e(t('elect.rule_apply', $limits('apply'))) ?></li>
                <li><?= e(t('elect.rule_vote', $limits('vote'))) ?></li>
            </ul>
        </section>
    </div>

    <?php if ($el['phase_apply'] === 'open'): ?>
        <section class="card art-mine" id="apply">
            <?php if (!$me): ?>
                <p><a href="/login"><?= e(t('elect.login_apply')) ?></a></p>
            <?php elseif ($applyBlocker !== null && $mineC === null): ?>
                <p class="muted"><?= e(t('elect.err_' . $applyBlocker, $limits('apply'))) ?></p>
            <?php else: ?>
                <h2 class="quests__title"><?= e($mineC ? t('elect.your_application') : t('elect.apply_title')) ?>
                    <?php if ($mineC): ?> <span class="badge <?= $mineC['status'] === 'approved' ? 'badge--ok' : '' ?>"><?= e(t('elect.st_' . $mineC['status'])) ?></span><?php endif; ?></h2>
                <?php if ($mineC && $mineC['status'] === 'rejected' && $mineC['reason'] !== ''): ?><p class="muted"><?= e(t('elect.reject_reason', ['reason' => $mineC['reason']])) ?></p><?php endif; ?>
                <form method="post" action="/elections/<?= (int) $el['id'] ?>/apply" class="form elect-form">
                    <?= csrf_field() ?>
                    <label class="field"><span class="field__label"><?= e(t('elect.character')) ?></span>
                        <select class="input input--select input--full" name="character" required>
                            <?php foreach ($characters as $c): ?><option value="<?= e($c['ref']) ?>" <?= $f['character'] === $c['ref'] ? 'selected' : '' ?>><?= e($c['name'] . ' · ' . t('elect.level_n', ['n' => $c['level']]) . ' · ' . $c['server_name']) ?></option><?php endforeach; ?>
                        </select></label>
                    <label class="field"><span class="field__label"><?= e(t('elect.motivation')) ?></span><textarea class="input" name="motivation" rows="6" minlength="50" maxlength="2000" required><?= e((string) $f['motivation']) ?></textarea></label>
                    <div class="form-grid">
                        <label class="field"><span class="field__label"><?= e(t('elect.online_hours')) ?></span><input class="input" type="text" name="online_hours" maxlength="100" value="<?= e((string) $f['online_hours']) ?>" placeholder="<?= e(t('elect.online_hours_ph')) ?>" required></label>
                        <label class="field"><span class="field__label"><?= e(t('elect.languages')) ?></span><input class="input" type="text" name="languages" maxlength="100" value="<?= e((string) $f['languages']) ?>" placeholder="<?= e(t('elect.languages_ph')) ?>" required></label>
                    </div>
                    <div class="event-actions">
                        <button type="submit" class="btn btn--primary btn--sm"><?= e($mineC ? t('elect.save_application') : t('elect.apply')) ?></button>
                    </div>
                </form>
                <?php if ($mineC): ?>
                    <form method="post" action="/elections/<?= (int) $el['id'] ?>/withdraw" data-confirm="<?= e(t('elect.withdraw_confirm')) ?>"><?= csrf_field() ?><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('elect.withdraw')) ?></button></form>
                <?php endif; ?>
                <p class="field__hint"><?= e(t('elect.apply_hint')) ?></p>
            <?php endif; ?>
        </section>
    <?php elseif ($mineC && !$over): ?>
        <div class="alert alert--<?= $mineC['status'] === 'rejected' ? 'error' : 'info' ?>"><span><?= e(t('elect.your_status', ['status' => t('elect.st_' . $mineC['status'])])) ?><?= $mineC['status'] === 'rejected' && $mineC['reason'] !== '' ? ' ' . e(t('elect.reject_reason', ['reason' => $mineC['reason']])) : '' ?></span></div>
    <?php endif; ?>

    <?php if ($voting): ?>
        <?php if (!$me): ?>
            <p class="field__hint"><a href="/login"><?= e(t('elect.login_vote')) ?></a></p>
        <?php elseif ($voteBlocker !== null): ?>
            <div class="alert alert--warn"><span><?= e(t('elect.err_' . $voteBlocker, $limits('vote'))) ?></span></div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($el['phase_apply'] !== 'soon'): ?>
        <h2 class="page-title page-title--sub"><?= e($over ? t('elect.results') : t('elect.candidates')) ?> <span class="muted">(<?= count($ballot) ?>)</span></h2>
        <?php if (!$ballot): ?>
            <div class="empty card"><p><?= e(t('elect.no_candidates')) ?></p></div>
        <?php else: ?>
            <div class="elect-list">
                <?php foreach ($ballot as $c): $cid = (int) $c['id']; $self = $me && (int) $c['user_id'] === (int) $me['id']; $chosen = $mine['vote'] === $cid; $badges = Badges::earned((int) $c['user_id']); ?>
                    <article class="card elect-card <?= $c['elected'] ? 'is-elected' : '' ?> <?= $chosen ? 'is-voted' : '' ?>" id="cand-<?= $cid ?>">
                        <div class="elect-card__head">
                            <img class="elect-card__photo" src="<?= e(Account::avatarOrDefault(['photo' => $c['photo'], 'id' => $c['user_id']])) ?>" alt="" width="64" height="64" loading="lazy">
                            <div class="elect-card__who">
                                <strong class="elect-card__name"><?= profile_link((int) $c['user_id'], (string) ($c['realName'] ?: $c['username'])) ?></strong>
                                <span class="muted"><?= e($c['char_name'] . ' · ' . t('elect.level_n', ['n' => $c['level']]) . ($c['ServerName'] ? ' · ' . $c['ServerName'] : '')) ?><?php if ($c['guild']): ?> · <a class="guild-link guild-c--<?= e((string) $c['guild']['color']) ?>" href="/guild/<?= (int) $c['char_server'] ?>/<?= e((string) $c['guild']['id']) ?>"><?= e((string) $c['guild']['name']) ?></a><?php endif; ?></span>
                                <?php if ($badges): ?><span class="elect-card__badges"><?php foreach (array_slice($badges, 0, 8) as $b): ?><span title="<?= e(Badges::name($b['badge'])) ?>"><?= Badges::icon($b['badge']) ?></span><?php endforeach; ?></span><?php endif; ?>
                            </div>
                            <?php if ($over): ?>
                                <div class="elect-card__result"><strong>#<?= (int) $c['place'] ?></strong><span class="muted"><?= e(t('art.votes_n', ['n' => (int) $c['votes']])) ?></span><?php if ($c['elected']): ?><span class="badge badge--ok">&#10004; <?= e(t('elect.elected')) ?></span><?php endif; ?></div>
                            <?php endif; ?>
                        </div>
                        <p class="elect-card__motivation"><?= nl2br(e((string) $c['motivation'])) ?></p>
                        <p class="muted elect-card__meta">&#128337; <?= e((string) $c['online_hours']) ?> · &#127760; <?= e((string) $c['languages']) ?></p>
                        <?php if ($voting && $me && $voteBlocker === null): ?>
                            <?php if ($self): ?>
                                <span class="muted"><?= e(t('elect.you')) ?></span>
                            <?php elseif ($chosen): ?>
                                <span class="badge badge--ok">&#10004; <?= e(t('art.your_vote')) ?></span>
                            <?php else: ?>
                                <form method="post" action="/elections/<?= (int) $el['id'] ?>/vote"><?= csrf_field() ?><input type="hidden" name="candidate" value="<?= $cid ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e($mine['vote'] !== null ? t('art.move_vote') : t('elect.vote')) ?></button></form>
                            <?php endif; ?>
                        <?php elseif ($chosen): ?>
                            <span class="badge badge--ok">&#10004; <?= e(t('art.your_vote')) ?></span>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
