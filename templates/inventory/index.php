<?php use Sam\Repo\ShopRepo; ?>
<div class="container store">
    <h1 class="sr-only"><?= e(t('inventory.title')) ?></h1>
    <p class="field__hint inventory-hint"><?= e(t('inventory.undelivered_hint')) ?></p>

    <?php $catLabel = static fn (string $c): string => $splitBy === 'shop' ? \Sam\Repo\ShopCategories::label($c) : \Sam\Repo\ShopGroups::label($c); ?>
    <div class="shop-layout <?= $slots && $categories ? 'shop-layout--side' : '' ?>">
    <?php if ($categories): ?>
        <nav class="tabs shop-cats" aria-label="<?= e(t('grp.groups')) ?>">
            <a class="tab <?= $cat === 'all' ? 'is-active' : '' ?>" href="/inventory"><?= e(t('inventory.all')) ?> <span class="tab__count"><?= e(number_short((int) ($catCounts[''] ?? 0))) ?></span></a>
            <?php foreach ($categories as $c): ?>
                <a class="tab <?= $c === $cat ? 'is-active' : '' ?>" href="/inventory?grp=<?= e(rawurlencode($c)) ?>"><?= e($catLabel($c)) ?> <span class="tab__count" title="<?= e(number((int) ($catCounts[$c] ?? 0))) ?>"><?= e(number_short((int) ($catCounts[$c] ?? 0))) ?></span></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="shop-main" id="items">
    <?php $listUrl = '/inventory' . (($lp = array_filter(['grp' => $cat === 'all' ? null : $cat, 'q' => $q !== '' ? $q : null, 'page' => $page > 1 ? $page : null])) ? '?' . http_build_query($lp) : ''); /* where the item window returns to */ ?>
    <?php $invUrl = static fn (array $p): string => '/inventory' . (($p = array_filter($p, static fn ($v) => $v !== null && $v !== '')) ? '?' . http_build_query($p) : ''); ?>
    <div class="shop-tools inv-tools">
        <?php if ($slots || $q !== ''): /* «Вигляд»: how to split the list and how to show the items, with words */ ?>
            <button type="button" class="btn btn--ghost btn--sm" data-dialog-open="inv-view">&#9881; <?= e(t('shopview.label')) ?></button>
        <?php endif; ?>
        <?= \Sam\Core\View::partial('send_queue_button') /* «Черга»: the bulk send queue in a window */ ?>
        <div class="shop-tools__d">
            <form class="search shop-tools__find" method="get" action="/inventory" role="search">
                <?php if ($cat !== 'all'): ?><input type="hidden" name="grp" value="<?= e($cat) ?>"><?php endif; ?>
                <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('inventory.search')) ?>" maxlength="50" aria-label="<?= e(t('inventory.search')) ?>">
                <button class="btn btn--ghost btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
            </form>
        </div>
        <div class="shop-tools__m">
            <button type="button" class="shop-tools__search <?= $q !== '' ? 'is-active' : '' ?>" data-dialog-open="inv-search" aria-label="<?= e(t('inventory.search')) ?>" title="<?= e(t('inventory.search')) ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            </button>
        </div>
    </div>
    <dialog class="sheet rules-dialog inv-view" id="inv-view" aria-labelledby="inv-view-title">
        <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <h2 class="sendq__title" id="inv-view-title">&#9881; <?= e(t('shopview.label')) ?></h2>
        <p class="inv-view__label"><?= e(t('invsplit.label')) ?></p>
        <?= inventory_split_switch($q) ?>
        <p class="inv-view__label"><?= e(t('invview.items')) ?></p>
        <?= \Sam\Core\View::partial('item_views', ['scope' => 'inventory']) ?>
    </dialog>
    <dialog class="sheet rules-dialog shop-search" id="inv-search" aria-label="<?= e(t('inventory.search')) ?>">
        <button type="button" class="sheet__close" data-dialog-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
        <form class="search" method="get" action="/inventory" role="search">
            <?php if ($cat !== 'all'): ?><input type="hidden" name="grp" value="<?= e($cat) ?>"><?php endif; ?>
            <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('inventory.search')) ?>" maxlength="50" aria-label="<?= e(t('inventory.search')) ?>" data-autofocus>
            <button class="btn btn--primary btn--sm" type="submit"><?= e(t('shop.search_btn')) ?></button>
        </form>
    </dialog>
    <?php if ($q !== ''): ?>
        <p class="page-sub"><?= e(t('inventory.found', ['n' => $found, 'q' => $q])) ?> · <a href="<?= e($invUrl(['grp' => $cat === 'all' ? null : $cat])) ?>"><?= e(t('shop.clear_search')) ?></a></p>
    <?php endif; ?>

    <?php if (!empty($bulk) && !empty($characters) && $slots): /* «Відправити вибране»: pick stacks, one character, background queue */ ?>
        <form method="post" action="/inventory/send-bulk" class="card bulk-send" id="bulk-send" data-bulk-send hidden>
            <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($listUrl) ?>">
            <span class="bulk-send__count" data-bulk-count data-text="<?= e(t('sendq.chosen')) ?>"><?= e(t('sendq.chosen', ['n' => 0])) ?></span>
            <button type="button" class="btn btn--ghost btn--sm" data-bulk-all><?= e(t('sendq.all_on_page')) ?></button>
            <select class="input input--select" name="character" required aria-label="<?= e(t('inventory.character')) ?>">
                <?php foreach ($characters as $c): ?>
                    <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>"<?= \Sam\Repo\MainCharacter::selected($c) ?>><?= e(char_name($c) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn--primary btn--sm" data-bulk-submit disabled><?= e(t('sendq.send')) ?></button>
            <button type="button" class="btn btn--ghost btn--sm" data-bulk-close><?= e(t('sendq.close')) ?></button>
            <p class="field__hint bulk-send__hint"><?= e(t('sendq.hint', ['max' => \Sam\Domain\SendQueue::settings()['max_items']])) ?></p>
        </form>
        <div class="bulk-open inv-actions">
            <form method="post" action="/inventory/send-all" class="inv-actions__all">
                <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($listUrl) ?>">
                <?php if ($main !== null): ?>
                    <input type="hidden" name="character" value="<?= e(\Sam\Repo\CharacterRepo::ref($main)) ?>">
                    <button type="submit" class="btn btn--primary" data-busy-text="…" <?= $sendAllN > 0 ? '' : 'disabled' ?>>&#128238; <?= e(t('sendq.all_main', ['name' => char_name($main), 'n' => $sendAllN])) ?></button>
                <?php else: ?>
                    <select class="input input--select" name="character" required aria-label="<?= e(t('inventory.character')) ?>">
                        <?php foreach ($characters as $c): ?>
                            <option value="<?= e(\Sam\Repo\CharacterRepo::ref($c)) ?>"><?= e(char_name($c) . ' · ' . ($c['ServerName'] ?: '#' . $c['ServerClusterId'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn--primary" data-busy-text="…">&#128238; <?= e(t('sendq.all')) ?></button>
                <?php endif; ?>
            </form>
            <button type="button" class="btn btn--ghost" data-bulk-open>&#9745; <?= e(t('sendq.open')) ?></button>
        </div>
    <?php endif; ?>

    <?php if (!$slots && $q !== ''): ?>
        <div class="empty card"><p><?= e(t('inventory.nothing_found')) ?></p></div>
    <?php elseif (!$slots): ?>
        <div class="empty card">
            <p><?= e(t('inventory.empty')) ?></p>
            <p><a class="btn btn--primary btn--sm" href="/shop"><?= e(t('inventory.to_shop')) ?></a></p>
        </div>
    <?php else: ?>
        <div class="item-grid item-grid--<?= e(\Sam\Repo\ShopSettings::view('inventory')) ?>" data-view-grid="inventory" data-per-device="<?= \Sam\Repo\ShopSettings::isPhone() ? 'p' : 'd' ?>" data-per-cols="<?= \Sam\Repo\ShopSettings::columns() ?>" data-per-pages="<?= (int) $pages ?>">
            <?php foreach ($slots as $s): ?>
                <a class="item rarity--<?= e($s['rarity']) ?>" href="/inventory/item/<?= (int) $s['slot_id'] ?>?back=<?= e(rawurlencode($listUrl)) ?>" data-modal data-slot="<?= (int) $s['slot_id'] ?>"<?= (int) $s['can_be_sent_to_char'] === 1 ? ' data-sendable' : '' ?>>
                    <span class="item__icon"><img src="<?= e(ShopRepo::iconUrl($s['icon'])) ?>" alt="" loading="lazy" width="64" height="64"></span>
                    <span class="item__qty">&times;<?= e(number($s['quantity'])) ?></span>
                    <span class="item__name"><?= e($s['name']) ?></span>
                    <span class="item__tags">
                        <?php if ((int) $s['can_be_sent_to_char'] === 1): ?><span class="tag tag--magic"><?= e(t('inventory.tag_send')) ?></span><?php endif; ?>
                        <?php if ((float) $s['buy_price'] <= 0): ?><span class="tag"><?= e(t('inventory.tag_free')) ?></span><?php endif; ?>
                        <?php if (($boundChar = \Sam\Repo\InventoryRepo::boundChar((string) $s['currency_type'])) !== null): $bc = \Sam\Repo\CharacterRepo::ownedBy((string) (\Sam\Auth\Auth::user()['userId'] ?? ''), \Sam\Repo\InventoryRepo::boundServer((string) $s['currency_type']) . ':' . $boundChar); ?><span class="tag tag--bound"><?= e(t('inventory.only_char', ['name' => $bc !== null ? char_name($bc) : '#' . $boundChar])) ?></span><?php elseif (($bound = \Sam\Repo\InventoryRepo::boundServer((string) $s['currency_type'])) !== null): ?><span class="tag tag--bound"><?= e(t('inventory.only_for', ['server' => \Sam\Domain\ServerLaunch::serverName($bound)])) ?></span><?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <?= pager_dock($page, $pages, static fn (int $p) => '/inventory?' . http_build_query(array_filter(['grp' => $cat === 'all' ? null : $cat, 'q' => $q !== '' ? $q : null, 'page' => $p > 1 ? $p : null]))) ?>
    <?php endif; ?>
    </div>
    </div>
</div>

<dialog class="sheet" data-sheet aria-label="<?= e(t('inventory.item')) ?>">
    <button type="button" class="sheet__close" data-sheet-close aria-label="<?= e(t('common.close')) ?>">&times;</button>
    <div data-sheet-body></div>
</dialog>
