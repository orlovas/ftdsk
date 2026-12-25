/*
 * ftdsk: albumo nustatymų eilutė telefone (app/_album-nav) – dabartinis puslapis matomas iškart, nors eilutė ilgesnė už ekraną.
 * Paleidžiamas iškart po eilutės, prieš pirmą piešimą. Kompiuteryje kolona neslenka į šoną, todėl nieko nekeičia.
 */
(function () {
    'use strict';

    var nav = document.currentScript.previousElementSibling;
    var current = nav && nav.querySelector('[aria-current="page"]');

    if (current) {
        nav.scrollLeft = current.offsetLeft - (nav.clientWidth - current.offsetWidth) / 2;
    }
})();
