/*
 * ftdsk: nuotraukų žymėjimas pele ir klaviatūra fotografo albumo ekrane (kompiuteryje).
 *
 * Pažymėjimas – tie patys formos varneliai photos[], todėl trynimo forma apačioje veikia ir su šiuo failu, ir be jo.
 */
(function () {
    'use strict';

    var CORNER = 38;
    var desktop = window.matchMedia('(min-width: 1000px)');

    document.addEventListener('DOMContentLoaded', function () {
        var form = document.querySelector('[data-album-grid]');
        var bar = document.querySelector('[data-album-selection]');
        if (!form || !bar) return;

        var anchor = null;

        document.documentElement.setAttribute('data-album-select', '');

        function boxes() {
            return Array.prototype.slice.call(form.querySelectorAll('input[name="photos[]"]'));
        }

        function chosen() {
            return boxes().filter(function (box) { return box.checked; });
        }

        function show() {
            var count = chosen().length;
            // Telefone varneliai lieka formai su patvirtinimu – juostos ten nėra.
            bar.hidden = !desktop.matches || count === 0;
            bar.querySelector('[data-album-count]').textContent = bar.dataset.count.replace(':count', count);
        }

        function only(box) {
            boxes().forEach(function (other) { other.checked = other === box; });
        }

        function range(box) {
            var all = boxes();
            var from = all.indexOf(anchor);
            var to = all.indexOf(box);
            if (from < 0) from = to;
            all.forEach(function (other, i) { other.checked = i >= Math.min(from, to) && i <= Math.max(from, to); });
        }

        form.addEventListener('click', function (event) {
            var tile = event.target.closest('.album__tile');
            if (!tile || !desktop.matches) return;

            var box = tile.querySelector('input');
            var frame = tile.querySelector('.album__frame').getBoundingClientRect();
            // Paspaudus patį varnelį naršyklė jį jau perjungė.
            var native = event.target === box;
            var corner = event.clientX - frame.left < CORNER && event.clientY - frame.top < CORNER;
            if (!native) event.preventDefault();

            if (event.shiftKey) {
                range(box);
            } else {
                if (!native) {
                    if (corner || event.metaKey || event.ctrlKey) {
                        box.checked = !box.checked;
                    } else {
                        var alone = box.checked && chosen().length === 1;
                        only(box);
                        if (alone) box.checked = false;
                    }
                }
                anchor = box;
            }

            box.focus({ preventScroll: true });
            show();
        });

        form.addEventListener('change', show);
        if (desktop.addEventListener) desktop.addEventListener('change', show);

        // Aukštyn ir žemyn – artimiausias pagal vietą ekrane, o ne pagal eilės numerį.
        function neighbour(box, key) {
            var all = boxes();
            var at = all.indexOf(box);
            if (key === 'ArrowLeft') return all[at - 1];
            if (key === 'ArrowRight') return all[at + 1];

            var centre = function (other) {
                var r = other.closest('.album__frame').getBoundingClientRect();

                return { x: r.left + r.width / 2, y: r.top };
            };
            var here = centre(box);
            var sign = key === 'ArrowDown' ? 1 : -1;
            var best = null;
            var distance = null;

            for (var i = at + sign; all[i]; i += sign) {
                var there = centre(all[i]);
                if ((there.y - here.y) * sign <= 1) continue; // ta pati eilė
                if (best !== null && Math.abs(there.y - distance.y) > 1) break; // jau dar tolesnė eilė
                if (distance === null || Math.abs(there.x - here.x) < Math.abs(distance.x - here.x)) {
                    best = all[i];
                    distance = there;
                }
            }

            return best;
        }

        form.addEventListener('keydown', function (event) {
            var box = event.target;
            if (!desktop.matches || box.name !== 'photos[]' || document.querySelector('dialog[open]')) return;

            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'a') {
                boxes().forEach(function (other) { other.checked = true; });
            } else if (event.key === 'Enter') {
                box.checked = !box.checked;
                anchor = box;
            } else if (event.key === 'Escape') {
                boxes().forEach(function (other) { other.checked = false; });
            } else if (/^Arrow/.test(event.key)) {
                var next = neighbour(box, event.key);
                if (next) {
                    only(next);
                    anchor = next;
                    next.focus();
                    next.closest('.grid__item').scrollIntoView({ block: 'nearest' });
                }
            } else {
                return;
            }

            event.preventDefault();
            show();
        });

        bar.querySelector('[data-album-clear]').addEventListener('click', function () {
            boxes().forEach(function (other) { other.checked = false; });
            show();
        });
    });
})();
