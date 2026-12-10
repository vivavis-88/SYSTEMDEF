<?php /** Shared store form fields. Expects $store (array), $categories, optional $isNew. */ ?>
<div class="adm-photo-field">
    <div class="adm-photo-preview" data-photo-preview>
        <?php require_once __DIR__ . '/store_art.php'; echo store_art($store['image_url'] ?? null, $store['category'] ?? 'Other', 'adm-photo-art'); ?>
    </div>
    <div class="adm-photo-inputs">
        <label class="adm-lbl">Store photo</label>
        <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" data-photo-input>
        <small class="muted">JPG, PNG or WebP. It is resized automatically. A wide photo works best.</small>
        <input type="text" name="image_link" value="<?= htmlspecialchars((string) (($store['image_url'] ?? '') && !str_starts_with((string) $store['image_url'], 'index.php') ? $store['image_url'] : '')) ?>" placeholder="...or paste a photo link (https://)">
        <?php if (!empty($store['image_url'])): ?>
            <label class="checkbox-inline"><input type="checkbox" name="remove_image" value="1"><span>Remove current photo</span></label>
        <?php endif; ?>
    </div>
</div>
<div class="adm-fields">
    <div class="form-group span-2"><label>Store name *</label>
        <input type="text" name="name" value="<?= htmlspecialchars((string) $store['name']) ?>" required maxlength="160" placeholder="Tinong's Bakery"></div>
    <div class="form-group"><label>Category *</label>
        <select name="category" class="f">
            <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= ($store['category'] ?? '') === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
            <?php endforeach; ?>
        </select></div>
    <div class="form-group"><label>Short tagline</label>
        <input type="text" name="tagline" value="<?= htmlspecialchars((string) ($store['tagline'] ?? '')) ?>" maxlength="160" placeholder="Pandesal, Spanish bread, cakes"></div>
    <div class="form-group span-2"><label>Address / landmark *</label>
        <input type="text" name="address" value="<?= htmlspecialchars((string) $store['address']) ?>" required placeholder="Street or barangay"></div>
    <div class="form-group"><label>City / municipality</label>
        <input type="text" name="locality" value="<?= htmlspecialchars((string) ($store['locality'] ?? '')) ?>"></div>
    <div class="form-group"><label>Contact number</label>
        <input type="tel" name="contact_no" value="<?= htmlspecialchars((string) ($store['contact_no'] ?? '')) ?>" maxlength="30" pattern="[0-9+\-\s()]{7,30}" data-pattern-msg="Use digits, +, -, spaces, or parentheses (7-30 chars)."></div>
    <div class="form-group span-2 adm-loc" data-loc-group>
        <label>Map location <small class="muted">(exact coordinates make distance and delivery-area checks accurate)</small></label>
        <input type="text" data-maps-input placeholder="Paste a Google Maps link or coordinates" autocomplete="off">
        <div class="adm-loc-row">
            <input type="text" name="latitude" data-lat value="<?= htmlspecialchars((string) ($store['latitude'] ?? '')) ?>" placeholder="Latitude" inputmode="decimal">
            <input type="text" name="longitude" data-lng value="<?= htmlspecialchars((string) ($store['longitude'] ?? '')) ?>" placeholder="Longitude" inputmode="decimal">
        </div>
        <small class="muted" data-loc-status>
            In Google Maps: right-click the shop, click the numbers at the top to copy them, then paste above.
            <?php if (!empty($store['establishment_id'])): ?>Or <a href="index.php?page=stores&amp;view=map&amp;focus=<?= (int) $store['establishment_id'] ?>">set it on the map</a>.<?php endif; ?>
        </small>
    </div>
    <div class="form-group span-2"><label>Notes for riders</label>
        <input type="text" name="notes" value="<?= htmlspecialchars((string) ($store['notes'] ?? '')) ?>" placeholder="Opening hours, where to queue, cash only..."></div>
    <?php if (empty($isNew)): ?>
        <label class="checkbox-inline span-2"><input type="checkbox" name="is_active" value="1" <?= !empty($store['is_active']) ? 'checked' : '' ?>><span>Visible to customers</span></label>
    <?php else: ?>
        <input type="hidden" name="is_active" value="1">
    <?php endif; ?>
</div>
