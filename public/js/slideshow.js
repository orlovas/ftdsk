/*
 * ftdsk: skaidrių peržiūra svečio galerijoje (D-078).
 *
 * Naudoja tą patį peržiūros dydį kaip nuotraukos puslapis (view URL gaunamas iš jo ir talpinamas atmintyje),
 * todėl prieš paspaudimą puslapyje nėra papildomų adresų, o kitas kadras įkeliamas iš anksto.
 */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var overlay = $('slideshow'), configEl = $('slideshow-config'), triggers = document.querySelectorAll('[data-slideshow-open]');
    if (!overlay || !configEl || !triggers.length || !window.fetch || !window.DOMParser) return;

    var allSlides = [];
    document.querySelectorAll('ul.grid').forEach(function (grid) {
        var section = grid.dataset.section || '';
        grid.querySelectorAll('li.grid__item').forEach(function (item) {
            var link = item.querySelector('a.grid__link'), img = item.querySelector('img.grid__image');
            if (link) allSlides.push({ id: item.id, url: link.href, alt: img ? img.alt : '', section: section, globalIndex: allSlides.length });
        });
    });
    if (!allSlides.length) return;
    triggers.forEach(function (btn) { btn.hidden = false; });

    var config = JSON.parse(configEl.textContent);
    var stage = $('slideshow-stage'), imgA = $('slideshow-img-a'), imgB = $('slideshow-img-b');
    var posEl = $('slideshow-position'), sectionEl = $('slideshow-section'), errorEl = $('slideshow-error');
    var closeBtn = $('slideshow-close'), prevBtn = $('slideshow-prev'), toggleBtn = $('slideshow-toggle'), nextBtn = $('slideshow-next');
    var intervalBtns = overlay.querySelectorAll('[data-slideshow-interval]'), scopeBtns = overlay.querySelectorAll('[data-slideshow-scope]');
    var scopeSectionBtn = overlay.querySelector('[data-slideshow-scope="section"]');

    var viewUrls = {}, pending = {};
    var cover = document.querySelector('header.cover[data-cover-id]'), coverImg = cover ? cover.querySelector('img.cover__image') : null;
    if (cover && coverImg && coverImg.getAttribute('src')) viewUrls[cover.dataset.coverId] = coverImg.getAttribute('src');

    var open = false, playing = true, loading = false, intervalMs = 5000, scope = 'all', slides = allSlides, index = 0;
    var activeSlot = 0, turn = 0, advanceTimer = null, idleTimer = null, opener = null, preloader = null, touchStart = null;
    var wakeLock = null, wakePending = false, inertNodes = [];
    var historyPrefix = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2), historySeq = 0, historyToken = null, historyPushed = false, pendingBack = 0;
    var fsSession = 0, fsActiveSession = 0, fsExitPromise = null;

    function samePath(a, b) { try { return new URL(a, location.href).pathname === new URL(b, location.href).pathname; } catch (e) { return false; } }
    function resolveViewUrl(slide) {
        if (viewUrls[slide.id]) return Promise.resolve(viewUrls[slide.id]);
        if (pending[slide.id]) return pending[slide.id];
        pending[slide.id] = fetch(slide.url, { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok || !samePath(r.url, slide.url)) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html'), viewerImg = doc.querySelector('img.viewer__image');
                if (!viewerImg || !viewerImg.getAttribute('src')) throw new Error('No image');
                viewUrls[slide.id] = viewerImg.getAttribute('src');
                var prefetch = doc.querySelector('link[rel="prefetch"][href]'), nextLink = doc.querySelector('a.viewer__next[href]'), nextGlobal = allSlides[slide.globalIndex + 1];
                if (prefetch && nextLink && nextGlobal && samePath(nextLink.href, nextGlobal.url)) viewUrls[nextGlobal.id] = prefetch.getAttribute('href');
                return viewUrls[slide.id];
            })
            .finally(function () { delete pending[slide.id]; });
        return pending[slide.id];
    }
    function loadImage(img, url, alt) {
        return new Promise(function (resolve, reject) {
            var done = function () { img.onload = null; img.onerror = null; };
            img.alt = alt;
            img.onload = function () { done(); img.decode ? img.decode().then(resolve, resolve) : resolve(); };
            img.onerror = function () { done(); reject(new Error('Image failed')); };
            img.src = url;
            if (img.complete && img.naturalWidth > 0) img.onload();
        });
    }
    function wantsWakeLock() {
        return open && playing && slides.length > 1 && !document.hidden;
    }
    function syncWakeLock() {
        if (!wantsWakeLock()) { if (wakeLock) { var l = wakeLock; wakeLock = null; l.release().catch(function () {}); } return; }
        if (wakeLock || wakePending || !navigator.wakeLock || !navigator.wakeLock.request) return;
        wakePending = true;
        navigator.wakeLock.request('screen').then(function (l) {
            wakePending = false;
            if (!wantsWakeLock()) { l.release().catch(function () {}); return; }
            wakeLock = l; l.addEventListener('release', function () { if (wakeLock === l) wakeLock = null; });
        }, function () { wakePending = false; });
    }
    function clearHistoryFlag() {
        var s = history.state;
        if (!s || typeof s !== 'object' || !s.ftdskSlideshow) return;
        var next = {}, keep = false;
        Object.keys(s).forEach(function (k) { if (k !== 'ftdskSlideshow') { next[k] = s[k]; keep = true; } });
        try { history.replaceState(keep ? next : null, ''); } catch (e) { return; }
    }
    function pushHistory() {
        clearHistoryFlag();
        var next = {}, s = history.state;
        if (s && typeof s === 'object') Object.keys(s).forEach(function (k) { next[k] = s[k]; });
        next.ftdskSlideshow = historyToken;
        try { history.pushState(next, ''); historyPushed = true; } catch (e) { historyPushed = false; }
    }
    function enterFullscreen(session) {
        if (!open || session !== fsSession || !overlay.requestFullscreen) return;
        overlay.requestFullscreen().then(function () {
            if (open && session === fsSession && document.fullscreenElement === overlay) fsActiveSession = session;
        }, function () {});
    }
    function setBackgroundInert(flag) {
        if (flag) Array.prototype.forEach.call(overlay.parentNode.children, function (el) {
            if (el !== overlay && el.tagName !== 'SCRIPT' && !el.inert) { el.inert = true; inertNodes.push(el); }
        });
        else { inertNodes.forEach(function (el) { el.inert = false; }); inertNodes = []; }
    }
    function updateUi() {
        var current = slides[index];
        posEl.textContent = config.position.replace(':number', String(index + 1)).replace(':count', String(slides.length));
        sectionEl.textContent = current.section;
        sectionEl.hidden = !current.section;
        if (scopeSectionBtn) scopeSectionBtn.hidden = !current.section;
        // Tekstas sako, ką mygtukas padarys: su aria-pressed skaitytuvas skaitytų „Tęsti, nuspausta“.
        toggleBtn.textContent = playing ? config.pause : config.play;
        intervalBtns.forEach(function (b) { b.setAttribute('aria-pressed', Number(b.dataset.slideshowInterval) * 1000 === intervalMs ? 'true' : 'false'); });
        scopeBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.slideshowScope === scope ? 'true' : 'false'); });
    }
    function scheduleAdvance() {
        clearTimeout(advanceTimer);
        if (open && playing && !loading && slides.length > 1 && !document.hidden) advanceTimer = setTimeout(function () { showSlide(index + 1); }, intervalMs);
    }
    function resetIdle() {
        clearTimeout(idleTimer);
        overlay.classList.remove('slideshow--idle');
        if (open && playing && !overlay.querySelector('.slideshow__bar :focus-visible')) idleTimer = setTimeout(function () { overlay.classList.add('slideshow--idle'); }, 3500);
    }
    function preloadNext() {
        if (slides.length > 1) resolveViewUrl(slides[(index + 1) % slides.length]).then(function (url) { if (open) { preloader = new Image(); preloader.src = url; } }, function () {});
    }
    function clearImages() { imgA.classList.remove('slideshow__image--active'); imgB.classList.remove('slideshow__image--active'); }
    function showSlide(targetIndex) {
        index = ((targetIndex % slides.length) + slides.length) % slides.length;
        var slide = slides[index], token = ++turn;
        loading = true;
        clearTimeout(advanceTimer);
        errorEl.hidden = true;
        updateUi();
        resolveViewUrl(slide).then(function (url) {
            if (!open || token !== turn) return null;
            var nextImg = activeSlot === 0 ? imgB : imgA, prevImg = activeSlot === 0 ? imgA : imgB;
            return loadImage(nextImg, url, slide.alt).then(function () {
                if (!open || token !== turn) return;
                loading = false;
                nextImg.classList.add('slideshow__image--active');
                prevImg.classList.remove('slideshow__image--active');
                activeSlot = activeSlot === 0 ? 1 : 0;
                scheduleAdvance();
                preloadNext();
            });
        }).catch(function () {
            if (!open || token !== turn) return;
            loading = false;
            clearImages();
            errorEl.textContent = config.error;
            errorEl.hidden = false;
            setPlaying(false);
        });
    }
    function setPlaying(value) {
        playing = value;
        updateUi();
        playing ? scheduleAdvance() : clearTimeout(advanceTimer);
        resetIdle();
        syncWakeLock();
    }
    function applyScope(nextScope, sectionName, reset) {
        var current = slides[index] || allSlides[0], targetSection = sectionName !== undefined ? sectionName : current.section;
        if (nextScope === 'section' && targetSection) {
            var filtered = allSlides.filter(function (s) { return s.section === targetSection; });
            if (filtered.length) {
                scope = 'section'; slides = filtered;
                var pos = reset ? 0 : filtered.indexOf(current);
                return pos >= 0 ? pos : 0;
            }
        }
        scope = 'all'; slides = allSlides;
        var allPos = reset ? 0 : allSlides.indexOf(current);
        return allPos >= 0 ? allPos : 0;
    }
    function close(fromPopstate) {
        if (!open) return;
        var returnTo = opener;
        open = false; loading = false; fsActiveSession = 0; var closeTurn = ++turn;
        clearTimeout(advanceTimer); clearTimeout(idleTimer); syncWakeLock();
        overlay.hidden = true; overlay.classList.remove('slideshow--idle'); document.body.classList.remove('is-slideshow-open');
        clearImages(); setBackgroundInert(false);
        var exiting = null;
        if (document.fullscreenElement === overlay && document.exitFullscreen) {
            try { exiting = document.exitFullscreen(); } catch (e) { exiting = null; }
        }
        if (exiting && exiting.then) {
            var exitDone = exiting.then(function () { if (fsExitPromise === exitDone) fsExitPromise = null; }, function () { if (fsExitPromise === exitDone) fsExitPromise = null; });
            fsExitPromise = exitDone;
        }
        if (fromPopstate === true) {
            historyPushed = false; historyToken = null;
        } else if (historyPushed) {
            historyPushed = false; historyToken = null; clearHistoryFlag();
            try { pendingBack += 1; history.back(); } catch (e) { pendingBack -= 1; }
        } else {
            historyToken = null;
        }
        var restoreFocus = function () { if (!open && turn === closeTurn && returnTo && returnTo.focus) returnTo.focus(); };
        if (fsExitPromise && exiting && exiting.then) fsExitPromise.then(restoreFocus, restoreFocus);
        else restoreFocus();
    }

    function step(delta) { resetIdle(); if (slides.length > 1) showSlide(index + delta); }
    function on(el, type, fn, opts) { el.addEventListener(type, fn, opts); }
    clearHistoryFlag();
    triggers.forEach(function (btn) {
        on(btn, 'click', function () {
            if (open) return;
            opener = btn; open = true; playing = true;
            var session = ++fsSession; fsActiveSession = 0;
            var section = btn.dataset.slideshowSection || '', start = applyScope(section ? 'section' : 'all', section || undefined, true);
            historyToken = historyPrefix + '-' + (++historySeq);
            if (pendingBack === 0) pushHistory();
            overlay.hidden = false; document.body.classList.add('is-slideshow-open'); setBackgroundInert(true);
            if (fsExitPromise) fsExitPromise.then(function () { if (!fsExitPromise) enterFullscreen(session); });
            else enterFullscreen(session);
            overlay.focus(); resetIdle(); syncWakeLock(); showSlide(start);
        });
    });
    on(closeBtn, 'click', function () { close(false); });
    on(prevBtn, 'click', function () { step(-1); });
    on(nextBtn, 'click', function () { step(1); });
    on(toggleBtn, 'click', function () { setPlaying(!playing); });
    intervalBtns.forEach(function (b) { on(b, 'click', function () { intervalMs = Number(b.dataset.slideshowInterval) * 1000; updateUi(); scheduleAdvance(); resetIdle(); }); });
    scopeBtns.forEach(function (b) { on(b, 'click', function () { index = applyScope(b.dataset.slideshowScope, undefined, false); updateUi(); scheduleAdvance(); preloadNext(); resetIdle(); syncWakeLock(); }); });
    on(document, 'fullscreenchange', function () { if (document.fullscreenElement !== overlay && open && fsActiveSession === fsSession) close(false); });
    on(window, 'popstate', function (e) {
        if (pendingBack > 0) {
            pendingBack -= 1;
            if (pendingBack === 0) {
                if (open && !historyPushed) pushHistory();
                else if (!open) clearHistoryFlag();
            }
            return;
        }
        if (open && historyPushed && !(e.state && e.state.ftdskSlideshow === historyToken)) { close(true); clearHistoryFlag(); }
        else if (!open) clearHistoryFlag();
    });
    on(document, 'keydown', function (e) {
        if (!open || e.altKey || e.metaKey || e.ctrlKey) return;
        resetIdle();
        if (e.key === 'Escape') { e.preventDefault(); close(false); }
        else if (e.key === ' ') { if (e.target && e.target.closest && e.target.closest('button')) return; e.preventDefault(); setPlaying(!playing); }
        else if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); step(e.key === 'ArrowRight' ? 1 : -1); }
        else if (e.key === 'Tab') {
            var btns = Array.prototype.filter.call(overlay.querySelectorAll('button'), function (b) { return !b.hidden && !b.disabled; });
            if (!btns.length) return;
            var first = btns[0], last = btns[btns.length - 1];
            if (e.shiftKey && (e.target === first || e.target === overlay)) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && e.target === last) { e.preventDefault(); first.focus(); }
        }
    });
    on(stage, 'touchstart', function (e) { if (e.touches.length === 1) touchStart = { x: e.touches[0].clientX, y: e.touches[0].clientY }; }, { passive: true });
    on(stage, 'touchend', function (e) {
        if (!open || !touchStart || e.changedTouches.length !== 1) { touchStart = null; return; }
        var dx = e.changedTouches[0].clientX - touchStart.x, dy = e.changedTouches[0].clientY - touchStart.y;
        touchStart = null;
        if (Math.abs(dx) >= 40 && Math.abs(dx) > Math.abs(dy) * 1.2) step(dx < 0 ? 1 : -1);
        else if (Math.abs(dx) < 10 && Math.abs(dy) < 10) overlay.classList.contains('slideshow--idle') ? resetIdle() : overlay.classList.add('slideshow--idle');
    }, { passive: true });
    on(overlay, 'mousemove', resetIdle);
    on(overlay, 'focusin', resetIdle);
    on(document, 'visibilitychange', function () { if (open) { document.hidden ? clearTimeout(advanceTimer) : scheduleAdvance(); syncWakeLock(); } });
})();
