/*
 * ZIP puslapio (public/js/zip.js) patikra tikroje naršyklėje. Žymėjimas atkartoja resources/views/gallery/zip.blade.php,
 * pats šablonas tikrinamas PHP testuose (ZipPageTest).
 *
 *   CHROME=/kelias/iki/chrome node zip-page.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const ZIP_JS = fs.readFileSync(path.join(ROOT, 'public/js/zip.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');

const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

function row(number, id) {
    const action = id === null
        ? '<span class="muted">Ruošiama…</span>'
        : `<a class="${number === 1 ? 'button' : 'link'}" href="/part/${id}" rel="nofollow">Atsisiųsti</a>`;

    return `<li class="rows__item" ${id === null ? '' : `data-part="${id}"`}>
        <span class="rows__main">
            <strong>${number} dalis iš 3</strong>
            <span class="muted small">312 nuotraukų, 3,4 GB</span>
            ${id === null ? '' : '<span class="muted small" data-started hidden>Atsisiuntimas pradėtas</span>'}
        </span>
        ${action}
    </li>`;
}

function zipPage(origin, ids) {
    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/css/ftdsk.css"></head><body class="gallery">
    <main class="page page--narrow page--zip">
        <div class="zip__phone">
            <p class="muted">Archyvą patogiau atsisiųsti kompiuteryje.</p>
            <button class="link link--button" type="button" id="zip-copy" data-url="${origin}/zip" data-copied="Nuoroda nukopijuota" hidden>Kopijuoti nuorodą</button>
            <p class="zip__copied" id="zip-copied" role="status"></p>
        </div>
        <ul class="rows zip__parts" id="zip-parts" data-download="Atsisiųsti" data-again="Atsisiųsti dar kartą">
            ${ids.map((id, index) => row(index + 1, id)).join('')}
        </ul>
        <script src="/js/zip.js" defer></script>
    </main></body></html>`;
}

function startServer() {
    const server = http.createServer((req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const send = (type, body, headers = {}) => { res.writeHead(200, { 'Content-Type': type, ...headers }); res.end(body); };
        const origin = `http://127.0.0.1:${server.address().port}`;
        const html = (ids) => send('text/html; charset=utf-8', zipPage(origin, ids), { 'Content-Security-Policy': CSP });

        if (url.pathname === '/js/zip.js') return send('application/javascript; charset=utf-8', ZIP_JS);
        if (url.pathname === '/css/ftdsk.css') return send('text/css', FTD_CSS);
        // Kaip saugykla: priedas, todėl naršyklė lieka puslapyje.
        if (url.pathname.startsWith('/part/')) return send('application/zip', 'PK', { 'Content-Disposition': 'attachment; filename="a.zip"' });
        if (url.pathname === '/zip') return html(url.searchParams.get('size') === 'web' ? ['web1'] : ['one', 'two', null]);
        if (url.pathname === '/favicon.ico') { res.writeHead(204); return res.end(); }
        res.writeHead(404);
        res.end();
    });

    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

const results = [];
function check(name, ok, detail = '') {
    results.push(ok);
    console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok || detail === '' ? '' : ` – ${detail}`}`);
}

const rows = (page) => page.$$eval('#zip-parts li', (items) => items.map((item) => {
    const link = item.querySelector('a');
    const started = item.querySelector('[data-started]');

    return `${link ? `${link.className}:${link.textContent}` : '-'}${started && started.offsetParent ? ' +' : ''}`;
}));

const visible = (page, selector) => page.$eval(selector, (el) => getComputedStyle(el).display !== 'none' && el.offsetParent !== null);

const FRESH = ['button:Atsisiųsti', 'link:Atsisiųsti', '-'];
const AFTER_ONE = ['link:Atsisiųsti dar kartą +', 'button:Atsisiųsti', '-'];
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

const server = await startServer();
const origin = `http://127.0.0.1:${server.address().port}`;
const browser = await puppeteer.launch({
    executablePath: process.env.CHROME || '/usr/bin/google-chrome',
    headless: true,
    args: ['--no-sandbox'],
});

async function open(context, url, prepare = null, viewport = { width: 1440, height: 900 }) {
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
    await page.setViewport(viewport);
    if (prepare) await prepare(page);
    await page.goto(url, { waitUntil: 'load' });

    return { page, errors };
}

try {
    const context = await browser.createBrowserContext();
    await context.overridePermissions(origin, ['clipboard-read', 'clipboard-write', 'clipboard-sanitized-write']);
    const { page, errors } = await open(context, `${origin}/zip`);

    check('pradžioje juodas mygtukas – pirmoje dalyje', same(await rows(page), FRESH), JSON.stringify(await rows(page)));
    check('kompiuteryje patarimo ir kopijavimo nėra', !(await visible(page, '.zip__phone')));

    const request = page.waitForRequest((r) => r.url() === `${origin}/part/one`);
    await page.click('[data-part="one"] a');
    await request;
    check('paspaudimas perkelia mygtuką', same(await rows(page), AFTER_ONE), JSON.stringify(await rows(page)));
    check('naršyklė lieka puslapyje', page.url() === `${origin}/zip`, page.url());

    await page.reload({ waitUntil: 'load' });
    check('žymė išlieka po perkrovimo', same(await rows(page), AFTER_ONE), JSON.stringify(await rows(page)));

    await page.goto(`${origin}/zip?size=web`, { waitUntil: 'load' });
    check('web dydis žymimas atskirai', same(await rows(page), ['button:Atsisiųsti']), JSON.stringify(await rows(page)));
    await page.click('[data-part="web1"] a');
    check('visos pradėtos – juodo mygtuko nėra', (await page.$$('.zip__parts .button')).length === 0);
    check('klaidų konsolėje nėra', errors.length === 0, errors.join(' | '));

    // Siauriausias telefonas: perėjęs mygtukas ir trečia eilutė sąrašo nestumia.
    for (const width of [320, 390]) {
        const narrow = await open(await browser.createBrowserContext(), `${origin}/zip`, null, { width, height: 700, hasTouch: true, isMobile: true });
        const heights = () => narrow.page.$$eval('#zip-parts li', (items) => items.map((item) => item.getBoundingClientRect().height));
        const before = await heights();
        await narrow.page.click('[data-part="one"] a');
        const after = await heights();
        const scroll = await narrow.page.evaluate(() => document.documentElement.scrollWidth);
        check(`${width} px: eilutės aukštis nesikeičia`, same(before, after), `${before} -> ${after}`);
        check(`${width} px: nėra šoninio slinkimo`, scroll === width, String(scroll));
        const outside = await narrow.page.$$eval('#zip-parts li', (items) => items.filter((item) => {
            const action = item.lastElementChild.getBoundingClientRect();

            return action.right > item.getBoundingClientRect().right + 0.5;
        }).length);
        check(`${width} px: veiksmas neišlenda už kolonos`, outside === 0, String(outside));
    }

    const phone = { width: 390, height: 844, hasTouch: true, isMobile: true };
    const touch = await open(context, `${origin}/zip?size=web`, null, phone);
    check('telefone patarimas matomas', await visible(touch.page, '.zip__phone'));
    await touch.page.bringToFront();
    await touch.page.click('#zip-copy');
    await touch.page.waitForFunction(() => document.getElementById('zip-copied').textContent !== '');
    const copied = await touch.page.evaluate(() => navigator.clipboard.readText());
    check('nukopijuotas adresas be ?size', copied === `${origin}/zip`, copied);
    check('mygtuko vietoje – patvirtinimas', !(await visible(touch.page, '#zip-copy'))
        && await touch.page.$eval('#zip-copied', (el) => el.textContent === 'Nuoroda nukopijuota'));

    const refused = await open(context, `${origin}/zip`, (p) => p.evaluateOnNewDocument(() => {
        navigator.clipboard.writeText = () => Promise.reject(new Error('denied'));
    }), phone);
    await refused.page.click('#zip-copy');
    await refused.page.waitForFunction(() => document.getElementById('zip-copied').textContent !== '');
    check('nepavykus kopijuoti rodomas adresas',
        await refused.page.$eval('#zip-copied', (el, url) => el.textContent === url, `${origin}/zip`));

    const blocked = await open(await browser.createBrowserContext(), `${origin}/zip`, (p) => p.evaluateOnNewDocument(() => {
        Storage.prototype.getItem = () => { throw new Error('denied'); };
        Storage.prototype.setItem = () => { throw new Error('denied'); };
    }));
    await blocked.page.click('[data-part="one"] a');
    check('be localStorage žymė veikia iki perkrovimo', same(await rows(blocked.page), AFTER_ONE), JSON.stringify(await rows(blocked.page)));
    check('be localStorage klaidų nėra', blocked.errors.length === 0, blocked.errors.join(' | '));

    const plain = await open(await browser.createBrowserContext(), `${origin}/zip`, (p) => p.setJavaScriptEnabled(false), phone);
    check('be JS mygtukas ir nuorodos – iš serverio', same(await rows(plain.page), FRESH), JSON.stringify(await rows(plain.page)));
    check('be JS kopijavimo mygtuko nėra', !(await visible(plain.page, '#zip-copy')));
} finally {
    await browser.close();
    server.close();
}

const failed = results.filter((ok) => !ok).length;
console.log(`${results.length - failed} PASS, ${failed} FAIL`);
process.exit(failed === 0 ? 0 : 1);
