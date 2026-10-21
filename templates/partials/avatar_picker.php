<?php
/**
 * Avatar dialog content: tabs + pictures (or the upload form). Rendered inside the dialog on the page and returned
 * alone by /settings?partial=avatars when the page script switches tabs or pages. Tab links also work without JS:
 * they reopen the page with the dialog open (?pick=1).
 */
use Sam\Domain\AvatarGallery;

$tabUrl = static fn (string $tab, int $page = 1) => $back . '?pick=1&av=' . $tab . ($page > 1 ? '&ap=' . $page : '');
$choices = [];
if ($avTab === 'stock') {
    foreach ($stockAvatars as $f) {
        $choices[] = ['stock:' . $f, AvatarGallery::stockUrl($f), $currentPhoto === 'uploads/avatars/' . $f];
    }
} elseif ($avTab === 'players') {
    foreach ($playerAvatars as $p) {
        $choices[] = ['h:' . $p['hash'], $p['url'], $currentPhoto === $p['photo']];
    }
}
?>
<nav class="tabs avatar-tabs" aria-label="<?= e(t('avatars.title')) ?>">
    <?php foreach (['stock' => t('avatars.tab_stock'), 'players' => t('avatars.tab_players'), 'upload' => t('avatars.tab_upload')] as $tab => $label): ?>
        <a class="tab <?= $avTab === $tab ? 'is-active' : '' ?>" href="<?= e($tabUrl($tab)) ?>" data-avatar-nav <?= $avTab === $tab ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<p class="avatar-dialog__status" data-avatar-status role="status" hidden></p>

<?php if ($avTab === 'upload'): ?>
    <form method="post" action="/settings/avatar" enctype="multipart/form-data" class="form avatar-form">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <label class="field">
            <span class="field__label"><?= e(t('settings.avatar')) ?></span>
            <input class="input input--file" type="file" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" required>
            <span class="field__hint"><?= e(t('settings.avatar_hint')) ?></span>
        </label>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.upload')) ?></button>
    </form>
<?php elseif (!$choices): ?>
    <p class="muted"><?= e(t('avatars.empty')) ?></p>
<?php else: ?>
    <div class="avatar-pick">
        <?php foreach ($choices as [$value, $url, $isCurrent]): ?>
            <form method="post" action="/settings/avatar/pick" class="avatar-pick__item <?= $isCurrent ? 'is-current' : '' ?>" data-avatar-pick>
                <?= csrf_field() ?>
                <input type="hidden" name="choice" value="<?= e($value) ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="avatar-pick__btn" title="<?= e($isCurrent ? t('avatars.current') : t('avatars.choose')) ?>" <?= $isCurrent ? 'disabled' : '' ?>>
                    <img src="<?= e($url) ?>" alt="<?= e(t('avatars.choose')) ?>" width="84" height="84" loading="lazy">
                </button>
            </form>
        <?php endforeach; ?>
    </div>
    <?php if ($avTab === 'players' && $avPages > 1): ?>
        <nav class="pager" aria-label="<?= e(t('shop.pages')) ?>">
            <?php for ($i = 1; $i <= $avPages; $i++): ?>
                <a class="pager__page <?= $i === $avPage ? 'is-active' : '' ?>" href="<?= e($tabUrl('players', $i)) ?>" data-avatar-nav><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
