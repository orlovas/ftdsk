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

    if (!viewer || !chrome || !frame) {
        return;
    }

    // Kiek pločio ar kokiu greičiu (px/ms) reikia perversti, pasipriešinimas krašte, iOS „atgal“ juosta nuo krašto
    // ir nuo kiek px aišku, į kurią pusę pirštas juda.
    var DISTANCE = 0.22;
    var SPEED = 0.45;
    var RESISTANCE = 0.25;
    var EDGE = 24;
    var SLOP = 8;
    // Kiek px žemyn grąžina į tinklelį; kiek ilgai pirštas laikomas, kad tai dar būtų bakstelėjimas; per kiek ms ir
    // px du bakstelėjimai yra vienas dvigubas; didžiausias priartinimas; kiek ms matoma širdelė po piršto.
    var DOWN = 100;
    var TAP_MS = 500;
    var DOUBLE_MS = 320;
    var DOUBLE_PX = 40;
    var MAX_ZOOM = 4;
    var BURST_MS = 420;

    var drag = null;
    var pinch = null;
    var zoom = { s: 1, x: 0, y: 0 };
    var lastTap = null;
    var tapTimer = null;

    function draw() {
        frame.style.transform = zoom.s > 1 ? 'translate(' + zoom.x + 'px, ' + zoom.y + 'px) scale(' + zoom.s + ')' : '';
    }

    // Priartinto kadro negalima nutempti toliau nei jo kraštas.
    function clamp() {
        var image = frame.querySelector('.viewer__image');
        var mx = Math.max(0, (image.offsetWidth * zoom.s - frame.offsetWidth) / 2);
        var my = Math.max(0, (image.offsetHeight * zoom.s - frame.offsetHeight) / 2);

        zoom.x = Math.min(mx, Math.max(-mx, zoom.x));
        zoom.y = Math.min(my, Math.max(-my, zoom.y));
    }

    // Nebaigtas judesys: kadras grįžta į vietą (arba lieka priartintas).
    function release() {
        drag = null;
        frame.classList.remove('is-dragging');
        draw();
    }

    function reset() {
        zoom = { s: 1, x: 0, y: 0 };
        pinch = null;
        release();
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

    function forgetTap() {
        window.clearTimeout(tapTimer);
        lastTap = null;
    }

    // Dvigubas bakstelėjimas tik pažymi: pažymėta lieka pažymėta, uždarame sąraše nieko nevyksta.
    function love(x, y) {
        var heart = chrome.querySelector('.viewer__mark .heart');

        if (!heart || heart.hidden || heart.disabled) {
            return;
        }

        var burst = document.createElement('span');

        burst.className = 'viewer__burst';
        burst.style.left = x + 'px';
        burst.style.top = y + 'px';
        burst.appendChild(heart.querySelector('svg').cloneNode(true));
        document.body.appendChild(burst);
        window.setTimeout(function () { burst.parentNode.removeChild(burst); }, BURST_MS);

        if (heart.getAttribute('aria-pressed') !== 'true') {
            heart.click();
        }
    }

    function tap(x, y, at) {
        if (lastTap && at - lastTap.at < DOUBLE_MS && Math.hypot(x - lastTap.x, y - lastTap.y) < DOUBLE_PX) {
            forgetTap();
            love(x, y);

            return;
        }

        lastTap = { x: x, y: y, at: at };
        window.clearTimeout(tapTimer);
        tapTimer = window.setTimeout(function () { chrome.classList.toggle('viewer__chrome--bare'); }, DOUBLE_MS);
    }

    document.addEventListener('touchstart', function (event) {
        var touch = event.touches[0];

        // Valdiklis ar atidarytas langas – ne mūsų reikalas.
        if (viewer.busy() || event.target.closest('a, button')) {
            release();

            return;
        }

        if (event.touches.length === 2) {
            forgetTap();
            release();
            pinch = { from: fingers(event.touches), s: zoom.s, x: zoom.x, y: zoom.y };

            return;
        }

        // iOS „atgal“ nuo krašto ar naršyklės priartinimas.
        if (event.touches.length !== 1 || touch.clientX < EDGE
            || (window.visualViewport && window.visualViewport.scale > 1.01)) {
            release();

            return;
        }

        drag = {
            x: touch.clientX, y: touch.clientY, dx: 0, dy: 0, axis: null, start: event.timeStamp,
            at: event.timeStamp, lastX: touch.clientX, speed: 0, from: { x: zoom.x, y: zoom.y },
        };
    }, { passive: true });

    document.addEventListener('touchmove', function (event) {
        if (pinch && event.touches.length >= 2) {
            var now = fingers(event.touches);

            event.preventDefault();
            zoom.s = Math.min(MAX_ZOOM, Math.max(1, pinch.s * now.d / pinch.from.d));
            // Kas buvo po pirštų viduriu, ten ir lieka.
            zoom.x = now.x - (pinch.from.x - pinch.x) * zoom.s / pinch.s;
            zoom.y = now.y - (pinch.from.y - pinch.y) * zoom.s / pinch.s;
            clamp();
            frame.classList.add('is-dragging');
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
            if (Math.abs(dx) < SLOP && Math.abs(dy) < SLOP) {
                return;
            }

            drag.axis = zoom.s > 1 ? 'pan' : (Math.abs(dx) > Math.abs(dy) ? 'x' : 'y');
        }

        event.preventDefault();

        if (drag.axis === 'pan') {
            zoom.x = drag.from.x + dx;
            zoom.y = drag.from.y + dy;
            clamp();
            frame.classList.add('is-dragging');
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
        frame.style.transform = 'translateX(' + (viewer.link(dx < 0 ? 'next' : 'prev') ? dx : dx * RESISTANCE) + 'px)';
    }, { passive: false });

    document.addEventListener('touchend', function (event) {
        if (pinch) {
            if (event.touches.length < 2) {
                pinch = null;

                if (zoom.s < 1.05) {
                    reset();
                } else {
                    release();
                }
            }

            return;
        }

        if (!drag) {
            return;
        }

        if (!drag.axis && event.timeStamp - drag.start < TAP_MS) {
            var at = drag;
            drag = null;

            // Kitaip naršyklės „click“ po dvigubo bakstelėjimo pataikytų į ką tik atsivėrusį el. pašto langą.
            if (event.cancelable) {
                event.preventDefault();
            }

            tap(at.x, at.y, event.timeStamp);

            return;
        }

        if (drag.axis === 'y' && drag.dy > DOWN) {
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
        var flick = event.timeStamp - drag.at < 100 && drag.speed * side < -SPEED;

        if (a && (flick || Math.abs(drag.dx) > window.innerWidth * DISTANCE)) {
            var from = drag.dx + side * window.innerWidth;

            drag = null;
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

    document.addEventListener('ftdsk:photo-changed', reset);
    window.addEventListener('resize', reset);
    // Grįžus naršyklės „atgal“, puslapis iš atminties neturi likti nutemptas.
    window.addEventListener('pageshow', reset);
})();
