/*
 * Galerijos antraštės (public/js/gallery-share.js, ftdsk.css) patikra tikroje naršyklėje su CSP: „Bendrinti“ per telefono
 * meniu, atšaukimas, kopijavimas, uždrausta iškarpinė, be JS; ir kaip mygtukai stovi telefone bei kompiuteryje.
 * Žymėjimas atkartoja resources/views/gallery/show.blade.php, pats šablonas tikrinamas PHP testuose (GalleryHeadTest).
 *
 *   CHROME=/kelias/iki/chrome node gallery-share.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const SHARE_JS = fs.readFileSync(path.join(ROOT, 'public/js/gallery-share.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

const URL_SHARED = 'https://jonas.example.test/rasa-ir-tomas';
const TITLE = 'Aleksandros ir Konstantino Vaičiulevičių-Žemgulių vestuvės';
const COPIED = 'Nuoroda nukopijuota';

// „Peržiūrėti“ čia jau parodytas: tai slideshow.js darbas (slideshow.mjs).
const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/css/ftdsk.css"></head><body class="gallery"><main class="gallery__main">
    <div class="gallery__head">
        <div class="gallery__name"><h1 class="gallery__title display-font">${TITLE}</h1><p class="gallery__facts muted">2026-12-12 · 742 nuotraukos</p></div>
        <div class="gallery__actions">
            <div class="gallery__buttons">
                <a class="button gallery__download" href="/zip">Atsisiųsti</a>
                <button class="button button--outline" type="button" data-slideshow-open>Peržiūrėti</button>
                <button class="button button--outline" type="button" id="gallery-share" data-url="${URL_SHARED}" data-title="${TITLE}" data-copied="${COPIED}" hidden>Bendrinti</button>
            </div>
            <p class="gallery__shared muted small" id="gallery-shared" role="status"></p>
        </div>
    </div></main><script src="/js/gallery-share.js" defer></script></body></html>`;

function startServer() {
    const server = http.createServer((req, res) => {
        const { pathname } = new URL(req.url, 'http://127.0.0.1');
        const send = (type, body, headers = {}) => { res.writeHead(200, { 'Content-Type': type, ...headers }); res.end(body); };

        if (pathname === '/js/gallery-share.js') return send('application/javascript; charset=utf-8', SHARE_JS);
        if (pathname === '/css/ftdsk.css') return send('text/css', FTD_CSS);
        if (pathname === '/g') return send('text/html; charset=utf-8', HTML, { 'Content-Security-Policy': CSP });
        res.writeHead(204);
        res.end();
    });

    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

/** Telefono meniu ir iškarpinės pakaitalai: share – klaidos vardas, „ok“ arba null (meniu nėra); clipboard – „ok“, „denied“ arba null. */
function stub({ share, clipboard }) {
    window.calls = { share: [], copied: [] };
    const define = (name, value) => Object.defineProperty(navigator, name, { configurable: true, value });

    define('share', share === null ? undefined : (data) => {
        window.calls.share.push(data);

        return share === 'ok' ? Promise.resolve() : Promise.reject(new DOMException('x', share));
    });
    define('clipboard', clipboard === null ? undefined : {
        writeText: (text) => {
            window.calls.copied.push(text);

            return clipboard === 'ok' ? Promise.resolve() : Promise.reject(new DOMException('x', 'NotAllowedError'));
        },
    });
}

export async function galleryShareChecks(browser) {
    const server = await startServer();
    const origin = `http://127.0.0.1:${server.address().port}`;
    let failed = 0;

    async function run(name, { env = null, js = true, width = 390 }, body) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(`klaida: ${error.message}`));
        page.on('console', (message) => { if (message.type() === 'error') problems.push(`konsolė: ${message.text()}`); });
        await page.setViewport({ width, height: 844 });
        if (!js) await page.setJavaScriptEnabled(false);
        if (env) await page.evaluateOnNewDocument(stub, env);
        try {
            await page.goto(`${origin}/g`, { waitUntil: 'load' });
            await body(page, problems);
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  bendrinti: ${name}${problems.map((p) => `\n      ${p}`).join('')}`);
    }

    const menu = [{ title: TITLE, url: URL_SHARED }];
    const outcomes = [
        ['meniu gauna pavadinimą ir adresą, puslapyje nieko nerodoma', { share: 'ok', clipboard: 'ok' }, { share: menu, copied: [], text: '' }],
        ['žmogus uždarė meniu – nieko nekopijuojama', { share: 'AbortError', clipboard: 'ok' }, { share: menu, copied: [], text: '' }],
        ['paspausta antrą kartą, kol meniu atidarytas – nieko nekopijuojama', { share: 'InvalidStateError', clipboard: 'ok' }, { share: menu, copied: [], text: '' }],
        ['meniu nepavyko – nuoroda nukopijuota', { share: 'NotAllowedError', clipboard: 'ok' }, { share: menu, copied: [URL_SHARED], text: COPIED }],
        ['be meniu nuoroda nukopijuojama iškart', { share: null, clipboard: 'ok' }, { share: [], copied: [URL_SHARED], text: COPIED }],
        ['iškarpinė uždrausta – rodomas pats adresas', { share: null, clipboard: 'denied' }, { share: [], copied: [URL_SHARED], text: URL_SHARED }],
        ['iškarpinės nėra (ne HTTPS) – rodomas pats adresas', { share: null, clipboard: null }, { share: [], copied: [], text: URL_SHARED }],
    ];

    try {
        for (const [name, env, wanted] of outcomes) {
            await run(name, { env }, async (page, problems) => {
                await page.click('#gallery-share');
                await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 30)));
                const now = await page.evaluate(() => ({ ...window.calls, text: document.getElementById('gallery-shared').textContent }));
                if (JSON.stringify(now) !== JSON.stringify(wanted)) problems.push(JSON.stringify(now));
            });
        }

        await run('be JS mygtuko nėra, „Atsisiųsti“ lieka', { js: false }, async (page, problems) => {
            const shown = await page.evaluate(() => [...document.querySelectorAll('.gallery__buttons > *')].filter((el) => el.offsetParent !== null).map((el) => el.textContent));
            if (shown.join() !== 'Atsisiųsti,Peržiūrėti') problems.push(shown.join());
        });

        const layout = () => {
            const box = (el) => { const r = el.getBoundingClientRect(); return { left: Math.round(r.left), top: Math.round(r.top), width: Math.round(r.width), height: Math.round(r.height), right: Math.round(r.right) }; };
            const [download, slideshow, share] = [...document.querySelectorAll('.gallery__buttons > *')].map(box);

            return { download, slideshow, share, title: box(document.querySelector('.gallery__title')), scroll: document.documentElement.scrollWidth > innerWidth, width: innerWidth };
        };

        for (const width of [320, 360, 390]) {
            await run(`${width} px: „Atsisiųsti“ per visą plotį, po juo du lygūs mygtukai`, { width }, async (page, problems) => {
                const { download, slideshow, share, scroll } = await page.evaluate(layout);
                if (scroll) problems.push('horizontali slinktis');
                if (download.left !== 16 || download.right !== width - 16) problems.push(`Atsisiųsti: ${JSON.stringify(download)}`);
                if (Math.abs(slideshow.width - share.width) > 1 || slideshow.top !== share.top || slideshow.top !== download.top + 56) problems.push(`${JSON.stringify(slideshow)} ${JSON.stringify(share)}`);
                if ([download, slideshow, share].some((box) => box.height !== 48)) problems.push('mygtuko aukštis ne 48 px');
            });
        }

        // Kur mygtukai pereina į šoną, priklauso nuo sistemos šrifto pločio (apie 1000 px), todėl tikrinama su atsarga.
        for (const width of [744, 844, 1100, 1440]) {
            const beside = width >= 1100;
            await run(`${width} px: mygtukai pavadinimo ${beside ? 'dešinėje' : 'apačioje'}, juodas – kraštinis dešinėje, pranešimas jų nepastumia`, { width, env: { share: null, clipboard: 'ok' } }, async (page, problems) => {
                const { download, slideshow, share, title, scroll } = await page.evaluate(layout);
                if (scroll) problems.push('horizontali slinktis');
                if (!(share.right < slideshow.left && slideshow.right < download.left && download.right === width - 24)) problems.push(JSON.stringify({ share, slideshow, download }));
                if (beside ? title.right > share.left : (title.width !== width - 48 || title.top + title.height > share.top)) problems.push(JSON.stringify({ title, share }));
                await page.click('#gallery-share');
                await page.waitForFunction((text) => document.getElementById('gallery-shared').textContent === text, {}, COPIED);
                const after = await page.evaluate(layout);
                if (after.download.top !== download.top) problems.push(`mygtukai pasislinko: ${download.top} → ${after.download.top}`);
            });
        }
        // Adresas rodomas tam, kad jį nusirašytų: skyrių eilutės jis neuždengia ir mygtukų neišplečia.
        for (const width of [744, 1440]) {
            await run(`${width} px: ilgas adresas be ZIP mygtuko neužlipa ant skyrių`, { width, env: { share: null, clipboard: null } }, async (page, problems) => {
                const now = await page.evaluate(async (url) => {
                    document.querySelector('.gallery__download').remove();
                    document.querySelector('.gallery__head').insertAdjacentHTML('afterend', '<nav class="gallery__sections"><a class="link" href="#a">Ceremonija</a></nav>');
                    const buttons = document.querySelector('.gallery__buttons').offsetWidth;
                    document.getElementById('gallery-share').dataset.url = url;
                    document.getElementById('gallery-share').click();
                    await new Promise((resolve) => setTimeout(resolve, 30));
                    const text = document.getElementById('gallery-shared');

                    return { shown: text.textContent === url, clear: text.getBoundingClientRect().bottom <= document.querySelector('.gallery__sections').getBoundingClientRect().top, same: document.querySelector('.gallery__buttons').offsetWidth === buttons };
                }, 'https://ftd.sk/aleksandra-vaiciulevicute/aleksandros-ir-konstantino-vaiciuleviciu-zemguliu-vestuves-palangoje');
                if (JSON.stringify(now) !== JSON.stringify({ shown: true, clear: true, same: true })) problems.push(JSON.stringify(now));
            });
        }
    } finally {
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await galleryShareChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
