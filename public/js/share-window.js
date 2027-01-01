/*
 * ftdsk: albumo langas „Bendrinti“ (app/_share-window). Formos siunčiamos į tuos pačius maršrutus, atsakymas – JSON
 * (App\Services\SharePanel). Taisyklės:
 * – savaime išsaugoma tik tai, ką žmogus aiškiai pasirinko: režimas pele ar pirštu, PIN jungiklis, klausimo sąrašas;
 *   rodyklėmis pasirinktas režimas ir įrašyti PIN skaitmenys – tik mygtuku arba Enter;
 * – atsakymas keičia tik savo formą ir tik jei nuo išsiuntimo joje nieko nebeliesta;
 * – uždarius langą, kas neišsaugota, dingsta; nepavykus rodoma ankstesnė reikšmė ir priežastis.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-share]');
    if (!root || !window.fetch) return;

    var forms = {};
    // Kiek kartų žmogus lietė formą: pagal tai atsakymas žino, ar jo dar laukiama.
    var touched = {};
    root.querySelectorAll('[data-share-form]').forEach(function (form) {
        var name = form.getAttribute('data-share-form');
        forms[name] = form;
        touched[name] = 0;
        // Gaudymo fazėje: skaičius padidėja anksčiau, nei žemiau esantys klausytojai siunčia.
        ['input', 'change'].forEach(function (type) { form.addEventListener(type, function () { touched[name]++; }, true); });
    });

    var pin = forms.pin.querySelector('[name="pin"]');
    var pinSwitch = forms.pin.querySelector('[data-share-pin-switch]');
    var pinSave = forms.pin.querySelector('[data-share-pin-save]');
    var ask = forms.ask.querySelector('[name="ask"]');
    var apply = forms.access.querySelector('[data-share-apply]');
    var days = forms.access.querySelector('[name="temporary_days"]');
    var message = root.querySelector('#share-window-message');
    var said = root.querySelector('[data-share-said]');
    // Paskutinė serverio patvirtinta būsena.
    var saved = { mode: checked(), days: days.value, pin: pinSwitch.checked ? pin.value : '', ask: ask.value };
    // Užklausos eina viena po kitos, kad vėlesnis pakeitimas neaplenktų ankstesnio.
    var queue = Promise.resolve();
    var byPointer = false;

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

    function errors(form, found) {
        form.querySelectorAll('[data-share-error]').forEach(function (line) {
            var name = line.getAttribute('data-share-error');
            var text = found && found[name] ? [].concat(found[name])[0] : '';
            line.textContent = text;
            line.hidden = text === '';
            var field = form.querySelector('[name="' + name + '"]');
            if (!field) return;
            if (text === '') field.removeAttribute('aria-invalid');
            else field.setAttribute('aria-invalid', 'true');
        });
    }

    // Formos valdikliai vėl rodo tai, kas išsaugota.
    function reset(name) {
        errors(forms[name], null);
        if (name === 'access') {
            var input = forms.access.querySelector('[name="mode"][value="' + saved.mode + '"]');
            if (input) input.checked = true;
            mode(saved.mode);
            apply.hidden = true;
            forms.access.querySelectorAll('input[type="text"]').forEach(function (field) { field.value = ''; });
            days.value = saved.days;
        } else if (name === 'pin') {
            pin.value = saved.pin;
            pinSwitch.checked = saved.pin !== '';
            pinSave.hidden = true;
        } else {
            ask.value = saved.ask;
        }
    }

    // Visa kita lange ir puslapyje pagal serverio atsakymą.
    function show(data) {
        root.querySelector('[data-share-state]').textContent = data.state;
        all('[data-share-status]').forEach(function (node) { node.textContent = data.status; });
        all('[data-share-head] .album__narrow').forEach(function (node) { node.textContent = data.access + ' · '; });
        row('access', data.access);
        row('ask', data.ask_label);

        var client = data.message !== null && root.getAttribute('data-may-enter') === '1';
        root.querySelector('[data-share-client]').hidden = !client;
        // Iš šio lauko „Nusiųsti klientui“ (album.js) ima tekstą; svečiui neįeinant siunčiamas tik adresas.
        message.value = client ? data.message : '';
        var url = document.getElementById('share-window-url');
        var guest = root.querySelector('[data-share-guest]');
        // „Kaip svečias“ adresą turi tik tada, kai svečias įeitų.
        if (guest && url) client ? guest.setAttribute('href', url.value) : guest.removeAttribute('href');
        var aside = document.getElementById('album-message');
        if (aside && client) aside.value = data.message;
        // Puslapio dalys, kurių neįeinančiam svečiui nėra (nuoroda „kaip svečias“, tekstas klientui).
        all('[data-share-open]').forEach(function (node) { node.hidden = !client; });

        if (data.has_password !== undefined) {
            root.querySelector('[data-share-kept="password"]').hidden = !data.has_password;
            root.querySelector('[data-share-kept="temporary"]').hidden = !data.has_temporary;
            var state = root.querySelector('[data-share-access-state]');
            state.textContent = data.access_state || '';
            state.hidden = !data.access_state;
        }
    }

    // `sent` – kas buvo išsiųsta; pavykus tai tampa išsaugota būsena.
    function save(name, sent) {
        var form = forms[name];
        var body = new FormData(form);
        var at = touched[name];
        var untouched = function () { return touched[name] === at; };
        errors(form, null);
        said.textContent = '';

        queue = queue.then(function () {
            // Ne form.action: PIN formoje tuo vardu yra laukelis.
            return fetch(form.getAttribute('action'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) {
                    if (response.status === 422) {
                        // Neišsaugota, bet pasirinkimas ir įrašyta lieka – kad būtų kur pataisyti.
                        return response.json().then(function (data) {
                            if (!untouched()) return;
                            if (name === 'ask') reset(name);
                            errors(form, data.errors);
                        });
                    }
                    if (!response.ok) throw response.status;

                    return response.json().then(function (data) {
                        Object.keys(sent).forEach(function (key) { saved[key] = sent[key]; });
                        if (data.days !== undefined) saved.days = data.days;
                        if (sent.pin !== undefined) row('pin', sent.pin);
                        show(data);
                        errors(form, null);
                        if (untouched()) reset(name);
                        said.textContent = root.getAttribute('data-saved');
                    });
                })
                .catch(function (status) {
                    if (untouched()) reset(name);
                    errors(form, { form: root.getAttribute(status === 419 || status === 401 ? 'data-expired' : 'data-failed') });
                });
        });
    }

    // Rodyklės radio grupėje irgi kelia „change“ – todėl savaime saugoma tik paspaudus pele ar pirštu.
    forms.access.addEventListener('pointerdown', function () { byPointer = true; });
    forms.access.addEventListener('keydown', function () { byPointer = false; });

    forms.access.addEventListener('change', function (event) {
        if (event.target.name !== 'mode') return;
        var value = event.target.value;
        errors(forms.access, null);
        mode(value);
        // Režimas su slaptažodžiu pakeičiamas tik mygtuku, įvedus slaptažodį.
        var plain = value === 'open' || value === 'closed';
        apply.hidden = !plain || value === saved.mode || byPointer;
        if (plain && byPointer && value !== saved.mode) save('access', { mode: value });
        byPointer = false;
    });

    forms.access.addEventListener('submit', function (event) {
        event.preventDefault();
        save('access', { mode: checked() });
    });

    function savePin(value) {
        forms.pin.querySelector('[name="action"]').value = value === '' ? 'off' : 'save';
        pin.value = value;
        pinSave.hidden = true;
        save('pin', { pin: value });
    }

    pinSwitch.addEventListener('change', function () {
        if (!pinSwitch.checked) return savePin('');
        // PIN serveris atgal negrąžina, todėl atsitiktinius skaitmenis parenka naršyklė ir siunčia kaip savo.
        var digits = pin.maxLength;
        var number = window.crypto.getRandomValues(new Uint32Array(1))[0] % Math.pow(10, digits);
        savePin(String(number).padStart(digits, '0'));
    });

    pin.addEventListener('input', function () { pinSave.hidden = pin.value === saved.pin; });

    forms.pin.addEventListener('submit', function (event) {
        event.preventDefault();
        if (pin.value === '') return reset('pin');
        if (pin.value !== saved.pin) savePin(pin.value);
    });

    ask.addEventListener('change', function () { save('ask', { ask: ask.value }); });
    forms.ask.addEventListener('submit', function (event) { event.preventDefault(); });

    // Uždarius langą neišsaugotas pasirinkimas neturi likti – kitą kartą atrodytų kaip galiojantis.
    root.closest('[popover]').addEventListener('toggle', function (event) {
        if (event.newState !== 'closed') return;
        Object.keys(forms).forEach(reset);
        said.textContent = '';
    });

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
