<?php
/** Rows of the notification center (dialog in layout.php). $first: the top of the list (with the empty / not-ready text). */
$icons = ['success' => '&#10004;', 'info' => '&#8505;', 'warn' => '&#9888;', 'error' => '&#10006;'];
?>
<?php if ($first && !$ready): ?>
    <p class="muted notif__empty"><?= e(t('notif.not_ready')) ?></p>
<?php elseif ($first && !$rows): ?>
    <p class="muted notif__empty"><?= e(t('notif.empty')) ?></p>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
    <div class="notif notif--<?= e((string) $r['type']) ?><?= (int) $r['unread'] ? ' is-unread' : '' ?>" data-notif="<?= (int) $r['id'] ?>">
        <span class="notif__icon" aria-hidden="true"><?= $icons[$r['type']] ?? $icons['info'] ?></span>
        <div class="notif__body">
            <?php if (!empty($r['link'])): ?>
                <a class="notif__text" href="<?= e((string) $r['link']) ?>"><?= e((string) $r['message']) ?></a>
            <?php else: ?>
                <p class="notif__text"><?= e((string) $r['message']) ?></p>
            <?php endif; ?>
            <span class="notif__time"><?= e(ago((int) $r['ago'])) ?></span>
        </div>
        <button type="button" class="notif__del" data-notif-del aria-label="<?= e(t('notif.delete')) ?>" title="<?= e(t('notif.delete')) ?>">&times;</button>
    </div>
<?php endforeach; ?>
<?php if ($more): ?>
    <button type="button" class="btn btn--ghost btn--sm notif__more" data-notif-more="<?= (int) end($rows)['id'] ?>"><?= e(t('notif.more')) ?></button>
<?php endif; ?>
