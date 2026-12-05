<?php
/** One line: when hestia last sent live game data (Domain\GameEvents::lastPush) and today's totals. */
$hp = \Sam\Domain\GameEvents::lastPush();
$stale = $hp !== null && time() - (int) $hp['at'] > 3 * 3600;
?>
<p class="field__hint"><?= $hp === null || $stale ? '&#9888;&#65039;' : '&#128225;' ?> <?= e($hp === null ? t('hestia.never') : t($stale ? 'hestia.stale' : 'hestia.last_push', [
    't' => ltime_text((int) $hp['at']),
    'l' => number((int) ($hp['today']['logins'] ?? 0)), 'r' => number((int) ($hp['today']['roles'] ?? 0)), 'c' => number((int) ($hp['today']['cash'] ?? 0)),
])) ?></p>
