<?php
/** Running scheduled events (and those starting within a day) on every page but the admin ones: what, link, countdown. */
use Sam\Domain\Events;

$path = \Sam\Core\Request::current()?->path ?? '';
$list = str_starts_with($path, '/admin') ? [] : Events::active(true);
if (!$list) {
    return;
}
$now = time();
?>
<div class="event-banners">
    <?php foreach ($list as $ev): $live = $ev['start'] <= $now; $left = max(0, ($live ? $ev['end'] : $ev['start']) - $now); $p = $ev['params'];
        [$icon, $text, $href] = match ($ev['type']) {
            'xp' => ['&#9889;', t('event.xp_text', ['m' => rtrim(rtrim(number_format((float) $p['mult'], 2, '.', ''), '0'), '.')]), '/cabinet#pass'],
            'discount' => ['&#127991;', t('event.discount_text', ['n' => (int) $p['percent']]) . ($p['categories'] ? ': ' . implode(', ', array_map(static fn ($c) => t('category.' . $c), $p['categories'])) : ''), '/shop'],
            default => ['&#127873;', t('event.case_text'), '/cabinet#cases'],
        }; ?>
        <div class="event-banner event-banner--<?= e($ev['type']) ?> <?= $live ? 'is-live' : '' ?>" data-event-banner="<?= (int) $ev['id'] ?>-<?= $ev['start'] ?>-<?= $ev['end'] ?>">
            <span class="event-banner__icon" aria-hidden="true"><?= $icon ?></span>
            <div class="event-banner__body">
                <strong class="event-banner__title"><?= e(Events::title($ev)) ?></strong>
                <span class="event-banner__text"><?= e($text) ?></span>
            </div>
            <span class="event-banner__time"><?= e(t($live ? 'event.ends_in' : 'event.starts_in')) ?> <strong data-countdown="<?= $left ?>"><?= e(t('gw.time', ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60)])) ?></strong></span>
            <?php if ($live): ?><a class="btn btn--primary btn--sm event-banner__go" href="<?= e($href) ?>"><?= e(t('event.go')) ?></a><?php endif; ?>
            <button type="button" class="alert__close event-banner__close" data-event-hide aria-label="<?= e(t('common.close')) ?>">&times;</button>
        </div>
    <?php endforeach; ?>
</div>
