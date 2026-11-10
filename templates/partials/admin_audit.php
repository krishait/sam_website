<?php if (!$rows): ?>
    <div class="empty card"><p><?= e(t('admin.no_actions')) ?></p></div>
<?php else: ?>
    <div class="card table-card">
        <table class="table table--compact">
            <thead><tr><th><?= e(t('topup.h_date')) ?></th><th><?= e(t('admin.who')) ?></th><th><?= e(t('admin.action')) ?></th><th><?= e(t('admin.target')) ?></th><th><?= e(t('admin.details')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="nowrap"><?= e(date('d.m H:i', strtotime((string) $r['at']))) ?></td>
                    <td><?= e($r['admin']) ?><?php if (($r['role'] ?? '') === 'moderator'): ?> <small class="muted">(<?= e(t('modperm.mod')) ?>)</small><?php endif; ?></td>
                    <td><code><?= e($r['action']) ?></code></td>
                    <td><?php if (!empty($r['target'])): ?><a href="/admin/users/<?= (int) $r['target']['id'] ?>"><?= e($r['target']['username']) ?></a><?php else: ?>—<?php endif; ?></td>
                    <td class="table__details"><?= e(json_encode($r['details'] ?? [], JSON_UNESCAPED_UNICODE)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
