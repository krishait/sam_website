<?php
/** Admin → Пости в соцмережах: review the players' links (approve with the reward / reject with a reason) and the settings. */
use Sam\Controller\BattlePassController;
use Sam\Domain\SocialBonus;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names)
        . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardText = implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $settings['rewards'])) ?: '—';
?>
<div class="container store admin">
    <header class="store__head">
        <div>
            <h1 class="page-title"><?= e(t('sbonus.admin_title')) ?></h1>
            <p class="page-sub"><?= e(t('sbonus.admin_hint')) ?> <a href="/cabinet/social"><?= e(t('sbonus.title')) ?> &rarr;</a></p>
        </div>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('sbonus.not_ready')) ?></span></div>
    <?php else: ?>
        <nav class="tabs">
            <?php foreach (['pending', 'approved', 'rejected'] as $st): ?>
                <a class="tab <?= $status === $st ? 'is-active' : '' ?>" href="/admin/social?status=<?= $st ?>"><?= e(t('sbonus.st_' . $st)) ?> <span class="muted">(<?= (int) ($counts[$st] ?? 0) ?>)</span></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$posts): ?>
            <div class="empty card"><p><?= e(t('sbonus.admin_empty')) ?></p></div>
        <?php else: ?>
            <div class="social-review">
                <?php foreach ($posts as $p): ?>
                    <article class="card social-item social-item--<?= e($p['status']) ?>">
                        <div class="social-item__head">
                            <span><?= profile_link((int) $p['user_id'], (string) ($p['realName'] ?: $p['username'])) ?> · <a href="/admin/users/<?= (int) $p['user_id'] ?>">@<?= e($p['username']) ?></a></span>
                            <strong><?= e(SocialBonus::platformLabel((string) $p['platform'])) ?></strong>
                        </div>
                        <a class="social-item__url" href="<?= e((string) $p['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e((string) $p['url']) ?> &#8599;</a>
                        <?php if ($p['comment'] !== ''): ?><p class="social-item__comment"><?= e((string) $p['comment']) ?></p><?php endif; ?>
                        <span class="muted social-item__date"><?= ltime((string) $p['created_at'], 'd.m.Y H:i') ?><?php if ($p['reviewer']): ?> · <?= e(t('sbonus.by', ['who' => $p['reviewer'], 't' => ltime_text((string) $p['reviewed_at'], 'd.m H:i')])) ?><?php endif; ?></span>
                        <?php if ($p['status'] === 'pending'): ?>
                            <div class="social-item__actions">
                                <form method="post" action="/admin/social/<?= (int) $p['id'] ?>" class="inline-form">
                                    <?= csrf_field() ?><input type="hidden" name="do" value="approve">
                                    <button type="submit" class="btn btn--primary btn--sm">&#10004; <?= e(t('sbonus.approve', ['reward' => $rewardText])) ?></button>
                                </form>
                                <form method="post" action="/admin/social/<?= (int) $p['id'] ?>" class="social-item__reject">
                                    <?= csrf_field() ?><input type="hidden" name="do" value="reject">
                                    <input class="input" type="text" name="reason" maxlength="300" required placeholder="<?= e(t('sbonus.reason_ph')) ?>" aria-label="<?= e(t('sbonus.reason_ph')) ?>">
                                    <button type="submit" class="btn btn--ghost btn--sm">&#10007; <?= e(t('sbonus.reject')) ?></button>
                                </form>
                            </div>
                        <?php elseif ($p['status'] === 'approved'): ?>
                            <span class="social-item__reward">&#127873; <?= e(implode(', ', array_map([BattlePassController::class, 'rewardLabel'], (array) json_decode((string) $p['rewards'], true)))) ?></span>
                        <?php else: ?>
                            <span class="social-item__reason"><?= e(t('sbonus.reason', ['r' => $p['reason']])) ?></span>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <h2 class="page-title page-title--sub"><?= e(t('sbonus.settings')) ?></h2>
    <?php if (!$isAdmin): ?>
        <div class="card admin-form"><p class="muted"><?= e(t('sbonus.admin_only')) ?></p>
            <p><?= e(t('sbonus.reward')) ?>: <?= e($rewardText) ?> · <?= e(t('sbonus.limit_text', ['n' => $settings['limit'], 'period' => t('sbonus.per_' . $settings['period']), 'left' => '—'])) ?></p></div>
    <?php else: ?>
    <form method="post" action="/admin/social" class="card admin-form form">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $settings['on'] ? 'checked' : '' ?>> <span><?= e(t('sbonus.on')) ?></span></label>
        <fieldset class="field"><legend class="field__label"><?= e(t('sbonus.platforms')) ?></legend>
            <div class="form--inline">
                <?php foreach (array_keys(SocialBonus::PLATFORMS) as $p): ?><label class="check"><input type="checkbox" name="platforms[]" value="<?= e($p) ?>" <?= in_array($p, $settings['platforms'], true) ? 'checked' : '' ?>> <span><?= e(SocialBonus::platformLabel($p)) ?></span></label><?php endforeach; ?>
            </div>
        </fieldset>
        <div class="form--inline">
            <label class="field"><span class="field__label"><?= e(t('sbonus.limit')) ?></span><input class="input" type="number" min="1" max="100" name="limit" value="<?= (int) $settings['limit'] ?>"></label>
            <label class="field"><span class="field__label"><?= e(t('sbonus.period')) ?></span>
                <select class="input input--select" name="period"><?php foreach (SocialBonus::PERIODS as $per): ?><option value="<?= $per ?>" <?= $settings['period'] === $per ? 'selected' : '' ?>><?= e(t('sbonus.per_' . $per)) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="bp-edit" role="table">
            <div class="bp-edit__row ref-edit__row" role="row">
                <strong><?= e(t('sbonus.reward')) ?></strong>
                <?php for ($k = 0; $k < SocialBonus::MAX_REWARDS; $k++): $r = $settings['rewards'][$k] ?? null; $type = $r['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="rewards[<?= $k ?>][type]"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="rewards[<?= $k ?>][amount]" value="<?= e((string) ($r['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="rewards[<?= $k ?>][item]" value="<?= e(isset($r['item']) ? ($itemLabel[(int) $r['item']] ?? (string) $r['item']) : '') ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" list="social-items" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <datalist id="social-items"><?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?></datalist>
        <fieldset class="field"><legend class="field__label"><?= e(t('sbonus.text')) ?></legend>
            <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $lab): ?>
                <label class="field"><span class="field__label"><?= $lab ?></span><textarea class="input" name="text[<?= $l ?>]" rows="2" maxlength="1000"><?= e($settings['text'][$l] ?? '') ?></textarea></label>
            <?php endforeach; ?>
        </fieldset>
        <p class="field__hint"><?= e(t('sbonus.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>
    <?php endif; ?>
</div>
