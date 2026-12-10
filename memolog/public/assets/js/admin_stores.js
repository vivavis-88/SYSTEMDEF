/* MEMOLOG admin Stores: dialogs, live photo preview, graceful photo fallbacks. */
(function () {
    'use strict';

    // Swap broken photos for the illustrated placeholder.
    function fallback(img) {
        var wrap = img.parentNode;
        if (!wrap || !img.dataset.icon) return;
        wrap.classList.add('is-ph');
        img.className = 'art-ph';
        img.src = img.dataset.icon;
        img.removeAttribute('data-icon');
    }
    document.querySelectorAll('img.art-photo').forEach(function (img) {
        img.addEventListener('error', function () { fallback(img); });
        if (img.complete && img.naturalWidth === 0) fallback(img);
    });

    // Open / close dialogs
    document.querySelectorAll('[data-open-dialog]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = document.getElementById(b.dataset.openDialog);
            if (d && d.showModal) d.showModal();
        });
    });
    document.querySelectorAll('dialog.adm-dialog').forEach(function (d) {
        d.querySelectorAll('[data-close-dialog]').forEach(function (b) { b.addEventListener('click', function () { d.close(); }); });
        d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); // click on backdrop
    });

    // Live preview of a chosen photo
    document.querySelectorAll('[data-photo-input]').forEach(function (input) {
        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            var box = input.closest('.adm-photo-field').querySelector('[data-photo-preview]');
            if (!f || !box) return;
            if (f.size > 6 * 1024 * 1024) { alert('That photo is over 6 MB. Please choose a smaller one.'); input.value = ''; return; }
            var url = URL.createObjectURL(f);
            box.innerHTML = '';
            var art = document.createElement('span');
            art.className = 'art adm-photo-art';
            var img = document.createElement('img');
            img.className = 'art-photo';
            img.src = url;
            img.alt = '';
            art.appendChild(img);
            box.appendChild(art);
        });
    });


    // Paste a Google Maps link or "lat, lng" -> fills the coordinate fields (and the address if it is empty)
    function parseCoords(text) {
        text = decodeURIComponent(String(text || '').trim().replace(/\+/g, ' '));
        var m = /!3d(-?\d{1,3}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/.exec(text) ||
            /[?&](?:q|ll|query|destination|center|daddr)=(-?\d{1,3}(?:\.\d+)?)[,+ ]\s*(-?\d{1,3}(?:\.\d+)?)/.exec(text) ||
            /@(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)/.exec(text) ||
            /^\(?\s*(-?\d{1,3}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*\)?$/.exec(text);
        if (!m) return null;
        var la = parseFloat(m[1]), ln = parseFloat(m[2]);
        return (Math.abs(la) <= 90 && Math.abs(ln) <= 180 && (la || ln)) ? { lat: la, lng: ln } : null;
    }
    document.querySelectorAll('[data-loc-group]').forEach(function (group) {
        var input = group.querySelector('[data-maps-input]');
        var lat = group.querySelector('[data-lat]'), lng = group.querySelector('[data-lng]');
        var status = group.querySelector('[data-loc-status]');
        var form = group.closest('form');
        function say(msg, cls) { status.className = cls || ''; status.textContent = msg; }
        function apply(c) {
            lat.value = c.lat.toFixed(6);
            lng.value = c.lng.toFixed(6);
            say('Location set (' + lat.value + ', ' + lng.value + ').', 'is-ok');
            var addr = form && form.elements.address;
            if (addr && !addr.value.trim()) {
                fetch('index.php?page=stores&action=reverseGeocodeJson&lat=' + c.lat + '&lng=' + c.lng, { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (d && d.ok && d.formatted_address && d.formatted_address.indexOf('Pinned location') !== 0 && !addr.value.trim()) {
                            addr.value = d.formatted_address;
                            if (form.elements.locality && d.city_municipality) form.elements.locality.value = d.city_municipality;
                        }
                    }).catch(function () { /* address is optional help */ });
            }
        }
        function run() {
            var text = input.value.trim();
            if (!text) return;
            var c = parseCoords(text);
            if (c) { apply(c); return; }
            if (/^https?:\/\//i.test(text)) {
                say('Reading the link…');
                fetch('index.php?page=stores&action=parseMapLink&text=' + encodeURIComponent(text), { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) { d.ok ? apply(d) : say(d.error || 'Could not read that link.', 'is-err'); })
                    .catch(function () { say('Could not read that link. Paste the coordinates instead.', 'is-err'); });
                return;
            }
            say('That does not look like a Google Maps link or coordinates. Example: 10.9536, 123.3027', 'is-err');
        }
        input.addEventListener('change', run);
        input.addEventListener('paste', function () { setTimeout(run, 30); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
    });

    // Product dialog: add / edit
    var dlg = document.getElementById('productDialog');
    if (!dlg) return;
    var form = dlg.querySelector('form');
    function f(name) { return dlg.querySelector('[data-f="' + name + '"]'); }
    function setPreview(image, icon) {
        var box = dlg.querySelector('[data-photo-preview]');
        box.innerHTML = '';
        var art = document.createElement('span');
        var img = document.createElement('img');
        img.alt = '';
        if (image) {
            art.className = 'art adm-photo-art';
            img.className = 'art-photo';
            img.src = image;
            img.addEventListener('error', function () { art.className = 'art is-ph adm-photo-art'; img.className = 'art-ph'; img.src = icon; });
        } else {
            art.className = 'art is-ph adm-photo-art';
            img.className = 'art-ph';
            img.src = icon;
        }
        art.appendChild(img);
        box.appendChild(art);
    }
    function fill(p) {
        var icon = dlg.dataset.storeIcon;
        form.reset();
        f('id').value = p ? p.id : 0;
        f('title').textContent = p ? 'Edit menu item' : 'Add menu item';
        f('name').value = p ? p.name : '';
        f('price').value = p && p.price !== null ? p.price : '';
        f('unit').value = p ? p.unit : '';
        f('category').value = p ? p.category : '';
        f('description').value = p ? p.description : '';
        f('availability').value = p ? p.availability : 'unverified';
        f('active').checked = p ? !!p.active : true;
        f('image_link').value = p && p.external ? p.image : '';
        f('removeWrap').hidden = !(p && p.image);
        setPreview(p ? p.image : '', icon);
        dlg.showModal();
        f('name').focus();
    }
    document.querySelectorAll('[data-product-new]').forEach(function (b) { b.addEventListener('click', function () { fill(null); }); });
    document.querySelectorAll('[data-product-edit]').forEach(function (b) {
        b.addEventListener('click', function () { try { fill(JSON.parse(b.getAttribute('data-product-edit'))); } catch (e) { /* ignore */ } });
    });
})();
