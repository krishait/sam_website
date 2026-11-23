<?php
/**
 * Cabinet → Завдання: the monthly check-in calendar (CheckinCalendar). Today: «Відмітитися»; a missed day of this month:
 * buy back for G-Coins; marked days ✔; later days show their reward. Extra rewards for marked days under the grid.
 */
use Sam\Auth\Auth;
use Sam\Controller\BattlePassController;
use Sam\Domain\CheckinCalendar;
use Sam\Repo\ShopRepo;

if (!CheckinCalendar::enabled()) {
    return;
}
$st = CheckinCalendar::state((int) Auth::id());
$icon = static function (?array $r): string {
    if ($r === null) {
        return '&#183;';
    }
    if ($r['type'] === 'item' && ($row = BattlePassController::item((int) $r['item'])) !== null) {
        return '<img src="' . e(ShopRepo::iconUrl((string) $row['icon'])) . '" alt="" width="34" height="34" loading="lazy">';
    }
    return reward_symbol($r);
};
$monthNum = (int) substr($st['month'], 5, 2);
?>
<section class="calendar card" id="calendar">
    <div class="streak__head">
        <h2 class="treasury__title">&#128197; <?= e(t('cal.title')) ?> · <?= e(t('month.' . $monthNum)) ?></h2>
        <span class="muted"><?= e(t('cal.marked', ['n' => $st['count'], 'of' => $st['days']])) ?></span>
    </div>
    <ol class="calendar__grid calendar__grid--weeks">
        <?php for ($wd = 1; $wd <= 7; $wd++): ?><li class="calendar__wd <?= $wd >= 6 ? 'is-weekend' : '' ?>" aria-hidden="true"><?= e(t('event.day_' . $wd)) ?></li><?php endfor; ?>
        <?php for ($i = 1; $i < (int) date('N', strtotime($st['month'] . '-01')); $i++): ?><li class="calendar__blank" aria-hidden="true"></li><?php endfor; ?>
        <?php for ($d = 1; $d <= $st['days']; $d++): $r = CheckinCalendar::reward($d); $kind = $st['marked'][$d] ?? null;
            $cls = $kind !== null ? 'is-marked' : ($d === $st['today'] ? 'is-today' : ($d < $st['today'] ? 'is-missed' : 'is-later')); ?>
            <li class="calendar__day <?= $cls ?>" title="<?= e($r !== null ? BattlePassController::rewardLabel($r) : '') ?>">
                <span class="calendar__num"><?= $d ?></span>
                <span class="calendar__icon"><?= $icon($r) ?></span>
                <?php if ($r !== null): ?><span class="calendar__label"><?= e(BattlePassController::rewardLabel($r)) ?></span><?php endif; ?>
                <?php if ($kind !== null): ?>
                    <span class="calendar__state">&#10004;<?= $kind === 'bought' ? ' ' . e(t('cal.bought')) : '' ?></span>
                <?php elseif ($d === $st['today']): ?>
                    <form method="post" action="/cabinet/calendar/mark"><?= csrf_field() ?><button type="submit" class="btn btn--primary btn--sm" title="<?= e(t('cal.mark')) ?>"><span class="calendar__btn-full"><?= e(t('cal.mark')) ?></span><span class="calendar__btn-short" aria-hidden="true">&#10004;</span></button></form>
                <?php elseif ($d < $st['today']): ?>
                    <form method="post" action="/cabinet/calendar/buy" data-confirm="<?= e(t('cal.buy_confirm', ['n' => $st['price']])) ?>"><?= csrf_field() ?><input type="hidden" name="day" value="<?= $d ?>">
                        <button type="submit" class="btn btn--ghost btn--sm" title="<?= e(t('cal.buy', ['n' => $st['price']])) ?>"><span class="calendar__btn-full"><?= e(t('cal.buy', ['n' => $st['price']])) ?></span><span class="calendar__btn-short" aria-hidden="true">&#8635;<?= (int) $st['price'] ?></span></button></form>
                <?php endif; ?>
            </li>
        <?php endfor; ?>
    </ol>
    <?php if ($st['bonuses'] !== []): ?>
        <div class="calendar__bonuses">
            <span class="calendar__bonuses-title"><?= e(t('cal.bonuses')) ?>:</span>
            <?php foreach ($st['bonuses'] as $b): ?>
                <span class="calendar__bonus <?= $b['claimed'] ? 'is-claimed' : ($b['ready'] ? 'is-ready' : '') ?>">
                    <span class="pass__icon"><?= $icon($b['reward']) ?></span>
                    <span><?= e(t('cal.bonus_n', ['n' => (int) $b['days']])) ?> · <?= e(BattlePassController::rewardLabel($b['reward'])) ?></span>
                    <?php if ($b['claimed']): ?><span class="badge badge--ok">&#10004;</span>
                    <?php elseif ($b['ready']): ?><form method="post" action="/cabinet/calendar/bonus"><?= csrf_field() ?><input type="hidden" name="days" value="<?= (int) $b['days'] ?>"><button type="submit" class="btn btn--primary btn--sm"><?= e(t('bp.claim')) ?></button></form>
                    <?php else: ?><span class="muted"><?= e(number(min($st['count'], (int) $b['days']))) ?> / <?= (int) $b['days'] ?></span><?php endif; ?>
                </span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="field__hint"><?= e(t('cal.rules', ['n' => $st['price']])) ?></p>
</section>
