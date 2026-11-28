<?php
/** Admin → Бонуси серверів: temporary bonuses for a server's players, and the new player bonus (ServerBonus). */
use Sam\Domain\ServerBonus;

$itemLabel = [];
foreach ($items as $it) {
    $names = array_values(array_unique(array_filter(\Sam\Repo\ItemNames::get((string) $it['name_key'])))) ?: [(string) $it['name_key']];
    $itemLabel[(int) $it['id']] = (int) $it['id'] . ' · ' . implode(' / ', $names) . ((int) $it['is_visible_in_inventory'] === 1 ? '' : ' (' . t('bp.hidden_in_inventory') . ')');
}
$rewardFields = static function (string $base, int $k, ?array $r) use ($itemLabel): string {
    $type = $r['type'] ?? 'none';
    $opts = '';
    foreach (reward_options() as $key => $label) {
        $opts .= '<option value="' . $key . '"' . ($type === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $item = $r['item'] ?? '';
    $itemText = is_numeric($item) ? ($itemLabel[(int) $item] ?? (string) $item) : (string) $item;
    $name = $base . '[' . $k . ']';
    return '<div class="bp-edit__reward"><span class="field__label">' . e(t('vip.reward_n', ['n' => $k + 1])) . '</span>'
        . '<select class="input input--select" name="' . $name . '[type]">' . $opts . '</select>'
        . '<input class="input" type="number" min="1" name="' . $name . '[amount]" value="' . e((string) ($r['amount'] ?? '')) . '" placeholder="' . e(t('bp.r_amount')) . '">'
        . '<input class="input" type="text" name="' . $name . '[item]" value="' . e($itemText) . '" placeholder="' . e(t('bp.r_item_id')) . '" list="sbon-items" autocomplete="off">'
        . '</div>';
};
$servers = (array) (\Sam\Core\Config::get('servers') ?? []);
$dt = static fn (?int $ts): string => $ts ? (new DateTimeImmutable('@' . $ts))->setTimezone(app_tz())->format('Y-m-d\TH:i') : '';
// The form: a draft that did not save, else the bonus being edited, else a new one (starts now, a week long).
$f = $draft ?? ($edit ? [
    'id' => $edit['id'], 'title' => $edit['title'], 'server' => $edit['server_id'], 'starts' => $dt((int) $edit['starts_at']), 'ends' => $dt((int) $edit['ends_at']),
    'audience' => $edit['audience'], 'users' => ServerBonus::logins($edit['users']), 'rewards' => $edit['rewards'],
] : ['id' => 0, 'title' => [], 'server' => array_key_first($servers), 'starts' => $dt(time()), 'ends' => $dt(time() + 7 * 86400), 'audience' => 'all', 'users' => '', 'rewards' => []]);
$now = time();
?>
<div class="container store admin">
    <header class="store__head">
        <h1 class="page-title">&#127873; <?= e(t('sbon.admin_title')) ?></h1>
    </header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <?php if (!$ready): ?>
        <div class="alert alert--warn"><span><?= e(t('sbon.not_ready')) ?></span></div>
    <?php else: ?>

    <section class="card admin-box">
        <h2 class="admin-box__title"><?= e(t('sbon.list')) ?></h2>
        <?php if (!$bonuses): ?>
            <p class="muted"><?= e(t('sbon.none')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('sbon.title_col')) ?></th><th><?= e(t('sbon.server')) ?></th><th><?= e(t('sbon.period')) ?></th><th><?= e(t('sbon.audience')) ?></th><th class="num"><?= e(t('sbon.claims')) ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($bonuses as $b): $state = (int) $b['starts_at'] > $now ? 'soon' : ((int) $b['ends_at'] <= $now ? 'over' : 'on'); ?>
                        <tr class="<?= $state === 'over' ? 'row--muted' : '' ?>">
                            <td><strong><?= e(ServerBonus::title($b)) ?></strong><br><small class="muted"><?= e(implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $b['rewards']))) ?></small></td>
                            <td><?= e(\Sam\Domain\ServerLaunch::serverName((int) $b['server_id'])) ?></td>
                            <td class="nowrap"><?= ltime((int) $b['starts_at'], 'd.m.Y H:i') ?> –<br><?= ltime((int) $b['ends_at'], 'd.m.Y H:i') ?><br><span class="badge <?= $state === 'on' ? 'badge--ok' : '' ?>"><?= e(t('sbon.state_' . $state)) ?></span></td>
                            <td><?= e(t('sbon.aud_' . $b['audience'])) ?><?= $b['users'] ? ' (' . count($b['users']) . ')' : '' ?></td>
                            <td class="num"><?= (int) $b['claims'] ?></td>
                            <td class="nowrap"><a class="btn btn--ghost btn--sm" href="/admin/server-bonuses?edit=<?= (int) $b['id'] ?>#form"><?= e(t('sbon.edit')) ?></a>
                                <form method="post" action="/admin/server-bonuses" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('admin.delete')) ?></button></form></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <form method="post" action="/admin/server-bonuses" class="card admin-box form" id="form">
        <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) ($f['id'] ?? 0) ?>">
        <h2 class="admin-box__title"><?= e((int) ($f['id'] ?? 0) > 0 ? t('sbon.edit_title') : t('sbon.new_title')) ?></h2>
        <div class="form-grid">
            <?php foreach (['uk' => 'UA', 'en' => 'EN', 'ru' => 'RU'] as $l => $ln): ?>
                <label class="field"><span class="field__label"><?= e(t('sbon.title_col')) ?> <?= $ln ?></span><input class="input" name="title[<?= $l ?>]" maxlength="120" value="<?= e((string) ($f['title'][$l] ?? '')) ?>" placeholder="<?= e(t('sbon.title_hint')) ?>"></label>
            <?php endforeach; ?>
            <label class="field"><span class="field__label"><?= e(t('sbon.server')) ?></span>
                <select class="input input--select" name="server"><?php foreach ($servers as $id => $name): ?><option value="<?= (int) $id ?>" <?= (int) $id === (int) $f['server'] ? 'selected' : '' ?>><?= e((string) $name) ?></option><?php endforeach; ?></select></label>
            <label class="field"><span class="field__label"><?= e(t('sbon.starts')) ?></span><input class="input" type="datetime-local" name="starts" value="<?= e((string) $f['starts']) ?>" required></label>
            <label class="field"><span class="field__label"><?= e(t('sbon.ends')) ?></span><input class="input" type="datetime-local" name="ends" value="<?= e((string) $f['ends']) ?>" required></label>
        </div>
        <fieldset class="field fx-shapes"><legend class="field__label"><?= e(t('sbon.audience')) ?></legend>
            <?php foreach (ServerBonus::AUDIENCES as $a): ?>
                <label class="fx-shape"><input type="radio" name="audience" value="<?= $a ?>" <?= ($f['audience'] ?? 'all') === $a ? 'checked' : '' ?>> <span><?= e(t('sbon.aud_' . $a)) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <label class="field"><span class="field__label"><?= e(t('sbon.users')) ?></span>
            <textarea class="input" name="users" rows="2" placeholder="login1, login2"><?= e((string) ($f['users'] ?? '')) ?></textarea>
            <span class="field__hint"><?= e(t('sbon.users_hint')) ?></span></label>
        <div class="sbon-rewards">
            <?php for ($k = 0; $k < ServerBonus::MAX_REWARDS; $k++): ?><?= $rewardFields('rewards', $k, isset($f['rewards'][$k]) && is_array($f['rewards'][$k]) ? $f['rewards'][$k] : null) ?><?php endfor; ?>
        </div>
        <p class="field__hint"><?= e(t('sbon.rules')) ?></p>
        <div class="form--inline">
            <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
            <?php if ((int) ($f['id'] ?? 0) > 0): ?><a class="btn btn--ghost" href="/admin/server-bonuses#form"><?= e(t('sbon.new_title')) ?></a><?php endif; ?>
        </div>
    </form>

    <form method="post" action="/admin/server-bonuses" class="card admin-box form" id="newbie">
        <?= csrf_field() ?><input type="hidden" name="do" value="newbie">
        <h2 class="admin-box__title">&#127793; <?= e(t('sbon.newbie_title')) ?></h2>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $newbie['on'] ? 'checked' : '' ?>> <span><?= e(t('sbon.newbie_on')) ?></span></label>
        <label class="field"><span class="field__label"><?= e(t('sbon.newbie_days')) ?></span><input class="input" type="number" min="1" max="365" name="days" value="<?= (int) $newbie['days'] ?>" style="max-width: 120px"></label>
        <div class="sbon-rewards">
            <?php for ($k = 0; $k < ServerBonus::MAX_REWARDS; $k++): ?><?= $rewardFields('rewards', $k, $newbie['rewards'][$k] ?? null) ?><?php endfor; ?>
        </div>
        <p class="field__hint"><?= e(t('sbon.newbie_rules')) ?></p>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <form method="post" action="/admin/server-bonuses" class="card admin-box form" id="first-steps">
        <?= csrf_field() ?><input type="hidden" name="do" value="first_steps">
        <h2 class="admin-box__title">&#128099; <?= e(t('fsteps.title')) ?></h2>
        <p class="muted"><?= e(t('fsteps.admin_hint')) ?></p>
        <?php if (!\Sam\Domain\FirstSteps::ready()): ?><div class="alert alert--warn"><span><?= e(t('fsteps.not_ready')) ?></span></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $firstSteps['on'] ? 'checked' : '' ?>> <span><?= e(t('fsteps.on')) ?></span></label>
        <label class="field"><span class="field__label"><?= e(t('fsteps.days')) ?></span><input class="input" type="number" min="0" max="365" name="days" value="<?= (int) $firstSteps['days'] ?>" style="max-width: 120px"></label>
        <div class="check-grid">
            <?php foreach (array_keys(\Sam\Domain\FirstSteps::STEPS) as $step): ?>
                <label class="check"><input type="checkbox" name="steps[]" value="<?= e($step) ?>" <?= in_array($step, $firstSteps['steps'], true) ? 'checked' : '' ?>> <span><?= e(t('fsteps.step_' . $step)) ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="sbon-rewards">
            <?php for ($k = 0; $k < ServerBonus::MAX_REWARDS; $k++): ?><?= $rewardFields('rewards', $k, $firstSteps['rewards'][$k] ?? null) ?><?php endfor; ?>
        </div>
        <button type="submit" class="btn btn--primary"><?= e(t('settings.save')) ?></button>
    </form>

    <datalist id="sbon-items">
        <?php foreach ($items as $it): ?><option value="<?= e($itemLabel[(int) $it['id']]) ?>"></option><?php endforeach; ?>
    </datalist>
    <?php endif; ?>
</div>
