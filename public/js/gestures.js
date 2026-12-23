/*
 * ftdsk: vienos nuotraukos peržiūra pirštu. Braukimas į šoną verčia kadrus (perėjimą daro viewer.js,
 * window.ftdskViewer), žemyn – grąžina į tinklelį; bakstelėjimas slepia ir rodo valdiklius, dvigubas pažymi širdelę
 * (niekada nenuima), du pirštai priartina. Atidarytas lapas ar langas pirštą pasilieka sau.
 */
(function () {
    'use strict';

    var viewer = window.ftdskViewer;
    var chrome = document.querySelector('.viewer__chrome');
    var frame = document.querySelector('.viewer__frame');
    var configElement = document.getElementById('viewer-config');

    if (!viewer || !chrome || !frame || !configElement) {
        return;
    }

    // config/ftdsk.php 'viewer'.
    var config = JSON.parse(configElement.textContent);

    var drag = null;
    var pinch = null;
    var zoom = { s: 1, x: 0, y: 0 };
    var lastTap = null;
    var tapTimer = null;

    // Naršyklė jau priartino puslapį (pvz., iOS – adreso lauke): pirštai lieka jai, kad būtų galima atitraukti.
    function zoomedByBrowser() {
        return !!window.visualViewport && window.visualViewport.scale > 1.01;
    }

    function ownTouches() {
        frame.classList.toggle('viewer__frame--gestures', !zoomedByBrowser());
    }

    // Priartinami patys vaizdai: kadro rėmas juos apkerpa, o braukiant juda jis.
    function draw() {
        var transform = zoom.s > 1 ? 'translate(' + zoom.x + 'px, ' + zoom.y + 'px) scale(' + zoom.s + ')' : '';

        Array.prototype.forEach.call(frame.querySelectorAll('img'), function (img) { img.style.transform = transform; });
    }

    // Priartinto kadro negalima nutempti toliau nei jo kraštas.
    function clamp() {
        var image = frame.querySelector('.viewer__image');
        var mx = Math.max(0, (image.offsetWidth * zoom.s - frame.offsetWidth) / 2);
        var my = Math.max(0, (image.offsetHeight * zoom.s - frame.offsetHeight) / 2);

        zoom.x = Math.min(mx, Math.max(-mx, zoom.x));
        zoom.y = Math.min(my, Math.max(-my, zoom.y));
    }

    // Nebaigtas judesys: kadras grįžta į vietą (priartinimas lieka).
    function release() {
        drag = null;
        frame.classList.remove('is-dragging');
        frame.style.transform = '';
    }

    function forgetTap() {
        window.clearTimeout(tapTimer);
        lastTap = null;
    }

    function reset() {
        zoom = { s: 1, x: 0, y: 0 };
        pinch = null;
        release();
        draw();
    }

    // Du pirštai: atstumas ir vidurys tarp jų, skaičiuojant nuo kadro centro.
    function fingers(touches) {
        var a = touches[0];
        var b = touches[1];

        return {
            d: Math.max(1, Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY)),
            x: (a.clientX + b.clientX) / 2 - frame.offsetLeft - frame.offsetWidth / 2,
            y: (a.clientY + b.clientY) / 2 - frame.offsetTop - frame.offsetHeight / 2,
        };
    }

    // Dvigubas bakstelėjimas tik pažymi: pažymėta lieka pažymėta, uždarame sąraše nieko nevyksta.
    function love(x, y) {
        var heart = chrome.querySelector('.viewer__mark .heart');

        if (!heart || heart.hidden || heart.disabled) {
            return;
        }

        if (heart.getAttribute('aria-pressed') !== 'true') {
            heart.click();
        }

        // Žyma neuždėta: favorites.js klausia adreso arba sąrašas pilnas.
        if (heart.getAttribute('aria-pressed') !== 'true') {
            return;
        }

        var burst = document.createElement('span');

        burst.className = 'viewer__burst';
        burst.style.left = x + 'px';
        burst.style.top = y + 'px';
        burst.style.animationDuration = config.burst_ms + 'ms';
        burst.appendChild(heart.querySelector('svg').cloneNode(true));
        document.body.appendChild(burst);
        window.setTimeout(function () { burst.parentNode.removeChild(burst); }, config.burst_ms);
    }

    // Žymėjimo klaida: ją rodanti juosta turi būti matoma.
    var bar = document.getElementById('favorites-bar');

    function toggleControls() {
        if (!viewer.busy() && !(bar && !bar.hidden)) {
            chrome.classList.toggle('viewer__chrome--bare');
        }
    }

    function tap(x, y, at) {
        if (lastTap && at - lastTap.at < config.double_tap_ms
            && Math.hypot(x - lastTap.x, y - lastTap.y) < config.double_tap_px) {
            forgetTap();
            love(x, y);

            return;
        }

        lastTap = { x: x, y: y, at: at };
        tapTimer = window.setTimeout(toggleControls, config.double_tap_ms);
    }

    document.addEventListener('touchstart', function (event) {
        var touch = event.touches[0];

        // Laukiantis bakstelėjimas neslepia valdiklių, kol pirštas vėl daro kažką kita.
        window.clearTimeout(tapTimer);

        // Valdiklis ar atidarytas langas – ne mūsų reikalas.
        if (viewer.busy() || event.target.closest('a, button') || zoomedByBrowser()) {
            forgetTap();
            release();

            return;
        }

        if (event.touches.length === 2) {
            forgetTap();
            release();
            pinch = { from: fingers(event.touches), s: zoom.s, x: zoom.x, y: zoom.y };

            return;
        }

        if (event.touches.length !== 1) {
            release();

            return;
        }

        // Nuo kairio krašto – iOS „atgal“: tempti negalima, bakstelėti galima.
        drag = {
            x: touch.clientX, y: touch.clientY, dx: 0, dy: 0, axis: null, start: event.timeStamp,
            edge: touch.clientX < config.back_edge_px,
            at: event.timeStamp, lastX: touch.clientX, speed: 0, from: { x: zoom.x, y: zoom.y },
        };
    }, { passive: true });

    document.addEventListener('touchmove', function (event) {
        if (pinch && event.touches.length >= 2) {
            var now = fingers(event.touches);

            event.preventDefault();
            zoom.s = Math.min(config.max_zoom, Math.max(1, pinch.s * now.d / pinch.from.d));
            // Kas buvo po pirštų viduriu, ten ir lieka.
            zoom.x = now.x - (pinch.from.x - pinch.x) * zoom.s / pinch.s;
            zoom.y = now.y - (pinch.from.y - pinch.y) * zoom.s / pinch.s;
            clamp();
            draw();

            return;
        }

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

            // Tai jau ne bakstelėjimas.
            lastTap = null;

            if (drag.edge) {
                drag = null;

                return;
            }

            drag.axis = zoom.s > 1 ? 'pan' : (Math.abs(dx) > Math.abs(dy) ? 'x' : 'y');
        }

        event.preventDefault();

        if (drag.axis === 'pan') {
            zoom.x = drag.from.x + dx;
            zoom.y = drag.from.y + dy;
            clamp();
            draw();

            return;
        }

        if (drag.axis === 'y') {
            drag.dy = Math.max(0, dy);
            frame.classList.add('is-dragging');
            frame.style.transform = 'translateY(' + drag.dy + 'px)';

            return;
        }

        drag.speed = (touch.clientX - drag.lastX) / Math.max(1, event.timeStamp - drag.at);
        drag.lastX = touch.clientX;
        drag.at = event.timeStamp;
        drag.dx = dx;
        frame.classList.add('is-dragging');
        frame.style.transform = 'translateX(' + (viewer.link(dx < 0 ? 'next' : 'prev') ? dx : dx * config.edge_resistance) + 'px)';
    }, { passive: false });

    document.addEventListener('touchend', function (event) {
        if (pinch) {
            if (event.touches.length < 2) {
                pinch = null;

                if (zoom.s < 1.05) {
                    reset();
                }
            }

            return;
        }

        if (!drag) {
            return;
        }

        if (!drag.axis && event.timeStamp - drag.start < config.tap_ms) {
            var at = drag;
            drag = null;

            // Kitaip naršyklės „click“ po dvigubo bakstelėjimo pataikytų į ką tik atsivėrusį el. pašto langą.
            if (event.cancelable) {
                event.preventDefault();
            }

            tap(at.x, at.y, event.timeStamp);

            return;
        }

        if (drag.axis === 'y' && drag.dy > config.down_px) {
            drag = null;
            window.location.assign(chrome.querySelector('.viewer__back').href);

            return;
        }

        if (drag.axis !== 'x') {
            release();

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
    }, { passive: false });

    document.addEventListener('touchcancel', function () {
        pinch = null;
        release();
    });

    // Širdelės judesys: favorites.js jau pakeitė būseną (jo klausytojas registruotas anksčiau).
    document.addEventListener('click', function (event) {
        var heart = event.target.closest ? event.target.closest('.viewer__mark .heart') : null;

        if (heart && heart.animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            heart.querySelector('svg').animate(
                [{ transform: 'scale(0.82)' }, { transform: 'scale(1)' }],
                heart.getAttribute('aria-pressed') === 'true' ? 160 : 120
            );
        }
    });

    if (bar && window.MutationObserver) {
        new window.MutationObserver(function () {
            if (!bar.hidden) {
                chrome.classList.remove('viewer__chrome--bare');
            }
        }).observe(bar, { attributes: true, attributeFilter: ['hidden'] });
    }

    // Puslapis atėjo vidury judesio ar priartinus: visa tai liko senam kadrui.
    document.addEventListener('ftdsk:photo-changed', function () {
        forgetTap();
        reset();
    });

    // Telefono naršyklė „resize“ praneša ir slėpdama savo juostas: priartinimas nutrūksta tik pasisukus.
    var width = window.innerWidth;

    window.addEventListener('resize', function () {
        if (window.innerWidth !== width) {
            width = window.innerWidth;
            reset();
        }
    });
    // Grįžus naršyklės „atgal“, puslapis iš atminties neturi likti nutemptas.
    window.addEventListener('pageshow', reset);

    ownTouches();

    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', ownTouches);
    }
})();
