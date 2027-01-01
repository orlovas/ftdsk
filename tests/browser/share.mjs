/*
 * Albumo langas „Bendrinti“ (public/js/share-window.js) tikroje naršyklėje su CSP: kas siunčiama serveriui, ką rodo
 * pavykus ir – svarbiausia – nepavykus (ryšys, pasenęs puslapis, klaida laukelyje): ankstesnė reikšmė, ne „išsaugota“.
 * Žymėjimas atkartoja resources/views/app/_share-window.blade.php; kad tie patys data-share-* kabliukai yra šablone,
 * tikrina Tests\Feature\ShareWindowTest.
 *
 *   CHROME=/kelias/iki/chrome node share.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = Object.fromEntries(['js/popover.js', 'js/share-window.js', 'css/ftdsk.css', 'css/album.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
const PAGE_JS = 'window.written = null; window.refuse = false; Object.defineProperty(navigator, "clipboard", { value: { writeText: (text) => window.refuse ? Promise.reject(new Error("x")) : (window.written = text, Promise.resolve()) } });';

const mode = (value, checked = '') => `<label class="share__mode"><input type="radio" name="mode" value="${value}" ${checked}><span>${value}</span></label>`;
const secret = (of, name, extra = '') => `<div class="share__secret" data-share-for="${of}" hidden><p data-share-kept="${of}" hidden>Nustatytas</p>
    <input class="field" name="${name}" type="text"><p class="error" data-share-error="${name}" hidden></p>${extra}<button class="button" type="submit" id="save-${of}">Išsaugoti</button></div>`;

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><link rel="stylesheet" href="/css/album.css"><script src="/page.js"></script>
<script src="/js/popover.js" defer></script><script src="/js/share-window.js" defer></script></head>
<body><p data-share-head>2027-01-01 · <span class="album__narrow">Uždaryta · </span><span data-share-status>Juodraštis</span></p>
<dl><div data-share-row="access"><dd>Uždaryta</dd></div><div data-share-row="pin" data-off="Išjungtas"><dd>Išjungtas</dd></div><div data-share-row="ask"><dd>Atidarius</dd></div></dl>
<textarea id="album-message" aria-label="Tekstas">senas tekstas</textarea>
<a data-share-open id="as-guest" href="/g">Atidaryti kaip svečias</a>
<a class="button" href="/access" id="open" data-pop-open="share" aria-expanded="false">Bendrinti</a>
<div class="pop pop--share" id="share" popover="manual" role="dialog" aria-label="Bendrinti" tabindex="-1">
<div class="share" data-share data-may-enter="1" data-failed="Nepavyko." data-expired="Puslapis paseno." data-saved="Išsaugota." data-copied="Nukopijuota." data-manual="Nukopijuok pats.">
<div class="share__part"><p data-share-state>Nuoroda veikia.</p>
    <div class="share__link"><input class="field" id="share-window-url" readonly value="https://ftd.example.test/jonas/rasa" aria-label="Nuoroda"><button class="button" type="button" data-share-copy="share-window-url" id="copy">Kopijuoti</button></div>
    <div class="share__row" data-share-client hidden><button class="ghost" type="button" data-share-copy="share-window-message" id="copy-text">Kopijuoti tekstą</button><a class="ghost" data-share-guest>Kaip svečias</a></div>
    <textarea class="field" id="share-window-message" readonly hidden aria-label="Tekstas klientui"></textarea><p role="status" data-share-said></p></div>
<form class="share__part" method="post" action="/access" novalidate data-share-form="access"><input type="hidden" name="_token" value="zetonas">
    <fieldset class="share__modes">${mode('open')}${mode('password')}${mode('temporary')}${mode('closed', 'checked')}</fieldset>
    <button class="button" type="submit" data-share-apply hidden>Išsaugoti</button>
    <p data-share-access-state hidden></p>${secret('password', 'password')}${secret('temporary', 'temporary_password', '<input name="temporary_days" type="number" value="7">')}
    <p class="error" data-share-error="form" hidden></p></form>
<form class="share__part" method="post" action="/pin" novalidate data-share-form="pin"><input type="hidden" name="action" value="save">
    <div class="share__row"><input class="field share__pin" name="pin" maxlength="4" aria-label="PIN"><label class="share__switch"><input class="switch" type="checkbox" role="switch" data-share-pin-switch aria-label="PIN jungiklis"></label></div>
    <button class="button" type="submit" data-share-pin-save hidden>Išsaugoti</button>
    <p class="error" data-share-error="pin" hidden></p><p class="error" data-share-error="form" hidden></p></form>
<form class="share__part" method="post" action="/ask" data-share-form="ask"><select class="field" name="ask" aria-label="Klausti"><option value="entry">Atidarius</option><option value="download">Prieš atsisiuntimą</option></select>
    <p class="error" data-share-error="form" hidden></p></form>
</div></div></body></html>`;

const LABELS = { open: 'Atvira', password: 'Su slaptažodžiu', temporary: 'Laikinas', closed: 'Uždaryta' };

export async function shareChecks(browser) {
    // `answer` – ką serveris atsako į kitą POST: null (pavyko), 422, 419 arba 'drop' (ryšys nutrūko); `delay` – po kiek ms.
    const api = { answer: null, delay: 0, sent: [], state: { mode: 'closed', ask: 'entry' } };
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, 'http://x').pathname;
        if (request.method === 'POST') {
            let body = '';
            request.on('data', (chunk) => { body += chunk; });
            request.on('end', () => setTimeout(() => {
                const fields = Object.fromEntries([...body.matchAll(/name="([^"]+)"\r\n\r\n([^\r]*)/g)].map((m) => [m[1], m[2]]));
                api.sent.push({ url, fields, accept: request.headers.accept });
                // Nežinomas adresas – 404, kaip tikrame serveryje.
                if (!['/access', '/pin', '/ask'].includes(url)) {
                    response.writeHead(404);

                    return response.end();
                }
                if (api.answer === 'drop') return request.socket.destroy();
                if (api.answer === 422) {
                    response.writeHead(422, { 'Content-Type': 'application/json' });

                    return response.end(JSON.stringify({ errors: { password: ['Įrašyk slaptažodį.'] } }));
                }
                if (api.answer === 419) {
                    response.writeHead(419);

                    return response.end('{}');
                }
                Object.assign(api.state, url === '/access' ? { mode: fields.mode } : url === '/ask' ? { ask: fields.ask } : {});
                const open = api.state.mode === 'open';
                response.writeHead(200, { 'Content-Type': 'application/json' });
                response.end(JSON.stringify({
                    state: open ? 'Nuoroda veikia.' : 'Galerija uždaryta.', status: 'Paruošta', access: LABELS[api.state.mode],
                    ask_label: api.state.ask === 'entry' ? 'Atidarius' : 'Prieš atsisiuntimą', message: open ? 'Sveiki!' : null,
                    ...(url === '/access' ? { access_state: null, has_password: api.state.mode === 'password', has_temporary: false, days: 7 } : {}),
                }));
            }, api.delay));

            return;
        }
        const type = url.endsWith('.js') ? 'text/javascript' : url.endsWith('.css') ? 'text/css' : 'text/html';
        response.writeHead(200, { 'Content-Type': type + '; charset=utf-8', 'Content-Security-Policy': CSP });
        response.end(url === '/page.js' ? PAGE_JS : FILES[url] ?? HTML);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;
    let failed = 0;

    async function run(name, { width = 1440 }, check) {
        Object.assign(api, { answer: null, delay: 0, sent: [], state: { mode: 'closed', ask: 'entry' } });
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => { if (message.text().includes('Content Security Policy')) problems.push(message.text()); });
        try {
            await page.setViewport({ width, height: 800 });
            await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
            await page.goto(address, { waitUntil: 'load' });
            await page.click('#open');
            await check(page, (step, got, wanted) => { if (got !== wanted) problems.push(`${step}: ${got}, laukta ${wanted}`); });
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  bendrinimas: ${name}`);
        problems.forEach((problem) => console.log('      ' + problem));
        failed += problems.length === 0 ? 0 : 1;
    }

    const text = (page, selector) => page.$eval(selector, (el) => (el.hidden ? '' : el.textContent));
    const value = (page, selector) => page.$eval(selector, (el) => el.value);
    const picked = (page) => page.$eval('[name="mode"]:checked', (el) => el.value);
    const until = (page, selector, wanted) => page.waitForFunction((s, w) => document.querySelector(s).textContent === w, { timeout: 3000 }, selector, wanted);
    const settle = () => new Promise((resolve) => setTimeout(resolve, 250));
    const hidden = (page, selector) => page.$eval(selector, (el) => el.hidden);
    const errorOf = (form) => `[data-share-form="${form}"] [data-share-error="form"]`;

    try {
        await run('atvira galerija išsaugoma iš karto: langas ir puslapis rodo naują būseną', {}, async (page, is) => {
            await page.click('[value="open"]');
            await until(page, '[data-share-said]', 'Išsaugota.');
            is('išsiųsta', api.sent.map((r) => `${r.url} ${r.fields.mode} ${r.fields._token} ${r.accept}`).join(), '/access open zetonas application/json');
            is('būsena', await text(page, '[data-share-state]'), 'Nuoroda veikia.');
            is('puslapyje', await page.$eval('[data-share-head]', (el) => el.textContent), '2027-01-01 · Atvira · Paruošta');
            is('kolonoje', await text(page, '[data-share-row="access"] dd'), 'Atvira');
            is('kliento tekstas', await value(page, '#album-message'), 'Sveiki!');
            const guest = () => page.$eval('[data-share-guest]', (el) => el.getAttribute('href'));
            is('„Kaip svečias“', await guest(), 'https://ftd.example.test/jonas/rasa');
            await page.click('#copy-text');
            await until(page, '[data-share-said]', 'Nukopijuota.');
            is('nukopijuota', await page.evaluate(() => window.written), 'Sveiki!');
        });

        await run('su slaptažodžiu – tik mygtuku; klaida rodoma prie laukelio', {}, async (page, is) => {
            await page.click('[value="password"]');
            is('dar nesiųsta', api.sent.length, 0);
            api.answer = 422;
            await page.click('#save-password');
            await until(page, '[data-share-error="password"]', 'Įrašyk slaptažodį.');
            is('laukelis pažymėtas', await page.$eval('[name="password"]', (el) => el.getAttribute('aria-invalid')), 'true');
            is('pasirinkimas lieka', await picked(page), 'password');
            is('nėra „išsaugota“', await text(page, '[data-share-said]'), '');
            is('prieiga ta pati', await text(page, '[data-share-row="access"] dd'), 'Uždaryta');
            api.answer = null;
            await page.type('[name="password"]', 'vestuves-2027');
            await page.keyboard.press('Enter');
            await until(page, '[data-share-said]', 'Išsaugota.');
            is('laukelis išvalytas', await value(page, '[name="password"]'), '');
            is('nustatytas', await page.$eval('[data-share-kept="password"]', (el) => el.hidden), false);
        });

        for (const [answer, message] of [['drop', 'Nepavyko.'], [419, 'Puslapis paseno.']]) {
            await run(`${answer}: grįžta ankstesnės reikšmės ir pasakoma kodėl`, {}, async (page, is) => {
                api.answer = answer;
                await page.click('[value="open"]');
                await until(page, errorOf('access'), message);
                is('režimas', await picked(page), 'closed');
                await page.click('[data-share-pin-switch]');
                await until(page, errorOf('pin'), message);
                is('PIN', `${await value(page, '[name="pin"]')}|${await page.$eval('[data-share-pin-switch]', (el) => el.checked)}`, '|false');
                await page.select('[name="ask"]', 'download');
                await until(page, errorOf('ask'), message);
                is('klausimas', await value(page, '[name="ask"]'), 'entry');
                is('puslapis', await page.evaluate(() => [...document.querySelectorAll('[data-share-head], dd')].map((el) => el.textContent).join(' | ')), '2027-01-01 · Uždaryta · Juodraštis | Uždaryta | Išjungtas | Atidarius');
            });
        }

        await run('PIN jungiklis: atsitiktiniai keturi skaitmenys, įrašytas savas, išjungimas', { width: 390 }, async (page, is) => {
            await page.click('[data-share-pin-switch]');
            await until(page, '[data-share-said]', 'Išsaugota.');
            const first = await value(page, '[name="pin"]');
            is('keturi skaitmenys', /^\d{4}$/.test(first), true);
            is('išsiųsta', `${api.sent[0].fields.action} ${api.sent[0].fields.pin === first}`, 'save true');
            is('puslapyje', await text(page, '[data-share-row="pin"] dd'), first);
            await page.$eval('[name="pin"]', (el) => el.select());
            await page.type('[name="pin"]', '2027');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.querySelector('[data-share-row="pin"] dd').textContent === '2027', { timeout: 3000 });
            await settle();
            is('Enter – viena užklausa', api.sent.length, 2);
            await page.click('[data-share-pin-switch]');
            await page.waitForFunction(() => document.querySelector('[data-share-row="pin"] dd').textContent === 'Išjungtas', { timeout: 3000 });
            is('išjungta', `${api.sent.at(-1).fields.action} ${await value(page, '[name="pin"]')}`, 'off ');
        });

        await run('rodyklės režimo nekeičia – tik pasirenka; saugo Enter ar mygtukas', {}, async (page, is) => {
            await page.focus('[value="closed"]');
            await page.keyboard.press('ArrowRight');
            await settle();
            is('pasirinkta', await picked(page), 'open');
            is('nieko nesiųsta', api.sent.length, 0);
            is('mygtukas', await hidden(page, '[data-share-apply]'), false);
            await page.keyboard.press('Enter');
            await until(page, '[data-share-said]', 'Išsaugota.');
            is('išsiųsta', api.sent.map((r) => r.fields.mode).join(), 'open');
            is('mygtuko nebėra', await hidden(page, '[data-share-apply]'), true);
        });

        await run('atsakymas nepaliečia kitos formos, kurią žmogus jau pildo', {}, async (page, is) => {
            api.delay = 400;
            await page.click('[data-share-pin-switch]');
            await page.click('[value="password"]');
            await page.type('[name="password"]', 'puse-zodz');
            await until(page, '[data-share-said]', 'Išsaugota.');
            is('režimas', await picked(page), 'password');
            is('įrašyta', await value(page, '[name="password"]'), 'puse-zodz');
        });

        await run('uždarius langą neišsaugota dingsta, Esc PIN neįrašo', {}, async (page, is) => {
            await page.click('[value="password"]');
            await page.type('[name="password"]', 'neissaugota');
            await page.keyboard.press('Escape');
            await page.click('#open');
            is('režimas', await picked(page), 'closed');
            is('laukelis', await value(page, '[name="password"]'), '');
            await page.click('[data-share-pin-switch]');
            await until(page, '[data-share-said]', 'Išsaugota.');
            const kept = await value(page, '[name="pin"]');
            await page.$eval('[name="pin"]', (el) => el.select());
            await page.type('[name="pin"]', '1111');
            await page.keyboard.press('Escape');
            await settle();
            is('viena PIN užklausa', api.sent.length, 1);
            await page.click('#open');
            is('PIN tas pats', await value(page, '[name="pin"]'), kept);
        });

        await run('įrašius PIN ir paspaudus režimą paspaudimas nepradingsta', {}, async (page, is) => {
            await page.click('[data-share-pin-switch]');
            await until(page, '[data-share-said]', 'Išsaugota.');
            await page.$eval('[name="pin"]', (el) => el.select());
            await page.type('[name="pin"]', '2027');
            await page.click('[value="open"]');
            await page.waitForFunction(() => document.querySelector('[data-share-row="access"] dd').textContent === 'Atvira', { timeout: 3000 });
            is('išsiųsta', api.sent.map((r) => r.url).join(), '/pin,/access');
        });

        await run('pavykus sena klaida dingsta, o uždarius galeriją dingsta „kaip svečias“', {}, async (page, is) => {
            api.answer = 'drop';
            await page.click('[value="open"]');
            await until(page, errorOf('access'), 'Nepavyko.');
            api.answer = null;
            await page.click('[value="open"]');
            await until(page, '[data-share-said]', 'Išsaugota.');
            is('klaidos nebėra', await text(page, errorOf('access')), '');
            is('„kaip svečias“', await hidden(page, '#as-guest'), false);
            await page.click('[value="closed"]');
            await page.waitForFunction(() => document.querySelector('#as-guest').hidden, { timeout: 3000 });
        });

        await run('nuorodos kopijavimas; atsisakius tekstas lieka pažymėtas', {}, async (page, is) => {
            await page.click('#copy');
            await until(page, '[data-share-said]', 'Nukopijuota.');
            is('nukopijuota', await page.evaluate(() => window.written), 'https://ftd.example.test/jonas/rasa');
            await page.evaluate(() => { window.refuse = true; });
            await page.click('#copy');
            await until(page, '[data-share-said]', 'Nukopijuok pats.');
            is('pažymėta', await page.evaluate(() => document.activeElement.value.slice(document.activeElement.selectionStart, document.activeElement.selectionEnd)), 'https://ftd.example.test/jonas/rasa');
        });
    } finally {
        server.close();
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await shareChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
