/*
 * Pažymėtų nuotraukų ir skyriaus atsisiuntimas telefone (selection.js + pin.js + favorites.js):
 * dalys po 20, byte riba 200 MB, meniu atšaukimas (AbortError), 429 Retry-After, PIN, el. paštas,
 * nepalaikomas HEIC failas, dalies kartojimas po klaidos, užklausų nutraukimas uždarius langą.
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
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self' http://127.0.0.1:*; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

const TEXTS = {
    open: 'Atsisiųsti',
    title_favorites: 'Atsisiųsti pažymėtas',
    title_section: 'Atsisiųsti skyrių „:name“',
    summary: ':count nuotr. · :size',
    batches: ':count dal.: :ranges',
    original: 'Originalas',
    original_note: ':size · spausdinimui',
    web_note: ':size · :px px',
    web: 'Telefonui ir socialiniams tinklams',
    prepare: 'Paruošti :range',
    save: 'Išsaugoti :range',
    retry: 'Pakartoti :range',
    next: 'Paruošti :range',
    progress: 'Ruošiama :done / :total…',
    progress_btn: 'Ruošiama…',
    progress_note: 'Neuždaryk lango.',
    ready_meta: ':range paruošta (:size)',
    ready_note: 'Bakstelėk „Išsaugoti :range“.',
    saved_batch: ':range perduota.',
    done: 'Viskas paruošta.',
    wait: 'Per daug užklausų. Laukiama :seconds s…',
    failed: 'Nepavyko paruošti šios dalies.',
    skipped: 'Dalis failų čia nepalaikomi ir praleisti (:count).',
    web_unavailable: 'Web dydžio nėra.',
    empty: 'Nėra nuotraukų.',
    loading: 'Tikrinama…',
    close: 'Uždaryti',
    cancel: 'Atšaukti',
    expired: 'Paseno.',
    reload: 'Atnaujinti',
};

const FAVORITES = {
    ask: 'action', csrf: 'test-csrf', page: 'grid', afterEmail: null,
    urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' },
    texts: {
        mark: ':number', email_title: 'Paštas', email_lead: 'Paštas', change: ':email', gone: 'Nebėra.', expired: 'Paseno.',
        reload: 'Atnaujinti', wait: 'Palauk :seconds s.', failed: 'Klaida.', hint: 'Žymėk.', marked: 'Pažymėta: :count',
        show_marked: 'Rodyti', limit_full: 'Pilna', filter_empty: 'Tuščia', filter_show_all: 'Visos',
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

function pageHtml(baseUrl, sections, missingWeb = []) {
    const selectionConfig = {
        urls: { manifest: '/g/selection', original: '/g/__PHOTO__/download', web: '/g/__PHOTO__/web' },
        webPx: 2048,
        missingWeb,
        sections,
        texts: TEXTS,
    };
    const pinConfig = { url: '/g/pin', email: false, digits: 4, texts: PIN_TEXTS };
    const sectionButtons = Object.keys(sections).map((name) =>
        `<div class="gallery__section-head"><h2 class="gallery__section">${name}</h2>`
        + `<div class="gallery__section-actions"><button class="link link--button gallery__section-play" type="button" data-selection-open data-selection-scope="section" data-selection-section="${name}" hidden>Atsisiųsti</button></div></div>`,
    ).join('');

    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head>
<body class="gallery">
<main class="gallery__main">
    <button class="link link--button" type="button" id="favorites-email" hidden></button>
    <p id="favorites-hint" hidden></p>
    <div id="favorites-list" hidden><p id="favorites-instruction" hidden></p></div>
    <div class="picks" id="favorites-panel">
        <div id="favorites-bar" hidden><p id="favorites-status" role="status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
        <div class="picks__row" id="favorites-row" hidden>
            <span class="picks__progress" id="favorites-progress" hidden></span>
            <span class="favorites__counter" id="favorites-counter"></span>
            <button class="link link--button" type="button" id="favorites-filter" hidden></button>
            <button class="button button--outline picks__submit" type="button" id="favorites-download" data-selection-open data-selection-scope="favorites" hidden>Atsisiųsti</button>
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
    <h2 class="dialog__title" id="selection-title" tabindex="-1"></h2>
    <p class="muted" id="selection-meta" hidden></p>
    <p id="selection-note" hidden></p>
    <div class="selection__sizes" id="selection-sizes" role="group" hidden>
        <button class="selection__size" type="button" id="selection-size-original" data-selection-size="original" aria-pressed="true"><span class="zip__size-name">Originalas</span><span class="muted small" id="selection-original-note"></span></button>
        <button class="selection__size" type="button" id="selection-size-web" data-selection-size="web" aria-pressed="false"><span class="zip__size-name">Web</span><span class="muted small" id="selection-web-note"></span></button>
    </div>
    <div class="selection__progress" id="selection-progress" hidden><p role="status" id="selection-progress-text"></p><div class="selection__track"><div class="selection__fill" id="selection-fill"></div></div></div>
    <p class="error" id="selection-error" role="alert" hidden></p>
    <p class="muted small" id="selection-notice" role="status" hidden></p>
    <div class="actions selection__actions"><button class="button" type="button" id="selection-primary"></button><button class="link link--button" type="button" id="selection-secondary">Atšaukti</button></div>
</div></dialog>
<script type="application/json" id="favorites-config">${JSON.stringify(FAVORITES)}</script>
<script type="application/json" id="pin-config">${JSON.stringify(pinConfig)}</script>
<script type="application/json" id="selection-config">${JSON.stringify(selectionConfig)}</script>
<script src="/js/favorites.js" defer></script>
<script src="/js/pin.js" defer></script>
<script src="/js/selection.js" defer></script>
</body></html>`;
}

function startServer() {
    const fresh = () => ({
        files: [], marks: [], guest: null, needsPin: false, needsEmail: false,
        rateLimitOnce: null, failOnceId: null, slowFileId: null, slowMs: 0,
        sections: { Ceremonija: { count: 1, originalBytes: 1000, webBytes: 200, allWeb: true } },
        missingWeb: [], log: [],
    });
    const mock = { ...fresh(), reset(changes = {}) { Object.assign(this, fresh(), changes); } };
    const body = async (req) => { let raw = ''; for await (const c of req) raw += c; return raw; };

    const server = http.createServer(async (req, res) => {
        const u = new URL(req.url, 'http://127.0.0.1');
        const p = u.pathname;
        const send = (status, type, content, headers = {}) => { res.writeHead(status, { 'Content-Type': type, ...headers }); res.end(content); };
        const json = (status, content, headers = {}) => send(status, 'application/json', JSON.stringify(content), headers);

        if (ASSETS[p]) return send(200, p.endsWith('.css') ? 'text/css' : 'application/javascript; charset=utf-8', ASSETS[p]);
        if (p === '/gallery') return send(200, 'text/html; charset=utf-8', pageHtml(`http://127.0.0.1:${server.address().port}`, mock.sections, mock.missingWeb), { 'Content-Security-Policy': CSP });
        if (p === '/g/favorites') return json(200, { guest: mock.guest ? { email: mock.guest } : null, ask: mock.needsEmail ? 'download' : 'action', marks: mock.marks, list: null });
        if (p === '/g/favorites/guest') {
            const data = JSON.parse(await body(req));
            mock.guest = data.email;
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
            if (mock.needsPin) return json(403, { error: 'download_pin_required', message: 'Reikia PIN.' });
            if (mock.needsEmail) return json(403, { error: 'download_email_required', message: 'Reikia pašto.' });
            if (u.searchParams.get('scope') === 'favorites' && !mock.guest) return json(403, { error: 'email_required', message: 'Reikia pašto.' });
            return json(200, { files: mock.files });
        }
        const dl = p.match(/^\/g\/([^/]+)\/(download|web)$/);
        if (dl) {
            const [, id, kind] = dl;
            mock.log.push(`${kind.toUpperCase()}:${id}`);
            if (mock.rateLimitOnce === id) { mock.rateLimitOnce = null; return json(429, {}, { 'Retry-After': '0.1' }); }
            if (mock.failOnceId === id) { mock.failOnceId = null; return json(500, { message: 'boom' }); }
            if (mock.slowFileId === id) await new Promise((r) => setTimeout(r, mock.slowMs));
            const file = mock.files.find((f) => f.id === id);
            if (kind === 'web') {
                res.writeHead(302, { Location: `/storage/${encodeURIComponent(id)}.jpg` });
                return res.end();
            }
            return json(200, { url: `http://127.0.0.1:${server.address().port}/storage/${encodeURIComponent(file.name)}`, name: file.name, type: file.name.endsWith('.heic') ? 'image/heic' : 'image/jpeg' });
        }
        if (p.startsWith('/storage/')) {
            mock.log.push(`STORAGE:${p}`);
            return send(200, 'image/jpeg', 'IMGDATA', { 'Access-Control-Allow-Origin': '*' });
        }
        return send(404, 'text/plain', 'not found');
    });

    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve({ server, mock, baseUrl: `http://127.0.0.1:${server.address().port}` })));
}

function assert(cond, msg, problems) { if (!cond) problems.push(msg); }

async function openPhone(browser, baseUrl, opts = {}) {
    const page = await browser.newPage();
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await page.evaluateOnNewDocument(({ shareOutcomes, rejectHeic }) => {
        window.__shares = [];
        window.__shareIdx = 0;
        const origMM = window.matchMedia.bind(window);
        window.matchMedia = (q) => q === '(pointer: coarse)' ? { matches: true, media: q, addListener() {}, removeListener() {} } : origMM(q);
        navigator.canShare = ({ files }) => {
            if (!files || files.length === 0) return false;
            return files.every((f) => !(rejectHeic && f.name.endsWith('.heic')));
        };
        navigator.share = ({ files }) => {
            window.__shares.push(files.map((f) => f.name));
            const outcome = shareOutcomes[window.__shareIdx++] || 'ok';
            if (outcome === 'abort') return Promise.reject(Object.assign(new Error('cancel'), { name: 'AbortError' }));
            return Promise.resolve();
        };
    }, { shareOutcomes: opts.shareOutcomes || [], rejectHeic: !!opts.rejectHeic });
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

const { server, mock, baseUrl } = await startServer();
const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox', '--disable-gpu'] });
let failed = 0;

try {
    // 1. Batches (25 files -> 1–20, 21–25)
    failed += await runGroup('batches 1-20 and 21-25', async (problems) => {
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
        const shares = await page.evaluate(() => window.__shares);
        assert(shares.length === 2 && shares[0].length === 20 && shares[1].length === 5, `netikėtos dalys: ${JSON.stringify(shares.map((s) => s.length))}`, problems);
        await page.close();
    });

    // 2. Cancel share sheet (AbortError keeps batch ready without advancing or re-downloading)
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
        const afterDl = mock.log.filter((l) => l.startsWith('DOWNLOAD:')).length;
        assert(beforeDl === 2 && afterDl === 2, `neturi siųstis iš naujo: ${beforeDl} -> ${afterDl}`, problems);
        await page.close();
    });

    // 3. 429 Retry-After waits and continues
    failed += await runGroup('429 Retry-After waits and continues', async (problems) => {
        const files = [{ id: 'p1', name: 'a.jpg', bytes: 100 }, { id: 'p2', name: 'b.jpg', bytes: 100 }];
        mock.reset({ files, rateLimitOnce: 'p2', sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
        const page = await openPhone(browser, baseUrl);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
        assert(mock.log.filter((l) => l === 'DOWNLOAD:p2').length === 2, 'turi pakartoti p2 po 429', problems);
        await page.close();
    });

    // 4. PIN required -> opens pin-dialog -> resumes selection
    failed += await runGroup('PIN dialog resumes selection', async (problems) => {
        const files = [{ id: 'p1', name: 'a.jpg', bytes: 100 }];
        mock.reset({ files, needsPin: true, sections: { Ceremonija: { count: 1, originalBytes: 100, webBytes: 50, allWeb: true } } });
        const page = await openPhone(browser, baseUrl);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForSelector('#pin-dialog[open]');
        await page.type('#pin-input', '1234');
        await page.click('#pin-primary');
        await page.waitForFunction(() => document.getElementById('selection-dialog').open && document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
        await page.close();
    });

    // 5. Email required -> opens favorites-dialog -> resumes selection
    failed += await runGroup('email dialog resumes selection', async (problems) => {
        const files = [{ id: 'p1', name: 'a.jpg', bytes: 100 }];
        mock.reset({ files, needsEmail: true, sections: { Ceremonija: { count: 1, originalBytes: 100, webBytes: 50, allWeb: true } } });
        const page = await openPhone(browser, baseUrl);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForSelector('#favorites-dialog[open]');
        await page.type('#favorites-email-input', 'ona@example.test');
        await page.click('#favorites-form button[type="submit"]');
        await page.waitForFunction(() => document.getElementById('selection-dialog').open && document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
        await page.close();
    });

    // 6. Byte limit (3 × 90 MB = batches 1–2 and 3)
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

    // 7. Unsupported HEIC skipped without breaking batch + web size follows redirect
    failed += await runGroup('HEIC skipped and web redirect works', async (problems) => {
        const files = [{ id: 'p1', name: 'a.heic', bytes: 100 }, { id: 'p2', name: 'b.jpg', bytes: 100 }];
        mock.reset({ files, sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
        const page = await openPhone(browser, baseUrl, { rejectHeic: true });
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1–2');
        const notice = await page.$eval('#selection-notice', (el) => el.textContent);
        assert(notice.includes('(1)'), `turi pranešti apie praleistą failą: ${notice}`, problems);
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-note').textContent === 'Viskas paruošta.');
        assert(JSON.stringify(await page.evaluate(() => window.__shares)) === JSON.stringify([['b.jpg']]), 'turi dalytis tik b.jpg', problems);
        await page.close();

        mock.reset({ files: [{ id: 'p2', name: 'b.jpg', bytes: 100 }], sections: { Ceremonija: { count: 1, originalBytes: 200, webBytes: 100, allWeb: true } } });
        const page2 = await openPhone(browser, baseUrl);
        await page2.click('[data-selection-scope="section"]');
        await page2.click('#selection-size-web');
        await page2.click('#selection-primary');
        await page2.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
        assert(mock.log.includes('WEB:p2') && mock.log.includes('STORAGE:/storage/p2.jpg'), 'web turi eiti per /web ir /storage', problems);
        await page2.close();
    });

    // 8. Error retries current batch (not batch 1) and closing modal aborts requests
    failed += await runGroup('retry current batch and abort on close', async (problems) => {
        const MB120 = 120 * 1024 * 1024;
        const files = [{ id: 'p1', name: '1.jpg', bytes: MB120 }, { id: 'p2', name: '2.jpg', bytes: MB120 }];
        mock.reset({ files, failOnceId: 'p2', sections: { Ceremonija: { count: 2, originalBytes: 2 * MB120, webBytes: 200, allWeb: true } } });
        const page = await openPhone(browser, baseUrl);
        await page.click('[data-selection-scope="section"]');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 1');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Paruošti 2');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Pakartoti 2');
        await page.click('#selection-primary');
        await page.waitForFunction(() => document.getElementById('selection-primary').textContent === 'Išsaugoti 2');
        assert(mock.log.filter((l) => l === 'DOWNLOAD:p1').length === 1, 'p1 neturi kartotis', problems);
        await page.close();

        mock.reset({ files: [{ id: 'p1', name: '1.jpg', bytes: 100 }, { id: 'p2', name: '2.jpg', bytes: 100 }], slowFileId: 'p1', slowMs: 1500, sections: { Ceremonija: { count: 2, originalBytes: 200, webBytes: 100, allWeb: true } } });
        const page2 = await openPhone(browser, baseUrl);
        await page2.click('[data-selection-scope="section"]');
        await page2.click('#selection-primary');
        await page2.waitForFunction(() => document.getElementById('selection-progress').hidden === false);
        await page2.click('#selection-secondary');
        await new Promise((r) => setTimeout(r, 1700));
        assert(!mock.log.includes('DOWNLOAD:p2'), 'uždarius langą p2 neturi būti prašoma', problems);
        await page2.close();
    });
} finally {
    await browser.close();
    server.close();
}

process.exit(failed ? 1 : 0);
