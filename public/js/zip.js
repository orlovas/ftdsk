/*
 * ftdsk: ZIP puslapis (maketas 2026-12-22). Pažymi dalis, kurias svečias jau pradėjo siųstis, perkelia juodą mygtuką
 * prie kitos ir telefone nukopijuoja puslapio nuorodą.
 *
 * Be šio failo viskas veikia: dalys – paprastos nuorodos, juodą mygtuką duoda serveris. Paspaudimo neatšaukiame,
 * todėl žymė reiškia „pradėta“, o ne „atsisiųsta“: ar failas atėjo, naršyklė puslapiui nepasako.
 * Žymės laikomos pagal dalies ULID, kad išliktų po automatinio atsinaujinimo; perstatyta dalis gauna naują.
 */
(function () {
    'use strict';

    var list = document.getElementById('zip-parts');

    if (!list) return;

    var rows = Array.prototype.slice.call(list.querySelectorAll('[data-part]'));
    // Kai localStorage neprieinamas, žymės gyvena iki puslapio perkrovimo.
    var memory = {};

    function key(row) {
        return 'ftdsk.zip.started.' + row.dataset.part;
    }

    function isStarted(row) {
        try {
            if (window.localStorage.getItem(key(row))) return true;
        } catch (error) { /* privatus režimas ar uždrausta saugykla */ }

        return memory[key(row)] === true;
    }

    function remember(row) {
        memory[key(row)] = true;
        try {
            window.localStorage.setItem(key(row), '1');
        } catch (error) { /* lieka atmintyje */ }
    }

    function render() {
        var taken = false;

        rows.forEach(function (row) {
            var link = row.querySelector('a');

            if (!link) return;

            var started = isStarted(row);
            var lead = !started && !taken;

            taken = taken || lead;
            row.querySelector('[data-started]').hidden = !started;
            link.className = lead ? 'button' : 'link';
            link.textContent = started ? list.dataset.again : list.dataset.download;
        });
    }

    rows.forEach(function (row) {
        var link = row.querySelector('a');

        if (link) {
            link.addEventListener('click', function () {
                remember(row);
                render();
            });
        }
    });
    render();

    var copy = document.getElementById('zip-copy');

    if (!copy) return;

    var status = document.getElementById('zip-copied');
    var done = function (text) {
        copy.hidden = true;
        status.textContent = text;
    };

    copy.hidden = false;
    copy.addEventListener('click', function () {
        // Nepavykus (senas telefonas, ne HTTPS) rodomas pats adresas, kad jį būtų galima nusirašyti.
        var shown = function () { done(copy.dataset.url); };

        if (!navigator.clipboard) return shown();

        navigator.clipboard.writeText(copy.dataset.url).then(function () { done(copy.dataset.copied); }, shown);
    });
})();
