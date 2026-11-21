<?php
/** Running scheduled events (and those starting within a day) on every page but the admin ones: what, link, countdown. */
use Sam\Domain\Events;

$path = \Sam\Core\Request::current()?->path ?? '';
$list = str_starts_with($path, '/admin') ? [] : Events::active(true);
// The holiday calendar while it runs (not on the cabinet itself, where its card is): gift of the day.
$holiday = !str_starts_with($path, '/admin') && $path !== '/cabinet' && \Sam\Domain\HolidayCalendar::active()
    && (!\Sam\Auth\Auth::check() || \Sam\Domain\HolidayCalendar::todayOpen((int) \Sam\Auth\Auth::id()));
// The account's birthday gift, until it is taken (not on the cabinet itself).
$bday = !str_starts_with($path, '/admin') && $path !== '/cabinet' && \Sam\Auth\Auth::check() ? \Sam\Domain\AccountBirthday::current(\Sam\Auth\Auth::user()) : null;
$bday = $bday !== null && !$bday['claimed'] ? $bday : null;
if (!$list && !$holiday && !$bday) {
    return;
}
$now = time();
?>
<div class="event-banners">
    <?php if ($bday): ?>
        <div class="event-banner event-banner--bday is-live" data-event-banner="bday-<?= (int) $bday['years'] ?>">
            <span class="event-banner__icon" aria-hidden="true">&#127874;</span>
            <div class="event-banner__body">
                <strong class="event-banner__title"><?= e(t('bday.title_n', ['n' => $bday['years']])) ?></strong>
                <span class="event-banner__text"><?= e(t('bday.banner')) ?></span>
            </div>
            <a class="btn btn--primary btn--sm event-banner__go" href="/cabinet#birthday"><?= e(t('bday.take')) ?></a>
            <button type="button" class="alert__close event-banner__close" data-event-hide aria-label="<?= e(t('common.close')) ?>">&times;</button>
        </div>
    <?php endif; ?>
    <?php if ($holiday): $hs = \Sam\Domain\HolidayCalendar::settings(); ?>
        <div class="event-banner event-banner--holiday holiday--<?= e($hs['theme']) ?> is-live" data-event-banner="holiday-<?= e($hs['start']) ?>-<?= \Sam\Domain\HolidayCalendar::today() ?>">
            <span class="event-banner__icon" aria-hidden="true"><?= \Sam\Domain\HolidayCalendar::icon() ?></span>
            <div class="event-banner__body">
                <strong class="event-banner__title"><?= e(\Sam\Domain\HolidayCalendar::title()) ?></strong>
                <span class="event-banner__text"><?= e(t('hcal.banner')) ?></span>
            </div>
            <a class="btn btn--primary btn--sm event-banner__go" href="/cabinet#holiday"><?= e(t('hcal.take')) ?></a>
            <button type="button" class="alert__close event-banner__close" data-event-hide aria-label="<?= e(t('common.close')) ?>">&times;</button>
        </div>
    <?php endif; ?>
    <?php foreach ($list as $ev): $live = $ev['start'] <= $now; $left = max(0, ($live ? $ev['end'] : $ev['start']) - $now); $p = $ev['params'];
        [$icon, $text, $href] = match ($ev['type']) {
            'xp' => ['&#9889;', t('event.xp_text', ['m' => rtrim(rtrim(number_format((float) $p['mult'], 2, '.', ''), '0'), '.')]), '/cabinet#pass'],
            'topup' => ['&#128176;', t('event.topup_text', ['n' => (int) $p['percent']]), '/topup'],
            'discount' => ['&#127991;', t('event.discount_text', ['n' => (int) $p['percent']]) . ($p['categories'] ? ': ' . implode(', ', array_map(static fn ($c) => \Sam\Repo\ShopCategories::label($c), $p['categories'])) : ''), '/shop'],
            default => ['&#127873;', t('event.case_text'), '/cabinet#cases'],
        }; ?>
        <div class="event-banner event-banner--<?= e($ev['type']) ?> <?= $live ? 'is-live' : '' ?>" data-event-banner="<?= (int) $ev['id'] ?>-<?= $ev['start'] ?>-<?= $ev['end'] ?>">
            <span class="event-banner__icon" aria-hidden="true"><?= $icon ?></span>
            <div class="event-banner__body">
                <strong class="event-banner__title"><?= e(Events::title($ev)) ?></strong>
                <span class="event-banner__text"><?= e($text) ?></span>
            </div>
            <span class="event-banner__time"><?= e(t($live ? 'event.ends_in' : 'event.starts_in')) ?> <?= countdown($left) ?></span>
            <?php if ($live): ?><a class="btn btn--primary btn--sm event-banner__go" href="<?= e($href) ?>"><?= e(t('event.go')) ?></a><?php endif; ?>
            <button type="button" class="alert__close event-banner__close" data-event-hide aria-label="<?= e(t('common.close')) ?>">&times;</button>
        </div>
    <?php endforeach; ?>
</div>
