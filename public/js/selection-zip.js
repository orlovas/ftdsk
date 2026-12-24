/*
 * ftdsk: pažymėtų nuotraukų ir skyriaus ZIP surinkimas naršyklėje (D-361, D-442).
 *
 * Naudoja public/js/vendor/client-zip.js (MIT, be suspaudimo – STORE). Kur yra showSaveFilePicker,
 * visas archyvas rašomas srautu į diską; kur nėra (Safari, Firefox, telefonai be Web Share su failais),
 * archyvas dalijamas dalimis po ~500 MB.
 */
(function () {
    'use strict';

    var ZIP_PART_MAX_BYTES = 500 * 1024 * 1024;
    var BLOB_REVOKE_MS = 60000;
    var clientZipPromise = null;

    function canStream() {
        return typeof window.showSaveFilePicker === 'function';
    }

    function loadClientZip(moduleUrl) {
        if (!clientZipPromise) {
            clientZipPromise = import(moduleUrl).catch(function (error) {
                clientZipPromise = null;
                throw error;
            });
        }
        return clientZipPromise;
    }

    function slugPart(value) {
        return String(value || '')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
    }

    function archiveFileName(ctx, config, partIndex, partCount) {
        var base = slugPart(config.archiveName) || 'gallery';
        var suffix = ctx.scope === 'section' ? (slugPart(ctx.section) || 'section') : 'favorites';
        var size = ctx.size === 'web' ? '-web' : '';
        var part = partCount > 1 ? '-' + (partIndex + 1) : '';
        return base + '-' + suffix + size + part + '.zip';
    }

    function uniqueName(rawName, used) {
        var name = String(rawName || 'photo').replace(/[\\/]/g, '_');
        if (!used.has(name.toLowerCase())) {
            used.add(name.toLowerCase());
            return name;
        }
        var dot = name.lastIndexOf('.');
        var hasExt = dot > 0 && name.length - dot <= 16;
        var stem = hasExt ? name.slice(0, dot) : name;
        var ext = hasExt ? name.slice(dot) : '';
        var n = 2;
        var candidate;
        do {
            candidate = stem + ' (' + n + ')' + ext;
            n += 1;
        } while (used.has(candidate.toLowerCase()));
        used.add(candidate.toLowerCase());
        return candidate;
    }

    function splitParts(entries) {
        var parts = [], current = [], bytes = 0;
        entries.forEach(function (entry) {
            var size = Math.max(0, Number(entry.meta.bytes) || 0);
            if (current.length > 0 && bytes + size > ZIP_PART_MAX_BYTES) {
                parts.push(current); current = []; bytes = 0;
            }
            current.push(entry); bytes += size;
        });
        if (current.length > 0) parts.push(current);
        return parts;
    }

    function ensureZipState(ctx) {
        if (ctx.zip) return ctx.zip;
        // Vardai sugeneruojami vieną kartą: pakartojus dalį po klaidos jie nesikeičia, o dalys nesikerta.
        var used = new Set();
        var entries = (ctx.files || []).map(function (meta) {
            return { meta: meta, name: uniqueName(meta.name, used) };
        });
        ctx.zip = {
            entries: entries,
            parts: canStream() ? [entries] : splitParts(entries),
            partIndex: 0,
        };
        return ctx.zip;
    }

    function createEntriesGenerator(entries, api) {
        var total = entries.length;
        return async function* () {
            for (var i = 0; i < total; i += 1) {
                if (!api.isCurrent()) return;
                var entry = entries[i];
                var progressText = api.fmt(api.texts.progress, { done: i, total: total });
                api.setProgress(progressText, Math.round((i / total) * 100));
                var file = await api.fetchFile(entry.meta, progressText);
                if (!api.isCurrent()) return;
                yield { name: entry.name, input: file, lastModified: file.lastModified, compress: false };
                api.setProgress(api.fmt(api.texts.progress, { done: i + 1, total: total }), Math.round(((i + 1) / total) * 100));
            }
        };
    }

    function triggerDownload(blob, filename) {
        var url = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = filename;
        link.hidden = true;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, BLOB_REVOKE_MS);
    }

    function showPickerReady(api, zip) {
        api.show('next', {
            meta: api.summaryMeta(),
            note: api.texts.zip_ready_note,
            primary: api.texts.zip_save,
            notice: '',
        });
    }

    function runStreaming(api, zip) {
        var filename = archiveFileName(api.ctx, api.config, 0, 1);
        var pickerPromise;
        // showSaveFilePicker kviečiama tiesiai iš paspaudimo, prieš bet kokį await.
        try {
            pickerPromise = window.showSaveFilePicker({
                suggestedName: filename,
                types: [{ description: 'ZIP', accept: { 'application/zip': ['.zip'] } }],
            });
        } catch (error) {
            if (error && error.name === 'AbortError') { api.onDone(); showPickerReady(api, zip); return; }
            api.onError(error);
            return;
        }

        var writable = null;
        var piped = false;
        var total = zip.entries.length;
        pickerPromise.then(function (handle) {
            if (!api.isCurrent()) return null;
            api.show('preparing', {
                meta: api.summaryMeta(), note: api.texts.progress_note,
                progress: api.fmt(api.texts.progress, { done: 0, total: total }), percent: 0,
                primary: api.texts.progress_btn, notice: '',
            });
            return Promise.all([handle.createWritable(), loadClientZip(api.config.zipModuleUrl)]);
        }).then(function (ready) {
            if (!ready) return null;
            writable = ready[0];
            var clientZip = ready[1];
            if (!api.isCurrent()) { writable.abort().catch(function () {}); return null; }
            var stream = clientZip.makeZip(createEntriesGenerator(zip.entries, api)(), { compress: false });
            piped = true;
            return stream.pipeTo(writable, api.signal ? { signal: api.signal } : undefined);
        }).then(function () {
            if (!api.isCurrent() || !piped) return;
            api.onDone();
            api.show('done', { meta: api.summaryMeta(), note: api.texts.done, primary: '', notice: '' });
        }, function (error) {
            if (writable && !piped) writable.abort().catch(function () {});
            if (!api.isCurrent()) return;
            if (error && error.name === 'AbortError') {
                api.onDone();
                showPickerReady(api, zip);
                return;
            }
            api.onError(error);
        });
    }

    function runParts(api, zip) {
        var idx = zip.partIndex;
        var count = zip.parts.length;
        var part = zip.parts[idx];
        var filename = archiveFileName(api.ctx, api.config, idx, count);
        var meta = count > 1 ? api.fmt(api.texts.zip_part, { number: idx + 1, count: count }) : api.summaryMeta();

        api.show('preparing', {
            meta: meta, note: api.texts.progress_note,
            progress: api.fmt(api.texts.progress, { done: 0, total: part.length }), percent: 0,
            primary: api.texts.progress_btn, notice: '',
        });

        loadClientZip(api.config.zipModuleUrl).then(function (clientZip) {
            if (!api.isCurrent()) return null;
            return clientZip.downloadZip(createEntriesGenerator(part, api)(), { compress: false }).blob();
        }).then(function (blob) {
            if (!blob || !api.isCurrent()) return;
            triggerDownload(blob, filename);
            api.onDone();
            if (idx + 1 < count) {
                zip.partIndex = idx + 1;
                api.show('next', {
                    meta: api.fmt(api.texts.zip_part_saved, { number: idx + 1, count: count }),
                    note: api.fmt(api.texts.zip_part_note, { count: count }),
                    primary: api.fmt(api.texts.zip_part, { number: idx + 2, count: count }),
                    notice: '',
                });
            } else {
                api.show('done', {
                    meta: count > 1 ? api.fmt(api.texts.zip_part_saved, { number: count, count: count }) : api.fmt(api.texts.zip_saved, { size: api.formatBytes(blob.size) }),
                    note: count > 1 ? api.texts.zip_parts_done : api.texts.done,
                    primary: '', notice: '',
                });
            }
        }, function (error) {
            if (!api.isCurrent()) return;
            api.onError(error);
        });
    }

    window.ftdskSelectionZip = {
        label: function (ctx, texts) {
            if (!ctx || !ctx.zip) return texts.zip_prepare;
            if (canStream()) return texts.zip_save;
            if (ctx.zip.parts.length > 1) return texts.zip_part.replace(':number', String(ctx.zip.partIndex + 1)).replace(':count', String(ctx.zip.parts.length));
            return texts.zip_prepare;
        },
        retryLabel: function (ctx, texts) {
            if (ctx && ctx.zip && !canStream() && ctx.zip.parts.length > 1) {
                return texts.zip_retry_part.replace(':number', String(ctx.zip.partIndex + 1)).replace(':count', String(ctx.zip.parts.length));
            }
            return texts.zip_retry;
        },
        summarySuffix: function (ctx, texts) {
            if (!ctx || !ctx.zip || canStream() || ctx.zip.parts.length <= 1) return '';
            return texts.zip_parts.replace(':count', String(ctx.zip.parts.length));
        },
        errorText: function (texts) {
            return texts.zip_failed;
        },
        canSwitchSize: function (ctx) {
            return !ctx || !ctx.zip || ctx.zip.partIndex === 0;
        },
        run: function (api) {
            var zip = ensureZipState(api.ctx);
            if (canStream() && !api.fromGesture) {
                loadClientZip(api.config.zipModuleUrl).catch(function () {});
                api.onDone();
                showPickerReady(api, zip);
                return;
            }
            if (canStream()) runStreaming(api, zip);
            else runParts(api, zip);
        },
    };
})();
