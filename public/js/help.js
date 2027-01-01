/*
 * ftdsk pagalba: temos mygtukas vienas (help.css slepia įjungtą temą), todėl paspaudus jis dingsta. Klaviatūros
 * žymeklis perkeliamas ant jo vietoje atsiradusio, kitaip šoktų į puslapio pradžią.
 */
(function () {
    'use strict';

    // Dokumento lygyje – po theme.js mygtuko klausytojo, kai aria-pressed jau pakeistas.
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-theme-choice]') : null;

        if (button) {
            var other = button.parentNode.querySelector('[aria-pressed="false"]');

            if (other) other.focus();
        }
    });
})();
