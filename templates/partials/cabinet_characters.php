<?php
use Sam\Core\Config;
use Sam\Domain\CharacterSync;
use Sam\Repo\CharacterRepo;

$serverNames = Config::get('servers', []);
$syncServers = CharacterSync::servers();
?>
<div class="section__head">
    <h2 class="section__title"><?= e(t('cabinet.characters')) ?></h2>
    <form method="post" action="/cabinet/characters/sync" class="inline-form" data-char-sync>
        <?= csrf_field() ?>
        <button type="submit" class="btn btn--ghost btn--sm" title="<?= e(t('chars.sync_hint')) ?>">&#8635; <?= e(t('chars.sync')) ?></button>
    </form>
</div>
<p class="muted chars__status" data-char-status hidden></p>
<?php if (!$characters): ?>
    <div class="empty card">
        <p><?= e(t('cabinet.no_characters')) ?></p>
    </div>
<?php else: ?>
    <div class="char-grid">
        <?php foreach ($characters as $c):
            $last = CharacterRepo::lastLogin($c['LastLoginTime']);
            $name = char_name($c);
            $level = $c['HostPlayerLevel'] ?: ($c['Level'] ?: '—');
            $cluster = (int) $c['ServerClusterId'];
        ?>
            <article class="char card">
                <header class="char__head">
                    <?php $prof = (int) ($c['Profession'] ?? 0); $classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade']; ?>
                    <?php if (isset($classKeys[$prof])): ?>
                        <img class="char__class" src="<?= e(asset('img/class/icon-' . $prof . '.webp')) ?>" alt="<?= e(t('class.' . $classKeys[$prof])) ?>" title="<?= e(t('class.' . $classKeys[$prof])) ?>" width="38" height="38">
                    <?php else: ?>
                        <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $name, 0, 1))) ?></span>
                    <?php endif; ?>
                    <div>
                        <h3 class="char__name"><a href="/character/<?= $cluster ?>/<?= e((string) $c['CharacterId']) ?>"><?= e($name) ?></a> <?= guild_tag($cluster, (string) $c['CharacterId']) ?></h3>
                        <p class="char__server"><?= e($c['ServerName'] ?: ($serverNames[$cluster] ?? t('cabinet.server_n', ['n' => $cluster]))) ?> · ID <?= e((string) $c['CharacterId']) ?></p>
                    </div>
                    <form method="post" action="/cabinet/characters/remove" class="inline-form char__remove" data-confirm="<?= e(t('chars.remove_confirm', ['name' => $name])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="server" value="<?= $cluster ?>"><input type="hidden" name="char" value="<?= e((string) $c['CharacterId']) ?>">
                        <button type="submit" class="msg__del-btn" title="<?= e(t('chars.remove')) ?>" aria-label="<?= e(t('chars.remove')) ?>">&times;</button>
                    </form>
                </header>
                <dl class="char__stats">
                    <div><dt><?= e(t('cabinet.level')) ?></dt><dd><?= e($level) ?></dd></div>
                    <div><dt><?= e(t('cabinet.power')) ?></dt><dd><?= (int) $c['HostPlayerFightPower'] > 0 ? e(number((int) $c['HostPlayerFightPower'])) : '—' ?></dd></div>
                    <div><dt><?= e(t('cabinet.last_seen')) ?></dt><dd><?= $last ? e(date('d.m.Y H:i', $last)) : '—' ?></dd></div>
                </dl>
                <?php if (!empty($c['GameWorldInstInfoName'])): ?>
                    <p class="char__where"><?= e(t('cabinet.location')) ?>: <?= e($c['GameWorldInstInfoName']) ?></p>
                <?php endif; ?>
                <?php $gear = \Sam\Domain\GameRankings::forRole($cluster, (string) $c['CharacterId']); ?>
                <?php if ($gear['equip']): ?>
                    <p class="char__gear">
                        <span class="char__gear-label"><?= e(t('charpage.equip')) ?></span>
                        <?php foreach ($gear['equip'] as $it): ?><span class="gear-dot rarity--<?= e($it['rarity']) ?>" title="<?= e(item_tip($it)) ?>"></span><?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <?php if ($gear['mounts'] || $gear['charged'] > 0): ?>
                    <p class="char__where">
                        <?php if ($gear['mounts']): ?><?= e(t('chars.mounts', ['n' => $gear['mounts']['count'], 'best' => $gear['mounts']['best']])) ?><?php if ($gear['mounts']['best_name']): ?> (<?= e($gear['mounts']['best_name']) ?>)<?php endif; ?><?php endif; ?>
                        <?php if ($gear['mounts'] && $gear['charged'] > 0): ?> · <?php endif; ?>
                        <?php if ($gear['charged'] > 0): ?><?= e(t('chars.charged', ['n' => number($gear['charged'])])) ?><?php endif; ?>
                    </p>
                <?php endif; ?>
                <a class="char__more" href="/character/<?= $cluster ?>/<?= e((string) $c['CharacterId']) ?>"><?= e(t('chars.more')) ?> &rarr;</a>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($syncServers): ?>
    <details class="chars__add">
        <summary><?= e(t('chars.add_title')) ?></summary>
        <form method="post" action="/cabinet/characters/add" class="form--inline">
            <?= csrf_field() ?>
            <select class="input input--select" name="server" aria-label="<?= e(t('promo.server')) ?>">
                <?php foreach ($syncServers as $id => $sname): ?><option value="<?= (int) $id ?>"><?= e($sname) ?></option><?php endforeach; ?>
            </select>
            <input class="input" name="char" required pattern="[0-9]{1,20}" inputmode="numeric" placeholder="<?= e(t('chars.id_placeholder')) ?>">
            <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('chars.add')) ?></button>
        </form>
        <p class="field__hint"><?= e(t('chars.add_hint')) ?></p>
    </details>
<?php endif; ?>
