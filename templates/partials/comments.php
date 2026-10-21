<?php
use Sam\Auth\Auth;
use Sam\Domain\Account;
use Sam\Domain\Chat;
use Sam\Domain\Comments;

$me = Auth::user();
$staff = $me !== null && Chat::isStaff($me);
?>
<section class="card comments" id="comments">
    <h2 class="comments__title"><?= e(t('comments.title')) ?> <small class="muted">(<?= count($comments) ?>)</small></h2>
    <?php if (!$comments): ?><p class="muted"><?= e(t('comments.empty')) ?></p><?php endif; ?>
    <?php foreach ($comments as $c): $cid = (int) $c['id']; $type_ = (int) ($c['usertype'] ?? 1); ?>
        <article class="comment comment--d<?= (int) $c['depth'] ?> <?= $type_ === 2 ? 'msg--admin' : ($type_ === 4 ? 'msg--mod' : '') ?>" id="c<?= $cid ?>">
            <img class="msg__avatar" src="<?= e(Account::avatarOrDefault(['id' => (int) $c['user_id'], 'photo' => $c['photo'] ?? null])) ?>" alt="" width="36" height="36" loading="lazy">
            <div class="msg__body">
                <header class="msg__head">
                    <?= profile_link((int) $c['user_id'], (string) ((($c['realName'] ?? '') ?: ($c['username'] ?? '?'))), 'msg__name') ?>
                    <time class="msg__time"><?= e(date('d.m.Y H:i', strtotime((string) $c['created_at']))) ?></time>
                </header>
                <div class="msg__text comment__text"><?= comment_html((string) $c['comment']) ?></div>
                <div class="comment__actions">
                    <?php if ($me): ?>
                        <?php foreach (['like' => '&#128077;', 'dislike' => '&#128078;'] as $r => $icon): ?>
                            <form method="post" action="/comments/react" class="inline-form">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="reaction" value="<?= $r ?>">
                                <button type="submit" class="comment__react <?= $c['mine'] === $r ? 'is-on' : '' ?>"><?= $icon ?> <?= (int) ($r === 'like' ? $c['likes'] : $c['dislikes']) ?></button>
                            </form>
                        <?php endforeach; ?>
                        <details class="comment__reply">
                            <summary><?= e(t('comments.reply')) ?></summary>
                            <form method="post" action="/comments" class="form comment-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="post" value="<?= (int) $post ?>"><input type="hidden" name="parent" value="<?= $cid ?>">
                                <textarea class="input" name="text" rows="2" maxlength="<?= Comments::MAX_TEXT ?>" required></textarea>
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('comments.send')) ?></button>
                            </form>
                        </details>
                        <?php if ($staff || (int) $c['user_id'] === (int) $me['id']): ?>
                            <form method="post" action="/comments/delete" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>">
                                <button type="submit" class="comment__react comment__del"><?= e(t('admin.delete')) ?></button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="muted">&#128077; <?= (int) $c['likes'] ?> &#128078; <?= (int) $c['dislikes'] ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>

    <?php if ($me): ?>
        <form method="post" action="/comments" class="form comment-form comment-form--main">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="post" value="<?= (int) $post ?>"><input type="hidden" name="parent" value="0">
            <textarea class="input" name="text" rows="3" maxlength="<?= Comments::MAX_TEXT ?>" required placeholder="<?= e(t('comments.placeholder')) ?>"></textarea>
            <button type="submit" class="btn btn--primary btn--sm"><?= e(t('comments.send')) ?></button>
        </form>
    <?php else: ?>
        <p class="muted"><a href="/login"><?= e(t('nav.login')) ?></a> — <?= e(t('comments.login_to_comment')) ?></p>
    <?php endif; ?>
</section>
