/*
 * ftdsk: fotografo albumo ekranas (app/photos). Kopijavimas, plytelių dydis, failų vardai ir suskleidžiama
 * nustatymų kolona. Įkeliamas <head> be defer: tai, ką fotografas pasirinko, uždedama dar prieš pirmą piešimą.
 *
 * Be šio failo puslapis veikia: mygtukai, kuriems reikia JS, lieka paslėpti (data-album-js), o tekstą ir vardus
 * galima išskleisti ir pažymėti ranka.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var KEYS = { row: 'ftdsk-album-row', files: 'ftdsk-album-files', panel: 'ftdsk-album-panel' };

    function read(name) {
        try {
            return window.localStorage.getItem(KEYS[name]);
        } catch (error) {
            return null; // saugykla neprieinama – lieka numatytasis vaizdas
        }
    }

    function write(name, value) {
        try {
            window.localStorage.setItem(KEYS[name], value);
        } catch (error) {
            // Privatus režimas ar pilna saugykla: pasirinkimas galioja iki išėjimo iš puslapio.
        }
    }

    function row(value) {
        if (/^\d+$/.test(value)) root.style.setProperty('--album-row-chosen', value + 'px');
    }

    function files(shown) {
        root.toggleAttribute('data-album-no-files', !shown);
    }

    function collapsed(yes) {
        root.toggleAttribute('data-album-collapsed', yes);
    }

    root.setAttribute('data-album-ready', '');
    // Telefone „Nusiųsti klientui“ atidaro sistemos meniu; kur jo nėra, toje vietoje lieka „Kopijuoti nuorodą“.
    if (navigator.share) root.setAttribute('data-album-share', '');
    // Langai iš apačios ir peržiūra – tik kur naršyklė moka <dialog>.
    if (window.HTMLDialogElement) root.setAttribute('data-album-dialogs', '');
    row(read('row') || '');
    files(read('files') !== 'off');
    collapsed(read('panel') === 'collapsed');

    document.addEventListener('DOMContentLoaded', function () {
        sizes();
        names();
        panel();
        copying();
        sheet();
        showCurrent();
    });

    function sizes() {
        var slider = document.querySelector('[data-album-size]');
        if (!slider) return;

        // Naršyklė pati įspraudžia įsimintą dydį į ribas, jei jos nuo tada pasikeitė.
        var saved = read('row');
        if (saved !== null) slider.value = saved;
        row(slider.value);

        slider.addEventListener('input', function () {
            row(slider.value);
            write('row', slider.value);
        });
    }

    function names() {
        var box = document.querySelector('[data-album-files]');
        if (!box) return;

        box.checked = read('files') !== 'off';
        box.addEventListener('change', function () {
            files(box.checked);
            write('files', box.checked ? 'on' : 'off');
        });
    }

    function panel() {
        var button = document.querySelector('[data-album-toggle]');
        if (!button) return;

        function show() {
            button.setAttribute('aria-expanded', root.hasAttribute('data-album-collapsed') ? 'false' : 'true');
        }

        show();
        button.addEventListener('click', function () {
            collapsed(!root.hasAttribute('data-album-collapsed'));
            write('panel', root.hasAttribute('data-album-collapsed') ? 'collapsed' : 'open');
            show();
        });
    }

    // Pranešimas apačioje. Kai nukopijuoti nepavyksta, jame lieka tekstas – pažymėtas, kad būtų galima nukopijuoti ranka.
    function copying() {
        var notice = document.querySelector('[data-album-notice]');
        if (!notice) return;

        var message = notice.querySelector('[data-album-said]');
        var manual = notice.querySelector('textarea');
        var button = notice.querySelector('[data-album-action]');
        var timer = null;
        var offer = null; // nepanaudotas pasiūlymas su mygtuku: { text, options, until }

        // Uždarius kitą pranešimą, dar galiojantis pasiūlymas grįžta.
        function close() {
            window.clearTimeout(timer);
            button.hidden = true;
            manual.hidden = true;
            notice.setAttribute('data-idle', '');
            message.textContent = '';
            if (!offer) return;

            var left = offer.until - Date.now();
            if (left > 100) return present(left);
            var gone = offer.options.gone;
            offer = null;
            if (gone) gone();
        }

        function present(left) {
            notice.removeAttribute('data-idle');
            message.textContent = offer.text;
            button.textContent = offer.options.action;
            button.hidden = false;
            timer = window.setTimeout(close, left);
        }

        // false – pasiūlymo nėra. run() grąžina false, kai dar negali: tada pasiūlymas lieka.
        function take() {
            if (!offer || offer.until <= Date.now()) return false;

            if (offer.options.run() !== false) {
                offer = null;
                close();
            }

            return true;
        }

        button.addEventListener('click', take);

        // options: seconds, action (mygtuko tekstas), run (paspaudus), gone (pasibaigus nepanaudotam).
        function say(text, field, options) {
            options = options || {};
            var lasts = (options.seconds || Number(notice.dataset.seconds)) * 1000;
            window.clearTimeout(timer);
            button.hidden = true;
            manual.hidden = field === null;

            if (options.action) {
                // Naujas pasiūlymas pakeičia ankstesnį – ankstesnio „gone“ nebereikia.
                offer = { text: text, options: options, until: Date.now() + lasts };

                return present(lasts);
            }

            notice.removeAttribute('data-idle');
            message.textContent = text;

            if (field === null) {
                timer = window.setTimeout(close, lasts);
            } else {
                manual.value = field;
                manual.focus();
                manual.select();
            }
        }

        // Tekstas kopijavimui ranka lieka, kol paspaudžiama šalia arba Esc: perėjus į kitą skirtuką jis nedingsta.
        // Pranešimo su mygtuku Esc neuždaro: tinklelyje jis nuima žymėjimą, o „Atkurti“ turi likti visą laiką.
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && button.hidden) close();
        });
        document.addEventListener('pointerdown', function (event) {
            if (!manual.hidden && !notice.contains(event.target)) close();
        });

        // Tas pats pranešimas ir album-select.js veiksmams.
        window.ftdskAlbumNotice = function (text, options) { say(text, null, options); };
        window.ftdskAlbumUndo = take;

        var send = document.querySelector('[data-album-send]');
        if (send && navigator.share) {
            send.addEventListener('click', function () {
                // Lange „Bendrinti“ tekstas visada toks, koks išsaugota prieiga; kolonoje – iš puslapio įkėlimo.
                var client = document.getElementById('share-window-message') || document.getElementById('album-message');
                var text = (client && client.value) || document.getElementById('album-url').value;

                navigator.share({ text: text }).catch(function (error) {
                    // Atšaukė pats arba meniu jau atidarytas (dvigubas palietimas) – tylim; kitaip kopijuojama ranka.
                    if (error.name !== 'AbortError' && error.name !== 'InvalidStateError') say(notice.dataset.manual, text);
                });
            });
        }

        document.querySelectorAll('[data-album-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var source = document.getElementById(button.dataset.albumCopy);
                var text = source.value === undefined ? source.textContent : source.value;
                var failed = function () { say(notice.dataset.manual, text); };

                if (!navigator.clipboard) return failed(); // be https

                navigator.clipboard.writeText(text).then(function () { say(button.dataset.done, null); }, failed);
            });
        });
    }

    // Telefone „Nustatymai“ – apatinis langas. Į jį perkeliama ta pati kolona (be antros kopijos) ir pranešimas,
    // kuris kitaip liktų po langu.
    function sheet() {
        var dialog = document.querySelector('[data-album-sheet]');
        var open = document.querySelector('[data-album-sheet-open]');
        if (!dialog || !open || !dialog.showModal) return;

        var moved = ['.album__settings', '[data-album-notice]'].map(function (selector) {
            var node = document.querySelector(selector);
            var home = document.createComment('');
            node.before(home);

            return { node: node, home: home };
        });

        open.addEventListener('click', function () {
            moved.forEach(function (part) { dialog.append(part.node); });
            dialog.showModal();
        });
        dialog.addEventListener('close', function () {
            moved.forEach(function (part) { part.home.after(part.node); });
        });
        // Paspaudus šalia lango (pats dialog) arba „Uždaryti“.
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog || event.target.closest('[data-album-sheet-close]')) dialog.close();
        });
        var wide = window.matchMedia('(min-width: 1000px)');
        if (wide.addEventListener) wide.addEventListener('change', function () { if (wide.matches && dialog.open) dialog.close(); });
    }

    // Telefone skyriai ir svečiai – viena slenkanti eilutė: pasirinktas turi būti matomas.
    function showCurrent() {
        var current = document.querySelector('.album__sections [aria-current="page"]');
        if (!current) return;

        var strip = current.parentElement;
        var overflow = current.getBoundingClientRect().right - strip.getBoundingClientRect().right;
        if (overflow > 0) strip.scrollLeft += overflow + current.offsetWidth / 2;
    }
})();
