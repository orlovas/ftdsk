/*
 * Vienos nuotraukos peržiūra (gallery/photo.blade.php) tikroje naršyklėje: tikri ftdsk.css ir favorites.js, tikras CSP,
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
const ASSETS = Object.fromEntries(['js/favorites.js', 'css/ftdsk.css'].map((file) => [`/${file}`, read(file)]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

const TEXTS = {
    mark: 'Pažymėti nuotrauką :number', email_title: 'Tavo el. paštas', email_lead: 'Įrašyk el. paštą.', change: ':email · Keisti', gone: 'Nebėra.',
    expired: 'Paseno.', reload: 'Atnaujinti', wait: 'Palauk :seconds s.', failed: 'Nepavyko išsaugoti. Bandyk dar kartą.', counter: ':count / :limit', submitted_short: 'Pateikta',
};
const VIEWS = { portrait: [390, 844], landscape: [844, 390], desktop: [1440, 900] };

function pageHtml({ marks = true, download = true, ratio = 0.6667, first = false, last = false }) {
    const [width, height] = ratio < 1 ? [4000, 6000] : [6000, 4000];
    const style = `--ratio: ${ratio}; background-color: #554433`;
    const heart = `<button class="heart" type="button" data-heart="p1" aria-pressed="false" aria-label="Pažymėti nuotrauką 128" hidden>
        <svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg></button>`;
    const config = { ask: 'action', csrf: 'x', page: 'photo', afterEmail: null, texts: TEXTS, urls: { state: '/g/favorites', guest: '/g/favorites/guest', submit: '/g/favorites/submit', mark: '/g/favorites/{photo}' } };

    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><link rel="stylesheet" href="/css/ftdsk.css"></head><body class="viewer">
    <main class="viewer__frame">
        <img class="viewer__thumb" src="/photo-${ratio}.svg" style="${style}" alt="">
        <img class="viewer__image" src="/photo-${ratio}.svg" width="${width}" height="${height}" style="${style}" alt="Nuotrauka 128">
    </main>
    <div class="viewer__chrome${marks ? '' : ' viewer__chrome--no-marks'}${download ? '' : ' viewer__chrome--no-download'}">
        <a class="link viewer__back" href="/g#p1">← Visos nuotraukos</a>
        <div class="viewer__info"><div class="viewer__report"><p class="muted small"><a class="link" href="/report">Pranešti</a></p></div><span class="viewer__position">128 / 742</span></div>
        <nav class="viewer__nav">${first ? '' : '<a class="link viewer__prev" href="/a" rel="prev">← Ankstesnė</a>'}${last ? '' : '<a class="link viewer__next" href="/b" rel="next">Kita →</a>'}</nav>
        ${marks ? `<div class="viewer__mark">${heart}<span class="viewer__tally"><span class="favorites__counter" id="favorites-counter" hidden></span><span class="favorites__submitted" id="favorites-submitted" role="status" hidden>Pateikta</span></span><button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button></div>
        <div class="favorites__bar" id="favorites-bar" hidden><p class="favorites__status" id="favorites-status" role="status" hidden></p><button class="link link--button" type="button" id="favorites-reload" hidden>Atnaujinti</button></div>` : ''}
        ${download ? '<span class="viewer__downloads"><a class="link viewer__save" id="photo-save" href="/d" rel="nofollow">Originalas</a><a class="link viewer__web" href="/w" rel="nofollow">Web size</a></span>' : ''}
    </div>
    ${marks ? `<dialog class="dialog" id="favorites-dialog"><form class="dialog__body" id="favorites-form"><h2 id="favorites-dialog-title">x</h2><p id="favorites-dialog-lead">x</p><input class="field" id="favorites-email-input" type="email" required><p id="favorites-dialog-error" role="alert" hidden></p><button class="button" type="submit">OK</button><button class="link" type="button" id="favorites-dialog-cancel">X</button></form></dialog>
    <script type="application/json" id="favorites-config">${JSON.stringify(config)}</script><script src="/js/favorites.js" defer></script>` : ''}
    </body></html>`;
}

function startServer() {
    const mock = { list: null, marks: [] };
    const server = http.createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const send = (type, content, headers = {}) => { res.writeHead(200, { 'Content-Type': type, ...headers }); res.end(content); };

        if (ASSETS[url.pathname]) return send(url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript; charset=utf-8', ASSETS[url.pathname]);
        if (url.pathname.startsWith('/photo-')) {
            const w = url.pathname.includes('0.6667') ? 600 : 900;
            const h = url.pathname.includes('0.6667') ? 900 : 600;

            return send('image/svg+xml', `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="#c98a5a"/><stop offset="1" stop-color="#3d5a6b"/></linearGradient></defs><rect width="100%" height="100%" fill="url(#g)"/></svg>`);
        }
        if (url.pathname === '/g/favorites') return send('application/json', JSON.stringify({ guest: { email: 'a@b.lt' }, ask: 'action', marks: mock.marks, list: mock.list }));
        if (url.pathname === '/photo') {
            const q = Object.fromEntries(url.searchParams);

            return send('text/html; charset=utf-8', pageHtml({ marks: q.marks !== '0', download: q.download !== '0', ratio: Number(q.ratio || 0.6667), first: q.first === '1', last: q.last === '1' }), { 'Content-Security-Policy': CSP });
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
            heart: '.viewer__mark .heart', counter: '#favorites-counter', submitted: '#favorites-submitted', save: '.viewer__save', web: '.viewer__web', email: '#favorites-email',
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
            if (!['position', 'counter', 'submitted'].includes(name)) check(b.height >= 44 && b.width >= 40, `${label}: ${name} mažas taikinys ${Math.round(b.width)}×${Math.round(b.height)}`);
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
                check(c.web.right > m.width - 24 && c.save.left > c.counter.right, 'atsisiuntimai ne dešinėje');
                check(Math.abs(middle(c.report) - m.width / 2) < 2 && c.report.top >= c.heart.bottom - 1, '„Pranešti“ ne per vidurį apačioje');
                check(c.back.top < 60 && c.position.right > m.width - 24, 'viršutinė eilutė ne viršuje');
            });

            await run(`telefonas gulsčiai (kadras ${ratio}): kadras per visą aukštį tarp kolonų`, async ({ open, check }) => {
                const m = await open('landscape', q, list(false), ['p1']);
                common(check, m, 'gulsčiai');
                const c = m.controls;
                check(Math.abs(m.image.height - Math.min(m.height, (m.width - 256) / ratio)) < 2, 'kadras neišnaudoja vietos');
                for (const name of ['back', 'prev', 'next', 'report']) check(c[name].right <= 128.5, `${name} ne kairėje kolonoje`);
                for (const name of ['position', 'heart', 'counter', 'save', 'web']) check(c[name].left >= m.width - 128.5, `${name} ne dešinėje kolonoje`);
                check(c.web.bottom > m.height - 24 && c.report.bottom > m.height - 24, 'apatiniai valdikliai ne apačioje');
            });

            await run(`kompiuteris (kadras ${ratio}): juostos 64 px, kadras tarp jų, „Originalas“ – širdelė – „Web size“`, async ({ open, check }) => {
                const m = await open('desktop', q, list(false), ['p1']);
                common(check, m, 'kompiuteris');
                const c = m.controls;
                check(Math.abs(m.image.top - 64) < 1 && Math.abs(m.image.bottom - (m.height - 64)) < 1, 'kadras ne tarp juostų');
                check(c.back.bottom <= 64.5 && c.report.bottom <= 64.5 && c.position.bottom <= 64.5, 'viršutinė juosta');
                for (const name of ['prev', 'save', 'heart', 'web', 'next']) check(c[name].top >= m.height - 64.5, `${name} ne apatinėje juostoje`);
                check(c.prev.right < c.save.left && c.save.right < c.heart.left && c.counter.right < c.web.left && c.web.right < c.next.left, 'apatinės juostos tvarka');
                check(Math.abs(middle({ left: c.save.left, right: c.web.right }) - m.width / 2) < 24, 'atsisiuntimai ne centre');
            });
        }

        await run('be atsisiuntimo (laikinas slaptažodis) – širdelė per vidurį; be širdelių – atsisiuntimai per vidurį', async ({ open, check }) => {
            let m = await open('portrait', 'download=0', list(false));
            common(check, m, 'be atsisiuntimo');
            check(Math.abs(middle({ left: m.controls.heart.left, right: m.controls.counter.right }) - m.width / 2) < 3, 'širdelė ne per vidurį');
            m = await open('portrait', 'marks=0');
            common(check, m, 'be širdelių');
            check(Math.abs(middle({ left: m.controls.save.left, right: m.controls.web.right }) - m.width / 2) < 3, 'atsisiuntimai ne per vidurį');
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
                    document.getElementById('photo-save').textContent = 'Paruošta. Bakstelėk dar kartą';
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
