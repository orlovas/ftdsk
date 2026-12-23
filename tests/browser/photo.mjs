/*
 * Vienos nuotraukos peržiūra (gallery/photo.blade.php) tikroje naršyklėje: tikri ftdsk.css, favorites.js, photo.js, download-sheet.js, viewer.js ir gestures.js, tikras CSP,
 * tas pats žymėjimas kaip šablone. Tikrina tris išdėstymus (telefonas stačiai ir gulsčiai, kompiuteris).
 *
 *   CHROME=/kelias/iki/chrome node photo.mjs        (SHOTS=/aplankas – išsaugo ekrano nuotraukas)
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const read = (file) => fs.readFileSync(path.join(ROOT, 'public', file), 'utf8');
const ASSETS = Object.fromEntries(['js/favorites.js', 'js/photo.js', 'js/download-sheet.js', 'js/viewer.js', 'js/gestures.js', 'css/ftdsk.css'].map((file) => [`/${file}`, read(file)]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

const TEXTS = {
    mark: 'Pažymėti nuotrauką :number', email_title: 'Tavo el. paštas', email_lead: 'Įrašyk el. paštą.', change: ':email · Keisti', gone: 'Nebėra.',
    expired: 'Paseno.', reload: 'Atnaujinti', wait: 'Palauk :seconds s.', failed: 'Nepavyko išsaugoti. Bandyk dar kartą.', counter: ':count / :limit', submitted_short: 'Pateikta',
};
// config/ftdsk.php 'viewer'.
const VIEWER = { sheet_quiet_ms: 350, swipe_distance: 0.22, swipe_speed: 0.45, edge_resistance: 0.25, back_edge_px: 24, drag_slop_px: 8, tap_ms: 500, double_tap_ms: 320, double_tap_px: 40, burst_ms: 420, down_px: 100, max_zoom: 4 };
const VIEWS = { portrait: [390, 844], landscape: [844, 390], desktop: [1440, 900] };

// $n – kadro numeris trijų nuotraukų galerijoje (/p/1…/p/3): listavimo patikroms. Antroji – be web dydžio.
// Svoris kiekvienoje nuotraukoje kitas; „en“ – tie patys tekstai angliškai (lang/en/ftdsk.php).
const SIZES = {
    lt: { lead: 'Atsisiųsti:', print: 'Spausdinimui', original: 'originalas', phone: 'Telefonui ir socialiniams tinklams', weight: (n) => [`${11 + n},4 MB`, `0,${10 - n} MB`] },
    en: { lead: 'Download:', print: 'For printing', original: 'original', phone: 'For phone and social media', weight: (n) => [`${11 + n}.4 MB`, `0.${10 - n} MB`] },
};

function pageHtml({ marks = true, download = true, ratio = 0.6667, first = false, last = false, n = null, web = n !== 2, lang = 'lt' }) {
    const size = SIZES[lang];
    const [heavy, light] = size.weight(n ?? 1);
    const names = (name, note) => `<span class="viewer__name">${name}</span><span class="viewer__note">${note}</span>`;
    if (n !== null) [first, last] = [n === 1, n === 3];
    const to = (other, fallback) => (n === null ? fallback : `/p/${other}`);
    const q = n === null ? '' : `?n=${n}`;
    const [width, height] = ratio < 1 ? [4000, 6000] : [6000, 4000];
    const style = `--ratio: ${ratio}; background-color: #554433`;
    const heart = `<button class="heart" type="button" data-heart="p${n ?? 1}" aria-pressed="false" aria-label="Pažymėti nuotrauką ${n ?? 128}" hidden>
        <svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg></button>`;
    const config = { ask: 'action', csrf: 'x', page: 'photo', afterEmail: null, texts: TEXTS, urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' } };

    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><link rel="stylesheet" href="/css/ftdsk.css"></head><body class="viewer">
    <main class="viewer__frame">
        <img class="viewer__thumb" src="/photo-${ratio}.svg${q}" style="${style}" alt="">
        <img class="viewer__image" src="/photo-${ratio}.svg${q}" width="${width}" height="${height}" style="${style}" alt="Nuotrauka ${n ?? 128}">
    </main>
    <div class="viewer__chrome${marks ? '' : ' viewer__chrome--no-marks'}${download ? '' : ' viewer__chrome--no-download'}">
        <a class="link viewer__back" href="/g#p${n ?? 1}">← Visos nuotraukos</a>
        <div class="viewer__info"><div class="viewer__report"><p class="muted small"><a class="link" href="/report${q}">Pranešti</a></p></div><span class="viewer__position">${n === null ? '128 / 742' : `${n} / 3`}</span></div>
        <nav class="viewer__nav">${first ? '' : `<a class="link viewer__prev" href="${to(n - 1, '/a')}" rel="prev">← Ankstesnė</a>`}${last ? '' : `<a class="link viewer__next" href="${to(n + 1, '/b')}" rel="next">Kita →</a>`}</nav>
        ${marks ? `<div class="viewer__mark">${heart}<span class="viewer__tally"><span class="favorites__counter" id="favorites-counter" hidden></span><span class="favorites__submitted" id="favorites-submitted" role="status" hidden>Pateikta</span></span><button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button></div>
        <div class="favorites__bar" id="favorites-bar" hidden><p class="favorites__status" id="favorites-status" role="status" hidden></p><button class="link link--button" type="button" id="favorites-reload" hidden>Atnaujinti</button></div>` : ''}
        ${download ? `<span class="viewer__lead">${size.lead}</span>
        <button class="link link--button viewer__get" type="button" id="viewer-get" aria-haspopup="dialog" aria-expanded="false" hidden>Atsisiųsti</button>
        <div class="viewer__backdrop" id="viewer-backdrop" hidden></div>
        <span class="viewer__downloads" id="viewer-downloads"><a class="link viewer__save" id="photo-save" href="/d${q}" rel="nofollow">${names(size.print, `${size.original} · ${heavy}`)}</a>${web ? `<a class="link viewer__web" href="/w${q}" rel="nofollow">${names(size.phone, `2048 px · ${light}`)}</a>` : ''}<button class="link link--button viewer__cancel" type="button" id="viewer-cancel" hidden>Atšaukti</button></span>` : ''}
    </div>
    ${marks ? `<dialog class="dialog" id="favorites-dialog"><form class="dialog__body" id="favorites-form"><h2 id="favorites-dialog-title">x</h2><p id="favorites-dialog-lead">x</p><input class="field" id="favorites-email-input" type="email" required><p id="favorites-dialog-error" role="alert" hidden></p><button class="button" type="submit">OK</button><button class="link" type="button" id="favorites-dialog-cancel">X</button></form></dialog>
    <script type="application/json" id="favorites-config">${JSON.stringify(config)}</script><script src="/js/favorites.js" defer></script>` : ''}
    <script type="application/json" id="viewer-config">${JSON.stringify(VIEWER)}</script>
    ${download ? `<script type="application/json" id="photo-config">${JSON.stringify({ saving: 'Ruošiama…', ready: 'Paruošta. Bakstelėk dar kartą', retryAfterMs: 4000, lockMs: 1500 })}</script>
    <script src="/js/photo.js" defer></script><script src="/js/download-sheet.js" defer></script>` : ''}
    <script src="/js/viewer.js" defer></script><script src="/js/gestures.js" defer></script>
    </body></html>`;
}

function startServer() {
    const mock = { list: null, marks: [], slow: 0, gone: null, log: [], delay: {}, failState: false, askEmail: false, failMark: false };
    const server = http.createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const send = (type, content, headers = {}) => { res.writeHead(200, { 'Content-Type': type, ...headers }); res.end(content); };

        if (ASSETS[url.pathname]) return send(url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript; charset=utf-8', ASSETS[url.pathname]);
        if (url.pathname.startsWith('/photo-')) {
            const w = url.pathname.includes('0.6667') ? 600 : 900;
            const h = url.pathname.includes('0.6667') ? 900 : 600;

            return send('image/svg+xml', `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="#c98a5a"/><stop offset="1" stop-color="#3d5a6b"/></linearGradient></defs><rect width="100%" height="100%" fill="url(#g)"/></svg>`);
        }
        if (url.pathname === '/g/favorites' && mock.failState) { res.writeHead(500); return res.end(); }
        if (url.pathname === '/g/favorites/guest') return send('application/json', JSON.stringify({ guest: { email: 'a@b.lt' }, ask: 'action', marks: [], list: mock.list }));
        if (url.pathname.startsWith('/g/favorites/p')) {
            mock.log.push(`${req.method} ${url.pathname}`);
            if (mock.failMark) { res.writeHead(500); return res.end(); }
            if (mock.askEmail) {
                mock.askEmail = false;

                return setTimeout(() => { res.writeHead(403, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ error: 'email_required' })); }, 300);
            }

            return send('application/json', JSON.stringify({ marked: true, count: 13, limit: 30 }));
        }
        if (url.pathname === '/g/favorites') return send('application/json', JSON.stringify({ guest: { email: 'a@b.lt' }, ask: 'action', marks: mock.marks, list: mock.list }));
        if (url.pathname === '/d' && mock.pin) {
            res.writeHead(403, { 'Content-Type': 'application/json' });

            return res.end(JSON.stringify({ error: 'download_pin_required' }));
        }
        if (url.pathname === '/d' && String(req.headers.accept).includes('json')) return send('application/json', JSON.stringify({ url: '/file', name: 'p1.jpg', type: 'image/jpeg' }));
        if (url.pathname === '/file') return setTimeout(() => send('image/jpeg', 'img'), mock.slow);
        if (url.pathname === '/d' || url.pathname === '/w') return send('text/html', 'GAUTA');
        if (url.pathname === '/g') return send('text/html', 'TINKLELIS');
        const paged = url.pathname.match(/^\/p\/([123])$/);
        if (paged) {
            mock.log.push(url.pathname);
            if (mock.gone === url.pathname) return send('text/html; charset=utf-8', '<!doctype html><body>Nebėra');

            return setTimeout(() => send('text/html; charset=utf-8', pageHtml({ n: Number(paged[1]) }), { 'Content-Security-Policy': CSP }), mock.delay[url.pathname] || 0);
        }
        if (url.pathname === '/photo') {
            const q = Object.fromEntries(url.searchParams);

            return send('text/html; charset=utf-8', pageHtml({ marks: q.marks !== '0', download: q.download !== '0', ratio: Number(q.ratio || 0.6667), first: q.first === '1', last: q.last === '1', web: q.web !== '0', lang: q.lang }), { 'Content-Security-Policy': CSP });
        }
        res.writeHead(404);
        res.end();
    });

    return new Promise((resolve) => { server.listen(0, '127.0.0.1', () => resolve({ server, mock, baseUrl: `http://127.0.0.1:${server.address().port}` })); });
}

/** Matomų valdiklių ir kadro dėžės. */
const measure = () => {
    const box = (selector) => {
        const element = document.querySelector(selector);
        if (!element) return null;
        const r = element.getBoundingClientRect();

        return r.width === 0 || r.height === 0 ? null : { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height };
    };

    return {
        width: innerWidth, height: innerHeight,
        overflow: document.documentElement.scrollWidth > innerWidth || document.documentElement.scrollHeight > innerHeight,
        image: box('.viewer__image'), thumb: box('.viewer__thumb'),
        controls: Object.fromEntries(Object.entries({
            back: '.viewer__back', position: '.viewer__position', prev: '.viewer__prev', next: '.viewer__next', report: '.viewer__report a',
            heart: '.viewer__mark .heart', counter: '#favorites-counter', submitted: '#favorites-submitted', get: '#viewer-get', lead: '.viewer__lead', save: '.viewer__save', web: '.viewer__web', email: '#favorites-email',
        }).map(([name, selector]) => [name, box(selector)]).filter(([, value]) => value !== null)),
    };
};

const overlap = (a, b) => a.left < b.right - 0.5 && b.left < a.right - 0.5 && a.top < b.bottom - 0.5 && b.top < a.bottom - 0.5;
const middle = (b) => (b.left + b.right) / 2;

export async function photoChecks(browser) {
    const { server, mock, baseUrl } = await startServer();
    let failed = 0;

    async function run(name, fn) {
        const page = await browser.newPage();
        const problems = [];
        const open = async (view, query = '', list = null, marks = []) => {
            mock.list = list;
            mock.marks = marks;
            await page.setViewport({ width: VIEWS[view][0], height: VIEWS[view][1] });
            await page.goto(`${baseUrl}/photo?${query}`, { waitUntil: 'networkidle0' });

            return page.evaluate(measure);
        };
        const check = (ok, what) => { if (!ok) problems.push(what); };
        page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
        page.on('console', (m) => { if (m.text().includes('Content Security Policy')) problems.push(`CSP: ${m.text()}`); });
        try { await fn({ page, open, check }); } catch (e) { problems.push(e.message); } finally { await page.close(); }
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  photo: ${name}${problems.slice(0, 6).map((p) => `\n      ${p}`).join('')}`);
        failed += problems.length === 0 ? 0 : 1;
    }

    /** Bendros taisyklės: nieko už ekrano, niekas neužlipa vienas ant kito, taikiniai ≥44 px, miniatiūra po kadru. */
    const common = (check, m, label) => {
        check(!m.overflow, `${label}: slinktis`);
        const entries = Object.entries(m.controls);
        for (const [name, b] of entries) {
            check(b.left >= 0 && b.top >= 0 && b.right <= m.width + 0.5 && b.bottom <= m.height + 0.5, `${label}: ${name} už ekrano`);
            if (!['position', 'counter', 'submitted', 'lead'].includes(name)) check(b.height >= 44 && b.width >= 40, `${label}: ${name} mažas taikinys ${Math.round(b.width)}×${Math.round(b.height)}`);
        }
        entries.forEach(([a, boxA], i) => entries.slice(i + 1).forEach(([b, boxB]) => check(!overlap(boxA, boxB), `${label}: ${a} užlipa ant ${b}`)));
        check(m.controls.email === undefined, `${label}: matomas „Keisti“`);
        check(['left', 'top', 'width', 'height'].every((key) => Math.abs(m.thumb[key] - m.image[key]) < 1), `${label}: miniatiūra ne kadro vietoje`);
    };
    const list = (locked) => ({ limit: 30, count: 12, submitted: locked, locked });

    try {
        for (const ratio of [0.6667, 1.5]) {
            const q = `ratio=${ratio}`;

            await run(`telefonas stačiai (kadras ${ratio}): kadras per visą ekraną, širdelė kairėje, atsisiuntimai dešinėje`, async ({ open, check }) => {
                const m = await open('portrait', q, list(false), ['p1']);
                common(check, m, 'stačiai');
                const c = m.controls;
                check(Math.abs(m.image.width - Math.min(m.width, m.height * ratio)) < 2, 'kadras neišnaudoja ekrano');
                check(c.heart.left < 24 && c.counter.left >= c.heart.right - 1, 'širdelė ir skaitiklis ne kairėje');
                check(c.get.right > m.width - 24 && c.get.left > c.counter.right && c.save === undefined, '„Atsisiųsti“ ne dešinėje');
                check(Math.abs(middle(c.report) - m.width / 2) < 2 && c.report.top >= c.heart.bottom - 1, '„Pranešti“ ne per vidurį apačioje');
                check(c.back.top < 60 && c.position.right > m.width - 24, 'viršutinė eilutė ne viršuje');
            });

            await run(`telefonas gulsčiai (kadras ${ratio}): kadras per visą aukštį tarp kolonų`, async ({ open, check }) => {
                const m = await open('landscape', q, list(false), ['p1']);
                common(check, m, 'gulsčiai');
                const c = m.controls;
                check(Math.abs(m.image.height - Math.min(m.height, (m.width - 256) / ratio)) < 2, 'kadras neišnaudoja vietos');
                for (const name of ['back', 'prev', 'next', 'report']) check(c[name].right <= 128.5, `${name} ne kairėje kolonoje`);
                for (const name of ['position', 'heart', 'counter', 'get']) check(c[name].left >= m.width - 128.5, `${name} ne dešinėje kolonoje`);
                check(c.get.bottom > m.height - 24 && c.report.bottom > m.height - 24, 'apatiniai valdikliai ne apačioje');
            });

            await run(`kompiuteris (kadras ${ratio}): juostos 64 px, kadras tarp jų, širdelė, „Atsisiųsti:“ ir abi nuorodos`, async ({ open, check }) => {
                const m = await open('desktop', q, list(false), ['p1']);
                common(check, m, 'kompiuteris');
                const c = m.controls;
                check(Math.abs(m.image.top - 64) < 1 && Math.abs(m.image.bottom - (m.height - 64)) < 1, 'kadras ne tarp juostų');
                check(c.back.bottom <= 64.5 && c.report.bottom <= 64.5 && c.position.bottom <= 64.5, 'viršutinė juosta');
                for (const name of ['prev', 'heart', 'lead', 'save', 'web', 'next']) check(c[name].top >= m.height - 64.5, `${name} ne apatinėje juostoje`);
                check(c.prev.right < c.heart.left && c.counter.right < c.lead.left && c.lead.right < c.save.left && c.save.right < c.web.left && c.web.right < c.next.left, 'apatinės juostos tvarka');
                check(Math.abs(middle({ left: c.heart.left, right: c.web.right }) - m.width / 2) < 3, 'širdelė ir atsisiuntimai ne centre');
            });
        }

        await run('be atsisiuntimo (laikinas slaptažodis) – širdelė per vidurį; be širdelių – atsisiuntimai per vidurį', async ({ open, check }) => {
            let m = await open('portrait', 'download=0', list(false));
            common(check, m, 'be atsisiuntimo');
            check(Math.abs(middle({ left: m.controls.heart.left, right: m.controls.counter.right }) - m.width / 2) < 3, 'širdelė ne per vidurį');
            m = await open('portrait', 'marks=0');
            common(check, m, 'be širdelių');
            check(Math.abs(middle(m.controls.get) - m.width / 2) < 3, '„Atsisiųsti“ ne per vidurį');
        });

        for (const view of ['landscape', 'desktop']) {
            await run(`${view}: būsenos (pateikta, be atsisiuntimo, be širdelių, klaidos pranešimas) nieko neuždengia`, async ({ page, open, check }) => {
                const m = await open(view, '', list(true), ['p1']);
                common(check, m, 'pateikta');
                check(m.controls.submitted.top >= m.controls.counter.bottom - 1, '„Pateikta“ ne po skaitikliu');
                common(check, await open(view, 'download=0', list(false)), 'be atsisiuntimo');
                common(check, await open(view, 'marks=0'), 'be širdelių');
                await open(view, '', list(false));
                await page.evaluate(() => {
                    document.getElementById('favorites-bar').hidden = false;
                    const status = document.getElementById('favorites-status');
                    status.hidden = false;
                    status.textContent = 'Puslapis paseno. Atnaujink jį, kad galėtum žymėti toliau.';
                    document.getElementById('favorites-reload').hidden = false;
                });
                common(check, await page.evaluate(measure), 'pranešimas');
                check(await page.$eval('#favorites-bar', (e) => getComputedStyle(e).backgroundColor !== 'rgba(0, 0, 0, 0)'), 'pranešimas be pagrindo');
            });
        }

        for (const [width, height] of [[320, 568], [360, 640], [390, 844]]) {
            await run(`siauras telefonas ${width}: ilga paruošimo eilutė ir klaidos pranešimas nieko neišstumia`, async ({ page, open, check }) => {
                await open('portrait', '', list(false), ['p1']);
                await page.setViewport({ width, height });
                await page.evaluate(() => {
                    document.querySelector('#photo-save .viewer__name').textContent = 'Paruošta. Bakstelėk dar kartą';
                    document.getElementById('favorites-bar').hidden = false;
                    const status = document.getElementById('favorites-status');
                    status.hidden = false;
                    status.textContent = 'Puslapis paseno. Atnaujink jį, kad galėtum žymėti toliau.';
                    document.getElementById('favorites-reload').hidden = false;
                });
                const m = await page.evaluate(measure);
                common(check, m, `${width}`);
                for (const name of ['back', 'counter']) check(m.controls[name].height <= 44, `${name} laužomas`);
                const bar = await page.$eval('#favorites-bar', (e) => { const r = e.getBoundingClientRect(); return { left: r.left, right: r.right, shade: getComputedStyle(e).backgroundColor }; });
                check(bar.left >= 0 && bar.right <= width && bar.shade !== 'rgba(0, 0, 0, 0)', `pranešimas: ${JSON.stringify(bar)}`);
            });
        }

        await run('pirmas ir paskutinis kadras: likusi nuoroda savo gale', async ({ open, check }) => {
            const first = await open('portrait', 'first=1', list(false));
            common(check, first, 'pirmas');
            check(first.controls.next.right > first.width - 24, '„Kita“ ne dešinėje');
            const last = await open('portrait', 'last=1', list(false));
            common(check, last, 'paskutinis');
            check(last.controls.prev.left < 24, '„Ankstesnė“ ne kairėje');
        });

        await run('pateikta atranka: pažymėta lieka ryški, kita prigęsta, abi nepaspaudžiamos, „Pateikta“ po skaitikliu', async ({ page, open, check }) => {
            const heart = () => page.$eval('.heart', (e) => ({ disabled: e.disabled, opacity: getComputedStyle(e).opacity }));
            const m = await open('portrait', '', list(true), ['p1']);
            common(check, m, 'pateikta');
            check(m.controls.submitted.top >= m.controls.counter.bottom - 1, '„Pateikta“ ne po skaitikliu');
            let now = await heart();
            check(now.disabled && now.opacity === '1', `pažymėta: ${JSON.stringify(now)}`);
            await open('portrait', '', list(true));
            now = await heart();
            check(now.disabled && now.opacity === '0.4', `nepažymėta: ${JSON.stringify(now)}`);
        });

        // Telefonas su „Pasidalinti“ meniu: photo.js ruošia originalą; window.shares – kas atiduota meniu.
        const phone = async (page, open, view = 'portrait', slow = 0) => {
            await page.evaluateOnNewDocument(() => {
                const real = window.matchMedia.bind(window);
                window.matchMedia = (q) => (q === '(pointer: coarse)' ? { matches: true } : real(q));
                window.shares = [];
                navigator.canShare = () => true;
                navigator.share = (data) => { window.shares.push(data.files[0].name); return Promise.resolve(); };
            });
            mock.slow = slow;
            // Be animacijos: puppeteer nespaudžia ant dar važiuojančio lapo.
            await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
            await open(view, '', list(false));
        };
        const sheet = (page) => page.evaluate(() => {
            const box = document.querySelector('.viewer__downloads').getBoundingClientRect();
            const save = document.getElementById('photo-save');
            const note = save.querySelector('.viewer__note');

            return {
                shown: box.height > 0, bottom: Math.round(innerHeight - box.bottom), width: Math.round(box.width),
                rows: [...document.querySelectorAll('.viewer__downloads > *')].map((e) => [[...(e.children.length ? e.children : [e])].map((part) => part.textContent).join(' | '), Math.round(e.getBoundingClientRect().height)]),
                focus: document.activeElement.id, save: save.querySelector('.viewer__name').textContent, note: note.textContent, noted: note.getBoundingClientRect().height > 0, ready: save.classList.contains('is-ready'), shares: window.shares.length, path: location.pathname,
            };
        });
        // Ką tik pajudėjęs lapas bakstelėjimų dar nepriima (download-sheet.js).
        const settle = () => new Promise((r) => setTimeout(r, 400));
        const tap = async (page, selector) => { await settle(); await page.click(selector); };
        // Mažesnis dydis paspaudžiamas, bet puslapis neišeina: galima žiūrėti, kas vyksta toliau.
        const stay = (page) => page.evaluate(() => document.addEventListener('click', (e) => { if (e.target.closest('.viewer__web')) e.preventDefault(); }));
        const until = async (page, ok) => {
            const end = Date.now() + 4000;
            let now = await sheet(page);
            while (Date.now() < end && !ok(now)) { await new Promise((r) => setTimeout(r, 30)); now = await sheet(page); }

            return now;
        };

        for (const view of ['portrait', 'landscape']) {
            await run(`lapas (${view}): „Atsisiųsti“ atidaro, eilės 64 px, Esc, „Atšaukti“ ir bakstelėjimas šalia uždaro`, async ({ page, open, check }) => {
                await phone(page, open, view);
                let now = await sheet(page);
                check(!now.shown, 'nuorodos matomos dar neatidarius');
                for (const how of ['esc', 'cancel', 'outside']) {
                    await tap(page, '#viewer-get');
                    now = await until(page, (s) => s.shown && s.bottom === 0);
                    await settle();
                    check(now.shown && now.bottom === 0 && now.width === VIEWS[view][0], `lapas ne apačioje: ${JSON.stringify(now)}`);
                    check(JSON.stringify(now.rows) === JSON.stringify([['Spausdinimui | originalas · 12,4 MB', 64], ['Telefonui ir socialiniams tinklams | 2048 px · 0,9 MB', 64], ['Atšaukti', 44]]), `eilės: ${JSON.stringify(now.rows)}`);
                    check(now.focus === 'photo-save', `fokusas ${now.focus}`);
                    if (how === 'esc') await page.keyboard.press('Escape');
                    if (how === 'cancel') await page.click('#viewer-cancel');
                    if (how === 'outside') await page.mouse.click(VIEWS[view][0] / 2, 30);
                    now = await sheet(page);
                    check(!now.shown && now.focus === 'viewer-get', `${how}: ${JSON.stringify(now)}`);
                }
            });
        }

        await run('lapas: originalas ruošiamas lape, meniu atidaromas ir lapas užsidaro; „Atšaukti“ nutraukia', async ({ page, open, check }) => {
            await phone(page, open, 'portrait', 300);
            await page.click('#viewer-get');
            await tap(page, '#photo-save');
            let now = await sheet(page);
            check(now.shown && now.save === 'Ruošiama…' && now.noted && now.note === 'originalas · 12,4 MB', `ruošiama: ${JSON.stringify(now)}`);
            now = await until(page, (s) => !s.shown);
            check(!now.shown && now.shares === 1, `atiduota: ${JSON.stringify(now)}`);
            await tap(page, '#viewer-get');
            await tap(page, '#photo-save');
            await page.click('#viewer-cancel');
            await new Promise((r) => setTimeout(r, 600));
            now = await sheet(page);
            check(now.shares === 1 && now.save === 'Spausdinimui' && now.note === 'originalas · 12,4 MB' && now.path === '/photo', `po „Atšaukti“: ${JSON.stringify(now)}`);
        });

        await run('lapas: nespėjus – baltas „Paruošta“, antras bakstelėjimas atidaro meniu ir uždaro lapą', async ({ page, open, check }) => {
            await phone(page, open);
            await page.evaluate(() => {
                navigator.share = () => Promise.reject(new DOMException('x', 'NotAllowedError'));
                const now = Date.now;
                let extra = 0;
                Date.now = () => now() + (extra += 5000);
            });
            await page.click('#viewer-get');
            await tap(page, '#photo-save');
            const now = await until(page, (s) => s.ready);
            check(now.shown && now.ready && now.save === 'Paruošta. Bakstelėk dar kartą' && !now.noted, `paruošta: ${JSON.stringify(now)}`);
            check(await page.$eval('#photo-save', (e) => getComputedStyle(e).backgroundColor) === 'rgb(255, 255, 255)', 'ne baltas');
            await page.evaluate(() => { navigator.share = () => { window.shares.push('p1'); return new Promise(() => {}); }; });
            // Jau paruoštas failas „Atšaukti“ nepamiršta: kitą kartą meniu atsidaro iš karto.
            await page.click('#viewer-cancel');
            await tap(page, '#viewer-get');
            check((await sheet(page)).ready, 'paruoštas failas pamirštas');
            await tap(page, '#photo-save');
            const after = await sheet(page);
            check(!after.shown && after.shares === 1, `antras bakstelėjimas: ${JSON.stringify(after)}`);
        });

        await run('lapas: mažesnis dydis uždaro iš karto ir atsisiunčia; PIN nuoroda uždaro lapą', async ({ page, open, check }) => {
            await phone(page, open);
            await page.click('#viewer-get');
            await page.evaluate(() => {
                const web = document.querySelector('.viewer__web');
                web.setAttribute('data-needs-pin', '');
                // Taip elgiasi pin.js: sustabdo paspaudimą dokumento „capture“ fazėje.
                document.addEventListener('click', (e) => { if (e.target.closest('a[data-needs-pin]')) { e.preventDefault(); e.stopPropagation(); } }, true);
            });
            await tap(page, '.viewer__web');
            let now = await sheet(page);
            check(!now.shown && now.path === '/photo', `PIN: ${JSON.stringify(now)}`);
            await page.$eval('.viewer__web', (e) => e.removeAttribute('data-needs-pin'));
            await tap(page, '#viewer-get');
            await settle();
            await Promise.all([page.waitForNavigation(), page.click('.viewer__web')]);
            check(new URL(page.url()).pathname === '/w', 'web neatsisiuntė');
        });

        await run('lapas: dvigubas bakstelėjimas „Atsisiųsti“ ar „Atšaukti“ nieko nepasirenka', async ({ page, open, check }) => {
            await phone(page, open);
            const at = await page.$eval('#viewer-get', (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; });
            await page.mouse.click(...at);
            await page.mouse.click(...at);
            await new Promise((r) => setTimeout(r, 200));
            let now = await sheet(page);
            check(now.shown && now.path === '/photo' && now.save === 'Spausdinimui' && now.note === 'originalas · 12,4 MB' && now.shares === 0, `„Atsisiųsti“: ${JSON.stringify(now)}`);
            await settle();
            const cancel = await page.$eval('#viewer-cancel', (e) => { const r = e.getBoundingClientRect(); return [r.left + 20, r.top + r.height / 2]; });
            await page.mouse.click(...cancel);
            await page.mouse.click(...cancel);
            await new Promise((r) => setTimeout(r, 200));
            now = await sheet(page);
            check(!now.shown && now.path === '/photo', `„Atšaukti“: ${JSON.stringify(now)}`);
        });

        await run('lapas: mažesnis dydis ruošiant originalą jį nutraukia', async ({ page, open, check }) => {
            await phone(page, open, 'portrait', 600);
            await stay(page);
            await page.click('#viewer-get');
            await tap(page, '#photo-save');
            await page.click('.viewer__web');
            await new Promise((r) => setTimeout(r, 900));
            const now = await sheet(page);
            check(!now.shown && now.shares === 0 && now.save === 'Spausdinimui' && now.note === 'originalas · 12,4 MB', JSON.stringify(now));
        });

        await run('lapas: serveriui paprašius PIN lapas užsidaro prieš PIN langą', async ({ page, open, check }) => {
            await phone(page, open);
            mock.pin = true;
            await page.evaluate(() => { window.ftdskPin = { open: () => { window.sheetWasOpen = document.querySelector('.viewer__chrome').classList.contains('viewer__chrome--open'); } }; });
            await page.click('#viewer-get');
            await tap(page, '#photo-save');
            const now = await until(page, (s) => !s.shown);
            mock.pin = false;
            check(!now.shown && await page.evaluate(() => window.sheetWasOpen === false), JSON.stringify(now));
        });

        await run('be JS abi nuorodos matomos juostoje; kompiuteryje „Atsisiųsti“ nėra', async ({ page, open, check }) => {
            await page.setJavaScriptEnabled(false);
            let m = await open('portrait');
            check(m.controls.save !== undefined && m.controls.web !== undefined, 'be JS nuorodų nematyti');
            check(await page.$eval('#viewer-get', (e) => e.getBoundingClientRect().height) === 0, 'be JS matomas mygtukas');
            await page.setJavaScriptEnabled(true);
            m = await open('desktop');
            check(m.controls.save !== undefined && m.controls.web !== undefined, 'kompiuteryje nuorodų nematyti');
            check(await page.$$eval('#viewer-get, #viewer-cancel, .viewer__note', (all) => all.every((e) => e.getBoundingClientRect().height === 0)), 'kompiuteryje matomi lapo elementai');
        });

        // Listavimas be perkrovimo: window.same išlieka tik tada, kai puslapis tas pats.
        const state = (page) => page.evaluate(() => ({
            path: location.pathname, same: window.same === true,
            position: document.querySelector('.viewer__position').textContent,
            image: document.querySelector('.viewer__image').getAttribute('src').split('?')[1],
            thumb: document.querySelector('.viewer__thumb').getAttribute('src').split('?')[1],
            alt: document.querySelector('.viewer__image').alt,
            back: document.querySelector('.viewer__back').getAttribute('href'),
            report: document.querySelector('.viewer__report a').getAttribute('href'),
            prev: document.querySelector('a.viewer__prev')?.getAttribute('href') ?? null,
            next: document.querySelector('a.viewer__next')?.getAttribute('href') ?? null,
            save: document.getElementById('photo-save').getAttribute('href'),
            notes: [...document.querySelectorAll('.viewer__note')].map((e) => e.textContent).join(' | '),
            names: [...document.querySelectorAll('.viewer__name')].map((e) => e.textContent).join(' | '),
            web: document.querySelector('a.viewer__web')?.getAttribute('href') ?? null,
            heart: document.querySelector('.heart').dataset.heart,
            marked: document.querySelector('.heart').getAttribute('aria-pressed'),
        }));
        const expect = async (page, check, expected, what) => {
            const end = Date.now() + 3000;
            const wrong = (now) => Object.entries(expected).filter(([key, value]) => now[key] !== value);
            let now = await state(page);
            while (Date.now() < end && wrong(now).length) { await new Promise((r) => setTimeout(r, 30)); now = await state(page); }
            check(wrong(now).length === 0, `${what}: ${wrong(now).map(([k, v]) => `${k} = ${JSON.stringify(now[k])}, laukta ${JSON.stringify(v)}`).join('; ')}`);
        };
        const start = async (page, n = 1, marks = ['p2'], touch = false) => {
            mock.marks = marks;
            mock.list = list(false);
            mock.gone = null;
            mock.delay = {};
            mock.failState = false;
            mock.askEmail = false;
            mock.failMark = false;
            mock.log = [];
            await page.setViewport({ width: 390, height: 844, hasTouch: touch });
            await page.goto(`${baseUrl}/p/${n}`, { waitUntil: 'networkidle0' });
            await page.evaluate(() => { window.same = true; });
        };

        await run('listavimas klavišais: kadras, numeris, kaimynai, atsisiuntimai, širdelė – be perkrovimo', async ({ page, check }) => {
            await start(page);
            const depth = await page.evaluate(() => history.length);
            await expect(page, check, { prev: null, next: '/p/2', marked: 'false' }, 'pirmas');
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { same: true, path: '/p/2', position: '2 / 3', image: 'n=2', thumb: 'n=2', alt: 'Nuotrauka 2', back: '/g#p2', report: '/report?n=2', prev: '/p/1', next: '/p/3', save: '/d?n=2', web: null, notes: 'originalas · 13,4 MB', names: 'Spausdinimui', heart: 'p2', marked: 'true' }, 'antras');
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { same: true, path: '/p/3', prev: '/p/2', next: null, web: '/w?n=3', notes: 'originalas · 14,4 MB | 2048 px · 0,7 MB', names: 'Spausdinimui | Telefonui ir socialiniams tinklams', marked: 'false' }, 'trečias');
            await page.keyboard.press('ArrowRight');
            await page.keyboard.press('ArrowLeft');
            await expect(page, check, { same: true, path: '/p/2', web: null, next: '/p/3' }, 'atgal');
            check(await page.evaluate(() => history.length) === depth, 'istorija auga');
            check(await page.$eval('.viewer__image', (e) => !e.classList.contains('is-loading')), 'kadras liko paslėptas');
        });

        await run('listavimas tarp nuotraukų su abiem dydžiais: abu svoriai nauji; nežinomas svoris dingsta', async ({ page, check }) => {
            await start(page);
            await page.evaluate(() => {
                const real = window.fetch;
                // Kaimynas /p/2 čia turi mažesnį dydį, bet originalo svoris nežinomas.
                window.fetch = async (url, options) => {
                    const response = await real(url, options);
                    if (!String(url).endsWith('/p/2')) return response;
                    const other = await (await real(String(url).replace('/p/2', '/p/3'))).text();
                    const doc = other.replaceAll('/p/2', '/p/1').replace('originalas · 14,4 MB', 'originalas');

                    return { status: 200, url: response.url, text: () => Promise.resolve(doc) };
                };
                document.dispatchEvent(new CustomEvent('ftdsk:pin-accepted'));
            });
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { same: true, path: '/p/2', notes: 'originalas | 2048 px · 0,7 MB', names: 'Spausdinimui | Telefonui ir socialiniams tinklams' }, 'svoriai');
        });

        await run('lapas: listant ruošiamas originalas grįžta su naujos nuotraukos svoriu', async ({ page, open, check }) => {
            await phone(page, open, 'portrait', 600);
            await start(page);
            await page.click('#viewer-get');
            await tap(page, '#photo-save');
            check((await sheet(page)).save === 'Ruošiama…', 'neruošiama');
            await page.evaluate(() => window.ftdskViewer.go(new URL('/p/2', location.href).href, 0));
            await expect(page, check, { same: true, path: '/p/2', names: 'Spausdinimui', notes: 'originalas · 13,4 MB' }, 'po listavimo');
        });

        for (const lang of ['lt', 'en']) {
            await run(`siauriausias kompiuteris 1000 px (${lang}): viskas vienoje eilutėje`, async ({ page, open, check }) => {
                await open('desktop', `lang=${lang}`, list(true), ['p1']);
                await page.setViewport({ width: 1000, height: 800 });
                const m = await page.evaluate(measure);
                common(check, m, lang);
                for (const name of ['heart', 'lead', 'save', 'web', 'prev', 'next']) check(m.controls[name].height <= 48, `${name} laužomas`);
                check(m.controls.lead.height <= 20.5, 'užrašas laužomas');
            });

            await run(`be JS (${lang}): ilgas pavadinimas telpa stačiai ir gulsčiai`, async ({ page, open, check }) => {
                await page.setJavaScriptEnabled(false);
                for (const view of ['portrait', 'landscape']) {
                    const m = await open(view, `lang=${lang}`);
                    common(check, m, view);
                    check(m.controls.save !== undefined && m.controls.web !== undefined && m.controls.lead === undefined, `${view}: nuorodos`);
                    if (view === 'portrait') {
                        const alone = await open(view, `lang=${lang}&marks=0`);
                        await page.setViewport({ width: 360, height: 640 });
                        for (const at of [alone, await page.evaluate(measure)]) {
                            common(check, at, 'be širdelių');
                            const [save, web] = [at.controls.save, at.controls.web];
                            const sides = save.top === web.top ? [[save.left, web.right]] : [[save.left, save.right], [web.left, web.right]];
                            for (const [left, right] of sides) check(Math.abs((left + right) / 2 - at.width / 2) < 3, `be širdelių ${at.width}: ne per vidurį`);
                        }
                    }
                    if (view === 'landscape') for (const name of ['save', 'web']) check(m.controls[name].left >= m.width - 128.5, `${name} ne kolonoje`);
                }
            });
        }

        await run('kompiuteris: be širdelių, be mažesnio dydžio ar be atsisiuntimo likę valdikliai centre', async ({ open, check }) => {
            for (const [query, first, last] of [['marks=0', 'lead', 'web'], ['web=0', 'heart', 'save'], ['marks=0&web=0', 'lead', 'save'], ['download=0', 'heart', 'counter']]) {
                const m = await open('desktop', query, list(false));
                common(check, m, query);
                check(Math.abs(middle({ left: m.controls[first].left, right: m.controls[last].right }) - m.width / 2) < 3, `${query}: ne centre`);
                check((m.controls.lead === undefined) === (query === 'download=0'), `${query}: „Atsisiųsti:“`);
            }
        });

        await run('listavimas nuorodomis ir greiti paspaudimai: kadrai nesusimaišo; Esc grįžta į tinklelį', async ({ page, check }) => {
            await start(page);
            await page.click('a.viewer__next');
            await expect(page, check, { same: true, path: '/p/2', image: 'n=2' }, 'nuoroda');
            await page.keyboard.press('ArrowRight');
            await page.keyboard.press('ArrowLeft');
            await new Promise((r) => setTimeout(r, 300));
            const now = await state(page);
            check(now.path === `/p/${now.image.slice(2)}` && now.position.startsWith(now.image.slice(2)) && now.heart === `p${now.image.slice(2)}`, `sumaišyta: ${JSON.stringify(now)}`);
            await Promise.all([page.waitForNavigation(), page.keyboard.press('Escape')]);
            check(new URL(page.url()).pathname === '/g', `Esc: ${page.url()}`);
        });

        await run('kai kaimyno puslapio nebėra – įprasta nuoroda', async ({ page, check }) => {
            await start(page);
            mock.gone = '/p/2';
            await page.evaluate(() => document.dispatchEvent(new CustomEvent('ftdsk:pin-accepted')));
            await new Promise((r) => setTimeout(r, 200));
            await Promise.all([page.waitForNavigation(), page.keyboard.press('ArrowRight')]);
            check(await page.evaluate(() => location.pathname === '/p/2' && document.body.textContent === 'Nebėra'), 'neatsidarė įprastai');
        });

        await run('atidarytas lapas klavišus pasilieka sau', async ({ page, check }) => {
            await start(page);
            await page.click('#viewer-get');
            await page.keyboard.press('ArrowRight');
            await new Promise((r) => setTimeout(r, 200));
            await expect(page, check, { path: '/p/1' }, 'lapas atidarytas');
            await page.keyboard.press('Escape');
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { path: '/p/2' }, 'uždarius');
        });

        await run('lėtas ryšys: pavėlavęs atsakymas kadro nebekeičia', async ({ page, check }) => {
            await start(page, 2);
            await page.evaluate(() => document.dispatchEvent(new CustomEvent('ftdsk:pin-accepted')));
            await new Promise((r) => setTimeout(r, 200));
            mock.delay = { '/p/3': 600 };
            await page.evaluate(() => document.dispatchEvent(new CustomEvent('ftdsk:pin-accepted')));
            await page.keyboard.press('ArrowRight');
            await new Promise((r) => setTimeout(r, 100));
            await page.keyboard.press('ArrowLeft');
            await new Promise((r) => setTimeout(r, 900));
            await expect(page, check, { same: true, path: '/p/1', image: 'n=1', heart: 'p1' }, 'paskutinis paspaudimas');
        });

        await run('atidarytas langas pasilieka klavišus, Ctrl+paspaudimas lieka naršyklei', async ({ page, check }) => {
            await start(page);
            await page.evaluate(() => document.body.insertAdjacentHTML('beforeend', '<dialog open id="d">x</dialog>'));
            await page.keyboard.press('ArrowRight');
            await new Promise((r) => setTimeout(r, 300));
            await expect(page, check, { path: '/p/1' }, 'langas');
            check(await page.evaluate(() => {
                document.getElementById('d').remove();
                let taken;
                window.addEventListener('click', (e) => { taken = e.defaultPrevented; e.preventDefault(); }, { once: true });
                document.querySelector('a.viewer__next').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true }));

                return taken === false;
            }), 'Ctrl paspaudimas perimtas');
        });

        await run('nepavykusi širdelių būsena paprašoma iš naujo perlistelėjus', async ({ page, check }) => {
            await start(page);
            mock.failState = true;
            await page.reload({ waitUntil: 'networkidle0' });
            mock.failState = false;
            await page.evaluate(() => { window.same = true; });
            await page.keyboard.press('ArrowRight');
            await page.waitForSelector('.heart:not([hidden])', { timeout: 3000 });
            await expect(page, check, { same: true, path: '/p/2', marked: 'true' }, 'po perėjimo');
        });

        await run('perlistelėjus iki atsakymo, įrašytas el. paštas pažymi tą nuotrauką, kurią bakstelėjo', async ({ page, check }) => {
            await start(page, 1, []);
            mock.askEmail = true;
            await page.click('.heart');
            await page.keyboard.press('ArrowRight');
            await page.waitForSelector('#favorites-dialog[open]', { timeout: 3000 });
            await page.type('#favorites-dialog input[type="email"]', 'a@b.lt');
            await page.keyboard.press('Enter');
            await new Promise((r) => setTimeout(r, 500));
            check(mock.log.filter((l) => l === 'PUT /g/favorites/p1').length === 2, `užklausos: ${mock.log}`);
            await expect(page, check, { path: '/p/2', marked: 'false' }, 'kita nuotrauka');
        });

        // Pirštas: nuo [x, y] per [dx, dy]; rest – kiek ms palaikomas vietoje prieš atleidžiant.
        const swipe = async (page, [x, y], [dx, dy], rest = 0, during = null) => {
            await page.touchscreen.touchStart(x, y);
            for (let step = 1; step <= 4; step++) await page.touchscreen.touchMove(x + (dx * step) / 4, y + (dy * step) / 4);
            const seen = during ? await during() : null;
            if (rest) await new Promise((r) => setTimeout(r, rest));
            await page.touchscreen.touchEnd();

            return seen;
        };
        // Braukiant juda rėmas, priartinant – pats vaizdas.
        const moved = (page) => page.evaluate(() => document.querySelector('.viewer__frame').style.transform || document.querySelector('.viewer__image').style.transform);
        const wait = () => new Promise((r) => setTimeout(r, 300));

        await run('braukimas: kadras seka pirštą ir perverčia į abi puses be perkrovimo', async ({ page, check }) => {
            await start(page, 1, ['p2'], true);
            const during = await swipe(page, [300, 400], [-160, 4], 0, () => moved(page));
            check(during === 'translateX(-160px)', `seka pirštą: ${during}`);
            await expect(page, check, { same: true, path: '/p/2', position: '2 / 3', heart: 'p2', marked: 'true' }, 'į kairę');
            await swipe(page, [100, 400], [160, 0]);
            await expect(page, check, { same: true, path: '/p/1' }, 'į dešinę');
            await wait();
            check(await moved(page) === '', 'kadras liko pastumtas');
        });

        await run('braukimas: trumpas lėtas grįžta, greitas perverčia, krašte priešinasi', async ({ page, check }) => {
            await start(page, 1, [], true);
            await swipe(page, [300, 400], [-60, 0], 200);
            await wait();
            await expect(page, check, { path: '/p/1' }, 'trumpas lėtas');
            check(await moved(page) === '', 'negrįžo');
            const during = await swipe(page, [100, 400], [200, 0], 0, () => moved(page));
            check(during === 'translateX(50px)', `kraštas: ${during}`);
            await wait();
            await expect(page, check, { path: '/p/1' }, 'kraštas');
            await swipe(page, [300, 400], [-70, 0]);
            await expect(page, check, { same: true, path: '/p/2' }, 'greitas');
        });

        await run('braukimas: nuo kairio krašto, žemyn, ant valdiklio ir su atidarytu lapu neverčia', async ({ page, check }) => {
            await start(page, 2, [], true);
            await swipe(page, [10, 400], [200, 0]);
            await swipe(page, [200, 300], [30, 80]);
            const next = await page.$eval('a.viewer__next', (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; });
            await swipe(page, next, [-200, 0]);
            await page.click('#viewer-get');
            await swipe(page, [300, 300], [-200, 0]);
            await wait();
            await expect(page, check, { same: true, path: '/p/2' }, 'neturėjo persiversti');
            check(await moved(page) === '', 'kadras pastumtas');
        });

        await run('braukimas lėtame ryšyje: kadras grįžta, o atėjęs puslapis vidury naujo judesio kadro neperšoka', async ({ page, check }) => {
            await start(page, 1, [], true);
            mock.delay = { '/p/2': 700 };
            await page.evaluate(() => document.dispatchEvent(new CustomEvent('ftdsk:pin-accepted')));
            await swipe(page, [300, 400], [-200, 0]);
            await wait();
            check(await moved(page) === '', 'kadras liko pastumtas');
            await expect(page, check, { path: '/p/1' }, 'dar kelyje');
            await page.touchscreen.touchStart(300, 400);
            await page.touchscreen.touchMove(150, 400);
            await expect(page, check, { path: '/p/2' }, 'atėjo');
            await page.touchscreen.touchEnd();
            await wait();
            await expect(page, check, { same: true, path: '/p/2' }, 'neperšoko');
        });

        const touch = async (page, x = 195, y = 400) => { await page.touchscreen.touchStart(x, y); await page.touchscreen.touchEnd(); };
        const twice = async (page) => { await touch(page); await touch(page, 200, 405); };
        const panels = (page) => page.$eval('.viewer__chrome', (e) => getComputedStyle(e).visibility);
        const marking = () => mock.log.filter((line) => line.includes('/g/favorites/'));
        // Du pirštai aplink kadro vidurį: atstumas tarp jų iš $from į $to.
        const pinch = async (page, from, to) => {
            const cdp = await page.createCDPSession();
            const points = (d) => [{ x: 195 - d / 2, y: 400, id: 1 }, { x: 195 + d / 2, y: 400, id: 2 }];
            await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: points(from) });
            for (let step = 1; step <= 4; step++) await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: points(from + ((to - from) * step) / 4) });
            await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
            await cdp.detach();
        };

        await run('bakstelėjimas paslepia valdiklius ir vėl parodo', async ({ page, check }) => {
            await start(page, 1, [], true);
            const heart = await page.$eval('.heart', (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; });
            await touch(page);
            check(await panels(page) === 'visible', 'pasislėpė nepalaukus antro bakstelėjimo');
            await new Promise((r) => setTimeout(r, 700));
            check(await panels(page) === 'hidden', 'nepasislėpė');
            check(await page.evaluate(([x, y]) => !document.elementFromPoint(x, y).closest('button'), heart), 'paslėptas mygtukas paspaudžiamas');
            await touch(page);
            await new Promise((r) => setTimeout(r, 700));
            check(await panels(page) === 'visible', 'negrįžo');
            await expect(page, check, { same: true, path: '/p/1', marked: 'false' }, 'bakstelėjimas');
        });

        await run('dvigubas bakstelėjimas pažymi, antrą kartą nenuima, valdiklių neslepia', async ({ page, check }) => {
            await start(page, 1, [], true);
            await twice(page);
            check(await page.$('.viewer__burst') !== null, 'nėra širdelės po pirštu');
            await expect(page, check, { marked: 'true' }, 'pažymėta');
            await new Promise((r) => setTimeout(r, 700));
            check(await page.$('.viewer__burst') === null, 'širdelė liko');
            check(await panels(page) === 'visible', 'valdikliai pasislėpė');
            await twice(page);
            await new Promise((r) => setTimeout(r, 300));
            await expect(page, check, { marked: 'true' }, 'nenuimta');
            check(marking().length === 1, `užklausos: ${marking()}`);
        });

        await run('dvigubas bakstelėjimas uždarytame sąraše nieko nedaro', async ({ page, check }) => {
            await start(page, 1, [], true);
            mock.list = list(true);
            await page.reload({ waitUntil: 'networkidle0' });
            await twice(page);
            check(await page.$('.viewer__burst') === null && marking().length === 0, `${marking()}`);
        });

        await run('žymėjimo klaida parodo paslėptus valdiklius', async ({ page, check }) => {
            await start(page, 1, [], true);
            await touch(page);
            await new Promise((r) => setTimeout(r, 700));
            mock.failMark = true;
            await twice(page);
            await page.waitForSelector('#favorites-status:not([hidden])', { timeout: 3000 });
            await new Promise((r) => setTimeout(r, 300));
            check(await panels(page) === 'visible', 'klaidos nematyti');
            await expect(page, check, { marked: 'false' }, 'atsukta');
        });

        await run('du pirštai priartina iki 4×, vienas tempia ir neverčia, naujas kadras – be priartinimo', async ({ page, check }) => {
            await start(page, 1, [], true);
            await pinch(page, 100, 200);
            check((await moved(page)).endsWith('scale(2)'), `2×: ${await moved(page)}`);
            await swipe(page, [300, 400], [-200, 0]);
            const panned = await moved(page);
            check(panned.startsWith('translate(-') && panned.endsWith('scale(2)'), `tempimas: ${panned}`);
            await expect(page, check, { path: '/p/1' }, 'priartintas neverčia');
            await swipe(page, [300, 400], [-250, 0]);
            const edge = await page.evaluate(() => [document.querySelector('.viewer__image').getBoundingClientRect().right, innerWidth]);
            check(Math.abs(edge[0] - edge[1]) < 1.5, `už krašto: ${edge}`);
            await pinch(page, 60, 340);
            check((await moved(page)).endsWith('scale(4)'), `riba: ${await moved(page)}`);
            await pinch(page, 340, 40);
            check(await moved(page) === '', `atitraukus: ${await moved(page)}`);
            await pinch(page, 100, 200);
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { path: '/p/2' }, 'klavišu');
            await wait();
            check(await moved(page) === '', `naujas kadras priartintas: ${await moved(page)}`);
        });

        await run('braukimas žemyn: trumpas grįžta, ilgesnis – į tinklelį', async ({ page, check }) => {
            await start(page, 2, [], true);
            await swipe(page, [200, 300], [0, 80]);
            await wait();
            check(await moved(page) === '', `negrįžo: ${await moved(page)}`);
            await expect(page, check, { same: true, path: '/p/2' }, 'trumpas');
            await Promise.all([page.waitForNavigation(), swipe(page, [200, 300], [0, 180])]);
            const url = new URL(page.url());
            check(url.pathname + url.hash === '/g#p2', `${page.url()}`);
        });

        const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
        const center = (page, selector) => page.$eval(selector, (e) => { const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; });

        await run('bakstelėjimas ir tuoj pat „Atsisiųsti“: valdikliai nepasislepia', async ({ page, check }) => {
            await start(page, 1, [], true);
            await touch(page);
            await touch(page, ...await center(page, '#viewer-get'));
            await sleep(700);
            check(await panels(page) === 'visible', 'lapas dingo');
        });

        await run('bakstelėjimas, braukimas, bakstelėjimas širdelės nededa', async ({ page, check }) => {
            await start(page, 1, [], true);
            await touch(page);
            await swipe(page, [300, 400], [-200, 0]);
            await touch(page);
            await sleep(500);
            check(marking().length === 0, `${marking()}`);
        });

        await run('su matoma klaida bakstelėjimas valdiklių neslepia ir vėliau jie nedingsta', async ({ page, check }) => {
            await start(page, 1, [], true);
            mock.failMark = true;
            await twice(page);
            await page.waitForSelector('#favorites-status:not([hidden])', { timeout: 3000 });
            await sleep(400);
            await touch(page);
            await sleep(600);
            await page.keyboard.press('ArrowRight');
            await expect(page, check, { path: '/p/2' }, 'kitas kadras');
            await sleep(300);
            check(await panels(page) === 'visible', 'dingo patys');
        });

        await run('prie kairio krašto bakstelėjimas veikia; naršyklei priartinus puslapį pirštai lieka jai', async ({ page, check }) => {
            await start(page, 1, [], true);
            await touch(page, 10, 400);
            await sleep(700);
            check(await panels(page) === 'hidden', 'kraštas nebakstelėjamas');
            const action = () => page.$eval('.viewer__frame', (e) => getComputedStyle(e).touchAction);
            check(await action() === 'none', await action());
            const cdp = await page.createCDPSession();
            await cdp.send('Emulation.setPageScaleFactor', { pageScaleFactor: 1.5 });
            await sleep(300);
            check(await action() === 'auto', `priartinus: ${await action()}`);
            await cdp.detach();
        });

        await run('dvigubas bakstelėjimas be el. pašto atidaro langą, ir jis lieka atidarytas', async ({ page, check }) => {
            await start(page, 1, [], true);
            mock.askEmail = true;
            await twice(page);
            await page.waitForSelector('#favorites-dialog[open]', { timeout: 3000 });
            await sleep(400);
            check(await page.$('#favorites-dialog[open]') !== null, 'langas užsidarė');
        });

        if (process.env.SHOTS) {
            for (const view of Object.keys(VIEWS)) {
                for (const ratio of [0.6667, 1.5]) {
                    await run(`ekrano nuotrauka ${view} ${ratio}`, async ({ page, open }) => {
                        await open(view, `ratio=${ratio}`, list(false), ['p1']);
                        await page.screenshot({ path: path.join(process.env.SHOTS, `${view}-${ratio < 1 ? 'v' : 'h'}.png`) });
                    });
                }
            }
        }
    } finally {
        server.close();
    }

    return failed;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await photoChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
