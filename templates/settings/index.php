<?php
$method = (int) $user['two_factor_method'];
?>
<div class="container store settings">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('settings.title')) ?></h1>
            <p class="page-sub">@<?= e($user['username']) ?> · <?= e($user['email'] ?: '—') ?></p>
        </div>
    </header>

    <?php // Tabs (app.js shows one group; without JS every group shows). A link to a card (/settings#password) opens its tab. ?>
    <nav class="tabs settings-tabs" aria-label="<?= e(t('settings.title')) ?>" data-settings-tabs hidden>
        <?php foreach (['profile' => '&#128100;', 'security' => '&#128274;', 'notify' => '&#128276;', 'sessions' => '&#128187;'] as $tab => $ico): ?>
            <a class="tab" href="#tab-<?= $tab ?>" data-settings-tab-link="<?= $tab ?>"><?= $ico ?> <?= e(t('settings.tab_' . $tab)) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="settings-grid">
        <div class="settings-tab" data-settings-tab="profile">
        <section class="card settings-card" id="profile">
            <h2 class="settings-card__title"><?= e(t('settings.profile')) ?></h2>

            <div class="avatar-row">
                <a class="avatar-edit vip-frame vip-frame--md" href="/settings?pick=1" data-avatar-open title="<?= e(t('avatars.change')) ?>" aria-label="<?= e(t('avatars.change')) ?>">
                    <img class="vip-photo" src="<?= e($avatar ?? asset('img/ui/avatar.webp')) ?>" alt="" width="84" height="84" data-my-avatar>
                    <span class="avatar-edit__hint" aria-hidden="true">&#9998;</span>
                </a>
                <p class="field__hint avatar-row__hint"><?= e(t('avatars.click_hint')) ?></p>
            </div>

            <form method="post" action="/settings/profile" class="form">
                <?= csrf_field() ?>
                <label class="field">
                    <span class="field__label"><?= e(t('settings.display_name')) ?></span>
                    <input class="input" type="text" name="display_name" value="<?= e($user['realName'] ?? '') ?>" maxlength="30" placeholder="<?= e($user['username']) ?>">
                    <span class="field__hint"><?= e(t('settings.display_name_hint')) ?></span>
                </label>
                <label class="check">
                    <input type="checkbox" name="notify" value="1" <?= (int) $user['notify_on_new_login'] === 1 ? 'checked' : '' ?>>
                    <span><?= e(t('settings.notify')) ?></span>
                </label>
                <?php if (\Sam\Domain\ChatMail::ready()): ?>
                <label class="check">
                    <input type="checkbox" name="chat_mail" value="1" <?= \Sam\Domain\ChatMail::enabled((int) $user['id']) ? 'checked' : '' ?>>
                    <span><?= e(t('chatmail.setting')) ?></span>
                </label>
                <p class="field__hint"><?= e(t('chatmail.setting_hint')) ?></p>
                <?php endif; ?>
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
            </form>
        </section>

        <section class="card settings-card" id="email">
            <h2 class="settings-card__title"><?= e(t('emailchg.title')) ?></h2>
            <p class="muted"><?= e(t('emailchg.current')) ?>: <strong><?= e((string) ($user['email'] ?? '') !== '' ? (string) $user['email'] : '—') ?></strong></p>
            <?php if ($pendingEmail = \Sam\Domain\EmailChange::pending((int) $user['id'])): ?>
                <p class="alert alert--info"><span><?= e(t('emailchg.pending', ['email' => $pendingEmail])) ?></span></p>
            <?php endif; ?>
            <form method="post" action="/settings/email" class="form">
                <?= csrf_field() ?>
                <label class="field"><span class="field__label"><?= e(t('emailchg.new')) ?></span>
                    <input class="input" type="email" name="email" required maxlength="100" autocomplete="email"></label>
                <?php if ($hasPassword): ?>
                    <label class="field"><span class="field__label"><?= e(t('settings.current_password')) ?></span>
                        <input class="input" type="password" name="password" autocomplete="current-password" required maxlength="72"></label>
                <?php endif; ?>
                <p class="field__hint"><?= e(t('emailchg.hint')) ?></p>
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('emailchg.send')) ?></button>
            </form>
        </section>

        </div>
        <div class="settings-tab" data-settings-tab="security">
        <section class="card settings-card" id="password">
            <h2 class="settings-card__title"><?= e($hasPassword ? t('settings.change_password') : t('settings.set_password')) ?></h2>
            <?php if (!$hasPassword): ?><p class="muted"><?= e(t('settings.no_password_hint')) ?></p><?php endif; ?>
            <form method="post" action="/settings/password" class="form">
                <?= csrf_field() ?>
                <?php if ($hasPassword): ?>
                    <label class="field">
                        <span class="field__label"><?= e(t('settings.current_password')) ?></span>
                        <input class="input" type="password" name="current" autocomplete="current-password" required maxlength="72">
                    </label>
                <?php endif; ?>
                <label class="field">
                    <span class="field__label"><?= e(t('settings.new_password')) ?></span>
                    <span class="input-wrap">
                        <input class="input" type="password" name="new" autocomplete="new-password" required minlength="8" maxlength="72" data-password>
                        <button type="button" class="input-wrap__btn" data-toggle-password aria-label="<?= e(t('auth.show_password')) ?>">&#128065;</button>
                    </span>
                    <span class="strength" data-strength aria-hidden="true"><span></span></span>
                </label>
                <label class="field">
                    <span class="field__label"><?= e(t('auth.password_confirm')) ?></span>
                    <input class="input" type="password" name="confirm" autocomplete="new-password" required minlength="8" maxlength="72">
                </label>
                <p class="field__hint"><?= e(t('settings.password_hint')) ?></p>
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save_password')) ?></button>
            </form>
        </section>

        <section class="card settings-card settings-card--wide" id="social">
            <h2 class="settings-card__title"><?= e(t('social.title')) ?></h2>
            <p class="muted"><?= e(t('social.text')) ?></p>
            <div class="linked">
                <?php foreach (['google' => 'google_id', 'telegram' => 'telegram_id'] as $prov => $col): if (!\Sam\Auth\Social::enabled($prov)) continue; ?>
                    <div class="linked__row">
                        <span class="linked__name"><?= e(ucfirst($prov)) ?></span>
                        <?php if (!empty($user[$col])): ?>
                            <span class="badge badge--ok"><?= e(t('social.connected')) ?></span>
                            <form method="post" action="/auth/<?= e($prov) ?>/unlink" class="inline-form">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('social.unlink')) ?></button>
                            </form>
                        <?php else: ?>
                            <span class="badge"><?= e(t('social.not_connected')) ?></span>
                            <a class="btn btn--ghost btn--sm" href="/auth/<?= e($prov) ?>"><?= e(t('social.link')) ?></a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card settings-card settings-card--wide" id="security">
            <h2 class="settings-card__title"><?= e(t('settings.2fa')) ?></h2>
            <p class="muted"><?= e(t('settings.2fa_text')) ?></p>
            <p class="twofa-state">
                <?= e(t('settings.2fa_now')) ?>
                <strong class="badge <?= $method > 0 ? 'badge--ok' : 'badge--warn' ?>"><?= e(t('settings.2fa_m' . $method)) ?></strong>
            </p>

            <?php if ($totpSecret): ?>
                <div class="totp-setup">
                    <div class="totp-setup__qr"><?= $totpQr /* SVG generated on our server from our own data */ ?></div>
                    <div class="totp-setup__body">
                        <ol class="pay-steps">
                            <li><span><?= e(t('settings.totp_step1')) ?></span></li>
                            <li><span><?= e(t('settings.totp_step2')) ?></span> <code class="secret"><?= e(trim(chunk_split($totpSecret, 4, ' '))) ?></code></li>
                            <li><span><?= e(t('settings.totp_step3')) ?></span></li>
                        </ol>
                        <form method="post" action="/settings/2fa/totp/confirm" class="form form--inline">
                            <?= csrf_field() ?>
                            <input class="input input--code" type="text" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" required aria-label="<?= e(t('auth.2fa_code')) ?>">
                            <button type="submit" class="btn btn--primary"><?= e(t('settings.totp_confirm')) ?></button>
                        </form>
                        <form method="post" action="/settings/2fa/totp/cancel">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('settings.cancel')) ?></button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="twofa-actions">
                    <?php
                    $actions = [];
                    if ($method !== 2) $actions[] = ['/settings/2fa/totp', t('settings.enable_totp'), 'btn--primary'];
                    if ($method !== 1 && !empty($user['email'])) $actions[] = ['/settings/2fa/email', t('settings.enable_email'), 'btn--ghost'];
                    if ($method !== 0) $actions[] = ['/settings/2fa/off', t('settings.disable_2fa'), 'btn--ghost btn--danger'];
                    foreach ($actions as [$action, $label, $cls]):
                    ?>
                        <form method="post" action="<?= e($action) ?>" class="form form--inline twofa-form">
                            <?= csrf_field() ?>
                            <?php if ($hasPassword): ?>
                                <input class="input" type="password" name="password" placeholder="<?= e(t('settings.confirm_with_password')) ?>" autocomplete="current-password" required maxlength="72">
                            <?php endif; ?>
                            <button type="submit" class="btn <?= e($cls) ?>"><?= e($label) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        </div>
        <div class="settings-tab" data-settings-tab="notify">
        <section class="card settings-card settings-card--wide" id="push">
            <h2 class="settings-card__title">&#128241; <?= e(t('push.title')) ?></h2>
            <p class="muted"><?= e(t('push.text')) ?></p>
            <?php if (\Sam\Domain\WebPush::ready()): ?>
                <p class="muted" data-push-state hidden></p>
                <button type="button" class="btn btn--primary btn--sm" data-push-toggle data-csrf="<?= e(\Sam\Core\Csrf::token()) ?>"
                        data-on="<?= e(t('push.turn_on')) ?>" data-off="<?= e(t('push.turn_off')) ?>"
                        data-is-on="<?= e(t('push.is_on')) ?>" data-is-off="<?= e(t('push.is_off')) ?>"
                        data-denied="<?= e(t('push.denied')) ?>" data-unsupported="<?= e(t('push.unsupported')) ?>" hidden><?= e(t('push.turn_on')) ?></button>
                <form method="post" action="/push/test" class="inline-form"><?= csrf_field() ?><button type="submit" class="btn btn--ghost btn--sm"><?= e(t('push.test')) ?></button></form>
            <?php else: ?>
                <p class="muted"><?= e(t('push.off_site')) ?></p>
            <?php endif; ?>
            <p class="field__hint"><?= e(t('push.install_hint')) ?></p>
        </section>

        </div>
        <div class="settings-tab" data-settings-tab="sessions">
        <?php if (!$sessionsOn && (int) ($user['usertype'] ?? 0) === 2): ?>
        <section class="card settings-card settings-card--wide" id="sessions">
            <h2 class="settings-card__title"><?= e(t('sessions.title')) ?></h2>
            <div class="alert alert--warn"><span><?= e(t('sessions.not_ready')) ?></span></div>
        </section>
        <?php endif; ?>
        <?php if ($sessionsOn): /* the devices this account is signed in on (sql_sessions.sql) */ ?>
        <section class="card settings-card settings-card--wide" id="sessions">
            <div class="sessions__head">
                <h2 class="settings-card__title"><?= e(t('sessions.title')) ?></h2>
                <?php if (count($sessions) > 1): ?>
                    <form method="post" action="/settings/sessions" class="inline-form" data-confirm="<?= e(t('sessions.others_confirm')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="do" value="others">
                        <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('sessions.end_others')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <p class="field__hint"><?= e(t('sessions.hint', ['n' => \Sam\Auth\Sessions::SHOW_DAYS])) ?></p>
            <?php $sessOpen = 3; ?>
            <ul class="sessions">
                <?php foreach ($sessions as $si => $ss): ?>
                    <?php if ($si === $sessOpen): ?>
            </ul>
            <details class="sessions__more">
                <summary class="btn btn--ghost btn--sm"><?= e(t('sessions.more', ['n' => count($sessions) - $sessOpen])) ?></summary>
            <ul class="sessions">
                    <?php endif; ?>
                    <li class="sessions__item <?= $ss['current'] ? 'is-current' : '' ?>">
                        <span class="sessions__icon" aria-hidden="true"><?= preg_match('/iPhone|Android.*Mobile|Mobile/i', (string) $ss['user_agent']) ? '&#128241;' : '&#128187;' ?></span>
                        <span class="sessions__main">
                            <strong><?= e(\Sam\Auth\Sessions::device((string) $ss['user_agent'])) ?></strong>
                            <?php if ($ss['current']): ?><span class="badge badge--ok"><?= e(t('sessions.this')) ?></span><?php endif; ?>
                            <small class="muted">IP <?= e(\Sam\Auth\Sessions::maskIp((string) $ss['ip'])) ?> · <?= e(t('sessions.since', ['t' => ltime_text((string) $ss['created_at'], 'd.m.Y H:i')])) ?> · <?= e(t('sessions.seen', ['t' => ltime_text((string) $ss['last_seen'], 'd.m H:i')])) ?></small>
                        </span>
                        <?php if (!$ss['current']): ?>
                            <form method="post" action="/settings/sessions" class="inline-form">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $ss['id'] ?>">
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('sessions.end')) ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($sessions) > $sessOpen): ?></details><?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="card settings-card settings-card--wide" id="logins">
            <h2 class="settings-card__title"><?= e(t('sessions.logins')) ?></h2>
            <?php if (!$logins): ?><p class="muted"><?= e(t('sessions.no_logins')) ?></p><?php else: ?>
            <div class="table-card">
                <table class="table table--compact">
                    <thead><tr><th><?= e(t('cabinet.login_time')) ?></th><th><?= e(t('cabinet.login_ip')) ?></th><th><?= e(t('cabinet.login_device')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($logins as $l): ?>
                        <tr>
                            <td><?= ltime(strtotime((string) $l['login_time']), 'd.m.Y H:i') ?></td>
                            <td><code><?= e($l['ip_address']) ?></code></td>
                            <td class="table__ua" title="<?= e($l['user_agent']) ?>"><?= e(\Sam\Auth\Sessions::device((string) $l['user_agent'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </section>
        </div>
    </div>
</div>
<?= \Sam\Core\View::partial('avatar_dialog', ['back' => '/settings']) ?>
