<?php
/**
 * Cabinet: the holiday calendar while it runs (HolidayCalendar). Today: «Забрати подарунок»; a missed day: buy back for
 * G-Coins (when the admin set a price); taken days ✔; later days show their gift. The grand prize under the grid.
 */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\HolidayCalendar;
use Sam\Repo\ShopRepo;

if (!HolidayCalendar::active()) {
    return;
}
$st = HolidayCalendar::state((int) Auth::id());
$s = HolidayCalendar::settings();
$icon = static function (?array $r): string {
    if ($r === null) {
        return '&#183;';
    }
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="34" height="34" loading="lazy">';
    }
    return reward_symbol($r);
};
$start = new DateTimeImmutable($s['start'], app_tz());
$need = HolidayCalendar::grandDays();
?>
<section class="calendar card holiday holiday--<?= e($s['theme']) ?>" id="holiday">
    <div class="streak__head">
        <h2 class="treasury__title"><span class="holiday__icon" aria-hidden="true"><?= HolidayCalendar::icon() ?></span> <?= e(HolidayCalendar::title()) ?></h2>
        <span class="muted"><?= e(t('hcal.taken', ['n' => $st['count'], 'of' => $st['days']])) ?> · <?= t_html('hcal.until', ['t' => ltime(strtotime($s['end'] . ' 23:59'), 'd.m')]) ?></span>
    </div>
    <ol class="calendar__grid calendar__grid--weeks">
        <?php for ($wd = 1; $wd <= 7; $wd++): ?><li class="calendar__wd <?= $wd >= 6 ? 'is-weekend' : '' ?>" aria-hidden="true"><?= e(t('event.day_' . $wd)) ?></li><?php endfor; ?>
        <?php for ($i = 1; $i < (int) $start->format('N'); $i++): ?><li class="calendar__blank" aria-hidden="true"></li><?php endfor; ?>
        <?php for ($d = 1; $d <= $st['days']; $d++): $r = HolidayCalendar::reward($d); $kind = $st['taken'][$d] ?? null;
            $cls = $kind !== null ? 'is-marked' : ($d === $st['today'] ? 'is-today' : ($d < $st['today'] ? 'is-missed' : 'is-later')); ?>
            <li class="calendar__day <?= $cls ?>" title="<?= e($r !== null ? BattlePassController::rewardLabel($r) : '') ?>">
                <?php $date = $start->modify('+' . ($d - 1) . ' day'); ?>
                <span class="calendar__num"><span class="calendar__btn-full"><?= e($date->format('d.m')) ?></span><span class="calendar__btn-short"><?= e($date->format('j')) ?></span></span>
                <span class="calendar__icon"><?= $icon($r) ?></span>
                <?php if ($r !== null): ?><span class="calendar__label"><?= e(BattlePassController::rewardLabel($r)) ?></span><?php endif; ?>
                <?php if ($kind !== null): ?>
                    <span class="calendar__state">&#10004;<?= $kind === 'bought' ? ' ' . e(t('cal.bought')) : '' ?></span>
                <?php elseif ($d === $st['today']): ?>
                    <form method="post" action="/cabinet/holiday/take"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm" title="<?= e(t('hcal.take')) ?>"><span class="calendar__btn-full"><?= e(t('hcal.take')) ?></span><span class="calendar__btn-short" aria-hidden="true">&#127873;</span></button></form>
                <?php elseif ($d < $st['today'] && $s['price'] > 0): ?>
                    <form method="post" action="/cabinet/holiday/buy" data-confirm="<?= e(t('cal.buy_confirm', ['n' => $s['price']])) ?>"><?= csrf_field() ?><input type="hidden" name="day" value="<?= $d ?>">
                        <button type="submit" class="btn btn--ghost btn--sm" title="<?= e(t('cal.buy', ['n' => $s['price']])) ?>"><span class="calendar__btn-full"><?= e(t('cal.buy', ['n' => $s['price']])) ?></span><span class="calendar__btn-short" aria-hidden="true">&#8635;<?= (int) $s['price'] ?></span></button></form>
                <?php endif; ?>
            </li>
        <?php endfor; ?>
    </ol>
    <?php if ($need > 0): ?>
        <div class="calendar__bonuses">
            <span class="calendar__bonuses-title"><?= e(t('hcal.grand')) ?>:</span>
            <span class="calendar__bonus <?= $st['grand'] !== null ? 'is-claimed' : ($st['count'] >= $need ? 'is-ready' : '') ?>">
                <span class="pass__icon"><?= $icon($s['grand']) ?></span>
                <span><?= e(t('hcal.grand_n', ['n' => $need])) ?> · <?= e(BattlePassController::rewardLabel($s['grand'])) ?></span>
                <?php if ($st['grand'] !== null): ?><span class="badge badge--ok">&#10004;</span>
                <?php elseif ($st['count'] >= $need): ?><form method="post" action="/cabinet/holiday/grand"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                <?php else: ?><span class="muted"><?= (int) $st['count'] ?> / <?= $need ?></span><?php endif; ?>
            </span>
        </div>
    <?php endif; ?>
    <p class="field__hint"><?= e($s['price'] > 0 ? t('hcal.rules_buy', ['n' => $s['price']]) : t('hcal.rules')) ?></p>
</section>
