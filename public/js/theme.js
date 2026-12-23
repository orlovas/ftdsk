/*
 * ftdsk: šviesi arba tamsi tema. Įkeliamas <head> viršuje prieš ftdsk.css ir be defer, kad tema būtų uždėta dar prieš
 * pirmą piešimą. Kol žmogus nieko nepasirinko, tema seka įrenginio nustatymą; pasirinkimas laikomas localStorage.
 *
 * Be šio failo puslapis šviesus, o perjungikliai (partials/theme) lieka paslėpti.
 */
(function () {
    'use strict';

    var KEY = 'ftdsk-theme';
    var device = window.matchMedia('(prefers-color-scheme: dark)');
    // Pasirinkimas, kurio nepavyko įrašyti (privatus režimas, uždrausta ar pilna saugykla): gyvena iki išėjimo iš puslapio.
    var unsaved = null;

    function chosen() {
        if (unsaved !== null) return unsaved;

        try {
            var saved = window.localStorage.getItem(KEY);

            return saved === 'light' || saved === 'dark' ? saved : null;
        } catch (error) {
            return null; // saugykla neprieinama – lieka įrenginio nustatymas
        }
    }

    function apply() {
        var theme = chosen() || (device.matches ? 'dark' : 'light');

        document.documentElement.setAttribute('data-theme', theme);
        document.querySelectorAll('[data-theme-switch]').forEach(function (group) {
            group.querySelectorAll('[data-theme-choice]').forEach(function (button) {
                button.setAttribute('aria-pressed', button.dataset.themeChoice === theme ? 'true' : 'false');
            });
            group.hidden = false;
        });
    }

    function choose(theme) {
        try {
            window.localStorage.setItem(KEY, theme);
            unsaved = null;
        } catch (error) {
            unsaved = theme;
        }

        apply();
    }

    apply();

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-theme-choice]').forEach(function (button) {
            button.addEventListener('click', function () { choose(button.dataset.themeChoice); });
        });
        apply();
    });

    // „Atgal“ grąžina įšaldytą puslapį, o tema galėjo būti pakeista kitame.
    window.addEventListener('pageshow', apply);

    // Senas Safari (iki 14) addEventListener čia neturi: tema ten atsinaujina kitame puslapyje.
    if (device.addEventListener) device.addEventListener('change', apply);
})();
