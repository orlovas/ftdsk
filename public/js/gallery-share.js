/*
 * ftdsk: galerijos „Bendrinti“. Telefone atidaro sistemos meniu su pavadinimu ir galerijos adresu; kur meniu nėra arba jis
 * nepavyko, adresas nukopijuojamas. Adresą duoda serveris (be parametrų ir inkaro), ne naršyklės adreso eilutė.
 *
 * Be šio failo mygtukas lieka paslėptas. share.js – kabineto „perduoti klientui“, ne šis mygtukas.
 */
(function () {
    'use strict';

    var button = document.getElementById('gallery-share'), status = document.getElementById('gallery-shared');

    if (!button || !status) return;

    var link = button.dataset;

    function copy() {
        // Nepavykus (senas telefonas, ne HTTPS) rodomas pats adresas, kad jį būtų galima nusirašyti.
        var shown = function () { status.textContent = link.url; };

        if (!navigator.clipboard) return shown();

        navigator.clipboard.writeText(link.url).then(function () { status.textContent = link.copied; }, shown);
    }

    button.addEventListener('click', function () {
        status.textContent = '';

        if (!navigator.share) return copy();

        navigator.share({ title: link.title, url: link.url }).catch(function (error) {
            // AbortError – žmogus pats uždarė meniu; InvalidStateError – meniu jau atidarytas (paspausta du kartus).
            if (error.name !== 'AbortError' && error.name !== 'InvalidStateError') copy();
        });
    });
    button.hidden = false;
})();
