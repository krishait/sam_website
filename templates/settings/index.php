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

    <div class="settings-grid">
        <section class="card settings-card" id="profile">
            <h2 class="settings-card__title"><?= e(t('settings.profile')) ?></h2>

            <div class="avatar-row">
                <span class="vip-frame vip-frame--md"><img class="vip-photo" src="<?= e($avatar ?? asset('img/ui/avatar.webp')) ?>" alt="" width="84" height="84"></span>
                <form method="post" action="/settings/avatar" enctype="multipart/form-data" class="form avatar-form">
                    <?= csrf_field() ?>
                    <label class="field">
                        <span class="field__label"><?= e(t('settings.avatar')) ?></span>
                        <input class="input input--file" type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <span class="field__hint"><?= e(t('settings.avatar_hint')) ?></span>
                    </label>
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('settings.upload')) ?></button>
                </form>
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
                <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
            </form>
        </section>

        <section class="card settings-card settings-card--wide" id="avatars">
            <h2 class="settings-card__title"><?= e(t('avatars.title')) ?></h2>
            <nav class="tabs" aria-label="<?= e(t('avatars.title')) ?>">
                <a class="tab <?= $avTab === 'stock' ? 'is-active' : '' ?>" href="/settings#avatars"><?= e(t('avatars.tab_stock')) ?></a>
                <a class="tab <?= $avTab === 'players' ? 'is-active' : '' ?>" href="/settings?av=players#avatars"><?= e(t('avatars.tab_players')) ?></a>
            </nav>
            <?php
            $choices = [];
            if ($avTab === 'stock') {
                foreach ($stockAvatars as $f) {
                    $choices[] = ['stock:' . $f, \Sam\Domain\AvatarGallery::stockUrl($f), $currentPhoto === 'uploads/avatars/' . $f];
                }
            } else {
                foreach ($playerAvatars as $p) {
                    $choices[] = ['h:' . $p['hash'], $p['url'], $currentPhoto === $p['photo']];
                }
            }
            ?>
            <?php if (!$choices): ?>
                <p class="muted"><?= e(t('avatars.empty')) ?></p>
            <?php else: ?>
                <div class="avatar-pick">
                    <?php foreach ($choices as [$value, $url, $isCurrent]): ?>
                        <form method="post" action="/settings/avatar/pick" class="avatar-pick__item <?= $isCurrent ? 'is-current' : '' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="choice" value="<?= e($value) ?>">
                            <button type="submit" class="avatar-pick__btn" title="<?= e($isCurrent ? t('avatars.current') : t('avatars.choose')) ?>" <?= $isCurrent ? 'disabled' : '' ?>>
                                <img src="<?= e($url) ?>" alt="<?= e(t('avatars.choose')) ?>" width="84" height="84" loading="lazy">
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($avTab === 'players' && $avPages > 1): ?>
                <nav class="pager" aria-label="<?= e(t('shop.pages')) ?>">
                    <?php for ($i = 1; $i <= $avPages; $i++): ?>
                        <a class="pager__page <?= $i === $avPage ? 'is-active' : '' ?>" href="/settings?av=players&amp;ap=<?= $i ?>#avatars"><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </section>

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
</div>
