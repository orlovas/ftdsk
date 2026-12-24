/*
 * Pažymėtų nuotraukų ir skyriaus atsisiuntimas telefone (selection.js + pin.js + favorites.js):
 * dalys po 20, 200 MB riba, 320/360 px juosta, meniu atšaukimas (AbortError), 429 Retry-After (ir ant manifest),
 * PIN (atšaukimas, neteisingas, su el. paštu), el. paštas, HEIC praleidimas prieš siuntimą ir visa HEIC dalis,
 * tikras cross-origin /web nukreipimas, dalies kartojimas po klaidos, užklausų ir 429 laukimo nutraukimas uždarius langą.
 *
 *   CHROME=/kelias/iki/chrome node selection.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const read = (file) => fs.readFileSync(path.join(ROOT, 'public', file), 'utf8');
const ASSETS = Object.fromEntries(['js/favorites.js', 'js/pin.js', 'js/selection.js', 'css/ftdsk.css'].map((file) => [`/${file}`, read(file)]));
// Failai pradedami ne dažniau kaip kas sekundę. Tikras tempas tikrinamas atskiroje grupėje, kitur jo nelaukiama.
const FILE_GAP = 'var FILE_GAP_MS = 1000;';
export function unpaced(script) {
    if (!script.includes(FILE_GAP)) throw new Error('selection.js: nerasta FILE_GAP_MS');
    return script.replace(FILE_GAP, 'var FILE_GAP_MS = 0;');
}
const UNPACED = unpaced(ASSETS['/js/selection.js']);

const TEXTS = {
    open: 'Atsisiųsti', title_favorites: 'Atsisiųsti pažymėtas', title_section: 'Atsisiųsti skyrių „:name“',
    count_only: ':count nuotr.', summary: ':count nuotr. · :size', batches: ':count dal.: :ranges',
    original_note: ':size · :label', original_label: 'originalas', web_note: ':size · :px px', web_px_note: ':size px',
    prepare: 'Paruošti :range', save: 'Išsaugoti :range', retry: 'Pakartoti :range',
    progress: 'Ruošiama :done / :total…', progress_btn: 'Ruošiama…', progress_note: 'Neuždaryk lango.',
    ready_meta: ':range paruošta (:size)', ready_note: 'Bakstelėk „Išsaugoti :range“.',
    saved_batch: ':range perduota.', done: 'Viskas paruošta.', wait: 'Per daug užklausų. Laukiama :seconds s…',
    failed: 'Nepavyko paruošti šios dalies.', share_failed: 'Nepavyko atidaryti telefono meniu.',
    skipped: 'Dalis failų čia nepalaikomi ir praleisti (:count).', all_skipped: 'Nė vienas šios dalies failas čia nepalaikomas.',
    web_unavailable: 'Web dydžio nėra.', empty: 'Nėra nuotraukų.', loading: 'Tikrinama…',
    close: 'Uždaryti', cancel: 'Atšaukti', expired: 'Paseno.', reload: 'Atnaujinti',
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

function pageHtml(sections, missingWeb, pinEmail, storageOrigin) {
    const csp = `default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self' ${storageOrigin}; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'`;
    const selectionConfig = {
        urls: { manifest: '/g/selection', original: '/g/__PHOTO__/download', web: '/g/__PHOTO__/web' },
        webPx: 2048, shareLockMs: 250, locale: 'lt', missingWeb, sections, texts: TEXTS,
    };
    const pinConfig = { url: '/g/pin', email: pinEmail, digits: 4, texts: PIN_TEXTS };
    const sectionButtons = Object.keys(sections).map((name) =>
        `<div class="gallery__section-head"><h2 class="gallery__section">${name}</h2>`
        + `<div class="gallery__section-actions">`
        + `<button class="link link--button gallery__section-play" type="button" data-selection-open data-selection-scope="section" data-selection-section="${name}" hidden>Atsisiųsti</button>`
        + `<button class="link link--button gallery__section-play" type="button" data-slideshow-open data-slideshow-section="${name}" hidden>Peržiūrėti</button>`
        + `</div></div>`,
    ).join('');

    const html = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head>
<body class="gallery"><main class="gallery__main">
    <a class="button gallery__download" href="#zip">Atsisiųsti</a>
    <button class="link link--button" type="button" id="favorites-email" hidden></button>
    <p id="favorites-hint" hidden></p><div id="favorites-list" hidden><p id="favorites-instruction" hidden></p></div>
    <div class="picks" id="favorites-panel">
        <div id="favorites-bar" hidden><p id="favorites-status" role="status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
        <div class="picks__row" id="favorites-row" hidden>
            <span class="picks__progress" id="favorites-progress" hidden></span>
            <span class="favorites__counter" id="favorites-counter"></span>
            <button class="link link--button" type="button" id="favorites-filter" hidden></button>
            <button class="button button--outline picks__submit" type="button" id="favorites-download" data-selection-open data-selection-scope="favorites" hidden>Atsisiųsti</button>
            <button class="button button--outline picks__submit" type="button" id="favorites-submit" hidden>Pateikti</button>
        </div>
        <div class="picks__row picks__row--done" id="favorites-done" hidden>
            <svg class="picks__check" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12.5l5.5 5.5L20 7"/></svg>
            <p class="favorites__submitted" tabindex="-1" id="favorites-submitted" role="status" hidden>Pateikta</p>
            <button class="button button--outline picks__submit" type="button" id="favorites-download-done" data-selection-open data-selection-scope="favorites" hidden>Atsisiųsti</button>
        </div>
    </div>
    <ul class="grid" data-section=""><li class="grid__item" id="p2"><button class="heart" type="button" data-heart="p2" aria-pressed="false" hidden><svg class="heart__icon" viewBox="0 0 24 24"></svg></button></li></ul>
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
    <h2 class="dialog__title" id="selection-title" tabindex="-1"></h2>
    <p class="muted" id="selection-meta" hidden></p><p id="selection-note" hidden></p>
    <div class="gallery__sizes selection__sizes" id="selection-sizes" role="group" hidden>
        <button class="zip__size selection__size" type="button" id="selection-size-original" data-selection-size="original" aria-pressed="true"><span class="zip__size-name">Spausdinimui</span><span class="muted small" id="selection-original-note"></span></button>
        <button class="zip__size selection__size" type="button" id="selection-size-web" data-selection-size="web" aria-pressed="false"><span class="zip__size-name">Web</span><span class="muted small" id="selection-web-note"></span></button>
    </div>
    <div class="selection__progress" id="selection-progress" hidden><p role="status" id="selection-progress-text"></p><div class="meter"><div class="meter__fill" id="selection-fill"></div></div></div>
    <p class="error" id="selection-error" role="alert" hidden></p>
    <p class="muted small" id="selection-notice" role="status" hidden></p>
    <div class="actions selection__actions"><button class="button" type="button" id="selection-primary"></button><button class="link link--button" type="button" id="selection-secondary">Atšaukti</button></div>
</div></dialog>
<script type="application/json" id="favorites-config">${JSON.stringify(FAVORITES)}</script>
<script type="application/json" id="pin-config">${JSON.stringify(pinConfig)}</script>
<script type="application/json" id="selection-config">${JSON.stringify(selectionConfig)}</script>
<script src="/js/favorites.js" defer></script><script src="/js/pin.js" defer></script><script src="/js/selection.js" defer></script>
</body></html>`;
    return { html, csp };
}

function listen(handler) {
    return new Promise((resolve) => {
        const server = http.createServer(handler);
        server.listen(0, '127.0.0.1', () => resolve({ server, origin: `http://127.0.0.1:${server.address().port}` }));
    });
}

async function startServers() {
    const storageLog = [];
    const storage = await listen((req, res) => {
        storageLog.push(req.url);
        res.writeHead(200, { 'Content-Type': 'image/jpeg', 'Access-Control-Allow-Origin': '*' });
        res.end('IMGDATA');
    });

    const fresh = () => ({
        files: [], marks: [], guest: null, needsPin: false, needsEmail: false, pinEmail: false,
        rateLimitManifestOnce: false, rateLimitOnce: null, failStorageOnce: false, slowFileId: null, slowMs: 0,
        aborted: [], list: null, paced: false, refuse: null, goneId: null, scriptMs: 0, markMs: 0, times: [], sections: { Ceremonija: { count: 1, originalBytes: 1000, webBytes: 200, allWeb: true } },
        missingWeb: [], log: [], storageLog,
    });
    const mock = { ...fresh(), reset(changes = {}) { storageLog.length = 0; Object.assign(this, fresh(), changes); } };
    const body = async (req) => { let raw = ''; for await (const c of req) raw += c; return raw; };

    const app = await listen(async (req, res) => {
        const u = new URL(req.url, 'http://127.0.0.1');
        const p = u.pathname;
        const send = (status, type, content, headers = {}) => { res.writeHead(status, { 'Content-Type': type, ...headers }); res.end(content); };
        const json = (status, content, headers = {}) => send(status, 'application/json', JSON.stringify(content), headers);

        if (p === '/js/selection.js' && mock.scriptMs) await new Promise((resolve) => setTimeout(resolve, mock.scriptMs));
        if (p === '/js/selection.js' && !mock.paced) return send(200, 'application/javascript; charset=utf-8', UNPACED);
        if (ASSETS[p]) return send(200, p.endsWith('.css') ? 'text/css' : 'application/javascript; charset=utf-8', ASSETS[p]);
        if (p === '/gallery') {
            const { html, csp } = pageHtml(mock.sections, mock.missingWeb, mock.pinEmail, storage.origin);
            return send(200, 'text/html; charset=utf-8', html, { 'Content-Security-Policy': csp });
        }
        if (p === '/g/favorites') return json(200, { guest: mock.guest ? { email: mock.guest } : null, ask: mock.needsEmail ? 'download' : 'action', marks: mock.marks, list: mock.list });
        if (p === '/g/favorites/guest') {
            mock.guest = JSON.parse(await body(req)).email;
            mock.needsEmail = false;
            return json(200, { guest: { email: mock.guest }, ask: 'action', marks: mock.marks, list: null });
        }
        if (p === '/g/pin') {
            const raw = await body(req);
            if (raw.includes('1234')) { mock.needsPin = false; res.writeHead(204); return res.end(); }
            return json(422, { error: 'pin_wrong', message: 'PIN neteisingas.' });
        }
        if (p === '/g/selection') {
            mock.log.push(`MANIFEST:${u.search}`);
            if (mock.rateLimitManifestOnce) { mock.rateLimitManifestOnce = false; return json(429, {}, { 'Retry-After': '1' }); }
            if (mock.refuse) return json(403, mock.refuse);
            if (mock.needsPin) return json(403, { error: 'download_pin_required', message: 'Reikia PIN.' });
            if (mock.needsEmail) return json(403, { error: 'download_email_required', message: 'Reikia pašto.' });
            if (u.searchParams.get('scope') === 'favorites' && !mock.guest) return json(403, { error: 'email_required', message: 'Reikia pašto.' });
            return json(200, { files: mock.files });
        }
        const mark = req.method === 'PUT' && p.match(/^\/g\/favorites\/([^/]+)$/);
        if (mark) {
            await new Promise((resolve) => setTimeout(resolve, mock.markMs));
            mock.marks = [...mock.marks, mark[1]];
            mock.log.push(`MARKED:${mark[1]}`);
            return json(200, { marked: true, count: mock.marks.length, limit: null });
        }
        const dl = p.match(/^\/g\/([^/]+)\/(download|web)$/);
        if (dl) {
            const [, id, kind] = dl;
            mock.log.push(`${kind.toUpperCase()}:${id}`);
            mock.times.push(Date.now());
            if (mock.goneId === id) return json(404, { message: '' });
            if (mock.rateLimitOnce === id) { mock.rateLimitOnce = null; return json(429, {}, { 'Retry-After': '1' }); }
            if (mock.slowFileId === id) {
                await new Promise((resolve) => {
                    const t = setTimeout(resolve, mock.slowMs);
                    res.on('close', () => { if (!res.writableEnded) { clearTimeout(t); mock.aborted.push(id); resolve(); } });
                });
                if (res.writableEnded || res.destroyed) return;
            }
            const file = mock.files.find((f) => f.id === id);
            if (kind === 'web') {
                res.writeHead(302, { Location: `${storage.origin}/p/${encodeURIComponent(id)}.jpg` });
                return res.end();
            }
            if (mock.failStorageOnce && id === 'p2') {
                mock.failStorageOnce = false;
                return json(200, { url: `${storage.origin.replace(/\d+$/, '1')}/fail`, name: file.name, type: 'image/jpeg' });
            }
            return json(200, { url: `${storage.origin}/o/${encodeURIComponent(file.name)}`, name: file.name, type: file.name.endsWith('.heic') ? 'image/heic' : 'image/jpeg' });
        }
        return send(404, 'text/plain', 'not found');
    });

    return { app: app.server, storage: storage.server, mock, baseUrl: app.origin };
}

function assert(cond, msg, problems) { if (!cond) problems.push(msg); }

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1 Mobile/15E148 Safari/604.1';
const ANDROID = 'Mozilla/5.0 (Linux; Android 16) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Mobile Safari/537.36';

async function openPhone(browser, baseUrl, opts = {}) {
    const page = await browser.newPage();
    await page.setUserAgent(opts.android ? ANDROID : IPHONE);
    await page.setViewport({ width: opts.width || 390, height: 844, isMobile: true, hasTouch: true });
    await page.evaluateOnNewDocument(({ shareOutcomes, rejectHeic, android }) => {
        window.__shares = [];
        window.__shareIdx = 0;
        const origMM = window.matchMedia.bind(window);
        window.matchMedia = (q) => q === '(pointer: coarse)' ? { matches: true, media: q, addListener() {}, removeListener() {} } : origMM(q);
        navigator.canShare = ({ files }) => !!(files && files.length > 0 && files.every((f) => !(rejectHeic && f.name.endsWith('.heic'))));
        navigator.share = ({ files }) => {
            window.__shares.push(files.map((f) => f.name));
            const outcome = shareOutcomes[window.__shareIdx++] || 'ok';
            // Chromium riba (navigator_share.cc); canShare() jos nemato.
            if (android && files.length > 10) return Promise.reject(Object.assign(new Error('limit'), { name: 'NotAllowedError' }));
            if (outcome === 'late') return new Promise((resolve) => { window.__finishLate = resolve; });
            if (outcome === 'abort') return Promise.reject(Object.assign(new Error('cancel'), { name: 'AbortError' }));
            return Promise.resolve();
        };
    }, { shareOutcomes: opts.shareOutcomes || [], rejectHeic: !!opts.rejectHeic, android: !!opts.android });
    await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
    await page.waitForSelector('[data-selection-scope="section"]:not([hidden])');
    return page;
}

async function runGroup(name, fn) {
    const problems = [];
    try { await fn(problems); } catch (e) { problems.push(e.message); }
    if (problems.length) { console.error(`FAIL: ${name}\n  - ${problems.join('\n  - ')}`); return 1; }
    console.log(`PASS: ${name}`);
    return 0;
}

export async function selectionChecks(browser) {
    const { app, storage, mock, baseUrl } = await startServers();
    let failed = 0;

    try {
        failed += await runGroup('batches 1-20 and 21-25, focus on done', async (problems) => {
            const files = Array.from({ length: 25 }, (_, i) => ({ id: `p${i + 1}`, name: `IMG_${i + 1}.jpg`, bytes: 1024 }));
            mock.reset({ files, sections: { Ceremonija: { count: 25, originalBytes: 25600, webBytes: 5000, allWeb: true } } });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            await page.waitForSelector('#selection-dialog[open]');
            assert((await page.$eval('#selection-primary', (el) => el.textContent)) === 'Paruošti 1–20', 'pirmas mygtukas turi būti Paruošti 1–20', problems);
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–20');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Paruošti 21–25');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 21–25');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-note').textContent === 'Viskas paruošta.');
            assert(await page.evaluate(() => document.activeElement?.id === 'selection-secondary'), 'done fokusas turi eiti ant Uždaryti', problems);
            const shares = await page.evaluate(() => window.__shares);
            assert(shares.length === 2 && shares[0].length === 20 && shares[1].length === 5, `netikėtos dalys: ${JSON.stringify(shares.map((s) => s.length))}`, problems);
            await page.close();
        });

        failed += await runGroup('favorites button 320px/360px layout, single black button, hidden web toggle', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], marks: ['p1'], missingWeb: ['p1'] });
            for (const width of [320, 360]) {
                const page = await openPhone(browser, baseUrl, { width });
                await page.waitForSelector('#favorites-download:not([hidden])');
                const info = await page.evaluate(() => {
                    const f = document.getElementById('favorites-filter').getBoundingClientRect();
                    const d = document.getElementById('favorites-download').getBoundingClientRect();
                    const black = [...document.querySelectorAll('.gallery__download, #favorites-download, #favorites-submit')].filter((el) => el.getClientRects().length > 0 && !el.classList.contains('button--outline'));
                    return { filterW: f.width, dlRight: d.right, vw: innerWidth, blackCount: black.length, overflow: document.documentElement.scrollWidth > innerWidth };
                });
                assert(info.filterW >= 100 && info.dlRight <= info.vw && !info.overflow && info.blackCount === 1, `${width}px: ${JSON.stringify(info)}`, problems);
                await page.click('#favorites-download');
                await page.waitForSelector('#selection-dialog[open]');
                assert(await page.evaluate(() => document.getElementById('selection-sizes').hidden), 'web pasirinkimas turi būti paslėptas', problems);
                assert((await page.$eval('#selection-meta', (el) => el.textContent)) === '1 nuotr.', 'turi rodyti pažymėtų skaičių', problems);
                await page.close();
            }
        });

        failed += await runGroup('cancel share menu keeps batch ready', async (problems) => {
            const files = [{ id: 'p1', name: 'a.jpg', bytes: 100 }, { id: 'p2', name: 'b.jpg', bytes: 100 }];
            mock.reset({ files, sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
            const page = await openPhone(browser, baseUrl, { shareOutcomes: ['abort', 'ok'] });
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
            const beforeDl = mock.log.filter((l) => l.startsWith('DOWNLOAD:')).length;
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-note').textContent === 'Viskas paruošta.');
            assert(beforeDl === 2 && mock.log.filter((l) => l.startsWith('DOWNLOAD:')).length === 2, 'neturi siųstis iš naujo', problems);
            await page.close();
        });

        failed += await runGroup('429 Retry-After waits on manifest and file and shows message', async (problems) => {
            const files = [{ id: 'p1', name: 'a.jpg', bytes: 100 }, { id: 'p2', name: 'b.jpg', bytes: 100 }];
            mock.reset({ files, rateLimitManifestOnce: true, rateLimitOnce: 'p2', sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            const t0 = Date.now();
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-notice').textContent.includes('Laukiama 1 s'));
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
            assert(Date.now() - t0 >= 1900, 'turi laukti 2 kartus po 1 s', problems);
            assert(mock.log.filter((l) => l === 'DOWNLOAD:p2').length === 2, 'turi pakartoti p2 po 429', problems);
            await page.close();
        });

        failed += await runGroup('PIN wrong, cancel, and email+PIN resume', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], needsPin: true, pinEmail: true, needsEmail: true });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForSelector('#pin-dialog[open]');
            await page.click('#pin-secondary');
            await page.waitForFunction(() => !document.getElementById('pin-dialog').open && !document.getElementById('selection-dialog').open);

            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForSelector('#pin-dialog[open]');
            await page.type('#pin-input', '0000');
            await page.type('#pin-email-input', 'ona@example.test');
            await page.click('#pin-primary');
            await page.waitForFunction(() => document.getElementById('pin-error').textContent.includes('PIN'));
            await page.type('#pin-input', '1234');
            await page.click('#pin-primary');
            await page.waitForFunction(() => document.getElementById('selection-dialog').open && document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
            await page.close();
        });

        failed += await runGroup('email dialog resumes favorites download', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], marks: ['p1'], needsEmail: true });
            const page = await openPhone(browser, baseUrl);
            await page.waitForSelector('#favorites-download:not([hidden])');
            await page.click('#favorites-download');
            await page.click('#selection-primary');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.type('#favorites-email-input', 'ona@example.test');
            await page.click('#favorites-form button[type="submit"]');
            await page.waitForFunction(() => document.getElementById('selection-dialog').open && document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
            await page.close();
        });

        failed += await runGroup('byte limit splits before 20 files', async (problems) => {
            const MB90 = 90 * 1024 * 1024;
            const files = [{ id: 'p1', name: '1.jpg', bytes: MB90 }, { id: 'p2', name: '2.jpg', bytes: MB90 }, { id: 'p3', name: '3.jpg', bytes: MB90 }];
            mock.reset({ files, sections: { Ceremonija: { count: 3, originalBytes: 3 * MB90, webBytes: 300, allWeb: true } } });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Paruošti 3');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 3');
            await page.close();
        });

        failed += await runGroup('HEIC skipped before download, all-HEIC reports unsupported, cross-origin web CSP works', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.heic', bytes: 100 }, { id: 'p2', name: 'b.jpg', bytes: 100 }], sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
            const page = await openPhone(browser, baseUrl, { rejectHeic: true });
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
            assert(!mock.log.includes('DOWNLOAD:p1'), 'HEIC neturi būti siunčiamas', problems);
            assert((await page.$eval('#selection-notice', (el) => el.textContent)).includes('(1)'), 'turi pranešti apie praleistą failą', problems);
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-note').textContent === 'Viskas paruošta.');
            await page.close();

            mock.reset({ files: [{ id: 'p1', name: 'a.heic', bytes: 100 }], sections: { Ceremonija: { count: 1, originalBytes: 100, webBytes: 50, allWeb: true } } });
            const pageAll = await openPhone(browser, baseUrl, { rejectHeic: true });
            await pageAll.click('[data-selection-scope="section"]');
            await pageAll.click('#selection-primary');
            await pageAll.waitForFunction(() => document.getElementById('selection-meta').textContent === 'Nė vienas šios dalies failas čia nepalaikomas.');
            assert(await pageAll.evaluate(() => document.getElementById('selection-note').textContent === ''), 'neturi sakyti Viskas paruošta', problems);
            await pageAll.close();

            mock.reset({ files: [{ id: 'p2', name: 'b.jpg', bytes: 100 }], sections: { Ceremonija: { count: 1, originalBytes: 200, webBytes: 100, allWeb: true } } });
            const pageWeb = await openPhone(browser, baseUrl);
            await pageWeb.click('[data-selection-scope="section"]');
            await pageWeb.click('#selection-size-web');
            await pageWeb.click('#selection-primary');
            await pageWeb.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
            assert(mock.log.includes('WEB:p2') && mock.storageLog.includes('/p/p2.jpg'), 'cross-origin /web turi pereiti per storage origin', problems);
            await pageWeb.close();
        });

        failed += await runGroup('storage error retries batch 2 without size toggle and close aborts p1', async (problems) => {
            const MB120 = 120 * 1024 * 1024;
            const files = [{ id: 'p1', name: '1.jpg', bytes: MB120 }, { id: 'p2', name: '2.jpg', bytes: MB120 }];
            mock.reset({ files, failStorageOnce: true, sections: { Ceremonija: { count: 2, originalBytes: 2 * MB120, webBytes: 200, allWeb: true } } });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Paruošti 2');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Pakartoti 2');
            assert(await page.evaluate(() => document.getElementById('selection-sizes').hidden), 'klaida 2 dalyje neturi rodyti dydžio pasirinkimo', problems);
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 2');
            assert(mock.log.filter((l) => l === 'DOWNLOAD:p1').length === 1, 'p1 neturi kartotis', problems);
            await page.close();

            mock.reset({ files: [{ id: 'p1', name: '1.jpg', bytes: 100 }, { id: 'p2', name: '2.jpg', bytes: 100 }], slowFileId: 'p1', slowMs: 2000, sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
            const page2 = await openPhone(browser, baseUrl);
            await page2.click('[data-selection-scope="section"]');
            await page2.click('#selection-primary');
            await page2.waitForFunction(() => document.getElementById('selection-progress').hidden === false);
            await page2.click('#selection-secondary');
            await new Promise((r) => setTimeout(r, 300));
            assert(mock.aborted.includes('p1') && !mock.log.includes('DOWNLOAD:p2'), `p1 turi nutraukti ryšį: ${JSON.stringify(mock.aborted)}`, problems);
            await page2.close();
        });

        failed += await runGroup('submitted list can still be downloaded, one black button', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], marks: ['p1'], guest: 'ona@example.test', list: { limit: 1, count: 1, instruction: null, submitted: true } });
            for (const width of [320, 390]) {
                const page = await openPhone(browser, baseUrl, { width });
                await page.waitForSelector('#favorites-download-done:not([hidden])');
                const info = await page.evaluate(() => {
                    const shown = (el) => el.getClientRects().length > 0;
                    const done = document.getElementById('favorites-download-done').getBoundingClientRect();
                    return {
                        row: shown(document.getElementById('favorites-download')), right: done.right, height: done.height, vw: innerWidth,
                        black: [...document.querySelectorAll('.gallery__download, .picks__submit')].filter((el) => shown(el) && !el.classList.contains('button--outline')).length,
                        overflow: document.documentElement.scrollWidth > innerWidth,
                    };
                });
                assert(!info.row && info.right <= info.vw && info.height >= 44 && info.black === 1 && !info.overflow, `${width}px: ${JSON.stringify(info)}`, problems);
                await page.click('#favorites-download-done');
                await page.waitForSelector('#selection-dialog[open]');
                await page.click('#selection-primary');
                await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
                await page.click('#selection-secondary');
                await page.waitForFunction(() => document.activeElement?.id === 'favorites-download-done');
                await page.close();
            }
        });

        failed += await runGroup('Android Chrome gets batches of 10 files and 50 MB', async () => {
            const small = Array.from({ length: 12 }, (_, i) => ({ id: `p${i + 1}`, name: `${i + 1}.jpg`, bytes: 1024 }));
            const big = Array.from({ length: 3 }, (_, i) => ({ id: `p${i + 1}`, name: `${i + 1}.jpg`, bytes: 20 * 1024 * 1024 }));
            for (const [files, first, second] of [[small, '1–10', '11–12'], [big, '1–2', '3']]) {
                mock.reset({ files, sections: { Ceremonija: { count: files.length, originalBytes: 1, webBytes: 1, allWeb: true } } });
                const page = await openPhone(browser, baseUrl, { android: true });
                await page.click('[data-selection-scope="section"]');
                await page.click('#selection-primary');
                await page.waitForFunction((range) => document.getElementById('selection-primary').textContent === `Išsaugoti ${range}`, {}, first);
                await page.click('#selection-primary');
                await page.waitForFunction((range) => document.getElementById('selection-primary').textContent === `Paruošti ${range}`, { timeout: 5000 }, second);
                await page.close();
            }
        });

        failed += await runGroup('late answer of the first share menu does not skip the next batch', async (problems) => {
            const files = Array.from({ length: 25 }, (_, i) => ({ id: `p${i + 1}`, name: `${i + 1}.jpg`, bytes: 1024 }));
            mock.reset({ files, sections: { Ceremonija: { count: 25, originalBytes: 1, webBytes: 1, allWeb: true } } });
            const page = await openPhone(browser, baseUrl, { shareOutcomes: ['late', 'ok'] });
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–20');
            await page.click('#selection-primary');
            await new Promise((r) => setTimeout(r, 400));
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Paruošti 21–25');
            await page.evaluate(() => window.__finishLate());
            await new Promise((r) => setTimeout(r, 100));
            assert((await page.$eval('#selection-primary', (el) => el.textContent)) === 'Paruošti 21–25', 'antra dalis neturi būti praleista', problems);
            await page.close();
        });

        failed += await runGroup('late script still shows the button, fresh heart is waited for', async (problems) => {
            mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], marks: ['p1'], guest: 'ona@example.test', scriptMs: 500, markMs: 400 });
            const page = await openPhone(browser, baseUrl);
            await page.waitForSelector('#favorites-download:not([hidden])', { timeout: 3000 });
            await page.evaluate(() => document.querySelector('[data-heart="p2"]').click());
            await page.click('#favorites-download');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
            const order = mock.log.filter((l) => /^(MARKED|MANIFEST)/.test(l));
            assert(order.length === 2 && order[0] === 'MARKED:p2', `tvarka: ${order}`, problems);
            await page.close();
        });

        failed += await runGroup('files start at most once per second', async (problems) => {
            const files = [1, 2, 3].map((i) => ({ id: `p${i}`, name: `${i}.jpg`, bytes: 100 }));
            mock.reset({ files, paced: true, sections: { Ceremonija: { count: 3, originalBytes: 300, webBytes: 100, allWeb: true } } });
            const page = await openPhone(browser, baseUrl);
            await page.click('[data-selection-scope="section"]');
            await page.click('#selection-primary');
            await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–3');
            const gaps = mock.times.slice(1).map((at, i) => at - mock.times[i]);
            assert(gaps.length === 2 && gaps.every((gap) => gap >= 900 && gap < 3000), `tarpai: ${gaps}`, problems);
            await page.close();
        });

        failed += await runGroup('changed password or deleted photo asks to reload instead of retrying', async (problems) => {
            for (const changes of [{ refuse: { message: '' } }, { goneId: 'p1' }]) {
                mock.reset({ files: [{ id: 'p1', name: 'a.jpg', bytes: 100 }], ...changes });
                const page = await openPhone(browser, baseUrl);
                await page.click('[data-selection-scope="section"]');
                await page.click('#selection-primary');
                await page.waitForFunction(() => !document.getElementById('selection-error').hidden);
                const shown = await page.evaluate(() => [document.getElementById('selection-error').textContent, document.getElementById('selection-primary').textContent]);
                assert(shown[0] === 'Paseno.' && shown[1] === 'Atnaujinti', JSON.stringify([changes, shown]), problems);
                await Promise.all([page.waitForNavigation(), page.click('#selection-primary')]);
                await page.close();
            }
        });
    } finally {
        for (const server of [app, storage]) {
            server.closeAllConnections();
            server.close();
        }
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await selectionChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
