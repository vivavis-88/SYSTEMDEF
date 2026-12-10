<?php /* MEMOLOG intro splash: blank -> arrows sweep right-to-left revealing the logo -> arrows vanish -> wordmark. Plays once per browser session. */ ?>
<div id="memoIntro" class="mi" aria-hidden="true">
    <div class="mi-glow" id="miGlow"></div>
    <div class="mi-stripe"></div>
    <svg class="mi-logo" viewBox="0 0 400 350">
        <defs>
            <linearGradient id="miTg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff9a3c"/><stop offset="1" stop-color="#ee6406"/></linearGradient>
            <linearGradient id="miAg" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="460" y2="0"><stop offset="0" stop-color="#fff"/><stop offset=".25" stop-color="#e5e5e5" stop-opacity=".9"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
            <linearGradient id="miSg" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".55"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
            <clipPath id="miC"><path id="miK1"/><path id="miK2"/></clipPath>
            <clipPath id="miTc"><rect x="65" y="40" width="270" height="270" rx="52"/></clipPath>
            <filter id="miGf" x="-40%" y="-40%" width="180%" height="180%"><feDropShadow dx="0" dy="14" stdDeviation="20" flood-color="#F57C00" flood-opacity=".5"/></filter>
            <filter id="miSh" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="2" dy="6" stdDeviation="5" flood-opacity=".5"/></filter>
        </defs>
        <circle id="miRing" cx="200" cy="175" r="135" fill="none" stroke="#F57C00" stroke-width="3" opacity="0"/>
        <g clip-path="url(#miC)"><g id="miLogo">
            <g filter="url(#miGf)">
                <rect x="65" y="40" width="270" height="270" rx="52" fill="url(#miTg)"/>
                <rect x="66" y="41" width="268" height="268" rx="51" fill="none" stroke="#fff" stroke-opacity=".22" stroke-width="2"/>
            </g>
            <g transform="translate(88.5 135)"><path d="M26 0H81L121 33L128 28V0H223V80H165V46L116 80H73V46L23 80H0Z" fill="#0D0D0F" stroke="#0D0D0F" stroke-width="4" stroke-linejoin="round"/></g>
            <g clip-path="url(#miTc)"><polygon id="miSheen" points="0,20 70,20 30,330 -40,330" fill="url(#miSg)" transform="translate(-200 0)"/></g>
        </g></g>
        <g id="miPl"></g>
        <g id="miArr" opacity="0" filter="url(#miSh)" fill="url(#miAg)">
            <path id="miA1" d="M0 108L90 5V40H460V175H90V210Z"/>
            <path id="miA2" d="M0 242L90 140V175H460V310H90V345Z"/>
        </g>
    </svg>
    <div class="mi-word" id="miW"><span style="--i:0">M</span><span style="--i:1">E</span><span style="--i:2">M</span><span style="--i:3">O</span><span class="o" style="--i:4">L</span><span class="o" style="--i:5">O</span><span class="o" style="--i:6">G</span></div>
    <div class="mi-tag" id="miT">DELIVER &middot; TRACK &middot; ACHIEVE</div>
    <button type="button" class="mi-skip" id="miSkip">Skip</button>
</div>
<script>
(function () {
    var el = document.getElementById('memoIntro');
    if (!el) return;
    var root = document.documentElement;
    if (!root.classList.contains('intro-on')) { el.remove(); return; }
    try { sessionStorage.setItem('memolog_intro', '1'); } catch (e) {}
    var $ = function (id) { return document.getElementById(id); };
    var cl = function (x) { return Math.min(1, Math.max(0, x)); };
    var io = function (p) { return p < .5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2; };
    $('miK1').setAttribute('d', 'M0 108L90 5V40H3000V175H90V210Z');
    $('miK2').setAttribute('d', 'M0 242L90 140V175H3000V310H90V345Z');
    var NS = 'http://www.w3.org/2000/svg', P = [], n = 0;
    for (var i = 0; i < 80; i++) {
        var c = document.createElementNS(NS, 'circle');
        c.setAttribute('r', 1 + Math.random() * 2.2);
        c.setAttribute('fill', i % 3 ? '#ffb066' : '#fff');
        c.setAttribute('opacity', 0);
        $('miPl').appendChild(c);
        P.push({ c: c, l: 0 });
    }
    function emit(x, y, k) {
        for (var j = 0; j < k; j++) {
            var p = P[n++ % P.length];
            p.x = x; p.y = y + (Math.random() - .5) * 120;
            p.vx = 40 + Math.random() * 200; p.vy = (Math.random() - .5) * 120; p.l = 1;
        }
    }
    var raf, t0, last, shown = false, closed = false;
    var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion:reduce)').matches;
    function close() {
        if (closed) return; closed = true;
        cancelAnimationFrame(raf);
        el.classList.add('out');
        setTimeout(function () { root.classList.remove('intro-on'); el.remove(); }, 650);
    }
    function frame(now) {
        var t = now - t0, dt = Math.min(.05, (now - last) / 1000); last = now;
        // blank for 500ms, then the arrows cross right to left; whatever they pass is revealed
        var p1 = io(cl((t - 500) / 1400)), p2 = io(cl((t - 620) / 1400));
        var x1 = 640 - 1100 * p1, x2 = 640 - 1100 * p2;
        $('miK1').setAttribute('transform', 'translate(' + x1 + ' 0)'); $('miA1').setAttribute('transform', 'translate(' + x1 + ' 0)');
        $('miK2').setAttribute('transform', 'translate(' + x2 + ' 0)'); $('miA2').setAttribute('transform', 'translate(' + x2 + ' 0)');
        // arrows fade in at the start of the pass and disappear by the end
        $('miArr').setAttribute('opacity', (p1 <= 0 ? 0 : Math.min(cl(p1 / .12), cl((1 - p2) / .28))).toFixed(3));
        if (p1 > 0 && p1 < 1 && x1 < 335 && x1 > 40) emit(x1 + 30, 108, 3);
        if (p2 > 0 && p2 < 1 && x2 < 335 && x2 > 40) emit(x2 + 30, 242, 3);
        P.forEach(function (p) {
            if (p.l > 0) { p.l -= dt * 1.6; p.x += p.vx * dt; p.y += p.vy * dt; p.c.setAttribute('cx', p.x); p.c.setAttribute('cy', p.y); p.c.setAttribute('opacity', Math.max(0, p.l)); }
            else p.c.setAttribute('opacity', 0);
        });
        var pulse = 1 + .04 * Math.sin(cl((t - 2000) / 500) * Math.PI);
        $('miLogo').setAttribute('transform', 'translate(200 175) scale(' + pulse + ') translate(-200 -175)');
        var rp = cl((t - 2000) / 900);
        $('miRing').setAttribute('r', 135 + 190 * io(rp));
        $('miRing').setAttribute('opacity', rp > 0 && rp < 1 ? (1 - rp) * .9 : 0);
        $('miSheen').setAttribute('transform', 'translate(' + (-120 + 520 * io(cl((t - 2000) / 700))) + ' 0)');
        $('miGlow').style.opacity = Math.min(1, .65 * io(cl((t - 800) / 1300)) + .35 * cl((t - 2000) / 600)).toFixed(3);
        if (t > 2250 && !shown) { shown = true; $('miW').classList.add('show'); $('miT').classList.add('show'); }
        if (t > 3700) { close(); return; }
        raf = requestAnimationFrame(frame);
    }
    el.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Enter') close(); });
    if (reduce) { shown = true; $('miW').classList.add('show'); $('miT').classList.add('show'); setTimeout(close, 900); return; }
    t0 = last = performance.now();
    raf = requestAnimationFrame(frame);
})();
</script>
