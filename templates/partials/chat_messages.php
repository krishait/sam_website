<?php
use Sam\Domain\Account;
use Sam\Domain\Chat;

$staff = Chat::isStaff($me);
$canTranslate = Chat::canTranslate();
$avatars = [];
$roleClass = [2 => 'msg--admin', 4 => 'msg--mod'];
$supportId = Chat::supportUserId();
$supportStaff = \Sam\Domain\ChatSupport::isMember($me);
$channelType = Chat::channel($channel)['type'] ?? 'general';
foreach ($messages as $m):
    $sid = (int) $m['sender_id'];
    $avatars[$sid] ??= Account::avatarOrDefault(['id' => $sid, 'photo' => $m['photo'] ?? null]);
    $mine = $sid === (int) $me['id'];
    $name = (string) (($m['realName'] ?? '') ?: ($m['username'] ?? '?'));
    $isSupport = $sid === $supportId && $m['group_id'] === null && (int) $m['receiver_id'] !== 0;
    if ($isSupport) {
        $name = t('chat.support') . ($supportStaff && !empty($m['replier']) ? ' · ' . $m['replier'] : '');
        $mine = $channelType === 'support' || $mine; // in the support inbox the staff's own side is «mine»
    }
    $ts = strtotime((string) $m['timestamp']) ?: time();
?>
    <article class="msg <?= $mine ? 'msg--mine' : '' ?> <?= $roleClass[(int) ($m['usertype'] ?? 1)] ?? '' ?>" data-msg="<?= (int) $m['message_id'] ?>">
        <img class="msg__avatar" src="<?= e($avatars[$sid]) ?>" alt="" width="36" height="36" loading="lazy">
        <div class="msg__body">
            <header class="msg__head">
                <?php if ($isSupport): ?>
                    <span class="msg__name">&#128737; <?= e($name) ?></span>
                <?php elseif (!$mine): ?>
                    <?= profile_link($sid, $name, 'msg__name') ?>
                <?php else: ?>
                    <span class="msg__name"><?= e($name) ?></span>
                <?php endif; ?>
                <?php if ($isSupport): ?><?php elseif ((int) ($m['usertype'] ?? 1) === 2): ?><span class="msg__role"><?= e(t('admin.role_2')) ?></span><?php elseif ((int) ($m['usertype'] ?? 1) === 4): ?><span class="msg__role"><?= e(t('admin.role_4')) ?></span><?php endif; ?>
                <span class="msg__time"><?= ltime($ts, date('Y-m-d', $ts) === date('Y-m-d') ? 'H:i' : 'd.m.Y H:i') ?></span>
                <?php if ($mine || $staff): ?>
                    <form method="post" action="/chat/delete" class="inline-form msg__del" data-chat-delete>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int) $m['message_id'] ?>">
                        <input type="hidden" name="c" value="<?= e($channel) ?>">
                        <button type="submit" class="msg__del-btn" title="<?= e(t('admin.delete')) ?>" aria-label="<?= e(t('admin.delete')) ?>">&times;</button>
                    </form>
                <?php endif; ?>
            </header>
            <?php if ((string) $m['message_text'] !== ''): ?>
                <p class="msg__text"><?= chat_text((string) $m['message_text']) ?></p>
                <?php if ($canTranslate && !$mine): ?>
                    <button type="button" class="msg__tr" data-chat-translate="<?= (int) $m['message_id'] ?>"><?= e(t('chat.translate')) ?></button>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ((string) ($m['file_path'] ?? '') !== ''):
                $isImage = (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) $m['file_path']); ?>
                <?php if ($isImage): ?>
                    <a class="msg__image" href="/chat/file/<?= (int) $m['message_id'] ?>" target="_blank" rel="noopener"><img src="/chat/file/<?= (int) $m['message_id'] ?>" alt="" loading="lazy"></a>
                <?php else: ?>
                    <a class="msg__file" href="/chat/file/<?= (int) $m['message_id'] ?>">&#128206; <?= e(basename((string) $m['file_path'])) ?></a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ((string) ($m['media_url'] ?? '') !== '' && !str_contains((string) $m['message_text'], (string) $m['media_url'])): ?>
                <p class="msg__text"><?= chat_text((string) $m['media_url']) ?></p>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
