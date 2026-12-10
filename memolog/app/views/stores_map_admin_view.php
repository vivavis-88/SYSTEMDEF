<?php
require_once __DIR__ . '/partials/store_art.php';
$cityName = (string) ($serviceArea['city'] ?? '');
$cfg = [
    'stores' => $storesJson,
    'csrf' => $csrfToken,
    'focusId' => $focusId,
    'center' => [(float) $serviceArea['center_lat'], (float) $serviceArea['center_lng']],
    'radiusKm' => (float) ($serviceArea['radius_km'] ?? 15),
    'city' => $cityName,
    'tileUrl' => $tileUrl,
    'tileAttr' => $tileAttribution,
];
$mapReturn = 'index.php?page=stores&view=map';
?>
<p class="adm-back"><a href="index.php?page=stores">&larr; All stores</a></p>

<div class="sm-wrap" id="storeMapRoot">
    <aside class="card sm-side">
        <div class="sm-tabs" role="tablist">
            <button type="button" class="sm-tab is-on" data-tab="mine" role="tab">My stores <b data-count="mine">0</b></button>
            <button type="button" class="sm-tab" data-tab="unmapped" role="tab">Not on map <b data-count="unmapped">0</b></button>
            <button type="button" class="sm-tab" data-tab="nearby" role="tab">Find nearby</button>
        </div>

        <div class="sm-pane" data-pane="mine">
            <input type="search" class="sm-filter" placeholder="Filter your stores" aria-label="Filter your stores">
            <div class="sm-list" data-list="mine"></div>
        </div>
        <div class="sm-pane" data-pane="unmapped" hidden>
            <p class="muted small sm-hint">These stores only have a typed address. Tap <b>Place on map</b>, then tap the shop's spot on the map.</p>
            <div class="sm-list" data-list="unmapped"></div>
        </div>
        <div class="sm-pane" data-pane="nearby" hidden>
            <form class="sm-nearby-form" data-nearby-form>
                <input type="search" placeholder="bakery, pharmacy, market&hellip;" aria-label="Search places" required minlength="2">
                <button class="btn sm" type="submit">Search</button>
            </form>
            <p class="muted small sm-hint">Searches OpenStreetMap around the map centre. Results can be incomplete, so check each one before importing.</p>
            <div class="sm-list" data-list="nearby"></div>
        </div>
    </aside>

    <section class="sm-mapcol">
        <div class="sm-banner" id="smBanner" hidden></div>
        <div id="storeMapCanvas" class="sm-map" aria-label="Store map"></div>
        <div class="sm-legend muted small">
            <span><i class="sm-dot"></i> Visible</span><span><i class="sm-dot off"></i> Hidden</span><span><i class="sm-dot dashed"></i> Not in your list</span>
            <span>Tap an empty spot to add a store &middot; drag a pin to fix its location</span>
        </div>
        <div class="sm-toast" id="smToast" role="status" aria-live="polite" hidden></div>
    </section>
</div>

<script type="application/json" id="storeMapConfig"><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<dialog class="adm-dialog" id="storeDialog">
    <form method="post" action="index.php?page=stores&amp;action=saveStore" enctype="multipart/form-data" class="adm-form">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="establishment_id" value="0">
        <input type="hidden" name="return_to" value="<?= htmlspecialchars($mapReturn) ?>">
        <div class="adm-dialog-head"><h2>Add a store here</h2><button type="button" class="btn alt sm" data-close-dialog>Close</button></div>
        <?php $store = ['name' => '', 'category' => 'Fast Food', 'tagline' => '', 'address' => '', 'locality' => $cityName, 'contact_no' => '', 'notes' => '', 'image_url' => null, 'is_active' => true, 'latitude' => '', 'longitude' => '']; $isNew = true; ?>
        <?php include __DIR__ . '/partials/store_fields.php'; ?>
        <div class="adm-dialog-foot"><button type="button" class="btn alt" data-close-dialog>Cancel</button><button type="submit" class="btn">Save store</button></div>
    </form>
</dialog>
