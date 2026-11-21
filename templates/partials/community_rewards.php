<?php
/** Cabinet: the account birthday card (on its birthday) and the server goals of the account's servers. */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Controller\CommunityRewardController;
use Sam\Core\Config;
use Sam\Domain\AccountBirthday;
use Sam\Domain\ServerGoals;

$me = Auth::user();
$bday = AccountBirthday::current($me);
$servers = ServerGoals::overview($me);
?>
<?php if ($bday !== null): ?>
    <section class="card bday" id="birthday">
        <span class="bday__cake" aria-hidden="true">&#127874;</span>
        <div class="bday__body">
            <h2 class="bday__title"><?= e(t('bday.title_n', ['n' => $bday['years']])) ?></h2>
            <p class="muted"><?= e(t('bday.text', ['date' => date('d.m.Y', strtotime((string) $me['trn_date']))])) ?></p>
            <span class="vip-lvl__gifts"><?php foreach ($bday['rewards'] as $rw): ?><span class="vip-gift"><span class="pass__icon"><?= reward_symbol($rw) ?></span><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
        </div>
        <div class="bday__state">
            <?php if ($bday['claimed']): ?>
                <span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
            <?php else: ?>
                <form method="post" action="/cabinet/birthday/claim"><?= csrf_field() ?><button type="submit" class="btn btn--primary"><?= e(t('bday.take')) ?></button></form>
                <small class="muted"><?= t_html('bday.until', ['t' => ltime($bday['until'], 'd.m.Y')]) ?></small>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($servers): ?>
    <section class="section server-goals" id="server-goals">
        <h2 class="section__title">&#127757; <?= e(t('sgoal.title')) ?></h2>
        <p class="page-sub"><?= t_html('sgoal.sub', ['t' => ltime(\Sam\Domain\Snapshots::end('week', \Sam\Domain\Snapshots::weekKey()) - 60, 'd.m H:i')]) ?></p>
        <?php foreach ($servers as $s): ?>
            <article class="card server-goals__server">
                <h3 class="server-goals__name"><?= e((string) (Config::get('servers.' . $s['server']) ?? '#' . $s['server'])) ?>
                    <?php if (!$s['joined']): ?><small class="muted">&#128274; <?= e(t('sgoal.not_joined')) ?></small><?php endif; ?></h3>
                <ul class="quests__list ggoals">
                    <?php foreach ($s['goals'] as $g): $pct = (int) min(100, floor($g['progress'] * 100 / max(1, $g['target']))); ?>
                        <li class="quest card <?= $g['claimed'] !== null ? 'is-claimed' : ($g['done'] ? 'is-done' : '') ?>">
                            <div class="quest__main">
                                <strong class="quest__name"><?= e(CommunityRewardController::goalTitle($g)) ?></strong>
                                <div class="quest__bar"><progress class="progress" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
                                    <span class="quest__count"><?= e(number(min($g['progress'], $g['target'])) . ' / ' . number($g['target'])) ?></span></div>
                                <span class="quest__gifts"><?php foreach ($g['rewards'] as $rw): ?><span class="vip-gift"><span class="vip-gift__label"><?= e(BattlePassController::rewardLabel($rw)) ?></span></span><?php endforeach; ?></span>
                            </div>
                            <div class="quest__state">
                                <?php if ($g['claimed'] !== null): ?>
                                    <span class="badge badge--ok">&#10004; <?= e(t('vip.claimed_badge')) ?></span>
                                <?php elseif ($g['done'] && $s['joined']): ?>
                                    <form method="post" action="/cabinet/server-goals/claim"><?= csrf_field() ?>
                                        <input type="hidden" name="server" value="<?= (int) $s['server'] ?>"><input type="hidden" name="goal" value="<?= e($g['id']) ?>">
                                        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                                <?php elseif (!$g['done']): ?>
                                    <span class="muted"><?= e(t('quest.in_progress')) ?></span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
