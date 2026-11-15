<?php
use Sam\Auth\Auth;
use Sam\Domain\Account;
use Sam\Domain\Chat;

$me = Auth::user();
$link = static fn (string $c, string $label, string $extra = '', int $badge = 0) =>
    '<a class="chat-nav__item ' . ($c === $channel ? 'is-active' : '') . '" href="/chat/' . e($c) . '">' . $extra . '<span class="chat-nav__label">' . e($label) . '</span>'
    . ($badge > 0 ? '<span class="chat-nav__badge">' . $badge . '</span>' : '') . '</a>';
$isCreator = $ch['type'] === 'group' && ((int) $access['group']['creator_id'] === (int) $me['id'] || Chat::isStaff($me));
?>
<div class="container store chat-page">
    <header class="store__head">
        <div>
            <h1 class="sr-only"><?= e(t('chat.title')) ?></h1>
            <p class="page-sub"><?= e(t('chat.subtitle')) ?></p>
        </div>
    </header>

    <?php /* Phones show one pane: /chat = the list of chats, /chat/{c} = that conversation (with a back arrow). */ ?>
    <div class="chat <?= $opened ? 'chat--open' : 'chat--list' ?>">
        <aside class="chat__side card">
            <nav class="chat-nav" aria-label="<?= e(t('chat.title')) ?>">
                <?= $link('general', t('chat.general'), '<span class="chat-nav__icon" aria-hidden="true">&#127758;</span>') ?>
                <?php if ($supportId !== (int) $me['id']): ?>
                    <?= $link('u' . $supportId, t('chat.support'), '<span class="chat-nav__icon" aria-hidden="true">&#128737;</span>') ?>
                <?php endif; ?>

                <?php if ($supportInbox !== null): /* support staff: the shared support inbox */ ?>
                    <p class="chat-nav__title">&#128737; <?= e(t('chat.support_inbox')) ?></p>
                    <?php if (!$supportInbox): ?><p class="muted chat-nav__empty"><?= e(t('chat.support_inbox_empty')) ?></p><?php endif; ?>
                    <?php foreach ($supportInbox as $cv):
                        $img = '<img class="chat-nav__avatar" src="' . e(Account::avatarOrDefault(['id' => (int) $cv['peer'], 'photo' => $cv['photo']])) . '" alt="" width="24" height="24" loading="lazy">';
                    ?>
                        <?= $link('s' . (int) $cv['peer'], (string) ($cv['realName'] ?: $cv['username']), $img, (int) $cv['unread']) ?>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if ($groups): ?>
                    <p class="chat-nav__title"><?= e(t('chat.groups')) ?></p>
                    <?php foreach ($groups as $g): ?>
                        <?= $link('g' . (int) $g['group_id'], (string) $g['group_name'], '<span class="chat-nav__icon" aria-hidden="true">&#128101;</span>', (int) ($groupUnread[(int) $g['group_id']] ?? 0)) ?>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if ($conversations): ?>
                    <p class="chat-nav__title"><?= e(t('chat.private')) ?></p>
                    <?php foreach ($conversations as $cv):
                        if ((int) $cv['peer'] === $supportId) continue;
                        $img = '<img class="chat-nav__avatar" src="' . e(Account::avatarOrDefault(['id' => (int) $cv['peer'], 'photo' => $cv['photo']])) . '" alt="" width="24" height="24" loading="lazy">';
                    ?>
                        <?= $link('u' . (int) $cv['peer'], (string) ($cv['realName'] ?: $cv['username']), $img, (int) $cv['unread']) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </nav>

            <details class="chat-tools">
                <summary><?= e(t('chat.new_private')) ?></summary>
                <form method="post" action="/chat/start" class="form chat-tools__form">
                    <?= csrf_field() ?>
                    <input class="input" name="username" required maxlength="40" placeholder="<?= e(t('chat.username_placeholder')) ?>" list="chat-user-list" data-chat-user-search autocomplete="off">
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('chat.open')) ?></button>
                </form>
            </details>
            <details class="chat-tools">
                <summary><?= e(t('chat.new_group')) ?></summary>
                <form method="post" action="/chat/groups" class="form chat-tools__form">
                    <?= csrf_field() ?>
                    <input class="input" name="name" required minlength="2" maxlength="60" placeholder="<?= e(t('chat.group_name')) ?>">
                    <input class="input" name="usernames" maxlength="1000" placeholder="<?= e(t('chat.group_members_hint')) ?>">
                    <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('chat.create')) ?></button>
                </form>
            </details>
            <datalist id="chat-user-list"></datalist>
        </aside>

        <section class="chat__main card" data-chat="<?= e($channel) ?>" data-last="<?= $messages ? (int) end($messages)['message_id'] : 0 ?>" data-first="<?= $messages ? (int) $messages[0]['message_id'] : 0 ?>">
            <header class="chat__head">
                <div class="chat__head-top">
                    <a class="chat__back" href="/chat" aria-label="<?= e(t('chat.back')) ?>" title="<?= e(t('chat.back')) ?>">&larr;</a>
                    <h2 class="chat__title"><?= e($access['title']) ?></h2>
                </div>
                <?php if ($ch['type'] === 'user' && (int) $ch['id'] === $supportId): ?>
                    <p class="muted chat__hint"><?= e(t('chat.support_hint')) ?></p>
                <?php elseif ($ch['type'] === 'support'): ?>
                    <p class="muted chat__hint"><?= e(t('chat.support_staff_hint')) ?> <?= profile_link((int) $access['peer']['id'], '@' . $access['peer']['username']) ?></p>
                <?php elseif ($ch['type'] === 'general'): ?>
                    <p class="muted chat__hint"><?= e(t('chat.general_hint')) ?></p>
                <?php endif; ?>
                <?php if ($ch['type'] === 'group'): ?>
                    <details class="chat-members">
                        <summary><?= e(t('chat.members', ['n' => count($members)])) ?></summary>
                        <ul class="chat-members__list">
                            <?php foreach ($members as $mb): ?>
                                <li>
                                    <a href="/chat/u<?= (int) $mb['id'] ?>"><?= e($mb['realName'] ?: $mb['username']) ?></a>
                                    <?php if ((int) $mb['id'] === (int) $access['group']['creator_id']): ?><small class="muted">★</small><?php endif; ?>
                                    <?php if ($isCreator && (int) $mb['id'] !== (int) $me['id']): ?>
                                        <form method="post" action="/chat/<?= e($channel) ?>/members" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                                            <?= csrf_field() ?><input type="hidden" name="op" value="remove"><input type="hidden" name="user" value="<?= (int) $mb['id'] ?>">
                                            <button type="submit" class="msg__del-btn" aria-label="<?= e(t('admin.delete')) ?>">&times;</button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($isCreator): ?>
                            <form method="post" action="/chat/<?= e($channel) ?>/members" class="form--inline">
                                <?= csrf_field() ?><input type="hidden" name="op" value="add">
                                <input class="input" name="username" required placeholder="<?= e(t('chat.username_placeholder')) ?>" list="chat-user-list" data-chat-user-search autocomplete="off">
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('chat.add')) ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="/chat/<?= e($channel) ?>/members" class="inline-form" data-confirm="<?= e(t('admin.sure')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="op" value="leave">
                            <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('chat.leave')) ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </header>

            <div class="chat__log" data-chat-log aria-live="polite">
                <?php if (count($messages) >= 60): ?>
                    <button type="button" class="btn btn--ghost btn--sm chat__older" data-chat-older><?= e(t('chat.older')) ?></button>
                <?php endif; ?>
                <div data-chat-list>
                    <?= \Sam\Core\View::partial('chat_messages', ['messages' => $messages, 'me' => $me, 'channel' => $channel]) ?>
                </div>
                <?php if (!$messages): ?><p class="muted chat__empty" data-chat-empty><?= e(t('chat.empty')) ?></p><?php endif; ?>
            </div>

            <?php if ($access['write']): ?>
                <form method="post" action="/chat/<?= e($channel) ?>/send" enctype="multipart/form-data" class="chat__composer" id="composer" data-chat-form>
                    <?= csrf_field() ?>
                    <textarea class="input chat__input" name="text" rows="2" maxlength="<?= Chat::MAX_TEXT ?>" placeholder="<?= e(t('chat.placeholder')) ?>" data-chat-input></textarea>
                    <label class="btn btn--ghost btn--sm chat__attach" title="<?= e(t('chat.attach')) ?>">&#128247;<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only" data-chat-file></label>
                    <button type="submit" class="btn btn--primary chat__send" title="<?= e(t('chat.send')) ?>" aria-label="<?= e(t('chat.send')) ?>">
                        <svg class="chat__send-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12l16-8-6 16-2.5-6.5z"/><path d="M11.5 13.5L20 4"/></svg>
                        <span class="chat__send-label"><?= e(t('chat.send')) ?></span>
                    </button>
                    <p class="field__hint chat__status" data-chat-status></p>
                </form>
            <?php else: ?>
                <p class="alert alert--warn chat__locked"><span><?= e($access['reason']) ?></span></p>
            <?php endif; ?>
        </section>
    </div>
</div>
