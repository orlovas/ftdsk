/*
 * Skaidrių peržiūros (public/js/slideshow.js) elgsenos patikra tikroje naršyklėje (D-078):
 * Wake Lock, Space ant mygtukų ir rodyklių modifikatoriai, inert + Tab ciklas ir fokusas po fullscreen,
 * istorijos žetonas (Atgal po perkrovimo / Pirmyn / greito uždarymo-atidarymo).
 *
 *   CHROME=/kelias/iki/chrome node slideshow.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const SLIDESHOW_JS = fs.readFileSync(path.join(ROOT, 'public/js/slideshow.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');

function galleryHtml(single) {
    const sections = single
        ? '<ul class="grid" data-section=""><li class="grid__item" id="p1"><a class="grid__link" href="/photo/p1"><img class="grid__image" src="/img/1.svg" alt="1"></a></li></ul>'
        : `<div class="gallery__section-head">
                <h2 class="gallery__section title">Ceremonija</h2>
                <button class="link link--button" type="button" data-slideshow-open data-slideshow-section="Ceremonija" hidden>Peržiūrėti</button>
           </div>
           <ul class="grid" data-section="Ceremonija">
                <li class="grid__item" id="p1"><a class="grid__link" href="/photo/p1"><img class="grid__image" src="/img/1.svg" alt="1"></a></li>
                <li class="grid__item" id="p2"><a class="grid__link" href="/photo/p2"><img class="grid__image" src="/img/2.svg" alt="2"></a></li>
           </ul>
           <div class="gallery__section-head">
                <h2 class="gallery__section title">Vakaras</h2>
                <button class="link link--button" type="button" data-slideshow-open data-slideshow-section="Vakaras" hidden>Peržiūrėti</button>
           </div>
           <ul class="grid" data-section="Vakaras">
                <li class="grid__item" id="p3"><a class="grid__link" href="/photo/p3"><img class="grid__image" src="/img/3.svg" alt="3"></a></li>
           </ul>`;
    const scopeToggle = single ? '' : `<div class="slideshow__choices" id="slideshow-scope" role="group">
                <button class="link link--button" type="button" data-slideshow-scope="all" aria-pressed="true">Visos</button>
                <button class="link link--button" type="button" data-slideshow-scope="section" aria-pressed="false">Skyrius</button>
           </div>`;

    return `<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
        <header class="cover" data-cover-id="p1"><img class="cover__image" src="/img/1.svg" alt=""></header>
        <main class="gallery__main">
            <button class="link link--button" type="button" data-slideshow-open hidden>Peržiūrėti</button>
            ${sections}
        </main>
        <footer class="gallery__footer"><a href="/prev">Atgal</a></footer>
        <div id="already-inert" inert></div>
        <div class="slideshow" id="slideshow" role="dialog" aria-modal="true" tabindex="-1" hidden>
            <header class="bar slideshow__bar">
                <span class="slideshow__status">
                    <span id="slideshow-position"></span>
                    <span class="slideshow__section" id="slideshow-section" hidden></span>
                </span>
                <button class="link link--button" type="button" id="slideshow-close">Uždaryti</button>
            </header>
            <div class="slideshow__stage" id="slideshow-stage">
                <img class="slideshow__image" id="slideshow-img-a" alt="">
                <img class="slideshow__image" id="slideshow-img-b" alt="">
                <p class="slideshow__error" id="slideshow-error" role="status" hidden></p>
            </div>
            <nav class="bar slideshow__bar slideshow__controls">
                <div class="slideshow__group">
                    <button class="link link--button" type="button" id="slideshow-prev">Ankstesnė</button>
                    <button class="link link--button" type="button" id="slideshow-toggle" aria-pressed="false">Pauzė</button>
                    <button class="link link--button" type="button" id="slideshow-next">Kita</button>
                </div>
                <div class="slideshow__group">
                    <div class="slideshow__choices" role="group">
                        <button class="link link--button" type="button" data-slideshow-interval="5" aria-pressed="true">5 s</button>
                        <button class="link link--button" type="button" data-slideshow-interval="8" aria-pressed="false">8 s</button>
                        <button class="link link--button" type="button" data-slideshow-interval="10" aria-pressed="false">10 s</button>
                    </div>
                    ${scopeToggle}
                </div>
            </nav>
        </div>
        <script type="application/json" id="slideshow-config">{"pause":"Pauzė","play":"Tęsti","position":":number iš :count","error":"Klaida"}</script>
        <script src="/js/slideshow.js" defer></script>
    </body></html>`;
}

function startServer() {
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="6"><rect width="8" height="6" fill="#333"/></svg>';
    const server = http.createServer((req, res) => {
        const pathname = new URL(req.url, 'http://127.0.0.1').pathname;
        if (pathname === '/js/slideshow.js') {
            res.writeHead(200, { 'Content-Type': 'application/javascript; charset=utf-8' });
            res.end(SLIDESHOW_JS);
        } else if (pathname === '/css/ftdsk.css') {
            res.writeHead(200, { 'Content-Type': 'text/css; charset=utf-8' });
            res.end(FTD_CSS);
        } else if (pathname === '/prev') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end('<!doctype html><html><body><a href="/gallery">Gallery</a></body></html>');
        } else if (pathname === '/gallery') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end(galleryHtml(false));
        } else if (pathname === '/gallery-single') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end(galleryHtml(true));
        } else if (/^\/photo\/p([123])$/.test(pathname)) {
            const num = pathname.at(-1);
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end(`<!doctype html><html><body><img class="viewer__image" src="/img/${num}.svg" alt=""></body></html>`);
        } else if (/^\/img\/[123]\.svg$/.test(pathname)) {
            res.writeHead(200, { 'Content-Type': 'image/svg+xml' });
            res.end(svg);
        } else {
            res.writeHead(404);
            res.end('Not found');
        }
    });

    return new Promise((resolve) => {
        server.listen(0, '127.0.0.1', () => {
            const { port } = server.address();
            resolve({ server, baseUrl: `http://127.0.0.1:${port}` });
        });
    });
}

async function waitForPosition(page, expected) {
    await page.waitForFunction(
        (text) => document.getElementById('slideshow-position')?.textContent === text,
        { timeout: 5000 },
        expected,
    );
}

async function waitPopstate(page, action) {
    await page.evaluate(() => {
        window.__popDone = false;
        window.addEventListener('popstate', () => { window.__popDone = true; }, { once: true });
    });
    await action();
    await page.waitForFunction(() => window.__popDone === true, { timeout: 5000 });
}

async function flush(page) {
    await page.evaluate(() => new Promise((r) => setTimeout(r, 40)));
}

function assert(cond, message, problems) {
    if (!cond) problems.push(message);
}

async function runGroup(browser, name, fn) {
    const page = await browser.newPage();
    const problems = [];
    page.on('pageerror', (err) => problems.push(`pageerror: ${err.message}`));
    try {
        await fn(page, problems);
    } catch (err) {
        problems.push(err.message);
    } finally {
        await page.close();
    }
    const ok = problems.length === 0;
    console.log(`${ok ? 'PASS' : 'FAIL'}  slideshow: ${name}${problems.slice(0, 4).map((p) => `\n      ${p}`).join('')}`);
    return ok ? 0 : 1;
}

export async function slideshowChecks(browser) {
    const { server, baseUrl } = await startServer();
    let failed = 0;

    try {
        failed += await runGroup(browser, 'Wake Lock (gyvavimo ciklas, lenktynės, 1 kadras)', async (page, problems) => {
            await page.evaluateOnNewDocument(() => {
                let hiddenValue = false;
                Object.defineProperty(document, 'hidden', { configurable: true, get: () => hiddenValue });
                window.__setHidden = (v) => { hiddenValue = v; document.dispatchEvent(new Event('visibilitychange')); };
                const state = { requests: 0, active: 0, deferred: false, pendingResolve: null };
                window.__wl = state;
                function makeSentinel() {
                    let released = false;
                    const target = new EventTarget();
                    state.active += 1;
                    return {
                        get released() { return released; },
                        addEventListener: target.addEventListener.bind(target),
                        release() {
                            if (!released) { released = true; state.active -= 1; target.dispatchEvent(new Event('release')); }
                            return Promise.resolve();
                        },
                    };
                }
                Object.defineProperty(navigator, 'wakeLock', {
                    configurable: true,
                    value: {
                        request() {
                            state.requests += 1;
                            if (!state.deferred) return Promise.resolve(makeSentinel());
                            return new Promise((resolve) => { state.pendingResolve = () => resolve(makeSentinel()); });
                        },
                    },
                });
            });

            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.click('main [data-slideshow-open]');
            await flush(page);
            let wl = await page.evaluate(() => ({ requests: window.__wl.requests, active: window.__wl.active }));
            assert(wl.requests === 1 && wl.active === 1, `atidarius 3 kadrus tikėtasi requests=1 active=1, gauta ${JSON.stringify(wl)}`, problems);

            await page.click('#slideshow-toggle');
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 0, `pauzėje Wake Lock turi būti atleistas, gauta active=${wl.active}`, problems);

            await page.click('#slideshow-toggle');
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 1, `tęsiant Wake Lock turi sugrįžti, gauta active=${wl.active}`, problems);

            await page.evaluate(() => window.__setHidden(true));
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 0, `paslėpus kortelę Wake Lock turi atsilaisvinti, gauta active=${wl.active}`, problems);

            await page.evaluate(() => window.__setHidden(false));
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 1, `grįžus į kortelę Wake Lock turi sugrįžti, gauta active=${wl.active}`, problems);

            // Uždarome ir atidarome 1 kadro skyrių „Vakaras“:
            await page.click('#slideshow-close');
            await flush(page);
            await page.click('[data-slideshow-section="Vakaras"]');
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 0, `1 kadro skyriuje Wake Lock neturi būti laikomas, gauta active=${wl.active}`, problems);

            await page.click('[data-slideshow-scope="all"]');
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 1, `perjungus į „Visos“ (3 kadrai) Wake Lock turi įsijungti, gauta active=${wl.active}`, problems);

            await page.click('[data-slideshow-scope="section"]');
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 0, `perjungus atgal į 1 kadro skyrių Wake Lock turi atsilaisvinti, gauta active=${wl.active}`, problems);

            await page.click('#slideshow-close');
            await flush(page);

            // Lenktynės: uždaroma kol request('screen') dar neatsakė.
            await page.evaluate(() => { window.__wl.deferred = true; });
            await page.click('main [data-slideshow-open]');
            await page.click('#slideshow-close');
            await page.evaluate(() => window.__wl.pendingResolve && window.__wl.pendingResolve());
            await flush(page);
            wl = await page.evaluate(() => ({ active: window.__wl.active }));
            assert(wl.active === 0, `uždarius prieš request() pažadą sentinelis turi būti iš karto atleistas, gauta active=${wl.active}`, problems);

            // 1 kadro galerija išvis neturi prašyti Wake Lock.
            await page.goto(`${baseUrl}/gallery-single`, { waitUntil: 'load' });
            await page.click('main [data-slideshow-open]');
            await flush(page);
            wl = await page.evaluate(() => ({ requests: window.__wl.requests, active: window.__wl.active }));
            assert(wl.requests === 0 && wl.active === 0, `1 kadro galerijoje Wake Lock neturi būti prašomas, gauta ${JSON.stringify(wl)}`, problems);
        });

        failed += await runGroup(browser, 'Tarpas ant mygtuko ir Alt/Meta+rodyklės', async (page, problems) => {
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.click('main [data-slideshow-open]');
            await waitForPosition(page, '1 iš 3');

            const initialFocusId = await page.evaluate(() => document.activeElement?.id);
            assert(initialFocusId === 'slideshow', `atidarius fokusas turi būti #slideshow, gauta ${initialFocusId}`, problems);

            await page.keyboard.press('Space');
            let paused = await page.evaluate(() => document.getElementById('slideshow-toggle').getAttribute('aria-pressed'));
            assert(paused === 'true', `pirmas Tarpas turi įjungti pauzę, gauta ${paused}`, problems);

            await page.keyboard.press('Space');
            paused = await page.evaluate(() => document.getElementById('slideshow-toggle').getAttribute('aria-pressed'));
            assert(paused === 'false', `antras Tarpas turi tęsti rodymą, gauta ${paused}`, problems);

            await page.focus('#slideshow-next');
            await page.keyboard.press('Space');
            await waitForPosition(page, '2 iš 3');
            paused = await page.evaluate(() => document.getElementById('slideshow-toggle').getAttribute('aria-pressed'));
            assert(paused === 'false', `Tarpas ant #slideshow-next neturi įjungti pauzės, gauta ${paused}`, problems);

            await page.focus('[data-slideshow-interval="10"]');
            await page.keyboard.press('Space');
            const intervalPressed = await page.evaluate(() => document.querySelector('[data-slideshow-interval="10"]').getAttribute('aria-pressed'));
            paused = await page.evaluate(() => document.getElementById('slideshow-toggle').getAttribute('aria-pressed'));
            assert(intervalPressed === 'true' && paused === 'false', `Tarpas ant intervalo turi spausti mygtuką, ne pauzę`, problems);

            const modChecks = await page.evaluate(() => {
                const cases = [
                    new KeyboardEvent('keydown', { key: 'ArrowLeft', altKey: true, cancelable: true, bubbles: true }),
                    new KeyboardEvent('keydown', { key: 'ArrowLeft', metaKey: true, cancelable: true, bubbles: true }),
                    new KeyboardEvent('keydown', { key: 'ArrowRight', altKey: true, cancelable: true, bubbles: true }),
                ];
                return cases.map((ev) => {
                    document.dispatchEvent(ev);
                    return ev.defaultPrevented;
                });
            });
            await flush(page);
            const posAfterMods = await page.evaluate(() => document.getElementById('slideshow-position').textContent);
            assert(modChecks.every((prevented) => prevented === false), `Alt/Meta+rodyklė neturi būti sulaikyta (defaultPrevented=${JSON.stringify(modChecks)})`, problems);
            assert(posAfterMods === '2 iš 3', `Alt/Meta+rodyklė neturi keisti kadro, gauta ${posAfterMods}`, problems);

            await page.keyboard.press('ArrowLeft');
            await waitForPosition(page, '1 iš 3');
        });

        failed += await runGroup(browser, 'inert + Tab ciklas ir fokusas po exitFullscreen', async (page, problems) => {
            await page.evaluateOnNewDocument(() => {
                let fsEl = null;
                let resolveExit = null;
                Object.defineProperty(document, 'fullscreenElement', { configurable: true, get: () => fsEl });
                window.__fs = {
                    exitCalls: 0,
                    resolveExit: () => {
                        if (resolveExit) {
                            const fn = resolveExit;
                            resolveExit = null;
                            fsEl = null;
                            document.dispatchEvent(new Event('fullscreenchange'));
                            fn();
                        }
                    },
                };
                document.exitFullscreen = () => {
                    window.__fs.exitCalls += 1;
                    return new Promise((resolve) => { resolveExit = resolve; });
                };
                document.addEventListener('DOMContentLoaded', () => {
                    const el = document.getElementById('slideshow');
                    if (el) {
                        el.requestFullscreen = () => {
                            fsEl = el;
                            document.dispatchEvent(new Event('fullscreenchange'));
                            return Promise.resolve();
                        };
                    }
                });
            });

            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.click('main [data-slideshow-open]');

            const inertStateOpen = await page.evaluate(() => ({
                header: document.querySelector('header.cover').inert,
                main: document.querySelector('main.gallery__main').inert,
                footer: document.querySelector('footer.gallery__footer').inert,
                already: document.getElementById('already-inert').inert,
                overlay: document.getElementById('slideshow').inert,
            }));
            assert(
                inertStateOpen.header && inertStateOpen.main && inertStateOpen.footer && inertStateOpen.already && !inertStateOpen.overlay,
                `atidarius fono inert neteisingas: ${JSON.stringify(inertStateOpen)}`,
                problems,
            );

            // Shift+Tab nuo #slideshow pereina į paskutinį matomą mygtuką.
            await page.keyboard.down('Shift');
            await page.keyboard.press('Tab');
            await page.keyboard.up('Shift');
            const lastBtnAttr = await page.evaluate(() => document.activeElement?.dataset?.slideshowScope);
            assert(lastBtnAttr === 'section', `Shift+Tab nuo #slideshow turi fokusuoti paskutinį mygtuką, gauta ${lastBtnAttr}`, problems);

            // Tab nuo paskutinio mygtuko grįžta į #slideshow-close.
            await page.keyboard.press('Tab');
            const wrappedFirst = await page.evaluate(() => document.activeElement?.id);
            assert(wrappedFirst === 'slideshow-close', `Tab nuo paskutinio turi grįžti į #slideshow-close, gauta ${wrappedFirst}`, problems);

            // Shift+Tab nuo #slideshow-close grįžta į paskutinį.
            await page.keyboard.down('Shift');
            await page.keyboard.press('Tab');
            await page.keyboard.up('Shift');
            const wrappedLast = await page.evaluate(() => document.activeElement?.dataset?.slideshowScope);
            assert(wrappedLast === 'section', `Shift+Tab nuo #slideshow-close turi grįžti į paskutinį mygtuką, gauta ${wrappedLast}`, problems);

            // Uždarius fullscreen, fokusas turi palaukti exitFullscreen() pažado.
            await page.click('#slideshow-close');
            const beforeExit = await page.evaluate(() => ({
                hidden: document.getElementById('slideshow').hidden,
                exitCalls: window.__fs.exitCalls,
                isOpener: document.activeElement === document.querySelector('main [data-slideshow-open]'),
                headerInert: document.querySelector('header.cover').inert,
                alreadyInert: document.getElementById('already-inert').inert,
            }));
            assert(beforeExit.hidden && beforeExit.exitCalls === 1, `uždarius turi iškviesti exitFullscreen, gauta ${JSON.stringify(beforeExit)}`, problems);
            assert(!beforeExit.headerInert && beforeExit.alreadyInert, `uždarius fono inert turi būti nuimtas, o buvęs inert likti`, problems);
            assert(!beforeExit.isOpener, `opener.focus() neturi suveikti prieš exitFullscreen() pažado įvykdymą`, problems);

            await page.evaluate(() => window.__fs.resolveExit());
            await flush(page);
            const afterExitIsOpener = await page.evaluate(() => document.activeElement === document.querySelector('main [data-slideshow-open]'));
            assert(afterExitIsOpener, `po exitFullscreen() fokusas turi grįžti ant atidarymo mygtuko`, problems);

            // Uždarius ir iškart vėl atidarius prieš exitFullscreen() užbaigimą, senas pažadas neturi pavogti fokuso.
            await page.click('main [data-slideshow-open]');
            await page.click('#slideshow-close');
            await page.click('main [data-slideshow-open]');
            await page.evaluate(() => window.__fs.resolveExit());
            await flush(page);
            const reopenedFocusInside = await page.evaluate(() => document.getElementById('slideshow').contains(document.activeElement));
            assert(reopenedFocusInside, `greitai atidarius iš naujo senas exitFullscreen() neturi atimti fokuso iš #slideshow`, problems);
        });

        failed += await runGroup(browser, 'Istorija ir Atgal (perkrovimas, pirmyn, greitas uždarymas-atidarymas)', async (page, problems) => {
            await page.goto(`${baseUrl}/prev`, { waitUntil: 'load' });
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('a[href="/gallery"]')]);

            // 1. Paprastas Atgal uždaro skaidrių peržiūrą ir palieka galerijoje.
            await page.click('main [data-slideshow-open]');
            const token1 = await page.evaluate(() => history.state && history.state.ftdskSlideshow);
            assert(typeof token1 === 'string' && token1.length > 0, `history.state.ftdskSlideshow turi būti unikalus string, gauta ${JSON.stringify(token1)}`, problems);

            await waitPopstate(page, () => page.evaluate(() => history.back()));
            const afterBasicBack = await page.evaluate(() => ({
                hidden: document.getElementById('slideshow').hidden,
                path: location.pathname,
            }));
            assert(afterBasicBack.hidden && afterBasicBack.path === '/gallery', `Atgal turi uždaryti peržiūrą galerijoje: ${JSON.stringify(afterBasicBack)}`, problems);

            // 2. Uždarius mygtuku, istorijos įrašas išvalomas ir Atgal grąžina į /prev.
            await page.click('main [data-slideshow-open]');
            await waitPopstate(page, () => page.click('#slideshow-close'));
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.evaluate(() => history.back())]);
            assert(new URL(page.url()).pathname === '/prev', `po uždarymo mygtuku Atgal turi grąžinti į /prev, gauta ${page.url()}`, problems);

            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('a[href="/gallery"]')]);

            // 3. Atidaryti -> perkrauti -> atidaryti -> Atgal (būtina uždaryti).
            await page.click('main [data-slideshow-open]');
            await page.reload({ waitUntil: 'load' });
            const stateAfterReload = await page.evaluate(() => history.state);
            assert(!(stateAfterReload && stateAfterReload.ftdskSlideshow), `po perkrovimo senas ftdskSlideshow turi būti išvalytas: ${JSON.stringify(stateAfterReload)}`, problems);

            await page.click('main [data-slideshow-open]');
            await waitPopstate(page, () => page.evaluate(() => history.back()));
            const closedAfterReload = await page.evaluate(() => document.getElementById('slideshow').hidden);
            assert(closedAfterReload === true, `atidarius po perkrovimo Atgal turi uždaryti skaidres`, problems);

            // 4. Paliktas senas { ftdskSlideshow: true } iš ankstesnės versijos -> perkrauti -> atidaryti -> Atgal.
            await page.evaluate(() => history.pushState({ ftdskSlideshow: true }, ''));
            await page.reload({ waitUntil: 'load' });
            await page.click('main [data-slideshow-open]');
            await waitPopstate(page, () => page.evaluate(() => history.back()));
            const closedAfterLegacy = await page.evaluate(() => document.getElementById('slideshow').hidden);
            assert(closedAfterLegacy === true, `su senu {ftdskSlideshow:true} po perkrovimo Atgal turi uždaryti skaidres`, problems);

            // 5. Atidaryti -> uždaryti -> Pirmyn -> atidaryti -> Atgal.
            await page.click('main [data-slideshow-open]');
            await waitPopstate(page, () => page.click('#slideshow-close'));
            await waitPopstate(page, () => page.evaluate(() => history.forward()));
            const stateAfterForward = await page.evaluate(() => history.state);
            assert(!(stateAfterForward && stateAfterForward.ftdskSlideshow), `po Pirmyn ftdskSlideshow neturi likti state: ${JSON.stringify(stateAfterForward)}`, problems);
            await page.click('main [data-slideshow-open]');
            await waitPopstate(page, () => page.evaluate(() => history.back()));
            const closedAfterForward = await page.evaluate(() => document.getElementById('slideshow').hidden);
            assert(closedAfterForward === true, `po Pirmyn ir atidarymo Atgal turi uždaryti skaidres`, problems);

            // 6. Greitas uždaryti -> atidaryti neturi užsidaryti nuo pavėlavusio popstate.
            await page.click('main [data-slideshow-open]');
            await page.evaluate(() => {
                document.getElementById('slideshow-close').click();
                document.querySelector('main [data-slideshow-open]').click();
            });
            await new Promise((r) => setTimeout(r, 200));
            const rapidState = await page.evaluate(() => ({
                hidden: document.getElementById('slideshow').hidden,
                token: history.state && history.state.ftdskSlideshow,
            }));
            assert(!rapidState.hidden && typeof rapidState.token === 'string', `greitai uždarius ir atidarius peržiūra turi likti atvira: ${JSON.stringify(rapidState)}`, problems);

            await waitPopstate(page, () => page.evaluate(() => history.back()));
            const closedAfterRapid = await page.evaluate(() => document.getElementById('slideshow').hidden);
            assert(closedAfterRapid === true, `po greito uždarymo-atidarymo Atgal turi uždaryti peržiūrą`, problems);
        });
    } finally {
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await slideshowChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
