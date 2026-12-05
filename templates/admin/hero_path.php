<?php /** Admin → Шлях героя (Domain\HeroPath). @var array $s @var array<int, int> $given @var bool $ready */
use Sam\Domain\HeroPath; ?>
<div class="container store admin">
    <header class="store__head"><h1 class="page-title">&#129517; <?= e(t('hero.admin_title')) ?></h1></header>
    <?= \Sam\Core\View::partial('admin_nav') ?>
    <form method="post" action="/admin/hero-path" class="card admin-form form">
        <?= csrf_field() ?>
        <p class="muted"><?= e(t('hero.admin_hint')) ?></p>
        <?php if (!$ready): ?><div class="alert alert--warn"><span><?= e(t('hero.not_ready')) ?></span></div><?php endif; ?>
        <label class="check"><input type="checkbox" name="on" value="1" <?= $s['on'] ? 'checked' : '' ?>> <span><?= e(t('hero.on')) ?></span></label>
        <?php if ($s['on'] && $s['enabled_at'] > 0): ?><p class="field__hint"><?= e(t('hero.since', ['t' => ltime_text($s['enabled_at'])])) ?></p><?php endif; ?>
        <?php for ($i = 0; $i < HeroPath::MAX_STEPS; $i++): $st = $s['steps'][$i] ?? null; ?>
            <div class="rrew-edit__row">
                <label class="field rrew-edit__to"><span class="field__label"><?= e(t('hero.level')) ?><?php if ($st && isset($given[(int) $st['level']])): ?> <small class="muted">(<?= e(t('hero.given_n', ['n' => number($given[(int) $st['level']])])) ?>)</small><?php endif; ?></span>
                    <input class="input" type="number" min="2" max="1000" name="steps[<?= $i ?>][level]" value="<?= e((string) ($st['level'] ?? '')) ?>"></label>
                <?php for ($k = 0; $k < HeroPath::MAX_REWARDS; $k++): $lr = $st['rewards'][$k] ?? null; $ltype = $lr['type'] ?? 'none'; ?>
                    <div class="bp-edit__reward">
                        <select class="input input--select" name="steps[<?= $i ?>][rewards][<?= $k ?>][type]" aria-label="<?= e(t('rrew.reward')) ?>"><?php foreach (reward_options() as $key => $label): ?><option value="<?= $key ?>" <?= $ltype === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input class="input" type="number" min="1" name="steps[<?= $i ?>][rewards][<?= $k ?>][amount]" value="<?= e((string) ($lr['amount'] ?? '')) ?>" placeholder="<?= e(t('bp.r_amount')) ?>">
                        <input class="input" type="text" name="steps[<?= $i ?>][rewards][<?= $k ?>][item]" value="<?= e((string) ($lr['item'] ?? '')) ?>" placeholder="<?= e(t('bp.r_item_id')) ?>" autocomplete="off">
                    </div>
                <?php endfor; ?>
            </div>
        <?php endfor; ?>
        <p class="field__hint"><?= e(t('hero.admin_rules')) ?></p>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('settings.save')) ?></button>
    </form>
</div>
