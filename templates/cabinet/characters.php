<?php
/** Кабінет → Персонажі: every character of the account (cabinet_characters) and the choice of the main character. */
use Sam\Repo\CharacterRepo;
use Sam\Repo\MainCharacter;
?>
<div class="container">
    <header class="store__head">
        <h1 class="sr-only"><?= e(t('cabinet.characters')) ?></h1>
        <a class="btn btn--ghost btn--sm" href="/cabinet">&larr; <?= e(t('cabinet.title')) ?></a>
    </header>

    <?php if ($characters && MainCharacter::ready()): ?>
        <form method="post" action="/cabinet/main-character" class="card server-pick main-pick" id="main-char">
            <?= csrf_field() ?>
            <label for="main_char" class="server-pick__label"><?= e(t('mainchar.label')) ?></label>
            <select id="main_char" name="character" class="input input--select" data-autosubmit>
                <?php if ($mainRef === null): ?><option value="" selected disabled><?= e(t('mainchar.choose')) ?></option><?php endif; ?>
                <?php foreach ($characters as $c): ?>
                    <option value="<?= e(CharacterRepo::ref($c)) ?>"<?= CharacterRepo::ref($c) === $mainRef ? ' selected' : '' ?>><?= e(char_name($c) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn--ghost btn--sm" data-autosubmit-fallback><?= e(t('cases.server_save')) ?></button>
            <p class="field__hint"><?= e(t('mainchar.hint')) ?></p>
        </form>
    <?php endif; ?>

    <section class="section" id="characters" data-char-section>
        <?= \Sam\Core\View::partial('cabinet_characters', ['characters' => $characters]) ?>
    </section>
</div>
