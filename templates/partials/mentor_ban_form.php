<?php
/**
 * Ban an account from mentoring (Admin → Наставництво, the player page): $user - a login to prefill, or $userId for a
 * fixed account (hidden field), $back - the page to return to.
 */
$fixed = (int) ($userId ?? 0) > 0;
?>
<form method="post" action="/admin/mentor/action" class="card admin-form form mentor-ban" data-confirm="<?= e(t('mentor.ban_confirm')) ?>">
    <?= csrf_field() ?><input type="hidden" name="do" value="ban">
    <?php if (!empty($back)): ?><input type="hidden" name="back" value="<?= e((string) $back) ?>"><?php endif; ?>
    <div class="form-grid">
        <?php if ($fixed): ?>
            <input type="hidden" name="user" value="<?= (int) $userId ?>">
        <?php else: ?>
            <label class="field"><span class="field__label"><?= e(t('mentor.ban_user')) ?></span><input class="input" type="text" name="user" value="<?= e((string) ($user ?? '')) ?>" required></label>
        <?php endif; ?>
        <label class="field"><span class="field__label"><?= e(t('mentor.ban_days')) ?></span>
            <select class="input input--select" name="days">
                <option value="7"><?= e(t('mentor.ban_7')) ?></option>
                <option value="30"><?= e(t('mentor.ban_30')) ?></option>
                <option value="forever"><?= e(t('mentor.ban_forever')) ?></option>
            </select></label>
        <label class="field"><span class="field__label"><?= e(t('mentor.ban_reason')) ?></span><input class="input" type="text" name="reason" maxlength="200" required></label>
    </div>
    <label class="check"><input type="checkbox" name="mentor" value="1" checked> <span><?= e(t('mentor.ban_as_mentor')) ?></span></label>
    <label class="check"><input type="checkbox" name="student" value="1"> <span><?= e(t('mentor.ban_as_student')) ?></span></label>
    <label class="check"><input type="checkbox" name="end_running" value="1"> <span><?= e(t('mentor.ban_end_running')) ?></span></label>
    <div><button type="submit" class="btn btn--primary btn--sm"><?= e(t('mentor.ban')) ?></button></div>
</form>
