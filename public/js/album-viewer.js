/*
 * ftdsk: nuotraukos peržiūra fotografo albumo ekrane (kompiuteryje): dvigubas paspaudimas arba tarpas.
 * Vartoma tai, kas rodoma tinklelyje (su skyriaus ar svečio filtru); uždarius fokusas grįžta į paskutinę rodytą, o pavartius ji ir pažymima.
 */
(function () {
    'use strict';

    // Ten pat, kur žymėjimas pele (album-select.js).
    function mouse() {
        return document.documentElement.hasAttribute('data-album-mouse');
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('[data-album-grid]');
        var viewer = document.querySelector('[data-album-viewer]');
        if (!form || !viewer || !viewer.showModal) return;

        var image = viewer.querySelector('[data-album-viewer-image]');
        var previous = viewer.querySelector('[data-album-viewer-prev]');
        var next = viewer.querySelector('[data-album-viewer-next]');
        var tiles = [];
        var at = 0;
        var from = 0; // nuo kurios atidaryta

        function show(index) {
            at = Math.max(0, Math.min(tiles.length - 1, index));
            var tile = tiles[at];
            var name = tile.querySelector('.album__file').textContent;

            image.src = tile.dataset.view;
            image.alt = name;
            viewer.querySelector('[data-album-viewer-name]').textContent = name;
            viewer.querySelector('[data-album-viewer-count]').textContent = viewer.dataset.position.replace(':number', at + 1).replace(':count', tiles.length);
            previous.disabled = at === 0;
            next.disabled = at === tiles.length - 1;
        }

        function open(tile) {
            tiles = Array.prototype.slice.call(form.querySelectorAll('.album__tile'));
            from = tiles.indexOf(tile);
            show(from);
            viewer.showModal();
        }

        form.addEventListener('dblclick', function (event) {
            var tile = event.target.closest('.album__tile');
            if (tile && mouse() && event.target.type !== 'checkbox') open(tile);
        });

        form.addEventListener('keydown', function (event) {
            if (event.key !== ' ' || !mouse() || event.target.name !== 'photos[]') return;

            event.preventDefault();
            open(event.target.closest('.album__tile'));
        });
        // Firefox varnelį perjungia atleidžiant tarpą.
        form.addEventListener('keyup', function (event) {
            if (event.key === ' ' && mouse() && event.target.name === 'photos[]') event.preventDefault();
        });

        previous.addEventListener('click', function () { show(at - 1); });
        next.addEventListener('click', function () { show(at + 1); });
        viewer.querySelector('[data-album-viewer-close]').addEventListener('click', function () { viewer.close(); });

        viewer.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') show(at - 1);
            else if (event.key === 'ArrowRight') show(at + 1);
            else if (event.key === ' ') viewer.close();
            else return;

            event.preventDefault();
        });

        viewer.addEventListener('close', function () {
            image.removeAttribute('src');
            var tile = tiles[at];
            var box = tile && tile.querySelector('input');
            if (!box) return;

            // Pavartęs fotografas mato kitą nuotrauką – Delete turi galioti jai, o ne tai, nuo kurios pradėta.
            if (at !== from) {
                tiles.forEach(function (other) { other.querySelector('input').checked = other === tile; });
                box.dispatchEvent(new Event('change', { bubbles: true }));
            }
            box.focus();
            tile.scrollIntoView({ block: 'nearest' });
        });
    });
})();
