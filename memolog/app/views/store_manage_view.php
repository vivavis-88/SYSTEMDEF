<?php
require_once __DIR__ . '/partials/store_art.php';
$sid = (int) $store['establishment_id'];
$active = !empty($store['is_active']);
$isNew = false;
$money = static fn ($v) => $v === null ? 'Price TBC' : '₱' . rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
?>
<p class="adm-back"><a href="index.php?page=stores">&larr; All stores</a></p>

<div class="adm-manage">
    <section class="card adm-side">
        <div class="card-h"><h2>Store details</h2>
            <span class="pill <?= $active ? 'pill-ok' : 'pill-warn' ?>"><?= $active ? 'Visible' : 'Hidden' ?></span></div>
        <div class="card-b">
            <form method="post" action="index.php?page=stores&amp;action=saveStore" enctype="multipart/form-data" class="adm-form">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="establishment_id" value="<?= $sid ?>">
                <?php include __DIR__ . '/partials/store_fields.php'; ?>
                <div class="adm-save-row"><button type="submit" class="btn">Save changes</button></div>
            </form>
            <div class="adm-danger">
                <form method="post" action="index.php?page=stores&amp;action=deleteStore"
                      data-confirm="Delete this store and its whole menu? Past orders keep their history. To just pause it, use Hidden instead."
                      data-confirm-title="Delete store">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="establishment_id" value="<?= $sid ?>">
                    <button type="submit" class="btn alt sm adm-del">Delete store</button>
                </form>
            </div>
        </div>
    </section>

    <section class="card adm-menu">
        <div class="card-h">
            <div><h2>Menu</h2><small class="muted"><?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?> &middot; customers see these with photos and prices</small></div>
            <button type="button" class="btn sm" data-product-new>+ Add item</button>
        </div>
        <div class="card-b">
            <?php if (empty($products)): ?>
                <div class="shop-empty">
                    <img src="<?= htmlspecialchars(Establishment::categoryIconUrl($store['category'])) ?>" alt="">
                    <p><strong>No menu items yet.</strong></p>
                    <p class="muted small">Add products with a photo and a reference price. Customers can tap + to order them.</p>
                    <button type="button" class="btn sm" data-product-new>+ Add the first item</button>
                </div>
            <?php else: ?>
                <div class="shop-product-grid adm-products">
                    <?php foreach ($products as $p): $pActive = !isset($p['is_active']) || !empty($p['is_active']); ?>
                        <div class="pcard adm-pcard <?= $pActive ? '' : 'is-hidden' ?>">
                            <div class="pcard-media">
                                <?= store_art($p['image_url'] ?? null, $store['category'], 'pcard-art') ?>
                                <?php if (!$pActive): ?><span class="adm-badge">Hidden</span><?php endif; ?>
                            </div>
                            <div class="pcard-body adm-pbody">
                                <span class="pcard-price mono"><?= htmlspecialchars($money($p['reference_price'])) ?></span>
                                <strong class="pcard-name"><?= htmlspecialchars($p['product_name']) ?></strong>
                                <?php if (!empty($p['category'])): ?><span class="pcard-desc"><?= htmlspecialchars($p['category']) ?><?= !empty($p['unit_label']) ? ' &middot; per ' . htmlspecialchars($p['unit_label']) : '' ?></span><?php endif; ?>
                                <span class="adm-avail adm-avail-<?= htmlspecialchars($p['availability_status']) ?>"><?= htmlspecialchars($availabilityLabels[$p['availability_status']] ?? $p['availability_status']) ?></span>
                            </div>
                            <div class="adm-pfoot">
                                <button type="button" class="btn alt sm" data-product-edit='<?= htmlspecialchars(json_encode([
                                    'id' => (int) $p['product_id'], 'name' => $p['product_name'], 'category' => $p['category'] ?? '',
                                    'description' => $p['description'] ?? '', 'unit' => $p['unit_label'] ?? '',
                                    'price' => $p['reference_price'], 'availability' => $p['availability_status'],
                                    'active' => $pActive, 'image' => $p['image_url'] ?? '',
                                    'icon' => Establishment::categoryIconUrl($store['category']),
                                    'external' => !empty($p['image_url']) && !str_starts_with((string) $p['image_url'], 'index.php'),
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS), ENT_QUOTES) ?>'>Edit</button>
                                <form method="post" action="index.php?page=stores&amp;action=toggleProduct">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="establishment_id" value="<?= $sid ?>">
                                    <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                                    <?php if ($pActive): ?><button class="btn alt sm" type="submit">Hide</button>
                                    <?php else: ?><button class="btn alt sm" type="submit" name="make_active" value="1">Show</button><?php endif; ?>
                                </form>
                                <form method="post" action="index.php?page=stores&amp;action=deleteProduct"
                                      data-confirm="Remove &quot;<?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?>&quot; from the menu?" data-confirm-title="Remove item">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="establishment_id" value="<?= $sid ?>">
                                    <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                                    <button class="btn alt sm adm-del" type="submit" aria-label="Delete item">&times;</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<dialog class="adm-dialog" id="productDialog" data-store-icon="<?= htmlspecialchars(Establishment::categoryIconUrl($store['category'])) ?>">
    <form method="post" action="index.php?page=stores&amp;action=saveProduct" enctype="multipart/form-data" class="adm-form">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="establishment_id" value="<?= $sid ?>">
        <input type="hidden" name="product_id" value="0" data-f="id">
        <div class="adm-dialog-head"><h2 data-f="title">Add menu item</h2><button type="button" class="btn alt sm" data-close-dialog>Close</button></div>
        <div class="adm-photo-field">
            <div class="adm-photo-preview" data-photo-preview><span class="art is-ph tint-bag adm-photo-art"><img class="art-ph" src="" alt="" data-f="previewIcon"></span></div>
            <div class="adm-photo-inputs">
                <label class="adm-lbl">Item photo</label>
                <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" data-photo-input>
                <small class="muted">A clear, well-lit photo sells the item.</small>
                <input type="text" name="image_link" data-f="image_link" placeholder="...or paste a photo link (https://)">
                <label class="checkbox-inline" data-f="removeWrap" hidden><input type="checkbox" name="remove_image" value="1"><span>Remove current photo</span></label>
            </div>
        </div>
        <div class="adm-fields">
            <div class="form-group span-2"><label>Item name *</label><input type="text" name="product_name" data-f="name" required maxlength="160" placeholder="Chickenjoy 1-pc with rice"></div>
            <div class="form-group"><label>Price (₱)</label><input type="number" name="reference_price" data-f="price" step="0.01" min="0" placeholder="Leave blank if it varies"></div>
            <div class="form-group"><label>Sold per</label><input type="text" name="unit_label" data-f="unit" maxlength="40" placeholder="pc, pack, order"></div>
            <div class="form-group"><label>Section</label><input type="text" name="category" data-f="category" maxlength="60" list="sectionList" placeholder="Meals, Drinks, Bread"></div>
            <div class="form-group"><label>Availability</label>
                <select name="availability_status" data-f="availability" class="f">
                    <?php foreach ($availabilityLabels as $k => $lbl): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($lbl) ?></option><?php endforeach; ?>
                </select></div>
            <div class="form-group span-2"><label>Description</label><input type="text" name="description" data-f="description" placeholder="Short line customers will read"></div>
            <label class="checkbox-inline span-2"><input type="checkbox" name="is_active" value="1" data-f="active" checked><span>Show on the customer menu</span></label>
        </div>
        <datalist id="sectionList"><?php foreach (array_unique(array_filter(array_column($products, 'category'))) as $c): ?><option value="<?= htmlspecialchars($c) ?>"><?php endforeach; ?></datalist>
        <div class="adm-dialog-foot"><button type="button" class="btn alt" data-close-dialog>Cancel</button><button type="submit" class="btn">Save item</button></div>
    </form>
</dialog>
