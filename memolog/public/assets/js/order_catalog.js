/* MEMOLOG: photo-first catalog for the customer order screen.
   Reads stores/products from index.php?page=portal&action=catalog and adds items to the
   existing order basket (window.MemologOrder, defined in order_wizard.js). */
(function () {
    'use strict';

    var root = document.getElementById('shopStep');
    var O = window.MemologOrder;
    if (!root || !O) return;

    var catalogUrl = root.dataset.catalogUrl;
    var city = root.dataset.areaCity || 'your area';
    var $ = function (id) { return document.getElementById(id); };
    var els = {
        search: $('shopSearch'), pills: $('shopPills'), tiles: $('shopTiles'),
        storesBlock: $('shopStoresBlock'), storesTitle: $('shopStoresTitle'), storesCount: $('shopStoresCount'),
        storeGrid: $('shopStoreGrid'), menu: $('shopMenu'), menuThumb: $('shopMenuThumbWrap'), menuName: $('shopMenuName'),
        menuMeta: $('shopMenuMeta'), menuGrid: $('shopMenuGrid'), menuClose: $('shopMenuClose'),
        customName: $('shopCustomName'), customAdd: $('shopCustomAdd'),
        errands: $('shopErrands'), errandGrid: $('shopErrandGrid'),
        results: $('shopSearchResults'), resultsTitle: $('shopSearchTitle'), resultsGrid: $('shopSearchGrid'),
        basketCount: $('basketCount'), basketEmpty: $('basketEmpty'), basketBar: $('basketBar'),
        barCount: $('barCount'), barTotal: $('barTotal'), basketCard: $('basketCard'),
        itemsWrap: $('custParsedItemsWrap'), itemsBody: $('custItemsBody')
    };

    var GROUPS = [
        { key: 'all', label: 'All' },
        { key: 'food', label: 'Food', cats: ['Fast Food', 'Restaurant', 'Bakery', 'Local Stall'] },
        { key: 'grocery', label: 'Grocery', cats: ['Grocery Store', 'Convenience Store', 'Public Market'] },
        { key: 'pharmacy', label: 'Pharmacy', cats: ['Pharmacy'] },
        { key: 'more', label: 'More', cats: ['General Merchandise', 'Other'] },
        { key: 'errands', label: 'Errands' }
    ];
    var ICON = 'assets/images/cat/';
    var ERRANDS = [
        { name: 'Errand: Pabili', title: 'Pabili', text: 'Buy anything from any store or market', icon: 'basket' },
        { name: 'Errand: Pick up & deliver', title: 'Pick up & deliver', text: 'Collect a parcel or document and bring it to you', icon: 'bag' },
        { name: 'Errand: Pay a bill / queue', title: 'Pay a bill or queue', text: 'A rider lines up or pays at the counter for you', icon: 'errand' },
        { name: 'Errand: Drop off a package', title: 'Drop off a package', text: 'Send something to a friend or shop nearby', icon: 'market' }
    ];

    // Shown only when the admin has not added any stores for this city yet.
    var STARTER = [
        { id: 'starter-jb', name: 'Jollibee', category: 'Fast Food', tagline: 'Chickenjoy · Burgers · Spaghetti', address: '', image: '', icon: ICON + 'burger.svg', product_count: 8, builtin: true,
          menu: [['1-pc Chickenjoy w/ Rice & Drink', 115], ['2-pc Chickenjoy w/ Rice', 185], ['1-pc Burger Steak w/ Rice', 75], ['Jolly Spaghetti w/ Drink', 85], ['Yumburger Solo', 45], ['Jolly Crispy Fries (Large)', 75], ['Peach Mango Pie', 49], ['Large Coke / Coke Float', 59]] },
        { id: 'starter-mc', name: "McDonald's", category: 'Fast Food', tagline: 'Chicken McDo · Fries · McFlurry', address: '', image: '', icon: ICON + 'burger.svg', product_count: 8, builtin: true,
          menu: [['1-pc Chicken McDo w/ Rice & Drink', 128], ['2-pc Chicken McDo w/ Medium Drink', 199], ['1-pc Spicy Chicken McDo w/ Rice', 149], ['6-pc Chicken McNuggets w/ Rice & Drink', 135], ['Big Mac Solo', 189], ['McCrispy Chicken Sandwich', 69], ['Medium Fries & Regular Drink', 99], ['Oreo McFlurry', 65]] },
        { id: 'starter-ck', name: 'Chowking', category: 'Fast Food', tagline: 'Chao Fan · Lauriat · Halo-Halo', address: '', image: '', icon: ICON + 'bowl.svg', product_count: 8, builtin: true,
          menu: [['Pork Chao Fan w/ Steamed Siomai', 115], ['Beef Chao Fan', 119], ['Chinese-Style Fried Chicken Lauriat', 215], ['Sweet & Sour Pork Lauriat', 219], ['Wanton Mami (Regular)', 105], ['4-pc Pork Siomai', 65], ['SuperSangkap Halo-Halo (Small)', 79], ['Buchi (3 pcs)', 65]] }
    ];

    var state = { stores: [], categories: [], group: 'all', cat: '', query: '', open: null, usingStarter: false };
    var productCache = {};
    var searchSeq = 0, searchTimer = null;

    // ---------- tiny DOM helper ----------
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
        [].concat(kids || []).forEach(function (c) {
            if (c === null || c === undefined || c === false) return;
            n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
        });
        return n;
    }
    function clear(n) { while (n.firstChild) n.removeChild(n.firstChild); }
    function money(v) { return '₱' + (v % 1 ? v.toFixed(2) : v.toFixed(0)); }
    function iconName(url) { var m = /([a-z]+)\.svg$/.exec(url || ''); return m ? m[1] : 'bag'; }

    // Photo with a graceful illustrated fallback (no photo yet, or the link is broken).
    function media(imageUrl, iconUrl, cls, alt) {
        var wrap = el('div', { class: 'art ' + (cls || '') + ' tint-' + iconName(iconUrl) });
        function placeholder() {
            clear(wrap);
            wrap.classList.add('is-ph');
            wrap.appendChild(el('img', { src: iconUrl, alt: '', class: 'art-ph', loading: 'lazy' }));
        }
        if (imageUrl) {
            var img = el('img', { src: imageUrl, alt: alt || '', loading: 'lazy', class: 'art-photo' });
            img.addEventListener('error', placeholder);
            wrap.appendChild(img);
        } else {
            placeholder();
        }
        return wrap;
    }

    // ---------- loading ----------
    function load() {
        fetch(catalogUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) throw new Error('bad response');
                state.stores = d.stores || [];
                state.categories = d.categories || [];
                if (!state.stores.length) useStarter();
                paint();
            })
            .catch(function () {
                useStarter();
                paint();
                els.storesCount.textContent = 'Offline list';
            });
    }
    function useStarter() {
        state.usingStarter = true;
        state.stores = STARTER.slice();
        state.categories = [{ key: 'Fast Food', label: 'Fast Food', icon: ICON + 'burger.svg', count: STARTER.length }];
    }

    function groupOf(cat) {
        for (var i = 0; i < GROUPS.length; i++) if (GROUPS[i].cats && GROUPS[i].cats.indexOf(cat) >= 0) return GROUPS[i];
        return GROUPS[4];
    }
    function visibleStores() {
        var q = state.query.toLowerCase();
        var g = GROUPS.filter(function (x) { return x.key === state.group; })[0];
        return state.stores.filter(function (s) {
            if (g && g.cats && g.cats.indexOf(s.category) < 0) return false;
            if (state.cat && s.category !== state.cat) return false;
            if (q && (s.name + ' ' + s.tagline + ' ' + s.category + ' ' + s.address).toLowerCase().indexOf(q) < 0) return false;
            return true;
        });
    }

    // ---------- painting ----------
    function paint() {
        paintPills();
        paintTiles();
        paintStores();
    }

    function paintPills() {
        clear(els.pills);
        GROUPS.forEach(function (g) {
            var n = g.cats ? state.stores.filter(function (s) { return g.cats.indexOf(s.category) >= 0; }).length : -1;
            if (g.cats && n === 0) return;
            els.pills.appendChild(el('button', {
                type: 'button', role: 'tab', class: 'shop-pill' + (state.group === g.key ? ' is-on' : ''),
                'aria-selected': state.group === g.key ? 'true' : 'false',
                onclick: function () { state.group = g.key; state.cat = ''; closeMenu(); paint(); }
            }, [el('img', { src: ICON + (g.key === 'errands' ? 'errand' : g.key === 'food' ? 'burger' : g.key === 'grocery' ? 'basket' : g.key === 'pharmacy' ? 'pill' : g.key === 'more' ? 'bag' : 'store') + '.svg', alt: '' }), g.label]));
        });
    }

    function paintTiles() {
        clear(els.tiles);
        var show = state.group !== 'errands';
        els.tiles.hidden = !show;
        if (!show) return;
        var g = GROUPS.filter(function (x) { return x.key === state.group; })[0];
        var cats = state.categories.filter(function (c) { return !g.cats || g.cats.indexOf(c.key) >= 0; });
        if (cats.length < 2) { els.tiles.hidden = true; return; }
        cats.forEach(function (c) {
            els.tiles.appendChild(el('button', {
                type: 'button', class: 'shop-tile' + (state.cat === c.key ? ' is-on' : ''),
                'aria-pressed': state.cat === c.key ? 'true' : 'false',
                onclick: function () { state.cat = state.cat === c.key ? '' : c.key; closeMenu(); paint(); }
            }, [
                el('span', { class: 'shop-tile-art tint-' + iconName(c.icon) }, [el('img', { src: c.icon, alt: '' })]),
                el('span', { class: 'shop-tile-lbl', text: c.label })
            ]));
        });
    }

    function paintStores() {
        var isErrands = state.group === 'errands';
        els.storesBlock.hidden = isErrands;
        els.errands.hidden = !isErrands;
        if (isErrands) { paintErrands(); return; }

        var list = visibleStores();
        els.storesTitle.textContent = state.usingStarter ? 'Popular stores' : (state.cat ? (categoryLabel(state.cat) + ' in ' + city) : 'Stores in ' + city);
        els.storesCount.textContent = list.length + (list.length === 1 ? ' store' : ' stores');
        clear(els.storeGrid);
        if (!list.length) {
            els.storeGrid.appendChild(el('div', { class: 'shop-empty' }, [
                el('img', { src: ICON + 'store.svg', alt: '' }),
                el('p', { text: state.query ? 'No store matches “' + state.query + '”.' : 'No stores here yet.' }),
                el('p', { class: 'muted small', text: 'You can still write what you need in the box below and a rider will find it.' })
            ]));
            return;
        }
        list.forEach(function (s) {
            var open = state.open && state.open.id === s.id;
            els.storeGrid.appendChild(el('button', {
                type: 'button', class: 'shop-store-card' + (open ? ' is-open' : ''),
                'aria-expanded': open ? 'true' : 'false',
                onclick: function () { openStore(s); }
            }, [
                media(s.image, s.icon, 'ssc-cover', s.name),
                el('span', { class: 'ssc-body' }, [
                    el('strong', { text: s.name }),
                    el('span', { class: 'ssc-meta', text: categoryLabel(s.category) + (s.product_count ? ' · ' + s.product_count + ' items' : '') }),
                    s.tagline ? el('span', { class: 'ssc-tag', text: s.tagline }) : null
                ])
            ]));
        });
    }

    function categoryLabel(cat) {
        var c = state.categories.filter(function (x) { return x.key === cat; })[0];
        return c ? c.label : cat;
    }

    function paintErrands() {
        clear(els.errandGrid);
        ERRANDS.forEach(function (e) {
            els.errandGrid.appendChild(el('button', {
                type: 'button', class: 'shop-errand-card',
                onclick: function () { addErrand(e); }
            }, [
                el('span', { class: 'shop-tile-art tint-' + e.icon }, [el('img', { src: ICON + e.icon + '.svg', alt: '' })]),
                el('span', { class: 'sec-body' }, [el('strong', { text: e.title }), el('span', { class: 'muted small', text: e.text })]),
                el('span', { class: 'sec-add', 'aria-hidden': 'true', text: '+' })
            ]));
        });
    }

    function addErrand(e) {
        var tr = O.addRow({ item_name: e.name, quantity: 1, suggested_category: 'Errand', item_source: 'custom_errand', no_default_store: true });
        O.syncNote();
        els.basketCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var specs = tr && tr.querySelector('[name="item_specs[]"]');
        if (specs) { specs.placeholder = 'Describe the errand: what, where, who to meet…'; setTimeout(function () { specs.focus(); }, 350); }
    }

    // ---------- store menu ----------
    function openStore(s) {
        if (state.open && state.open.id === s.id) { closeMenu(); return; }
        state.open = s;
        paintStores();
        els.menu.hidden = false;
        els.menuName.textContent = s.name;
        els.menuMeta.textContent = [categoryLabel(s.category), s.address].filter(Boolean).join(' · ');
        clear(els.menuThumb);
        els.menuThumb.appendChild(media(s.image, s.icon, 'shop-menu-thumb', s.name));
        clear(els.menuGrid);
        els.menuGrid.appendChild(el('p', { class: 'muted small', text: 'Loading menu…' }));
        els.menu.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        loadProducts(s).then(function (products) {
            if (!state.open || state.open.id !== s.id) return;
            paintMenu(s, products);
        });
    }
    function closeMenu() {
        state.open = null;
        els.menu.hidden = true;
        if (els.storeGrid) els.storeGrid.querySelectorAll('.shop-store-card.is-open').forEach(function (c) { c.classList.remove('is-open'); c.setAttribute('aria-expanded', 'false'); });
    }
    function loadProducts(s) {
        if (productCache[s.id]) return Promise.resolve(productCache[s.id]);
        if (s.builtin) {
            productCache[s.id] = s.menu.map(function (m) { return { name: m[0], price: m[1], category: '', description: '', unit: '', image: '', availability: 'unverified' }; });
            return Promise.resolve(productCache[s.id]);
        }
        return fetch(catalogUrl + '&store_id=' + encodeURIComponent(s.id), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { productCache[s.id] = (d && d.ok) ? d.products : []; return productCache[s.id]; })
            .catch(function () { return []; });
    }
    function paintMenu(s, products) {
        clear(els.menuGrid);
        if (!products.length) {
            els.menuGrid.appendChild(el('div', { class: 'shop-empty' }, [
                el('img', { src: s.icon, alt: '' }),
                el('p', { text: 'No menu listed for ' + s.name + ' yet.' }),
                el('p', { class: 'muted small', text: 'Type what you want below and a rider will buy it there.' })
            ]));
            return;
        }
        var lastCat = null, cats = {};
        products.forEach(function (p) { cats[p.category || ''] = 1; });
        var multi = Object.keys(cats).length > 1;
        products.forEach(function (p) {
            if (multi && p.category !== lastCat) {
                els.menuGrid.appendChild(el('h4', { class: 'shop-cat-h', text: p.category || 'Other' }));
                lastCat = p.category;
            }
            els.menuGrid.appendChild(productCard(p, s.name, s.icon));
        });
        refreshCards();
    }

    // ---------- product card with +/- control ----------
    function productCard(p, storeName, iconUrl) {
        var item = {
            item_name: p.name, preferred_store: storeName, estimated_unit_price: p.price || null,
            suggested_category: p.category || '', image: p.image || '', unit: p.unit || '', item_source: 'merchant_catalog'
        };
        var ctl = el('div', { class: 'pcard-ctl' });
        var card = el('div', { class: 'pcard' + (p.availability === 'reported_unavailable' ? ' is-unavail' : '') }, [
            el('div', { class: 'pcard-media' }, [media(p.image, iconUrl, 'pcard-art', p.name), ctl]),
            el('div', { class: 'pcard-body' }, [
                p.price !== null && p.price !== undefined ? el('span', { class: 'pcard-price mono', text: money(p.price) }) : el('span', { class: 'pcard-price muted', text: 'Price TBC' }),
                el('strong', { class: 'pcard-name', text: p.name }),
                p.description ? el('span', { class: 'pcard-desc', text: p.description }) : null,
                p.unit ? el('span', { class: 'pcard-unit muted small', text: 'per ' + p.unit }) : null,
                p.availability === 'reported_unavailable' ? el('span', { class: 'pcard-flag', text: 'Reported unavailable' }) : null
            ])
        ]);
        card._item = item;
        card._ctl = ctl;
        paintCtl(card);
        return card;
    }
    function paintCtl(card) {
        var item = card._item, ctl = card._ctl;
        var q = O.qtyOf(item.item_name, item.preferred_store);
        clear(ctl);
        if (q <= 0) {
            ctl.appendChild(el('button', {
                type: 'button', class: 'pc-add', 'aria-label': 'Add ' + item.item_name,
                onclick: function (e) { e.stopPropagation(); O.setQty(item, 1); }
            }, ['+']));
            return;
        }
        ctl.appendChild(el('div', { class: 'pc-step' }, [
            el('button', { type: 'button', 'aria-label': 'Remove one', onclick: function (e) { e.stopPropagation(); O.setQty(item, q - 1); } }, [q <= 1 ? '×' : '−']),
            el('b', { text: String(q % 1 ? q : Math.round(q)) }),
            el('button', { type: 'button', 'aria-label': 'Add one more', onclick: function (e) { e.stopPropagation(); O.setQty(item, q + 1); } }, ['+'])
        ]));
    }
    function refreshCards() {
        root.querySelectorAll('.pcard').forEach(function (c) { if (c._item) paintCtl(c); });
    }

    // ---------- custom "not listed" item ----------
    function addCustom() {
        var name = (els.customName.value || '').trim();
        if (!name || !state.open) return;
        O.setQty({ item_name: name, preferred_store: state.open.name, suggested_category: state.open.category, item_source: 'manual_entry' }, 1);
        els.customName.value = '';
    }
    els.customAdd.addEventListener('click', addCustom);
    els.customName.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addCustom(); } });
    els.menuClose.addEventListener('click', closeMenu);

    // ---------- search ----------
    els.search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    els.search.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(runSearch, 240);
    });
    function runSearch() {
        state.query = els.search.value.trim();
        closeMenu();
        paintStores();
        if (state.query.length < 2 || state.usingStarter) { els.results.hidden = true; return; }
        var seq = ++searchSeq;
        fetch(catalogUrl + '&q=' + encodeURIComponent(state.query), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (seq !== searchSeq) return;
                clear(els.resultsGrid);
                var list = (d && d.ok && d.products) || [];
                els.results.hidden = !list.length;
                if (!list.length) return;
                els.resultsTitle.textContent = 'Items matching “' + state.query + '”';
                list.forEach(function (p) {
                    var card = productCard(p, p.store_name, ICON + iconFor(p.store_category) + '.svg');
                    card.querySelector('.pcard-body').appendChild(el('span', { class: 'pcard-store small', text: 'at ' + p.store_name }));
                    els.resultsGrid.appendChild(card);
                });
            })
            .catch(function () { els.results.hidden = true; });
    }
    function iconFor(cat) {
        var m = { 'Fast Food': 'burger', 'Restaurant': 'bowl', 'Bakery': 'bread', 'Grocery Store': 'basket', 'Convenience Store': 'store', 'Public Market': 'market', 'Local Stall': 'stall', 'Pharmacy': 'pill' };
        return m[cat] || 'bag';
    }

    // ---------- basket summary (count, bar, empty state) ----------
    function basketSummary() {
        var rows = [].slice.call(O.itemRows()).filter(function (tr) {
            return (tr.querySelector('[name="item_name[]"]').value || '').trim() !== '';
        });
        var count = 0, total = 0, unpriced = 0;
        rows.forEach(function (tr) {
            var q = parseFloat(tr.querySelector('[name="item_qty[]"]').value) || 1;
            var p = parseFloat(tr.querySelector('[name="item_est_price[]"]').value);
            count += q;
            if (p > 0) total += q * p; else unpriced++;
        });
        var anyRows = els.itemsBody.querySelectorAll('tr').length > 0;
        els.itemsWrap.style.display = anyRows ? 'block' : 'none';
        els.basketEmpty.style.display = anyRows ? 'none' : '';
        var label = (count % 1 ? count.toFixed(1) : String(count));
        els.basketCount.textContent = label;
        els.basketCount.classList.toggle('has-items', rows.length > 0);
        els.basketBar.hidden = rows.length === 0;
        els.barCount.textContent = label + (count === 1 ? ' item' : ' items');
        els.barTotal.textContent = total > 0
            ? '≈ ' + money(total) + (unpriced ? ' + ' + unpriced + ' to be confirmed' : '') + ' before delivery'
            : 'Prices to be confirmed';
        refreshCards();
    }
    O.onChange(basketSummary);

    els.barContinue = $('barContinue');
    els.barContinue.addEventListener('click', function (e) {
        var t = $('deliveryStep');
        if (t) { e.preventDefault(); t.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });

    basketSummary();
    load();
})();
