/*
 * Svečio širdelių ir el. pašto lango (public/js/favorites.js) elgsenos patikra tikroje naršyklėje (docs/favorites.md).
 *
 *   CHROME=/kelias/iki/chrome node favorites.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FAVORITES_JS = fs.readFileSync(path.join(ROOT, 'public/js/favorites.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');

const TEXTS = {
    mark: 'Pažymėti nuotrauką :number',
    email_title: 'Tavo el. paštas',
    email_lead: 'Įrašyk el. paštą.',
    email_label: 'El. paštas',
    save: 'Išsaugoti',
    cancel: 'Atšaukti',
    change: ':email · Keisti',
    gone: 'Nuotraukos nebėra.',
    expired: 'Puslapis paseno.',
    reload: 'Atnaujinti puslapį',
    wait: 'Palauk :seconds s.',
    failed: 'Nepavyko išsaugoti.',
    hint: 'Patikusias nuotraukas pažymėk širdele.',
    marked: 'Pažymėta: :count',
    show_marked: 'Rodyti pažymėtas',
    limit_full: 'Jau pažymėta :limit iš :limit. Nuimk vieną širdelę, kad pažymėtum kitą.',
    filter_empty: 'Pažymėtų nuotraukų nėra.',
    filter_show_all: 'Rodyti visas',
    counter: ':count / :limit',
    submit: 'Pateikti',
    submitted: 'Atranka pateikta.',
    submitted_short: 'Pateikta',
    submit_title: 'Pateikti atranką?',
    submit_lead: 'Pažymėta :count iš :limit.',
    submit_confirm: 'Taip, pateikti',
};

const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

function pageHtml({ ask = 'action', page = 'grid', demo = false } = {}) {
    const config = {
        ask,
        csrf: 'test-csrf',
        urls: {
            state: '/g/favorites',
            guest: '/g/favorites/guest',
            submit: '/g/favorites/submit',
            mark: '/g/favorites/{photo}',
        },
        texts: TEXTS,
        page,
        ...(demo ? { demo: true } : {}),
    };

    const head = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head>`;
    const submitDialog = page === 'grid' ? `
        <dialog class="dialog" id="favorites-submit-dialog" aria-labelledby="favorites-submit-title" aria-describedby="favorites-submit-lead">
            <form class="dialog__body" id="favorites-submit-form" method="post" action="/g/favorites/submit">
                <input type="hidden" name="_token" value="test-csrf">
                <h2 class="dialog__title display-font" id="favorites-submit-title">${TEXTS.submit_title}</h2>
                <p class="muted" id="favorites-submit-lead"></p>
                <div class="actions">
                    <button class="button" type="submit" id="favorites-submit-confirm">${TEXTS.submit_confirm}</button>
                    <button class="link link--button" type="button" id="favorites-submit-cancel" value="cancel">${TEXTS.cancel}</button>
                </div>
            </form>
        </dialog>` : '';
    const dialog = `
        <dialog class="dialog" id="favorites-dialog" aria-labelledby="favorites-dialog-title">
            <form class="dialog__body" id="favorites-form" method="post" action="/g/favorites/guest">
                <input type="hidden" name="_token" value="test-csrf">
                <h2 class="dialog__title display-font" id="favorites-dialog-title">${TEXTS.email_title}</h2>
                <p class="muted" id="favorites-dialog-lead">${TEXTS.email_lead}</p>
                <div class="stack stack--tight favorites-dialog__field">
                    <label class="label" for="favorites-email-input">${TEXTS.email_label}</label>
                    <input class="field stack__field" id="favorites-email-input" type="email" name="email" required maxlength="254" autocomplete="email" inputmode="email">
                </div>
                <p class="error" id="favorites-dialog-error" role="alert" hidden></p>
                <div class="actions">
                    <button class="button" type="submit">${TEXTS.save}</button>
                    <button class="link link--button" type="button" id="favorites-dialog-cancel" value="cancel">${TEXTS.cancel}</button>
                </div>
            </form>
        </dialog>${submitDialog}
        <script type="application/json" id="favorites-config">${JSON.stringify(config)}</script>
        <script src="/js/favorites.js" defer></script>`;

    if (page === 'photo') {
        return `${head}<body class="viewer">
            <header class="bar">
                <a class="link" href="/g">Atgal</a>
                <span class="viewer__meta">
                    <span>1 / 2</span>
                    <span class="favorites__counter" id="favorites-counter" hidden></span>
                    <span class="favorites__submitted" id="favorites-submitted" role="status" hidden>${TEXTS.submitted_short}</span>
                    <button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button>
                    <button class="heart" type="button" data-heart="p1" aria-pressed="false" aria-label="Pažymėti 1" hidden><svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32z"/></svg></button>
                </span>
            </header>
            <div class="favorites__bar" id="favorites-bar" hidden>
                <p class="favorites__status" id="favorites-status" role="status" hidden></p>
                <button class="link link--button" type="button" id="favorites-reload" hidden>${TEXTS.reload}</button>
            </div>
            <main class="viewer__frame"><img class="viewer__image" src="/img/1.svg" width="800" height="600" style="--ratio: 1.3333" alt="1"></main>
            ${dialog}</body></html>`;
    }

    return `${head}<body class="gallery"><main class="gallery__main">
        <div class="gallery__head">
            <div class="gallery__name">
                <h1 class="gallery__title display-font">Galerija</h1>
                <div class="gallery__guest">
                    <button class="link link--button favorites__email" type="button" id="favorites-email" hidden></button>
                </div>
            </div>
            <div class="gallery__actions"><div class="gallery__buttons"><a class="button gallery__download" href="/g/zip">Atsisiųsti</a></div></div>
        </div>
        <nav class="gallery__sections" aria-label="Skyriai">
            <a class="link" href="#sec-a">Skyrius A</a>
            <a class="link" href="#sec-b">Skyrius B</a>
        </nav>
        <div class="picks" id="favorites-panel">
            <div class="favorites__bar" id="favorites-bar" hidden>
                <p class="favorites__status" id="favorites-status" role="status" hidden></p>
                <button class="link link--button" type="button" id="favorites-reload" hidden>${TEXTS.reload}</button>
            </div>
            <div class="picks__row" id="favorites-row" hidden>
                <span class="picks__progress" id="favorites-progress" hidden></span>
                <span class="favorites__counter" id="favorites-counter"></span>
                <button class="link link--button" type="button" id="favorites-filter" hidden></button>
                <button class="button button--outline picks__submit" type="button" id="favorites-submit" hidden>${TEXTS.submit}</button>
            </div>
            <div class="picks__row picks__row--done" id="favorites-done" hidden>
                <svg class="picks__check" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12.5l5.5 5.5L20 7"/></svg>
                <p class="favorites__submitted" tabindex="-1" id="favorites-submitted" role="status" hidden>${TEXTS.submitted}</p>
            </div>
        </div>
        <div class="favorites__list" id="favorites-list" hidden>
            <p class="favorites__instruction prewrap" id="favorites-instruction" hidden></p>
        </div>
        <p class="favorites__hint muted" id="favorites-hint" hidden>${TEXTS.hint}</p>
        <div class="favorites__empty" id="favorites-filter-empty" hidden>
            <p class="muted" role="status">${TEXTS.filter_empty}</p>
            <button class="link link--button" type="button" id="favorites-filter-reset">${TEXTS.filter_show_all}</button>
        </div>
        <div class="gallery__section-head"><h2 class="gallery__section display-font" id="sec-a">Skyrius A</h2></div>
        <ul class="grid" data-section="Skyrius A">
            <li class="grid__item" id="p1" style="--ratio: 1.5">
                <a class="grid__link" href="/g/p1"><i class="grid__ratio"></i><img class="grid__image" src="/img/1.svg" width="600" height="400" alt="1"></a>
                <button class="heart" type="button" data-heart="p1" aria-pressed="false" aria-label="Pažymėti 1" hidden><svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32z"/></svg></button>
            </li>
        </ul>
        <div class="gallery__section-head"><h2 class="gallery__section display-font" id="sec-b">Skyrius B</h2></div>
        <ul class="grid" data-section="Skyrius B">
            <li class="grid__item" id="p2" style="--ratio: 0.6667">
                <a class="grid__link" href="/g/p2"><i class="grid__ratio"></i><img class="grid__image" src="/img/1.svg" width="400" height="600" alt="2"></a>
                <button class="heart" type="button" data-heart="p2" aria-pressed="false" aria-label="Pažymėti 2" hidden><svg class="heart__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.35l-1.45-1.32z"/></svg></button>
            </li>
        </ul>
    </main>${dialog}</body></html>`;
}

function startServer() {
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="6"><rect width="8" height="6" fill="#333"/></svg>';
    const mock = {
        ask: 'action',
        guest: null,
        list: null,
        marksByEmail: { 'ona@example.test': [], 'petras@example.test': ['p2'] },
        stateRequests: 0,
        markRequests: 0,
        markDelay: 0,
        answerDelay: {},
        log: [],
        nextMarkError: null,
        nextGuestError: null,
        nextStateError: null,
        nextSubmitError: null,
        reset(opts = {}) {
            this.ask = opts.ask || 'action';
            this.guest = opts.guest || null;
            this.list = opts.list || null;
            this.marksByEmail = { 'ona@example.test': [], 'petras@example.test': ['p2'] };
            this.stateRequests = 0;
            this.markRequests = 0;
            this.markDelay = opts.markDelay || 0;
            this.answerDelay = {};
            this.log = [];
            this.nextMarkError = null;
            this.nextGuestError = null;
            this.nextStateError = null;
            this.nextSubmitError = null;
        },
        statePayload() {
            const marks = this.guest ? [...(this.marksByEmail[this.guest] || [])] : [];
            return {
                guest: this.guest ? { email: this.guest } : null,
                ask: this.ask,
                marks,
                list: this.list ? { ...this.list, count: marks.length } : null,
            };
        },
    };

    const readJson = (req) => new Promise((resolve) => {
        let raw = '';
        req.on('data', (chunk) => { raw += chunk; });
        req.on('end', () => {
            try { resolve(raw ? JSON.parse(raw) : {}); } catch { resolve({}); }
        });
    });

    const sendJson = (res, status, body, headers = {}) => {
        res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', ...headers });
        res.end(body === null ? '' : JSON.stringify(body));
    };

    const server = http.createServer(async (req, res) => {
        const url = new URL(req.url, 'http://127.0.0.1');
        const pathname = url.pathname;

        if (pathname === '/js/favorites.js') {
            res.writeHead(200, { 'Content-Type': 'application/javascript; charset=utf-8' });
            return res.end(FAVORITES_JS);
        }
        if (pathname === '/css/ftdsk.css') {
            res.writeHead(200, { 'Content-Type': 'text/css; charset=utf-8' });
            return res.end(FTD_CSS);
        }
        if (pathname === '/img/1.svg') {
            res.writeHead(200, { 'Content-Type': 'image/svg+xml' });
            return res.end(svg);
        }
        if (pathname === '/demo') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': CSP });
            return res.end(pageHtml({ ask: 'entry', demo: true }));
        }
        if (pathname === '/gallery' || pathname === '/gallery-entry' || pathname === '/photo') {
            const html = pageHtml({
                ask: pathname === '/gallery-entry' ? 'entry' : 'action',
                page: pathname === '/photo' ? 'photo' : 'grid',
            });
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Content-Security-Policy': CSP });
            return res.end(html);
        }
        if (pathname === '/g/favorites' && req.method === 'GET') {
            mock.stateRequests += 1;
            if (mock.nextStateError) {
                const err = mock.nextStateError;
                mock.nextStateError = null;
                return sendJson(res, err.status, err.body, err.headers);
            }
            return sendJson(res, 200, mock.statePayload());
        }
        if (pathname === '/g/favorites/guest' && req.method === 'POST') {
            const body = await readJson(req);
            if (mock.nextGuestError) {
                const err = mock.nextGuestError;
                mock.nextGuestError = null;
                return sendJson(res, err.status, err.body, err.headers);
            }
            const email = String(body.email || '').trim().toLowerCase();
            if (!email.includes('@')) {
                return sendJson(res, 422, { error: 'invalid_email', message: 'Patikrink el. pašto adresą.' });
            }
            mock.guest = email;
            mock.marksByEmail[email] = mock.marksByEmail[email] || [];
            return sendJson(res, 200, mock.statePayload());
        }
        if (pathname === '/g/favorites/submit' && req.method === 'POST') {
            mock.log.push(`SUBMIT ${(mock.marksByEmail[mock.guest] || []).join()}`);
            if (mock.nextSubmitError) {
                const err = mock.nextSubmitError;
                mock.nextSubmitError = null;
                return sendJson(res, err.status, err.body, err.headers);
            }
            if (!mock.guest) return sendJson(res, 403, { error: 'email_required', message: 'Įrašyk el. paštą.' });
            if (!mock.list) return sendJson(res, 409, { error: 'no_list', message: 'Atrankos nėra.' });
            if (mock.list.submitted) return sendJson(res, 409, { error: 'list_submitted', message: 'Atranka pateikta.' });
            const marks = mock.marksByEmail[mock.guest] || [];
            if (marks.length === 0) return sendJson(res, 422, { error: 'nothing_marked', message: 'Nieko nepažymėta.' });
            if (marks.length > mock.list.limit) return sendJson(res, 409, { error: 'limit_reached', message: 'Per daug nuotraukų.' });
            mock.list.submitted = true;
            return sendJson(res, 200, mock.statePayload());
        }
        const markMatch = pathname.match(/^\/g\/favorites\/([^/]+)$/);
        if (markMatch && (req.method === 'PUT' || req.method === 'DELETE')) {
            mock.markRequests += 1;
            mock.log.push(`${req.method} ${decodeURIComponent(markMatch[1])}`);
            await new Promise((resolve) => setTimeout(resolve, mock.markDelay));
            // Atsakymas vėluoja, nors serveris žymą jau įrašė: mock.answerDelay[id].
            const send = res.end.bind(res);
            res.end = (...args) => setTimeout(() => send(...args), mock.answerDelay[decodeURIComponent(markMatch[1])] || 0);
            if (mock.nextMarkError) {
                const err = mock.nextMarkError;
                mock.nextMarkError = null;
                return sendJson(res, err.status, err.body, err.headers);
            }
            if (!mock.guest) {
                return sendJson(res, 403, { error: 'email_required', message: 'Įrašyk el. paštą.' });
            }
            const id = decodeURIComponent(markMatch[1]);
            const marks = mock.marksByEmail[mock.guest] || [];
            if (req.method === 'PUT' && !marks.includes(id)) marks.push(id);
            if (req.method === 'DELETE') {
                const idx = marks.indexOf(id);
                if (idx !== -1) marks.splice(idx, 1);
            }
            mock.marksByEmail[mock.guest] = marks;
            return sendJson(res, 200, { marked: req.method === 'PUT', count: marks.length, limit: mock.list ? mock.list.limit : null });
        }

        res.writeHead(404);
        res.end('Not found');
    });

    return new Promise((resolve) => {
        server.listen(0, '127.0.0.1', () => {
            const { port } = server.address();
            resolve({ server, mock, baseUrl: `http://127.0.0.1:${port}` });
        });
    });
}

async function flush(page) {
    await page.evaluate(() => new Promise((r) => setTimeout(r, 60)));
}

function assert(cond, message, problems) {
    if (!cond) problems.push(message);
}

async function runGroup(browser, name, fn) {
    const page = await browser.newPage();
    const problems = [];
    const cspViolations = [];
    await page.exposeFunction('__recordCsp', (v) => cspViolations.push(v));
    await page.evaluateOnNewDocument(() => {
        document.addEventListener('securitypolicyviolation', (e) => {
            window.__recordCsp(`${e.effectiveDirective}: ${e.blockedURI || e.sample || '(inline)'}`);
        });
    });
    page.on('pageerror', (err) => problems.push(`pageerror: ${err.message}`));
    try {
        await fn(page, problems);
    } catch (err) {
        problems.push(err.message);
    } finally {
        await page.close();
    }
    for (const v of cspViolations) problems.push(`CSP pažeidimas: ${v}`);
    const ok = problems.length === 0;
    console.log(`${ok ? 'PASS' : 'FAIL'}  favorites: ${name}${problems.slice(0, 4).map((p) => `\n      ${p}`).join('')}`);
    return ok ? 0 : 1;
}

export async function favoritesChecks(browser) {
    const { server, mock, baseUrl } = await startServer();
    let failed = 0;

    try {
        failed += await runGroup(browser, 'juosta su pranešimu be žymų neuždengia viršelio', async (page, problems) => {
            mock.reset({ ask: 'action' });
            mock.nextStateError = { status: 500, body: {} };
            await page.setViewport({ width: 390, height: 700 });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForFunction(() => !document.getElementById('favorites-status').hidden);
            await new Promise((r) => setTimeout(r, 200));
            const got = await page.evaluate(() => {
                const cover = document.createElement('div');
                cover.className = 'cover';
                document.querySelector('.gallery__main').prepend(cover);
                return {
                    bar: document.getElementById('favorites-panel').offsetHeight,
                    cover: parseFloat(getComputedStyle(cover).getPropertyValue('--cover-bottom')),
                    scroll: parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom),
                };
            });
            assert(got.cover >= got.bar && got.scroll >= got.bar, `juostai nepalikta vietos: ${JSON.stringify(got)}`, problems);
        });

        failed += await runGroup(browser, 'pirmos širdelės klaida matoma ir nuslinkus žemyn', async (page, problems) => {
            for (const width of [390, 1440]) {
                mock.reset({ ask: 'action', guest: 'ona@example.test' });
                await page.setViewport({ width, height: 700 });
                await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
                await page.waitForSelector('[data-heart="p1"]:not([hidden])');
                // Ilga galerija: juostos vieta virš nuotraukų lieka toli už ekrano.
                await page.evaluate(() => {
                    for (const grid of document.querySelectorAll('.grid')) {
                        const space = document.createElement('div');
                        space.style.height = '2000px';
                        grid.before(space);
                    }
                    document.querySelector('[data-heart="p2"]').scrollIntoView({ block: 'center' });
                });
                mock.nextMarkError = { status: 500, body: {} };
                await page.click('[data-heart="p2"]');
                await page.waitForFunction(() => !document.getElementById('favorites-status').hidden);
                await flush(page);
                const shown = await page.$eval('#favorites-status', (el) => {
                    const r = el.getBoundingClientRect();
                    return { top: Math.round(r.top), onTop: el.contains(document.elementFromPoint(r.left + 1, r.top + r.height / 2)) };
                });
                assert(shown.onTop, `${width} px: klaidos nematyti: ${JSON.stringify(shown)}`, problems);
                // Aukštas pranešimas (su „Atnaujinti“) neturi uždengti puslapio galo: tiek vietos paliekama apačioje.
                mock.nextMarkError = { status: 419, body: {} };
                await page.click('[data-heart="p1"]');
                await page.waitForFunction(() => !document.getElementById('favorites-reload').hidden);
                await new Promise((r) => setTimeout(r, 600));
                const space = await page.evaluate(() => ({
                    bar: document.getElementById('favorites-panel').offsetHeight,
                    left: parseFloat(getComputedStyle(document.querySelector('.gallery')).paddingBottom),
                }));
                assert(space.left >= space.bar, `${width} px: juostai nepalikta vietos: ${JSON.stringify(space)}`, problems);
            }
        });

        failed += await runGroup(browser, 'action režimas, Esc fokusas, Enter pakartojimas, invalid_email ir 390 px tikslas', async (page, problems) => {
            mock.reset({ ask: 'action' });
            await page.setViewport({ width: 390, height: 844 });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p1"]:not([hidden])');

            // 9. Telefone širdelės paspaudimo tikslas >= 44×44 px.
            const box = await page.$eval('[data-heart="p1"]', (el) => {
                const r = el.getBoundingClientRect();
                return { width: r.width, height: r.height };
            });
            assert(box.width >= 44 && box.height >= 44, `390 px širdelė per maža: ${JSON.stringify(box)}`, problems);

            // 1. action: paspaudimas -> 403 email_required -> dialogas, fokusas įvestyje; Esc -> grįžta ant širdelės.
            await page.click('[data-heart="p1"]');
            await page.waitForSelector('#favorites-dialog[open]');
            await flush(page);
            assert(await page.evaluate(() => document.activeElement?.id) === 'favorites-email-input', 'fokusas turi būti el. pašto lauke', problems);
            await page.keyboard.press('Escape');
            await flush(page);
            assert(await page.evaluate(() => !document.getElementById('favorites-dialog').open), 'po Esc dialogas turi užsidaryti', problems);
            assert(await page.evaluate(() => document.activeElement?.getAttribute('data-heart')) === 'p1', 'po Esc fokusas turi grįžti ant širdelės', problems);

            // 3. invalid_email: dialogas lieka atviras, klaida matoma.
            await page.click('[data-heart="p1"]');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => {
                const input = document.getElementById('favorites-email-input');
                input.type = 'text';
                input.value = 'blogas';
            });
            await page.keyboard.press('Enter');
            await flush(page);
            const invalidState = await page.evaluate(() => ({
                open: document.getElementById('favorites-dialog').open,
                errHidden: document.getElementById('favorites-dialog-error').hidden,
                errText: document.getElementById('favorites-dialog-error').textContent,
            }));
            assert(invalidState.open && !invalidState.errHidden && invalidState.errText.length > 0, `invalid_email turi palikti dialogą su klaida: ${JSON.stringify(invalidState)}`, problems);

            // 5. Tab ir Shift+Tab neišeina iš modalinio dialogo.
            await page.keyboard.press('Tab');
            await page.keyboard.press('Tab');
            await page.keyboard.press('Tab');
            assert(await page.evaluate(() => !!document.activeElement?.closest('#favorites-dialog')), 'Tab neturi išeiti iš dialogo', problems);
            await page.keyboard.down('Shift');
            await page.keyboard.press('Tab');
            await page.keyboard.up('Shift');
            assert(await page.evaluate(() => !!document.activeElement?.closest('#favorites-dialog')), 'Shift+Tab neturi išeiti iš dialogo', problems);

            // 2. Teisingas adresas ir Enter -> POST guest -> pakartotas PUT -> aria-pressed=true.
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'ona@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.querySelector('[data-heart="p1"]')?.getAttribute('aria-pressed') === 'true');
            const marked = await page.evaluate(() => ({
                pressed: document.querySelector('[data-heart="p1"]').getAttribute('aria-pressed'),
                classMarked: document.getElementById('p1').classList.contains('is-marked'),
                emailBtn: document.getElementById('favorites-email').textContent,
            }));
            assert(marked.pressed === 'true' && marked.classMarked, `nuotrauka turi būti pažymėta: ${JSON.stringify(marked)}`, problems);
            assert(marked.emailBtn.includes('ona@example.test'), `adreso mygtukas turi rodyti adresą: ${marked.emailBtn}`, problems);

            // 6. Adreso keitimas: perpiešia naujo svečio sąrašą (petras turi p2).
            await page.click('#favorites-email');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'petras@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.querySelector('[data-heart="p2"]')?.getAttribute('aria-pressed') === 'true');
            const switched = await page.evaluate(() => ({
                p1: document.querySelector('[data-heart="p1"]').getAttribute('aria-pressed'),
                p2: document.querySelector('[data-heart="p2"]').getAttribute('aria-pressed'),
                emailBtn: document.getElementById('favorites-email').textContent,
            }));
            assert(switched.p1 === 'false' && switched.p2 === 'true' && switched.emailBtn.includes('petras@example.test'), `pakeitus adresą turi pasikeisti žymos: ${JSON.stringify(switched)}`, problems);
        });

        failed += await runGroup(browser, 'entry režimas, nuotraukos puslapis ir klaidos (419, 429, 404, unavailable, guests_full)', async (page, problems) => {
            // 4. entry režimas: dialogas atsidaro iškart įkėlus.
            mock.reset({ ask: 'entry' });
            await page.goto(`${baseUrl}/gallery-entry`, { waitUntil: 'load' });
            await page.waitForSelector('#favorites-dialog[open]');
            await page.keyboard.press('Escape');
            await flush(page);

            // 7. 419 -> atnaujinimo mygtukas; 429 + Retry-After: 7 -> tekstas su 7; 429 be Retry-After -> 60; 429 rate_limited -> serverio tekstas.
            mock.guest = 'ona@example.test';
            // Puslapis svečią sužino perskaitęs būseną; be adreso jis klaustų iškart, be užklausos.
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await page.waitForSelector('#favorites-email:not([hidden])');
            mock.nextMarkError = { status: 419, body: { message: 'CSRF expired' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => !document.getElementById('favorites-reload').hidden);
            const s419 = await page.evaluate(() => ({
                status: document.getElementById('favorites-status').textContent,
                reloadHidden: document.getElementById('favorites-reload').hidden,
            }));
            assert(!s419.reloadHidden && s419.status === TEXTS.expired, `419 turi rodyti atnaujinimo mygtuką: ${JSON.stringify(s419)}`, problems);

            mock.nextMarkError = { status: 429, body: null, headers: { 'Retry-After': '7' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('7'));

            mock.nextMarkError = { status: 429, body: null };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('60'));
            // Optimistinis PUT po klaidos turi atsistatyti į false.
            assert(await page.evaluate(() => document.querySelector('[data-heart="p1"]').getAttribute('aria-pressed')) === 'false', 'po klaidingo PUT širdelė turi grįžti į false', problems);

            mock.nextMarkError = { status: 429, body: { error: 'rate_limited', message: 'Per daug naujų adresų.' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('Per daug naujų adresų'));

            // 8. 404 -> tekstas ir pakartotinis GET state; 409 ir 422 -> serverio tekstas + state; guests_full per POST guest; favorites_unavailable.
            const before404 = mock.stateRequests;
            mock.nextMarkError = { status: 404, body: null };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('nebėra'));
            await flush(page);
            assert(mock.stateRequests > before404, 'po 404 turi perskaityti state', problems);

            for (const errCase of [
                { status: 409, body: { error: 'limit_reached', message: 'Pasiekta riba.' } },
                { status: 409, body: { error: 'list_submitted', message: 'Atranka pateikta.' } },
                { status: 409, body: { error: 'no_list', message: 'Atrankos nėra.' } },
                { status: 422, body: { error: 'nothing_marked', message: 'Nieko nepažymėta.' } },
            ]) {
                const before = mock.stateRequests;
                mock.nextMarkError = errCase;
                await page.click('[data-heart="p1"]');
                await page.waitForFunction((m) => document.getElementById('favorites-status').textContent === m, {}, errCase.body.message);
                await flush(page);
                assert(mock.stateRequests > before, `po ${errCase.body.error} turi perskaityti state`, problems);
            }

            await page.click('#favorites-email');
            await page.waitForSelector('#favorites-dialog[open]');
            mock.nextGuestError = { status: 403, body: { error: 'guests_full', message: 'Svečių limitas pasiektas.' } };
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'naujas@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => !document.getElementById('favorites-dialog-error').hidden && document.getElementById('favorites-dialog-error').textContent.includes('limitas'));
            await page.keyboard.press('Escape');
            await flush(page);

            mock.nextMarkError = { status: 403, body: { error: 'favorites_unavailable', message: 'Žymėjimas išjungtas.' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.querySelector('[data-heart="p1"]').hidden === true);
            const unavail = await page.evaluate(() => ({
                heartHidden: document.querySelector('[data-heart="p1"]').hidden,
                status: document.getElementById('favorites-status').textContent,
            }));
            assert(unavail.heartHidden && unavail.status.includes('išjungtas'), `favorites_unavailable turi paslėpti širdeles: ${JSON.stringify(unavail)}`, problems);

            // visibilitychange -> perskaito būseną; 403 email_required + Esc išvalo senas žymas.
            mock.reset({ ask: 'action', guest: 'ona@example.test' });
            mock.marksByEmail['ona@example.test'] = ['p2'];
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await page.waitForFunction(() => document.querySelector('[data-heart="p2"]')?.getAttribute('aria-pressed') === 'true');
            mock.guest = null;
            await page.click('[data-heart="p1"]');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.keyboard.press('Escape');
            await flush(page);
            const cleared = await page.evaluate(() => ({
                p2: document.querySelector('[data-heart="p2"]').getAttribute('aria-pressed'),
                emailHidden: document.getElementById('favorites-email').hidden,
            }));
            assert(cleared.p2 === 'false' && cleared.emailHidden, `po 403 email_required žymos turi išsivalyti: ${JSON.stringify(cleared)}`, problems);

            // GET state 404 -> nesukasi cikle.
            mock.reset({ ask: 'action', guest: 'ona@example.test' });
            mock.marksByEmail['ona@example.test'] = ['p2'];
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await page.waitForFunction(() => document.querySelector('[data-heart="p2"]')?.getAttribute('aria-pressed') === 'true');
            const beforeState404 = mock.stateRequests;
            mock.nextStateError = { status: 404, body: null };
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await flush(page);
            assert(mock.stateRequests === beforeState404 + 1, `GET state 404 neturi sukti ciklo (buvo ${beforeState404}, tapo ${mock.stateRequests})`, problems);

            // Nuotraukos puslapis (page: photo).
            mock.reset({ ask: 'action', guest: 'ona@example.test' });
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p1"]:not([hidden])');
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.querySelector('[data-heart="p1"]')?.getAttribute('aria-pressed') === 'true');
        });

        failed += await runGroup(browser, 'filtras „tik pažymėtos“, tušti skyriai, tuščia būsena ir 390 px tikslas', async (page, problems) => {
            mock.reset({ ask: 'action', guest: 'ona@example.test' });
            await page.setViewport({ width: 390, height: 844 });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p1"]:not([hidden])');

            // Be žymų filtro mygtukas paslėptas.
            assert(await page.evaluate(() => document.getElementById('favorites-filter').hidden), 'be žymų filtras turi būti paslėptas', problems);

            // Pažymėjus p1, juosta rodo „Pažymėta: 1“, filtro paspaudimo aukštis >= 44 px.
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => !document.getElementById('favorites-filter').hidden);
            const fState = await page.evaluate(async () => {
                // Juosta pirmą kartą išvažiuoja iš apačios: matuojama ir spaudžiama jai sustojus.
                await Promise.all(document.getAnimations().map((animation) => animation.finished));
                const btn = document.getElementById('favorites-filter');
                return { count: document.getElementById('favorites-counter').textContent, height: btn.getBoundingClientRect().height };
            });
            assert(fState.count === 'Pažymėta: 1' && fState.height >= 44, `juosta turi rodyti 1, filtro mygtukas – būti >= 44 px: ${JSON.stringify(fState)}`, problems);

            // Įjungus filtrą: p2, skyrius B ir jo nuoroda paslepiami; pakartotinis paspaudimas išjungia filtrą.
            await page.click('#favorites-filter');
            await flush(page);
            const filtered = await page.evaluate(() => ({
                filterText: document.getElementById('favorites-filter').textContent,
                hasPressed: document.getElementById('favorites-filter').hasAttribute('aria-pressed'),
                p1Hidden: document.getElementById('p1').hidden,
                p2Hidden: document.getElementById('p2').hidden,
                secBHidden: document.querySelector('[data-section="Skyrius B"]').hidden,
                secBHeadHidden: document.getElementById('sec-b').parentElement.hidden,
                secBLinkHidden: document.querySelector('.gallery__sections a[href="#sec-b"]').hidden,
                secALinkHidden: document.querySelector('.gallery__sections a[href="#sec-a"]').hidden,
            }));
            assert(filtered.filterText === TEXTS.filter_show_all && !filtered.hasPressed && !filtered.p1Hidden && filtered.p2Hidden && filtered.secBHidden && filtered.secBHeadHidden && filtered.secBLinkHidden && !filtered.secALinkHidden, `filtras turi paslėpti nepažymėtus ir tuščią skyrių: ${JSON.stringify(filtered)}`, problems);

            await page.click('#favorites-filter');
            await flush(page);
            assert(await page.evaluate(() => document.getElementById('favorites-filter').textContent) === TEXTS.show_marked && await page.evaluate(() => !document.getElementById('favorites-filter').hasAttribute('aria-pressed') && !document.getElementById('p2').hidden), 'antras paspaudimas turi išjungti filtrą', problems);
            await page.click('#favorites-filter');
            await flush(page);

            // Pakeitus adresą į petras (turi p2): dabar matomas tik skyrius B ir p2, skaičius (1).
            await page.click('#favorites-email');
            await page.waitForSelector('#favorites-dialog[open]');
            await page.evaluate(() => { document.getElementById('favorites-email-input').value = 'petras@example.test'; });
            await page.focus('#favorites-email-input');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => !document.getElementById('p2').hidden && document.getElementById('p1').hidden);
            const petrasState = await page.evaluate(() => ({
                secAHidden: document.querySelector('[data-section="Skyrius A"]').hidden,
                secAHeadHidden: document.getElementById('sec-a').parentElement.hidden,
                secALinkHidden: document.querySelector('.gallery__sections a[href="#sec-a"]').hidden,
                secBHeadHidden: document.getElementById('sec-b').parentElement.hidden,
                secBLinkHidden: document.querySelector('.gallery__sections a[href="#sec-b"]').hidden,
                count: document.getElementById('favorites-counter').textContent,
            }));
            assert(petrasState.secAHidden && petrasState.secAHeadHidden && petrasState.secALinkHidden && !petrasState.secBHeadHidden && !petrasState.secBLinkHidden && petrasState.count === 'Pažymėta: 1', `po adreso keitimo turi matytis tik B: ${JSON.stringify(petrasState)}`, problems);

            // Nuėmus paskutinę žymą: rodoma tuščia būsena, nav paslėptas, fokusas ant „Rodyti visas“ (>= 44 px).
            await page.focus('[data-heart="p2"]');
            await page.click('[data-heart="p2"]');
            await page.waitForFunction(() => !document.getElementById('favorites-filter-empty').hidden);
            const emptyState = await page.evaluate(() => ({
                navHidden: document.querySelector('.gallery__sections').hidden,
                focusId: document.activeElement?.id,
                resetHeight: document.getElementById('favorites-filter-reset').getBoundingClientRect().height,
            }));
            assert(emptyState.navHidden && emptyState.focusId === 'favorites-filter-reset' && emptyState.resetHeight >= 44, `tuščia būsena turi paslėpti nav ir perkelti fokusą: ${JSON.stringify(emptyState)}`, problems);

            // „Rodyti visas“ grąžina visą tinklelį, skyrius, nuorodas ir fokusą.
            await page.click('#favorites-filter-reset');
            await flush(page);
            const resetState = await page.evaluate(() => ({
                p1Hidden: document.getElementById('p1').hidden,
                p2Hidden: document.getElementById('p2').hidden,
                secBHidden: document.querySelector('[data-section="Skyrius B"]').hidden,
                secAHeadHidden: document.getElementById('sec-a').parentElement.hidden,
                secBHeadHidden: document.getElementById('sec-b').parentElement.hidden,
                navHidden: document.querySelector('.gallery__sections').hidden,
                secALinkHidden: document.querySelector('.gallery__sections a[href="#sec-a"]').hidden,
                secBLinkHidden: document.querySelector('.gallery__sections a[href="#sec-b"]').hidden,
                emptyHidden: document.getElementById('favorites-filter-empty').hidden,
                filterHidden: document.getElementById('favorites-filter').hidden,
                filterText: document.getElementById('favorites-filter').textContent,
                focusTag: document.activeElement?.tagName,
            }));
            assert(!resetState.p1Hidden && !resetState.p2Hidden && !resetState.secBHidden && !resetState.secAHeadHidden && !resetState.secBHeadHidden && !resetState.navHidden && !resetState.secALinkHidden && !resetState.secBLinkHidden && resetState.emptyHidden && resetState.filterHidden && resetState.filterText === TEXTS.show_marked && resetState.focusTag === 'A', `po atstatymo viskas turi matytis ir fokusas ant nuorodos: ${JSON.stringify(resetState)}`, problems);

            // favorites_unavailable aktyviame filtre atstato tinklelį ir paslepia filtrą.
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => !document.getElementById('favorites-filter').hidden);
            await page.click('#favorites-filter');
            await flush(page);
            mock.nextMarkError = { status: 403, body: { error: 'favorites_unavailable', message: 'Išjungta.' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.querySelector('[data-heart="p1"]').hidden);
            const unavailFilter = await page.evaluate(() => ({
                filterHidden: document.getElementById('favorites-filter').hidden,
                p2Hidden: document.getElementById('p2').hidden,
                secBHidden: document.querySelector('[data-section="Skyrius B"]').hidden,
                navHidden: document.querySelector('.gallery__sections').hidden,
            }));
            assert(unavailFilter.filterHidden && !unavailFilter.p2Hidden && !unavailFilter.secBHidden && !unavailFilter.navHidden, `favorites_unavailable turi atstatyti filtrą: ${JSON.stringify(unavailFilter)}`, problems);
        });

        failed += await runGroup(browser, '„pasirinkite N“: instrukcija, skaitiklis, Pateikti, užrakinimas ir atidarymas', async (page, problems) => {
            mock.reset({ ask: 'action', guest: 'ona@example.test', list: null });
            await page.setViewport({ width: 390, height: 844 });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p1"]:not([hidden])');
            assert(await page.evaluate(() => document.getElementById('favorites-list').hidden), 'be list panelė turi būti paslėpta', problems);

            mock.reset({ ask: 'action', guest: 'ona@example.test', list: { limit: 1, instruction: 'Albumui', submitted: false } });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForSelector('#favorites-list:not([hidden])');
            const initial = await page.evaluate(() => ({
                instruction: document.getElementById('favorites-instruction').textContent,
                counter: document.getElementById('favorites-counter').textContent,
                submitHidden: document.getElementById('favorites-submit').hidden,
                submittedHidden: document.getElementById('favorites-submitted').hidden,
            }));
            assert(initial.instruction === 'Albumui' && initial.counter === '0 / 1' && !initial.submitHidden && initial.submittedHidden, `pradinė atrankos būsena: ${JSON.stringify(initial)}`, problems);

            // nothing_marked: patvirtinus su 0 žymų, dialogas uždaromas ir rodomas serverio tekstas.
            await page.click('#favorites-submit');
            await page.waitForSelector('#favorites-submit-dialog[open]');
            assert(await page.evaluate(() => document.getElementById('favorites-submit-lead').textContent.includes('0') && document.getElementById('favorites-submit-lead').textContent.includes('1') && document.activeElement?.id === 'favorites-submit-cancel'), 'patvirtinimo dialogas turi rodyti skaičius ir fokusuoti Atšaukti', problems);
            await page.click('#favorites-submit-confirm');
            await page.waitForFunction(() => !document.getElementById('favorites-submit-dialog').open && document.getElementById('favorites-status').textContent.includes('Nieko nepažymėta'));

            // Pažymėjus p1 -> 1 / 1; nuėmus -> 0 / 1; vėl pažymėjus -> 1 / 1.
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '1 / 1');
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '0 / 1');
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '1 / 1');

            // Antras, kai sąrašas pilnas -> užklausos nėra, rodomas limit_full, skaitiklis lieka 1 / 1.
            await flush(page);
            const requestsBefore = mock.markRequests;
            await page.click('[data-heart="p2"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('Jau pažymėta 1 iš 1'));
            await flush(page);
            assert(mock.markRequests === requestsBefore, 'pilnam sąrašui užklausa neturi būti siunčiama', problems);
            const afterLimit = await page.evaluate(() => ({
                counter: document.getElementById('favorites-counter').textContent,
                p2: document.querySelector('[data-heart="p2"]').getAttribute('aria-pressed'),
            }));
            assert(afterLimit.counter === '1 / 1' && afterLimit.p2 === 'false', `pilnas sąrašas turi likti koks buvo: ${JSON.stringify(afterLimit)}`, problems);

            // Patvirtinimo langas: Tab ciklas, Atšaukti ir Esc uždaro bei grąžina fokusą ant „Pateikti“.
            await page.click('#favorites-submit');
            await page.waitForSelector('#favorites-submit-dialog[open]');
            await page.keyboard.press('Tab');
            await page.keyboard.press('Tab');
            assert(await page.evaluate(() => !!document.activeElement?.closest('#favorites-submit-dialog')), 'Tab neturi išeiti iš patvirtinimo lango', problems);
            await page.click('#favorites-submit-cancel');
            await flush(page);
            assert(await page.evaluate(() => !document.getElementById('favorites-submit-dialog').open && document.activeElement?.id === 'favorites-submit'), 'Atšaukti turi uždaryti langą ir grąžinti fokusą', problems);
            await page.click('#favorites-submit');
            await page.waitForSelector('#favorites-submit-dialog[open]');
            await page.keyboard.press('Escape');
            await flush(page);
            assert(await page.evaluate(() => !document.getElementById('favorites-submit-dialog').open && document.activeElement?.id === 'favorites-submit'), 'Esc turi uždaryti langą ir grąžinti fokusą', problems);

            // 409 list_submitted pateikiant ir sėkmingas pateikimas (išvalo statusą, fokusas ne body).
            mock.nextSubmitError = { status: 409, body: { error: 'list_submitted', message: 'Atranka pateikta.' } };
            await page.click('#favorites-submit');
            await page.waitForSelector('#favorites-submit-dialog[open]');
            await page.click('#favorites-submit-confirm');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent.includes('Atranka pateikta'));

            await page.click('#favorites-submit');
            await page.waitForSelector('#favorites-submit-dialog[open]');
            await page.click('#favorites-submit-confirm');
            await page.waitForFunction(() => !document.getElementById('favorites-submitted').hidden);
            const submitted = await page.evaluate(() => ({
                submitHidden: document.getElementById('favorites-submit').hidden,
                statusHidden: document.getElementById('favorites-status').hidden,
                p1Disabled: document.querySelector('[data-heart="p1"]').disabled,
                focusNotBody: document.activeElement && document.activeElement !== document.body,
            }));
            assert(submitted.submitHidden && submitted.statusHidden && submitted.p1Disabled && submitted.focusNotBody, `po pateikimo būsena ir fokusas: ${JSON.stringify(submitted)}`, problems);

            // „Leisti keisti“ tinklelyje atrakina širdeles ir vėl parodo „Pateikti“.
            mock.list.submitted = false;
            mock.list.instruction = null;
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await page.waitForFunction(() => !document.getElementById('favorites-submit').hidden && !document.querySelector('[data-heart="p1"]').disabled && document.getElementById('favorites-instruction').hidden);

            // Nuotraukos puslapis rodo skaitiklį ir užrakintą būseną.
            mock.list.submitted = true;
            await page.goto(`${baseUrl}/photo`, { waitUntil: 'load' });
            await page.waitForSelector('#favorites-counter:not([hidden])');
            const photoList = await page.evaluate(() => ({
                counter: document.getElementById('favorites-counter').textContent,
                submittedText: document.getElementById('favorites-submitted').textContent,
                submittedHidden: document.getElementById('favorites-submitted').hidden,
                heartDisabled: document.querySelector('[data-heart="p1"]').disabled,
            }));
            assert(photoList.counter === '1 / 1' && !photoList.submittedHidden && photoList.submittedText === TEXTS.submitted_short && photoList.heartDisabled, `nuotraukos puslapis pateiktoje atrankoje: ${JSON.stringify(photoList)}`, problems);

            // „Leisti keisti“ (submitted: false per visibilitychange) atrakina širdeles ir /photo.
            mock.list.submitted = false;
            await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); });
            await page.waitForFunction(() => document.querySelector('[data-heart="p1"]').disabled === false && document.getElementById('favorites-submitted').hidden);
        });

        // Ką žmogus mato apačioje: juosta, skaičius, mygtukai, kuris mygtukas juodas, pranešimas ir vieta puslapio apačioje.
        const panel = (page) => page.evaluate(() => {
            const get = (id) => document.getElementById(id);
            const seen = (el) => el.getClientRects().length > 0;
            const box = get('favorites-panel').getBoundingClientRect();
            const on = document.documentElement.classList.contains('has-picks');
            return {
                on, count: seen(get('favorites-counter')) ? get('favorites-counter').textContent : '', filter: seen(get('favorites-filter')) ? get('favorites-filter').textContent : '',
                submit: seen(get('favorites-submit')), black: [...document.querySelectorAll('.gallery__download, #favorites-submit')].filter((el) => seen(el) && !el.classList.contains('button--outline')).map((el) => el.textContent).join(),
                progress: seen(get('favorites-progress')) ? get('favorites-progress').style.transform : '', done: seen(get('favorites-done')), hint: seen(get('favorites-hint')) && getComputedStyle(get('favorites-hint')).visibility === 'visible',
                atBottom: on && Math.abs(box.bottom - innerHeight) < 1 && box.left === 0 && Math.round(box.width) === document.documentElement.clientWidth, space: parseFloat(getComputedStyle(document.body).paddingBottom) >= box.height,
            };
        });
        const same = (now, wanted, what, problems) => {
            for (const [key, value] of Object.entries(wanted)) if (now[key] !== value) problems.push(`${what}: ${key} = ${JSON.stringify(now[key])}, laukta ${JSON.stringify(value)}`);
        };
        const pressed = (page, id) => page.evaluate((heart) => document.querySelector(`[data-heart="${heart}"]`).getAttribute('aria-pressed'), id);
        const open = async (page, url, width = 390) => {
            await page.setViewport({ width, height: 844 });
            await page.goto(`${baseUrl}${url}`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p1"]:not([hidden])');
        };
        const ona = 'ona@example.test';
        const list = (limit, instruction = null) => ({ limit, instruction, submitted: false });

        for (const width of [320, 390, 1440]) {
            failed += await runGroup(browser, `juosta su N, ${width} px: matoma iškart, juodas mygtukas ekrane vienas`, async (page, problems) => {
                mock.reset({ guest: ona, list: list(500) });
                await open(page, '/gallery', width);
                same(await panel(page), { on: true, count: '0 / 500', filter: 'Rodyti pažymėtas', submit: true, black: 'Atsisiųsti', progress: 'scaleX(0)', done: false, hint: true, atBottom: true, space: true }, 'tuščias sąrašas', problems);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'horizontali slinktis', problems);
                assert(await page.evaluate(() => [...document.querySelectorAll('#favorites-row > :not(.picks__progress)')].every((el, i, all) => { const r = el.getBoundingClientRect(); return r.right <= innerWidth && (i === 0 || r.left > all[i - 1].getBoundingClientRect().right); })), 'juostos eilutė netelpa', problems);
                // Keturženklis skaitiklis (ilgesnio nebūna: max_pick_limit): „Pateikti“ lieka viduje, laužomas filtro tekstas, juosta neauga.
                const longest = await page.evaluate(() => {
                    const counter = document.getElementById('favorites-counter'), before = counter.textContent;
                    const box = (id) => document.getElementById(id).getBoundingClientRect(), height = box('favorites-row').height;
                    counter.textContent = '5000 / 5000';
                    const row = box('favorites-row'), count = box('favorites-counter'), filter = box('favorites-filter'), submit = box('favorites-submit');
                    counter.textContent = before;
                    return { inside: submit.right <= row.right + 0.5, apart: filter.right < submit.left && filter.left > count.right, fits: filter.height >= 44 && row.height === height };
                });
                assert(longest.inside && longest.apart && longest.fits, `ilgas skaitiklis netelpa: ${JSON.stringify(longest)}`, problems);

                mock.reset({ guest: ona, list: list(2, 'Albumui') });
                await open(page, '/gallery', width);
                same(await panel(page), { count: '0 / 2', hint: false }, 'su instrukcija užuominos nėra', problems);
                await page.click('[data-heart="p1"]');
                await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '1 / 2');
                same(await panel(page), { black: 'Atsisiųsti', progress: 'scaleX(0.5)' }, 'pusė', problems);
                await page.click('[data-heart="p2"]');
                await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '2 / 2');
                same(await panel(page), { black: 'Pateikti', progress: 'scaleX(1)' }, 'pilnas', problems);

                await page.click('[data-heart="p1"]');
                await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === '1 / 2');
                await page.click('#favorites-submit');
                await page.waitForSelector('#favorites-submit-dialog[open]');
                await page.click('#favorites-submit-confirm');
                await page.waitForSelector('#favorites-done:not([hidden])');
                same(await panel(page), { on: true, count: '', filter: '', submit: false, black: 'Atsisiųsti', progress: '', done: true, atBottom: true, space: true }, 'pateikta', problems);
                const hearts = await page.evaluate(() => [...document.querySelectorAll('.heart')].map((el) => `${el.getClientRects().length > 0} ${el.disabled}`).join());
                assert(hearts === 'false true,true true', `pateikus tuščios širdelės dingsta, pažymėtos nespaudžiamos: ${hearts}`, problems);
                assert(await page.evaluate(() => document.activeElement.id === 'favorites-submitted'), 'pateikus fokusas lieka juostoje', problems);
            });
        }

        failed += await runGroup(browser, 'širdelė – apatiniame dešiniame kampe; pateikus tuščios dingsta, pažymėtos lieka', async (page, problems) => {
            mock.reset({ guest: ona, list: { ...list(2), submitted: true } });
            mock.marksByEmail[ona] = ['p2'];
            await page.setViewport({ width: 390, height: 844 });
            await page.goto(`${baseUrl}/gallery`, { waitUntil: 'load' });
            await page.waitForSelector('[data-heart="p2"][aria-pressed="true"]');
            const hearts = await page.evaluate(() => [...document.querySelectorAll('.heart')].map((el) => `${el.getClientRects().length > 0} ${el.disabled}`).join());
            assert(hearts === 'false true,true true', hearts, problems);
            const corner = await page.evaluate(() => {
                const heart = document.querySelector('[data-heart="p2"]'), box = heart.getBoundingClientRect(), photo = document.getElementById('p2').getBoundingClientRect(), square = getComputedStyle(heart, '::before');
                return [box.width, box.height, photo.right - box.right, photo.bottom - box.bottom, parseFloat(square.width), parseFloat(square.height)].map(Math.round).join();
            });
            assert(corner === '44,44,0,0,32,32', corner, problems);
        });

        failed += await runGroup(browser, 'juosta be N: atsiranda su pirma žyma, filtre lieka ir be žymų, grįžus dingsta', async (page, problems) => {
            mock.reset({ guest: ona });
            await open(page, '/gallery');
            same(await panel(page), { on: false, hint: true, black: 'Atsisiųsti' }, 'be žymų', problems);
            const top = () => page.evaluate(() => document.getElementById('p1').getBoundingClientRect().top + scrollY);
            const before = await top();
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.documentElement.classList.contains('has-picks'));
            await page.evaluate(() => Promise.all(document.getAnimations().map((animation) => animation.finished)));
            same(await panel(page), { on: true, count: 'Pažymėta: 1', filter: 'Rodyti pažymėtas', submit: false, progress: '', hint: false, atBottom: true, space: true }, 'pirma žyma', problems);
            assert(await top() === before, 'užuominai dingus nuotraukos neturi pajudėti', problems);
            await flush(page);
            await page.click('#favorites-filter');
            await flush(page);
            same(await panel(page), { filter: 'Rodyti visas' }, 'filtras', problems);
            await page.click('[data-heart="p1"]');
            await page.waitForSelector('#favorites-filter-empty:not([hidden])');
            same(await panel(page), { on: true, count: 'Pažymėta: 0', filter: 'Rodyti visas' }, 'filtras be žymų', problems);
            await page.click('#favorites-filter');
            await flush(page);
            same(await panel(page), { on: false }, 'vėl visos', problems);
            assert(await page.evaluate(() => document.activeElement.classList.contains('grid__link')), 'juostai dingus fokusas pereina į nuotrauką', problems);
        });

        failed += await runGroup(browser, 'filtras su N ir be žymų: tuščia būsena ir kelias atgal', async (page, problems) => {
            mock.reset({ guest: ona, list: list(3) });
            await open(page, '/gallery');
            await page.click('#favorites-filter');
            await page.waitForSelector('#favorites-filter-empty:not([hidden])');
            same(await panel(page), { on: true, count: '0 / 3', filter: 'Rodyti visas' }, 'filtras', problems);
            await page.click('#favorites-filter-reset');
            await page.waitForSelector('#p1:not([hidden])');
            same(await panel(page), { on: true, count: '0 / 3', filter: 'Rodyti pažymėtas' }, 'atgal', problems);
        });

        failed += await runGroup(browser, 'pirma širdelė be adreso: langas be užklausos ir be mirktelėjimo, išsaugojus žyma uždedama pati', async (page, problems) => {
            mock.reset();
            await open(page, '/gallery');
            await page.click('[data-heart="p1"]');
            assert(await page.evaluate(() => document.getElementById('favorites-dialog').open), 'langas atsidaro iškart', problems);
            assert(await pressed(page, 'p1') === 'false' && mock.markRequests === 0, 'iki adreso širdelė nesikeičia ir užklausos nėra', problems);
            await page.type('#favorites-email-input', ona);
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.getElementById('favorites-counter').textContent === 'Pažymėta: 1');
            assert(await pressed(page, 'p1') === 'true' && mock.markRequests === 1, `po adreso – viena užklausa: ${mock.markRequests}`, problems);
        });

        failed += await runGroup(browser, 'skaičius keičiasi iškart ir grįžta kartu su širdele, kai nepavyksta', async (page, problems) => {
            mock.reset({ guest: ona, list: list(2), markDelay: 150 });
            await open(page, '/gallery');
            mock.nextMarkError = { status: 500, body: null };
            await page.click('[data-heart="p1"]');
            same(await panel(page), { count: '1 / 2', progress: 'scaleX(0.5)' }, 'iškart', problems);
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent !== '');
            same(await panel(page), { count: '0 / 2', progress: 'scaleX(0)', atBottom: true, space: true }, 'atšaukta', problems);
            assert(await pressed(page, 'p1') === 'false', 'širdelė turi grįžti', problems);
            assert(await page.evaluate(() => !!document.getElementById('favorites-status').closest('#favorites-panel')), 'pranešimas – juostoje', problems);

            // Dvi žymos iš karto: skaičius neperšoka atgal, kol atsako pirmoji.
            await page.evaluate(() => {
                window.counts = [];
                new MutationObserver(() => window.counts.push(document.getElementById('favorites-counter').textContent)).observe(document.getElementById('favorites-counter'), { childList: true });
                document.querySelector('[data-heart="p1"]').click();
                document.querySelector('[data-heart="p2"]').click();
            });
            await new Promise((resolve) => setTimeout(resolve, 500));
            const counts = await page.evaluate(() => [...new Set(window.counts)].join());
            assert(counts === '2 / 2', `skaičius: ${counts}`, problems);
        });

        failed += await runGroup(browser, 'limit_reached iš serverio rodo tą patį tekstą, be sąrašo – serverio', async (page, problems) => {
            mock.reset({ guest: ona, list: list(2) });
            await open(page, '/gallery');
            mock.nextMarkError = { status: 409, body: { error: 'limit_reached', message: 'Serverio tekstas.' } };
            await page.click('[data-heart="p1"]');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent !== '');
            const text = await page.evaluate(() => document.getElementById('favorites-status').textContent);
            assert(text === 'Jau pažymėta 2 iš 2. Nuimk vieną širdelę, kad pažymėtum kitą.', text, problems);
        });

        failed += await runGroup(browser, 'atsakymai ne iš eilės ir būsena, atėjusi per žymėjimą, skaičiaus neiškraipo', async (page, problems) => {
            const settled = async (wanted, what) => {
                await new Promise((resolve) => setTimeout(resolve, 400));
                const now = await page.evaluate(() => document.getElementById('favorites-counter').textContent);
                assert(now === wanted && await page.$$eval('.heart[aria-pressed="true"]', (all) => all.length) === Number(wanted[0]), `${what}: ${now}`, problems);
            };
            mock.reset({ guest: ona, list: list(5) });
            mock.answerDelay = { p1: 150 };
            await open(page, '/gallery');
            await page.evaluate(() => { document.querySelector('[data-heart="p1"]').click(); document.querySelector('[data-heart="p2"]').click(); });
            await settled('2 / 5', 'pirmasis atsakymas atėjo paskutinis');

            mock.reset({ guest: ona, list: list(5) });
            mock.answerDelay = { p1: 150 };
            await open(page, '/gallery');
            await page.evaluate(() => document.querySelector('[data-heart="p1"]').click());
            await flush(page);
            await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
            await flush(page);
            assert(await page.evaluate(() => document.getElementById('favorites-counter').textContent) === '1 / 5', 'būsena su ta pačia žyma neturi jos suskaičiuoti dukart', problems);
            await settled('1 / 5', 'būsena atėjo per žymėjimą');
        });

        failed += await runGroup(browser, 'persigalvojus prieš atsakymą galioja paskutinis paspaudimas', async (page, problems) => {
            mock.reset({ guest: ona, list: list(5), markDelay: 100 });
            await open(page, '/gallery');
            await page.evaluate(() => { const heart = document.querySelector('[data-heart="p1"]'); heart.click(); heart.click(); });
            assert(await pressed(page, 'p1') === 'false' && await page.evaluate(() => document.getElementById('favorites-counter').textContent) === '0 / 5', 'rodoma paskutinė būsena', problems);
            await new Promise((resolve) => setTimeout(resolve, 500));
            assert(await pressed(page, 'p1') === 'false' && mock.marksByEmail[ona].length === 0 && mock.markRequests === 2, `serveryje turi likti paskutinė būsena: ${mock.marksByEmail[ona]}`, problems);
        });

        failed += await runGroup(browser, '„Pateikti“: per daug žymų – serverio tekstas; lange tas pats skaičius kaip ekrane; žymos atsakymas pateikimo nenustelbia', async (page, problems) => {
            mock.reset({ guest: ona, list: list(1) });
            mock.marksByEmail[ona] = ['p1', 'p2'];
            await open(page, '/gallery');
            await page.click('#favorites-submit');
            await page.click('#favorites-submit-confirm');
            await page.waitForFunction(() => document.getElementById('favorites-status').textContent === 'Per daug nuotraukų.');

            mock.reset({ guest: ona, list: list(5) });
            mock.answerDelay = { p1: 200 };
            await open(page, '/gallery');
            const lead = await page.evaluate(() => { document.querySelector('[data-heart="p1"]').click(); document.getElementById('favorites-submit').click(); return document.getElementById('favorites-submit-lead').textContent; });
            assert(lead.includes('Pažymėta 1 iš 5'), lead, problems);
            await flush(page);
            await page.click('#favorites-submit-confirm');
            await new Promise((resolve) => setTimeout(resolve, 400));
            assert(await page.evaluate(() => !document.getElementById('favorites-submitted').hidden && !document.getElementById('favorites-submit-dialog').open && document.querySelector('[data-heart="p1"]').disabled), 'atranka turi likti pateikta', problems);
        });

        failed += await runGroup(browser, '„Pateikti“ laukia išsiųstų žymų: pateikiama tai, kas matoma, o neišsaugojus ar atšaukus – nieko', async (page, problems) => {
            const heart = (id) => page.evaluate((mark) => document.querySelector(`[data-heart="${mark}"]`).click(), id);
            const confirm = async () => { await page.click('#favorites-submit'); await page.click('#favorites-submit-confirm'); };
            const later = () => new Promise((resolve) => setTimeout(resolve, 700));
            const start = async () => {
                mock.reset({ guest: ona, list: list(5) });
                mock.marksByEmail[ona] = ['p2'];
                mock.answerDelay = { p1: 200 };
                await open(page, '/gallery');
            };
            const status = () => page.evaluate(() => `${document.getElementById('favorites-submit-dialog').open} ${document.getElementById('favorites-status').textContent}`);

            await start();
            await heart('p1');
            await heart('p1');
            await confirm();
            await later();
            assert(mock.log.join() === 'PUT p1,DELETE p1,SUBMIT p2', `persigalvota: ${mock.log}`, problems);

            await start();
            mock.nextMarkError = { status: 500, body: null };
            await heart('p1');
            await confirm();
            await later();
            assert(mock.log.join() === 'PUT p1' && await status() === `false ${TEXTS.failed}`, `neišsaugota: ${mock.log} ${await status()}`, problems);

            await start();
            await heart('p1');
            await confirm();
            await page.keyboard.press('Escape');
            await later();
            assert(mock.log.join() === 'PUT p1' && await status() === 'false ', `atšaukta: ${mock.log} ${await status()}`, problems);

            await start();
            await heart('p1');
            mock.nextSubmitError = { status: 500, body: null };
            await confirm();
            await later();
            assert(await status() === `false ${TEXTS.failed}`, `pateikimo klaida turi būti matoma: ${await status()}`, problems);
        });

        failed += await runGroup(browser, 'kol serveris neatsakė: filtras rodo tai, kas pažymėta, o po adreso kartojamas paskutinis noras', async (page, problems) => {
            mock.reset({ guest: ona, markDelay: 200 });
            await open(page, '/gallery');
            await page.click('[data-heart="p1"]');
            const now = await page.evaluate(() => {
                document.getElementById('favorites-filter').click();
                return `${document.getElementById('p1').hidden} ${document.getElementById('p2').hidden} ${document.querySelector('[data-heart="p1"]').getAttribute('aria-pressed')} ${document.getElementById('favorites-counter').textContent}`;
            });
            assert(now === 'false true true Pažymėta: 1', now, problems);

            mock.reset({ guest: ona, markDelay: 100 });
            await open(page, '/gallery');
            await page.evaluate(() => { const heart = document.querySelector('[data-heart="p1"]'); heart.click(); heart.click(); });
            while (mock.log.length < 2) await new Promise((resolve) => setTimeout(resolve, 10));
            mock.guest = null;
            await page.waitForSelector('#favorites-dialog[open]');
            await page.type('#favorites-email-input', ona);
            await page.keyboard.press('Enter');
            await new Promise((resolve) => setTimeout(resolve, 500));
            assert(mock.log.join() === 'PUT p1,DELETE p1,DELETE p1' && await pressed(page, 'p1') === 'false', `po adreso: ${mock.log}`, problems);
        });

        failed += await runGroup(browser, 'judesys: tik nuo paspaudimo, o jį ribojant – jokio', async (page, problems) => {
            const running = () => page.evaluate(() => document.getAnimations().length);
            for (const [reduce, wanted] of [['no-preference', true], ['reduce', false]]) {
                await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: reduce }]);
                mock.reset({ guest: ona, list: list(2) });
                mock.marksByEmail[ona] = ['p2'];
                await open(page, '/gallery');
                assert(await running() === 0, `${reduce}: įkeliant puslapį niekas nejuda`, problems);
                const started = await page.evaluate(() => { document.querySelector('[data-heart="p1"]').click(); return document.getAnimations().length; });
                assert((started > 0) === wanted, `${reduce}: paspaudus animacijų ${started}`, problems);
                await flush(page);
                await page.evaluate(() => Promise.all(document.getAnimations().map((animation) => animation.finished)));

                mock.nextMarkError = { status: 500, body: null };
                mock.answerDelay = { p1: 300 };
                await page.evaluate(() => document.querySelector('[data-heart="p1"]').click());
                await page.waitForFunction(() => document.getElementById('favorites-status').textContent !== '');
                assert(await running() === 0, `${reduce}: atšaukiant po klaidos niekas nejuda`, problems);
            }
        });

        failed += await runGroup(browser, 'telefono brūkšnio zona: juosta ją užpildo, bet mygtukų joje nėra', async (page, problems) => {
            const client = await page.createCDPSession();
            await client.send('Emulation.setSafeAreaInsetsOverride', { insets: { bottom: 34, bottomMax: 34 } });
            mock.reset({ guest: ona, list: list(2) });
            await open(page, '/gallery');
            await flush(page);
            const now = await page.evaluate(() => ({ height: document.getElementById('favorites-panel').offsetHeight, submit: innerHeight - document.getElementById('favorites-submit').getBoundingClientRect().bottom }));
            assert(now.height >= 102 && now.submit >= 34, JSON.stringify(now), problems);
            same(await panel(page), { atBottom: true, space: true }, 'su brūkšniu', problems);

            // Naršyklės juosta pasirodo ir pasislepia slenkant: vieta apačioje turi keistis kartu.
            for (const bottom of [0, 34]) {
                await client.send('Emulation.setSafeAreaInsetsOverride', { insets: { bottom, bottomMax: 34 } });
                await flush(page);
                const space = await page.evaluate(() => parseFloat(getComputedStyle(document.body).paddingBottom) - document.getElementById('favorites-panel').offsetHeight);
                assert(Math.abs(space) < 1, `brūkšnio zonai tapus ${bottom} px, skirtumas ${space}`, problems);
            }
        });

        failed += await runGroup(browser, 'pavyzdinė galerija: širdelė be el. pašto ir be serverio', async (page, problems) => {
            mock.reset();
            await open(page, '/demo');
            await flush(page);
            const now = () => page.evaluate(() => ({
                dialog: !!document.querySelector('dialog[open]'),
                marked: [...document.querySelectorAll('[data-heart][aria-pressed="true"]')].map((b) => b.dataset.heart).join(),
                counter: document.getElementById('favorites-counter').textContent,
                email: !document.getElementById('favorites-email').hidden,
            }));
            const click = async (selector) => {
                await page.evaluate((s) => document.querySelector(s).click(), selector);
                await flush(page);
            };
            same(await now(), { dialog: false, marked: '', counter: 'Pažymėta: 0', email: false }, 'įėjus', problems);
            await click('[data-heart="p2"]');
            same(await now(), { dialog: false, marked: 'p2', counter: 'Pažymėta: 1', email: false }, 'pažymėjus', problems);
            // Grįžus į kortelę būsena perskaitoma iš naujo: žyma turi likti.
            await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
            await flush(page);
            await click('#favorites-filter');
            assert(await page.evaluate(() => document.getElementById('p1').hidden && !document.getElementById('p2').hidden), 'filtras rodo tik pažymėtą', problems);
            await click('[data-heart="p2"]');
            same((await now()).marked, '', 'nuėmus', problems);
            await click('[data-heart="p1"]');
            await open(page, '/demo');
            await flush(page);
            same((await now()).marked, 'p1', 'įkėlus puslapį iš naujo', problems);
            // Serverio svečias (el. paštas prieš atsisiuntimą) žymų nepakeičia.
            await page.evaluate(() => window.ftdskFavorites.setState({ guest: { email: 'ona@example.test' }, ask: 'download', marks: [], list: { limit: 5, count: 0 } }));
            same(await now(), { dialog: false, marked: 'p1', counter: 'Pažymėta: 1', email: false }, 'po serverio atsakymo', problems);
            assert(await page.evaluate(() => !window.ftdskFavorites.hasGuest()), 'PIN langas el. pašto lauko neslepia', problems);
            same([mock.stateRequests, mock.markRequests], [0, 0], 'serveriui nieko nesiunčiama', problems);
        });

        // Naršyklė kartais laiko atvirą ryšį, kuriuo nieko neatsiuntė: server.close() jo lauktų be galo.
        server.closeAllConnections();
    } finally {
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await favoritesChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
