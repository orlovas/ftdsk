/*
 * Pažymėtų nuotraukų ir skyriaus ZIP surinkimas naršyklėje (selection-zip.js + vendor/client-zip.js + selection.js):
 * srautas per showSaveFilePicker (vienas ZIP, nesuspaustas, dublikatų pervardijimas, atšaukimas),
 * atsarginis režimas be showSaveFilePicker (dalys po ~500 MB, kartojimas po klaidos, dublikatai tarp dalių),
 * 429 Retry-After, PIN ir el. pašto pratęsimas, uždarymo nutraukimas ir CSP (script-src 'self', tingus įkėlimas).
 *
 *   CHROME=/kelias/iki/chrome node selection-zip.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const read = (file) => fs.readFileSync(path.join(ROOT, 'public', file), 'utf8');
const ASSETS = Object.fromEntries(
    ['js/favorites.js', 'js/pin.js', 'js/selection-zip.js', 'js/selection.js', 'js/vendor/client-zip.js', 'css/ftdsk.css']
        .map((file) => [`/${file}`, read(file)]),
);

const TEXTS = {
    lt: {
        open: 'Atsisiųsti', title_favorites: 'Atsisiųsti pažymėtas', title_section: 'Atsisiųsti skyrių „:name“',
        count_only: ':count nuotr.', summary: ':count nuotr. · :size', batches: ':count dal.: :ranges',
        original_note: ':size · spausdinimui', print_note: 'spausdinimui', web_note: ':size · :px px', web_px_note: ':size px',
        prepare: 'Paruošti :range', save: 'Išsaugoti :range', retry: 'Pakartoti :range',
        progress: 'Ruošiama :done / :total…', progress_btn: 'Ruošiama…', progress_note: 'Neuždaryk lango, kol nuotraukos ruošiamos.',
        ready_meta: ':range paruošta (:size)', ready_note: 'Bakstelėk „Išsaugoti :range“.',
        saved_batch: ':range perduota.', done: 'Viskas paruošta.', wait: 'Per daug užklausų. Laukiama :seconds s…',
        failed: 'Nepavyko paruošti šios dalies.', share_failed: 'Nepavyko atidaryti telefono meniu.',
        skipped: 'Praleista (:count).', all_skipped: 'Nepalaikoma.',
        web_unavailable: 'Web dydžio nėra.', empty: 'Nėra nuotraukų.', loading: 'Tikrinama…',
        close: 'Uždaryti', cancel: 'Atšaukti', expired: 'Paseno.', reload: 'Atnaujinti',
        zip_prepare: 'Atsisiųsti ZIP', zip_save: 'Išsaugoti ZIP', zip_ready_note: 'Pasirink, kur išsaugoti ZIP failą.',
        zip_part: 'ZIP :number iš :count', zip_parts: ':count ZIP dal.',
        zip_part_note: 'Archyvas padalytas į :count dal., kad naršyklė galėtų jį išsaugoti.',
        zip_part_saved: 'ZIP :number iš :count pradėtas siųsti.', zip_saved: 'ZIP išsaugotas (:size).',
        zip_parts_done: 'Visos ZIP dalys paruoštos.', zip_retry: 'Pakartoti ZIP',
        zip_retry_part: 'Pakartoti ZIP :number iš :count', zip_failed: 'Nepavyko sukurti ZIP. Bandyk dar kartą.',
    },
    en: {
        open: 'Download', title_favorites: 'Download marked', title_section: 'Download section “:name”',
        count_only: ':count photos', summary: ':count photos · :size', batches: ':count batches: :ranges',
        original_note: ':size · for printing', print_note: 'for printing', web_note: ':size · :px px', web_px_note: ':size px',
        prepare: 'Prepare :range', save: 'Save :range', retry: 'Retry :range',
        progress: 'Preparing :done / :total…', progress_btn: 'Preparing…', progress_note: 'Keep this window open while photos are prepared.',
        ready_meta: ':range ready (:size)', ready_note: 'Tap “Save :range”.',
        saved_batch: ':range handed off.', done: 'All done.', wait: 'Too many requests. Waiting :seconds s…',
        failed: 'Could not prepare this batch.', share_failed: 'Could not open the share menu.',
        skipped: 'Skipped (:count).', all_skipped: 'Unsupported.',
        web_unavailable: 'No web size.', empty: 'No photos.', loading: 'Checking…',
        close: 'Close', cancel: 'Cancel', expired: 'Expired.', reload: 'Reload',
        zip_prepare: 'Download ZIP', zip_save: 'Save ZIP', zip_ready_note: 'Choose where to save the ZIP file.',
        zip_part: 'ZIP :number of :count', zip_parts: ':count ZIP parts',
        zip_part_note: 'Split into :count parts so your browser can save it.',
        zip_part_saved: 'ZIP :number of :count download started.', zip_saved: 'ZIP saved (:size).',
        zip_parts_done: 'All ZIP parts ready.', zip_retry: 'Retry ZIP',
        zip_retry_part: 'Retry ZIP :number of :count', zip_failed: 'Could not create the ZIP. Try again.',
    },
};

const FAVORITES = {
    ask: 'action', csrf: 'test-csrf', page: 'grid', afterEmail: null,
    urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' },
    texts: {
        mark: ':number', email_title: 'Paštas', email_lead: 'Paštas', change: ':email', gone: 'Nebėra.', expired: 'Paseno.',
        reload: 'Atnaujinti', wait: 'Palauk :seconds s.', failed: 'Klaida.', hint: 'Žymėk.', marked: 'Pažymėta: :count',
        show_marked: 'Rodyti pažymėtas', limit_full: 'Pilna', filter_empty: 'Tuščia', filter_show_all: 'Visos',
        counter: ':count / :limit', submit: 'Pateikti', submitted: 'Pateikta', submitted_short: 'Pateikta',
        submit_title: 'Pateikti?', submit_lead: ':count / :limit', submit_confirm: 'Taip', download_email_lead: 'Įrašyk el. paštą.',
    },
};

const PIN_TEXTS = {
    title: 'Atsisiuntimo PIN', both_title: 'Prieš atsisiunčiant', ready_title: 'Paruošta', lead: 'Įvesk PIN.',
    email_lead: 'Įrašyk paštą.', photo: '', still_open: 'Atvira.', download: 'Atsisiųsti', saving: 'Ruošiama…',
    ready_save: 'Išsaugoti', close: 'Uždaryti', cancel: 'Atšaukti', expired: 'Paseno.', reload: 'Atnaujinti',
    checking: 'Tikrinama…', failed: 'Klaida.',
};

function parseZip(bytes) {
    const buf = Buffer.from(bytes);
    const view = new DataView(buf.buffer, buf.byteOffset, buf.byteLength);
    let eocd = -1;
    for (let i = buf.length - 22; i >= Math.max(0, buf.length - 65558); i -= 1) {
        if (view.getUint32(i, true) === 0x06054b50) { eocd = i; break; }
    }
    if (eocd === -1) throw new Error('EOCD not found');
    const count = view.getUint16(eocd + 10, true);
    let offset = view.getUint32(eocd + 16, true);
    const entries = [];
    for (let i = 0; i < count; i += 1) {
        if (view.getUint32(offset, true) !== 0x02014b50) throw new Error(`Bad CDH at ${offset}`);
        const method = view.getUint16(offset + 10, true);
        const compressedSize = view.getUint32(offset + 20, true);
        const uncompressedSize = view.getUint32(offset + 24, true);
        const nameLen = view.getUint16(offset + 28, true);
        const extraLen = view.getUint16(offset + 30, true);
        const commentLen = view.getUint16(offset + 32, true);
        const localOffset = view.getUint32(offset + 42, true);
        const name = buf.subarray(offset + 46, offset + 46 + nameLen).toString('utf8');
        if (view.getUint32(localOffset, true) !== 0x04034b50) throw new Error(`Bad LFH at ${localOffset}`);
        const localNameLen = view.getUint16(localOffset + 26, true);
        const localExtraLen = view.getUint16(localOffset + 28, true);
        const dataStart = localOffset + 30 + localNameLen + localExtraLen;
        const data = buf.subarray(dataStart, dataStart + uncompressedSize).toString('utf8');
        entries.push({ name, method, compressedSize, uncompressedSize, data });
        offset += 46 + nameLen + extraLen + commentLen;
    }
    return entries;
}

function pageHtml({ locale = 'lt', theme = '', sections, storageOrigin, pinEmail = false }) {
    const texts = TEXTS[locale];
    const csp = `default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self' ${storageOrigin}; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'`;
    const selectionConfig = {
        urls: { manifest: '/g/selection', original: '/g/__PHOTO__/download', web: '/g/__PHOTO__/web' },
        zipModuleUrl: '/js/vendor/client-zip.js',
        archiveName: 'jonas-irena',
        webPx: 2048, shareLockMs: 250, locale, missingWeb: [], sections, texts,
    };
    const pinConfig = { url: '/g/pin', email: pinEmail, digits: 4, texts: PIN_TEXTS };
    const sectionButtons = Object.keys(sections).map((name) =>
        `<div class="gallery__section-head"><h2 class="gallery__section">${name}</h2>`
        + `<div class="gallery__section-actions">`
        + `<button class="link link--button gallery__section-play" type="button" data-selection-open data-selection-scope="section" data-selection-section="${name}" hidden>${texts.open}</button>`
        + `</div></div>`,
    ).join('');
    const html = `<!doctype html><html lang="${locale}"${theme ? ` data-theme="${theme}"` : ''}><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head>
<body class="gallery"><main class="gallery__main">
    <a class="button gallery__download" href="#zip">${texts.open}</a>
    <button class="link link--button" type="button" id="favorites-email" hidden></button>
    <p id="favorites-hint" hidden></p><div id="favorites-list" hidden><p id="favorites-instruction" hidden></p></div>
    <div class="picks" id="favorites-panel">
        <div id="favorites-bar" hidden><p id="favorites-status" role="status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
        <div class="picks__row" id="favorites-row" hidden>
            <span class="picks__progress" id="favorites-progress" hidden></span>
            <span class="favorites__counter" id="favorites-counter"></span>
            <button class="link link--button" type="button" id="favorites-filter" hidden></button>
            <button class="button button--outline picks__submit" type="button" id="favorites-download" data-selection-open data-selection-scope="favorites" hidden>${texts.open}</button>
            <button class="button button--outline picks__submit" type="button" id="favorites-submit" hidden>Pateikti</button>
        </div>
        <div class="picks__row" id="favorites-done" hidden><p id="favorites-submitted" hidden></p></div>
    </div>
    ${sectionButtons}
</main>
<dialog class="dialog" id="favorites-dialog"><form class="dialog__body" id="favorites-form"><h2 id="favorites-dialog-title">x</h2><p id="favorites-dialog-lead">x</p>
    <input class="field" id="favorites-email-input" type="email" required><p id="favorites-dialog-error" role="alert" hidden></p>
    <button class="button" type="submit">Išsaugoti</button><button class="link link--button" type="button" id="favorites-dialog-cancel">Atšaukti</button></form></dialog>
<dialog class="dialog dialog--pin" id="pin-dialog"><form class="dialog__body" id="pin-form" method="post" action="/g/pin">
    <h2 class="dialog__title" id="pin-title" tabindex="-1">x</h2><p id="pin-lead">x</p>
    <div class="dialog__field" id="pin-code"><input class="field field--pin" id="pin-input" name="pin" type="text" required></div>
    <p id="pin-error" role="alert" hidden></p>
    <div class="dialog__field" id="pin-email" hidden><input class="field field--email" id="pin-email-input" type="email" disabled></div>
    <p id="pin-email-error" role="alert" hidden></p><p id="pin-note" hidden></p><p id="pin-status" role="status"></p>
    <button class="button" type="submit" id="pin-primary">OK</button><button class="link link--button" type="button" id="pin-secondary">X</button>
</form></dialog>
<dialog class="dialog dialog--pin" id="selection-dialog" aria-labelledby="selection-title"><div class="dialog__body">
    <h2 class="dialog__title display-font" id="selection-title" tabindex="-1"></h2>
    <p class="muted" id="selection-meta" hidden></p><p id="selection-note" hidden></p>
    <div class="gallery__sizes selection__sizes" id="selection-sizes" role="group" hidden>
        <button class="zip__size selection__size" type="button" id="selection-size-original" data-selection-size="original" aria-pressed="true"><span class="zip__size-name">${locale === 'lt' ? 'Spausdinimui' : 'For printing'}</span><span class="muted small" id="selection-original-note"></span></button>
        <button class="zip__size selection__size" type="button" id="selection-size-web" data-selection-size="web" aria-pressed="false"><span class="zip__size-name">${locale === 'lt' ? 'Telefonui ir soc. tinklams' : 'For phone and social media'}</span><span class="muted small" id="selection-web-note"></span></button>
    </div>
    <div class="selection__progress" id="selection-progress" hidden><p role="status" id="selection-progress-text"></p><div class="meter"><div class="meter__fill" id="selection-fill"></div></div></div>
    <p class="error" id="selection-error" role="alert" hidden></p><p class="muted small" id="selection-notice" role="status" hidden></p>
    <div class="actions selection__actions"><button class="button" type="button" id="selection-primary"></button><button class="link link--button" type="button" id="selection-secondary">${texts.cancel}</button></div>
</div></dialog>
<script type="application/json" id="favorites-config">${JSON.stringify(FAVORITES)}</script>
<script type="application/json" id="pin-config">${JSON.stringify(pinConfig)}</script>
<script type="application/json" id="selection-config">${JSON.stringify(selectionConfig)}</script>
<script src="/js/favorites.js" defer></script><script src="/js/pin.js" defer></script><script src="/js/selection-zip.js" defer></script><script src="/js/selection.js" defer></script>
</body></html>`;
    return { html, csp };
}

function assert(cond, msg) { if (!cond) throw new Error(msg); }

let server, storage, browser, baseUrl, storageOrigin, handler, storageHandler, clientZipRequests = 0;

function listen(s) { return new Promise((resolve) => s.listen(0, '127.0.0.1', () => resolve(`http://127.0.0.1:${s.address().port}`))); }

async function newPage(url, viewport = { width: 1440, height: 900 }, initFn = null) {
    const page = await browser.newPage();
    await page.setViewport(viewport);
    const errors = [];
    page.on('console', (m) => { if (m.type() === 'error') errors.push(`${m.text()} (${m.location()?.url || ''})`); });
    page.on('pageerror', (e) => errors.push(e.message));
    if (initFn) await page.evaluateOnNewDocument(initFn);
    await page.goto(url, { waitUntil: 'load' });
    return { page, errors };
}

const waitText = (page, sel, text) => page.waitForFunction((s, t) => document.querySelector(s)?.textContent.includes(t), { timeout: 10000 }, sel, text);
const textOf = (page, sel) => page.$eval(sel, (e) => e.textContent);

function installPickerMock(cancelFirst = false) {
    window.__pickerCalls = 0;
    window.__savedName = null;
    window.__savedBytes = [];
    window.__aborted = false;
    window.showSaveFilePicker = async (opts) => {
        window.__pickerCalls += 1;
        window.__savedName = opts.suggestedName;
        if (cancelFirst && window.__pickerCalls === 1) throw new DOMException('cancelled', 'AbortError');
        return {
            async createWritable() {
                const chunks = [];
                return new WritableStream({
                    write(chunk) { chunks.push(chunk instanceof Uint8Array ? chunk : new Uint8Array(chunk)); },
                    close() {
                        const total = chunks.reduce((s, c) => s + c.length, 0);
                        const merged = new Uint8Array(total);
                        let pos = 0;
                        for (const c of chunks) { merged.set(c, pos); pos += c.length; }
                        window.__savedBytes = Array.from(merged);
                    },
                    abort() { window.__aborted = true; },
                });
            },
        };
    };
}

function installFallbackMock() {
    window.showSaveFilePicker = undefined;
    window.__downloads = [];
    const blobs = new Map();
    const origCreate = URL.createObjectURL.bind(URL);
    URL.createObjectURL = function (blob) {
        const url = origCreate(blob);
        blobs.set(url, blob);
        return url;
    };
    const origClick = HTMLAnchorElement.prototype.click;
    HTMLAnchorElement.prototype.click = function () {
        if (this.download && this.href.startsWith('blob:') && blobs.has(this.href)) {
            const filename = this.download;
            const blob = blobs.get(this.href);
            window.__downloads.push(blob.arrayBuffer().then((buf) => ({ filename, bytes: Array.from(new Uint8Array(buf)) })));
            return;
        }
        return origClick.call(this);
    };
}

const SHOTS = process.env.SHOTS || '';

async function run() {
    storage = http.createServer((req, res) => storageHandler(req, res));
    storageOrigin = await listen(storage);
    server = http.createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        if (url.pathname === '/favicon.ico') { res.writeHead(204); res.end(); return; }
        if (url.pathname === '/fonts/archivo-var.woff2') {
            res.writeHead(200, { 'Content-Type': 'font/woff2' });
            res.end(fs.readFileSync(path.join(ROOT, 'public/fonts/archivo-var.woff2')));
            return;
        }
        if (url.pathname === '/js/vendor/client-zip.js') clientZipRequests += 1;
        if (ASSETS[url.pathname]) {
            res.writeHead(200, { 'Content-Type': url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript; charset=utf-8' });
            res.end(ASSETS[url.pathname]);
            return;
        }
        handler(req, res, url);
    });
    baseUrl = await listen(server);
    browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox', '--disable-dev-shm-usage'] });

    const passed = [];
    const test = async (name, fn) => { await fn(); passed.push(name); console.log(`PASS ${name}`); };

    await test('streaming showSaveFilePicker writes uncompressed ZIP with dedup names and lazy-loads client-zip', async () => {
        clientZipRequests = 0;
        const files = [
            { id: '1', name: 'Ceremonija_a.jpg', bytes: 10 },
            { id: '2', name: 'ceremonija_a.JPG', bytes: 10 },
            { id: '3', name: 'Ceremonija_a.jpg', bytes: 10 },
            { id: '4', name: 'photo (2).jpg', bytes: 10 },
            { id: '5', name: 'photo (2).jpg', bytes: 10 },
            { id: '6', name: 'noext', bytes: 5 },
            { id: '7', name: 'noext', bytes: 5 },
        ];
        storageHandler = (req, res) => {
            const id = req.url.slice(1);
            res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl });
            res.end(`payload-${id}`);
        };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { Ceremonija: { count: files.length, originalBytes: 60, webBytes: 30, allWeb: true } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp });
                res.end(html); return;
            }
            if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files })); return; }
            const m = url.pathname.match(/^\/g\/([^/]+)\/download$/);
            if (m) { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/${m[1]}`, name: files.find((f) => f.id === m[1]).name, type: 'image/jpeg' })); return; }
            res.writeHead(404); res.end();
        };

        const { page, errors } = await newPage(`${baseUrl}/`, { width: 1440, height: 900 }, () => { window.__install = true; });
        await page.evaluate(installPickerMock, false);
        assert(clientZipRequests === 0, `client-zip loaded eagerly (${clientZipRequests})`);
        await page.click('[data-selection-scope="section"]');
        await waitText(page, '#selection-primary', 'Atsisiųsti ZIP');
        assert(clientZipRequests === 0, 'client-zip loaded before clicking download');
        await page.click('#selection-primary');
        await waitText(page, '#selection-primary', 'Išsaugoti ZIP');
        assert(await page.evaluate(() => window.__pickerCalls) === 0, 'showSaveFilePicker called before fresh gesture');
        await page.click('#selection-primary');
        await waitText(page, '#selection-note', 'Viskas paruošta.');
        const saved = await page.evaluate(() => ({ name: window.__savedName, bytes: window.__savedBytes }));
        assert(saved.name === 'jonas-irena-ceremonija.zip', `Unexpected suggestedName: ${saved.name}`);
        const entries = parseZip(saved.bytes);
        assert(entries.map((e) => e.name).join('|') === 'Ceremonija_a.jpg|ceremonija_a (2).JPG|Ceremonija_a (3).jpg|photo (2).jpg|photo (2) (2).jpg|noext|noext (2)', `Bad names: ${entries.map((e) => e.name)}`);
        assert(entries.every((e) => e.method === 0), 'ZIP entry was compressed');
        assert(entries.every((e, i) => e.data === `payload-${files[i].id}`), 'ZIP payload mismatch');
        assert(clientZipRequests >= 1, 'client-zip was not fetched');
        assert(errors.length === 0, `Console/CSP errors: ${errors.join('; ')}`);
        await page.close();
    });

    await test('showSaveFilePicker AbortError stays ready without error and retry succeeds', async () => {
        const files = [{ id: '1', name: 'a.jpg', bytes: 8 }];
        storageHandler = (req, res) => { res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl }); res.end('ok-bytes'); };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { A: { count: 1, originalBytes: 8, webBytes: 4, allWeb: false } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
            }
            if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files })); return; }
            if (url.pathname === '/g/1/download') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/1`, name: 'a.jpg', type: 'image/jpeg' })); return; }
            res.writeHead(404); res.end();
        };
        const { page, errors } = await newPage(`${baseUrl}/`);
        await page.evaluate(installPickerMock, true);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await waitText(page, '#selection-primary', 'Išsaugoti ZIP');
        await page.click('#selection-primary');
        await page.waitForFunction(() => window.__pickerCalls === 1);
        assert(await page.$eval('#selection-error', (e) => e.hidden), 'Error shown after picker cancel');
        assert((await textOf(page, '#selection-primary')).includes('Išsaugoti ZIP'), 'Did not stay on Save ZIP');
        await page.click('#selection-primary');
        await waitText(page, '#selection-note', 'Viskas paruošta.');
        assert(parseZip(await page.evaluate(() => window.__savedBytes))[0].data === 'ok-bytes', 'Retry did not save');
        assert(errors.length === 0, `Errors: ${errors.join('; ')}`);
        await page.close();
    });

    await test('fallback without showSaveFilePicker splits at 500 MB, deduplicates across parts, retries failed part', async () => {
        const MB = 1024 * 1024;
        const files = [
            { id: '1', name: 'dup.jpg', bytes: 200 * MB },
            { id: '2', name: 'two.jpg', bytes: 200 * MB },
            { id: '3', name: 'dup.jpg', bytes: 200 * MB },
        ];
        let failThree = true;
        const hits = [];
        storageHandler = (req, res) => {
            const id = req.url.slice(1);
            hits.push(id);
            if (id === '3' && failThree) { failThree = false; res.writeHead(500, { 'Access-Control-Allow-Origin': baseUrl }); res.end(); return; }
            res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl });
            res.end(`part-data-${id}`);
        };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { Gala: { count: 3, originalBytes: 600 * MB, webBytes: 60 * MB, allWeb: true } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
            }
            if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files })); return; }
            const m = url.pathname.match(/^\/g\/([^/]+)\/download$/);
            if (m) { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/${m[1]}`, name: files.find((f) => f.id === m[1]).name, type: 'image/jpeg' })); return; }
            res.writeHead(404); res.end();
        };
        const { page, errors } = await newPage(`${baseUrl}/`, { width: 1440, height: 900 }, installFallbackMock);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await waitText(page, '#selection-primary', 'ZIP 2 iš 2');
        await page.click('#selection-primary');
        await waitText(page, '#selection-primary', 'Pakartoti ZIP 2 iš 2');
        assert(await page.$eval('#selection-sizes', (e) => e.hidden), 'Size buttons visible on part 2 error');
        await page.click('#selection-primary');
        await waitText(page, '#selection-note', 'Visos ZIP dalys paruoštos.');
        const downloads = await page.evaluate(() => Promise.all(window.__downloads));
        assert(downloads.length === 2, `Expected 2 downloads, got ${downloads.length}`);
        assert(downloads[0].filename === 'jonas-irena-gala-1.zip', `Bad part 1 name: ${downloads[0].filename}`);
        assert(downloads[1].filename === 'jonas-irena-gala-2.zip', `Bad part 2 name: ${downloads[1].filename}`);
        assert(parseZip(downloads[0].bytes).map((e) => e.name).join('|') === 'dup.jpg|two.jpg', 'Bad part 1 entries');
        assert(parseZip(downloads[1].bytes).map((e) => e.name).join('|') === 'dup (2).jpg', 'Bad part 2 dedup name after retry');
        assert(hits.join(',') === '1,2,3,3', `Expected only part 2 retried, got hits: ${hits}`);
        assert(errors.filter((e) => !e.includes('500')).length === 0, `Errors: ${errors.join('; ')}`);
        await page.close();
    });

    await test('429 Retry-After waits and completes fallback ZIP', async () => {
        let limited = true;
        storageHandler = (req, res) => { res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl }); res.end('retry-ok'); };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { A: { count: 1, originalBytes: 8, webBytes: 4, allWeb: false } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
            }
            if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files: [{ id: '1', name: 'a.jpg', bytes: 8 }] })); return; }
            if (url.pathname === '/g/1/download') {
                if (limited) { limited = false; res.writeHead(429, { 'Retry-After': '1', 'Content-Type': 'application/json' }); res.end('{}'); return; }
                res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/1`, name: 'a.jpg', type: 'image/jpeg' })); return;
            }
            res.writeHead(404); res.end();
        };
        const { page, errors } = await newPage(`${baseUrl}/`, { width: 1440, height: 900 }, installFallbackMock);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await waitText(page, '#selection-progress-text', 'Laukiama 1 s');
        await waitText(page, '#selection-meta', 'ZIP išsaugotas');
        const downloads = await page.evaluate(() => Promise.all(window.__downloads));
        assert(parseZip(downloads[0].bytes)[0].data === 'retry-ok', '429 retry content mismatch');
        assert(errors.filter((e) => !e.includes('429')).length === 0, `Errors: ${errors.join('; ')}`);
        await page.close();
    });

    await test('PIN and email resume in streaming ZIP mode without auto-calling showSaveFilePicker', async () => {
        let needPin = true, needEmail = true;
        storageHandler = (req, res) => { res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl }); res.end('auth-zip'); };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { A: { count: 1, originalBytes: 8, webBytes: 4, allWeb: false } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
            }
            if (url.pathname === '/g/favorites' && req.method === 'GET') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/favorites/guest') { needEmail = false; res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: 'g@example.test', marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/pin') { needPin = false; res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ ok: true })); return; }
            if (url.pathname === '/g/selection') {
                if (needPin) { res.writeHead(403, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ error: 'download_pin_required' })); return; }
                if (needEmail) { res.writeHead(403, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ error: 'download_email_required', message: 'El. paštas' })); return; }
                res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files: [{ id: '1', name: 'a.jpg', bytes: 8 }] })); return;
            }
            if (url.pathname === '/g/1/download') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/1`, name: 'a.jpg', type: 'image/jpeg' })); return; }
            res.writeHead(404); res.end();
        };
        const { page, errors } = await newPage(`${baseUrl}/`);
        await page.evaluate(installPickerMock, false);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForSelector('#pin-dialog[open]');
        await page.type('#pin-input', '1234');
        await page.click('#pin-primary');
        await page.waitForSelector('#favorites-dialog[open]');
        await page.type('#favorites-email-input', 'g@example.test');
        await page.click('#favorites-form button[type="submit"]');
        await waitText(page, '#selection-primary', 'Išsaugoti ZIP');
        assert(await page.evaluate(() => window.__pickerCalls) === 0, 'Picker opened without gesture after auth');
        await page.click('#selection-primary');
        await waitText(page, '#selection-note', 'Viskas paruošta.');
        assert(parseZip(await page.evaluate(() => window.__savedBytes))[0].data === 'auth-zip', 'Auth ZIP payload mismatch');
        assert(errors.filter((e) => !e.includes('403')).length === 0, `Errors: ${errors.join('; ')}`);
        await page.close();
    });

    await test('closing dialog aborts in-flight ZIP request cleanly', async () => {
        let aborted = false;
        storageHandler = (req, res) => { req.on('close', () => { if (!res.writableEnded) aborted = true; }); };
        handler = (req, res, url) => {
            if (url.pathname === '/') {
                const { html, csp } = pageHtml({ sections: { A: { count: 1, originalBytes: 8, webBytes: 4, allWeb: false } }, storageOrigin });
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
            }
            if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
            if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files: [{ id: '1', name: 'a.jpg', bytes: 8 }] })); return; }
            if (url.pathname === '/g/1/download') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/1`, name: 'a.jpg', type: 'image/jpeg' })); return; }
            res.writeHead(404); res.end();
        };
        const { page, errors } = await newPage(`${baseUrl}/`, { width: 1440, height: 900 }, installFallbackMock);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await waitText(page, '#selection-progress-text', 'Ruošiama 0 / 1');
        await page.click('#selection-secondary');
        await new Promise((r) => setTimeout(r, 150));
        assert(aborted, 'In-flight storage request was not aborted on close');
        assert(errors.length === 0, `Errors: ${errors.join('; ')}`);
        await page.close();
    });

    if (SHOTS) {
        fs.mkdirSync(SHOTS, { recursive: true });
        const MB = 1024 * 1024;
        const files = [{ id: '1', name: 'a.jpg', bytes: 300 * MB }, { id: '2', name: 'b.jpg', bytes: 300 * MB }];
        storageHandler = (req, res) => { res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': baseUrl }); res.end('shot'); };
        for (const [locale, width, theme, mode] of [
            ['lt', 390, 'light', 'fallback-next'],
            ['en', 390, 'dark', 'fallback-next'],
            ['lt', 1440, 'light', 'stream-ready'],
            ['en', 1440, 'dark', 'stream-ready'],
        ]) {
            handler = (req, res, url) => {
                if (url.pathname === '/') {
                    const { html, csp } = pageHtml({ locale, theme, sections: { Ceremonija: { count: 2, originalBytes: 600 * MB, webBytes: 40 * MB, allWeb: true } }, storageOrigin });
                    res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': csp }); res.end(html); return;
                }
                if (url.pathname === '/g/favorites') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ guest: null, marks: [], submitted: false, limit: null, locked: false })); return; }
                if (url.pathname === '/g/selection') { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ files })); return; }
                const m = url.pathname.match(/^\/g\/([^/]+)\/download$/);
                if (m) { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ url: `${storageOrigin}/${m[1]}`, name: 'a.jpg', type: 'image/jpeg' })); return; }
                res.writeHead(404); res.end();
            };
            const { page } = await newPage(`${baseUrl}/`, { width, height: width === 390 ? 844 : 900 }, mode === 'fallback-next' ? installFallbackMock : installPickerMock);
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await waitText(page, '#selection-primary', mode === 'fallback-next' ? (locale === 'lt' ? 'ZIP 2 iš 2' : 'ZIP 2 of 2') : (locale === 'lt' ? 'Išsaugoti ZIP' : 'Save ZIP'));
            await page.screenshot({ path: path.join(SHOTS, `zip-${width}-${locale}-${theme}.png`) });
            await page.close();
        }
        console.log(`SHOTS saved to ${SHOTS}`);
    }

    console.log(`ALL ${passed.length} PASSED`);
}

try { await run(); } finally {
    if (browser) await browser.close();
    if (server) server.close();
    if (storage) storage.close();
}
