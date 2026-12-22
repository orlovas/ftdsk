/*
 * ftdsk: vienos nuotraukos peržiūra pirštu. Braukimas į šoną verčia kadrus; perėjimą daro viewer.js
 * (window.ftdskViewer), be jo šis failas nieko nedaro. Atidarytas lapas ar langas pirštą pasilieka sau.
 */
(function () {
    'use strict';

    var viewer = window.ftdskViewer;
    var frame = document.querySelector('.viewer__frame');
    var configElement = document.getElementById('viewer-config');

    if (!viewer || !frame || !configElement) {
        return;
    }

    // config/ftdsk.php 'viewer'.
    var config = JSON.parse(configElement.textContent);

    var drag = null;

    // Nebaigtas braukimas: kadras grįžta į vietą.
    function release() {
        var dx = drag && drag.axis === 'x' ? drag.dx : 0;

        drag = null;

        if (dx) {
            viewer.slide(parseFloat(frame.style.transform.replace('translateX(', '')) || 0);
        }
    }

    document.addEventListener('touchstart', function (event) {
        var touch = event.touches[0];

        // Antras pirštas, valdiklis, iOS „atgal“ nuo krašto ar naršyklės priartinimas – ne mūsų reikalas.
        if (event.touches.length !== 1 || viewer.busy() || touch.clientX < config.back_edge_px || event.target.closest('a, button')
            || (window.visualViewport && window.visualViewport.scale > 1.01)) {
            release();

            return;
        }

        drag = { x: touch.clientX, y: touch.clientY, dx: 0, axis: null, at: event.timeStamp, lastX: touch.clientX, speed: 0 };
    }, { passive: true });

    document.addEventListener('touchmove', function (event) {
        if (!drag) {
            return;
        }

        var touch = event.touches[0];
        var dx = touch.clientX - drag.x;
        var dy = touch.clientY - drag.y;

        if (!drag.axis) {
            if (Math.abs(dx) < config.drag_slop_px && Math.abs(dy) < config.drag_slop_px) {
                return;
            }

            drag.axis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
        }

        if (drag.axis !== 'x') {
            return;
        }

        event.preventDefault();
        drag.speed = (touch.clientX - drag.lastX) / Math.max(1, event.timeStamp - drag.at);
        drag.lastX = touch.clientX;
        drag.at = event.timeStamp;
        drag.dx = dx;
        frame.classList.add('is-dragging');
        frame.style.transform = 'translateX(' + (viewer.link(dx < 0 ? 'next' : 'prev') ? dx : dx * config.edge_resistance) + 'px)';
    }, { passive: false });

    document.addEventListener('touchend', function (event) {
        if (!drag || drag.axis !== 'x') {
            drag = null;

            return;
        }

        var side = drag.dx < 0 ? 1 : -1;
        var a = viewer.link(side > 0 ? 'next' : 'prev');
        // Greitis skaičiuojamas tik iš ką tik buvusio judesio: sustabdytas pirštas neperverčia.
        var flick = event.timeStamp - drag.at < 100 && drag.speed * side < -config.swipe_speed;

        if (a && (flick || Math.abs(drag.dx) > window.innerWidth * config.swipe_distance)) {
            var from = drag.dx + side * window.innerWidth;

            // Lėtame ryšyje puslapis dar kelyje: kadras tuo metu grįžta į vietą.
            release();
            viewer.go(a.href, from);
        } else {
            release();
        }
    });

    document.addEventListener('touchcancel', release);
    // Puslapis atėjo vidury naujo judesio: jis pradėtas ant seno kadro.
    document.addEventListener('ftdsk:photo-changed', function () { drag = null; });
})();
