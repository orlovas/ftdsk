/*
 * Kabineto meniu siaurame ekrane (app/_nav). Įkeliamas prieš nuorodas, kad jos nemirktelėtų;
 * be JavaScript mygtuko nėra ir meniu lieka išskleistas.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    root.setAttribute('data-menu', '');

    function set(open) {
        var button = document.querySelector('[data-menu-toggle]');
        if (!button) return;

        root.toggleAttribute('data-menu-open', open);
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        button.textContent = open ? button.dataset.close : button.dataset.open;
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-menu-toggle]')) set(!root.hasAttribute('data-menu-open'));
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !root.hasAttribute('data-menu-open')) return;

        set(false);
        document.querySelector('[data-menu-toggle]').focus();
    });

    // Grįžus naršyklės mygtuku „Atgal“, puslapis iš atminties atsidaro su uždarytu meniu.
    // Įprasto įkėlimo pabaigoje neuždaroma: meniu jau galėjo būti atidarytas.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) set(false);
    });
}());
