(function () {
    'use strict';

    var formEl = document.getElementById('customerOrderForm');
    if (!formEl) return;

    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    var savedBtns = document.querySelectorAll('.saved-addr-btn');
    var noteInput = document.getElementById('custOrderNote');
    var prefStoreInput = document.getElementById('custPrefStoreInput');
    var addrInput = document.getElementById('custDeliveryAddress');
    var savedIdInput = document.getElementById('custSavedAddressId');
    var streetInput = document.getElementById('custStreet');
    var brgyInput = document.getElementById('custBarangay');
    var cityInput = document.getElementById('custCity');
    var provInput = document.getElementById('custProvince');
    var landInput = document.getElementById('custLandmarks');
    var latInput = document.getElementById('custLat');
    var lngInput = document.getElementById('custLng');
    var precInput = document.getElementById('custPrecision');
    var itemsWrap = document.getElementById('custParsedItemsWrap');
    var itemsBody = document.getElementById('custItemsBody');
    var estBox = document.querySelector('.estimate-summary-box');
    var budgetInput = document.getElementById('custEstBudget');
    var recNameInput = document.getElementById('custReceiptDisplayName');

    var changeHooks = [];

    function updateReviewPreview() {
        var revNote = document.getElementById('revNote');
        var revItems = document.getElementById('revItems');
        var revAddr = document.getElementById('revAddress');
        var revRec = document.getElementById('revReceiptName');

        if (revNote) {
            var nt = (noteInput?.value || '').trim();
            revNote.textContent = nt ? (nt.length > 100 ? nt.slice(0, 100) + '…' : nt) : 'Enter what you need in Step 1';
        }
        if (revAddr) {
            var ad = (addrInput?.value || '').trim();
            revAddr.textContent = ad || 'Enter delivery address in Step 2';
        }
        if (revRec && recNameInput) {
            revRec.textContent = recNameInput.value.trim() || 'Default account name';
        }
        if (revItems) {
            var rows = itemsBody ? itemsBody.querySelectorAll('tr') : [];
            var summary = [];
            rows.forEach(function (tr) {
                var n = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
                var q = (tr.querySelector('[name="item_qty[]"]')?.value || '1').trim();
                var st = (tr.querySelector('[name="item_store[]"]')?.value || '').trim();
                var pr = (tr.querySelector('[name="item_est_price[]"]')?.value || '').trim();
                if (n) {
                    summary.push(q + 'x ' + n + (st ? ' @ ' + st : '') + (pr ? ' (~P' + parseFloat(pr).toFixed(2) + ')' : ' (Price to be confirmed)'));
                }
            });
            var defStore = (prefStoreInput?.value || '').trim();
            if (summary.length > 0) {
                revItems.textContent = summary.join(' · ');
                revItems.classList.remove('muted');
            } else if (defStore) {
                revItems.textContent = 'Preferred store: ' + defStore + ' (items parsed on submit)';
            } else {
                revItems.textContent = 'Auto-organized from your note (Price to be confirmed)';
            }
        }
    }

    function recalcEstimate() {
        if (!estBox) return;
        var fee = parseFloat(estBox.dataset.deliveryFee || '0') || 0;
        var taxOn = estBox.dataset.taxEnabled === '1';
        var taxRate = parseFloat(estBox.dataset.taxRate || '0') || 0;

        var rows = itemsBody ? itemsBody.querySelectorAll('tr') : [];
        var pricedCount = 0;
        var unpricedCount = 0;
        var itemsSum = 0;
        rows.forEach(function (tr) {
            var name = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
            if (!name) return;
            var q = parseFloat(tr.querySelector('[name="item_qty[]"]')?.value || '1') || 1;
            var rawP = (tr.querySelector('[name="item_est_price[]"]')?.value || '').trim();
            if (rawP !== '' && !isNaN(parseFloat(rawP)) && parseFloat(rawP) > 0) {
                itemsSum += q * parseFloat(rawP);
                pricedCount++;
            } else {
                unpricedCount++;
            }
        });

        var budgetRaw = (budgetInput?.value || '').trim();
        var hasBudget = budgetRaw !== '' && !isNaN(parseFloat(budgetRaw)) && parseFloat(budgetRaw) > 0;
        var hasUnknown = false;
        var subtotalKnown = null;

        if (pricedCount > 0) {
            subtotalKnown = itemsSum;
            hasUnknown = unpricedCount > 0;
        } else if (hasBudget) {
            subtotalKnown = parseFloat(budgetRaw);
            hasUnknown = unpricedCount > 0;
        } else {
            subtotalKnown = null;
            hasUnknown = true;
        }

        var elSub = document.getElementById('estItemsAmt');
        var elTax = document.getElementById('estTaxAmt');
        var elGrand = document.getElementById('estGrandTotal');

        if (subtotalKnown === null) {
            if (elSub) elSub.textContent = 'Price to be confirmed';
            if (elTax) elTax.textContent = 'To be confirmed';
            if (elGrand) elGrand.textContent = 'P' + fee.toFixed(2) + ' + items TBC';
        } else if (hasUnknown) {
            if (elSub) elSub.textContent = 'P' + subtotalKnown.toFixed(2) + ' + unpriced TBC';
            if (elTax) elTax.textContent = 'To be confirmed';
            if (elGrand) elGrand.textContent = 'P' + (subtotalKnown + fee).toFixed(2) + ' + TBC';
        } else {
            var taxAmt = taxOn ? ((subtotalKnown + fee) * (taxRate / 100)) : 0;
            var grand = subtotalKnown + fee + taxAmt;
            if (elSub) elSub.textContent = 'P' + subtotalKnown.toFixed(2);
            if (elTax) elTax.textContent = 'P' + taxAmt.toFixed(2);
            if (elGrand) elGrand.textContent = 'P' + grand.toFixed(2);
        }
        updateReviewPreview();
        changeHooks.forEach(function (fn) { try { fn(); } catch (e) { /* ignore hook errors */ } });
    }

    function applySavedBtn(btn) {
        savedBtns.forEach(function (b) { b.classList.remove('is-selected'); });
        btn.classList.add('is-selected');
        savedIdInput.value = btn.dataset.savedId || '';
        if (btn.dataset.savedId && btn.dataset.savedId !== '0') {
            addrInput.value = btn.dataset.formatted || '';
            streetInput.value = btn.dataset.street || '';
            brgyInput.value = btn.dataset.barangay || '';
            cityInput.value = btn.dataset.city || cityInput.value;
            provInput.value = btn.dataset.province || provInput.value;
            landInput.value = btn.dataset.landmarks || '';
            latInput.value = btn.dataset.lat || '';
            lngInput.value = btn.dataset.lng || '';
            precInput.value = (btn.dataset.lat && btn.dataset.lng) ? 'saved_profile' : 'manual_text';
        } else {
            addrInput.value = '';
            latInput.value = '';
            lngInput.value = '';
            precInput.value = 'manual_text';
            addrInput.focus();
        }
        updateReviewPreview();
    }
    savedBtns.forEach(function (btn) {
        btn.addEventListener('click', function () { applySavedBtn(btn); });
        if (btn.classList.contains('is-selected') && btn.dataset.savedId && btn.dataset.savedId !== '0') {
            applySavedBtn(btn);
        }
    });

    prefStoreInput?.addEventListener('input', updateReviewPreview);

    // PH-bounded address autocomplete + optional manual pin refinement
    var suggBox = document.getElementById('custAddrSuggestions');
    var addrStatusEl = document.getElementById('custAddrStatus');
    var orderMapWrap = document.getElementById('custOrderMapWrap');
    var orderMapBtn = document.getElementById('toggleCustOrderMapBtn');
    var pinReadout = document.getElementById('custPinReadout');
    var orderMap = null, orderMarker = null;
    var defLat = parseFloat(formEl.dataset.defaultLat || '10.9500') || 10.9500;
    var defLng = parseFloat(formEl.dataset.defaultLng || '123.3000') || 123.3000;
    var tileUrl = formEl.dataset.tileUrl || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
    var tileAttribution = formEl.dataset.tileAttr || '&copy; OpenStreetMap contributors';

    // ---- Map tap / GPS -> address ----
    var revSeq = 0;
    var lastGoodPin = null;
    function setAddrStatus(msg, warn) {
        if (!addrStatusEl) return;
        addrStatusEl.textContent = msg;
        addrStatusEl.classList.toggle('is-warn', !!warn);
    }
    function reverseAndFill(lat, lng) {
        var seq = ++revSeq;
        setAddrStatus('Finding the address for your pin…');
        fetch('index.php?page=stores&action=reverseGeocodeJson&lat=' + encodeURIComponent(lat) + '&lng=' + encodeURIComponent(lng), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (seq !== revSeq) return; // a newer tap replaced this one
                if (!d || !d.ok) {
                    setAddrStatus((d && d.notice) || 'Could not use that spot. Try another.', true);
                    if (lastGoodPin) { setOrderPin(lastGoodPin[0], lastGoodPin[1], 'manual_pin'); }
                    else { latInput.value = ''; lngInput.value = ''; if (orderMarker && orderMap) { orderMap.removeLayer(orderMarker); orderMarker = null; } }
                    return;
                }
                lastGoodPin = [lat, lng];
                savedIdInput.value = '';
                savedBtns.forEach(function (b) { b.classList.remove('is-selected'); });
                addrInput.value = d.formatted_address || '';
                streetInput.value = d.street_address || '';
                brgyInput.value = d.barangay || '';
                cityInput.value = d.city_municipality || cityInput.value;
                provInput.value = d.province || provInput.value;
                latInput.value = Number(d.lat).toFixed(6);
                lngInput.value = Number(d.lng).toFixed(6);
                precInput.value = 'manual_pin';
                var prov = document.getElementById('custProvider');
                if (prov) prov.value = d.geocode_provider || 'map_pin_reverse';
                addrInput.classList.remove('is-invalid');
                setAddrStatus(d.notice || 'Delivery address set from your pin. Drag the pin to adjust.');
                updateReviewPreview();
            })
            .catch(function () {
                if (seq !== revSeq) return;
                setAddrStatus('Could not look up that address. Check your connection and try again.', true);
            });
    }

    var gpsBtn = document.getElementById('custUseGpsBtn');
    gpsBtn?.addEventListener('click', function () {
        if (!navigator.geolocation) { setAddrStatus('Your browser cannot share its location. Tap "Pick on map" instead.', true); return; }
        gpsBtn.disabled = true;
        setAddrStatus('Getting your location…');
        navigator.geolocation.getCurrentPosition(function (pos) {
            gpsBtn.disabled = false;
            var la = pos.coords.latitude, ln = pos.coords.longitude;
            ensureOrderMap(la, ln);
            setOrderPin(la, ln, 'manual_pin');
            reverseAndFill(la, ln);
        }, function (err) {
            gpsBtn.disabled = false;
            setAddrStatus(err && err.code === 1
                ? 'Location permission is blocked. Allow it in your browser, or tap "Pick on map".'
                : 'Could not get your location. Tap "Pick on map" instead.', true);
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
    });

    function ensureOrderMap(lat, lng) {
        if (!orderMapWrap || !window.L) return;
        orderMapWrap.style.display = 'block';
        var la = !isNaN(lat) ? lat : defLat;
        var ln = !isNaN(lng) ? lng : defLng;
        if (!orderMap) {
            orderMap = L.map('custOrderMap').setView([la, ln], 15);
            L.tileLayer(tileUrl, {
                attribution: tileAttribution,
                maxZoom: 19
            }).addTo(orderMap);
            orderMap.on('click', function (ev) {
                setOrderPin(ev.latlng.lat, ev.latlng.lng, 'manual_pin');
                reverseAndFill(ev.latlng.lat, ev.latlng.lng);
            });
        }
        setTimeout(function () { orderMap.invalidateSize(); }, 160);
        if (!isNaN(lat) && !isNaN(lng)) setOrderPin(lat, lng, null);
    }

    function setOrderPin(lat, lng, precOverride) {
        latInput.value = lat.toFixed(6);
        lngInput.value = lng.toFixed(6);
        if (precOverride) precInput.value = precOverride;
        if (pinReadout) pinReadout.textContent = 'Selected pin: ' + lat.toFixed(5) + ', ' + lng.toFixed(5) + ' (drag to refine)';
        if (orderMap && window.L) {
            if (!orderMarker) {
                orderMarker = L.marker([lat, lng], { draggable: true }).addTo(orderMap);
                orderMarker.on('dragend', function () {
                    var p = orderMarker.getLatLng();
                    latInput.value = p.lat.toFixed(6);
                    lngInput.value = p.lng.toFixed(6);
                    precInput.value = 'manual_pin';
                    if (pinReadout) pinReadout.textContent = 'Refined pin: ' + p.lat.toFixed(5) + ', ' + p.lng.toFixed(5);
                    reverseAndFill(p.lat, p.lng);
                });
            } else {
                orderMarker.setLatLng([lat, lng]);
            }
            orderMap.setView([lat, lng], 16);
        }
    }

    orderMapBtn?.addEventListener('click', function () {
        if (orderMapWrap.style.display === 'none') {
            ensureOrderMap(parseFloat(latInput.value), parseFloat(lngInput.value));
        } else {
            orderMapWrap.style.display = 'none';
        }
    });

    var timer = null;
    if (addrInput && suggBox) {
        addrInput.addEventListener('input', function () {
            savedIdInput.value = '';
            updateReviewPreview();
            clearTimeout(timer);
            var q = addrInput.value.trim();
            if (q.length < 2) { suggBox.style.display = 'none'; return; }
            timer = setTimeout(function () {
                fetch('index.php?page=stores&action=geocodeJson&q=' + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (addrStatusEl && data && data.notice) addrStatusEl.textContent = data.notice;
                        if (!data || !data.ok || !Array.isArray(data.results) || !data.results.length) {
                            suggBox.style.display = 'none';
                            return;
                        }
                        suggBox.innerHTML = '';
                        data.results.forEach(function (item) {
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'addr-suggestion-item';
                            var label = item.formatted_address || item.display_name || '';
                            b.innerHTML = '<strong>' + label.replace(/</g, '&lt;') + '</strong>' +
                                (item.precision_label ? '<div class="muted small">' + item.precision_label.replace(/</g, '&lt;') + '</div>' : '');
                            b.addEventListener('click', function () {
                                addrInput.value = label;
                                streetInput.value = item.street_address || '';
                                brgyInput.value = item.barangay || '';
                                cityInput.value = item.city_municipality || cityInput.value;
                                provInput.value = item.province || provInput.value;
                                var la = parseFloat(item.lat ?? item.latitude);
                                var ln = parseFloat(item.lng ?? item.longitude);
                                latInput.value = !isNaN(la) ? la.toFixed(6) : '';
                                lngInput.value = !isNaN(ln) ? ln.toFixed(6) : '';
                                precInput.value = item.location_precision || 'street_level';
                                document.getElementById('custProvider').value = item.geocode_provider || 'nominatim_ph_bounded';
                                suggBox.style.display = 'none';
                                if (!isNaN(la) && !isNaN(ln)) {
                                    ensureOrderMap(la, ln);
                                }
                                updateReviewPreview();
                            });
                            suggBox.appendChild(b);
                        });
                        suggBox.style.display = 'block';
                    }).catch(function () { suggBox.style.display = 'none'; });
            }, 340);
        });
    }
    document.addEventListener('click', function (e) {
        if (suggBox && !suggBox.contains(e.target) && e.target !== addrInput) suggBox.style.display = 'none';
    });

    // Rider radio cards
    var riderCards = document.querySelectorAll('.rider-choice-card');
    var prefRiderInput = document.getElementById('custPreferredRiderId');
    var revRider = document.getElementById('revRider');
    riderCards.forEach(function (card) {
        var radio = card.querySelector('input[type="radio"]');
        if (!radio) return;
        radio.addEventListener('change', function () {
            riderCards.forEach(function (c) { c.classList.remove('is-selected'); });
            card.classList.add('is-selected');
            prefRiderInput.value = radio.dataset.riderId && radio.dataset.riderId !== '0' ? radio.dataset.riderId : '';
            if (revRider) revRider.textContent = radio.dataset.riderLabel || 'Any Available Rider';
        });
    });

    // Optional receipt name override toggle in Step 4
    document.getElementById('toggleOrderReceiptName')?.addEventListener('click', function () {
        var w = document.getElementById('orderReceiptNameWrap');
        if (w) w.style.display = (w.style.display === 'none') ? 'block' : 'none';
    });
    recNameInput?.addEventListener('input', updateReviewPreview);

    // Payment method toggle
    var paySel = document.getElementById('custPaymentMethod');
    var advFields = document.getElementById('custAdvancePayFields');
    if (paySel && advFields) {
        paySel.addEventListener('change', function () {
            advFields.style.display = paySel.value === 'advance_payment' ? 'flex' : 'none';
        });
    }

    function esc(v) {
        return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    function addItemRow(it) {
        itemsWrap.style.display = 'block';
        var defaultStore = (it.preferred_store || (it.no_default_store ? '' : prefStoreInput?.value) || '').trim();
        var tr = document.createElement('tr');
        tr.dataset.image = it.image || '';
        var thumb = it.image
            ? '<img class="basket-thumb" src="' + esc(it.image) + '" alt="" loading="lazy">'
            : '';
        tr.innerHTML =
            '<td><div class="basket-name-cell">' + thumb +
            '<input type="text" name="item_name[]" value="' + esc(it.item_name) + '" placeholder="Product name" required></div>' +
            '<input type="hidden" name="item_category[]" value="' + esc(it.suggested_category || 'Other') + '">' +
            '<input type="hidden" name="item_source[]" value="' + esc(it.item_source || 'manual_entry') + '">' +
            '<input type="hidden" name="item_unit[]" value="' + esc(it.unit) + '"></td>' +
            '<td><input type="number" step="0.5" min="0.5" name="item_qty[]" value="' + esc(it.quantity || '1') + '" required></td>' +
            '<td><input type="text" name="item_specs[]" value="' + esc(it.specifications) + '" placeholder="Size / variant" style="margin-bottom:4px;">' +
            '<input type="text" name="item_brand[]" value="' + esc(it.preferred_brand) + '" placeholder="Preferred brand (opt.)"></td>' +
            '<td><input type="text" name="item_store[]" value="' + esc(defaultStore) + '" placeholder="Any nearby store"></td>' +
            '<td><input type="number" step="0.01" min="0.01" name="item_est_price[]" value="' + (it.estimated_unit_price ? Number(it.estimated_unit_price).toFixed(2) : '') + '" placeholder="Price TBC"></td>' +
            '<td><button type="button" class="btn alt sm remove-item-btn" aria-label="Remove item">&times;</button></td>';
        tr.querySelector('.remove-item-btn').addEventListener('click', function () {
            tr.remove();
            syncNoteFromBasket();
            recalcEstimate();
        });
        tr.querySelectorAll('input').forEach(function (inp) { inp.addEventListener('input', recalcEstimate); });
        itemsBody.appendChild(tr);
        recalcEstimate();
        return tr;
    }

    // ---- Basket <-> note sync (never overwrites text the customer typed themselves) ----
    var lastAutoNote = '';
    function basketLines() {
        var lines = [];
        itemsBody.querySelectorAll('tr').forEach(function (tr) {
            var nm = (tr.querySelector('[name="item_name[]"]')?.value || '').trim();
            var q = (tr.querySelector('[name="item_qty[]"]')?.value || '1').trim();
            var st = (tr.querySelector('[name="item_store[]"]')?.value || '').trim();
            if (nm) lines.push(q + 'x ' + nm + (st ? ' (' + st + ')' : ''));
        });
        return lines;
    }
    function syncNoteFromBasket() {
        if (!noteInput) return;
        var cur = noteInput.value.trim();
        if (cur !== '' && cur !== lastAutoNote) return; // customer wrote their own note: keep it
        lastAutoNote = basketLines().join('\n');
        noteInput.value = lastAutoNote;
        updateReviewPreview();
    }

    function rowKey(tr) {
        return (tr.querySelector('[name="item_name[]"]')?.value || '').trim().toLowerCase() + '|' +
            (tr.querySelector('[name="item_store[]"]')?.value || '').trim().toLowerCase();
    }
    function findRow(name, store) {
        var key = String(name || '').trim().toLowerCase() + '|' + String(store || '').trim().toLowerCase();
        var hit = null;
        itemsBody.querySelectorAll('tr').forEach(function (tr) { if (!hit && rowKey(tr) === key) hit = tr; });
        return hit;
    }
    function qtyOf(name, store) {
        var tr = findRow(name, store);
        return tr ? (parseFloat(tr.querySelector('[name="item_qty[]"]').value) || 0) : 0;
    }
    function setQty(it, qty) {
        var tr = findRow(it.item_name, it.preferred_store);
        if (qty <= 0) {
            if (tr) tr.remove();
        } else if (tr) {
            tr.querySelector('[name="item_qty[]"]').value = String(qty);
        } else {
            if (prefStoreInput && it.preferred_store && !prefStoreInput.value.trim()) prefStoreInput.value = it.preferred_store;
            addItemRow(Object.assign({ quantity: qty }, it));
        }
        syncNoteFromBasket();
        recalcEstimate();
    }

    window.MemologOrder = {
        setQty: setQty,
        addRow: addItemRow,
        qtyOf: qtyOf,
        onChange: function (fn) { changeHooks.push(fn); },
        itemRows: function () { return itemsBody.querySelectorAll('tr'); },
        syncNote: syncNoteFromBasket,
        focusNote: function () { noteInput && noteInput.focus(); }
    };

    noteInput?.addEventListener('input', updateReviewPreview);
    budgetInput?.addEventListener('input', recalcEstimate);
    recalcEstimate();
})();
