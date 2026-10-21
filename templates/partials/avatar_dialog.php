<?php
/**
 * The avatar dialog, opened by clicking your own avatar ([data-avatar-open]). $back: page to return to after a
 * pick or upload. ?pick=1 renders it already open (no-JS fallback, or after an upload error).
 */
use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Domain\AvatarGallery;

$req = Request::current();
$open = $req?->query('pick') === '1';
$data = AvatarGallery::pickerData($open ? (string) $req->query('av') : 'stock', $open ? (int) $req->query('ap') : 1, (string) (Auth::user()['photo'] ?? ''));
?>
<dialog class="sheet avatar-dialog" id="avatars" data-avatar-dialog aria-labelledby="avatar-dialog-title" <?= $open ? 'open' : '' ?>>
    <a class="sheet__close" href="<?= e($back) ?>" data-avatar-close aria-label="<?= e(t('common.close')) ?>">&times;</a>
    <h2 class="settings-card__title" id="avatar-dialog-title"><?= e(t('avatars.title')) ?></h2>
    <div class="avatar-dialog__body" data-avatar-body>
        <?= \Sam\Core\View::partial('avatar_picker', $data + ['back' => $back]) ?>
    </div>
</dialog>
