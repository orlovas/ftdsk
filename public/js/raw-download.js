/*
 * ftdsk: visų galerijos RAW atsisiuntimas į pasirinktą aplanką (D-371…D-373): po vieną failą, tiesiai iš saugyklos.
 *
 * Tik kompiuterio Chrome ar Edge (File System Access). Nutrūkus ryšiui tęsiama nuo to paties baito (Range). Uždarius
 * skirtuką ir pasirinkus tą patį aplanką, jau atsisiųsti failai (vardas, dydis ir SHA-256 sutampa) praleidžiami.
 * Svetimas failas tuo pačiu vardu neperrašomas. Įkeliama po files.js.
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

    /**
     * JSON iš programos. Ryšio klaidas, 429 ir 5xx kartoja: be interneto – kol jis atsiras, su internetu – tiek
     * kartų, kiek pauzių sąraše, tada klaida su .gaveUp. Kitos būsenos – klaida su .status.
     */
    async function getJson(url) {
        var before = el.status.textContent;
        var askedEmail = false;

        for (var attempt = 0; ; ) {
            var response = null;

            try {
                response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal: AbortSignal.timeout(config.stallSeconds * 1000),
                });

                if (response.ok) {
                    return await response.json();
                }
            } catch (networkError) {
                response = null;
            }

            if (response !== null && response.status === 403 && !askedEmail
                && window.ftdskFavorites && typeof window.ftdskFavorites.askEmail === 'function') {
                var body = await response.json().catch(function () { return null; });

                if (body && body.error === 'download_email_required') {
                    askedEmail = true;
                    if (await window.ftdskFavorites.askEmail(body.message || null)) {
                        continue;
                    }

                    throw Object.assign(new Error('Email cancelled'), { status: 403, cancelled: true });
                }
            }

            if (response !== null && !response.ok && response.status < 500 && response.status !== 429) {
                throw Object.assign(new Error('Response ' + response.status), { status: response.status });
            }

            say(navigator.onLine ? texts.retrying : texts.offline);

            if (navigator.onLine && ++attempt > config.retryDelaysSeconds.length) {
                throw Object.assign(new Error('No answer from the application'), { gaveUp: true });
            }

            await wait(attempt);
            say(before);
        }
    }

    /**
     * Vardas iš serverio – kelias su „/“. Ko neleidžia Windows (ženklai, „CON“, „NUL“ ir pan.) ar failų sistema (per
     * ilgas vardas), keičiama; „.“ ir „..“ – taip pat.
     */
    function safePath(name) {
        return name.split('/').filter(Boolean).map(function (part) {
            var safe = part.replace(/[<>:"\\|?*\u0000-\u001f]/g, '_').replace(/[. ]+$/, '')
                .replace(/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(?=\.|$)/i, '_$1');

            if (safe.length > 200) {
                var extension = (safe.match(/\.[^.]{1,10}$/) || [''])[0];

                safe = safe.slice(0, 200 - extension.length) + extension;
            }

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

    /** Aplanke jau esantis failas arba null, kai jo nėra. */
    async function existingFile(directory, name) {
        try {
            return await (await directory.getFileHandle(name)).getFile();
        } catch (error) {
            if (error.name === 'NotFoundError') {
                return null;
            }

            throw error;
        }
    }

    /**
     * Ar tai tas pats failas. Vieno dydžio RAW iš tos pačios kameros pasitaiko, todėl, kai serveris sumą jau žino,
     * lyginama ir ji (failas iki 200 MB, telpa į atmintį).
     */
    async function isSame(found, file) {
        if (found.size !== file.bytes) {
            return false;
        }

        if (!file.sha256) {
            return true;
        }

        return await sha256Hex(await found.arrayBuffer()) === file.sha256;
    }

    async function sha256Hex(data) {
        var digest = await crypto.subtle.digest('SHA-256', data);

        return Array.from(new Uint8Array(digest)).map(function (byte) {
            return byte.toString(16).padStart(2, '0');
        }).join('');
    }

    /**
     * Disko klaida: baigėsi vieta ar atimta teisė – .disk, toliau nepavyktų nė vienas; kita (netinkamas vardas,
     * aplankas vietoje failo, failas užimtas) – .unwritable, tik šis failas.
     */
    async function toDisk(action) {
        try {
            return await action;
        } catch (error) {
            var everything = ['QuotaExceededError', 'NotAllowedError', 'SecurityError'].indexOf(error.name) >= 0;

            throw Object.assign(new Error(error.message), everything ? { disk: true } : { unwritable: true });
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
        var furthest = 0;
        var verify = Boolean(file.sha256 && window.crypto && crypto.subtle);
        var buffer = null;

        state.currentBytes = 0;

        try {
            // Atmintis skiriama čia: jei jos nepakanka, rašomas failas vis tiek nutraukiamas (catch žemiau).
            if (verify) {
                buffer = new Uint8Array(file.bytes);
            }

            // Ryšys galėjo nutrūkti jau po paskutinio baito: tada prašyti nebėra ko.
            for (var attempt = 0; offset === 0 || offset < file.bytes; ) {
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
                        if (buffer !== null) {
                            if (offset + part.value.byteLength > buffer.byteLength) {
                                throw new Error('Unexpected file size');
                            }
                            buffer.set(part.value, offset);
                        }
                        await toDisk(writable.write(part.value));
                        offset += part.value.byteLength;
                        state.currentBytes = offset;
                        render();

                        // Bandymai skaičiuojami iš naujo tik pasistūmėjus toliau nei bet kada.
                        if (offset > furthest) {
                            furthest = offset;
                            attempt = 0;
                        }
                    }

                    if (offset !== file.bytes) {
                        throw new Error('Incomplete file');
                    }

                    break;
                } catch (error) {
                    // Programa atsisakė ar neatsako, ar diskas: perduodama toliau.
                    if (error.disk || error.unwritable || error.status || error.gaveUp) {
                        throw error;
                    }

                    if (offset === file.bytes) {
                        break;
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

            if (buffer !== null && await sha256Hex(buffer) !== file.sha256) {
                throw new Error('Checksum mismatch');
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
        // Iš eilės nepavykę dėl ryšio: po kelių nebetęsiama, kitaip šimtai failų lauktų po kelias minutes.
        var streak = 0;

        working = true;
        el.start.hidden = true;
        el.problems.textContent = '';
        el.problems.hidden = true;
        say(texts.checking);
        common.holdAwake('download');

        try {
            var list = await getJson(config.urls.files);
            var used = new Set();

            state = { done: 0, total: list.files.length, doneBytes: 0, totalBytes: 0, currentBytes: 0 };
            list.files.forEach(function (file) { state.totalBytes += file.bytes; });
            say(texts.downloading);
            render();

            for (var file of list.files) {
                var path = distinct(safePath(file.name), used);
                var name = path.pop();

                try {
                    var directory = root;

                    for (var folder of path) {
                        directory = await toDisk(directory.getDirectoryHandle(folder, { create: true }));
                    }

                    var found = await toDisk(existingFile(directory, name));

                    // Tuščias lieka po nutraukto atsisiuntimo – jį galima perrašyti.
                    if (found === null || found.size === 0) {
                        await save(directory, name, file);
                    } else if (!(await toDisk(isSame(found, file)))) {
                        problem(file.name, texts.exists);
                        failed++;
                        continue;
                    }

                    streak = 0;
                    state.done++;
                    state.doneBytes += file.bytes;
                    render();
                } catch (error) {
                    // Diskas pilnas, sesija baigėsi ar galerija užblokuota – toliau nepavyktų nė vienas.
                    if (error.disk || [401, 403, 451].indexOf(error.status) >= 0) {
                        throw error;
                    }

                    console.error(error);
                    failed++;

                    if (error.unwritable) {
                        problem(file.name, texts.unwritable);
                        continue;
                    }

                    problem(file.name, texts.failed);

                    // 404: arba ištrintas šis failas, arba RAW nebesiūlomi – tada ir sąrašas atsakys klaida.
                    if (error.status === 404) {
                        await getJson(config.urls.files);
                    } else if (++streak >= 3) {
                        throw error;
                    }

                    say(texts.downloading);
                }
            }

            if (failed > 0) {
                say(texts.done_with_problems);
            } else if (list.pending > 0) {
                say(text(texts.pending, { count: list.pending }));
            } else {
                say(list.files.length === 0 ? texts.empty : texts.done);
            }
        } catch (error) {
            if (error.cancelled) {
                say('');
            } else {
                console.error(error);
                say(error.disk ? texts.disk : texts.error);
            }
        } finally {
            working = false;
            el.start.hidden = false;
            common.releaseAwake('download');
        }
    }

    function enableStart() {
        el.start.hidden = false;
        el.start.addEventListener('click', run);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enableStart);
    } else {
        enableStart();
    }
    window.addEventListener('beforeunload', function (event) {
        if (working) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    document.addEventListener('visibilitychange', function () {
        if (working) {
            common.holdAwake('download');
        }
    });
})();
