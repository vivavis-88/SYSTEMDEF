<?php
$customer = $customer ?? [];
$savedAddresses = $savedAddresses ?? [];
$availableRiders = $availableRiders ?? [];
$serviceArea = $serviceArea ?? ['city' => 'Cadiz City', 'province' => 'Negros Occidental', 'country_name' => 'Philippines'];
$deliveryRate = (float) ($deliveryRate ?? 75.00);
$taxConfig = $taxConfig ?? ['enabled' => false, 'rate_percent' => 0.0, 'label' => 'VAT'];
$defaultReceiptName = $customer['receipt_display_name'] ?: ($customer['full_name'] ?? Session::user()['full_name'] ?? '');
$defaultPay = $customer['default_payment_method'] ?? 'cash_on_delivery';
$firstName = trim(explode(' ', trim((string) ($customer['full_name'] ?? Session::user()['full_name'] ?? '')))[0] ?? '');
?>
<div class="customer-order-wizard">
    <form method="post" action="index.php?page=portal&action=store" id="customerOrderForm"
          data-validate="true"
          data-confirm="Submit this order request and notify available riders?"
          data-confirm-title="Confirm Order Submission"
          data-action-loader="Submitting order..."
          data-default-lat="<?= htmlspecialchars((string) ($serviceArea['center_lat'] ?? 10.9500)) ?>"
          data-default-lng="<?= htmlspecialchars((string) ($serviceArea['center_lng'] ?? 123.3000)) ?>"
          data-tile-url="<?= htmlspecialchars((string) ($tileUrl ?? Config::mapTileUrl())) ?>"
          data-tile-attr="<?= htmlspecialchars((string) ($tileAttribution ?? Config::mapTileAttribution())) ?>" novalidate>
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="_form_nonce" value="<?= htmlspecialchars($submitNonce) ?>">

        <!-- STEP 1: WHAT DO YOU NEED? (photo-first catalog + basket) -->
        <section class="card wizard-step shop-step" id="shopStep"
                 data-catalog-url="index.php?page=portal&amp;action=catalog"
                 data-area-city="<?= htmlspecialchars((string) $serviceArea['city']) ?>">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">1</span>
                    <div>
                        <h2>What do you need<?= $firstName !== '' ? ', ' . htmlspecialchars($firstName) : '' ?>?</h2>
                        <small class="muted">Pick from local stores, or just tell us what you want. Prices you don't know stay "Price to be confirmed."</small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <label class="shop-search" for="shopSearch">
                    <svg class="i" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" id="shopSearch" autocomplete="off" enterkeyhint="search"
                           placeholder="Search stores or items in <?= htmlspecialchars((string) $serviceArea['city']) ?>&hellip;"
                           aria-label="Search stores or items">
                </label>

                <div class="shop-pills" id="shopPills" role="tablist" aria-label="Browse by type"></div>
                <div class="shop-tiles" id="shopTiles" aria-label="Categories"></div>

                <div id="shopSearchResults" class="shop-block" hidden>
                    <div class="shop-sec-head"><h3 id="shopSearchTitle">Items</h3></div>
                    <div class="shop-product-grid" id="shopSearchGrid"></div>
                </div>

                <div id="shopStoresBlock" class="shop-block">
                    <div class="shop-sec-head">
                        <h3 id="shopStoresTitle">Stores in <?= htmlspecialchars((string) $serviceArea['city']) ?></h3>
                        <span class="muted small" id="shopStoresCount"></span>
                    </div>
                    <div class="shop-store-grid" id="shopStoreGrid" aria-live="polite">
                        <?php for ($i = 0; $i < 4; $i++): ?>
                            <div class="shop-store-card is-skeleton" aria-hidden="true"><div class="ssc-cover"></div><div class="ssc-body"><i></i><i></i></div></div>
                        <?php endfor; ?>
                    </div>
                </div>

                <div class="shop-menu" id="shopMenu" hidden>
                    <div class="shop-menu-head">
                        <span id="shopMenuThumbWrap" class="shop-menu-thumb-wrap"></span>
                        <div class="shop-menu-title">
                            <strong id="shopMenuName">Store</strong>
                            <span class="muted small" id="shopMenuMeta"></span>
                        </div>
                        <button type="button" class="btn alt sm" id="shopMenuClose">Close</button>
                    </div>
                    <p class="muted small shop-menu-note">Reference prices &middot; your final receipt uses the actual store price.</p>
                    <div class="shop-product-grid" id="shopMenuGrid"></div>
                    <div class="shop-custom-add">
                        <input type="text" id="shopCustomName" placeholder="Not listed? Type what you want from this store" maxlength="120">
                        <button type="button" class="btn alt sm" id="shopCustomAdd">Add</button>
                    </div>
                </div>

                <div class="shop-menu" id="shopErrands" hidden>
                    <div class="shop-sec-head"><h3>Errands &amp; services</h3><span class="muted small">A rider does it for you</span></div>
                    <div class="shop-errand-grid" id="shopErrandGrid"></div>
                </div>

                <div class="basket-card" id="basketCard">
                    <div class="basket-head">
                        <h3>Your basket <span class="basket-count" id="basketCount">0</span></h3>
                    </div>
                    <p class="basket-empty muted small" id="basketEmpty">Nothing here yet &mdash; tap <b>+</b> on any item above, or write your list below.</p>
                    <div id="custParsedItemsWrap" class="parsed-items-wrap" style="display:none;">
                        <div class="table-responsive">
                            <table class="table table-sm memolog-table" id="custItemsTable">
                                <thead>
                                    <tr>
                                        <th>Product Name *</th>
                                        <th style="width:72px;">Qty *</th>
                                        <th>Description / Brand</th>
                                        <th>Preferred Store</th>
                                        <th style="width:128px;">Est. Price (Opt.)</th>
                                        <th style="width:40px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="custItemsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin:14px 0 12px;">
                    <label for="custOrderNote">Your order request *</label>
                    <textarea id="custOrderNote" name="original_note" rows="3" required
                              placeholder="Your basket fills this in for you. Or write it your way: Buy 4 burgers and 2 fries from Jollibee, plus 1 pack paracetamol from Mercury Drug."></textarea>
                </div>

                <details class="shop-more">
                    <summary>More details <small class="muted">(preferred store, instructions)</small></summary>
                    <div class="form-group" style="margin:10px 0;">
                        <label for="custPrefStoreInput">Preferred Store <small class="muted">(optional &mdash; fills in when you pick a store above)</small></label>
                        <input type="text" id="custPrefStoreInput" name="preferred_establishment" autocomplete="off"
                               placeholder="e.g. Jollibee, Cadiz Public Market, Mercury Drug...">
                    </div>
                    <div class="form-group">
                        <label for="custAdditionalInstr">Additional Instructions <small class="muted">(optional &mdash; substitutions, budget notes, gate directions)</small></label>
                        <input type="text" id="custAdditionalInstr" name="additional_instructions"
                               placeholder="e.g. Ask me before substituting; keep total under P600 if possible">
                    </div>
                </details>

                <div class="basket-bar" id="basketBar" hidden>
                    <div class="basket-bar-info">
                        <strong id="barCount">0 items</strong>
                        <span class="muted small" id="barTotal"></span>
                    </div>
                    <a href="#deliveryStep" class="btn" id="barContinue">Continue to delivery
                        <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                    </a>
                </div>
            </div>
        </section>

        <!-- STEP 2: DELIVERY ADDRESS -->
        <section class="card wizard-step" id="deliveryStep">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">2</span>
                    <div>
                        <h2>Delivery Address</h2>
                        <small class="muted">Service area: <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province'] . ', ' . $serviceArea['country_name']) ?></small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <?php if (!empty($savedAddresses)): ?>
                    <div class="saved-addr-pills" style="margin-bottom:14px;">
                        <span class="muted small" style="display:block;margin-bottom:6px;">Saved Addresses:</span>
                        <div class="saved-addr-grid">
                            <?php foreach ($savedAddresses as $sa): ?>
                                <button type="button" class="saved-addr-btn <?= !empty($sa['is_default']) ? 'is-selected' : '' ?>"
                                        data-saved-id="<?= (int) $sa['address_id'] ?>"
                                        data-formatted="<?= htmlspecialchars($sa['formatted_address']) ?>"
                                        data-street="<?= htmlspecialchars((string) ($sa['street_address'] ?? '')) ?>"
                                        data-barangay="<?= htmlspecialchars((string) ($sa['barangay'] ?? '')) ?>"
                                        data-city="<?= htmlspecialchars((string) ($sa['city_municipality'] ?? '')) ?>"
                                        data-province="<?= htmlspecialchars((string) ($sa['province'] ?? '')) ?>"
                                        data-landmarks="<?= htmlspecialchars((string) ($sa['landmarks_directions'] ?? '')) ?>"
                                        data-lat="<?= htmlspecialchars((string) ($sa['latitude'] ?? '')) ?>"
                                        data-lng="<?= htmlspecialchars((string) ($sa['longitude'] ?? '')) ?>">
                                    <strong><?= htmlspecialchars($sa['label']) ?></strong>
                                    <small><?= htmlspecialchars(mb_strimwidth((string) $sa['formatted_address'], 0, 70, '…')) ?></small>
                                </button>
                            <?php endforeach; ?>
                            <button type="button" class="saved-addr-btn" data-saved-id="0" data-formatted="">
                                <strong>+ New / One-Time Address</strong>
                                <small>Enter a different destination for this order</small>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <input type="hidden" name="saved_address_id" id="custSavedAddressId" value="">
                <input type="hidden" name="street_address" id="custStreet" value="">
                <input type="hidden" name="barangay" id="custBarangay" value="">
                <input type="hidden" name="city_municipality" id="custCity" value="<?= htmlspecialchars($serviceArea['city']) ?>">
                <input type="hidden" name="province" id="custProvince" value="<?= htmlspecialchars($serviceArea['province']) ?>">
                <input type="hidden" name="delivery_lat" id="custLat" value="">
                <input type="hidden" name="delivery_lng" id="custLng" value="">
                <input type="hidden" name="location_precision" id="custPrecision" value="manual_text">
                <input type="hidden" name="geocode_provider" id="custProvider" value="manual">

                <div class="form-group address-search-group" style="margin-bottom:10px;">
                    <label for="custDeliveryAddress">Delivery Address *</label>
                    <input type="text" id="custDeliveryAddress" name="delivery_address" required autocomplete="off"
                           placeholder="Search street, barangay, subdivision, or landmark in <?= htmlspecialchars($serviceArea['city']) ?>...">
                    <div id="custAddrSuggestions" class="addr-suggestions" style="display:none;"></div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2" style="margin-top:6px;">
                        <span class="muted small" id="custAddrStatus">Search within <?= htmlspecialchars($serviceArea['city'] . ', ' . $serviceArea['province']) ?> (Philippines)</span>
                        <span class="addr-map-actions">
                            <button type="button" class="addr-map-btn" id="custUseGpsBtn">
                                <svg class="i-sm" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                                Use my current location
                            </button>
                            <button type="button" class="addr-map-btn" id="toggleCustOrderMapBtn">
                                <svg class="i-sm" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                Pick on map
                            </button>
                        </span>
                    </div>
                </div>

                <div id="custOrderMapWrap" style="display:none;margin-bottom:12px;">
                    <div id="custOrderMap" class="ws-mini-map"></div>
                    <div class="muted small mono" id="custPinReadout" style="margin-top:4px;">Tap the map or drag the pin &mdash; the address above fills in automatically</div>
                </div>

                <div class="row g-2">
                    <div class="col-md-7">
                        <div class="form-group">
                            <label for="custLandmarks">Landmark / Gate Instructions <small class="muted">(optional)</small></label>
                            <input type="text" id="custLandmarks" name="landmarks_directions" placeholder="e.g. Green gate across from chapel">
                        </div>
                    </div>
                    <div class="col-md-5 d-flex align-items-end">
                        <label class="checkbox-inline" style="margin-bottom:8px;">
                            <input type="checkbox" name="save_to_customer_profile" value="1">
                            <span>Save this address to my profile</span>
                        </label>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 3: CHOOSE A RIDER (optional) -->
        <section class="card wizard-step opt-step" id="riderOptStep">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">+</span>
                    <div>
                        <h2>Choose a Rider <small class="muted">(optional)</small></h2>
                        <small class="muted">Select a preferred available rider or choose Any Available Rider for fastest acceptance.</small>
                    </div>
                </div>
                <span class="pill <?= !empty($availableRiders) ? 'pill-ok' : 'pill-warn' ?>">
                    <?= count($availableRiders) ?> Available Now
                </span>
            </div>
            <div class="card-b">
                <div class="rider-select-grid">
                    <label class="rider-choice-card is-selected">
                        <input type="radio" name="rider_selection_mode" value="any_available" checked data-rider-id="0" data-rider-label="Any Available Rider">
                        <div class="rider-initials-badge any">ANY</div>
                        <div class="rider-choice-body">
                            <strong>Any Available Rider (Recommended)</strong>
                            <small class="muted">Notifies all riders currently marked Available in <?= htmlspecialchars($serviceArea['city']) ?>.</small>
                        </div>
                    </label>

                    <?php foreach ($availableRiders as $r): ?>
                        <label class="rider-choice-card">
                            <input type="radio" name="rider_selection_mode" value="preferred_rider"
                                   data-rider-id="<?= (int) $r['rider_id'] ?>"
                                   data-rider-label="<?= htmlspecialchars($r['full_name'] . ' (' . $r['rider_code'] . ')') ?>">
                            <div class="rider-initials-badge"><?= htmlspecialchars($r['initials']) ?></div>
                            <div class="rider-choice-body">
                                <strong><?= htmlspecialchars($r['full_name']) ?> <span class="muted small mono"><?= htmlspecialchars($r['rider_code']) ?></span></strong>
                                <div class="rider-choice-meta">
                                    <span class="avail-dot available">Available</span>
                                    <span><?= htmlspecialchars($r['service_area_label']) ?></span>
                                    <span><?= (int) $r['completed_total'] ?> completed</span>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="preferred_rider_id" id="custPreferredRiderId" value="">

                <?php if (empty($availableRiders)): ?>
                    <div class="alert-box warning" style="margin-top:12px;">
                        <span>No riders are currently marked Available. You can still submit your order — it enters the Open Pool and notifies riders as soon as they go Available.</span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- STEP 4: REVIEW ORDER -->
        <section class="card wizard-step">
            <div class="card-h">
                <div class="step-title">
                    <span class="step-num">3</span>
                    <div>
                        <h2>Review Order</h2>
                        <small class="muted">Confirm your request, destination, payment preference, and preliminary estimate before submitting.</small>
                    </div>
                </div>
            </div>
            <div class="card-b">
                <div class="row g-3">
                    <div class="col-md-7">
                        <div class="review-summary-card" style="margin-bottom:14px;">
                            <div class="est-head">ORDER SUMMARY PREVIEW</div>
                            <div class="review-line"><span>Request Note</span><strong id="revNote">Enter what you need in Step 1</strong></div>
                            <div class="review-line"><span>Items &amp; Stores</span><span id="revItems" class="muted">Auto-organized from your note</span></div>
                            <div class="review-line"><span>Delivery Address</span><strong id="revAddress">Enter delivery address in Step 2</strong></div>
                            <div class="review-line"><span>Rider Choice</span><strong id="revRider">Any Available Rider</strong></div>
                            <div class="review-line">
                                <span>Name on Receipt</span>
                                <span>
                                    <strong id="revReceiptName"><?= htmlspecialchars($defaultReceiptName) ?></strong>
                                    <button type="button" class="text-link small" id="toggleOrderReceiptName" style="margin-left:6px;background:none;border:0;padding:0;cursor:pointer;">Customize</button>
                                </span>
                            </div>
                        </div>

                        <div id="orderReceiptNameWrap" class="form-group" style="display:none;margin-bottom:12px;">
                            <label for="custReceiptDisplayName">Custom Receipt Display Name <small class="muted">(optional override for this order only)</small></label>
                            <input type="text" id="custReceiptDisplayName" name="receipt_display_name"
                                   value="<?= htmlspecialchars($defaultReceiptName) ?>" maxlength="120">
                        </div>

                        <div class="row g-2" style="margin-bottom:12px;">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label for="custPaymentMethod">Payment Preference</label>
                                    <select id="custPaymentMethod" name="payment_method">
                                        <option value="cash_on_delivery" <?= $defaultPay === 'cash_on_delivery' ? 'selected' : '' ?>>Cash on Delivery (COD)</option>
                                        <option value="advance_payment" <?= $defaultPay === 'advance_payment' ? 'selected' : '' ?>>Advance Payment (GCash / Bank Ref)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6 adv-opt">
                                <div class="form-group">
                                    <label for="custMaxSpend">Optional Spending Limit (&#8369;) <small class="muted">(optional)</small></label>
                                    <input type="number" step="0.01" min="0" id="custMaxSpend" name="max_spending_limit" placeholder="e.g. 500.00 (no limit if blank)">
                                </div>
                            </div>
                            <div class="col-sm-6 adv-opt">
                                <div class="form-group">
                                    <label for="custSubPref">If an Item Is Unavailable</label>
                                    <select id="custSubPref" name="substitution_preference">
                                        <?php foreach (CustomerOrder::SUBSTITUTION_PREFERENCES as $subKey => $subLabel): ?>
                                            <option value="<?= htmlspecialchars($subKey) ?>"><?= htmlspecialchars($subLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6 adv-opt">
                                <div class="form-group">
                                    <label for="custEstBudget">Optional Budget Estimate (&#8369;) <small class="muted">(leave blank if unknown)</small></label>
                                    <input type="number" step="0.01" min="0" id="custEstBudget" name="estimated_purchase_total" placeholder="Leave blank if unknown">
                                </div>
                            </div>
                        </div>
                        <button type="button" class="more-opts-btn" id="moreOptsBtn">+ More options (spending limit, substitutions, budget)</button>

                        <div id="custAdvancePayFields" class="row g-2" style="display:<?= $defaultPay === 'advance_payment' ? 'flex' : 'none' ?>;">
                            <div class="col-sm-7">
                                <div class="form-group">
                                    <label for="custPayRef">Payment Reference No.</label>
                                    <input type="text" id="custPayRef" name="payment_reference" placeholder="e.g. GCASH-928374615">
                                </div>
                            </div>
                            <div class="col-sm-5">
                                <div class="form-group">
                                    <label for="custAdvAmt">Amount Sent (P)</label>
                                    <input type="number" step="0.01" min="0" id="custAdvAmt" name="advance_amount_paid" placeholder="0.00">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-5">
                        <div class="estimate-summary-box"
                             data-delivery-fee="<?= number_format($deliveryRate, 2, '.', '') ?>"
                             data-tax-enabled="<?= !empty($taxConfig['enabled']) ? '1' : '0' ?>"
                             data-tax-rate="<?= number_format((float) $taxConfig['rate_percent'], 2, '.', '') ?>">
                            <div class="est-head">PRELIMINARY ESTIMATE</div>
                            <div class="est-row">
                                <span>Items Subtotal</span>
                                <strong id="estItemsAmt">Price to be confirmed</strong>
                            </div>
                            <div class="est-row">
                                <span>Delivery / Service Fee</span>
                                <strong class="mono">P<?= number_format($deliveryRate, 2) ?></strong>
                            </div>
                            <?php if (!empty($taxConfig['enabled'])): ?>
                            <div class="est-row">
                                <span><?= htmlspecialchars($taxConfig['label']) ?> (<?= number_format((float) $taxConfig['rate_percent'], 2) ?>%)</span>
                                <strong id="estTaxAmt">To be confirmed</strong>
                            </div>
                            <?php endif; ?>
                            <div class="est-row est-total">
                                <span>Estimated Total</span>
                                <strong id="estGrandTotal">P<?= number_format($deliveryRate, 2) ?> + items TBC</strong>
                            </div>
                            <small class="muted" style="display:block;margin-top:8px;">
                                Unknown prices are never treated as P0.00. Your rider will record actual purchase prices and notify you if prices exceed your estimate.
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STEP 5: SUBMIT ORDER -->
        <section class="card wizard-step">
            <div class="card-b d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="step-title">
                    <span class="step-num">4</span>
                    <div>
                        <h2 style="margin:0;font-size:16px;">Ready to Submit?</h2>
                        <small class="muted">We'll generate your order reference, issue a Preliminary Order Summary, and alert your rider right away.</small>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="index.php?page=portal" class="btn alt">Cancel</a>
                    <button type="submit" class="btn btn-primary-cta">
                        <span>Submit Order</span>
                        <svg class="i-sm btn-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </div>
        </section>
    </form>
</div>
<script>
(function () {
    var b = document.getElementById('moreOptsBtn'), f = b && b.closest('form');
    if (b) b.addEventListener('click', function () { f.classList.toggle('show-adv'); b.textContent = f.classList.contains('show-adv') ? '- Fewer options' : '+ More options (spending limit, substitutions, budget)'; });
    var r = document.getElementById('riderOptStep');
    if (r) r.querySelector('.card-h').addEventListener('click', function () { r.classList.toggle('open'); });
})();
</script>
