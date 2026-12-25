/*
 * ftdsk: pažymėtų nuotraukų ir skyriaus ZIP surinkimas naršyklėje (D-361, D-442).
 *
 * Naudoja public/js/vendor/client-zip.js (MIT, be suspaudimo – STORE). Kur yra showSaveFilePicker,
 * archyvas rašomas srautu į diską; kur nėra (Safari, Firefox, telefonai be Web Share su failais),
 * archyvas dalijamas dalimis po ~500 MB ir paleidžiamas nauju paspaudimu po paruošimo.
 */
(function () {
    'use strict';

    // Dydžio riba ir blob nuorodos gyvavimo laikas; config/ftdsk.php šiam PR neliečiamas.
    var ZIP_PART_MAX_BYTES = 500 * 1024 * 1024;
    // Po išsaugojimo dalis atmintyje dar laikoma minutę: naršyklė per tiek ją pasiima, o kelios dalys po 500 MB nesikaupia.
    var BLOB_REVOKE_MS = 60000;
    var clientZipPromise = null;
    // Kol atidarytas sistemos langas „kur išsaugoti“, antras jo prašymas naršyklėje baigtųsi klaida ir atšauktų pirmą.
    var picking = false;
    var utf8 = window.TextEncoder ? new TextEncoder() : null;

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

    function slugPart(value, maxLen) {
        var slug = String(value || '')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        return maxLen ? slug.slice(0, maxLen) : slug;
    }

    function archiveFileName(ctx, config, partIndex, partCount) {
        var base = slugPart(config.archiveName, 0) || 'gallery';
        var suffix = ctx.scope === 'section' ? (slugPart(ctx.section, 40) || 'section') : 'favorites';
        var size = ctx.size === 'web' ? '-web' : '';
        var part = partCount > 1 ? '-' + (partIndex + 1) : '';
        return base + '-' + suffix + size + part + '.zip';
    }

    function byteLen(str) {
        return utf8 ? utf8.encode(str).length : str.length;
    }

    function trimUtf8(str, maxBytes) {
        if (byteLen(str) <= maxBytes) return str;
        var out = '', used = 0;
        for (var i = 0; i < str.length; i += 1) {
            var ch = str[i];
            var code = ch.charCodeAt(0);
            if (code >= 0xD800 && code <= 0xDBFF && i + 1 < str.length) { ch += str[i + 1]; i += 1; }
            var size = byteLen(ch);
            if (used + size > maxBytes) break;
            out += ch; used += size;
        }
        return out;
    }

    // Derinama su app/Zip/ArchiveNames.php: NFC, Windows draudžiami ženklai, rezervuoti vardai ir 200 B riba.
    function sanitizeName(rawName) {
        var name = String(rawName || 'photo');
        if (name.normalize) name = name.normalize('NFC');
        name = name.replace(/[\\/:*?"<>|\x00-\x1F\x7F]/g, '_').replace(/[. ]+$/, '');
        var dot = name.lastIndexOf('.');
        var hasExt = dot > 0 && byteLen(name.slice(dot)) <= 16;
        var stem = hasExt ? name.slice(0, dot) : name;
        var ext = hasExt ? name.slice(dot) : '';
        stem = trimUtf8(stem, Math.max(1, 200 - byteLen(ext))).replace(/[. ]+$/, '');
        var safe = (stem + ext).replace(/[. ]+$/, '');
        if (!safe) return 'photo';
        if (/^(con|prn|aux|nul|conin\$|conout\$|(com|lpt)[\d¹²³]) *(\.|$)/i.test(safe)) safe = '_' + safe;
        return safe;
    }

    function uniqueName(rawName, used) {
        var name = sanitizeName(rawName);
        if (!used.has(name.toLowerCase())) {
            used.add(name.toLowerCase());
            return name;
        }
        var dot = name.lastIndexOf('.');
        var hasExt = dot > 0 && byteLen(name.slice(dot)) <= 16;
        var stem = hasExt ? name.slice(0, dot) : name;
        var ext = hasExt ? name.slice(dot) : '';
        var n = 2, candidate;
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
            readyBlob: null, readyUrl: null, readyFilename: null,
        };
        return ctx.zip;
    }

    function revokeReady(zip) {
        if (zip && zip.readyUrl) {
            URL.revokeObjectURL(zip.readyUrl);
            zip.readyUrl = null;
        }
    }

    function createEntriesGenerator(entries, api, failure) {
        var total = entries.length;
        return async function* () {
            for (var i = 0; i < total; i += 1) {
                if (!api.isCurrent()) return;
                var entry = entries[i];
                var progressText = api.fmt(api.texts.progress, { done: i, total: total });
                api.setProgress(progressText, Math.round((i / total) * 100));
                var file;
                try { file = await api.fetchFile(entry.meta, progressText); }
                catch (error) { failure.error = error; throw error; }
                if (!api.isCurrent()) return;
                yield { name: entry.name, input: file, lastModified: file.lastModified, compress: false };
                api.setProgress(api.fmt(api.texts.progress, { done: i + 1, total: total }), Math.round(((i + 1) / total) * 100));
            }
        };
    }

    function showPickerReady(api) {
        api.show('picker', {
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
            if (error && error.name === 'AbortError') { api.onDone(); showPickerReady(api); return; }
            api.onError(error);
            return;
        }

        picking = true;
        var picked = function () { picking = false; };
        pickerPromise.then(picked, picked);

        var writable = null, piped = false, total = zip.entries.length, failure = { error: null };
        pickerPromise.then(function (handle) {
            if (!api.isCurrent()) return null;
            api.show('preparing', {
                meta: api.summaryMeta(), note: api.texts.progress_note,
                progress: api.fmt(api.texts.progress, { done: 0, total: total }), percent: 0,
                primary: api.texts.progress_btn, notice: '',
            });
            // Pirma biblioteka: jei ji neįsikels, diske neliks pradėto failo.
            return loadClientZip(api.config.zipModuleUrl).then(function (clientZip) {
                return handle.createWritable().then(function (opened) { return [opened, clientZip]; });
            });
        }).then(function (ready) {
            if (!ready) return null;
            writable = ready[0];
            if (!api.isCurrent()) { writable.abort().catch(function () {}); return null; }
            var stream = ready[1].makeZip(createEntriesGenerator(zip.entries, api, failure)(), { compress: false });
            piped = true;
            return stream.pipeTo(writable, api.signal ? { signal: api.signal } : undefined);
        }).then(function () {
            if (!api.isCurrent() || !piped) return;
            api.onDone();
            api.show('done', { meta: api.summaryMeta(), note: api.texts.done, primary: '', notice: '' });
        }, function (error) {
            if (writable && !piped) writable.abort().catch(function () {});
            if (!api.isCurrent()) return;
            var realError = failure.error || error;
            if (realError && realError.name === 'AbortError') { api.onDone(); showPickerReady(api); return; }
            api.onError(realError);
        });
    }

    function runParts(api, zip) {
        var idx = zip.partIndex, count = zip.parts.length, part = zip.parts[idx];
        var filename = archiveFileName(api.ctx, api.config, idx, count);
        var meta = count > 1 ? api.fmt(api.texts.zip_part, { number: idx + 1, count: count }) : api.summaryMeta();
        var failure = { error: null };

        revokeReady(zip);
        zip.readyBlob = null;
        zip.readyFilename = null;
        api.show('preparing', {
            meta: meta, note: api.texts.progress_note,
            progress: api.fmt(api.texts.progress, { done: 0, total: part.length }), percent: 0,
            primary: api.texts.progress_btn, notice: '',
        });

        loadClientZip(api.config.zipModuleUrl).then(function (clientZip) {
            if (!api.isCurrent()) return null;
            return clientZip.downloadZip(createEntriesGenerator(part, api, failure)(), { compress: false }).blob();
        }).then(function (blob) {
            if (!blob || !api.isCurrent()) return;
            zip.readyBlob = blob;
            zip.readyUrl = URL.createObjectURL(blob);
            zip.readyFilename = filename;
            api.onDone();
            var readyMeta = count > 1
                ? api.fmt(api.texts.zip_part_ready_meta, { number: idx + 1, count: count, size: api.formatBytes(blob.size) })
                : api.fmt(api.texts.summary, { count: part.length, size: api.formatBytes(blob.size) });
            var btn = count > 1 ? api.fmt(api.texts.zip_save_part, { number: idx + 1, count: count }) : api.texts.zip_save;
            api.show('ready', { meta: readyMeta, note: api.texts.zip_part_ready_note, primary: btn, notice: '' });
        }, function (error) {
            if (!api.isCurrent()) return;
            api.onError(failure.error || error);
        });
    }

    window.ftdskSelectionZip = {
        label: function (ctx, texts, fmt) {
            if (!ctx || !ctx.zip) return texts.zip_prepare;
            if (canStream()) return texts.zip_save;
            if (ctx.zip.parts.length > 1) return fmt(texts.prepare, { range: fmt(texts.zip_part, { number: ctx.zip.partIndex + 1, count: ctx.zip.parts.length }) });
            return texts.zip_prepare;
        },
        retryLabel: function (ctx, texts, fmt) {
            if (ctx && ctx.zip && !canStream() && ctx.zip.parts.length > 1) {
                return fmt(texts.zip_retry_part, { number: ctx.zip.partIndex + 1, count: ctx.zip.parts.length });
            }
            return texts.zip_retry;
        },
        summarySuffix: function (ctx, texts, fmt) {
            if (!ctx || !ctx.zip || canStream() || ctx.zip.parts.length <= 1) return '';
            return fmt(texts.zip_parts, { count: ctx.zip.parts.length });
        },
        errorText: function (texts) { return texts.zip_failed; },
        canSwitchSize: function (ctx) { return !ctx || !ctx.zip || ctx.zip.partIndex === 0; },
        isBusy: function () { return picking; },
        cleanup: function (ctx) {
            if (!ctx || !ctx.zip) return;
            revokeReady(ctx.zip);
            ctx.zip.readyBlob = null;
        },
        // Kviečiama tiesiai iš paspaudimo: Safari ir mobiliosios naršyklės leidžia atsisiuntimą tik iš jo.
        saveReady: function (ctx, api) {
            var zip = ctx && ctx.zip;
            if (!zip || !zip.readyBlob) return;
            var url = zip.readyUrl || URL.createObjectURL(zip.readyBlob);
            var size = zip.readyBlob.size, idx = zip.partIndex, count = zip.parts.length;
            var link = document.createElement('a');
            link.href = url; link.download = zip.readyFilename; link.hidden = true;
            document.body.appendChild(link); link.click(); link.remove();
            zip.readyBlob = null; zip.readyUrl = null; zip.readyFilename = null;
            window.setTimeout(function () { URL.revokeObjectURL(url); }, BLOB_REVOKE_MS);
            if (idx + 1 < count) {
                zip.partIndex = idx + 1;
                api.show('next', {
                    meta: api.fmt(api.texts.zip_part_saved, { number: idx + 1, count: count }),
                    note: api.fmt(api.texts.zip_part_note, { count: count }),
                    primary: api.fmt(api.texts.prepare, { range: api.fmt(api.texts.zip_part, { number: idx + 2, count: count }) }),
                    notice: '',
                });
            } else {
                api.show('done', {
                    meta: count > 1 ? api.fmt(api.texts.zip_part_saved, { number: count, count: count }) : api.fmt(api.texts.zip_saved, { size: api.formatBytes(size) }),
                    note: count > 1 ? api.texts.zip_parts_done : api.texts.done,
                    primary: '', notice: '',
                });
            }
        },
        run: function (api) {
            var zip = ensureZipState(api.ctx);
            if (canStream() && !api.fromGesture) { api.onDone(); showPickerReady(api); return; }
            if (canStream()) runStreaming(api, zip);
            else runParts(api, zip);
        },
    };
})();
