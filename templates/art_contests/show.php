<?php
/** /art-contests/{id}: the rules, prizes, the own entry (upload / withdraw), the entries with votes, the results. */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\ArtContests;

$c = $contest;
$me = Auth::user();
$over = $c['phase'] === 'over';
$voting = $c['phase_vote'] === 'open';
people(array_column($entries, 'username')); // display names of all authors in one query
$placeOf = $over ? array_column($entries, 'place', 'id') : [];
$prizeOf = array_column($given, 'place', 'entry_id'); // prizes the admin already gave
$medal = [1 => '&#129351;', 2 => '&#129352;', 3 => '&#129353;'];
// The next deadline for the countdown: the end of submissions, the start or the end of the voting.
[$nextLabel, $nextAt] = match (true) {
    $c['phase_submit'] === 'soon' => ['art.starts_in', $c['submit_start']],
    $c['phase_submit'] === 'open' => ['art.submit_ends_in', $c['submit_end']],
    $c['phase_vote'] === 'soon' => ['art.vote_starts_in', $c['vote_start']],
    $voting => ['art.vote_ends_in', $c['vote_end']],
    default => [null, 0],
};
$left = max(0, $nextAt - time());
?>
<div class="container store art-page">
    <header class="store__head">
        <div>
            <h1 class="page-title">&#127912; <?= e(ArtContests::title($c)) ?></h1>
            <p class="page-sub"><?= t_html('art.dates_long', ['s1' => ltime($c['submit_start'], 'd.m H:i'), 's2' => ltime($c['submit_end'], 'd.m H:i'), 'v1' => ltime($c['vote_start'], 'd.m H:i'), 'v2' => ltime($c['vote_end'], 'd.m H:i')]) ?></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/art-contests">&larr; <?= e(t('art.title')) ?></a>
    </header>

    <div class="art-top">
        <section class="card art-about">
            <?php if (ArtContests::text($c) !== ''): ?><div class="art-about__text"><?= nl2br(e(ArtContests::text($c))) ?></div><?php endif; ?>
            <?php if ($nextLabel !== null): ?>
                <p class="contest__timer"><?= e(t($nextLabel)) ?> <strong data-countdown="<?= $left ?>"><?= e(t('gw.time', ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60)])) ?></strong></p>
            <?php else: ?>
                <p class="contest__timer"><?= e(t('art.finished')) ?></p>
            <?php endif; ?>
        </section>
        <?php if ($c['prizes']): ?>
            <section class="card art-prizes">
                <h2 class="quests__title"><?= e(t('art.prizes')) ?></h2>
                <ul class="contest__prizes">
                    <?php foreach ($c['prizes'] as $place => $rewards): ?>
                        <li><span class="contest__range"><?= $medal[$place] ?? '' ?> <?= e(t('art.place_n', ['n' => $place])) ?>:</span> <?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>

    <?php if ($c['phase_submit'] === 'open'): ?>
        <section class="card art-mine">
            <?php if (!$me): ?>
                <p><a href="/login"><?= e(t('art.login_submit')) ?></a></p>
            <?php elseif ($mine['entry']): ?>
                <div class="art-mine__entry">
                    <img src="/<?= e((string) $mine['entry']['image']) ?>" alt="" class="art-mine__thumb" loading="lazy">
                    <div>
                        <p><strong><?= e(t('art.your_entry')) ?></strong><?= $mine['entry']['title'] !== '' ? ': ' . e((string) $mine['entry']['title']) : '' ?><?= (int) $mine['entry']['hidden'] ? ' · <span class="muted">' . e(t('art.hidden_by_mod')) . '</span>' : '' ?></p>
                        <form method="post" action="/art-contests/<?= (int) $c['id'] ?>/withdraw" data-confirm="<?= e(t('art.withdraw_confirm')) ?>"><?= csrf_field() ?><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('art.withdraw')) ?></button></form>
                    </div>
                </div>
            <?php elseif ((int) $me['verified'] !== 1): ?>
                <p class="muted"><?= e(t('art.err_verified')) ?></p>
            <?php else: ?>
                <h2 class="quests__title"><?= e(t('art.submit_title')) ?></h2>
                <form method="post" action="/art-contests/<?= (int) $c['id'] ?>/entry" enctype="multipart/form-data" class="form art-form">
                    <?= csrf_field() ?>
                    <label class="field"><span class="field__label"><?= e(t('art.entry_title')) ?></span><input class="input" type="text" name="title" maxlength="100"></label>
                    <label class="field"><span class="field__label"><?= e(t('art.image', ['mb' => intdiv(ArtContests::MAX_BYTES, 1024 * 1024)])) ?></span><input class="input input--file" type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required></label>
                    <button type="submit" class="btn btn--primary btn--sm"><?= e(t('art.submit')) ?></button>
                </form>
                <p class="field__hint"><?= e(t('art.submit_hint')) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($voting && $me && (int) $me['verified'] !== 1): ?>
        <div class="alert alert--warn"><span><?= e(t('art.err_verified')) ?></span></div>
    <?php elseif ($voting && !$me): ?>
        <p class="field__hint"><a href="/login"><?= e(t('art.login_vote')) ?></a></p>
    <?php endif; ?>

    <h2 class="page-title page-title--sub"><?= e($over ? t('art.results') : t('art.entries')) ?> <span class="muted">(<?= count($entries) ?>)</span></h2>
    <?php if (!$entries): ?>
        <div class="empty card"><p><?= e(t('art.no_entries')) ?></p></div>
    <?php else: ?>
        <div class="media-grid art-grid">
            <?php foreach ($entries as $en): $eid = (int) $en['id']; $own = $me && (int) $en['user_id'] === (int) $me['id']; $place = $placeOf[$eid] ?? 0; $chosen = $mine['vote'] === $eid; ?>
                <article class="media-card art-entry <?= $chosen ? 'is-voted' : '' ?> <?= $place >= 1 && $place <= 3 ? 'is-place' : '' ?>" id="entry-<?= $eid ?>">
                    <a class="media-card__thumb" href="/<?= e((string) $en['image']) ?>" target="_blank" rel="noopener">
                        <img src="/<?= e((string) $en['image']) ?>" alt="<?= e((string) $en['title']) ?>" loading="lazy">
                        <?php if ($place >= 1 && $place <= 3): ?><span class="art-entry__place"><?= $medal[$place] ?> <?= $place ?></span><?php endif; ?>
                    </a>
                    <span class="media-card__body">
                        <strong class="media-card__title"><?= e((string) $en['title'] ?: t('art.untitled')) ?></strong>
                        <span class="media-card__meta"><?= e(person((string) ($en['username'] ?: '?'))['name']) ?><?php if ($over): ?> · <?= e(t('art.votes_n', ['n' => (int) $en['votes']])) ?><?php endif; ?></span>
                        <?php if (isset($prizeOf[$eid])): ?><span class="badge badge--ok art-entry__note">&#127873; <?= e(t('art.prize_badge')) ?></span><?php endif; ?>
                        <?php if ($voting && $me && (int) $me['verified'] === 1): ?>
                            <?php if ($own): ?>
                                <span class="muted art-entry__note"><?= e(t('art.own')) ?></span>
                            <?php elseif ($chosen): ?>
                                <span class="badge badge--ok art-entry__note">&#10004; <?= e(t('art.your_vote')) ?></span>
                            <?php else: ?>
                                <form method="post" action="/art-contests/<?= (int) $c['id'] ?>/vote"><?= csrf_field() ?><input type="hidden" name="entry" value="<?= $eid ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e($mine['vote'] !== null ? t('art.move_vote') : t('art.vote')) ?></button></form>
                            <?php endif; ?>
                        <?php elseif ($chosen): ?>
                            <span class="badge badge--ok art-entry__note">&#10004; <?= e(t('art.your_vote')) ?></span>
                        <?php endif; ?>
                        <?php if ($isStaff): ?>
                            <form method="post" action="/art-contests/entry/<?= $eid ?>/hide" data-confirm="<?= e(t('art.hide_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="hidden" value="1"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('art.hide')) ?></button></form>
                        <?php endif; ?>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($hidden): ?>
        <h2 class="page-title page-title--sub"><?= e(t('art.hidden_list')) ?></h2>
        <ul class="art-hidden">
            <?php foreach ($hidden as $en): ?>
                <li><a href="/<?= e((string) $en['image']) ?>" target="_blank" rel="noopener"><?= e((string) $en['title'] ?: t('art.untitled')) ?></a> · <?= e(person((string) ($en['username'] ?: '?'))['name']) ?>
                    <form method="post" action="/art-contests/entry/<?= (int) $en['id'] ?>/hide" class="inline-form"><?= csrf_field() ?><input type="hidden" name="hidden" value="0"><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('art.unhide')) ?></button></form></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
