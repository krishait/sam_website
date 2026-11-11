<?php
/** Admin → Вибори модераторів → one election: applications (approve / reject), ranking + «Призначити модератором», votes. */
use Sam\Domain\Elections;
use Sam\Repo\UserRepo;

$el = $election;
$over = $el['phase'] === 'over';
$suspicious = count(array_filter($votes, static fn ($v) => $v['flags'] !== [] && !(int) $v['voided']));
$names = array_column($candidates, 'username', 'id');
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(Elections::title($el)) ?></h1>
            <p class="page-sub"><?= t_html('elect.dates_long', ['a1' => ltime($el['apply_start'], 'd.m H:i'), 'a2' => ltime($el['apply_end'], 'd.m H:i'), 'v1' => ltime($el['vote_start'], 'd.m H:i'), 'v2' => ltime($el['vote_end'], 'd.m H:i')]) ?>
                · <?= e(t('elect.seats_n', ['n' => (int) $el['seats']])) ?> · <a href="/elections/<?= (int) $el['id'] ?>"><?= e(t('elect.public_page')) ?> &rarr;</a></p>
        </div>
        <a class="btn btn--ghost btn--sm" href="/admin/elections">&larr; <?= e(t('elect.admin_title')) ?></a>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>

    <h2 class="page-title page-title--sub"><?= e($over ? t('elect.results') : t('elect.candidates')) ?> (<?= count($candidates) ?>)</h2>
    <?php if (!$over): ?><p class="field__hint"><?= t_html('elect.appoint_after', ['t' => ltime($el['vote_end'], 'd.m.Y H:i')]) ?></p><?php endif; ?>
    <?php if (!$candidates): ?>
        <div class="empty card"><p><?= e(t('elect.no_candidates')) ?></p></div>
    <?php endif; ?>
    <div class="elect-list">
        <?php foreach ($candidates as $c): $cid = (int) $c['id']; ?>
            <article class="card elect-card <?= $c['elected'] ? 'is-elected' : '' ?> <?= $c['status'] === 'rejected' ? 'is-hidden' : '' ?>">
                <div class="elect-card__head">
                    <div class="elect-card__who">
                        <strong class="elect-card__name"><a href="/admin/users/<?= (int) $c['user_id'] ?>"><?= e((string) ($c['realName'] ?: $c['username'])) ?></a> <small class="muted">(<?= e((string) $c['username']) ?>)</small></strong>
                        <span class="muted"><?= e($c['char_name'] . ' · ' . t('elect.level_n', ['n' => $c['level']]) . ($c['ServerName'] ? ' · ' . $c['ServerName'] : '')) ?><?= $c['guild'] ? ' · ' . e((string) $c['guild']['name']) : '' ?></span>
                        <span><span class="badge <?= $c['status'] === 'approved' ? 'badge--ok' : '' ?>"><?= e(t('elect.st_' . $c['status'])) ?></span><?= $c['reviewed_by'] !== '' ? ' <small class="muted">' . e($c['reviewed_by']) . '</small>' : '' ?><?= $c['reason'] !== '' ? ' <small class="muted">· ' . e($c['reason']) . '</small>' : '' ?></span>
                    </div>
                    <div class="elect-card__result">
                        <?php if ($over && $c['status'] !== 'rejected'): ?><strong>#<?= (int) $c['place'] ?></strong><?php endif; ?>
                        <span class="muted"><?= e(t('art.votes_n', ['n' => (int) $c['votes']])) ?></span>
                        <?php if ($c['elected']): ?><span class="badge badge--ok">&#10004; <?= e(t('elect.elected')) ?></span><?php endif; ?>
                    </div>
                </div>
                <p class="elect-card__motivation"><?= nl2br(e((string) $c['motivation'])) ?></p>
                <p class="muted elect-card__meta">&#128337; <?= e((string) $c['online_hours']) ?> · &#127760; <?= e((string) $c['languages']) ?> · <?= ltime(strtotime((string) $c['created_at']), 'd.m H:i') ?></p>
                <div class="event-actions">
                    <?php if (!$over): ?>
                        <?php if ($c['status'] !== 'approved'): ?>
                            <form method="post" action="/admin/elections/<?= (int) $el['id'] ?>/review" class="inline-form"><?= csrf_field() ?><input type="hidden" name="candidate" value="<?= $cid ?>"><input type="hidden" name="status" value="approved"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('elect.approve')) ?></button></form>
                        <?php endif; ?>
                        <?php if ($c['status'] !== 'rejected'): ?>
                            <form method="post" action="/admin/elections/<?= (int) $el['id'] ?>/review" class="elect-reject"><?= csrf_field() ?><input type="hidden" name="candidate" value="<?= $cid ?>"><input type="hidden" name="status" value="rejected">
                                <input class="input" type="text" name="reason" maxlength="300" placeholder="<?= e(t('elect.reason')) ?>" required><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('elect.reject')) ?></button></form>
                        <?php endif; ?>
                    <?php elseif ($c['appointed_at'] !== null): ?>
                        <span class="badge badge--ok"><?= t_html('elect.appointed_row', ['by' => $c['appointed_by'], 't' => ltime(strtotime((string) $c['appointed_at']), 'd.m.Y H:i')]) ?></span>
                    <?php elseif ($c['status'] !== 'rejected' && (int) $c['usertype'] === UserRepo::ROLE_PLAYER): ?>
                        <form method="post" action="/admin/elections/<?= (int) $el['id'] ?>/appoint" data-confirm="<?= e(t('elect.appoint_confirm', ['user' => (string) ($c['realName'] ?: $c['username'])])) ?>"><?= csrf_field() ?><input type="hidden" name="candidate" value="<?= $cid ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('elect.appoint')) ?></button></form>
                    <?php elseif ((int) $c['usertype'] !== UserRepo::ROLE_PLAYER): ?>
                        <span class="muted"><?= e(t('elect.already_role')) ?></span>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <h2 class="page-title page-title--sub" id="votes"><?= e(t('elect.votes_title')) ?> (<?= count($votes) ?>)<?php if ($suspicious > 0): ?> · <span class="badge badge--warn">&#9888; <?= e(t('elect.suspicious_n', ['n' => $suspicious])) ?></span><?php endif; ?></h2>
    <p class="field__hint"><?= e(t('elect.votes_hint', ['n' => Elections::SHARED_IP])) ?></p>
    <?php if ($votes): ?>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('elect.voter')) ?></th><th><?= e(t('elect.for')) ?></th><th>IP</th><th><?= e(t('elect.flags')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($votes as $vt): ?>
                <tr class="<?= (int) $vt['voided'] ? 'is-muted' : '' ?>">
                    <td><a href="/admin/users/<?= (int) $vt['user_id'] ?>"><?= e((string) $vt['username']) ?></a><br><small class="muted"><?= ltime(strtotime((string) $vt['created_at']), 'd.m H:i') ?></small></td>
                    <td><?= e((string) ($names[(int) $vt['candidate_id']] ?? '#' . $vt['candidate_id'])) ?></td>
                    <td><code><?= e((string) $vt['ip']) ?></code></td>
                    <td><?php foreach ($vt['flags'] as $fl): ?><span class="badge badge--warn"><?= e(t('elect.flag_' . $fl)) ?></span> <?php endforeach; ?><?= (int) $vt['voided'] ? '<span class="muted">' . e(t('elect.voided_by', ['by' => $vt['voided_by']])) . '</span>' : '' ?></td>
                    <td><form method="post" action="/admin/elections/<?= (int) $el['id'] ?>/void" class="inline-form"><?= csrf_field() ?><input type="hidden" name="voter" value="<?= (int) $vt['user_id'] ?>"><input type="hidden" name="voided" value="<?= (int) $vt['voided'] ? '0' : '1' ?>"><button type="submit" class="btn btn--ghost btn--sm"><?= e((int) $vt['voided'] ? t('elect.restore') : t('elect.void')) ?></button></form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
