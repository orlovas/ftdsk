/*
 * ftdsk: pažymėtų nuotraukų ir skyriaus atsisiuntimas telefone per Web Share (D-442, D-446, D-447).
 *
 * Failų sąrašas ateina iš GET {g}/selection (be nuorodų); failus naršyklė ima pati iš /{photo}/download ir /{photo}/web
 * (4 invariantas). Pažymėtoms ir skyriui galioja tas pats PIN ir el. paštas (pin.js, favorites.js).
 */
(function () {
    'use strict';

    // Vienos dalies ribos telefone: visos vienoje vietoje, kad būtų patogu parinkti iPhone bandyme.
    // Chromium (Android) per navigator.share() priima ne daugiau kaip 10 failų ir 50 MB (navigator_share.cc), o canShare() apie tai nepasako.
    var isChromium = /Chrom(e|ium)\//.test(navigator.userAgent);
    var BATCH_MAX_FILES = isChromium ? 10 : 20;
    var BATCH_MAX_BYTES = (isChromium ? 50 : 200) * 1024 * 1024;
    // Failo nuoroda – viena užklausa į bendrą viso tinklo limitą (throttle:signed-links, 120 per minutę): vieno svečio
    // eilė jo neturi išsemti kitiems to paties „Wi-Fi“ svečiams, todėl failai pradedami ne dažniau kaip kas tiek.
    var FILE_GAP_MS = 1000;
    var MAX_429_RETRIES = 5;
    var DEFAULT_RETRY_MS = 60000;
    var MAX_RETRY_MS = 60000;
    var MIN_RETRY_MS = 1000;

    var $ = function (id) { return document.getElementById(id); };
    var configEl = $('selection-config'), dialog = $('selection-dialog'), favorites = window.ftdskFavorites;

    if (!configEl || !dialog || !dialog.showModal || !window.fetch) return;

    function canSharePhone() {
        return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches
            && window.File && navigator.share && navigator.canShare
            && navigator.canShare({ files: [new File([''], 'photo.jpg', { type: 'image/jpeg' })] }));
    }

    var phoneMode = canSharePhone();
    var zipAdapter = window.ftdskSelectionZip || null;

    if (!phoneMode && !zipAdapter) return;

    var config = JSON.parse(configEl.textContent), texts = config.texts;
    var missingWeb = new Set(config.missingWeb || []);
    var numFmt = new Intl.NumberFormat(config.locale || undefined, { maximumFractionDigits: 1 });
    var el = {
        title: $('selection-title'), meta: $('selection-meta'), note: $('selection-note'),
        sizes: $('selection-sizes'), origBtn: $('selection-size-original'), webBtn: $('selection-size-web'),
        origNote: $('selection-original-note'), webNote: $('selection-web-note'),
        progress: $('selection-progress'), progressText: $('selection-progress-text'), fill: $('selection-fill'),
        error: $('selection-error'), notice: $('selection-notice'),
        primary: $('selection-primary'), secondary: $('selection-secondary'),
        // Du mygtukai: juostoje žymint ir „Pateikta“ eilutėje. Kuris matomas, sprendžia juostos eilutė (favorites.js).
        favBtns: Array.prototype.slice.call(document.querySelectorAll('[data-selection-open][data-selection-scope="favorites"]')), favRow: $('favorites-row'),
    };

    var MIME_BY_EXT = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif', heic: 'image/heic', heif: 'image/heif', tif: 'image/tiff', tiff: 'image/tiff' };
    var favMarks = [], ctx = null, state = 'idle', aborter = null, turn = 0, pausingForAuth = false, sharing = false, nextFileAt = 0;

    function fmt(template, vars) {
        return String(template || '').replace(/:([a-z]+)/g, function (_, k) { return vars[k] !== undefined ? String(vars[k]) : ':' + k; });
    }

    function formatBytes(bytes) {
        var n = Math.max(0, Number(bytes) || 0), units = ['B', 'KB', 'MB', 'GB'], i = 0;
        while (n >= 1024 && i < units.length - 1) { n /= 1024; i += 1; }
        return (i === 0 ? Math.round(n) : numFmt.format(n)) + ' ' + units[i];
    }

    function guessMime(name) {
        var dot = String(name || '').lastIndexOf('.');
        var ext = dot === -1 ? '' : String(name).slice(dot + 1).toLowerCase();
        return MIME_BY_EXT[ext] || 'image/jpeg';
    }

    function canShareMeta(meta) {
        return !phoneMode || navigator.canShare({ files: [new File([''], meta.name, { type: guessMime(meta.name) })] });
    }

    function sumBytes(list) {
        return list.reduce(function (sum, item) { return sum + (Number(item.bytes) || 0); }, 0);
    }

    function splitBatches(files) {
        var batches = [], current = [], bytes = 0;
        files.forEach(function (file) {
            var size = Math.max(0, Number(file.bytes) || 0);
            if (current.length > 0 && (current.length >= BATCH_MAX_FILES || bytes + size > BATCH_MAX_BYTES)) {
                batches.push(current); current = []; bytes = 0;
            }
            current.push(file); bytes += size;
        });
        if (current.length > 0) batches.push(current);
        return batches;
    }

    function rangeLabel(index) {
        var start = 1;
        for (var i = 0; i < index; i += 1) start += ctx.batches[i].length;
        var end = start + ctx.batches[index].length - 1;
        return start === end ? String(start) : start + '–' + end;
    }

    function initialRange() {
        var count = ctx.scope === 'section' && config.sections[ctx.section] ? config.sections[ctx.section].count : favMarks.length;
        var end = Math.min(count, BATCH_MAX_FILES);
        return end <= 1 ? '1' : '1–' + end;
    }

    function abortError() {
        return Object.assign(new Error('Aborted'), { name: 'AbortError' });
    }

    function retryAfterMs(header) {
        if (!header) return DEFAULT_RETRY_MS;
        var raw = String(header).trim();
        var ms = /^\d+$/.test(raw) ? parseInt(raw, 10) * 1000 : Date.parse(raw) - Date.now();
        if (Number.isNaN(ms)) return DEFAULT_RETRY_MS;
        return Math.min(MAX_RETRY_MS, Math.max(MIN_RETRY_MS, ms));
    }

    function sleep(ms, signal) {
        return new Promise(function (resolve, reject) {
            if (signal && signal.aborted) { reject(abortError()); return; }
            var timer = window.setTimeout(function () {
                if (signal) signal.removeEventListener('abort', onAbort);
                resolve();
            }, ms);
            function onAbort() { window.clearTimeout(timer); reject(abortError()); }
            if (signal) signal.addEventListener('abort', onAbort, { once: true });
        });
    }

    function waitForTurn(signal) {
        var now = window.performance.now(), at = Math.max(now, nextFileAt);
        nextFileAt = at + FILE_GAP_MS;
        return at > now ? sleep(at - now, signal) : Promise.resolve();
    }

    function showNotice(message) { el.notice.textContent = message || ''; el.notice.hidden = !message; }
    function showError(message) { el.error.textContent = message || ''; el.error.hidden = !message; }

    function canSwitchSize() {
        if (!ctx) return false;
        if (phoneMode) return ctx.batchIndex === 0;
        return !(zipAdapter && zipAdapter.canSwitchSize) || zipAdapter.canSwitchSize(ctx);
    }

    function setSizeButtons() {
        var showSizes = !!(ctx && ctx.allWeb && (state === 'choose' || state === 'picker' || (state === 'error' && canSwitchSize())));
        el.sizes.hidden = !showSizes;
        if (!ctx) return;
        el.origBtn.setAttribute('aria-pressed', ctx.size === 'original' ? 'true' : 'false');
        el.webBtn.setAttribute('aria-pressed', ctx.size === 'web' ? 'true' : 'false');
        var info = ctx.scope === 'section' ? config.sections[ctx.section] : null;
        el.origNote.textContent = info ? fmt(texts.original_note, { size: formatBytes(info.originalBytes), label: texts.original_label }) : texts.original_label;
        el.webNote.textContent = info ? fmt(texts.web_note, { size: formatBytes(info.webBytes), px: config.webPx }) : fmt(texts.web_px_note, { size: config.webPx });
    }

    function show(next, opts) {
        opts = opts || {};
        state = next;
        el.title.textContent = ctx.scope === 'section' ? fmt(texts.title_section, { name: ctx.section }) : texts.title_favorites;
        el.meta.textContent = opts.meta || ''; el.meta.hidden = !opts.meta;
        el.note.textContent = opts.note || ''; el.note.hidden = !opts.note;
        el.progress.hidden = next !== 'preparing';
        if (next === 'preparing') {
            el.progressText.textContent = opts.progress || '';
            el.fill.style.width = Math.max(0, Math.min(100, opts.percent || 0)) + '%';
        }
        showError(opts.error || '');
        if (opts.notice !== undefined) showNotice(opts.notice);
        setSizeButtons();

        var primaryText = opts.primary || '';
        el.primary.hidden = !primaryText;
        el.primary.textContent = primaryText;
        el.primary.disabled = next === 'preparing' || next === 'loading';
        el.secondary.textContent = next === 'done' || next === 'ready' || next === 'next' ? texts.close : texts.cancel;
        el.secondary.className = primaryText ? 'link link--button' : 'button button--outline';
        if (next === 'choose' || next === 'preparing' || next === 'loading') el.title.focus();
        else if (!el.primary.hidden && !el.primary.disabled) el.primary.focus();
        else el.secondary.focus();
    }

    function summaryMeta() {
        if (ctx.files) {
            var base = fmt(texts.summary, { count: ctx.files.length, size: formatBytes(sumBytes(ctx.files)) });
            if (phoneMode && ctx.batches.length > 1) {
                return base + ' · ' + fmt(texts.batches, { count: ctx.batches.length, ranges: ctx.batches.map(function (_, i) { return rangeLabel(i); }).join(', ') });
            }
            var zipSuffix = !phoneMode && zipAdapter && zipAdapter.summarySuffix ? zipAdapter.summarySuffix(ctx, texts, fmt) : '';
            return zipSuffix ? base + ' · ' + zipSuffix : base;
        }
        if (ctx.scope === 'section' && config.sections[ctx.section]) {
            var info = config.sections[ctx.section];
            return fmt(texts.summary, { count: info.count, size: formatBytes(ctx.size === 'web' ? info.webBytes : info.originalBytes) });
        }
        return favMarks.length > 0 ? fmt(texts.count_only, { count: favMarks.length }) : '';
    }

    function showInitial() {
        var label = phoneMode
            ? (ctx.batches.length > 0 ? fmt(texts.prepare, { range: rangeLabel(ctx.batchIndex) }) : fmt(texts.prepare, { range: initialRange() }))
            : (zipAdapter ? zipAdapter.label(ctx, texts, fmt) : texts.open);
        show('choose', { meta: summaryMeta(), primary: label, notice: '' });
    }

    function fetchWithRetry(url, fetchOpts, signal, owner, attempt, restoreText) {
        attempt = attempt || 0;
        return fetch(url, Object.assign({}, fetchOpts, { signal: signal })).then(function (response) {
            if (turn !== owner) throw abortError();
            if (response.status === 429 && attempt < MAX_429_RETRIES) {
                var ms = retryAfterMs(response.headers.get('Retry-After'));
                var message = fmt(texts.wait, { seconds: Math.ceil(ms / 1000) });
                if (state === 'preparing') el.progressText.textContent = message;
                else showNotice(message);
                return sleep(ms, signal).then(function () {
                    if (state === 'preparing' && restoreText) el.progressText.textContent = restoreText;
                    else if (state !== 'preparing') showNotice('');
                    return fetchWithRetry(url, fetchOpts, signal, owner, attempt + 1, restoreText);
                });
            }
            return response;
        });
    }

    function readRefusal(response) {
        return response.json().catch(function () { return null; }).then(function (data) {
            throw Object.assign(new Error('HTTP ' + response.status), { status: response.status, code: data && data.error, text: data && data.message });
        });
    }

    function checkResponse(response, webNotFound) {
        if (response.status === 451) { turn += 1; window.location.reload(); throw abortError(); }
        if (response.status === 419) throw Object.assign(new Error('419'), { code: 'expired' });
        if (response.status === 403) return readRefusal(response);
        // 404 be web dydžio reiškia, kad nuotraukos ar galerijos nebėra: kartoti beprasmiška, padeda tik naujas puslapis.
        if (response.status === 404) throw Object.assign(new Error('404'), { code: webNotFound ? 'web_unavailable' : 'expired' });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response;
    }

    function fetchManifest(signal, owner) {
        var params = new URLSearchParams({ scope: ctx.scope, size: ctx.size });
        if (ctx.scope === 'section') params.set('section', ctx.section);
        return fetchWithRetry(config.urls.manifest + '?' + params.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        }, signal, owner)
            .then(function (r) { return checkResponse(r, ctx.size === 'web'); })
            .then(function (r) { return r.json(); })
            .then(function (data) { return data.files || []; });
    }

    function fetchFile(meta, signal, owner, restoreText) {
        return waitForTurn(signal).then(function () { return requestFile(meta, signal, owner, restoreText); });
    }

    function requestFile(meta, signal, owner, restoreText) {
        // Accept: application/json reikalingas ir /web: be jo askInstead() grąžintų 302 į HTML PIN puslapį.
        var reqOpts = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
        var url = (ctx.size === 'web' ? config.urls.web : config.urls.original).replace('__PHOTO__', encodeURIComponent(meta.id));
        if (ctx.size === 'web') {
            return fetchWithRetry(url, reqOpts, signal, owner, 0, restoreText)
                .then(function (r) { return checkResponse(r, true); })
                .then(function (r) { return r.blob(); })
                .then(function (blob) { return new File([blob], meta.name, { type: blob.type || 'image/jpeg' }); });
        }
        return fetchWithRetry(url, reqOpts, signal, owner, 0, restoreText)
            .then(function (r) { return checkResponse(r, false); })
            .then(function (r) { return r.json(); })
            .then(function (issued) {
                return fetchWithRetry(issued.url, { credentials: 'omit' }, signal, owner, 0, restoreText)
                    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.blob(); })
                    .then(function (blob) { return new File([blob], issued.name, { type: issued.type }); });
            });
    }

    function pauseForAuth() {
        if (aborter) aborter.abort();
        if (!dialog.open) return;
        pausingForAuth = true;
        dialog.close();
    }

    function resumeAfterAuth(retryFn) {
        if (!ctx) return;
        pausingForAuth = false;
        dialog.showModal();
        retryFn();
    }

    function cancelAfterAuth() {
        pausingForAuth = false;
        var opener = ctx ? ctx.opener : null;
        ctx = null;
        if (opener && opener.isConnected) opener.focus();
    }

    function handleAuth(error, retryFn) {
        if (error && error.code === 'download_pin_required' && window.ftdskPin && typeof window.ftdskPin.require === 'function') {
            pauseForAuth();
            window.ftdskPin.require(function () { resumeAfterAuth(retryFn); }, cancelAfterAuth);
            return true;
        }
        if (error && (error.code === 'download_email_required' || error.code === 'email_required') && favorites && typeof favorites.askEmail === 'function') {
            pauseForAuth();
            favorites.askEmail(error.text || null).then(function (saved) {
                if (saved) resumeAfterAuth(retryFn);
                else cancelAfterAuth();
            });
            return true;
        }
        return false;
    }

    function handleFailure(error, retryFn) {
        if (error && error.name === 'AbortError') return;
        if (handleAuth(error, retryFn)) return;
        // Likęs 403 – pasikeitė galerijos slaptažodis ar režimas, arba PIN / el. paštą įjungė jau atidarius puslapį (jo lango čia nėra).
        if (error && (error.code === 'expired' || error.status === 403)) { show('expired', { error: texts.expired, primary: texts.reload, notice: '' }); return; }
        if (error && error.code === 'web_unavailable') {
            if (zipAdapter && zipAdapter.cleanup) zipAdapter.cleanup(ctx);
            ctx.allWeb = false; ctx.size = 'original'; ctx.files = null; ctx.batches = []; ctx.zip = null;
            ctx.batchIndex = 0; ctx.readyFiles = null; ctx.readyBytes = 0; ctx.skipped = 0;
            show('choose', { meta: summaryMeta(), primary: phoneMode ? fmt(texts.prepare, { range: initialRange() }) : (zipAdapter ? zipAdapter.label(ctx, texts, fmt) : texts.open), notice: texts.web_unavailable });
            return;
        }
        var range = ctx.batches.length > 0 ? rangeLabel(ctx.batchIndex) : initialRange();
        var errMsg = !phoneMode && zipAdapter && zipAdapter.errorText ? zipAdapter.errorText(texts) : texts.failed;
        var retryBtn = phoneMode ? fmt(texts.retry, { range: range }) : (zipAdapter ? zipAdapter.retryLabel(ctx, texts, fmt) : texts.open);
        show('error', { meta: summaryMeta(), error: errMsg, primary: retryBtn, notice: '' });
    }

    function prepareBatch() {
        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        var batch = ctx.batches[ctx.batchIndex], range = rangeLabel(ctx.batchIndex);
        var loaded = [], skipped = 0;

        show('preparing', {
            meta: summaryMeta(), note: texts.progress_note,
            progress: fmt(texts.progress, { done: 0, total: batch.length }), percent: 0,
            primary: texts.progress_btn, notice: ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : '',
        });

        var chain = Promise.resolve();
        batch.forEach(function (meta, idx) {
            chain = chain.then(function () {
                if (turn !== owner) throw abortError();
                var done = idx + 1, progressLabel = fmt(texts.progress, { done: idx, total: batch.length });
                if (!canShareMeta(meta)) {
                    skipped += 1;
                    el.progressText.textContent = fmt(texts.progress, { done: done, total: batch.length });
                    el.fill.style.width = Math.round((done / batch.length) * 100) + '%';
                    return;
                }
                return fetchFile(meta, signal, owner, progressLabel).then(function (file) {
                    if (turn !== owner) throw abortError();
                    if (navigator.canShare({ files: [file] })) loaded.push(file);
                    else skipped += 1;
                    el.progressText.textContent = fmt(texts.progress, { done: done, total: batch.length });
                    el.fill.style.width = Math.round((done / batch.length) * 100) + '%';
                });
            });
        });

        chain.then(function () {
            if (turn !== owner) return;
            aborter = null;
            ctx.skipped += skipped;
            var notice = ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : '';
            if (loaded.length === 0) {
                advanceAfterBatch(false, notice);
                return;
            }
            ctx.readyFiles = loaded;
            ctx.readyBytes = loaded.reduce(function (s, f) { return s + (f.size || 0); }, 0);
            show('ready', {
                meta: fmt(texts.ready_meta, { range: range, size: formatBytes(ctx.readyBytes) }),
                note: fmt(texts.ready_note, { range: range }),
                primary: fmt(texts.save, { range: range }),
                notice: notice,
            });
        }, function (error) {
            if (turn !== owner) return;
            aborter = null;
            handleFailure(error, prepareBatch);
        });
    }

    function advanceAfterBatch(shared, notice) {
        var range = rangeLabel(ctx.batchIndex);
        ctx.readyFiles = null; ctx.readyBytes = 0;
        var meta = shared ? fmt(texts.saved_batch, { range: range }) : texts.all_skipped;
        var extra = notice || (ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : '');
        if (ctx.batchIndex + 1 < ctx.batches.length) {
            ctx.batchIndex += 1;
            show('next', { meta: meta, primary: fmt(texts.prepare, { range: rangeLabel(ctx.batchIndex) }), notice: extra });
        } else {
            show('done', { meta: meta, note: shared ? texts.done : '', primary: '', notice: extra });
        }
    }

    // Kviečiama tiesiai iš paspaudimo: naršyklė meniu atidaro tik tada.
    function shareBatch() {
        if (!ctx || !ctx.readyFiles || sharing) return;
        var owner = turn, files = ctx.readyFiles, range = rangeLabel(ctx.batchIndex), waiting;
        var readyOpts = { meta: fmt(texts.ready_meta, { range: range, size: formatBytes(ctx.readyBytes) }), note: fmt(texts.ready_note, { range: range }), primary: fmt(texts.save, { range: range }) };
        if (!navigator.canShare({ files: files })) {
            show('ready', Object.assign({}, readyOpts, { error: texts.share_failed }));
            return;
        }
        try { waiting = navigator.share({ files: files }); } catch (error) {
            show('ready', Object.assign({}, readyOpts, { error: texts.share_failed }));
            return;
        }
        sharing = true;
        // Pavėluotas ankstesnio meniu atsakymas nebeliečia jau kitos dalies.
        function isCurrentShare() { return turn === owner && !!ctx && ctx.readyFiles === files; }
        // Chrome Android ne visada praneša, kad meniu užsidarė: mygtukas neturi užstrigti.
        window.setTimeout(function () { if (isCurrentShare()) sharing = false; }, config.shareLockMs || 3000);
        waiting.then(function () {
            if (!isCurrentShare()) return;
            sharing = false;
            advanceAfterBatch(true);
        }, function (error) {
            if (!isCurrentShare()) return;
            sharing = false;
            var isAbort = error && error.name === 'AbortError';
            show('ready', Object.assign({}, readyOpts, { error: isAbort ? '' : texts.share_failed }));
        });
    }

    function start(fromGesture) {
        if (ctx.files) {
            if (ctx.files.length === 0) { show('done', { note: texts.empty, primary: '', notice: '' }); return; }
            if (phoneMode) prepareBatch();
            else runZip(fromGesture);
            return;
        }
        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        show('loading', { meta: summaryMeta(), primary: texts.loading, notice: '' });

        // Ką tik uždėta širdelė dar gali keliauti į serverį: sąrašas imamas tik jai pasiekus, kitaip nuotrauka tyliai dingtų.
        var marksSaved = ctx.scope === 'favorites' && favorites && favorites.marksSaved ? favorites.marksSaved() : Promise.resolve();
        marksSaved.then(function () {
            if (turn !== owner) throw abortError();
            return fetchManifest(signal, owner);
        }).then(function (files) {
            if (turn !== owner) return;
            aborter = null;
            ctx.files = files; ctx.batches = splitBatches(files); ctx.batchIndex = 0; ctx.zip = null;
            if (files.length === 0) { show('done', { note: texts.empty, primary: '', notice: '' }); return; }
            if (phoneMode) prepareBatch();
            else runZip(false);
        }, function (error) {
            if (turn !== owner) return;
            aborter = null;
            handleFailure(error, start);
        });
    }

    function runZip(fromGesture) {
        if (!zipAdapter) return;
        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        zipAdapter.run({
            ctx: ctx, texts: texts, config: config, signal: signal, fromGesture: !!fromGesture,
            isCurrent: function () { return turn === owner; },
            fetchFile: function (meta, restoreText) { return fetchFile(meta, signal, owner, restoreText); },
            setProgress: function (text, percent) {
                if (turn !== owner) return;
                el.progressText.textContent = text;
                el.fill.style.width = Math.max(0, Math.min(100, percent || 0)) + '%';
            },
            summaryMeta: summaryMeta, show: show, formatBytes: formatBytes, fmt: fmt,
            onError: function (error) { if (turn === owner) { aborter = null; handleFailure(error, runZip); } },
            onDone: function () { if (turn === owner) aborter = null; },
        });
    }

    function open(trigger) {
        if (dialog.open) return;
        var scope = trigger.getAttribute('data-selection-scope');
        var section = scope === 'section' ? trigger.getAttribute('data-selection-section') : null;
        var allWeb = scope === 'section'
            ? !!(config.sections[section] && config.sections[section].allWeb)
            : favMarks.length > 0 && favMarks.every(function (id) { return !missingWeb.has(id); });
        ctx = {
            scope: scope, section: section, size: 'original', allWeb: allWeb, opener: trigger,
            files: null, batches: [], batchIndex: 0, readyFiles: null, readyBytes: 0, skipped: 0, zip: null,
        };
        dialog.showModal();
        showInitial();
    }

    function switchSize(nextSize) {
        if (!ctx || (zipAdapter && zipAdapter.isBusy()) || ctx.size === nextSize || (state !== 'choose' && state !== 'picker' && !(state === 'error' && canSwitchSize()))) return;
        if (zipAdapter && zipAdapter.cleanup) zipAdapter.cleanup(ctx);
        ctx.size = nextSize; ctx.files = null; ctx.batches = []; ctx.batchIndex = 0; ctx.zip = null;
        ctx.readyFiles = null; ctx.readyBytes = 0; ctx.skipped = 0;
        showInitial();
    }

    function syncFavButton() {
        el.favBtns.forEach(function (btn) { btn.hidden = favMarks.length === 0; });
        if (el.favRow) el.favRow.classList.toggle('picks__row--download', el.favBtns.length > 0 && favMarks.length > 0);
    }

    // Pateiktas sąrašas užrakintas tik keisti: atsisiųsti jį svečias gali ir toliau (serveris jį atiduoda).
    function readMarks() {
        favMarks = favorites && favorites.marks ? favorites.marks() : [];
        syncFavButton();
    }

    document.addEventListener('ftdsk:favorites-change', readMarks);

    Array.prototype.forEach.call(document.querySelectorAll('[data-selection-open][data-selection-scope="section"]'), function (btn) { btn.hidden = false; });
    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('[data-selection-open]') : null;
        if (btn) open(btn);
    });
    el.origBtn.addEventListener('click', function () { switchSize('original'); });
    el.webBtn.addEventListener('click', function () { switchSize('web'); });
    el.primary.addEventListener('click', function () {
        if (zipAdapter && zipAdapter.isBusy()) return;
        if (state === 'expired') window.location.reload();
        else if (state === 'ready') {
            if (phoneMode) shareBatch();
            else if (zipAdapter && zipAdapter.saveReady) zipAdapter.saveReady(ctx, { texts: texts, show: show, formatBytes: formatBytes, fmt: fmt });
        }
        else if (state === 'choose' || state === 'picker' || state === 'next' || state === 'error') start(true);
    });
    el.secondary.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('keydown', function (event) { if (favorites && favorites.trapTab) favorites.trapTab(dialog, event); });
    dialog.addEventListener('close', function () {
        if (pausingForAuth) { pausingForAuth = false; return; }
        turn += 1; if (aborter) aborter.abort(); aborter = null; sharing = false;
        if (zipAdapter && zipAdapter.cleanup) zipAdapter.cleanup(ctx);
        var opener = ctx ? ctx.opener : null; ctx = null;
        if (opener && opener.isConnected) opener.focus();
    });

    // Būsena galėjo ateiti anksčiau, nei įsikėlė šis failas: tada įvykio jau nebebus.
    readMarks();
})();
