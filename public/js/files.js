/*
 * ftdsk: bendri failų pasirinkimo įrankiai nuotraukų (upload.js) ir RAW (raw.js) įkėlimui: tekstai, dydžiai,
 * nutempti aplankai ir ekranas, kuris neužmiega, kol keliama. Įkeliama prieš juos.
 */
window.ftdskFiles = (function () {
    'use strict';

    var wakeLock = null;
    // Kas dabar prašo neužmigti: tame pačiame puslapyje įkėlimas ir atsisiuntimas gali eiti kartu.
    var awakeFor = new Set();

    function text(template, params) {
        return Object.keys(params || {}).reduce(function (result, key) {
            return result.split(':' + key).join(String(params[key]));
        }, template);
    }

    function formatBytes(bytes, locale) {
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var value = bytes;
        var unit = 0;

        while (value >= 1024 && unit < units.length - 1) {
            value /= 1024;
            unit++;
        }

        return new Intl.NumberFormat(locale, { maximumFractionDigits: unit < 3 ? 0 : 1 }).format(value) + ' ' + units[unit];
    }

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

    function holdAwake(holder) {
        awakeFor.add(holder || 'upload');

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

    function releaseAwake(holder) {
        awakeFor.delete(holder || 'upload');

        if (wakeLock && awakeFor.size === 0) {
            wakeLock.release().catch(function () {});
        }
    }

    /** POST į programą su JSON. Grąžina atsakymą arba null, kai nėra ryšio. */
    function post(url, csrf, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body || {}),
        }).catch(function () {
            return null;
        });
    }

    /** Kiek sekundžių laukti prieš kitą bandymą: paskutinė pauzė kartojama. */
    function retryDelay(delays, attempt) {
        return delays[Math.min(attempt, delays.length - 1)];
    }

    /** Ar pasirašyta nuoroda dar galios bent tiek minučių. */
    function isFresh(expiresAt, marginMinutes) {
        return expiresAt - Date.now() > marginMinutes * 60000;
    }

    var hashing = Promise.resolve();

    /**
     * Failo SHA-256 šešioliktainiu pavidalu arba null, kai apskaičiuoti nepavyko (failas pakeistas diske, nesaugus ryšys).
     * Po vieną: visas failas laikomas atmintyje.
     */
    function sha256(file) {
        hashing = hashing.then(function () {
            return file.arrayBuffer().then(function (buffer) {
                return crypto.subtle.digest('SHA-256', buffer);
            }).then(function (digest) {
                return Array.from(new Uint8Array(digest), function (byte) {
                    return byte.toString(16).padStart(2, '0');
                }).join('');
            }).catch(function (error) {
                console.error(error);

                return null;
            });
        });

        return hashing;
    }

    return {
        post: post,
        retryDelay: retryDelay,
        isFresh: isFresh,
        sha256: sha256,
        text: text,
        formatBytes: formatBytes,
        isIgnored: isIgnored,
        extension: extension,
        droppedFiles: droppedFiles,
        describe: describe,
        holdAwake: holdAwake,
        releaseAwake: releaseAwake,
    };
})();
