/*
 * El. pašto lango prieš atsisiuntimą (favorites.js, photo.js, raw-download.js) patikra tikroje naršyklėje (docs/favorites.md).
 *
 *   CHROME=/kelias/iki/chrome node download-email.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FAVORITES_JS = fs.readFileSync(path.join(ROOT, 'public/js/favorites.js'), 'utf8');
const PHOTO_JS = fs.readFileSync(path.join(ROOT, 'public/js/photo.js'), 'utf8');
const FILES_JS = fs.readFileSync(path.join(ROOT, 'public/js/files.js'), 'utf8');
const RAW_DOWNLOAD_JS = fs.readFileSync(path.join(ROOT, 'public/js/raw-download.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');

const TEXTS = {
    mark: 'Pažymėti :number',
    email_title: 'Tavo el. paštas',
    email_lead: 'Įrašyk el. paštą.',
    download_email_lead: 'Įrašyk el. paštą prieš atsisiuntimą.',
    email_label: 'El. paštas',
    save: 'Išsaugoti',
    cancel: 'Atšaukti',
    change: ':email · Keisti',
    gone: 'Nebėra.',
    expired: 'Paseno.',
    reload: 'Atnaujinti',
    wait: 'Palauk :seconds s.',
    failed: 'Klaida.',
};

const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

function favoritesDialog(config) {
    return `<dialog class="dialog" id="favorites-dialog" aria-labelledby="favorites-dialog-title">
        <form class="dialog__body" id="favorites-form" method="post" action="/g/favorites/guest">
            <input type="hidden" name="_token" value="test-csrf">
            <h2 class="title" id="favorites-dialog-title">${TEXTS.email_title}</h2>
            <p class="muted" id="favorites-dialog-lead">${TEXTS.email_lead}</p>
            <div class="stack stack--tight stack__field">
                <label class="label" for="favorites-email-input">${TEXTS.email_label}</label>
                <input class="field stack__field" id="favorites-email-input" type="email" name="email" required maxlength="254">
            </div>
            <p class="error" id="favorites-dialog-error" role="alert" hidden></p>
            <div class="actions">
                <button class="button" type="submit">${TEXTS.save}</button>
                <button class="link link--button" type="button" id="favorites-dialog-cancel" value="cancel">${TEXTS.cancel}</button>
            </div>
        </form>
    </dialog>
    <div class="favorites__bar" id="favorites-bar" hidden>
        <p class="favorites__status" id="favorites-status" role="status" hidden></p>
        <button class="link link--button" type="button" id="favorites-reload" hidden>${TEXTS.reload}</button>
    </div>
    <script type="application/json" id="favorites-config">${JSON.stringify(config)}</script>
    <script src="/js/favorites.js" defer></script>`;
}

function baseConfig(page, afterEmail = null) {
    return {
        ask: 'download',
        csrf: 'test-csrf',
        urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' },
        texts: TEXTS,
        page,
        afterEmail,
    };
}

function startServer() {
    const mock = {
        guest: null,
        guestsFull: false,
        rawFilesHits: 0,
        downloadHits: 0,
        reset() { this.guest = null; this.guestsFull = false; this.rawFilesHits = 0; this.downloadHits = 0; },
    };

    const readJson = (req) => new Promise((resolve) => {
        let raw = '';
        req.on('data', (c) => { raw += c; });
        req.on('end', () => { try { resolve(raw ? JSON.parse(raw) : {}); } catch { resolve({}); } });
    });

    const server = http.createServer(async (req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const p = url.pathname;
        const sendJs = (body) => { res.writeHead(200, { 'Content-Type': 'application/javascript; charset=utf-8' }); res.end(body); };
        const sendHtml = (body) => { res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': CSP }); res.end(body); };
        const sendJson = (status, body) => { res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8' }); res.end(JSON.stringify(body)); };

        if (p === '/js/favorites.js') return sendJs(FAVORITES_JS);
        if (p === '/js/photo.js') return sendJs(PHOTO_JS);
        if (p === '/js/files.js') return sendJs(FILES_JS);
        if (p === '/js/raw-download.js') return sendJs(RAW_DOWNLOAD_JS);
        if (p === '/css/ftdsk.css') { res.writeHead(200, { 'Content-Type': 'text/css' }); return res.end(FTD_CSS); }
        if (p === '/g/favorites') return sendJson(200, { guest: mock.guest ? { email: mock.guest } : null, ask: 'download', marks: [], list: null });
        if (p === '/g/favorites/guest' && req.method === 'POST') {
            if (mock.guestsFull) return sendJson(403, { error: 'guests_full', message: 'Svečių limitas pasiektas (500).' });
            const body = await readJson(req);
            mock.guest = String(body.email || '').trim().toLowerCase();
            return sendJson(200, { guest: { email: mock.guest }, ask: 'download', marks: [], list: null });
        }
        if (p === '/g/zip') return sendHtml('<!doctype html><html><body>ZIP OK</body></html>');
        if (p === '/g/raw') return sendHtml('<!doctype html><html><body>RAW OK</body></html>');
        if (p === '/g/p1/download') {
            mock.downloadHits += 1;
            if (!mock.guest) return sendJson(403, { error: 'download_email_required', message: 'Reikia adreso.' });
            return sendJson(200, { url: '/storage/p1.jpg', name: 'p1.jpg', type: 'image/jpeg' });
        }
        if (p === '/storage/p1.jpg') { res.writeHead(200, { 'Content-Type': 'image/jpeg' }); return res.end('img'); }
        if (p === '/g/raw/files') {
            mock.rawFilesHits += 1;
            if (!mock.guest) return sendJson(403, { error: 'download_email_required', message: 'Reikia adreso RAW.' });
            return sendJson(200, { files: [], pending: 0 });
        }
        if (p === '/grid') {
            const after = url.searchParams.get('after');
            return sendHtml(`<!doctype html><html lang="lt"><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
                <button class="link link--button" type="button" id="favorites-email" hidden></button>
                ${favoritesDialog(baseConfig('grid', after))}</body></html>`);
        }
        if (p === '/empty') {
            const after = url.searchParams.get('after');
            return sendHtml(`<!doctype html><html lang="lt"><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
                <main class="gallery__empty"><h1 class="title">Galerija</h1></main>
                ${favoritesDialog(baseConfig('empty', after))}</body></html>`);
        }
        if (p === '/photo') {
            const photoCfg = { saving: 'Ruošiama…', ready: 'Dar kartą', retryAfterMs: 4000, lockMs: 1500 };
            return sendHtml(`<!doctype html><html lang="lt"><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
                <button class="link link--button" type="button" id="favorites-email" hidden></button>
                <a class="link" id="photo-save" href="/g/p1/download">Išsaugoti</a>
                ${favoritesDialog(baseConfig('photo'))}
                <script type="application/json" id="photo-config">${JSON.stringify(photoCfg)}</script>
                <script src="/js/photo.js" defer></script></body></html>`);
        }
        if (p === '/raw') {
            const rawCfg = {
                locale: 'lt',
                urls: { files: '/g/raw/files', download: '/g/raw/__RAW__' },
                retryDelaysSeconds: [1],
                stallSeconds: 10,
                texts: { checking: 'Tikrinama', downloading: 'Siunčiama', empty: 'Tuščia', done: 'Baigta', done_with_problems: 'Problemos', error: 'Klaida', disk: 'Diskas', retrying: 'Kartojama', offline: 'Nėra ryšio', count: ':done / :total', pending: 'Liko :count', exists: 'Yra', unwritable: 'Negalima', failed: 'Nepavyko' },
            };
            return sendHtml(`<!doctype html><html lang="lt"><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
                <p id="raw-download-unsupported" hidden>Nepalaikoma</p>
                <button class="button" type="button" id="raw-download-start" hidden>Pradėti</button>
                <p id="raw-download-status" role="status"></p><span id="raw-download-count"></span><span id="raw-download-bytes"></span>
                <ul id="raw-download-problems" hidden></ul>
                ${favoritesDialog(baseConfig('raw'))}
                <script type="application/json" id="raw-download-config">${JSON.stringify(rawCfg)}</script>
                <script src="/js/files.js" defer></script>
                <script src="/js/raw-download.js" defer></script></body></html>`);
        }
        res.writeHead(404);
        res.end('Not found');
    });

    return new Promise((resolve) => {
        server.listen(0, '127.0.0.1', () => resolve({ server, mock, baseUrl: `http://127.0.0.1:${server.address().port}` }));
    });
}

async function flush(page) {
    await page.evaluate(() => new Promise((r) => setTimeout(r, 60)));
}

function assert(cond, msg, problems) {
    if (!cond) problems.push(msg);
}

export async function downloadEmailChecks(browser) {
    const { server, mock, baseUrl } = await startServer();
    let failed = 0;

    async function run(name, fn) {
        const page = await browser.newPage();
        const problems = [];
        const csp = [];
        await page.exposeFunction('__csp', (v) => csp.push(v));
        await page.evaluateOnNewDocument(() => {
            document.addEventListener('securitypolicyviolation', (e) => window.__csp(`${e.effectiveDirective}: ${e.blockedURI || '(inline)'}`));
        });
        page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
        try { await fn(page, problems); } catch (e) { problems.push(e.message); } finally { await page.close(); }
        for (const v of csp) problems.push(`CSP: ${v}`);
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  download-email: ${name}${problems.slice(0, 4).map((p) => `\n      ${p}`).join('')}`);
        failed += problems.length === 0 ? 0 : 1;
    }

    try {
        await run('flash kelias, guests_full ir saugi patikra (//, https, \\ ir valdymo ženklai atmetami)', async (page, problems) => {
            mock.reset();
            for (const bad of ['//evil.test/steal', 'https://evil.test/steal', '/\\evil.test/steal', '/\t/evil.test', '/\n/evil.test']) {
                await page.goto(`${baseUrl}/grid?after=${encodeURIComponent(bad)}`, { waitUntil: 'load' });
                await flush(page);
                assert(await page.evaluate(() => !document.getElementById('favorites-dialog').open), `nesaugus kelias neturi atidaryti dialogo: ${JSON.stringify(bad)}`, problems);
            }

            mock.guestsFull = true;
            await page.goto(`${baseUrl}/grid?after=${encodeURIComponent('/g/zip?size=web')}`, { waitUntil: 'load' });
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'ona@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.getElementById('favorites-dialog-error').textContent.includes('500'));

            mock.guestsFull = false;
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => location.pathname === '/g/zip');
            assert(new URL(page.url()).search === '?size=web', `query turi išlikti: ${page.url()}`, problems);

            // Tuščia galerija ($cover === null, page: empty) be #favorites-email ir širdelių.
            mock.reset();
            await page.goto(`${baseUrl}/empty?after=${encodeURIComponent('/g/raw')}`, { waitUntil: 'load' });
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'ona@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => location.pathname === '/g/raw');
        });

        await run('photo.js: 403 download_email_required paklausia ir pakartoja', async (page, problems) => {
            mock.reset();
            await page.evaluateOnNewDocument(() => {
                window.matchMedia = () => ({ matches: true });
                window.sharedFiles = 0;
                navigator.canShare = () => true;
                navigator.share = async () => { window.sharedFiles += 1; };
            });
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            // Atšaukus langą mygtukas atsistato, pakartotinis paspaudimas veikia.
            await page.click('#photo-save');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.keyboard.press('Escape');
            await flush(page);
            assert(await page.evaluate(() => document.getElementById('photo-save').textContent === 'Išsaugoti' && location.pathname === '/photo'), 'atšaukus photo dialogą neturi atsisiųsti', problems);

            await page.click('#photo-save');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'ona@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => window.sharedFiles === 1);
            assert(mock.downloadHits === 3, `turi pakartoti atsisiuntimo užklausą (buvo ${mock.downloadHits})`, problems);
        });

        await run('raw-download.js: atšaukimas, 403 download_email_required pakartojimas ir apsauga nuo ciklo', async (page, problems) => {
            mock.reset();
            await page.evaluateOnNewDocument(() => { window.showDirectoryPicker = async () => ({}); });
            await page.goto(`${baseUrl}/raw`, { waitUntil: 'load' });
            await page.click('#raw-download-start');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.keyboard.press('Escape');
            await flush(page);
            assert(await page.evaluate(() => document.getElementById('raw-download-status').textContent === '' && !document.getElementById('raw-download-start').hidden), 'atšaukus RAW dialogą statusas tuščias ir mygtukas matomas', problems);

            await page.click('#raw-download-start');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'ona@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.getElementById('raw-download-status').textContent === 'Tuščia');
            assert(mock.rawFilesHits === 3, `turi pakartoti RAW sąrašo užklausą (buvo ${mock.rawFilesHits})`, problems);

            // Pakartotinis 403 download_email_required nesuka ciklo (askedEmail = true).
            mock.guest = null;
            const beforeLoop = mock.rawFilesHits;
            await page.click('#raw-download-start');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => {
                window.ftdskFavorites.askEmail = async () => true;
            });
            await page.keyboard.press('Escape');
            await flush(page);
            await page.click('#raw-download-start');
            await page.waitForFunction(() => document.getElementById('raw-download-status').textContent === 'Klaida');
            assert(mock.rawFilesHits === beforeLoop + 3, `pakartotinis 403 neturi sukti ciklo (buvo ${beforeLoop}, tapo ${mock.rawFilesHits})`, problems);
        });
    } finally {
        await new Promise((r) => server.close(r));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await downloadEmailChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
