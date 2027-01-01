/*
 * ftdsk: paieška albumų sąraše viršutinėje eilutėje (app/_nav). Filtruoja naršyklėje; Enter atidaro pirmą rastą.
 */
(function () {
    'use strict';

    // „egle“ randa „Eglė“: be didžiųjų raidžių ir diakritinių ženklų.
    function plain(text) {
        return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
    }

    function rows(field) {
        return field.closest('.pop').querySelectorAll('[data-album-row]');
    }

    document.addEventListener('input', function (event) {
        var field = event.target.closest('[data-album-search]');
        if (!field) return;

        var wanted = plain(field.value);
        var found = 0;
        rows(field).forEach(function (row) {
            row.hidden = plain(row.dataset.albumRow).indexOf(wanted) < 0;
            if (!row.hidden) found++;
        });
        field.closest('.pop').querySelector('[data-album-none]').hidden = found > 0;
    });

    document.addEventListener('keydown', function (event) {
        var field = event.target.closest('[data-album-search]');
        if (!field || event.key !== 'Enter') return;

        event.preventDefault();
        var first = Array.prototype.find.call(rows(field), function (row) { return !row.hidden; });
        if (first) first.click();
    });
}());
