/* MEMOLOG admin Store Map: see every store, place/fix coordinates, add by tapping the map, import nearby places. */
(function () {
    'use strict';

    var cfgEl = document.getElementById('storeMapConfig');
    var canvas = document.getElementById('storeMapCanvas');
    if (!cfgEl || !canvas) return;
    var cfg = JSON.parse(cfgEl.textContent);
    if (!window.L) {
        canvas.innerHTML = '<div class="sm-empty">The map library could not load. Check your internet connection and reload.</div>';
        return;
    }

    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var stores = cfg.stores.slice();
    var markers = {};          // store id -> marker
    var extMarkers = {};       // external place key -> marker
    var extPlaces = {};        // external place key -> place
    var tempMarker = null;
    var placing = null;        // store waiting for a map tap
    var toastTimer = null;

    var map = L.map(canvas).setView(cfg.center, 13);
    L.tileLayer(cfg.tileUrl, { attribution: cfg.tileAttr, maxZoom: 19 }).addTo(map);
    L.circle(cfg.center, { radius: cfg.radiusKm * 1000, color: '#e85d22', weight: 1.5, fillOpacity: 0.04, dashArray: '6 6', interactive: false }).addTo(map);

    // ---------- helpers ----------
    function el(tag, attrs, kids) {
        var n = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'class') n.className = v;
            else if (k === 'text') n.textContent = v;
            else if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), v);
            else n.setAttribute(k, v === true ? '' : v);
        });
        [].concat(kids || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
        return n;
    }
    function toast(msg, isErr) {
        var t = $('#smToast');
        t.textContent = msg;
        t.classList.toggle('is-err', !!isErr);
        t.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.hidden = true; }, 3600);
    }
    function km(a, b) {
        var R = 6371, rad = Math.PI / 180;
        var dLat = (b[0] - a[0]) * rad, dLng = (b[1] - a[1]) * rad;
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 2 * R * Math.asin(Math.sqrt(h));
    }
    function outsideArea(s) { return s.lat !== null && km(cfg.center, [s.lat, s.lng]) > cfg.radiusKm; }
    function api(url, body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf, 'Accept': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (r) { return r.json(); });
    }
    function pinIcon(iconUrl, cls) {
        return L.divIcon({
            className: 'sm-pin ' + (cls || ''), iconSize: [40, 40], iconAnchor: [8, 38], popupAnchor: [12, -34],
            html: '<span><img src="' + iconUrl + '" alt=""></span>'
        });
    }
    function setBanner(text, onCancel) {
        var b = $('#smBanner');
        b.innerHTML = '';
        if (!text) { b.hidden = true; return; }
        b.appendChild(el('span', { text: text }));
        b.appendChild(el('button', { type: 'button', class: 'btn alt sm', onclick: onCancel, text: 'Cancel' }));
        b.hidden = false;
    }

    // ---------- store markers ----------
    function popupFor(s) {
        return el('div', { class: 'sm-pop' }, [
            el('strong', { text: s.name }),
            el('div', { class: 'sm-pop-meta', text: s.category + ' · ' + s.items + ' item' + (s.items === 1 ? '' : 's') + (s.active ? '' : ' · hidden') }),
            el('div', { class: 'sm-pop-meta', text: s.address }),
            el('div', { class: 'sm-pop-actions' }, [
                el('a', { class: 'btn sm', href: 'index.php?page=stores&action=manage&id=' + s.id, text: 'Manage menu' })
            ])
        ]);
    }
    function addStoreMarker(s) {
        if (s.lat === null) return;
        if (markers[s.id]) map.removeLayer(markers[s.id]);
        var m = L.marker([s.lat, s.lng], { draggable: true, icon: pinIcon(s.icon, s.active ? '' : 'is-off'), title: s.name });
        m.bindPopup(function () { return popupFor(s); });
        m.on('dragend', function () {
            var p = m.getLatLng(), old = [s.lat, s.lng];
            api('index.php?page=stores&action=saveStoreLocation', { id: s.id, lat: p.lat, lng: p.lng }).then(function (d) {
                if (!d.ok) throw new Error(d.error || 'Could not save');
                s.lat = d.lat; s.lng = d.lng;
                toast('Saved the new location for ' + s.name + '.');
                renderLists();
            }).catch(function (e) { m.setLatLng(old); toast(e.message || 'Could not save the location.', true); });
        });
        m.addTo(map);
        markers[s.id] = m;
    }
    stores.forEach(addStoreMarker);

    // ---------- sidebar ----------
    var tabs = document.querySelectorAll('.sm-tab');
    function selectTab(name) {
        tabs.forEach(function (t) { t.classList.toggle('is-on', t.dataset.tab === name); });
        document.querySelectorAll('.sm-pane').forEach(function (p) { p.hidden = p.dataset.pane !== name; });
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { selectTab(t.dataset.tab); }); });

    function focusStore(s) {
        if (s.lat === null) { startPlacing(s); return; }
        map.flyTo([s.lat, s.lng], Math.max(map.getZoom(), 17), { duration: 0.6 });
        setTimeout(function () { markers[s.id] && markers[s.id].openPopup(); }, 650);
    }
    function storeRow(s, withPlace) {
        var row = el('div', { class: 'sm-item' + (s.active ? '' : ' is-off'), role: 'button', tabindex: '0', onclick: function () { focusStore(s); } }, [
            el('img', { src: s.icon, alt: '' }),
            el('span', { class: 'sm-item-body' }, [
                el('strong', { text: s.name }),
                el('span', { text: s.address })
            ]),
            withPlace ? el('button', { type: 'button', class: 'btn sm', onclick: function (e) { e.stopPropagation(); startPlacing(s); }, text: 'Place on map' }) : null
        ]);
        if (!withPlace && outsideArea(s)) row.querySelector('strong').appendChild(el('span', { class: 'sm-tag', text: 'Outside area' }));
        row.addEventListener('keydown', function (e) { if (e.key === 'Enter') focusStore(s); });
        return row;
    }
    function renderLists() {
        var q = ($('.sm-filter').value || '').trim().toLowerCase();
        var mine = $('[data-list="mine"]'), un = $('[data-list="unmapped"]');
        mine.innerHTML = ''; un.innerHTML = '';
        var nMine = 0, nUn = 0;
        stores.forEach(function (s) {
            if (s.lat === null) { nUn++; un.appendChild(storeRow(s, true)); return; }
            nMine++;
            if (!q || (s.name + ' ' + s.address + ' ' + s.category).toLowerCase().indexOf(q) >= 0) mine.appendChild(storeRow(s, false));
        });
        if (!mine.children.length) mine.appendChild(el('div', { class: 'sm-empty', text: nMine ? 'No stores match that filter.' : 'No store has a map location yet.' }));
        if (!un.children.length) un.appendChild(el('div', { class: 'sm-empty', text: 'Every store is on the map.' }));
        document.querySelector('[data-count="mine"]').textContent = nMine;
        document.querySelector('[data-count="unmapped"]').textContent = nUn;
    }
    $('.sm-filter').addEventListener('input', renderLists);

    // ---------- placing an existing store ----------
    function startPlacing(s) {
        placing = s;
        clearTemp();
        canvas.style.cursor = 'crosshair';
        setBanner('Tap the map where “' + s.name + '” is', stopPlacing);
    }
    function stopPlacing() { placing = null; canvas.style.cursor = ''; setBanner(''); }

    // ---------- tap map ----------
    function clearTemp() { if (tempMarker) { map.removeLayer(tempMarker); tempMarker = null; } }
    map.on('click', function (ev) {
        var lat = ev.latlng.lat, lng = ev.latlng.lng;
        if (placing) {
            var s = placing;
            api('index.php?page=stores&action=saveStoreLocation', { id: s.id, lat: lat, lng: lng }).then(function (d) {
                if (!d.ok) throw new Error(d.error || 'Could not save');
                s.lat = d.lat; s.lng = d.lng;
                stopPlacing();
                addStoreMarker(s);
                renderLists();
                selectTab('mine');
                toast(s.name + ' is now on the map.');
                focusStore(s);
            }).catch(function (e) { toast(e.message || 'Could not save the location.', true); });
            return;
        }
        clearTemp();
        tempMarker = L.marker([lat, lng], { icon: pinIcon('assets/images/cat/store.svg', 'is-temp') }).addTo(map);
        var box = el('div', { class: 'sm-pop' }, [el('strong', { text: 'Finding the address…' })]);
        tempMarker.bindPopup(box).openPopup();
        fetch('index.php?page=stores&action=reverseGeocodeJson&lat=' + lat + '&lng=' + lng, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                box.innerHTML = '';
                if (!d.ok) { box.appendChild(el('strong', { text: 'Outside the delivery area' })); box.appendChild(el('div', { class: 'sm-pop-meta', text: d.notice || '' })); return; }
                box.appendChild(el('strong', { text: 'Add a store here?' }));
                box.appendChild(el('div', { class: 'sm-pop-meta', text: d.formatted_address }));
                box.appendChild(el('div', { class: 'sm-pop-actions' }, [
                    el('button', { type: 'button', class: 'btn sm', onclick: function () { openAddDialog(lat, lng, d); }, text: 'Add store' })
                ]));
            })
            .catch(function () { box.innerHTML = ''; box.appendChild(el('strong', { text: 'Could not look up the address.' })); });
    });

    function openAddDialog(lat, lng, d) {
        var dlg = $('#storeDialog'), f = dlg.querySelector('form');
        f.reset();
        f.elements.address.value = (d && d.formatted_address && d.formatted_address.indexOf('Pinned location') !== 0) ? d.formatted_address : '';
        if (d && d.city_municipality) f.elements.locality.value = d.city_municipality;
        f.elements.latitude.value = lat.toFixed(6);
        f.elements.longitude.value = lng.toFixed(6);
        var st = dlg.querySelector('[data-loc-status]');
        if (st) { st.className = 'is-ok'; st.textContent = 'Location taken from the map pin.'; st.setAttribute('data-loc-status', ''); }
        dlg.showModal();
        f.elements.name.focus();
    }

    // ---------- find nearby (OpenStreetMap) ----------
    var nearbyForm = $('[data-nearby-form]');
    nearbyForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var q = nearbyForm.querySelector('input').value.trim();
        var list = $('[data-list="nearby"]');
        if (q.length < 2) return;
        Object.keys(extMarkers).forEach(function (k) { map.removeLayer(extMarkers[k]); });
        extMarkers = {}; extPlaces = {};
        list.innerHTML = '';
        list.appendChild(el('div', { class: 'sm-empty', text: 'Searching…' }));
        var c = map.getCenter();
        fetch('index.php?page=stores&action=discoverJson&live=1&q=' + encodeURIComponent(q) + '&lat=' + c.lat + '&lng=' + c.lng, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                list.innerHTML = '';
                var places = ((d && d.external) || []).filter(function (p) { return p.latitude && p.longitude; });
                if (!places.length) { list.appendChild(el('div', { class: 'sm-empty', text: (d && d.notice) || 'Nothing found for “' + q + '” around here. Try another word or move the map.' })); return; }
                var bounds = [];
                places.forEach(function (p, i) {
                    var key = p.external_place_id || ('p' + i);
                    extPlaces[key] = p;
                    var icon = 'assets/images/cat/' + (({ 'Fast Food': 'burger', 'Restaurant': 'bowl', 'Bakery': 'bread', 'Grocery Store': 'basket', 'Convenience Store': 'store', 'Public Market': 'market', 'Local Stall': 'stall', 'Pharmacy': 'pill' })[p.category] || 'bag') + '.svg';
                    p._icon = icon;
                    var m = L.marker([p.latitude, p.longitude], { icon: pinIcon(icon, 'is-ext'), title: p.name });
                    m.bindPopup(function () {
                        return el('div', { class: 'sm-pop' }, [
                            el('strong', { text: p.name }), el('div', { class: 'sm-pop-meta', text: p.address }),
                            el('div', { class: 'sm-pop-actions' }, [el('button', { type: 'button', class: 'btn sm', onclick: function () { importPlace(key); }, text: 'Import to my stores' })])
                        ]);
                    });
                    m.addTo(map);
                    extMarkers[key] = m;
                    bounds.push([p.latitude, p.longitude]);
                    list.appendChild(el('div', { class: 'sm-item', 'data-key': key, role: 'button', tabindex: '0', onclick: function () { map.flyTo([p.latitude, p.longitude], 17, { duration: 0.6 }); setTimeout(function () { m.openPopup(); }, 650); } }, [
                        el('img', { src: icon, alt: '' }),
                        el('span', { class: 'sm-item-body' }, [el('strong', { text: p.name }), el('span', { text: (p.distance_km != null ? p.distance_km + ' km · ' : '') + p.category })]),
                        el('button', { type: 'button', class: 'btn sm', onclick: function (ev) { ev.stopPropagation(); importPlace(key); }, text: 'Import' })
                    ]));
                });
                map.fitBounds(bounds, { padding: [50, 50], maxZoom: 17 });
            })
            .catch(function () { list.innerHTML = ''; list.appendChild(el('div', { class: 'sm-empty', text: 'The map directory could not be reached. Try again in a moment.' })); });
    });

    function importPlace(key) {
        var p = extPlaces[key];
        if (!p) return;
        api('index.php?page=stores&action=importPlace', {
            name: p.name, category: p.category, address: p.address, locality: p.locality,
            latitude: p.latitude, longitude: p.longitude, external_place_id: p.external_place_id || ''
        }).then(function (d) {
            if (!d.ok) throw new Error(d.error || 'Import failed');
            var s = d.store;
            if (!stores.some(function (x) { return x.id === s.id; })) stores.push(s);
            else stores = stores.map(function (x) { return x.id === s.id ? s : x; });
            if (extMarkers[key]) { map.removeLayer(extMarkers[key]); delete extMarkers[key]; }
            var row = document.querySelector('[data-list="nearby"] [data-key="' + key.replace(/"/g, '') + '"]');
            if (row) row.remove();
            addStoreMarker(s);
            renderLists();
            toast('Imported ' + s.name + '. Open it to add a photo and menu.');
        }).catch(function (e) { toast(e.message || 'Could not import that place.', true); });
    }

    // ---------- start ----------
    renderLists();
    var pts = stores.filter(function (s) { return s.lat !== null; }).map(function (s) { return [s.lat, s.lng]; });
    if (pts.length) map.fitBounds(pts, { padding: [50, 50], maxZoom: 16 });
    if (!pts.length && stores.length) selectTab('unmapped');
    if (cfg.focusId) {
        var f = stores.filter(function (s) { return s.id === cfg.focusId; })[0];
        if (f) { if (f.lat === null) { selectTab('unmapped'); } focusStore(f); }
    }
    setTimeout(function () { map.invalidateSize(); }, 250);
})();
