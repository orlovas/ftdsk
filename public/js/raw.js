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

    var state = { working: false, total: 0, done: 0, totalBytes: 0, doneBytes: 0, sending: new Map(), problems: new Map() };

    function formatBytes(bytes) {
        return common.formatBytes(bytes, config.locale);
    }

    function wait(attempt) {
        var delays = limits.retryDelaysSeconds;

        return new Promise(function (resolve) {
            var timer = setTimeout(finish, delays[Math.min(attempt, delays.length - 1)] * 1000);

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

    function problem(name, reason) {
        state.problems.set(name, text(texts.reason[reason] || texts.reason.failed, { mb: Math.floor(limits.fileBytes / 1048576) }));
        render();
    }

    function render() {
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
        el.status.textContent = state.working ? texts.uploading : state.problems.size > 0 ? texts.done_with_problems : texts.done;
        el.note.textContent = !state.working ? '' : navigator.onLine ? texts.keep_open : texts.offline;
        el.problems.hidden = state.problems.size === 0;
        el['problem-list'].textContent = '';
        state.problems.forEach(function (reason, name) {
            var row = document.createElement('li');

            row.className = 'rows__item';
            row.textContent = name + ' – ' + reason;
            el['problem-list'].appendChild(row);
        });
    }

    // ---------------------------------------------------------------- serveris

    /** POST į programą. Kol nėra ryšio ar serveris laikinai neatsako, kartoja. */
    async function api(url, body) {
        for (var attempt = 0; ; attempt++) {
            var response = null;

            try {
                response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                    body: JSON.stringify(body || {}),
                });
            } catch (networkError) {
                response = null;
            }

            if (response !== null && response.status < 500 && response.status !== 429) {
                if (response.ok || response.status === 422) {
                    say('', false);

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
    function put(url, file) {
        return new Promise(function (resolve) {
            var request = new XMLHttpRequest();

            request.open('PUT', url);
            request.upload.onprogress = function (event) {
                state.sending.set(file, event.loaded);
                render();
            };
            request.onloadend = function () {
                state.sending.delete(file);
                resolve(request.status);
            };
            request.send(file);
        });
    }

    /** true – failas sutvarkytas (priimtas ar galutinai atmestas), false – reikia naujos nuorodos ar kito bandymo. */
    async function send(item, opened) {
        var status = await put(opened.url, item.file);

        if (status < 200 || status >= 300) {
            return false;
        }

        var confirmed = await api(config.urls.uploaded.replace('__RAW__', opened.raw), {});

        if (confirmed.data.status === 'uploading') {
            return false;
        }

        if (confirmed.data.status === 'ready') {
            state.done++;
            state.doneBytes += item.file.size;
        } else {
            problem(item.name, 'rejected');
        }

        return true;
    }

    function declared(items) {
        return { files: items.map(function (item) { return { name: item.name, size: item.file.size }; }) };
    }

    /**
     * Porcija: nuorodos, keli PUT vienu metu, o nepavykusiems – iš naujo visa porcija (serveris grąžina tas pačias
     * eilutes, priimti lieka „done“, o .xmp neatsiskiria nuo savo RAW).
     */
    async function sendBatch(batch) {
        var left = batch.slice();

        // Kiek kartų iš eilės, esant ryšiui, neįkeltas nė vienas failas.
        var stalls = 0;

        while (left.length > 0) {
            var opened = await api(config.urls.open, declared(batch));

            if (opened.status === 422) {
                say(opened.data.quota || texts.error, true);

                throw new Error('Upload refused.');
            }

            var queue = [];
            var failed = [];

            opened.data.files.forEach(function (verdict, index) {
                var item = batch[index];

                if (left.indexOf(item) < 0) {
                    return;
                }

                if (verdict.status === 'upload') {
                    queue.push({ item: item, opened: verdict });
                } else if (verdict.status === 'done') {
                    state.done++;
                    state.doneBytes += item.file.size;
                } else {
                    problem(item.name, verdict.reason);
                }
            });

            var workers = Array.from({ length: limits.parallel }, async function () {
                for (var next = queue.shift(); next; next = queue.shift()) {
                    if (!(await send(next.item, next.opened))) {
                        failed.push(next.item);
                    }
                }
            });

            await Promise.all(workers);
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

    // ---------------------------------------------------------------- failai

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
        if (state.working || found.length === 0) {
            return;
        }

        var items = found.filter(function (item) {
            return !common.isIgnored(item.name) && limits.extensions.concat(limits.sidecarExtensions).indexOf(common.extension(item.name)) >= 0;
        });
        var skipped = found.filter(function (item) { return !common.isIgnored(item.name); }).length - items.length;

        el.skipped.textContent = skipped > 0 ? text(texts.skipped, { count: skipped }) : '';
        el.refresh.hidden = true;
        state.problems.clear();
        state.total = 0;
        render();

        if (items.length === 0) {
            say(texts.nothing_found, true);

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
                say(plan.data.quota || texts.error, true);

                return;
            }

            var fresh = [];

            state.done = 0;
            state.doneBytes = 0;
            state.total = 0;
            state.totalBytes = 0;
            plan.data.files.forEach(function (verdict, index) {
                if (verdict.status === 'rejected') {
                    problem(items[index].name, verdict.reason);
                } else if (verdict.status === 'upload') {
                    fresh.push(items[index]);
                    state.total++;
                    state.totalBytes += items[index].file.size;
                }
            });

            if (fresh.length === 0) {
                say(state.problems.size === 0 ? texts.nothing_new : '', false);

                return;
            }

            say('', false);

            for (var batch of batches(fresh)) {
                await sendBatch(batch);
            }

            el.refresh.hidden = false;
        } catch (error) {
            if (el.message.hidden || el.message.className !== 'error') {
                say(texts.error, true);
            }

            console.error(error);
        } finally {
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

        common.droppedFiles(event.dataTransfer).then(start);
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
