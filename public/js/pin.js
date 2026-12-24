/*
 * ftdsk: atsisiuntimo PIN langas virš nuotraukos ir galerijos (docs/favorites.md, D-446…D-449).
 *
 * Be šio failo nuorodos veikia pačios: serveris nukreipia į PIN puslapį. Kurioms nuorodoms PIN reikia, sprendžia tik serveris
 * (data-needs-pin). Įvedus PIN, originalas telefone paruošiamas čia pat (photo.js) ir „Išsaugoti“ iškart atidaro sistemos meniu:
 * tai naujas paspaudimas. Visa kita – įprasta nuoroda. PIN siunčiamas tik POST turinyje ir niekur nesaugomas.
 */
(function () {
    'use strict';

    var $ = function (id) { return document.getElementById(id); };
    var configEl = $('pin-config'), dialog = $('pin-dialog'), favorites = window.ftdskFavorites;

    if (!configEl || !dialog || !dialog.showModal || !favorites || !window.fetch) return;

    var config = JSON.parse(configEl.textContent), texts = config.texts;
    var el = {
        title: $('pin-title'), lead: $('pin-lead'), note: $('pin-note'), status: $('pin-status'),
        primary: $('pin-primary'), secondary: $('pin-secondary'), web: $('pin-web'),
        pin: { box: $('pin-code'), input: $('pin-input'), error: $('pin-error') },
        email: { box: $('pin-email'), input: $('pin-email-input'), error: $('pin-email-error') },
    };
    var needsEmail = config.email, state = 'ask', target = null, afterAccepted = null, afterCancel = null, file = null, busy = false, aborter = null;
    // Kiekvienas lango atidarymas gauna numerį: pavėlavę senų užklausų atsakymai nieko nebekeičia.
    var turn = 0;

    function toggle(field, visible) {
        field.box.hidden = !visible;
        // Paslėptas laukas neturi stabdyti formos naršyklės patikra.
        field.input.disabled = !visible;
    }

    function setError(field, message) {
        field.error.textContent = message || '';
        field.error.hidden = !message;
        if (message) field.input.setAttribute('aria-invalid', 'true'); else field.input.removeAttribute('aria-invalid');
    }

    // „ask“ – PIN (ir el. paštas), „email“ – PIN jau priimtas, „limit“ – per daug bandymų, „preparing“ ir „ready“ – originalas
    // telefone, „expired“ – pasenęs puslapis.
    function show(next, message) {
        var photo = next === 'preparing' || next === 'ready';
        state = next;
        setError(el.pin, next === 'limit' || next === 'expired' ? message : '');
        setError(el.email, '');
        toggle(el.pin, next === 'ask');
        toggle(el.email, next === 'email' || (next === 'ask' && needsEmail));
        el.title.textContent = next === 'ready' ? texts.ready_title : (next === 'email' || (next === 'ask' && needsEmail) ? texts.both_title : texts.title);
        el.lead.textContent = photo ? texts.photo : (next === 'email' ? texts.email_lead : texts.lead);
        el.lead.hidden = next === 'limit' || next === 'expired';
        el.note.textContent = texts.still_open;
        el.note.hidden = next !== 'limit';
        if (el.web) el.web.hidden = next !== 'ask' && next !== 'limit';
        el.status.textContent = next === 'preparing' ? texts.saving : (next === 'ready' ? texts.ready_title : '');
        // Ruošiant pagrindinis mygtukas išjungtas; fokusas – ant antraštės, kad antras Enter neatšauktų.
        el.primary.textContent = { limit: texts.close, preparing: texts.saving, ready: texts.ready_save, expired: texts.reload }[next] || texts.download;
        el.primary.disabled = next === 'preparing';
        el.secondary.textContent = next === 'ready' ? texts.close : texts.cancel;
        el.secondary.hidden = next === 'limit';
        ({ ask: el.pin.input, email: el.email.input, preparing: el.title }[next] || el.primary).focus();
    }

    function openDialog(link, callback, onCancel) {
        if (dialog.open) {
            if (onCancel) onCancel();
            return;
        }
        turn += 1;
        target = link;
        afterAccepted = callback;
        afterCancel = onCancel || null;
        file = null;
        busy = false;
        needsEmail = needsEmail && !favorites.hasGuest();
        el.pin.input.value = '';
        dialog.showModal();
        show('ask');
    }

    function open(link) {
        openDialog(link, null, null);
    }

    function require(callback, onCancel) {
        openDialog(null, callback, onCancel);
    }

    function go() {
        var url = target.href;
        dialog.close();
        window.location.assign(url);
    }

    function accepted() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-needs-pin]'), function (link) { link.removeAttribute('data-needs-pin'); });
        el.pin.input.value = '';
        document.dispatchEvent(new window.CustomEvent('ftdsk:pin-accepted'));
    }

    function proceed() {
        if (afterAccepted) {
            var callback = afterAccepted;
            afterAccepted = afterCancel = null;
            dialog.close();
            callback();
            return;
        }

        var photo = window.ftdskPhoto;

        if (!photo || target !== photo.link || !photo.supported()) return go();

        var owner = turn;
        aborter = window.AbortController ? new window.AbortController() : null;
        show('preparing');
        photo.load(aborter ? aborter.signal : undefined).then(function (loaded) {
            if (turn !== owner) return;
            if (!navigator.canShare({ files: [loaded] })) return go();
            file = loaded;
            show('ready');
        }, function (error) {
            if (turn !== owner) return;
            // Per tą laiką fotografas pakeitė PIN arba ištrynė svečią: klausiama iš naujo.
            if (error && error.code === 'download_pin_required') return show('ask');
            if (error && error.code === 'download_email_required') { needsEmail = true; return show('email'); }
            go();
        });
    }

    // Bendri atsakymai: pasenęs puslapis arba galerija, iš kurios atsisiųsti nebegalima. True – sutvarkyta.
    function handled(res) {
        if (res.status === 419) { show('expired', texts.expired); return true; }
        if (res.status === 404 || res.status === 451) { window.location.reload(); return true; }
        return false;
    }

    function send(url, body, done) {
        var owner = turn;
        setError(el.pin, '');
        setError(el.email, '');
        // Išjungtas mygtukas fokusą prarastų.
        if (document.activeElement === el.primary) el.title.focus();
        busy = el.primary.disabled = true;
        el.primary.textContent = el.status.textContent = texts.checking;
        favorites.request('POST', url, body).then(function (res) {
            if (turn !== owner) return;
            busy = el.primary.disabled = false;
            el.primary.textContent = texts.download;
            el.status.textContent = '';
            if (!handled(res)) done(res);
        });
    }

    function sendEmail() {
        send(favorites.guestUrl, { email: el.email.input.value.trim() }, function (res) {
            if (res.ok && res.data) {
                needsEmail = false;
                favorites.setState(res.data);
                return proceed();
            }
            setError(el.email, favorites.messageOf(res));
            el.email.input.focus();
        });
    }

    function sendPin() {
        send(config.url, { pin: el.pin.input.value }, function (res) {
            if (res.ok) {
                accepted();
                if (!needsEmail) return proceed();
                // PIN jau priimtas: jo lauko nebereikia, net jei adresas netiks.
                var email = el.email.input.value;
                show('email');
                el.email.input.value = email;
                return sendEmail();
            }
            if (res.status === 403) return window.location.reload();
            if (res.data && res.data.error === 'pin_too_many') return show('limit', res.data.message);
            // Ne PIN klaida (nėra ryšio, 500, dažnio riba): skaitmenys lieka, kad nereikėtų vesti iš naujo.
            var wrong = res.data && res.data.error === 'pin_wrong';
            if (wrong) el.pin.input.value = '';
            setError(el.pin, wrong || res.status === 429 ? favorites.messageOf(res) : texts.failed);
            el.pin.input.focus();
        });
    }

    // Kviečiama tiesiai iš paspaudimo: naršyklė meniu atidaro tik tada.
    function share() {
        var owner = turn, waiting;
        try { waiting = navigator.share({ files: [file] }); } catch (error) { return go(); }
        busy = true;
        // Chrome Android ne visada praneša, kad meniu užsidarė: mygtukas neturi užstrigti.
        window.setTimeout(function () { if (turn === owner) busy = false; }, window.ftdskPhoto.lockMs);
        waiting.then(function () {
            if (turn === owner) dialog.close();
        }, function (error) {
            if (turn !== owner) return;
            busy = false;
            if (!error || error.name !== 'AbortError') go();
        });
    }

    // PIN dažnai įklijuojamas iš žinutės: „ 0427“, „PIN: 0427“. maxlength jį nukirstų.
    el.pin.input.addEventListener('input', function () {
        var digits = el.pin.input.value.replace(/\D/g, '').slice(0, config.digits);
        if (digits !== el.pin.input.value) el.pin.input.value = digits;
    });
    $('pin-form').addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) return;
        ({ ask: sendPin, email: sendEmail, ready: share, limit: function () { dialog.close(); }, expired: function () { window.location.reload(); } }[state] || function () {})();
    });
    el.secondary.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('keydown', function (event) { favorites.trapTab(dialog, event); });
    dialog.addEventListener('close', function () {
        turn += 1;
        if (aborter) aborter.abort();
        var cancelled = afterCancel;
        aborter = file = afterAccepted = afterCancel = null;
        el.pin.input.value = '';
        if (cancelled) cancelled();
        else if (target && target.isConnected) target.focus();
    });

    // Prieš photo.js: su PIN pažymėtą nuorodą pirma atidaro langas. Naujas skirtukas ir pan. – įprasta nuoroda, t. y. PIN puslapis.
    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[data-needs-pin]') : null;
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        event.stopPropagation();
        open(link);
    }, true);

    // viewer.js: nuotrauka pasikeitė be puslapio perkrovimo.
    window.ftdskPin = { open: open, require: require, photo: function (text) { texts.photo = text; } };
})();
