/*
 * ftdsk: pažymėtų nuotraukų ir skyriaus atsisiuntimas telefone per Web Share (D-442, D-446, D-447).
 *
 * Failų sąrašas ateina iš GET {g}/selection (be nuorodų); failus naršyklė ima pati iš /{photo}/download ir /{photo}/web
 * (4 invariantas). Pažymėtoms ir skyriui galioja tas pats PIN ir el. paštas (pin.js, favorites.js).
 * Kompiuteriams ir telefonams be Web Share su failais ZIP režimą prijungia window.ftdskSelectionZip (PR 3).
 */
(function () {
    'use strict';

    // Vienos dalies ribos telefone: abi vienoje vietoje, kad būtų patogu parinkti iPhone bandyme.
    var BATCH_MAX_FILES = 20;
    var BATCH_MAX_BYTES = 200 * 1024 * 1024;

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
    var el = {
        title: $('selection-title'), meta: $('selection-meta'), note: $('selection-note'),
        sizes: $('selection-sizes'), origBtn: $('selection-size-original'), webBtn: $('selection-size-web'),
        origNote: $('selection-original-note'), webNote: $('selection-web-note'),
        progress: $('selection-progress'), progressText: $('selection-progress-text'), fill: $('selection-fill'),
        error: $('selection-error'), notice: $('selection-notice'),
        primary: $('selection-primary'), secondary: $('selection-secondary'),
        favBtn: $('favorites-download'), favRow: $('favorites-row'),
    };

    var favMarks = [], favHasList = false;
    var ctx = null; // { scope, section, size, allWeb, opener, files, batches, batchIndex, readyFiles, readyBytes, skipped }
    var state = 'idle', aborter = null, turn = 0, pausingForAuth = false, sharing = false;

    function fmt(template, vars) {
        return String(template || '').replace(/:([a-z]+)/g, function (_, k) { return vars[k] !== undefined ? String(vars[k]) : ':' + k; });
    }

    function formatBytes(bytes) {
        var n = Math.max(0, Number(bytes) || 0);
        if (n >= 1024 * 1024 * 1024) return (n / (1024 * 1024 * 1024)).toFixed(1) + ' GB';
        if (n >= 1024 * 1024) return (n >= 100 * 1024 * 1024 ? Math.round(n / (1024 * 1024)) : (n / (1024 * 1024)).toFixed(1)) + ' MB';
        if (n >= 1024) return Math.round(n / 1024) + ' KB';
        return n + ' B';
    }

    function sumBytes(list) {
        return list.reduce(function (sum, item) { return sum + (Number(item.bytes) || 0); }, 0);
    }

    function splitBatches(files) {
        var batches = [], current = [], bytes = 0;
        files.forEach(function (file) {
            var size = Math.max(0, Number(file.bytes) || 0);
            if (current.length > 0 && (current.length >= BATCH_MAX_FILES || bytes + size > BATCH_MAX_BYTES)) {
                batches.push(current);
                current = [];
                bytes = 0;
            }
            current.push(file);
            bytes += size;
        });
        if (current.length > 0) batches.push(current);
        return batches;
    }

    function batchOffset(index) {
        var offset = 0;
        for (var i = 0; i < index; i += 1) offset += ctx.batches[i].length;
        return offset;
    }

    function rangeLabel(index) {
        var start = batchOffset(index) + 1;
        var end = start + ctx.batches[index].length - 1;
        return start === end ? String(start) : start + '–' + end;
    }

    function abortError() {
        return Object.assign(new Error('Aborted'), { name: 'AbortError' });
    }

    function retryAfterMs(header) {
        if (!header) return 5000;
        var raw = String(header).trim();
        if (/^\d+(\.\d+)?$/.test(raw)) return Math.max(0, Math.round(parseFloat(raw) * 1000));
        var ts = Date.parse(raw);
        return Number.isNaN(ts) ? 5000 : Math.max(0, ts - Date.now());
    }

    function sleep(ms, signal) {
        return new Promise(function (resolve, reject) {
            if (signal && signal.aborted) { reject(abortError()); return; }
            var timer = window.setTimeout(function () {
                if (signal) signal.removeEventListener('abort', onAbort);
                resolve();
            }, ms);
            function onAbort() {
                window.clearTimeout(timer);
                reject(abortError());
            }
            if (signal) signal.addEventListener('abort', onAbort, { once: true });
        });
    }

    function setSizeButtons() {
        el.sizes.hidden = !(ctx && ctx.allWeb && (state === 'choose' || state === 'error'));
        if (!ctx) return;
        el.origBtn.setAttribute('aria-pressed', ctx.size === 'original' ? 'true' : 'false');
        el.webBtn.setAttribute('aria-pressed', ctx.size === 'web' ? 'true' : 'false');
        var info = ctx.scope === 'section' ? config.sections[ctx.section] : null;
        el.origNote.textContent = info ? fmt(texts.original_note, { size: formatBytes(info.originalBytes) }) : fmt(texts.original_note, { size: texts.original });
        el.webNote.textContent = info ? fmt(texts.web_note, { size: formatBytes(info.webBytes), px: config.webPx }) : fmt(texts.web_note, { size: '', px: config.webPx }).replace(/^\s*·\s*/, '');
    }

    function showNotice(message) {
        el.notice.textContent = message || '';
        el.notice.hidden = !message;
    }

    function showError(message) {
        el.error.textContent = message || '';
        el.error.hidden = !message;
    }

    function show(next, opts) {
        opts = opts || {};
        state = next;
        el.title.textContent = ctx.scope === 'section' ? fmt(texts.title_section, { name: ctx.section }) : texts.title_favorites;
        el.meta.textContent = opts.meta || '';
        el.meta.hidden = !opts.meta;
        el.note.textContent = opts.note || '';
        el.note.hidden = !opts.note;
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
        if (opts.focusTitle !== false && (next === 'choose' || next === 'preparing' || next === 'loading')) el.title.focus();
        else if (!el.primary.hidden && !el.primary.disabled) el.primary.focus();
    }

    function summaryMeta() {
        var files = ctx.files;
        if (files) {
            var base = fmt(texts.summary, { count: files.length, size: formatBytes(sumBytes(files)) });
            if (phoneMode && ctx.batches.length > 1) {
                var ranges = ctx.batches.map(function (_, i) { return rangeLabel(i); }).join(', ');
                return base + ' · ' + fmt(texts.batches, { count: ctx.batches.length, ranges: ranges });
            }
            return base;
        }
        if (ctx.scope === 'section' && config.sections[ctx.section]) {
            var info = config.sections[ctx.section];
            var bytes = ctx.size === 'web' ? info.webBytes : info.originalBytes;
            return fmt(texts.summary, { count: info.count, size: formatBytes(bytes) });
        }
        return '';
    }

    function initialRange() {
        var count = ctx.scope === 'section' && config.sections[ctx.section] ? config.sections[ctx.section].count : favMarks.length;
        var end = Math.min(count, BATCH_MAX_FILES);
        return end <= 1 ? '1' : '1–' + end;
    }

    function showInitial() {
        var label = phoneMode
            ? (ctx.batches && ctx.batches.length > 0 ? fmt(texts.prepare, { range: rangeLabel(ctx.batchIndex) }) : fmt(texts.prepare, { range: initialRange() }))
            : (zipAdapter ? zipAdapter.label(ctx) : texts.open);
        show('choose', { meta: summaryMeta(), primary: label, notice: '' });
    }

    function fetchWithRetry(url, fetchOpts, signal, owner) {
        return fetch(url, Object.assign({}, fetchOpts, { signal: signal })).then(function (response) {
            if (turn !== owner) throw abortError();
            if (response.status === 429) {
                var ms = retryAfterMs(response.headers.get('Retry-After'));
                var message = fmt(texts.wait, { seconds: Math.max(1, Math.ceil(ms / 1000)) });
                if (state === 'preparing') el.progressText.textContent = message;
                else showNotice(message);
                return sleep(ms, signal).then(function () { return fetchWithRetry(url, fetchOpts, signal, owner); });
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
        if (response.status === 451) { window.location.reload(); throw abortError(); }
        if (response.status === 419) throw Object.assign(new Error('419'), { code: 'expired' });
        if (response.status === 403) return readRefusal(response);
        if (webNotFound && response.status === 404) throw Object.assign(new Error('404'), { code: 'web_unavailable' });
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

    function fetchFile(meta, signal, owner) {
        var reqOpts = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
        var url = (ctx.size === 'web' ? config.urls.web : config.urls.original).replace('__PHOTO__', encodeURIComponent(meta.id));
        if (ctx.size === 'web') {
            return fetchWithRetry(url, reqOpts, signal, owner)
                .then(function (r) { return checkResponse(r, false); })
                .then(function (r) { return r.blob(); })
                .then(function (blob) { return new File([blob], meta.name, { type: 'image/jpeg' }); });
        }
        return fetchWithRetry(url, reqOpts, signal, owner)
            .then(function (r) { return checkResponse(r, false); })
            .then(function (r) { return r.json(); })
            .then(function (issued) {
                return fetchWithRetry(issued.url, { credentials: 'omit' }, signal, owner)
                    .then(function (r) { return checkResponse(r, false); })
                    .then(function (r) { return r.blob(); })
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
        if (error && error.code === 'expired') {
            show('expired', { error: texts.expired, primary: texts.reload });
            return;
        }
        if (error && error.code === 'web_unavailable') {
            ctx.allWeb = false;
            ctx.size = 'original';
            ctx.files = null;
            ctx.batches = [];
            show('choose', { meta: summaryMeta(), primary: phoneMode ? fmt(texts.prepare, { range: initialRange() }) : texts.open, notice: texts.web_unavailable });
            return;
        }
        var label = phoneMode && ctx.batches.length > 0 ? fmt(texts.retry, { range: rangeLabel(ctx.batchIndex) }) : texts.open;
        show('error', { meta: summaryMeta(), error: texts.failed, primary: label });
    }

    function prepareBatch() {
        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        var batch = ctx.batches[ctx.batchIndex];
        var range = rangeLabel(ctx.batchIndex);
        var loaded = [], skipped = 0;

        show('preparing', {
            meta: summaryMeta(),
            note: texts.progress_note,
            progress: fmt(texts.progress, { done: 0, total: batch.length }),
            percent: 0,
            primary: texts.progress_btn,
            notice: ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : '',
        });

        var chain = Promise.resolve();
        batch.forEach(function (meta, idx) {
            chain = chain.then(function () {
                if (turn !== owner) throw abortError();
                return fetchFile(meta, signal, owner).then(function (file) {
                    if (turn !== owner) throw abortError();
                    if (navigator.canShare({ files: [file] })) loaded.push(file);
                    else skipped += 1;
                    var done = idx + 1;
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
                advanceAfterShare(notice);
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

    function advanceAfterShare(notice) {
        var range = rangeLabel(ctx.batchIndex);
        ctx.readyFiles = null;
        ctx.readyBytes = 0;
        if (ctx.batchIndex + 1 < ctx.batches.length) {
            ctx.batchIndex += 1;
            var nextRange = rangeLabel(ctx.batchIndex);
            show('next', {
                meta: fmt(texts.saved_batch, { range: range }),
                primary: fmt(texts.next, { range: nextRange }),
                notice: notice || (ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : ''),
            });
        } else {
            show('done', {
                meta: fmt(texts.saved_batch, { range: range }),
                note: texts.done,
                primary: '',
                notice: notice || (ctx.skipped > 0 ? fmt(texts.skipped, { count: ctx.skipped }) : ''),
            });
        }
    }

    // Kviečiama tiesiai iš paspaudimo: naršyklė meniu atidaro tik tada.
    function shareBatch() {
        if (!ctx || !ctx.readyFiles || sharing) return;
        var owner = turn, files = ctx.readyFiles, range = rangeLabel(ctx.batchIndex), waiting;
        try {
            waiting = navigator.share({ files: files });
        } catch (error) {
            show('ready', {
                meta: fmt(texts.ready_meta, { range: range, size: formatBytes(ctx.readyBytes) }),
                note: fmt(texts.ready_note, { range: range }),
                error: texts.failed,
                primary: fmt(texts.save, { range: range }),
            });
            return;
        }
        sharing = true;
        waiting.then(function () {
            if (turn !== owner) return;
            sharing = false;
            advanceAfterShare();
        }, function (error) {
            if (turn !== owner) return;
            sharing = false;
            // Atšaukus meniu (AbortError), ta pati dalis lieka paruošta: galima dar kartą bakstelėti „Išsaugoti“.
            var isAbort = error && error.name === 'AbortError';
            show('ready', {
                meta: fmt(texts.ready_meta, { range: range, size: formatBytes(ctx.readyBytes) }),
                note: fmt(texts.ready_note, { range: range }),
                error: isAbort ? '' : texts.failed,
                primary: fmt(texts.save, { range: range }),
            });
        });
    }

    function start() {
        if (ctx.files) {
            if (ctx.files.length === 0) { show('done', { note: texts.empty, primary: '' }); return; }
            if (phoneMode) prepareBatch();
            else runZip();
            return;
        }

        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        show('loading', { meta: summaryMeta(), primary: texts.loading });

        fetchManifest(signal, owner).then(function (files) {
            if (turn !== owner) return;
            aborter = null;
            ctx.files = files;
            ctx.batches = splitBatches(files);
            ctx.batchIndex = 0;
            if (files.length === 0) { show('done', { note: texts.empty, primary: '' }); return; }
            if (phoneMode) prepareBatch();
            else runZip();
        }, function (error) {
            if (turn !== owner) return;
            aborter = null;
            handleFailure(error, start);
        });
    }

    function runZip() {
        if (!zipAdapter) return;
        var owner = ++turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        var signal = aborter ? aborter.signal : undefined;
        zipAdapter.run({
            ctx: ctx, texts: texts, config: config, signal: signal,
            isCurrent: function () { return turn === owner; },
            fetchFile: function (meta) { return fetchFile(meta, signal, owner); },
            show: show, formatBytes: formatBytes, fmt: fmt,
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
            files: null, batches: [], batchIndex: 0, readyFiles: null, readyBytes: 0, skipped: 0,
        };
        dialog.showModal();
        showInitial();
    }

    function switchSize(nextSize) {
        if (!ctx || ctx.size === nextSize || (state !== 'choose' && state !== 'error')) return;
        ctx.size = nextSize;
        ctx.files = null;
        ctx.batches = [];
        ctx.batchIndex = 0;
        ctx.readyFiles = null;
        ctx.skipped = 0;
        showInitial();
    }

    function syncFavButton() {
        if (!el.favBtn) return;
        el.favBtn.hidden = favMarks.length === 0;
        if (el.favRow) el.favRow.classList.toggle('picks__row--limit', favHasList && !el.favBtn.hidden);
    }

    document.addEventListener('ftdsk:favorites-change', function (event) {
        var detail = event.detail || {};
        favMarks = detail.locked ? [] : (Array.isArray(detail.marks) ? detail.marks : []);
        favHasList = !!detail.hasList;
        syncFavButton();
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-selection-open][data-selection-scope="section"]'), function (btn) {
        btn.hidden = false;
    });

    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('[data-selection-open]') : null;
        if (btn) open(btn);
    });

    el.origBtn.addEventListener('click', function () { switchSize('original'); });
    el.webBtn.addEventListener('click', function () { switchSize('web'); });
    el.primary.addEventListener('click', function () {
        if (state === 'expired') window.location.reload();
        else if (state === 'ready') shareBatch();
        else if (state === 'choose' || state === 'next' || state === 'error') start();
    });
    el.secondary.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('keydown', function (event) {
        if (favorites && favorites.trapTab) favorites.trapTab(dialog, event);
    });
    dialog.addEventListener('close', function () {
        if (pausingForAuth) {
            pausingForAuth = false;
            return;
        }
        turn += 1;
        if (aborter) aborter.abort();
        aborter = null;
        sharing = false;
        var opener = ctx ? ctx.opener : null;
        ctx = null;
        if (opener && opener.isConnected) opener.focus();
    });

    syncFavButton();
})();
