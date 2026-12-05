<?php use Sam\Core\Session; ?>
<section class="auth">
    <div class="card auth__card">
        <h1 class="card__title"><?= e(t('promo.title')) ?></h1>
        <p class="card__subtitle"><?= e(t('promo.subtitle')) ?></p>
        <?php if (!$characters): ?>
            <p class="muted"><?= e(t('inventory.no_chars')) ?></p>
        <?php else: ?>
            <form method="post" action="/promo" class="form">
                <?= csrf_field() ?>
                <label class="field">
                    <span class="field__label"><?= e(t('promo.code')) ?></span>
                    <input class="input input--mono" name="code" value="<?= e(Session::old('code') ?: mb_substr(\Sam\Core\Request::current()?->query('code') ?? '', 0, 25)) ?>" maxlength="25" required autocomplete="off" spellcheck="false" autofocus>
                </label>
                <label class="field">
                    <span class="field__label"><?= e(t('inventory.character')) ?></span>
                    <select class="input input--select input--full" name="character" required>
                        <?php foreach ($characters as $c): ?>
                            <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(($c['HostPlayerName'] ?: $c['CharacterName']) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn btn--primary btn--block"><?= e(t('promo.redeem')) ?></button>
            </form>
            <p class="field__hint"><?= e(t('promo.also_in_game')) ?></p>
        <?php endif; ?>
        <?php [$backHref, $backLabel] = back_to("promo"); ?>
        <p class="auth__switch"><a href="<?= e($backHref) ?>">&larr; <?= e($backLabel) ?></a></p>
    </div>
</section>
