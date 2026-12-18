/*
 * ftdsk: svečio širdelės ir el. pašto langas galerijoje (docs/favorites.md).
 */
(function () {
    'use strict';

    var configEl = document.getElementById('favorites-config');
    if (!configEl || !window.fetch) return;

    var config = JSON.parse(configEl.textContent), texts = config.texts;
    var $ = function (id) { return document.getElementById(id); };
    var el = {
        dialog: $('favorites-dialog'), form: $('favorites-form'), lead: $('favorites-dialog-lead'),
        input: $('favorites-email-input'), dialogError: $('favorites-dialog-error'), cancel: $('favorites-dialog-cancel'),
        emailBtn: $('favorites-email'), bar: $('favorites-bar'), status: $('favorites-status'), reload: $('favorites-reload'),
        hearts: Array.prototype.slice.call(document.querySelectorAll('[data-heart]')),
    };
    el.submitBtn = el.form ? el.form.querySelector('button[type="submit"]') : null;

    var state = null, unavailable = false, submitting = false, stateSeq = 0;
    var inFlight = Object.create(null), pendingAction = null, pendingResolve = null, lastFocus = null;

    function request(method, url, body) {
        var headers = { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf };
        var opts = { method: method, headers: headers, credentials: 'same-origin' };
        if (body !== undefined) { headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
        return fetch(url, opts).then(function (r) {
            var retryAfter = r.headers.get('Retry-After');
            return r.text().then(function (t) {
                var data = null;
                if (t) { try { data = JSON.parse(t); } catch (e) { data = null; } }
                return { status: r.status, ok: r.ok, data: data, retryAfter: retryAfter };
            });
        }).catch(function () { return { status: 0, ok: false, data: null, retryAfter: null }; });
    }

    function setStatus(message, showReload) {
        el.status.textContent = message || '';
        el.status.hidden = !message;
        el.reload.hidden = !showReload;
        el.bar.hidden = !message && !showReload;
    }

    function showDialogError(message) {
        el.dialogError.textContent = message;
        el.dialogError.hidden = false;
        el.input.setAttribute('aria-invalid', 'true');
        el.input.focus();
    }

    function showError(message) {
        if (el.dialog.open) showDialogError(message); else setStatus(message, false);
    }

    function setHeartState(id, marked) {
        el.hearts.forEach(function (btn) {
            if (btn.getAttribute('data-heart') !== id) return;
            btn.setAttribute('aria-pressed', marked ? 'true' : 'false');
            var item = btn.closest('.grid__item');
            if (item) item.classList.toggle('is-marked', marked);
        });
    }

    function syncMark(id, marked) {
        if (state && Array.isArray(state.marks)) {
            var idx = state.marks.indexOf(id);
            if (marked && idx === -1) state.marks.push(id);
            else if (!marked && idx !== -1) state.marks.splice(idx, 1);
        }
        setHeartState(id, marked);
    }

    function render() {
        if (unavailable) {
            el.hearts.forEach(function (btn) { btn.hidden = true; });
            el.emailBtn.hidden = true;
            return;
        }
        if (!state) return;
        var marked = Object.create(null);
        (state.marks || []).forEach(function (id) { marked[id] = true; });
        el.hearts.forEach(function (btn) {
            btn.hidden = false;
            setHeartState(btn.getAttribute('data-heart'), !!marked[btn.getAttribute('data-heart')]);
        });
        if (state.guest && state.guest.email) {
            el.emailBtn.textContent = texts.change.replace(':email', state.guest.email);
            el.emailBtn.hidden = false;
        } else {
            el.emailBtn.hidden = true;
        }
    }

    function openDialog(retry, trigger, leadText, resolve) {
        if (pendingResolve) pendingResolve(false);
        pendingAction = retry || null;
        pendingResolve = resolve || null;
        lastFocus = trigger || document.activeElement;
        el.dialog.returnValue = '';
        el.dialogError.textContent = '';
        el.dialogError.hidden = true;
        el.lead.textContent = leadText || texts.email_lead;
        el.input.value = state && state.guest && state.guest.email ? state.guest.email : '';
        el.input.removeAttribute('aria-invalid');
        if (!el.dialog.open) el.dialog.showModal();
        el.input.focus();
    }

    function handleError(res, retry, trigger) {
        var data = res.data || {}, err = data.error || '', msg = data.message || '';
        if (res.status === 451) return window.location.reload();
        if (res.status === 419) { if (el.dialog.open) el.dialog.close('cancel'); return setStatus(texts.expired, true); }
        if (res.status === 404) { setStatus(texts.gone, false); return loadState(false); }
        if (res.status === 429) {
            var sec = parseInt(res.retryAfter, 10);
            return showError((err ? msg : texts.wait.replace(':seconds', String(sec > 0 ? sec : 60))) || texts.failed);
        }
        if (res.status === 403 && (err === 'email_required' || err === 'download_email_required')) {
            if (state) { state.guest = null; render(); }
            return openDialog(retry, trigger, err === 'download_email_required' ? texts.download_lead : null, null);
        }
        if (res.status === 403 && err === 'favorites_unavailable') {
            unavailable = true;
            if (el.dialog.open) el.dialog.close('cancel');
            render();
            return setStatus(msg || texts.failed, false);
        }
        if (res.status === 409 || (res.status === 422 && err !== 'invalid_email')) {
            setStatus(msg || texts.failed, false);
            return loadState(false);
        }
        if (res.status === 422 && err === 'invalid_email') return showDialogError(msg || texts.failed);
        showError(msg || texts.failed);
    }

    function loadState(openOnEntry) {
        var seq = ++stateSeq;
        return request('GET', config.urls.state).then(function (res) {
            if (seq !== stateSeq) return;
            if (res.ok && res.data) {
                unavailable = false;
                state = res.data;
                render();
                if (openOnEntry && state.ask === 'entry' && !state.guest && !el.dialog.open) openDialog(null, null, null, null);
                return;
            }
            handleError(res, function () { return loadState(openOnEntry); }, null);
        });
    }

    function applyMark(btn, targetMarked) {
        var id = btn.getAttribute('data-heart');
        if (!id || inFlight[id] || unavailable) return;
        var wasMarked = btn.getAttribute('aria-pressed') === 'true';
        inFlight[id] = true;
        setHeartState(id, targetMarked);
        setStatus('', false);
        request(targetMarked ? 'PUT' : 'DELETE', config.urls.mark.replace('{photo}', encodeURIComponent(id))).then(function (res) {
            delete inFlight[id];
            if (res.ok && res.data) return syncMark(id, !!res.data.marked);
            setHeartState(id, wasMarked);
            handleError(res, function () { applyMark(btn, targetMarked); }, btn);
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-heart]') : null;
        if (btn) applyMark(btn, btn.getAttribute('aria-pressed') !== 'true');
    });
    el.emailBtn.addEventListener('click', function () { openDialog(null, el.emailBtn, null, null); });
    el.reload.addEventListener('click', function () { window.location.reload(); });
    el.cancel.addEventListener('click', function () { el.dialog.close('cancel'); });

    el.form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (submitting) return;
        var email = el.input.value.trim();
        if (!email) return el.input.focus();
        submitting = true;
        if (el.submitBtn) el.submitBtn.disabled = true;
        el.dialogError.textContent = '';
        el.dialogError.hidden = true;
        el.input.removeAttribute('aria-invalid');
        request('POST', config.urls.guest, { email: email }).then(function (res) {
            submitting = false;
            if (el.submitBtn) el.submitBtn.disabled = false;
            if (res.ok && res.data) {
                unavailable = false;
                state = res.data;
                render();
                setStatus('', false);
                return el.dialog.close('saved');
            }
            handleError(res, null, null);
        });
    });

    el.dialog.addEventListener('close', function () {
        var saved = el.dialog.returnValue === 'saved';
        var action = saved ? pendingAction : null, resolve = pendingResolve, target = lastFocus;
        pendingAction = pendingResolve = lastFocus = null;
        if (target && typeof target.focus === 'function' && target.isConnected) target.focus();
        if (resolve) resolve(saved);
        if (action) action();
    });
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !el.dialog.open) loadState(false);
    });
    window.ftdskFavorites = {
        askEmail: function (leadText) {
            return new Promise(function (resolve) { openDialog(null, document.activeElement, leadText, resolve); });
        },
    };
    loadState(true);
})();
