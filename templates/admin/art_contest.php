<?php
/** Admin → Конкурси робіт → one contest: the ranking with «Підтвердити видачу» per place, every entry with hide / show. */
use Sam\Controller\BattlePassController;
use Sam\Domain\ArtContests;

$c = $contest;
people(array_column($entries, 'username'));
$over = $c['phase'] === 'over';
$givenEntries = array_column($given, 'place', 'entry_id');
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(ArtContests::title($c)) ?></h1>
            <p class="page-sub"><?= t_html('art.dates_long', ['s1' => ltime($c['submit_start'], 'd.m H:i'), 's2' => ltime($c['submit_end'], 'd.m H:i'), 'v1' => ltime($c['vote_start'], 'd.m H:i'), 'v2' => ltime($c['vote_end'], 'd.m H:i')]) ?>
                · <a href="/art-contests/<?= (int) $c['id'] ?>"><?= e(t('art.public_page')) ?> &rarr;</a></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/art-contests">&larr; <?= e(t('art.admin_title')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <h2 class="page-title page-title--sub"><?= e(t('art.results')) ?></h2>
    <?php if (!$over): ?>
        <p class="field__hint"><?= t_html('art.confirm_after', ['t' => ltime($c['vote_end'], 'd.m.Y H:i')]) ?></p>
    <?php endif; ?>
    <div class="card table-card"><table class="table table--compact">
        <thead><tr><th>#</th><th><?= e(t('art.entry_title')) ?></th><th><?= e(t('art.author')) ?></th><th class="num"><?= e(t('art.votes')) ?></th><th><?= e(t('art.prize')) ?></th></tr></thead>
        <tbody>
        <?php for ($place = 1; $place <= ArtContests::PLACES; $place++): $g = $given[$place] ?? null; $row = $standings[$place - 1] ?? null; $rewards = $c['prizes'][$place] ?? []; ?>
            <tr>
                <td><?= $place ?></td>
                <?php if ($g !== null): ?>
                    <td colspan="3"><?= t_html('art.given_row', ['user' => person((string) (\Sam\Repo\UserRepo::find((int) $g['user_id'])['username'] ?? '?'))['name'], 'votes' => (int) $g['votes'], 'by' => (string) $g['given_by'], 't' => ltime(strtotime((string) $g['given_at']), 'd.m.Y H:i')]) ?></td>
                    <td><span class="badge badge--ok">&#10004; <?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], json_decode((string) $g['rewards'], true) ?: []))) ?></span></td>
                <?php elseif ($row !== null): ?>
                    <td><a href="/<?= e((string) $row['image']) ?>" target="_blank" rel="noopener"><?= e((string) $row['title'] ?: t('art.untitled')) ?></a></td>
                    <td><?= e(person((string) ($row['username'] ?: '?'))['name']) ?></td>
                    <td class="num"><?= (int) $row['votes'] ?></td>
                    <td>
                        <?php if (!$rewards): ?>
                            <span class="muted"><?= e(t('art.err_no_prize')) ?></span>
                        <?php elseif ($over && !isset($givenEntries[(int) $row['id']])): ?>
                            <form method="post" action="/admin/art-contests/<?= (int) $c['id'] ?>/confirm" data-confirm="<?= e(t('art.confirm_q', ['n' => $place, 'reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))])) ?>">
                                <?= csrf_field() ?><input type="hidden" name="place" value="<?= $place ?>">
                                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('art.confirm')) ?></button>
                                <small class="muted"><?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))) ?></small>
                            </form>
                        <?php else: ?>
                            <span class="muted"><?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))) ?></span>
                        <?php endif; ?>
                    </td>
                <?php else: ?>
                    <td colspan="4" class="muted"><?= e(t('art.no_entry_place')) ?></td>
                <?php endif; ?>
            </tr>
        <?php endfor; ?>
        </tbody>
    </table></div>
    <p class="field__hint"><?= e(t('art.confirm_hint')) ?></p>

    <h2 class="page-title page-title--sub"><?= e(t('art.entries')) ?> (<?= count($entries) ?>)</h2>
    <?php if (!$entries): ?>
        <div class="empty card"><p><?= e(t('art.no_entries')) ?></p></div>
    <?php else: ?>
        <div class="media-grid art-grid">
            <?php foreach ($entries as $en): ?>
                <article class="media-card art-entry <?= (int) $en['hidden'] ? 'is-hidden' : '' ?>">
                    <a class="media-card__thumb" href="/<?= e((string) $en['image']) ?>" target="_blank" rel="noopener"><img src="/<?= e((string) $en['image']) ?>" alt="" loading="lazy"></a>
                    <span class="media-card__body">
                        <strong class="media-card__title"><?= e((string) $en['title'] ?: t('art.untitled')) ?></strong>
                        <span class="media-card__meta"><?= e(person((string) ($en['username'] ?: '?'))['name']) ?> · <?= e(t('art.votes_n', ['n' => (int) $en['votes']])) ?> · <?= ltime(strtotime((string) $en['created_at']), 'd.m H:i') ?></span>
                        <form method="post" action="/art-contests/entry/<?= (int) $en['id'] ?>/hide" <?= (int) $en['hidden'] ? '' : 'data-confirm="' . e(t('art.hide_confirm')) . '"' ?>>
                            <?= csrf_field() ?><input type="hidden" name="hidden" value="<?= (int) $en['hidden'] ? '0' : '1' ?>"><input type="hidden" name="back" value="/admin/">
                            <button type="submit" class="btn btn--ghost btn--sm"><?= e((int) $en['hidden'] ? t('art.unhide') : t('art.hide')) ?></button>
                            <?php if ((int) $en['hidden']): ?><span class="muted"><?= e(t('art.hidden_by_mod')) ?></span><?php endif; ?>
                        </form>
                    </span>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
