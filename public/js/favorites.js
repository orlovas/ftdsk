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
        filter: $('favorites-filter'), filterEmpty: $('favorites-filter-empty'), filterReset: $('favorites-filter-reset'),
        list: $('favorites-list'), instruction: $('favorites-instruction'), counter: $('favorites-counter'),
        submitted: $('favorites-submitted'), submitOpen: $('favorites-submit'),
        submitDialog: $('favorites-submit-dialog'), submitForm: $('favorites-submit-form'),
        submitLead: $('favorites-submit-lead'),
        submitConfirm: $('favorites-submit-confirm'), submitCancel: $('favorites-submit-cancel'),
        hearts: Array.prototype.slice.call(document.querySelectorAll('[data-heart]')),
        grids: Array.prototype.slice.call(document.querySelectorAll('.grid[data-section]')),
        sectionLinks: Array.prototype.slice.call(document.querySelectorAll('.gallery__sections a[href^="#"]')),
        sectionNav: document.querySelector('.gallery__sections'),
    };
    el.submitBtn = el.form ? el.form.querySelector('button[type="submit"]') : null;

    var state = null, unavailable = false, submitting = false, sendingSubmit = false, stateSeq = 0, filterOnly = false, stale = false, markFailed = false, afterMarks = null;
    // Žymos, kurių serveris dar nepatvirtino: id → { was: kaip yra pas jį, want: ko nori žmogus, busy: užklausa išsiųsta }.
    var inFlight = Object.create(null), pendingAction = null, pendingResolve = null, lastFocus = null, submitLastFocus = null;

    // Judesys tik nuo žmogaus veiksmo. Trukmė – iš ftdsk.css; ribojant judesį ji 0 ir nieko nepaleidžiama.
    function play(node, frames, token) {
        if (!node || !node.animate) return;
        var css = window.getComputedStyle(document.documentElement), ms = parseFloat(css.getPropertyValue(token));
        if (ms > 0) node.animate(frames, { duration: ms, easing: css.getPropertyValue('--motion-curve').trim() });
    }

    function shownCount() {
        var count = state && state.list ? state.list.count : (state && state.marks ? state.marks.length : 0);
        return Object.keys(inFlight).reduce(function (sum, id) { return sum + Number(inFlight[id].want) - Number(inFlight[id].was); }, count);
    }

    function listIsFull() {
        return !!(state && state.list) && shownCount() === state.list.limit;
    }

    function limitText() {
        return texts.limit_full.replace(/:limit/g, String(state.list.limit));
    }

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

    function applyHeartElement(btn, marked) {
        btn.setAttribute('aria-pressed', marked ? 'true' : 'false');
        var item = btn.closest('.grid__item');
        if (item) item.classList.toggle('is-marked', marked);
    }

    function setHeartState(id, marked) {
        el.hearts.forEach(function (btn) {
            if (btn.getAttribute('data-heart') === id) applyHeartElement(btn, marked);
        });
    }

    function marksMap() {
        var marked = Object.create(null);
        (state && state.marks ? state.marks : []).forEach(function (id) { marked[id] = true; });
        Object.keys(inFlight).forEach(function (id) { marked[id] = inFlight[id].want; });
        return marked;
    }

    function renderFilter(marked) {
        if (!el.filter) return;
        var visibleCount = 0, markedCount = 0, hiddenAnchors = Object.create(null);
        el.grids.forEach(function (grid) {
            var items = grid.querySelectorAll('.grid__item'), gridVisible = 0;
            Array.prototype.forEach.call(items, function (item) {
                var isMarked = !!marked[item.id];
                if (isMarked) markedCount += 1;
                var hide = !unavailable && filterOnly && !isMarked;
                item.hidden = hide;
                if (!hide) { gridVisible += 1; visibleCount += 1; }
            });
            var hideGrid = !unavailable && filterOnly && gridVisible === 0;
            grid.hidden = hideGrid;
            var head = grid.previousElementSibling;
            if (head && head.classList.contains('gallery__section-head')) {
                head.hidden = hideGrid;
                var heading = head.querySelector('[id]');
                if (hideGrid && heading) hiddenAnchors['#' + heading.id] = true;
            }
        });
        var visibleLinks = 0;
        el.sectionLinks.forEach(function (link) {
            var hideLink = !!hiddenAnchors[link.getAttribute('href')];
            link.hidden = hideLink;
            if (!hideLink) visibleLinks += 1;
        });
        if (el.sectionNav) el.sectionNav.hidden = visibleLinks === 0;
        if (unavailable || !state) {
            filterOnly = false;
            el.filter.hidden = true;
            if (el.filterEmpty) el.filterEmpty.hidden = true;
            return;
        }
        el.filter.textContent = texts.filter.replace(':count', String(markedCount));
        el.filter.setAttribute('aria-pressed', filterOnly ? 'true' : 'false');
        el.filter.hidden = markedCount === 0 && !filterOnly;
        if (el.filterEmpty) el.filterEmpty.hidden = !(filterOnly && visibleCount === 0);
        var active = document.activeElement;
        if (filterOnly && active && active.closest && active.closest('.grid__item[hidden]')) {
            if (visibleCount === 0 && el.filterReset) el.filterReset.focus();
            else if (!el.filter.hidden) el.filter.focus();
        }
    }

    function isListLocked() {
        return !!(state && state.list && state.list.submitted);
    }

    // animate – tik kai skaičius pasikeitė nuo žmogaus veiksmo, ne įkėlus puslapį ir ne atšaukus po klaidos.
    function renderList(animate) {
        var list = !unavailable && state ? state.list : null;
        if (!list) {
            if (el.list) el.list.hidden = true;
            if (el.instruction) el.instruction.hidden = true;
            if (el.counter) el.counter.hidden = true;
            if (el.submitted) el.submitted.hidden = true;
            if (el.submitOpen) el.submitOpen.hidden = true;
            if (el.submitDialog && el.submitDialog.open) el.submitDialog.close('cancel');
            el.hearts.forEach(function (btn) { btn.disabled = false; });
            return;
        }
        var locked = !!list.submitted;
        if (el.list) el.list.hidden = false;
        if (el.instruction) {
            var note = list.instruction || '';
            el.instruction.textContent = note;
            el.instruction.hidden = !note;
        }
        if (el.counter) {
            var counted = texts.counter.replace(':count', String(shownCount())).replace(':limit', String(list.limit));
            if (animate && el.grids.length && el.counter.textContent !== counted) play(el.counter, [{ opacity: 0 }, { opacity: 1 }], '--motion-count');
            el.counter.textContent = counted;
            el.counter.hidden = false;
        }
        if (el.submitted) {
            el.submitted.textContent = el.list ? texts.submitted : texts.submitted_short;
            el.submitted.hidden = !locked;
        }
        if (el.submitOpen) el.submitOpen.hidden = locked;
        if (locked && el.submitDialog && el.submitDialog.open) el.submitDialog.close('cancel');
        el.hearts.forEach(function (btn) { btn.disabled = locked; });
    }

    // count – null, kai serverio skaičiumi pasikliauti negalima: tada pridedamas pokytis.
    function syncMark(id, marked, count, limit, delta) {
        if (state && Array.isArray(state.marks)) {
            var idx = state.marks.indexOf(id);
            if (marked && idx === -1) state.marks.push(id);
            else if (!marked && idx !== -1) state.marks.splice(idx, 1);
        }
        if (state && state.list) {
            if (limit === null) state.list = null;
            else {
                state.list.count = typeof count === 'number' ? count : state.list.count + delta;
                if (typeof limit === 'number') state.list.limit = limit;
            }
        }
        setHeartState(id, marked);
        renderFilter(marksMap());
        renderList();
    }

    function render() {
        if (unavailable) {
            filterOnly = false;
            el.hearts.forEach(function (btn) { btn.hidden = true; });
            if (el.emailBtn) el.emailBtn.hidden = true;
            renderFilter(Object.create(null));
            renderList();
            return;
        }
        if (!state) return;
        var marked = marksMap();
        el.hearts.forEach(function (btn) {
            btn.hidden = false;
            applyHeartElement(btn, !!marked[btn.getAttribute('data-heart')]);
        });
        if (el.emailBtn) {
            if (state.guest && state.guest.email) {
                el.emailBtn.textContent = texts.change.replace(':email', state.guest.email);
                el.emailBtn.hidden = false;
            } else {
                el.emailBtn.hidden = true;
            }
        }
        renderFilter(marked);
        renderList();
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

    // Tekstas žmogui iš atsakymo; dažnio riba (429 be „error“) teksto neturi, tik Retry-After.
    function messageOf(res) {
        var data = res.data || {}, sec = parseInt(res.retryAfter, 10);
        if (res.status === 429 && !data.error) return texts.wait.replace(':seconds', String(sec > 0 ? sec : 60));
        return data.message || texts.failed;
    }

    function setState(data) {
        stateSeq += 1;
        unavailable = false;
        state = data;
        render();
        setStatus('', false);
    }

    function handleError(res, retry, trigger, fromState) {
        var data = res.data || {}, err = data.error || '', msg = data.message || '';
        if (res.status === 451) return window.location.reload();
        if (res.status === 419) {
            if (el.dialog.open) el.dialog.close('cancel');
            if (el.submitDialog && el.submitDialog.open) el.submitDialog.close('cancel');
            return setStatus(texts.expired, true);
        }
        if (res.status === 404) { showError(texts.gone); if (!fromState) loadState(false); return; }
        if (res.status === 429) {
            return showError(messageOf(res));
        }
        if (res.status === 403 && (err === 'email_required' || err === 'download_email_required')) {
            if (state) { filterOnly = false; state.guest = null; state.marks = []; state.list = null; render(); }
            return openDialog(retry, trigger, err === 'download_email_required' ? (msg || null) : null, null);
        }
        if (res.status === 403 && err === 'favorites_unavailable') {
            unavailable = true;
            if (el.dialog.open) el.dialog.close('cancel');
            if (el.submitDialog && el.submitDialog.open) el.submitDialog.close('cancel');
            render();
            return setStatus(msg || texts.failed, false);
        }
        if (res.status === 403 && err === 'guests_full') return showError(msg || texts.failed);
        if (res.status === 409 || (res.status === 422 && err !== 'invalid_email')) {
            showError(msg || texts.failed);
            if (!fromState) loadState(false);
            return;
        }
        if (res.status === 422 && err === 'invalid_email') return showError(msg || texts.failed);
        showError(msg || texts.failed);
    }

    // Kol atidarytas kitas langas (PIN, pin.js), adreso neklausiama: langas ant lango perimtų rašomus skaitmenis.
    function askOnEntry() {
        if (!state || state.ask !== 'entry' || state.guest || el.dialog.open) return;
        var other = document.querySelector('dialog[open]');
        if (other) other.addEventListener('close', askOnEntry, { once: true });
        else openDialog(null, null, null, null);
    }

    function loadState(openOnEntry) {
        var seq = ++stateSeq;
        return request('GET', config.urls.state).then(function (res) {
            if (seq !== stateSeq) return;
            // Būsena be neatsakytų žymų ar jau su jomis – neaišku. Perskaitoma dar kartą, kai jos baigsis.
            if (Object.keys(inFlight).length) { stale = true; return; }
            if (res.ok && res.data) {
                unavailable = false;
                state = res.data;
                render();
                if (openOnEntry) askOnEntry();
                return;
            }
            handleError(res, function () { return loadState(openOnEntry); }, null, true);
        });
    }

    // id atskirai: viewer.js tą patį mygtuką atiduoda kitai nuotraukai, o pakartojimas skirtas tai, kurią bakstelėjo.
    function applyMark(btn, targetMarked, id) {
        id = id || btn.getAttribute('data-heart');
        if (!id || unavailable || isListLocked()) return;
        var sent = inFlight[id];
        var wasMarked = btn.getAttribute('data-heart') === id ? btn.getAttribute('aria-pressed') === 'true' : !!marksMap()[id];
        var again = function () { applyMark(btn, targetMarked, id); };
        var grid = btn.closest('.grid__item');
        // Adreso dar nėra: serveris vis tiek atsisakytų, todėl klausiama iškart. Išsaugojus žyma uždedama pati.
        if (state && !state.guest) return openDialog(again, btn, null, null);
        // Sąrašas pilnas: užklausa būtų veltui. Kai pažymėta daugiau nei galima (N sumažintas), tekstą duoda serveris.
        if (targetMarked && !wasMarked && listIsFull()) {
            setStatus(limitText(), false);
            if (grid) play(el.counter, [{ transform: 'none' }, { transform: 'translateX(-5px)' }, { transform: 'translateX(5px)' }, { transform: 'none' }], '--motion-limit');
            return;
        }
        // Persigalvojo, kol serveris neatsakė: rodoma nauja būsena, o užklausa išeis sulaukus atsakymo.
        if (sent) sent.want = targetMarked;
        else inFlight[id] = sent = { was: wasMarked, want: targetMarked, busy: false };
        setHeartState(id, targetMarked);
        if (grid) play(btn.querySelector('.heart__icon'), [{ transform: 'scale(0.82)' }, { transform: 'none' }], targetMarked ? '--motion-mark' : '--motion-unmark');
        setStatus('', false);
        renderFilter(marksMap());
        renderList(true);
        if (Object.keys(inFlight).length > 1) stale = true;
        if (!sent.busy) sendMark(btn, id, sent);
    }

    function sendMark(btn, id, sent) {
        var target = sent.want;
        sent.busy = true;
        request(target ? 'PUT' : 'DELETE', config.urls.mark.replace('{photo}', encodeURIComponent(id))).then(function (res) {
            sent.busy = false;
            if (res.ok && res.data) {
                stateSeq += 1;
                var marked = !!res.data.marked, delta = Number(marked) - Number(sent.was);
                sent.was = marked;
                // Serverio skaičius tinka tik tada, kai kitų užklausų nebuvo: kitaip jis gali būti senesnis už rodomą.
                syncMark(id, marked, stale ? null : res.data.count, res.data.limit, delta);
                if (sent.want !== target) {
                    setHeartState(id, sent.want);
                    return sendMark(btn, id, sent);
                }
                delete inFlight[id];
                return settle(false);
            }
            delete inFlight[id];
            setHeartState(id, sent.was);
            renderFilter(marksMap());
            renderList(false);
            // Sąrašas pilnas pagal serverį: tas pats tekstas kaip čia pat, nebent puslapio skaičius jau per didelis.
            if (res.data && res.data.error === 'limit_reached' && state && state.list && shownCount() <= state.list.limit) res.data.message = limitText();
            handleError(res, function () { applyMark(btn, sent.want, id); }, btn);
            settle(true);
        });
    }

    // Baigėsi visos išsiųstos žymos. Jų laukia „Pateikti“ (afterMarks); o jei jos viena kitą lenkė arba per jas atėjo būsena,
    // viskas perskaitoma iš naujo.
    function settle(failed) {
        markFailed = markFailed || failed;
        if (Object.keys(inFlight).length) return;
        var next = afterMarks, lost = markFailed;
        afterMarks = null;
        markFailed = false;
        if (next) return next(lost);
        if (!stale) return;
        stale = false;
        loadState(false);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-heart]') : null;
        if (btn) applyMark(btn, btn.getAttribute('aria-pressed') !== 'true');
    });
    if (el.emailBtn) el.emailBtn.addEventListener('click', function () { openDialog(null, el.emailBtn, null, null); });
    if (el.filter) el.filter.addEventListener('click', function () { filterOnly = !filterOnly; render(); });
    if (el.filterReset) el.filterReset.addEventListener('click', function () {
        filterOnly = false;
        render();
        if (el.filter && !el.filter.hidden) el.filter.focus();
        else {
            var firstLink = document.querySelector('.grid__item:not([hidden]) .grid__link');
            if (firstLink) firstLink.focus();
        }
    });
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
                setState(res.data);
                return el.dialog.close('saved');
            }
            handleError(res, null, null);
        });
    });

    function trapTab(dialog, e) {
        if (e.key !== 'Tab' || e.altKey || e.metaKey || e.ctrlKey) return;
        // Pagal tai, kas matoma: nuoroda po el. pašto lauku dingsta kartu su savo bloku, pati hidden neturi.
        var items = Array.prototype.filter.call(dialog.querySelectorAll('input:not([type="hidden"]), button, a[href]'), function (n) { return !n.disabled && n.getClientRects().length > 0; });
        if (!items.length) return;
        var first = items[0], last = items[items.length - 1];
        if (e.shiftKey && (e.target === first || e.target === dialog)) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && e.target === last) { e.preventDefault(); first.focus(); }
    }

    if (el.submitOpen && el.submitDialog) {
        el.submitOpen.addEventListener('click', function () {
            if (unavailable || !state || !state.list || state.list.submitted) return;
            submitLastFocus = el.submitOpen;
            el.submitDialog.returnValue = '';
            el.submitLead.textContent = texts.submit_lead
                .replace(':count', String(shownCount()))
                .replace(':limit', String(state.list.limit));
            if (el.submitConfirm) el.submitConfirm.disabled = sendingSubmit;
            if (!el.submitDialog.open) el.submitDialog.showModal();
            if (el.submitCancel) el.submitCancel.focus();
        });
        el.submitCancel.addEventListener('click', function () { el.submitDialog.close('cancel'); });
        el.submitDialog.addEventListener('keydown', function (e) { trapTab(el.submitDialog, e); });
        el.submitDialog.addEventListener('close', function () {
            var target = submitLastFocus;
            submitLastFocus = null;
            // Langas uždarytas dar laukiant žymų: nebepateikiama.
            if (afterMarks) { afterMarks = null; sendingSubmit = false; }
            if (target && !target.hidden && !target.disabled && target.isConnected) target.focus();
        });
        el.submitForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (sendingSubmit) return;
            sendingSubmit = true;
            stateSeq += 1;
            if (el.submitConfirm) el.submitConfirm.disabled = true;
            // Pateikiama tik tai, kas matoma: palaukiama išsiųstų žymų. Kuri nors neišsaugota – jos klaida rodoma, o sąrašas neužrakinamas.
            afterMarks = function (failed) {
                if (!failed) return sendSubmit();
                sendingSubmit = false;
                el.submitConfirm.disabled = false;
                if (el.submitDialog.open) el.submitDialog.close('cancel');
                settle(false);
            };
            settle(false);
        });
    }

    function sendSubmit() {
        request('POST', config.urls.submit).then(function (res) {
            sendingSubmit = false;
            if (el.submitConfirm) el.submitConfirm.disabled = false;
            submitLastFocus = null;
            if (res.ok && res.data) {
                // Būsena, paprašyta anksčiau, šios nebepakeičia.
                stateSeq += 1;
                stale = false;
                state = res.data;
                setStatus('', false);
                render();
                if (el.submitDialog.open) el.submitDialog.close('submitted');
                var nextFocus = document.querySelector('.grid__item:not([hidden]) .grid__link');
                if (el.emailBtn && !el.emailBtn.hidden) el.emailBtn.focus();
                else if (nextFocus) nextFocus.focus();
                return;
            }
            if (el.submitDialog.open) el.submitDialog.close('cancel');
            handleError(res, null, null);
            settle(false);
            if (!el.dialog.open) {
                if (el.submitOpen && !el.submitOpen.hidden) el.submitOpen.focus();
                else if (el.emailBtn && !el.emailBtn.hidden) el.emailBtn.focus();
            }
        });
    }

    el.dialog.addEventListener('keydown', function (e) { trapTab(el.dialog, e); });

    el.dialog.addEventListener('close', function () {
        var saved = el.dialog.returnValue === 'saved';
        var action = saved ? pendingAction : null, resolve = pendingResolve, target = lastFocus;
        pendingAction = pendingResolve = lastFocus = null;
        if (target && typeof target.focus === 'function' && target.isConnected) target.focus();
        if (resolve) resolve(saved);
        if (action) action();
    });
    function isSafeLocalPath(path) {
        if (typeof path !== 'string' || path.indexOf('/') !== 0 || path.indexOf('//') === 0) return false;
        if (/[\\\u0000-\u001f\u007f]/.test(path)) return false;
        try { return new URL(path, window.location.origin).origin === window.location.origin; }
        catch (e) { return false; }
    }

    var tracksState = config.page === 'grid' || config.page === 'photo';
    document.addEventListener('visibilitychange', function () {
        if (tracksState && !document.hidden && !document.querySelector('dialog[open]')) loadState(false);
    });
    window.ftdskFavorites = {
        askEmail: function (leadText) {
            return new Promise(function (resolve) { openDialog(null, document.activeElement, leadText, resolve); });
        },
        // PIN langui (pin.js): ta pati užklausa, tie patys klaidų tekstai ir ta pati svečio būsena.
        request: request, messageOf: messageOf, setState: setState, trapTab: trapTab, guestUrl: config.urls.guest,
        hasGuest: function () { return !!(state && state.guest); },
        // viewer.js: tas pats mygtukas dabar žymi kitą nuotrauką.
        photoChanged: function () {
            // Būsena dar neatėjo (ar nepavyko): kitame puslapyje ji būtų paprašyta iš naujo, tai prašome ir čia.
            if (!state && !unavailable) return loadState(true);
            if (!unavailable && el.reload.hidden) setStatus('', false);
            render();
        },
    };
    if (config.page !== 'raw') {
        var afterEmail = isSafeLocalPath(config.afterEmail) ? config.afterEmail : null;
        if (afterEmail) {
            openDialog(function () { window.location.assign(afterEmail); }, null, texts.download_email_lead, null);
        }
        if (tracksState) loadState(!afterEmail);
    }
})();
