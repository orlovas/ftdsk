/*
 * Atsisiuntimo PIN lango (pin.js kartu su favorites.js ir photo.js) patikra tikroje naršyklėje (docs/favorites.md, D-446…D-449).
 *
 *   CHROME=/kelias/iki/chrome node download-pin.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const read = (file) => fs.readFileSync(path.join(ROOT, 'public', file), 'utf8');
const ASSETS = Object.fromEntries(['js/favorites.js', 'js/photo.js', 'js/pin.js', 'css/ftdsk.css'].map((file) => [`/${file}`, read(file)]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";
const PIN = '0427';

const FAVORITES = {
    ask: 'download', csrf: 'test-csrf', page: 'photo', afterEmail: null,
    urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' },
    texts: { mark: ':number', email_title: 'Paštas', email_lead: 'Paštas', change: ':email', gone: 'Nebėra.', expired: 'Paseno.', reload: 'Atnaujinti', wait: 'Palauk :seconds s.', failed: 'Klaida.' },
};
const TEXTS = {
    title: 'Atsisiuntimo PIN', both_title: 'Prieš atsisiunčiant', ready_title: 'Nuotrauka paruošta', lead: 'Įvesk PIN.', email_lead: 'Įrašyk paštą.', photo: '1 nuotrauka, spausdinimui',
    still_open: 'Žiūrėk toliau.', download: 'Atsisiųsti', saving: 'Ruošiama…', ready_save: 'Išsaugoti', close: 'Uždaryti', cancel: 'Atšaukti', expired: 'PIN paseno.', reload: 'Atnaujinti', checking: 'Tikrinama…', failed: 'PIN nepatikrintas.',
};

const pinDialog = (email, web = false) => `<dialog class="dialog dialog--pin" id="pin-dialog" aria-labelledby="pin-title">
    <form class="dialog__body" id="pin-form" method="post" action="/g/pin">
        <h2 class="dialog__title display-font" id="pin-title" tabindex="-1">x</h2><p class="muted" id="pin-lead">x</p>
        <div class="dialog__field" id="pin-code"><label class="label" for="pin-input">PIN</label>
            <input class="field field--pin" id="pin-input" name="pin" type="text" inputmode="numeric" required autocomplete="off"></div>
        <p class="error" id="pin-error" role="alert" hidden></p>
        <div class="dialog__field" id="pin-email" hidden><label class="label" for="pin-email-input">El. paštas</label>
            <input class="field field--email" id="pin-email-input" type="email" maxlength="254" required disabled autocomplete="email"></div>
        <p class="error" id="pin-email-error" role="alert" hidden></p><p class="muted" id="pin-note" hidden></p>
        <p class="visually-hidden" id="pin-status" role="status"></p>
        <div class="actions"><button class="button" type="submit" id="pin-primary">x</button><button class="link link--button" type="button" id="pin-secondary">x</button></div>${web ? '<a class="link" id="pin-web" href="/g/zip-web">Web</a>' : ''}
    </form></dialog>
    <script type="application/json" id="pin-config">${JSON.stringify({ url: '/g/pin', email, digits: 4, texts: TEXTS })}</script>
    <script src="/js/pin.js" defer></script>`;

const favoritesDialog = `<button class="link link--button" type="button" id="favorites-email" hidden></button>
    <dialog class="dialog" id="favorites-dialog"><form class="dialog__body" id="favorites-form"><h2 id="favorites-dialog-title">x</h2><p id="favorites-dialog-lead">x</p>
        <input class="field" id="favorites-email-input" type="email" required><p id="favorites-dialog-error" role="alert" hidden></p>
        <button class="button" type="submit">OK</button><button class="link" type="button" id="favorites-dialog-cancel">X</button></form></dialog>
    <div id="favorites-bar" hidden><p id="favorites-status" role="status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
    <script type="application/json" id="favorites-config">${JSON.stringify(FAVORITES)}</script><script src="/js/favorites.js" defer></script>`;

const html = (body) => `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>${body}</body></html>`;

function startServer() {
    const fresh = () => ({ unlocked: false, guest: null, email: false, tries: 0, limited: false, expired: false, badEmail: false, marked: true, slow: 0, slowState: 0, slowPin: 0, broken: false, ask: 'download', bodies: [], log: [] });
    const mock = { ...fresh(), reset(changes = {}) { Object.assign(this, fresh(), changes); } };
    const state = () => ({ guest: mock.guest ? { email: mock.guest } : null, ask: mock.ask, marks: [], list: null });
    const body = async (req) => { let raw = ''; for await (const chunk of req) raw += chunk; return raw; };

    const server = http.createServer(async (req, res) => {
        const p = new URL(req.url, 'http://127.0.0.1').pathname;
        const send = (status, type, content, headers = {}) => { res.writeHead(status, { 'Content-Type': type, ...headers }); res.end(content); };
        const json = (status, content, headers) => send(status, 'application/json', JSON.stringify(content), headers);
        const page = (content) => send(200, 'text/html; charset=utf-8', html(content), { 'Content-Security-Policy': CSP });
        const wantsJson = String(req.headers.accept).includes('application/json');

        if (ASSETS[p]) return send(200, p.endsWith('.css') ? 'text/css' : 'application/javascript; charset=utf-8', ASSETS[p]);
        if (p.startsWith('/g/')) mock.log.push(`${req.method} ${req.url}`);
        if (p === '/g/favorites') { await new Promise((r) => setTimeout(r, mock.slowState)); return json(200, state()); }
        if (p === '/g/favorites/guest') {
            const data = JSON.parse(await body(req));
            if (mock.badEmail) return json(422, { error: 'invalid_email', message: 'Blogas adresas.' });
            mock.guest = data.email;
            return json(200, state());
        }
        if (p === '/g/pin') {
            if (req.method === 'GET') return page('PIN PAGE');
            const raw = await body(req);
            mock.bodies.push(raw);
            await new Promise((r) => setTimeout(r, mock.slowPin));
            if (mock.broken) return json(500, { message: 'Server Error' });
            if (mock.expired) return json(419, { message: 'CSRF token mismatch.' });
            if (mock.limited) return json(429, { error: 'pin_too_many', message: 'Per daug bandymų.' }, { 'Retry-After': '600' });
            if (JSON.parse(raw).pin !== PIN) return json(422, { error: 'pin_wrong', message: 'PIN neteisingas.' });
            mock.unlocked = true;
            return send(204, 'text/plain');
        }
        if (p === '/g/p1/download' || p === '/g/zip') {
            if (!mock.unlocked) {
                if (wantsJson) return json(403, { error: 'download_pin_required', message: 'Reikia PIN.' });
                res.writeHead(302, { Location: '/g/pin' });
                return res.end();
            }
            if (p === '/g/zip') return page('ZIP OK');
            return wantsJson ? json(200, { url: '/storage/p1.jpg', name: 'p1.jpg', type: 'image/jpeg' }) : page('ORIGINAL OK');
        }
        if (p === '/g/zip-web') return page('WEB ZIP OK');
        if (p === '/g/p1/web') return page('WEB OK');
        if (p === '/storage/p1.jpg') { await new Promise((r) => setTimeout(r, mock.slow)); return send(200, 'image/jpeg', 'img'); }
        const mark = mock.marked ? ' data-needs-pin' : '';
        if (p === '/photo') {
            return page(`<a id="photo-save" class="link" href="/g/p1/download"${mark}>Išsaugoti</a> <a id="web" class="link" href="/g/p1/web">Web</a>${favoritesDialog}
                <script type="application/json" id="photo-config">${JSON.stringify({ saving: 'Ruošiama…', ready: 'Dar kartą', retryAfterMs: 4000, lockMs: 1500 })}</script>
                <script src="/js/photo.js" defer></script>${pinDialog(mock.email)}`);
        }
        if (p === '/grid') return page(`<a id="zip" class="link" href="/g/zip?size=web"${mark}>ZIP</a>${favoritesDialog}${pinDialog(mock.email, true)}`);
        send(404, 'text/plain', 'Not found');
    });

    return new Promise((resolve) => { server.listen(0, '127.0.0.1', () => resolve({ server, mock, baseUrl: `http://127.0.0.1:${server.address().port}` })); });
}

// Ką žmogus mato lange.
const seen = (page) => page.evaluate(() => {
    const get = (id) => document.getElementById(id);
    const text = (id) => (get(id).hidden ? null : get(id).textContent);
    return {
        open: get('pin-dialog').open, title: text('pin-title'), lead: text('pin-lead'), note: text('pin-note'), error: text('pin-error'), emailError: text('pin-email-error'),
        pin: !get('pin-code').hidden, email: !get('pin-email').hidden, value: get('pin-input').value, primary: text('pin-primary'), disabled: get('pin-primary').disabled,
        secondary: text('pin-secondary'), focus: document.activeElement.id, path: location.pathname,
    };
});

export async function downloadPinChecks(browser) {
    const { server, mock, baseUrl } = await startServer();
    let failed = 0;

    async function run(name, { phone = false, js = true } = {}, fn) {
        const page = await browser.newPage();
        const problems = [];
        const expect = (actual, expected, what) => {
            for (const [key, value] of Object.entries(expected)) if (actual[key] !== value) problems.push(`${what}: ${key} = ${JSON.stringify(actual[key])}, laukta ${JSON.stringify(value)}`);
        };
        const until = async (expected, what) => {
            const end = Date.now() + 4000;
            let now = await seen(page);
            while (Date.now() < end && Object.entries(expected).some(([key, value]) => now[key] !== value)) { await new Promise((r) => setTimeout(r, 20)); now = await seen(page); }
            expect(now, expected, what);
        };
        if (js) {
            await page.exposeFunction('__csp', (v) => problems.push(`CSP: ${v}`));
            await page.evaluateOnNewDocument((coarse) => {
                document.addEventListener('securitypolicyviolation', (e) => window.__csp(`${e.effectiveDirective}: ${e.blockedURI || '(inline)'}`));
                window.shares = [];
                if (!coarse) return;
                window.matchMedia = () => ({ matches: true });
                navigator.canShare = () => true;
                navigator.share = (data) => {
                    window.shares.push({ name: data.files[0].name, active: navigator.userActivation.isActive });
                    return window.shareResult ? Promise.reject(new DOMException('x', window.shareResult)) : Promise.resolve();
                };
            }, phone);
        } else {
            await page.setJavaScriptEnabled(false);
        }
        await page.setViewport({ width: phone ? 390 : 1440, height: 844 });
        page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
        const type = async (id, text) => { await page.focus(`#${id}`); await page.keyboard.type(text); };
        try { await fn({ page, expect, until, type, problems }); } catch (e) { problems.push(e.message); } finally { await page.close(); }
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  download-pin: ${name}${problems.slice(0, 5).map((p) => `\n      ${p}`).join('')}`);
        failed += problems.length === 0 ? 0 : 1;
    }

    try {
        await run('neteisingas PIN, be automatinio siuntimo, limitas', {}, async ({ page, until, type, problems }) => {
            mock.reset();
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#photo-save');
            await until({ open: true, title: TEXTS.title, lead: TEXTS.lead, pin: true, email: false, error: null, primary: TEXTS.download, secondary: TEXTS.cancel, focus: 'pin-input' }, 'atidarytas');
            await type('pin-input', '1111');
            await new Promise((r) => setTimeout(r, 100));
            if (mock.bodies.length !== 0) problems.push('PIN neturi būti siunčiamas pats');
            await page.keyboard.press('Enter');
            await until({ open: true, error: 'PIN neteisingas.', value: '', focus: 'pin-input' }, 'neteisingas');
            mock.limited = true;
            await type('pin-input', '2222');
            await page.keyboard.press('Enter');
            await until({ error: 'Per daug bandymų.', note: TEXTS.still_open, pin: false, primary: TEXTS.close, secondary: null }, 'limitas');
            await page.click('#pin-primary');
            await until({ open: false, focus: 'photo-save', path: '/photo' }, 'uždarytas');
        });

        await run('kompiuteris: teisingas PIN tęsia įprastą atsisiuntimą; Web size PIN neprašo', {}, async ({ page, until, type, problems }) => {
            mock.reset();
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#web');
            await page.waitForFunction(() => location.pathname === '/g/p1/web');
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#photo-save');
            await until({ open: true }, 'atidarytas');
            await type('pin-input', PIN);
            await page.click('#pin-primary');
            await page.waitForFunction(() => location.pathname === '/g/p1/download');
            if (mock.log.some((line) => line.includes(PIN))) problems.push('PIN pateko į adresą');
        });

        await run('telefonas: originalas ruošiamas lange, „Išsaugoti“ atidaro meniu iš paspaudimo', { phone: true }, async ({ page, until, type, problems }) => {
            mock.reset({ slow: 300 });
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#photo-save');
            await type('pin-input', PIN);
            await page.keyboard.press('Enter');
            await until({ title: TEXTS.title, lead: TEXTS.photo, pin: false, primary: TEXTS.saving, disabled: true, secondary: TEXTS.cancel, focus: 'pin-title' }, 'ruošiama');
            await page.keyboard.press('Enter');
            await until({ title: TEXTS.ready_title, lead: TEXTS.photo, primary: TEXTS.ready_save, disabled: false, secondary: TEXTS.close, focus: 'pin-primary' }, 'paruošta');
            if (await page.evaluate(() => window.shares.length) !== 0) problems.push('meniu atsidarė be paspaudimo');
            await page.evaluate(() => { window.shareResult = 'AbortError'; });
            await page.click('#pin-primary');
            await until({ open: true, primary: TEXTS.ready_save }, 'meniu uždarytas');
            await page.evaluate(() => { window.shareResult = null; });
            await page.click('#pin-primary');
            await until({ open: false, path: '/photo' }, 'išsaugota');
            const shares = await page.evaluate(() => window.shares);
            if (shares.length !== 2 || shares.some((s) => s.name !== 'p1.jpg' || !s.active)) problems.push(`meniu: ${JSON.stringify(shares)}`);
            const stored = await page.evaluate((pin) => JSON.stringify([{ ...localStorage }, { ...sessionStorage }, document.cookie, location.href]).includes(pin), PIN);
            if (stored) problems.push('PIN išsaugotas naršyklėje');
            await page.click('#photo-save');
            await page.waitForFunction(() => window.shares.length === 3);
            await until({ open: false }, 'antrą kartą PIN neprašo');
        });

        await run('telefonas: „Atšaukti“ ruošiant nutraukia siuntimą', { phone: true }, async ({ page, until, type, problems }) => {
            mock.reset({ slow: 400 });
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#photo-save');
            await type('pin-input', PIN);
            await page.keyboard.press('Enter');
            await until({ primary: TEXTS.saving }, 'ruošiama');
            await page.click('#pin-secondary');
            await new Promise((r) => setTimeout(r, 600));
            await until({ open: false, path: '/photo', focus: 'photo-save' }, 'atšaukta');
            if (await page.evaluate(() => window.shares.length) !== 0) problems.push('meniu po atšaukimo');
        });

        await run('telefonas: PIN pakeistas, kol puslapis atidarytas', { phone: true }, async ({ page, until, type }) => {
            mock.reset({ marked: false });
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.click('#photo-save');
            await until({ open: true, pin: true, focus: 'pin-input' }, '403 atidaro langą');
            await type('pin-input', PIN);
            await page.keyboard.press('Enter');
            await until({ title: TEXTS.ready_title }, 'paruošta');
        });

        await run('PIN kartu su el. paštu: pirma PIN, paskui adresas', {}, async ({ page, until, type, problems }) => {
            mock.reset({ email: true, badEmail: true });
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await page.click('#zip');
            await until({ title: TEXTS.both_title, pin: true, email: true, focus: 'pin-input' }, 'abu laukai');
            await type('pin-email-input', 'ona@example.test');
            await type('pin-input', '1111');
            await page.keyboard.press('Enter');
            await until({ error: 'PIN neteisingas.', pin: true, email: true }, 'neteisingas PIN');
            if (mock.log.includes('POST /g/favorites/guest')) problems.push('adresas išsiųstas anksčiau nei priimtas PIN');
            await type('pin-input', PIN);
            await page.keyboard.press('Enter');
            await until({ emailError: 'Blogas adresas.', pin: false, email: true, focus: 'pin-email-input' }, 'blogas adresas');
            mock.badEmail = false;
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => location.pathname === '/g/zip' && location.search === '?size=web');
            if (mock.guest !== 'ona@example.test' || mock.bodies.length !== 2) problems.push(`svečias ${mock.guest}, PIN užklausų ${mock.bodies.length}`);
        });

        await run('Esc, Tab ciklas, fokusas, pasenęs puslapis', {}, async ({ page, until, type, problems }) => {
            mock.reset();
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await page.click('#zip');
            await until({ open: true }, 'atidarytas');
            await type('pin-input', '12');
            for (let i = 0; i < 5; i += 1) {
                await page.keyboard.press('Tab');
                if (!(await page.evaluate(() => document.getElementById('pin-dialog').contains(document.activeElement)))) problems.push('Tab išėjo iš lango');
            }
            await page.keyboard.press('Escape');
            await until({ open: false, focus: 'zip', value: '' }, 'Esc');
            mock.expired = true;
            await page.click('#zip');
            await type('pin-input', PIN);
            await page.keyboard.press('Enter');
            await until({ error: TEXTS.expired, pin: false, primary: TEXTS.reload }, 'pasenęs');
        });

        await run('įklijuotas PIN, tikrinimas, sutrikimas ir laisvas web ZIP', {}, async ({ page, until, type, problems }) => {
            mock.reset({ slowPin: 300, broken: true });
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await page.click('#zip');
            await until({ open: true }, 'atidarytas');
            await page.evaluate((text) => { document.getElementById('pin-input').focus(); document.execCommand('insertText', false, text); }, `PIN: ${PIN}9`);
            await until({ value: PIN }, 'įklijuota');
            await page.click('#pin-primary');
            await until({ primary: TEXTS.checking, disabled: true, error: null, focus: 'pin-title' }, 'tikrinama');
            await until({ error: TEXTS.failed, value: PIN, primary: TEXTS.download, disabled: false, focus: 'pin-input' }, 'sutrikimas');
            mock.broken = false;
            await page.click('#pin-web');
            await page.waitForFunction(() => location.pathname === '/g/zip-web');
            if (mock.unlocked) problems.push('web ZIP neturi reikalauti PIN');
        });

        await run('el. pašto langas įeinant laukia, kol užsidarys PIN langas', {}, async ({ page, until, type, problems }) => {
            mock.reset({ ask: 'entry', slowState: 400 });
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await page.click('#zip');
            await type('pin-input', '04');
            await new Promise((r) => setTimeout(r, 700));
            await page.keyboard.type('2');
            await until({ open: true, value: '042', focus: 'pin-input' }, 'PIN langas');
            if (await page.evaluate(() => document.getElementById('favorites-dialog').open)) problems.push('langas ant lango');
            await page.keyboard.press('Escape');
            await page.waitForSelector('#favorites-dialog[open]');
        });

        await run('telefone langas telpa, laukai neverčia Safari artinti', { phone: true }, async ({ page, until, problems }) => {
            mock.reset({ email: true });
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await page.click('#zip');
            await until({ open: true }, 'atidarytas');
            const box = await page.evaluate(() => {
                const r = document.getElementById('pin-dialog').getBoundingClientRect();
                return { left: r.left, right: r.right, bottom: document.querySelector('#pin-dialog .actions').getBoundingClientRect().bottom, sizes: [...document.querySelectorAll('#pin-dialog input')].map((i) => parseFloat(getComputedStyle(i).fontSize)), scroll: document.documentElement.scrollWidth };
            });
            // iPhone skaitmenų klaviatūra palieka apie 500 px: mygtukai turi tilpti.
            if (box.left < 0 || box.right > 390 || box.scroll > 390 || box.bottom > 500 || box.sizes.some((s) => s < 16)) problems.push(JSON.stringify(box));
        });

        await run('be JavaScript nuoroda veda į PIN puslapį', { js: false }, async ({ page, problems }) => {
            mock.reset();
            await page.goto(`${baseUrl}/grid`, { waitUntil: 'load' });
            await Promise.all([page.waitForNavigation(), page.click('#zip')]);
            if (new URL(page.url()).pathname !== '/g/pin') problems.push(page.url());
        });
    } finally {
        await new Promise((r) => server.close(r));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await downloadPinChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
