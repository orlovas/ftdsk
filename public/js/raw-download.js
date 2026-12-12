/*
 * ftdsk: visų galerijos RAW atsisiuntimas į pasirinktą aplanką (D-371…D-373): po vieną failą, tiesiai iš saugyklos.
 *
 * Tik kompiuterio Chrome ar Edge (File System Access). Nutrūkus ryšiui tęsiama nuo to paties baito (Range). Uždarius
 * skirtuką ir pasirinkus tą patį aplanką, jau atsisiųsti failai (vardas ir dydis sutampa) praleidžiami. Svetimas
 * failas tuo pačiu vardu neperrašomas. Įkeliama po files.js.
 */
(function () {
    'use strict';

    var config = JSON.parse(document.getElementById('raw-download-config').textContent);
    var texts = config.texts;
    var common = window.ftdskFiles;
    var text = common.text;

    var el = {};
    ['start', 'unsupported', 'count', 'status', 'bytes', 'problems'].forEach(function (name) {
        el[name] = document.getElementById('raw-download-' + name);
    });

    if (typeof window.showDirectoryPicker !== 'function' || (navigator.userAgentData && navigator.userAgentData.mobile)) {
        el.unsupported.hidden = false;

        return;
    }

    var working = false;
    var state = { done: 0, total: 0, doneBytes: 0, totalBytes: 0, currentBytes: 0 };

    function say(message) {
        el.status.textContent = message;
    }

    function render() {
        var params = { done: state.done, total: state.total };

        el.count.textContent = text(texts.count, params);
        el.bytes.textContent = '· ' + text(texts.count, {
            done: common.formatBytes(state.doneBytes + state.currentBytes, config.locale),
            total: common.formatBytes(state.totalBytes, config.locale),
        });
    }

    function problem(name, message) {
        var row = document.createElement('li');

        row.className = 'rows__item';
        row.textContent = name + ' – ' + message;
        el.problems.appendChild(row);
        el.problems.hidden = false;
    }

    function wait(attempt) {
        var delays = config.retryDelaysSeconds;

        return new Promise(function (resolve) {
            var timer = setTimeout(finish, delays[Math.min(attempt, delays.length - 1)] * 1000);

            function finish() {
                clearTimeout(timer);
                window.removeEventListener('online', finish);
                resolve();
            }

            window.addEventListener('online', finish);
        });
    }

    /** JSON iš programos. Ryšio klaidas, 429 ir 5xx kartoja; kitos būsenos – klaida su .status. */
    async function getJson(url) {
        for (var attempt = 0; ; attempt++) {
            var response = null;

            try {
                response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            } catch (networkError) {
                response = null;
            }

            if (response !== null && response.ok) {
                return response.json();
            }

            if (response !== null && response.status < 500 && response.status !== 429) {
                throw Object.assign(new Error('Response ' + response.status), { status: response.status });
            }

            await wait(attempt);
        }
    }

    /** Vardas iš serverio – kelias su „/“. Ženklai, kurių neleidžia Windows, keičiami; „.“ ir „..“ – taip pat. */
    function safePath(name) {
        return name.split('/').filter(Boolean).map(function (part) {
            var safe = part.replace(/[<>:"\\|?*\u0000-\u001f]/g, '_').replace(/[. ]+$/, '');

            return safe || '_';
        });
    }

    /** Du serverio vardai, po pakeitimo sutapę, negali nusėsti į vieną failą. Tvarka pastovi, todėl tęsimas sutampa. */
    function distinct(path, used) {
        var name = path[path.length - 1];
        var folder = path.slice(0, -1);
        var candidate = name;

        for (var number = 2; used.has(folder.concat(candidate).join('/').toLowerCase()); number++) {
            candidate = name.replace(/(\.[^.]*)?$/, ' (' + number + ')$1');
        }

        used.add(folder.concat(candidate).join('/').toLowerCase());

        return folder.concat(candidate);
    }

    /** Esamo failo dydis arba null, kai jo nėra. */
    async function sizeOf(directory, name) {
        try {
            return (await (await directory.getFileHandle(name)).getFile()).size;
        } catch (error) {
            if (error.name === 'NotFoundError') {
                return null;
            }

            throw error;
        }
    }

    /** Disko klaida (baigėsi vieta, atimta teisė) – kartoti nėra ko. */
    async function toDisk(action) {
        try {
            return await action;
        } catch (error) {
            throw Object.assign(new Error(error.message), { disk: true });
        }
    }

    /**
     * Vienas failas. Failo turinys diske atsiranda tik po close(): iki tol naršyklė rašo į laikiną failą, todėl
     * nutrauktas atsisiuntimas palieka tuščią, ir kitą kartą jis siunčiamas iš naujo.
     */
    async function save(directory, name, file) {
        var handle = await toDisk(directory.getFileHandle(name, { create: true }));
        var writable = await toDisk(handle.createWritable());
        var offset = 0;

        state.currentBytes = 0;

        try {
            for (var attempt = 0; ; ) {
                var controller = new AbortController();
                var stalled = null;
                // Ryšys gali „pakibti“ be klaidos: jei ilgai nieko negaunama, užklausa nutraukiama ir tęsiama.
                var watch = function () {
                    clearTimeout(stalled);
                    stalled = setTimeout(function () { controller.abort(); }, config.stallSeconds * 1000);
                };

                try {
                    var link = await getJson(config.urls.download.replace('__RAW__', file.id));

                    watch();
                    var response = await fetch(link.url, {
                        signal: controller.signal,
                        headers: offset > 0 ? { Range: 'bytes=' + offset + '-' } : {},
                    });

                    if (offset > 0 && response.status === 200) {
                        await toDisk(writable.truncate(0));
                        await toDisk(writable.seek(0));
                        offset = 0;
                    } else if (!response.ok) {
                        throw new Error('Storage response ' + response.status);
                    }

                    var reader = response.body.getReader();

                    for (var part = await reader.read(); !part.done; part = await reader.read()) {
                        watch();
                        await toDisk(writable.write(part.value));
                        offset += part.value.byteLength;
                        state.currentBytes = offset;
                        attempt = 0;
                        render();
                    }

                    if (offset === file.bytes) {
                        break;
                    }

                    throw new Error('Incomplete file');
                } catch (error) {
                    // Programa atsisakė (404, 403) ar diskas: perduodama toliau.
                    if (error.disk || error.status) {
                        throw error;
                    }

                    say(navigator.onLine ? texts.retrying : texts.offline);

                    if (navigator.onLine && ++attempt > config.retryDelaysSeconds.length) {
                        throw error;
                    }

                    await wait(attempt);
                    say(texts.downloading);
                } finally {
                    clearTimeout(stalled);
                }
            }

            await toDisk(writable.close());
        } catch (error) {
            await writable.abort().catch(function () {});

            throw error;
        } finally {
            state.currentBytes = 0;
        }
    }

    async function run() {
        var root;

        try {
            root = await window.showDirectoryPicker({ mode: 'readwrite' });
        } catch (cancelled) {
            return;
        }

        var failed = 0;

        working = true;
        el.start.hidden = true;
        el.problems.textContent = '';
        el.problems.hidden = true;
        say(texts.checking);
        common.holdAwake();

        try {
            var list = (await getJson(config.urls.files)).files;
            var used = new Set();

            state = { done: 0, total: list.length, doneBytes: 0, totalBytes: 0, currentBytes: 0 };
            list.forEach(function (file) { state.totalBytes += file.bytes; });
            say(texts.downloading);
            render();

            for (var file of list) {
                var path = distinct(safePath(file.name), used);
                var name = path.pop();

                try {
                    var directory = root;

                    for (var folder of path) {
                        directory = await toDisk(directory.getDirectoryHandle(folder, { create: true }));
                    }

                    var existing = await toDisk(sizeOf(directory, name));

                    if (existing !== null && existing > 0 && existing !== file.bytes) {
                        problem(file.name, texts.exists);
                        failed++;
                        continue;
                    }

                    if (existing !== file.bytes) {
                        await save(directory, name, file);
                    }

                    state.done++;
                    state.doneBytes += file.bytes;
                    render();
                } catch (error) {
                    // Diskas pilnas ar svečio sesija baigėsi – toliau nepavyktų nė vienas.
                    if (error.status === 403 || error.status === 401 || error.disk) {
                        throw error;
                    }

                    console.error(error);
                    problem(file.name, texts.failed);
                    failed++;
                }
            }

            say(failed === 0 ? texts.done : texts.done_with_problems);
        } catch (error) {
            console.error(error);
            say(error.disk ? texts.disk : texts.error);
        } finally {
            working = false;
            el.start.hidden = false;
            common.releaseAwake();
        }
    }

    el.start.hidden = false;
    el.start.addEventListener('click', run);
    window.addEventListener('beforeunload', function (event) {
        if (working) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    document.addEventListener('visibilitychange', function () {
        if (working) {
            common.holdAwake();
        }
    });
})();
