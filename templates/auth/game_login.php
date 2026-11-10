<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('game_login.title')) ?></h1>
<?php if ($state === 'start'): ?>
        <p class="card__subtitle"><?= e(t('game_login.subtitle')) ?></p>
        <p class="field__label"><?= e(t('game_login.code')) ?></p>
        <h2 class="card__title"><?= e(implode(' ', str_split((string) $code))) ?></h2>
        <a class="btn btn--primary btn--block" href="/game/login/<?= e($id) ?>/<?= e($provider) ?>" rel="nofollow"><?= e(t('game_login.' . $provider)) ?></a>
        <p class="auth__switch"><?= e(t('game_login.not_me')) ?></p>
<?php elseif ($state === 'done'): ?>
        <p class="card__subtitle"><?= e(t('game_login.done', ['name' => $name])) ?></p>
    <?php if ($created !== ''): ?>
        <p class="auth__switch"><?= e(t('game_login.created', ['name' => $created])) ?></p>
    <?php endif; ?>
<?php elseif ($state === 'expired'): ?>
        <p class="card__subtitle"><?= e(t('game_login.expired')) ?></p>
<?php else: ?>
        <p class="card__subtitle"><?= e($message) ?></p>
        <p class="auth__switch"><?= e(t('game_login.retry')) ?></p>
<?php endif; ?>
    </div>
</section>
