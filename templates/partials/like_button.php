<?php use Sam\Auth\Auth; ?>
<div class="like" id="like">
    <?php if (Auth::check()): ?>
        <form method="post" action="/likes" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="post" value="<?= (int) $post ?>">
            <button type="submit" class="like__btn <?= $liked ? 'is-on' : '' ?>" aria-pressed="<?= $liked ? 'true' : 'false' ?>">&#10084; <?= (int) $likes ?></button>
        </form>
    <?php else: ?>
        <span class="like__btn">&#10084; <?= (int) $likes ?></span>
    <?php endif; ?>
</div>
