<?php
require_once __DIR__ . '/partials/store_art.php';
$q = $filters['q'] ?? '';
$curCat = $filters['category'] ?? '';
$curStatus = $filters['status'] ?? '';
$baseQs = static function (array $over) use ($filters): string {
    $p = array_merge(['page' => 'stores'], array_filter(array_merge($filters, $over), static fn ($v) => $v !== '' && $v !== null));
    return 'index.php?' . http_build_query($p);
};
$cityName = (string) ($serviceArea['city'] ?? '');
?>
<div class="adm-stores">
    <div class="adm-stats">
        <div class="adm-stat"><span>Stores</span><strong><?= (int) $stats['total'] ?></strong></div>
        <div class="adm-stat"><span>Visible to customers</span><strong><?= (int) $stats['active'] ?></strong></div>
        <div class="adm-stat"><span>Menu items</span><strong><?= (int) $stats['products'] ?></strong></div>
        <div class="adm-stat <?= $stats['no_photo'] > 0 ? 'is-warn' : '' ?>"><span>Stores without a photo</span><strong><?= (int) $stats['no_photo'] ?></strong></div>
    </div>

    <section class="card adm-toolbar">
        <form method="get" action="index.php" class="adm-search">
            <input type="hidden" name="page" value="stores">
            <?php if ($curCat !== ''): ?><input type="hidden" name="category" value="<?= htmlspecialchars($curCat) ?>"><?php endif; ?>
            <?php if ($curStatus !== ''): ?><input type="hidden" name="status" value="<?= htmlspecialchars($curStatus) ?>"><?php endif; ?>
            <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search stores by name, address or tagline" aria-label="Search stores">
            <button class="btn alt sm" type="submit">Search</button>
        </form>
        <div class="adm-toolbar-actions">
            <a class="btn alt sm" href="index.php?page=stores&amp;view=map">Map view</a>
            <button type="button" class="btn sm" data-open-dialog="storeDialog">+ Add store</button>
        </div>
    </section>

    <div class="adm-chips">
        <a class="shop-pill <?= $curCat === '' ? 'is-on' : '' ?>" href="<?= htmlspecialchars($baseQs(['category' => ''])) ?>">All <small><?= (int) $stats['total'] ?></small></a>
        <?php foreach ($categories as $cat): $n = (int) ($categoryCounts[$cat] ?? 0); if ($n === 0 && $curCat !== $cat) continue; ?>
            <a class="shop-pill <?= $curCat === $cat ? 'is-on' : '' ?>" href="<?= htmlspecialchars($baseQs(['category' => $cat])) ?>">
                <img src="<?= htmlspecialchars(Establishment::categoryIconUrl($cat)) ?>" alt=""><?= htmlspecialchars(Establishment::categoryShortLabel($cat)) ?> <small><?= $n ?></small>
            </a>
        <?php endforeach; ?>
        <span class="adm-chips-sep"></span>
        <a class="adm-status <?= $curStatus === '' ? 'is-on' : '' ?>" href="<?= htmlspecialchars($baseQs(['status' => ''])) ?>">Any status</a>
        <a class="adm-status <?= $curStatus === 'active' ? 'is-on' : '' ?>" href="<?= htmlspecialchars($baseQs(['status' => 'active'])) ?>">Visible</a>
        <a class="adm-status <?= $curStatus === 'hidden' ? 'is-on' : '' ?>" href="<?= htmlspecialchars($baseQs(['status' => 'hidden'])) ?>">Hidden</a>
    </div>

    <?php if (empty($stores)): ?>
        <div class="shop-empty">
            <img src="assets/images/cat/store.svg" alt="">
            <p><strong><?= ($q !== '' || $curCat !== '' || $curStatus !== '') ? 'No stores match these filters.' : 'No stores yet.' ?></strong></p>
            <p class="muted small">Add the shops in <?= htmlspecialchars($cityName) ?> your customers order from, then give each a photo and a menu.</p>
            <button type="button" class="btn sm" data-open-dialog="storeDialog">+ Add your first store</button>
        </div>
    <?php else: ?>
        <div class="adm-grid">
            <?php foreach ($stores as $st): $id = (int) $st['establishment_id']; $active = !empty($st['is_active']); ?>
                <article class="adm-card <?= $active ? '' : 'is-hidden' ?>">
                    <a class="adm-card-cover" href="index.php?page=stores&amp;action=manage&amp;id=<?= $id ?>" aria-label="Manage <?= htmlspecialchars($st['name']) ?>">
                        <?= store_art($st['image_url'] ?? null, $st['category'], 'ssc-cover') ?>
                        <?php if (!$active): ?><span class="adm-badge">Hidden</span><?php endif; ?>
                        <?php if (empty($st['image_url'])): ?><span class="adm-badge adm-badge-r">No photo</span><?php endif; ?>
                    </a>
                    <div class="adm-card-body">
                        <strong><?= htmlspecialchars($st['name']) ?></strong>
                        <span class="muted small"><?= htmlspecialchars(Establishment::categoryShortLabel($st['category'])) ?> &middot; <?= (int) $st['visible_product_count'] ?> item<?= (int) $st['visible_product_count'] === 1 ? '' : 's' ?></span>
                        <span class="adm-addr small"><?= htmlspecialchars($st['address']) ?></span>
                    </div>
                    <div class="adm-card-foot">
                        <a class="btn sm" href="index.php?page=stores&amp;action=manage&amp;id=<?= $id ?>">Manage menu</a>
                        <form method="post" action="index.php?page=stores&amp;action=toggleStore">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="establishment_id" value="<?= $id ?>">
                            <input type="hidden" name="return_to" value="<?= htmlspecialchars('index.php?' . ($_SERVER['QUERY_STRING'] ?? 'page=stores')) ?>">
                            <?php if ($active): ?>
                                <button class="adm-switch is-on" type="submit" title="Hide from customers" aria-pressed="true"><i></i><span>Visible</span></button>
                            <?php else: ?>
                                <button class="adm-switch" type="submit" name="make_active" value="1" title="Show to customers" aria-pressed="false"><i></i><span>Hidden</span></button>
                            <?php endif; ?>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<dialog class="adm-dialog" id="storeDialog">
    <form method="post" action="index.php?page=stores&amp;action=saveStore" enctype="multipart/form-data" class="adm-form">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="establishment_id" value="0">
        <div class="adm-dialog-head"><h2>Add a store</h2><button type="button" class="btn alt sm" data-close-dialog>Close</button></div>
        <?php $store = ['name' => '', 'category' => 'Fast Food', 'tagline' => '', 'address' => '', 'locality' => $cityName, 'contact_no' => '', 'notes' => '', 'image_url' => null, 'is_active' => true]; $isNew = true; ?>
        <?php include __DIR__ . '/partials/store_fields.php'; ?>
        <div class="adm-dialog-foot"><button type="button" class="btn alt" data-close-dialog>Cancel</button><button type="submit" class="btn">Save &amp; add menu</button></div>
    </form>
</dialog>
