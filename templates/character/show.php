<?php
use Sam\Core\Config;

$name = char_name($c);
$cluster = (int) $c['ServerClusterId'];
$prof = (int) ($c['Profession'] ?? 0);
$classKeys = [1 => 'war', 2 => 'hunter', 3 => 'mage', 4 => 'dancer', 5 => 'archer', 6 => 'blade'];
$faction = match ((string) $c['HostPlayerCampFaction']) { 'CAMP_A' => t('rating.camp_a'), 'CAMP_B' => t('rating.camp_b'), default => '—' };
?>
<div class="container page-wide">
    <article class="card char-page char-page--wide">
        <header class="char__head">
            <?php if (isset($classKeys[$prof])): ?>
                <img class="char__class" src="<?= e(asset('img/class/icon-' . $prof . '.webp')) ?>" alt="" width="48" height="48">
            <?php else: ?>
                <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
            <?php endif; ?>
            <div>
                <h1 class="char-page__name"><?= e($name) ?></h1>
                <p class="char__server"><?= e($c['ServerName'] ?: (string) (Config::get('servers.' . $cluster) ?? $cluster)) ?><?php if (isset($classKeys[$prof])): ?> · <?= e(t('class.' . $classKeys[$prof])) ?><?php endif; ?></p>
                <?php if ($guild = \Sam\Domain\Guilds::ofRole($cluster, (string) $c['CharacterId'])): ?>
                    <p class="char__guild"><?= guild_tag($cluster, (string) $c['CharacterId']) ?> <small class="muted"><?= e(t('guild.rank_' . \Sam\Domain\Guilds::rank($guild['caste']))) ?></small></p>
                <?php endif; ?>
            </div>
        </header>
        <dl class="char__stats">
            <div><dt><?= e(t('cabinet.level')) ?></dt><dd><?= e((string) ($c['HostPlayerLevel'] ?: ($c['Level'] ?: '—'))) ?></dd></div>
            <div><dt><?= e(t('cabinet.power')) ?></dt><dd><?= (int) $c['HostPlayerFightPower'] > 0 ? e(number((int) $c['HostPlayerFightPower'])) : '—' ?></dd></div>
            <div><dt><?= e(t('rating.faction')) ?></dt><dd><?= e($faction) ?></dd></div>
            <div><dt><?= e(t('rating.flowers')) ?></dt><dd><?= e(number((int) $c['HostPlayerFlowers'])) ?></dd></div>
        </dl>
        <?php $gear = \Sam\Domain\GameRankings::forRole($cluster, (string) $c['CharacterId']); ?>
        <?php if ($gear['mounts']): ?>
            <p class="muted"><?= e(t('charpage.mounts', ['n' => $gear['mounts']['count'], 'best' => $gear['mounts']['best'], 'total' => $gear['mounts']['total']])) ?><?php if ($gear['mounts']['best_name']): ?> · <?= e(t('charpage.best_mount', ['name' => $gear['mounts']['best_name']])) ?><?php endif; ?></p>
        <?php endif; ?>
        <?php foreach (['equip' => 'charpage.equip', 'gems' => 'charpage.gems'] as $key => $label): if (!$gear[$key]) continue; ?>
            <section class="char-wallet">
                <h2 class="char-wallet__title"><?= e(t($label)) ?></h2>
                <ul class="char-equip">
                    <?php foreach ($gear[$key] as $it): ?>
                        <li class="rarity--<?= e($it['rarity']) ?>" title="<?= e(item_tip($it)) ?>"><span class="equip-icon"><?php if ($it['icon'] !== ''): ?><img src="<?= e($it['icon']) ?>" alt="" width="26" height="26" loading="lazy"><?php endif; ?></span><span class="char-equip__text"><?= e($it['name']) ?><?php if ($it['stats']): ?><small><?= e(implode(' · ', array_slice(explode("\n", item_tip($it)), 1))) ?></small><?php endif; ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
        <?php if ((int) ($c['owner_id'] ?? 0) > 0): ?>
            <p class="muted"><?= e(t('charpage.owner')) ?>: <a href="/u/<?= (int) $c['owner_id'] ?>" data-profile><?= e(t('charpage.owner_profile')) ?></a></p>
        <?php endif; ?>
        <?php if ($wallet): ?>
            <section class="char-wallet" data-wallet="/character/<?= $cluster ?>/<?= e((string) $c['CharacterId']) ?>/wallet" data-no-answer="<?= e(t('charpage.no_answer')) ?>">
                <h2 class="char-wallet__title"><?= e(t('charpage.wallet')) ?></h2>
                <dl class="char__stats">
                    <div><dt><?= e(t('promo.gold')) ?></dt><dd data-w="gold">…</dd></div>
                    <div><dt><?= e(t('promo.diamonds')) ?></dt><dd data-w="diamonds">…</dd></div>
                    <div><dt><?= e(t('promo.bound_diamonds')) ?></dt><dd data-w="bound">…</dd></div>
                    <?php if ($gear['charged'] > 0): ?><div><dt><?= e(t('chars.charged_short')) ?></dt><dd><?= e(number($gear['charged'])) ?></dd></div><?php endif; ?>
                </dl>
                <p class="field__hint"><?= e(t('charpage.wallet_hint')) ?></p>
            </section>
        <?php endif; ?>
    </article>
    <p class="sheet-page__back"><a href="/rating">&larr; <?= e(t('rating.title')) ?></a></p>
</div>
