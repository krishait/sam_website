<?php
use Sam\Core\Config;
use Sam\Domain\Account;

$name = (string) ($person['realName'] ?: $person['username']);
$role = (int) ($person['usertype'] ?? 1);
$servers = Config::get('servers', []);
?>
<div class="pcard">
    <div class="pcard__head">
        <span class="vip-frame vip-frame--md <?= e(\Sam\Domain\Vip::frameClass((int) $vipLevel)) ?>">
            <img class="vip-photo" src="<?= e(Account::avatarOrDefault($person)) ?>" alt="" width="84" height="84">
            <?php if ($vipLevel > 0): ?><span class="vip-badge">VIP <?= (int) $vipLevel ?></span><?php endif; ?>
        </span>
        <div class="pcard__id">
            <h2 class="pcard__name" id="info-title"><?= e($name) ?></h2>
            <p class="pcard__meta">
                <?php if ($role === 2): ?><span class="msg__role"><?= e(t('admin.role_2')) ?></span>
                <?php elseif ($role === 4): ?><span class="msg__role"><?= e(t('admin.role_4')) ?></span><?php endif; ?>
                <?php if ($vipLevel > 0): ?><span class="vip-title">&#9813; <?= e(\Sam\Domain\Vip::title((int) $vipLevel)) ?></span><?php endif; ?>
            </p>
            <p class="pcard__seen">
                <?php if ($seenAgo !== null && $seenAgo < \Sam\Repo\UserRepo::ONLINE_SECONDS): ?>
                    <span class="pcard__online"><?= e(t('profile.online')) ?></span>
                <?php elseif ($seenAgo !== null): ?>
                    <span class="muted"><?= e(t('profile.last_seen', ['time' => ago($seenAgo)])) ?></span>
                <?php endif; ?>
                <?php if ($gameAgo !== null): ?>
                    <span class="muted"><?= e(t('profile.last_game', ['time' => ago($gameAgo)])) ?></span>
                <?php endif; ?>
            </p>
            <p class="muted pcard__since"><?= t_html('cabinet.since', ['date' => ltime(strtotime((string) $person['trn_date']), 'd.m.Y')]) ?></p>
        </div>
    </div>

    <?php if (!empty($badges)): ?>
        <h3 class="pcard__sub"><?= e(t('badge.title')) ?></h3>
        <p class="pcard__badges">
            <?php foreach ($badges as $b): ?><span class="pcard__badge" title="<?= e(\Sam\Domain\Badges::name($b['badge']) . ' — ' . \Sam\Domain\Badges::describe($b['badge'])) ?>"><?= \Sam\Domain\Badges::icon($b['badge']) ?></span><?php endforeach; ?>
        </p>
    <?php endif; ?>

    <h3 class="pcard__sub"><?= e(t('cabinet.characters')) ?></h3>
    <?php if (!$characters): ?>
        <p class="muted"><?= e(t('profile.no_characters')) ?></p>
    <?php else: ?>
        <ul class="pcard__chars">
            <?php foreach ($characters as $c): $cl = (int) $c['ServerClusterId']; ?>
                <li>
                    <span class="pcard__char"><?= e(($c['HostPlayerName'] ?: $c['CharacterName']) ?: '—') ?></span>
                    <?= guild_tag($cl, (string) $c['CharacterId']) ?>
                    <span class="muted"><?= e(t('profile.level', ['n' => ($c['HostPlayerLevel'] ?: $c['Level']) ?: '?'])) ?> · <?= e($c['ServerName'] ?: ($servers[$cl] ?? '#' . $cl)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="pcard__actions">
        <?php if ($me === null): ?>
            <a class="btn btn--primary btn--sm" href="/login"><?= e(t('profile.login_to_write')) ?></a>
        <?php elseif ((int) $me['id'] !== (int) $person['id']): ?>
            <a class="btn btn--primary btn--sm" href="/chat/u<?= (int) $person['id'] ?>">&#9993; <?= e(t('profile.write')) ?></a>
        <?php endif; ?>
    </div>
</div>
