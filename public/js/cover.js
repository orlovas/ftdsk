/*
 * Viršelio kadro redaktorius (app/_cover-editor). Kadras – taškas nuotraukoje (x, y nuo 0 iki 1) ir mastelis; rodomas
 * tomis pačiomis CSS taisyklėmis kaip svečiui. Kol kadro nėra (null), rodoma kaip svečiui dabar ir tuščia siunčiama.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-cover-editor]');
    if (!root) return;

    var data = JSON.parse(root.getAttribute('data-cover-editor'));
    var state = { photo: data.photo, phonePhoto: data.phonePhoto, phone: data.phoneFrame, desktop: data.desktopFrame };
    var frames = { phone: root.querySelector('[data-frame="phone"]'), desktop: root.querySelector('[data-frame="desktop"]') };
    var form = root.querySelector('form');
    var fields = form.querySelector('[data-fields]');
    var zoom = form.querySelector('[data-zoom] input');
    var hint = form.querySelector('[data-hint]');
    var strip = root.querySelector('.cover-editor__strip');
    var on = 'phone';
    var drag = null;
    // Siunčiama tik tai, kas keista: pasirinkimas, kurio dabar nematyti (nuotrauka šiukšlinėje), lieka serveryje.
    var dirty = {};
    var save = form.querySelector('[type="submit"]');

    function shownOn(screen) {
        return (screen === 'phone' && state.phonePhoto) || state.photo;
    }

    function photoOf(screen) {
        return data.photos[shownOn(screen)];
    }

    // Kadras priklauso nuotraukai: kur ji pasikeitė, kadras nunyksta. Ta pati telefonui kaip kompiuteriui – ne atskira.
    function pick(id) {
        var before = { phone: shownOn('phone'), desktop: shownOn('desktop') };

        if (on === 'desktop') state.photo = id;
        else state.phonePhoto = id;
        if (state.phonePhoto === state.photo) state.phonePhoto = null;
        if (shownOn('desktop') !== before.desktop) state.desktop = null;
        if (shownOn('phone') !== before.phone) state.phone = null;
        dirty[on] = true;
        draw();
    }

    function mode() {
        return state.phone ? state.phone.mode : photoOf('phone').mode;
    }

    function point(screen) {
        var frame = state[screen];

        return frame && frame.x !== undefined ? { x: frame.x, y: frame.y, zoom: frame.zoom } : { x: 0.5, y: 0.5, zoom: 1 };
    }

    function change(screen, changes) {
        state[screen] = Object.assign(screen === 'phone' ? { mode: mode() } : {}, point(screen), changes);
        dirty[screen] = true;
        draw();
    }

    function field(name, value) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        fields.appendChild(input);
    }

    function frameFields(name, frame, keys) {
        if (!frame) return field(name, '');

        keys.forEach(function (key) {
            field(name + '[' + key + ']', typeof frame[key] === 'number' ? String(Math.round(frame[key] * 10000) / 10000) : frame[key]);
        });
    }

    function draw() {
        var whole = mode() === 'whole';

        Object.keys(frames).forEach(function (screen) {
            var frame = frames[screen];
            var photo = photoOf(screen);
            var at = point(screen);
            var image = frame.querySelector('img');

            if (image.getAttribute('src') !== photo.view) image.setAttribute('src', photo.view);
            frame.style.setProperty('--ratio', photo.width / photo.height);
            frame.style.setProperty('--x', at.x * 100 + '%');
            frame.style.setProperty('--y', at.y * 100 + '%');
            frame.style.setProperty('--zoom', at.zoom);
        });
        frames.phone.classList.toggle('is-whole', whole);

        root.setAttribute('data-on', on);
        root.querySelectorAll('[data-tab]').forEach(function (tab) {
            tab.setAttribute('aria-pressed', tab.getAttribute('data-tab') === on ? 'true' : 'false');
        });
        form.querySelector('[data-target]').textContent = frames[on].getAttribute('data-for');
        form.querySelector('[data-mode]').hidden = on !== 'phone';
        form.querySelector('[name="cover_view"][value="' + mode() + '"]').checked = true;
        form.querySelector('[data-zoom]').hidden = on === 'phone' && whole;
        zoom.value = point(on).zoom;
        hint.textContent = hint.getAttribute(on === 'phone' && whole ? 'data-whole' : 'data-fill');

        strip.querySelectorAll('[data-photo]').forEach(function (button) {
            button.setAttribute('aria-pressed', button.getAttribute('data-photo') === shownOn(on) ? 'true' : 'false');
        });

        fields.textContent = '';
        field('photo', state.photo);
        if (dirty.desktop) frameFields('desktop_frame', state.desktop, ['x', 'y', 'zoom']);
        if (dirty.phone) {
            // Kadras – konkrečios nuotraukos, todėl ji įrašoma kartu.
            field('phone_photo', state.phonePhoto || '');
            frameFields('phone_frame', state.phone, state.phone && state.phone.mode === 'whole' ? ['mode'] : ['mode', 'x', 'y', 'zoom']);
        }
        save.disabled = Object.keys(dirty).length === 0;
    }

    function select(screen) {
        if (on === screen) return;

        on = screen;
        draw();
    }

    // Nuotrauka juda kartu su pirštu: kiek jos netelpa lange (su masteliu), tiek ir eiga nuo 0 iki 1.
    function shift(screen, dx, dy) {
        if (screen === 'phone' && mode() === 'whole') return false;

        var frame = frames[screen];
        var photo = photoOf(screen);
        var at = point(screen);
        var width = Math.max(frame.clientWidth, frame.clientHeight * photo.width / photo.height);
        var overX = at.zoom * width - frame.clientWidth;
        var overY = at.zoom * width * photo.height / photo.width - frame.clientHeight;
        var x = overX > 1 ? Math.min(1, Math.max(0, at.x - dx / overX)) : at.x;
        var y = overY > 1 ? Math.min(1, Math.max(0, at.y - dy / overY)) : at.y;

        if (x === at.x && y === at.y) return false;

        change(screen, { x: x, y: y });

        return true;
    }

    Object.keys(frames).forEach(function (screen) {
        var frame = frames[screen];

        frame.addEventListener('focus', function () { select(screen); });
        frame.addEventListener('pointerdown', function (event) {
            if (event.button !== 0) return;

            select(screen);
            drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
            frame.setPointerCapture(event.pointerId);
        });
        frame.addEventListener('pointermove', function (event) {
            if (!drag || drag.id !== event.pointerId) return;

            shift(screen, event.clientX - drag.x, event.clientY - drag.y);
            drag.x = event.clientX;
            drag.y = event.clientY;
        });
        ['pointerup', 'pointercancel'].forEach(function (type) {
            frame.addEventListener(type, function () { drag = null; });
        });
        frame.addEventListener('keydown', function (event) {
            var step = { ArrowLeft: [1, 0], ArrowRight: [-1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] }[event.key];
            // Su klavišais-modifikatoriais – naršyklės komandos; kai nuotraukai nėra kur judėti, slenka puslapis.
            if (!step || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;

            if (shift(screen, step[0] * data.step, step[1] * data.step)) event.preventDefault();
        });
    });

    root.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-tab]');
        if (tab) select(tab.getAttribute('data-tab'));

        var photo = event.target.closest('[data-photo]');
        if (photo) pick(photo.getAttribute('data-photo'));

        if (event.target.closest('[data-clear]')) {
            state.phonePhoto = state.phone = state.desktop = null;
            dirty.phone = dirty.desktop = true;
            draw();
        }
    });

    form.addEventListener('change', function (event) {
        if (event.target.name === 'cover_view') change('phone', { mode: event.target.value });
    });

    zoom.addEventListener('input', function () { change(on, { zoom: Number(zoom.value) }); });

    root.hidden = false;
    document.querySelector('[data-cover-picker]').hidden = true;
    draw();

    var chosen = strip.querySelector('[aria-pressed="true"]');
    if (chosen) strip.scrollLeft = chosen.offsetLeft - strip.offsetLeft - strip.clientWidth / 2;
})();
