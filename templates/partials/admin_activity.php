<?php
/** Admin → Огляд: top 10 accounts by activity in the last 24 hours and accounts with abnormal activity (Admin\ActivityWatch). */
use Sam\Admin\ActivityWatch;

$userLink = static fn (array $u): string => '<a href="/admin/users/' . (int) $u['id'] . '">' . e($u['name']) . '</a>';
$reason = static function (array $w) use ($userLink): string {
    [$rule, $p] = $w;
    $text = match ($rule) {
        'burst' => t('watch.r_burst', ['n' => $p['n'], 'm' => $p['m']]),
        'chat_burst' => t('watch.r_chat_burst', ['n' => $p['n'], 'm' => $p['m']]),
        'ip' => t('watch.r_ip', ['ip' => $p['ip'], 'n' => $p['n']]),
        'repeat_item' => t('watch.r_repeat_item', ['a' => t('watch.a_' . $p['a']), 'item' => $p['item'], 'n' => $p['n']]),
        'repeat_pay' => t('watch.r_repeat_pay', ['a' => $p['a'], 'amount' => number($p['amount']), 'n' => $p['n']]),
        'sends' => t('watch.r_sends', ['n' => $p['n'], 'c' => $p['c']]),
        default => $rule,
    };
    $html = e($text);
    if (!empty($p['others'])) {
        $html .= ': ' . implode(', ', array_map($userLink, array_slice($p['others'], 0, 12))) . (count($p['others']) > 12 ? ' …' : '');
    }
    return $html;
};
?>
<section class="section" id="activity">
    <div class="watch__head">
        <h2 class="section__title"><?= e(t('watch.top_title')) ?></h2>
        <span class="muted watch__at"><?= e(t('watch.counted', ['t' => ltime_text($report['at'], 'H:i')])) ?> · <a href="/admin?watch=fresh#activity"><?= e(t('watch.refresh')) ?></a></span>
    </div>
    <?php if (!$report['top']): ?>
        <div class="empty card"><p><?= e(t('watch.top_empty')) ?></p></div>
    <?php else: ?>
        <div class="card table-card"><table class="table table--compact watch__table">
            <thead><tr><th>#</th><th><?= e(t('watch.account')) ?></th><th class="num"><?= e(t('watch.total')) ?></th>
                <?php foreach (ActivityWatch::KINDS as $k): ?><th class="num"><?= e(t('watch.k_' . $k)) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php foreach ($report['top'] as $i => $u): ?>
                    <tr><td><?= $i + 1 ?></td><td><?= $userLink($u) ?></td><td class="num"><strong><?= number($u['total']) ?></strong></td>
                        <?php foreach (ActivityWatch::KINDS as $k): ?><td class="num"><?= isset($u['kinds'][$k]) ? number($u['kinds'][$k]) : '<span class="muted">—</span>' ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>

    <h2 class="section__title"><?= e(t('watch.flags_title')) ?> <?php if ($report['flags']): ?><span class="badge badge--warn"><?= count($report['flags']) ?></span><?php endif; ?></h2>
    <?php if (!$report['flags']): ?>
        <div class="empty card"><p><?= e(t('watch.flags_empty')) ?></p></div>
    <?php else: ?>
        <div class="card table-card"><table class="table table--compact">
            <thead><tr><th><?= e(t('watch.account')) ?></th><th><?= e(t('watch.why')) ?></th></tr></thead>
            <tbody>
                <?php foreach ($report['flags'] as $f): ?>
                    <tr><td><?= $userLink($f) ?><?php if ($f['staff']): ?> <span class="muted">(<?= e(t('watch.staff')) ?>)</span><?php endif; ?></td>
                        <td><ul class="watch__why"><?php foreach ($f['why'] as $w): ?><li><?= $reason($w) ?></li><?php endforeach; ?></ul></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <details class="watch__rules">
        <summary><?= e(t('watch.rules_title')) ?></summary>
        <ul>
            <li><?= e(t('watch.rule_burst', ['n' => ActivityWatch::BURST, 'c' => ActivityWatch::CHAT_BURST])) ?></li>
            <li><?= e(t('watch.rule_ip', ['n' => ActivityWatch::IP_ACCOUNTS, 'd' => ActivityWatch::IP_DAYS])) ?></li>
            <li><?= e(t('watch.rule_repeat', ['n' => ActivityWatch::REPEAT, 'p' => ActivityWatch::PAY_REPEAT])) ?></li>
            <li><?= e(t('watch.rule_sends', ['n' => ActivityWatch::SENDS, 'c' => ActivityWatch::SEND_CHARS])) ?></li>
            <li><?= e(t('watch.rule_note')) ?></li>
        </ul>
    </details>
</section>
