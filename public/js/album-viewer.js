/*
 * ftdsk: nuotraukos peržiūra fotografo albumo ekrane: telefone palietus, kompiuteryje dvigubu paspaudimu arba tarpu.
 * Vartoma tai, kas rodoma tinklelyje (su skyriaus ar svečio filtru); uždarius fokusas grįžta į paskutinę rodytą,
 * o kompiuteryje pavartius ji ir pažymima – nebent buvo pažymėtos kelios.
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
        var spaced = false; // uždaryta tarpu: jo atleidimas nebeturi nieko spausti

        function show(index) {
            at = Math.max(0, Math.min(tiles.length - 1, index));
            var tile = tiles[at];
            var name = tile.querySelector('.album__file').textContent;

            image.src = tile.dataset.view;
            image.alt = name;
            viewer.querySelector('[data-album-viewer-name]').textContent = name;
            viewer.querySelector('[data-album-viewer-count]').textContent = viewer.dataset.position.replace(':number', at + 1).replace(':count', tiles.length);
            var focused = document.activeElement;
            previous.disabled = at === 0;
            next.disabled = at === tiles.length - 1;
            // Išjungtas mygtukas netenka fokuso, o su juo dingtų ir klavišai: fokusą perima pats langas.
            if (viewer.open && (focused === previous || focused === next) && focused.disabled) viewer.focus();
        }

        function open(tile) {
            if (form.hasAttribute('data-busy')) return;
            tiles = Array.prototype.slice.call(form.querySelectorAll('.album__tile'));
            from = tiles.indexOf(tile);
            show(from);
            viewer.showModal();
        }

        // Telefone be režimo „Žymėti“ palietimas atidaro nuotrauką, o ne varnelį.
        var narrow = window.matchMedia('(max-width: 999.98px)');
        form.addEventListener('click', function (event) {
            var tile = event.target.closest('.album__tile');
            var root = document.documentElement;
            if (!tile || !narrow.matches || !root.hasAttribute('data-album-select') || root.hasAttribute('data-album-selecting')) return;

            event.preventDefault();
            open(tile);
        });

        form.addEventListener('dblclick', function (event) {
            var tile = event.target.closest('.album__tile');
            if (!tile || !mouse() || event.target.type === 'checkbox' || event.shiftKey || event.ctrlKey || event.metaKey) return;

            // Pirmas paspaudimas vienintelę pažymėtą nuima – atidaryta nuotrauka turi likti pažymėta.
            var box = tile.querySelector('input');
            if (!box.checked) {
                box.checked = true;
                box.dispatchEvent(new Event('change', { bubbles: true }));
            }
            open(tile);
        });

        form.addEventListener('keydown', function (event) {
            if (event.key !== ' ' || !mouse() || event.target.name !== 'photos[]') return;

            event.preventDefault();
            open(event.target.closest('.album__tile'));
        });
        // Firefox varnelį perjungia atleidžiant tarpą.
        form.addEventListener('keyup', function (event) {
            if (event.key === ' ' && (mouse() || spaced) && event.target.name === 'photos[]') event.preventDefault();
            spaced = false;
        });

        previous.addEventListener('click', function () { show(at - 1); });
        next.addEventListener('click', function () { show(at + 1); });
        viewer.querySelector('[data-album-viewer-close]').addEventListener('click', function () { viewer.close(); });

        viewer.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowLeft') show(at - 1);
            else if (event.key === 'ArrowRight') show(at + 1);
            else if (event.key === ' ') {
                spaced = true;
                viewer.close();
            }
            else return;

            event.preventDefault();
        });

        viewer.addEventListener('close', function () {
            image.removeAttribute('src');
            var tile = tiles[at];
            var box = tile && tile.querySelector('input');
            if (!box) return;

            // Pavartęs fotografas mato kitą nuotrauką – Delete turi galioti jai, o ne tai, nuo kurios pradėta.
            // Kelių pažymėtų vartymas nenuima.
            if (mouse() && at !== from && form.querySelectorAll('input[name="photos[]"]:checked').length < 2) {
                tiles.forEach(function (other) { other.querySelector('input').checked = other === tile; });
                box.dispatchEvent(new Event('change', { bubbles: true }));
            }
            box.focus();
            tile.scrollIntoView({ block: 'nearest' });
        });
    });
})();
