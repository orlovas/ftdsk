/*
 * ftdsk: albumo langas „Bendrinti“ (app/_share-window). Formos siunčiamos į tuos pačius maršrutus, atsakymas – JSON
 * (App\Services\SharePanel). Lange rodoma tai, kas išsaugota: nepavykus (ryšys, pasenęs puslapis, klaida laukelyje)
 * valdikliai grįžta į ankstesnę reikšmę, o tariamo „išsaugota“ nėra.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-share]');
    if (!root || !window.fetch) return;

    var forms = {};
    root.querySelectorAll('[data-share-form]').forEach(function (form) { forms[form.getAttribute('data-share-form')] = form; });

    var pin = forms.pin.querySelector('[name="pin"]');
    var pinSwitch = forms.pin.querySelector('[data-share-pin-switch]');
    var ask = forms.ask.querySelector('[name="ask"]');
    var message = root.querySelector('#share-window-message');
    var said = root.querySelector('[data-share-said]');
    // Paskutinė serverio patvirtinta būsena.
    var saved = { mode: checked(), pin: pinSwitch.checked ? pin.value : '', ask: ask.value };
    // Užklausos eina viena po kitos, kad vėlesnis pakeitimas neaplenktų ankstesnio.
    var queue = Promise.resolve();

    function all(selector) { return document.querySelectorAll(selector); }

    // Nustatymų kolonos eilutė (kolona telefone persikelia į lapą, todėl ieškoma visame dokumente).
    function row(name, text) {
        all('[data-share-row="' + name + '"]').forEach(function (node) { node.querySelector('dd').textContent = text === '' ? node.getAttribute('data-off') : text; });
    }

    function checked() {
        var input = forms.access.querySelector('[name="mode"]:checked');

        return input ? input.value : '';
    }

    // Rodo pasirinkto režimo paaiškinimą ir laukelius.
    function mode(value) {
        root.querySelectorAll('[data-share-for]').forEach(function (part) { part.hidden = part.getAttribute('data-share-for') !== value; });
    }

    function controls() {
        var input = forms.access.querySelector('[name="mode"][value="' + saved.mode + '"]');
        if (input) input.checked = true;
        mode(saved.mode);
        pin.value = saved.pin;
        pinSwitch.checked = saved.pin !== '';
        ask.value = saved.ask;
    }

    function errors(form, found) {
        form.querySelectorAll('[data-share-error]').forEach(function (line) {
            var name = line.getAttribute('data-share-error');
            var text = found && found[name] ? [].concat(found[name])[0] : '';
            line.textContent = text;
            line.hidden = text === '';
            var field = form.querySelector('[name="' + name + '"]');
            if (field) field.toggleAttribute('aria-invalid', text !== '');
        });
    }

    function apply(data) {
        root.querySelector('[data-share-state]').textContent = data.state;
        all('[data-share-status]').forEach(function (node) { node.textContent = data.status; });
        all('[data-share-head] .album__narrow').forEach(function (node) { node.textContent = data.access + ' · '; });
        row('access', data.access);
        row('ask', data.ask_label);

        var client = data.message !== null && root.getAttribute('data-may-enter') === '1';
        root.querySelector('[data-share-client]').hidden = !client;
        message.value = data.message || '';
        var url = document.getElementById('share-window-url');
        var guest = root.querySelector('[data-share-guest]');
        // „Kaip svečias“ adresą turi tik tada, kai svečias įeitų.
        if (guest && url) client ? guest.setAttribute('href', url.value) : guest.removeAttribute('href');
        // Tas pats tekstas nustatymų kolonoje ir „Nusiųsti klientui“ (album.js).
        var aside = document.getElementById('album-message');
        if (aside) aside.value = client ? data.message : (url ? url.value : '');

        if (data.has_password !== undefined) {
            root.querySelector('[data-share-kept="password"]').hidden = !data.has_password;
            root.querySelector('[data-share-kept="temporary"]').hidden = !data.has_temporary;
            var state = root.querySelector('[data-share-access-state]');
            state.textContent = data.access_state || '';
            state.hidden = !data.access_state;
            forms.access.querySelector('[name="temporary_days"]').value = data.days;
            forms.access.querySelectorAll('input[type="text"]').forEach(function (field) { field.value = ''; });
        }
    }

    // `sent` – kas buvo išsiųsta; pavykus tai tampa išsaugota būsena.
    function save(form, sent) {
        var body = new FormData(form);
        errors(form, null);
        said.textContent = '';

        queue = queue.then(function () {
            // Ne form.action: PIN formoje tuo vardu yra laukelis.
            return fetch(form.getAttribute('action'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) {
                    if (response.status === 422) {
                        return response.json().then(function (data) {
                            controls();
                            // Klaidos atveju pasirinktas režimas lieka matomas, kad būtų kur pataisyti.
                            if (form === forms.access) {
                                form.querySelector('[name="mode"][value="' + body.get('mode') + '"]').checked = true;
                                mode(body.get('mode'));
                            }
                            errors(form, data.errors);
                        });
                    }
                    if (!response.ok) throw response.status;

                    return response.json().then(function (data) {
                        Object.keys(sent).forEach(function (key) { saved[key] = sent[key]; });
                        if (sent.pin !== undefined) row('pin', sent.pin);
                        controls();
                        apply(data);
                        said.textContent = root.getAttribute('data-saved');
                    });
                })
                .catch(function (status) {
                    controls();
                    errors(form, { form: root.getAttribute(status === 419 || status === 401 ? 'data-expired' : 'data-failed') });
                });
        });
    }

    forms.access.addEventListener('change', function (event) {
        if (event.target.name !== 'mode') return;
        errors(forms.access, null);
        mode(event.target.value);
        // Režimas su slaptažodžiu pakeičiamas tik mygtuku, įvedus slaptažodį.
        if (event.target.value === 'open' || event.target.value === 'closed') save(forms.access, { mode: event.target.value });
    });

    forms.access.addEventListener('submit', function (event) {
        event.preventDefault();
        save(forms.access, { mode: checked() });
    });

    function savePin(value) {
        forms.pin.querySelector('[name="action"]').value = value === '' ? 'off' : 'save';
        pin.value = value;
        save(forms.pin, { pin: value });
    }

    pinSwitch.addEventListener('change', function () {
        if (!pinSwitch.checked) return savePin('');
        // PIN serveris atgal negrąžina, todėl atsitiktinius skaitmenis parenka naršyklė ir siunčia kaip savo.
        var digits = pin.maxLength;
        var number = window.crypto.getRandomValues(new Uint32Array(1))[0] % Math.pow(10, digits);
        savePin(String(number).padStart(digits, '0'));
    });

    pin.addEventListener('change', function () { if (pin.value !== '') savePin(pin.value); else controls(); });

    forms.pin.addEventListener('submit', function (event) {
        event.preventDefault();
        if (pin.value !== '' && pin.value !== saved.pin) savePin(pin.value);
    });

    ask.addEventListener('change', function () { save(forms.ask, { ask: ask.value }); });
    forms.ask.addEventListener('submit', function (event) { event.preventDefault(); });

    // Kopijavimo atsakas – lange: puslapio pranešimas liktų po juo.
    root.addEventListener('click', function (event) {
        var button = event.target.closest('[data-share-copy]');
        if (!button) return;
        var field = document.getElementById(button.getAttribute('data-share-copy'));
        var manual = function () {
            field.hidden = false;
            field.focus();
            field.select();
            said.textContent = root.getAttribute('data-manual');
        };

        if (!navigator.clipboard) return manual(); // be https

        navigator.clipboard.writeText(field.value).then(function () { said.textContent = root.getAttribute('data-copied'); }, manual);
    });
})();
