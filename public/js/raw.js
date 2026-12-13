/*
 * ftdsk: RAW įkėlimas (D-352, D-353). Failai keliauja tiesiai į saugyklą pasirašytomis nuorodomis, po vieną PUT.
 *
 * Kas jau priimta, visada sako serveris: perkrovus puslapį fotografas pasirenka tą patį aplanką, ir įkeliami tik
 * trūkstami failai. Tekstai ir skaičiai ateina iš serverio (lang/*, config/ftdsk.php).
 */
(function () {
    'use strict';

    var config = JSON.parse(document.getElementById('raw-config').textContent);
    var texts = config.texts;
    var limits = config.limits;
    var common = window.ftdskFiles;
    var text = common.text;

    var el = {};
    ['drop', 'pick', 'pick-files', 'progress', 'count', 'meter', 'meter-fill', 'status', 'bytes', 'note', 'message', 'skipped', 'problems', 'problem-list', 'refresh']
        .forEach(function (name) {
            el[name] = document.getElementById('raw-' + name);
        });

    var state = { working: false, comparing: false, aborted: false, total: 0, done: 0, totalBytes: 0, doneBytes: 0, sending: new Map(), problems: new Set() };
    // „Jau yra“ pagal vardą ir dydį: { item, sha256 } – turinys sulyginamas po įkėlimo (Q-117).
    var existing = [];
    var unchecked = 0;
    var renderQueued = false;

    function formatBytes(bytes) {
        return common.formatBytes(bytes, config.locale);
    }

    function wait(attempt) {
        return new Promise(function (resolve) {
            var timer = setTimeout(finish, common.retryDelay(limits.retryDelaysSeconds, attempt) * 1000);

            function finish() {
                clearTimeout(timer);
                window.removeEventListener('online', finish);
                resolve();
            }

            // Ryšys grįžo: nelaukiama, kol sueis kartojimo laikas.
            window.addEventListener('online', finish);
        });
    }

    function say(message, isError) {
        el.message.textContent = message || '';
        el.message.className = isError ? 'error' : '';
        el.message.hidden = !message;
    }

    /** Eilutė pridedama vieną kartą: perpiešti visą sąrašą kiekvienam baitui su tūkstančiais failų per brangu. */
    function problem(name, reason) {
        if (state.problems.has(name)) {
            return;
        }

        var row = document.createElement('li');

        row.className = 'rows__item';
        row.textContent = name + ' – ' + text(texts.reason[reason] || texts.reason.failed, { mb: Math.floor(limits.fileBytes / 1048576) });
        state.problems.add(name);
        el['problem-list'].appendChild(row);
        el.problems.hidden = false;
    }

    function clearProblems() {
        existing = [];
        unchecked = 0;
        state.problems.clear();
        el['problem-list'].textContent = '';
        el.problems.hidden = true;
    }

    /** Progresas ateina dešimtis kartų per sekundę: ekranas perpiešiamas ne dažniau nei naršyklė jį rodo. */
    function queueRender() {
        if (!renderQueued) {
            renderQueued = true;
            requestAnimationFrame(render);
        }
    }

    function render() {
        renderQueued = false;

        var sent = state.doneBytes;

        state.sending.forEach(function (bytes) {
            sent += bytes;
        });

        el.drop.hidden = state.working;
        el.progress.hidden = state.total === 0;
        el.count.textContent = text(texts.count, { done: state.done, total: state.total });
        el.meter.setAttribute('aria-valuemax', String(state.total));
        el.meter.setAttribute('aria-valuenow', String(state.done));
        el['meter-fill'].style.width = (state.total ? 100 * state.done / state.total : 0) + '%';
        el.bytes.textContent = text(texts.count, { done: formatBytes(sent), total: formatBytes(state.totalBytes) });
        // „Įkelta“ – tik kai niekas nenutraukė: po klaidos ar atsisakymo sakoma, kad įkėlimas nutrūko.
        // Vien nepatikrinti failai – ne nepavykęs įkėlimas, bet ir ne „viskas įkelta“.
        el.status.textContent = state.working ? (state.comparing ? '' : texts.uploading)
            : state.aborted ? texts.stopped
                : state.problems.size === 0 ? texts.done
                    : state.problems.size === unchecked ? texts.done_unchecked : texts.done_with_problems;
        el.note.textContent = !state.working ? '' : navigator.onLine ? texts.keep_open : texts.offline;
    }

    // ---------------------------------------------------------------- serveris

    /** POST į programą. Kol nėra ryšio ar serveris laikinai neatsako, kartoja. */
    async function api(url, body) {
        for (var attempt = 0; ; attempt++) {
            var response = await common.post(url, config.csrf, body);

            if (response !== null && response.status < 500 && response.status !== 429) {
                if (response.ok || response.status === 422) {
                    // Kitų pranešimų netrinam: tuo pat metu kitas failas galėjo ką tik pranešti klaidą.
                    if (el.message.textContent === texts.server_down) {
                        say('', false);
                    }

                    return { status: response.status, data: await response.json() };
                }

                // 419 ir kt.: perkrovus puslapį ir pasirinkus tą patį aplanką tęsiama.
                throw new Error('Unexpected response ' + response.status);
            }

            if (response !== null && attempt + 1 >= limits.retryDelaysSeconds.length) {
                say(texts.server_down, true);
            }

            await wait(attempt);
        }
    }

    /** Vienas PUT į saugyklą. Grąžina HTTP būseną, 0 – kai nutrūko ryšys. */
    function put(url, file, headers) {
        return new Promise(function (resolve) {
            var request = new XMLHttpRequest();

            request.open('PUT', url);
            Object.keys(headers).forEach(function (name) {
                request.setRequestHeader(name, headers[name]);
            });
            request.upload.onprogress = function (event) {
                state.sending.set(file, event.loaded);
                queueRender();
            };
            request.onloadend = function () {
                state.sending.delete(file);
                resolve(request.status);
            };
            request.send(file);
        });
    }

    /**
     * Nuoroda galėjo pasenti, kol failas laukė eilėje (lėtas ryšys, dideli failai). Ką tik gauta naudojama visada:
     * kitaip skubantis naršyklės laikrodis neleistų įkelti nieko.
     */
    function isStale(opened) {
        return Date.now() - opened.received > limits.urlTrustSeconds * 1000
            && !common.isFresh(Date.parse(opened.expires_at), limits.urlReuseMarginMinutes);
    }

    /** true – failas sutvarkytas (priimtas ar galutinai atmestas), false – reikia naujos nuorodos ar kito bandymo. */
    async function send(item, opened) {
        if (isStale(opened)) {
            return false;
        }

        var status = await put(opened.url, item.file, opened.headers);

        // 412: objektas jau yra (If-None-Match). Paprastai tai ankstesnis to paties failo PUT, kurio atsakymas nebeatėjo.
        if (status !== 412 && (status < 200 || status >= 300)) {
            return false;
        }

        var body = {};

        // Po 412 saugykloje gali būti kitas failas: serveris sulygina turinį.
        if (status === 412) {
            body.sha256 = await common.sha256(item.file);

            if (body.sha256 === null) {
                item.refused = true;
                problem(item.name, 'unverified');

                return true;
            }
        }

        var confirmed = await api(config.urls.uploaded.replace('__RAW__', opened.raw), body);

        if (confirmed.data.status === 'uploading') {
            return false;
        }

        if (confirmed.data.status === 'ready') {
            state.done++;
            state.doneBytes += item.file.size;
        } else {
            item.refused = true;
            problem(item.name, confirmed.data.status === 'different' ? 'different' : 'rejected');
        }

        return true;
    }

    function declared(items) {
        return { files: items.map(function (item) { return { name: item.name, size: item.file.size }; }) };
    }

    /**
     * Porcija: nuorodos, keli PUT vienu metu, o nepavykusiems – iš naujo. Siunčiama visa porcija, ir jau priimti failai
     * (kad .xmp gautų tą patį numerį kaip jo RAW), tik be atmestų: jiems serveris pradėtų naują įkėlimą.
     */
    async function sendBatch(batch) {
        var left = batch.filter(function (item) { return item.fresh; });

        // Kiek kartų iš eilės, esant ryšiui, neįkeltas nė vienas failas.
        var stalls = 0;

        while (left.length > 0) {
            var sent = batch.filter(function (item) { return !item.refused; });
            var opened = await api(config.urls.open, declared(sent));

            if (opened.status === 422) {
                say(opened.data.quota || texts.error, true);

                throw new Error('Upload refused.');
            }

            var queue = [];
            var failed = [];

            opened.data.files.forEach(function (verdict, index) {
                var item = sent[index];

                if (left.indexOf(item) < 0) {
                    return;
                }

                if (verdict.status === 'upload') {
                    verdict.received = Date.now();
                    queue.push({ item: item, opened: verdict });
                } else if (verdict.status === 'done') {
                    state.done++;
                    state.doneBytes += item.file.size;
                    existing.push({ item: item, sha256: verdict.sha256 });
                } else {
                    item.refused = true;
                    problem(item.name, verdict.reason);
                }
            });

            await sendAll(queue, failed);
            // Be ryšio bandoma, kol jis grįš; su ryšiu – ribotą kartų skaičių be jokios pažangos.
            stalls = failed.length < left.length || !navigator.onLine ? 0 : stalls + 1;
            left = failed;
            render();

            if (stalls >= limits.retryDelaysSeconds.length) {
                left.forEach(function (item) { problem(item.name, 'failed'); });

                return;
            }

            if (left.length > 0) {
                await wait(stalls);
            }
        }
    }

    /**
     * Keli failai vienu metu. Vienam gavus klaidą, kiti nebeima naujų, o klaida perduodama tik jiems baigus: kitaip
     * įkėlimas tęstųsi po to, kai ekranas jau pasakė, kad nutrūko.
     */
    async function sendAll(queue, failed) {
        var workers = Array.from({ length: limits.parallel }, async function () {
            for (var next = queue.shift(); next && !state.aborted; next = queue.shift()) {
                try {
                    if (!(await send(next.item, next.opened))) {
                        failed.push(next.item);
                    }
                } catch (error) {
                    state.aborted = true;

                    throw error;
                }
            }
        });

        var broken = (await Promise.allSettled(workers)).find(function (result) { return result.status === 'rejected'; });

        if (broken) {
            throw broken.reason;
        }
    }

    // ---------------------------------------------------------------- failai

    /**
     * Failai, kurių nekėlėme, nes toks vardas ir dydis jau yra: ar tikrai tie patys. Kol serveris sumos neturi,
     * sakoma „nepatikrinta“, o ne „jau yra“.
     */
    async function compareExisting() {
        if (existing.length === 0) {
            return;
        }

        // Eiga rašoma tik į tuščią vietą: kitų pranešimų („šie failai nepridėti“, kvota) ištrinti negalima.
        var shown = null;
        var note = function (message) {
            if (el.message.hidden || el.message.textContent === shown) {
                say(message, false);
                shown = message;
            }
        };

        state.comparing = true;
        render();

        for (var index = 0; index < existing.length; index++) {
            var found = existing[index];
            var local = null;

            note(text(texts.comparing, { done: index + 1, total: existing.length }));

            if (found.sha256) {
                local = await common.sha256(found.item.file);
            }

            if (local === null) {
                if (!state.problems.has(found.item.name)) {
                    unchecked++;
                }

                problem(found.item.name, 'unchecked');
            } else if (local !== found.sha256) {
                problem(found.item.name, 'different');
            }
        }

        note('');
        state.comparing = false;
    }

    /** Nieko nekėlus eigos bloko nėra, todėl išvada sakoma pranešimu; „šie failai nepridėti“ lieka šalia. */
    function conclude() {
        var clean = state.problems.size === 0;
        var message = clean ? texts.nothing_new
            : state.problems.size === unchecked ? texts.done_unchecked : texts.done_with_problems;

        if (el.message.textContent === texts.busy) {
            say(message + ' ' + texts.busy, true);
        } else {
            say(message, !clean);
        }
    }

    /** Porcijos, kuriose RAW ir jo .xmp lieka kartu: tik tada serveris duoda jiems tą patį numerį. */
    function batches(items) {
        var groups = new Map();

        items.forEach(function (item) {
            var stem = item.name.replace(/\.[^./]*$/, '');

            if (common.extension(item.name) === 'xmp' && limits.extensions.indexOf(common.extension(stem)) >= 0) {
                stem = stem.replace(/\.[^./]*$/, '');
            }

            var key = stem.toLowerCase();

            groups.set(key, (groups.get(key) || []).concat(item));
        });

        var result = [[]];

        groups.forEach(function (group) {
            if (result[result.length - 1].length + group.length > limits.batchSize && result[result.length - 1].length > 0) {
                result.push([]);
            }

            group.forEach(function (item) {
                if (result[result.length - 1].length >= limits.batchSize) {
                    result.push([]);
                }

                result[result.length - 1].push(item);
            });
        });

        return result.filter(function (batch) { return batch.length > 0; });
    }

    async function accept(found) {
        if (found.length === 0) {
            return;
        }

        if (state.working) {
            say(texts.busy, true);

            return;
        }

        var wanted = found.filter(function (item) {
            return !common.isIgnored(item.name) && limits.extensions.concat(limits.sidecarExtensions).indexOf(common.extension(item.name)) >= 0;
        });
        var skipped = found.filter(function (item) { return !common.isIgnored(item.name); }).length - wanted.length;

        el.skipped.textContent = skipped > 0 ? text(texts.skipped, { count: skipped }) : '';
        el.refresh.hidden = true;
        state.aborted = false;
        state.total = 0;
        clearProblems();
        render();

        // Vienas netinkamas vardas priverstų serverį atmesti visą sąrašą: toks failas atidedamas iš anksto.
        var names = new Set();
        var items = wanted.filter(function (item) {
            var usable = item.name.length <= limits.nameLength && !/[\u0000-\u001f\u007f]/.test(item.name) && !names.has(item.name);

            if (!usable) {
                problem(item.name, 'name');
            }

            names.add(item.name);

            return usable;
        });

        if (items.length === 0) {
            say(wanted.length === 0 ? texts.nothing_found : '', true);

            return;
        }

        if (items.length > limits.maxFiles) {
            say(text(texts.too_many, { max: limits.maxFiles }), true);

            return;
        }

        state.working = true;
        say(texts.checking, false);
        el.drop.hidden = true;
        common.holdAwake();

        try {
            var plan = await api(config.urls.plan, declared(items));

            if (plan.status === 422 || plan.data.quota) {
                // Netilpus į kvotą „jau esančius“ vis tiek reikia sulyginti: fotografas gali trinti kortelę.
                (plan.data.files || []).forEach(function (verdict, index) {
                    if (verdict.status === 'done') {
                        existing.push({ item: items[index], sha256: verdict.sha256 });
                    }
                });
                say(plan.data.quota || texts.error, true);

                return;
            }

            var keep = [];
            var fresh = 0;

            state.done = 0;
            state.doneBytes = 0;
            state.total = 0;
            state.totalBytes = 0;
            plan.data.files.forEach(function (verdict, index) {
                if (verdict.status === 'rejected') {
                    problem(items[index].name, verdict.reason);

                    return;
                }

                items[index].fresh = verdict.status === 'upload';
                keep.push(items[index]);

                if (verdict.status === 'done') {
                    existing.push({ item: items[index], sha256: verdict.sha256 });
                }

                if (items[index].fresh) {
                    fresh++;
                    state.total++;
                    state.totalBytes += items[index].file.size;
                }
            });

            say('', false);

            if (fresh > 0) {
                for (var batch of batches(keep)) {
                    await sendBatch(batch);
                }

            }
        } catch (error) {
            state.aborted = true;

            if (el.message.hidden || el.message.className !== 'error') {
                say(texts.error, true);
            }

            console.error(error);
        } finally {
            // Ir nutrūkus: vardai failų, kurių nekėlėme, turi būti pasakyti visada.
            await compareExisting();

            if (fresh === 0 && !state.aborted) {
                conclude();
            }

            el.refresh.hidden = !(fresh > 0) || state.aborted;
            state.working = false;
            common.releaseAwake();
            render();
        }
    }

    /** Vienas nutemptas ar pasirinktas aplankas nėra vardo dalis; porcijos eina vardų tvarka. */
    function start(found) {
        return accept(common.describe(found).files.sort(function (a, b) {
            return a.name < b.name ? -1 : a.name > b.name ? 1 : 0;
        }));
    }

    function picked(input) {
        var found = Array.from(input.files).map(function (file) {
            return { file: file, path: file.webkitRelativePath || file.name };
        });

        input.value = '';
        start(found);
    }

    el.pick.addEventListener('change', function () { picked(el.pick); });
    el['pick-files'].addEventListener('change', function () { picked(el['pick-files']); });

    window.addEventListener('dragover', function (event) { event.preventDefault(); });
    window.addEventListener('drop', function (event) {
        event.preventDefault();

        common.droppedFiles(event.dataTransfer).then(start).catch(function (error) {
            console.error(error);
            say(texts.error, true);
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (state.working) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    document.addEventListener('visibilitychange', function () {
        if (state.working) {
            common.holdAwake();
        }
    });
    window.addEventListener('online', render);
    window.addEventListener('offline', render);
})();
