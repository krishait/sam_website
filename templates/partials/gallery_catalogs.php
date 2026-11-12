<?php
/**
 * Admin → Галерея → Каталоги (admins only): names uk / en / ru, order, remove (photos move to another catalog first,
 * the catalog is hidden and can be restored). $counts: catalog => photos (hidden catalogs too). See GalleryCatalogs.
 */
use Sam\Core\Lang;
use Sam\Repo\GalleryCatalogs;

$shownTabs = GalleryCatalogs::visible();
?>
<section class="card admin-box" id="catalogs">
    <h2 class="admin-box__title"><?= e(t('gcat.title')) ?></h2>
    <p class="muted"><?= e(t('gcat.hint')) ?></p>
    <form method="post" action="/admin/gallery/catalogs" id="gcat-form"><?= csrf_field() ?></form>
    <div class="table-wrap">
        <table class="table table--compact gcat">
            <thead><tr><th><?= e(t('gcat.pos')) ?></th><th><?= e(t('gcat.key')) ?></th><th>UA</th><th>EN</th><th>RU</th><th><?= e(t('gcat.items')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach (GalleryCatalogs::all() as $i => $k): $hidden = GalleryCatalogs::isHidden($k); ?>
                <tr<?= $hidden ? ' class="is-muted"' : '' ?>>
                    <td><input class="input input--xs" type="number" name="pos[<?= e($k) ?>]" value="<?= $i + 1 ?>" min="1" max="99" form="gcat-form" aria-label="<?= e(t('gcat.pos')) ?>"></td>
                    <td><code><?= e($k) ?></code><br><small class="muted"><?= e(t('gallery.tab_' . $k)) ?></small></td>
                    <?php foreach (['uk', 'en', 'ru'] as $l): ?>
                        <td><input class="input" name="labels[<?= e($k) ?>][<?= $l ?>]" value="<?= e(GalleryCatalogs::ownLabel($k, $l)) ?>" maxlength="40" form="gcat-form"
                                   placeholder="<?= e(Lang::locale() === $l ? t('gallery.tab_' . $k) : '') ?>" aria-label="<?= e($k . ' ' . strtoupper($l)) ?>"></td>
                    <?php endforeach; ?>
                    <td class="num"><?= (int) ($counts[$k] ?? 0) ?></td>
                    <td class="nowrap">
                        <?php if ($hidden): ?>
                            <span class="muted"><?= e(t('gcat.removed_state')) ?></span>
                            <form method="post" action="/admin/gallery/catalogs" class="inline-form"><?= csrf_field() ?>
                                <input type="hidden" name="do" value="restore"><input type="hidden" name="tab" value="<?= e($k) ?>">
                                <button type="submit" class="btn btn--ghost btn--sm"><?= e(t('gcat.restore')) ?></button></form>
                        <?php elseif (count($shownTabs) > 1): ?>
                            <form method="post" action="/admin/gallery/catalogs" class="inline-form" data-confirm="<?= e(t('gcat.confirm')) ?>"><?= csrf_field() ?>
                                <input type="hidden" name="do" value="remove"><input type="hidden" name="tab" value="<?= e($k) ?>">
                                <select class="input input--select" name="move_to" aria-label="<?= e(t('gcat.move_to')) ?>">
                                    <?php foreach ($shownTabs as $other): if ($other === $k) { continue; } ?>
                                        <option value="<?= e($other) ?>"><?= e(t('gcat.move_to')) ?>: <?= e(GalleryCatalogs::label($other)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn--ghost btn--sm btn--danger"><?= e(t('admin.delete')) ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div><button type="submit" class="btn btn--primary btn--sm" form="gcat-form"><?= e(t('settings.save')) ?></button></div>
</section>
