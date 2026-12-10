/*
 * ftdsk: įkėlimo ekranas (B-02, PR 2; D-026, D-027, D-075, D-122).
 *
 * Failai keliauja tiesiai iš naršyklės į originalų saugyklą pasirašytomis nuorodomis.
 * Serveris tik pasako, ką kelti, išduoda nuorodas porcijomis ir po kiekvieno failo
 * pats patikrina objektą. Tiesa apie tai, kas jau priimta, visada yra serveryje:
 * čia rodomas skaičius „priimta“ ateina iš serverio atsakymų, o ne iš naršyklės būsenos.
 *
 * Tekstai ir skaičiai ateina iš serverio (lang/lt/ftdsk.php, config/ftdsk.php).
 */
(function () {
    'use strict';

    var config = JSON.parse(document.getElementById('upload-config').textContent);
    var texts = config.texts;
    var limits = config.limits;

    var el = {
        album: document.getElementById('upload-album'),
        drop: document.getElementById('upload-drop'),
        lead: document.getElementById('upload-lead'),
        pickFolder: document.getElementById('upload-pick'),
        pickFiles: document.getElementById('upload-pick-files'),
        progress: document.getElementById('upload-progress'),
        count: document.getElementById('upload-count'),
        meter: document.getElementById('upload-meter'),
        meterFill: document.getElementById('upload-meter-fill'),
        status: document.getElementById('upload-status'),
        bytes: document.getElementById('upload-bytes'),
        note: document.getElementById('upload-note'),
        message: document.getElementById('upload-message'),
        problems: document.getElementById('upload-problems'),
        problemList: document.getElementById('upload-problem-list'),
        choice: document.getElementById('upload-choice'),
        choiceTitle: document.getElementById('upload-choice-title'),
    };

    var state = {
        album: config.album,
        // Serverio duomenys: kiek priimta, kiek baitų, kiek eilučių dar „keliama“.
        stored: config.progress ? config.progress.stored : 0,
        storedBytes: config.progress ? config.progress.stored_bytes : 0,
        serverUploading: config.progress ? config.progress.uploading : 0,
        // Failai, kurių įkelti nepavyko: vardas → priežastis.
        problems: new Map(),
        checking: false,
        message: null,
        messageIsError: false,
        fatal: false,
    };

    (config.progress ? config.progress.failed : []).forEach(function (name) {
        state.problems.set(name, texts.reason.failed);
    });

    var uppy = null;
    // Pasirašytos nuorodos: Uppy failo id → { photo, url, expiresAt }.
    var signed = new Map();
    var signing = Promise.resolve();
    // Kiek kartų iš eilės failo įkelti nepavyko ir kada bandyti vėl.
    var attempts = new Map();
    var retryTimers = new Map();
    // Kiek įkėlimo patvirtinimų siunčiama serveriui (kol laukiama atsakymo, įkėlimas dar „dirba“).
    var confirming = 0;
    var wakeLock = null;
    var renderQueued = false;

    // ---------------------------------------------------------------- pagalbinės

    function text(template, params) {
        return Object.keys(params || {}).reduce(function (result, key) {
            return result.split(':' + key).join(String(params[key]));
        }, template);
    }

    var megabytes = Math.floor(limits.maxFileBytes / (1024 * 1024));

    function reasonText(code) {
        return text(texts.reason[code] || texts.reason.failed, { mb: megabytes });
    }

    function formatBytes(bytes) {
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var value = bytes;
        var unit = 0;

        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }

        return new Intl.NumberFormat(config.locale, { maximumFractionDigits: unit < 3 ? 0 : 1 }).format(value) + ' ' + units[unit];
    }

    function url(name, photo) {
        return config.urls[name]
            .replace('__ALBUM__', state.album ? state.album.id : '')
            .replace('__PHOTO__', photo || '');
    }

    function wait(seconds) {
        return new Promise(function (resolve) {
            setTimeout(resolve, seconds * 1000);
        });
    }

    function retryDelay(attempt) {
        var delays = limits.retryDelaysSeconds;

        return delays[Math.min(attempt, delays.length - 1)];
    }

    function fail(error) {
        state.fatal = true;
        state.message = texts.error;
        state.messageIsError = true;
        render();

        throw error;
    }

    // ---------------------------------------------------------------- serveris

    /**
     * POST į programą. Kartoja, kol nėra ryšio arba serveris laikinai neatsako:
     * įkėlimas turi tęstis pats, kai ryšys grįžta (PR 2, priėmimo 2 punktas).
     */
    async function api(target, body) {
        for (var attempt = 0; ; attempt++) {
            var response = null;

            try {
                response = await fetch(target, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                    },
                    body: JSON.stringify(body || {}),
                });
            } catch (networkError) {
                // Nėra ryšio: laukiama ir bandoma vėl.
                response = null;
            }

            if (response !== null && response.status === 419) {
                // Baigėsi puslapio seansas. Perkrovus eilė atkuriama, todėl perkrauname vieną kartą.
                return reloadOnce();
            }

            if (response !== null && response.status < 500 && response.status !== 429) {
                var data = await response.json().catch(function () {
                    return null;
                });

                if (state.message === texts.server_down) {
                    state.message = null;
                }

                if (response.ok || response.status === 422) {
                    return { status: response.status, data: data };
                }

                return fail(new Error('Unexpected response ' + response.status + ' from ' + target));
            }

            // Serveris atsako klaida, nors ryšys yra: tyliai kartoti negalima, fotografas turi tai matyti.
            if (response !== null && attempt + 1 >= limits.retryDelaysSeconds.length && !state.message) {
                state.message = texts.server_down;
                state.messageIsError = true;
                queueRender();
            }

            await wait(retryDelay(attempt));
        }
    }

    function reloadOnce() {
        var key = 'ftdsk-upload-reloaded';
        var last = Number(sessionStorage.getItem(key) || 0);

        if (Date.now() - last < 60000) {
            return fail(new Error('Session expired twice in a row.'));
        }

        sessionStorage.setItem(key, String(Date.now()));
        window.removeEventListener('beforeunload', warnBeforeLeaving);
        window.location.reload();

        return new Promise(function () {});
    }

    function applyProgress(progress) {
        if (!progress) {
            return;
        }

        state.stored = progress.stored;
        state.storedBytes = progress.stored_bytes;
        state.serverUploading = progress.uploading;
    }

    // ---------------------------------------------------------------- nutempti failai

    function isIgnored(name) {
        var base = name.split('/').pop();

        return base.charAt(0) === '.' || base === 'Thumbs.db' || base === 'desktop.ini';
    }

    function extension(name) {
        var base = name.split('/').pop();
        var dot = base.lastIndexOf('.');

        return dot < 0 ? '' : base.slice(dot + 1).toLowerCase();
    }

    function readDirectory(directory) {
        var reader = directory.createReader();
        var entries = [];

        return new Promise(function (resolve, reject) {
            // readEntries grąžina dalimis; skaitoma, kol grįžta tuščias sąrašas.
            (function next() {
                reader.readEntries(function (batch) {
                    if (batch.length === 0) {
                        resolve(entries);
                    } else {
                        entries = entries.concat(Array.prototype.slice.call(batch));
                        next();
                    }
                }, reject);
            })();
        });
    }

    function walk(entry, prefix) {
        if (entry.isFile) {
            return new Promise(function (resolve, reject) {
                entry.file(function (file) {
                    resolve([{ file: file, path: prefix + entry.name }]);
                }, reject);
            });
        }

        return readDirectory(entry).then(function (children) {
            return Promise.all(children.map(function (child) {
                return walk(child, prefix + entry.name + '/');
            }));
        }).then(function (lists) {
            return Array.prototype.concat.apply([], lists);
        });
    }

    /**
     * Nutempto turinio failai su keliais. Įrašai (entries) paimami iš karto, tame pačiame
     * įvykio apdorojime: vėliau naršyklė jų nebeduoda.
     */
    function droppedFiles(dataTransfer) {
        var entries = Array.prototype.slice.call(dataTransfer.items || [])
            .filter(function (item) {
                return item.kind === 'file' && typeof item.webkitGetAsEntry === 'function';
            })
            .map(function (item) {
                return item.webkitGetAsEntry();
            })
            .filter(Boolean);

        if (entries.length === 0) {
            return Promise.resolve(Array.prototype.slice.call(dataTransfer.files || []).map(function (file) {
                return { file: file, path: file.name };
            }));
        }

        return Promise.all(entries.map(function (entry) {
            return walk(entry, '');
        })).then(function (lists) {
            return Array.prototype.concat.apply([], lists);
        });
    }

    /**
     * Jei nutemptas vienas aplankas, jo vardas tampa albumo pavadinimu, o failų vardai –
     * keliais to aplanko viduje. Kitaip pavadinimą parenka serveris.
     */
    function describe(found) {
        var tops = new Set(found.map(function (item) {
            return item.path.indexOf('/') < 0 ? null : item.path.split('/')[0];
        }));
        var folder = tops.size === 1 ? tops.values().next().value : null;

        return {
            title: folder || '',
            files: found.map(function (item) {
                return { file: item.file, name: folder ? item.path.slice(folder.length + 1) : item.path };
            }),
        };
    }

    async function accept(found) {
        if (state.checking || state.fatal || found.length === 0) {
            return;
        }

        state.checking = true;
        state.message = null;
        state.messageIsError = false;
        render();

        try {
            await take(describe(found));
        } finally {
            state.checking = false;
            render();
        }
    }

    async function take(dropped) {
        var candidates = [];

        dropped.files.forEach(function (item) {
            if (isIgnored(item.name)) {
                return;
            }

            if (limits.extensions.indexOf(extension(item.name)) < 0) {
                state.problems.set(item.name, reasonText('type'));
            } else if (item.file.size === 0) {
                state.problems.set(item.name, reasonText('empty'));
            } else if (item.file.size > limits.maxFileBytes) {
                state.problems.set(item.name, reasonText('size'));
            } else {
                candidates.push(item);
            }
        });

        if (candidates.length > limits.maxFiles) {
            state.message = text(texts.too_many, { max: limits.maxFiles });
            state.messageIsError = true;

            return;
        }

        if (candidates.length === 0) {
            return;
        }

        if (!state.album) {
            var created = await api(config.urls.createAlbum, { title: dropped.title });

            state.album = { id: created.data.id, title: created.data.title };
            window.history.replaceState(null, '', created.data.url);
            window.ftdskShare.album(created.data.share);
        }

        startUppy();

        var plan = await api(url('plan'), {
            files: candidates.map(function (item) {
                return { name: item.name, size: item.file.size };
            }),
        });

        if (plan.status === 422) {
            fail(new Error('Upload plan was refused.'));
        }

        if (plan.data.quota) {
            state.message = plan.data.quota;
            state.messageIsError = true;

            return;
        }

        // Eilėje jau esantys failai antrą kartą nededami. „Vaiduokliai“ (atkurti be turinio)
        // išmetami: tas pats failas tuoj bus įdėtas iš naujo, jau su turiniu.
        var queued = new Map();

        uppy.getFiles().forEach(function (file) {
            if (file.isGhost) {
                uppy.removeFile(file.id);
            } else {
                queued.set(file.name, file.size);
            }
        });

        var fresh = [];
        var collisions = [];
        var alreadyStored = 0;

        plan.data.files.forEach(function (verdict, index) {
            var item = candidates[index];

            if (verdict.status === 'rejected') {
                state.problems.set(item.name, reasonText(verdict.reason));

                return;
            }

            state.problems.delete(item.name);

            if (verdict.status !== 'upload') {
                alreadyStored++;

                return;
            }

            // Serveris dar nemato eilėje laukiančių failų, todėl vardai tikrinami ir čia.
            var name = verdict.upload_as || item.name;
            var already = [name, verdict.keep_as].some(function (candidate) {
                return queued.has(candidate) && queued.get(candidate) === item.file.size;
            });

            if (already) {
                return;
            }

            if (queued.has(name) || queued.has(verdict.keep_as)) {
                state.problems.set(item.name, reasonText('busy'));
            } else if (verdict.keep_as) {
                collisions.push({ file: item.file, name: item.name, keepAs: verdict.keep_as });
            } else {
                fresh.push({ file: item.file, name: name });
            }
        });

        if (collisions.length > 0) {
            var choice = await askNames(collisions.length);

            if (choice === 'keep' || choice === 'replace') {
                collisions.forEach(function (item) {
                    fresh.push({ file: item.file, name: choice === 'keep' ? item.keepAs : item.name });
                });
            }
        }

        if (fresh.length === 0) {
            if (pending().length === 0 && alreadyStored > 0 && collisions.length === 0) {
                state.message = texts.nothing_new;
            }

            return;
        }

        uppy.addFiles(fresh.map(function (item) {
            return { name: item.name, type: item.file.type, data: item.file, source: 'ftdsk' };
        }));

        upload();
    }

    /**
     * „Pakeisti senąsias“, „palikti abi“ ar neįkelti (D-357). Uždarius klavišu Esc – neįkeliama.
     */
    function askNames(count) {
        el.choice.onclick = function (event) {
            var button = event.target.closest('button');

            if (button) {
                el.choice.close(button.value);
            }
        };

        return new Promise(function (resolve) {
            el.choiceTitle.textContent = text(texts.choice.title, { count: count });
            el.choice.returnValue = '';
            el.choice.addEventListener('close', function () {
                resolve(el.choice.returnValue || 'skip');
            }, { once: true });
            el.choice.showModal();
        });
    }

    // ---------------------------------------------------------------- Uppy

    function startUppy() {
        if (uppy || !state.album) {
            return;
        }

        // Kiekvienas albumas turi savo eilę: pagal id „Golden Retriever“ ją atkuria perkrovus skirtuką.
        uppy = new Uppy.Uppy({ id: 'ftdsk-' + state.album.id, autoProceed: false });

        uppy.use(Uppy.AwsS3, {
            shouldUseMultipart: false,
            limit: limits.parallel,
            allowedMetaFields: [],
            generateObjectKey: function (file) {
                return file.id;
            },
            signRequest: function (request) {
                return sign(request.key);
            },
        });

        uppy.use(Uppy.GoldenRetriever, {
            serviceWorker: false,
            indexedDB: { maxFileSize: limits.maxFileBytes, maxTotalSize: limits.restoreMaxTotalBytes },
        });

        uppy.on('restored', function () {
            restored().catch(fail);
        });
        uppy.on('upload-progress', queueRender);
        uppy.on('upload-success', function (file) {
            if (file) {
                attempts.delete(file.id);
                confirm(file.id);
            }
        });
        uppy.on('upload-error', function (file, error) {
            if (file) {
                uploadFailed(file.id, error);
            }
        });
    }

    function pending() {
        return uppy ? uppy.getFiles() : [];
    }

    function upload() {
        holdAwake();
        // Kiekvieno failo sėkmė ir nesėkmė apdorojama įvykiuose aukščiau; bendras rezultatas čia nereikalingas.
        uppy.upload().catch(function () {});
        render();
    }

    /**
     * Pasirašyta nuoroda failui. Nuorodos imamos porcijomis (D-026): jei šiam failui galiojančios
     * nėra, kartu paprašoma ir kitiems eilėje laukiantiems.
     */
    function sign(fileId) {
        var result = signing.then(function () {
            return signOne(fileId);
        });

        signing = result.catch(function () {});

        return result;
    }

    function hasFreshUrl(fileId) {
        var entry = signed.get(fileId);

        return Boolean(entry) && entry.expiresAt - Date.now() > limits.urlReuseMarginMinutes * 60000;
    }

    async function signOne(fileId) {
        if (!hasFreshUrl(fileId)) {
            var batch = [fileId];

            pending().some(function (file) {
                if (batch.length >= limits.batchSize) {
                    return true;
                }

                if (file.id !== fileId && !file.isGhost && !file.error && !file.progress.uploadComplete && !hasFreshUrl(file.id)) {
                    batch.push(file.id);
                }

                return false;
            });

            var opened = await api(url('open'), {
                files: batch.map(function (id) {
                    var file = uppy.getFile(id);

                    return { name: file.name, size: file.size };
                }),
            });

            if (opened.status === 422) {
                if (opened.data && opened.data.quota) {
                    state.message = opened.data.quota;
                    state.messageIsError = true;
                    queueRender();
                }

                throw refusal('quota');
            }

            applyProgress(opened.data.progress);

            opened.data.files.forEach(function (item, index) {
                var id = batch[index];

                if (item.status === 'upload') {
                    signed.set(id, { photo: item.photo, url: item.url, expiresAt: Date.parse(item.expires_at) });
                    // Nuotraukos id išsaugomas faile: jo prireiks patvirtinimui ir perkrovus skirtuką.
                    uppy.setFileMeta(id, { photo: item.photo });
                } else if (id !== fileId) {
                    settle(id, item);
                } else {
                    throw refusal(item.status, item.reason);
                }
            });
        }

        return { url: signed.get(fileId).url };
    }

    function refusal(status, reason) {
        var error = new Error('Server refused the upload: ' + status);

        error.ftdsk = { status: status, reason: reason };

        return error;
    }

    /**
     * Serveris pasakė, kad failo kelti nereikia: jis jau priimtas arba netinkamas.
     */
    function settle(fileId, verdict) {
        var file = uppy.getFile(fileId);

        if (!file) {
            return;
        }

        if (verdict.status === 'rejected' || verdict.status === 'quota') {
            state.problems.set(file.name, reasonText(verdict.reason || verdict.status));
        }

        forget(fileId);
    }

    function forget(fileId) {
        clearTimeout(retryTimers.get(fileId));
        retryTimers.delete(fileId);
        attempts.delete(fileId);
        signed.delete(fileId);

        if (uppy.getFile(fileId)) {
            uppy.removeFile(fileId);
        }

        if (pending().length === 0) {
            releaseAwake();
        }

        queueRender();
    }

    /**
     * Failas įkeltas į saugyklą: serveris patikrina objektą ir pasako, ar nuotrauka priimta (D-027).
     */
    async function confirm(fileId) {
        var file = uppy.getFile(fileId);
        var photo = file && file.meta ? file.meta.photo : null;

        if (!photo) {
            forget(fileId);

            return;
        }

        confirming++;

        try {
            var confirmed = await api(url('uploaded', photo), {});

            applyProgress(confirmed.data.progress);

            if (confirmed.data.stored) {
                state.problems.delete(file.name);
            } else {
                state.problems.set(file.name, reasonText('failed'));
            }

            // Kol laukta atsakymo, „vaiduoklį“ galėjo nutempti iš naujo: failo id tas pats, bet tai jau naujas
            // įkėlimas su savo eiga, jo čia išmesti negalima.
            var current = uppy.getFile(fileId);

            if (!current || current.isGhost || current.progress.uploadComplete) {
                forget(fileId);
            }
        } finally {
            confirming--;
        }
    }

    function uploadFailed(fileId, error) {
        var file = uppy.getFile(fileId);

        signed.delete(fileId);

        if (!file) {
            return;
        }

        if (error && error.ftdsk) {
            // Serveris atsisakė: kartoti nėra prasmės.
            settle(fileId, error.ftdsk);

            return;
        }

        var attempt = attempts.get(fileId) || 0;

        attempts.set(fileId, attempt + 1);

        if (attempt + 1 >= limits.retryDelaysSeconds.length) {
            state.problems.set(file.name, reasonText('retrying'));
        }

        clearTimeout(retryTimers.get(fileId));
        retryTimers.set(fileId, setTimeout(function () {
            retry(fileId);
        }, retryDelay(attempt) * 1000));

        queueRender();
    }

    function retry(fileId) {
        retryTimers.delete(fileId);

        if (uppy.getFile(fileId)) {
            uppy.retryUpload(fileId).catch(function () {});
        }
    }

    /**
     * Ryšys grįžo: nelaukiama, kol sueis kartojimo laikas.
     */
    function retryNow() {
        retryTimers.forEach(function (timer, fileId) {
            clearTimeout(timer);
            attempts.delete(fileId);
            retry(fileId);
        });

        queueRender();
    }

    /**
     * Skirtukas perkrautas, eilė atkurta iš naršyklės atsargos (D-026).
     *
     * Atsarga gali būti kelių akimirkų senumo, todėl pirma paklausiama serverio, kas jau priimta.
     * Failai, kurių turinys išliko, keliami toliau. Kurių neišliko („vaiduokliai“), laukia,
     * kol fotografas nutemps aplanką dar kartą.
     */
    async function restored() {
        uppy.setState({ currentUploads: {}, recoveredState: null });

        var files = uppy.getFiles();

        if (files.length === 0) {
            return;
        }

        state.checking = true;
        render();

        try {
            var plan = await api(url('plan'), {
                files: files.map(function (file) {
                    return { name: file.name, size: file.size };
                }),
            });

            if (plan.status === 422) {
                fail(new Error('Restored queue was refused.'));
            }

            var resumable = false;

            files.forEach(function (file, index) {
                if (plan.data.files[index].status !== 'upload') {
                    settle(file.id, plan.data.files[index]);
                } else if (file.progress.uploadComplete || (file.isGhost && file.meta && file.meta.photo)) {
                    // Įkeltas, bet patvirtinti nespėta. „Vaiduoklis“ su nuotraukos eilute yra tas pats atvejis:
                    // atsarga turinį išmeta, vos įkėlimas baigiasi, o jos įrašas apie tai atsilieka kelias akimirkas.
                    // Jei objekto saugykloje nėra, serveris pažymės „failed“ ir fotografas matys tai prie failo.
                    confirm(file.id);
                } else if (!file.isGhost) {
                    uppy.setFileState(file.id, {
                        error: null,
                        isPaused: false,
                        progress: Object.assign({}, file.progress, {
                            uploadStarted: null,
                            uploadComplete: false,
                            bytesUploaded: 0,
                            percentage: 0,
                        }),
                    });
                    resumable = true;
                }
            });

            if (resumable) {
                upload();
            }
        } finally {
            state.checking = false;
            render();
        }
    }

    // ---------------------------------------------------------------- ekranas ir langas

    function holdAwake() {
        if (!('wakeLock' in navigator) || wakeLock || document.visibilityState !== 'visible') {
            return;
        }

        navigator.wakeLock.request('screen').then(function (lock) {
            wakeLock = lock;
            lock.addEventListener('release', function () {
                wakeLock = null;
            });
        }).catch(function () {
            // Naršyklė gali atsisakyti (pvz., įjungtas energijos taupymas). Įkėlimui tai netrukdo.
        });
    }

    function releaseAwake() {
        if (wakeLock) {
            wakeLock.release().catch(function () {});
        }
    }

    function isWorking() {
        return state.checking || confirming > 0 || pending().some(function (file) {
            return !file.isGhost;
        });
    }

    function warnBeforeLeaving(event) {
        if (isWorking()) {
            event.preventDefault();
            event.returnValue = '';
        }
    }

    function queueRender() {
        if (renderQueued) {
            return;
        }

        renderQueued = true;
        requestAnimationFrame(function () {
            renderQueued = false;
            render();
        });
    }

    function render() {
        var files = pending();
        var ghosts = files.filter(function (file) {
            return file.isGhost;
        }).length;
        // Kol eilė neatkurta, apie nebaigtą įkėlimą žinoma tik iš serverio.
        var waiting = files.length > 0 ? files.length : state.serverUploading;
        var total = state.stored + waiting;
        var working = isWorking();
        // „Įkėlimas: baigta“ (D-122): niekas nebedirba, nieko nebelaukiama ir nėra klaidos pranešimo.
        var finished = !working && !state.fatal && state.stored > 0 && waiting === 0
            && !(state.message && state.messageIsError);

        var bytesTotal = state.storedBytes;
        var bytesDone = state.storedBytes;

        files.forEach(function (file) {
            bytesTotal += file.size || 0;
            bytesDone += file.progress.uploadComplete ? (file.size || 0) : (file.progress.bytesUploaded || 0);
        });

        el.album.textContent = state.album ? state.album.title : texts.title;
        el.lead.textContent = total > 0 ? texts.drop_more : texts.drop;
        el.lead.className = total > 0 ? 'muted' : 'title';
        el.drop.hidden = working;
        el.progress.hidden = total === 0;

        if (total > 0) {
            el.count.textContent = text(texts.count, { done: state.stored, total: total });
            el.meter.setAttribute('aria-valuemax', String(total));
            el.meter.setAttribute('aria-valuenow', String(state.stored));
            el.meterFill.style.width = (100 * state.stored / total) + '%';
            el.bytes.textContent = text(texts.count, { done: formatBytes(bytesDone), total: formatBytes(bytesTotal) });
            el.status.textContent = state.checking ? texts.checking : working ? texts.uploading
                : !finished ? '' : state.problems.size > 0 ? texts.done_with_problems : texts.done;
            el.note.textContent = !navigator.onLine && working ? texts.offline : working ? texts.keep_open : '';
            el.note.hidden = el.note.textContent === '';
        }

        var message = state.message;

        if (!message && !working && (ghosts > 0 || (files.length === 0 && state.serverUploading > 0))) {
            message = texts.resume;
        }

        el.message.textContent = message || '';
        el.message.className = state.messageIsError && state.message ? 'error' : '';
        el.message.hidden = !message;

        el.problemList.textContent = '';
        state.problems.forEach(function (reason, name) {
            var row = document.createElement('li');
            var label = document.createElement('span');
            var why = document.createElement('span');

            row.className = 'rows__item';
            label.textContent = name;
            why.className = 'problem__reason';
            why.textContent = reason;
            row.appendChild(label);
            row.appendChild(why);
            el.problemList.appendChild(row);
        });
        el.problems.hidden = state.problems.size === 0;
        window.ftdskShare.update(working, finished);

        document.documentElement.dataset.uploadState = state.fatal ? 'error' : working ? 'working' : 'idle';
    }

    // ---------------------------------------------------------------- įvykiai

    function hasFiles(event) {
        return Boolean(event.dataTransfer) && Array.prototype.indexOf.call(event.dataTransfer.types || [], 'Files') >= 0;
    }

    window.addEventListener('dragover', function (event) {
        if (hasFiles(event)) {
            event.preventDefault();
            document.body.classList.add('is-dragover');
        }
    });

    window.addEventListener('dragleave', function (event) {
        // Įvykis be relatedTarget reiškia, kad žymeklis išėjo už lango.
        if (!event.relatedTarget) {
            document.body.classList.remove('is-dragover');
        }
    });

    window.addEventListener('drop', function (event) {
        if (!hasFiles(event)) {
            return;
        }

        event.preventDefault();
        document.body.classList.remove('is-dragover');

        droppedFiles(event.dataTransfer).then(accept).catch(fail);
    });

    // Aplanko ir failų pasirinkimas eina tuo pačiu keliu: aplanko failai turi webkitRelativePath, pavieniai – tik vardą.
    [el.pickFolder, el.pickFiles].forEach(function (input) {
        input.addEventListener('change', function () {
            var found = Array.prototype.slice.call(input.files).map(function (file) {
                return { file: file, path: file.webkitRelativePath || file.name };
            });

            input.value = '';
            accept(found).catch(fail);
        });
    });

    window.addEventListener('online', function () {
        retryNow();
        render();
    });
    window.addEventListener('offline', render);
    window.addEventListener('beforeunload', warnBeforeLeaving);

    document.addEventListener('visibilitychange', function () {
        if (isWorking()) {
            holdAwake();
        }
    });

    startUppy();
    render();
})();
