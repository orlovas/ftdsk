/*
 * ftdsk: profilio „Kopijuoti“ prie rekomendacijos nuorodos. Nepavykus (ne HTTPS, naršyklė atsisako) adresas pažymimas,
 * kad fotografas nukopijuotų pats. Be šio failo mygtukas lieka paslėptas, adresą vis tiek matyti laukelyje.
 */
(function () {
    'use strict';

    var button = document.getElementById('referral-copy'),
        field = document.getElementById('referral-url'),
        status = document.getElementById('referral-copied');

    if (!button || !field || !status) return;

    function manual() {
        field.focus();
        field.select();
        status.textContent = button.dataset.manual;
    }

    button.addEventListener('click', function () {
        status.textContent = '';

        if (!navigator.clipboard) return manual();

        navigator.clipboard.writeText(field.value).then(function () { status.textContent = button.dataset.copied; }, manual);
    });
    button.hidden = false;
})();
