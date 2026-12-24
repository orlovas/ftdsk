/*
 * Fotografo albumo ekrano (public/js/album.js, album-select.js, album.css, ftdsk.css) patikra tikroje naršyklėje su CSP:
 * plytelių dydis, failų vardai, suskleista kolona, kopijavimas, neveikianti saugykla, be JS, telefono vertikali eilutė,
 * žymėjimas pele ir klaviatūra.
 * Žymėjimas atkartoja resources/views/app/photos.blade.php; kad šablonas turi tuos pačius data-album-* kabliukus,
 * tikrina AlbumScreenTest.
 *
 *   CHROME=/kelias/iki/chrome node album.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = Object.fromEntries(['js/album.js', 'js/album-select.js', 'css/album.css', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

// Eina iškart po album.js: ką matytų naršyklė, prieš piešdama pirmą kadrą.
const PROBE_JS = "const r = document.documentElement; window.early = [!!document.body, r.style.getPropertyValue('--album-row-chosen'), r.hasAttribute('data-album-no-files'), r.hasAttribute('data-album-collapsed')].join(' ');";

const tiles = Array.from({ length: 12 }, (_, i) => `<li class="grid__item" style="--ratio: 1.5"><label class="album__tile"><span class="pick album__frame">
    <i class="grid__ratio"></i><img class="grid__image" alt=""><input type="checkbox" name="photos[]" value="${i}"></span><span class="album__file">IMG_${i}.jpg</span></label></li>`).join('');

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><link rel="stylesheet" href="/css/album.css"><script src="/js/album.js"></script><script src="/probe.js"></script></head>
<body><main class="page page--album">
<div class="album__head"><input type="hidden" id="album-url" value="https://ftd.example.test/jonas/rasa">
    <button class="button album__wide" type="button" data-album-js data-album-copy="album-url" data-done="Nuoroda nukopijuota.">Kopijuoti nuorodą</button></div>
<div class="album__body">
<nav class="album__sections">${['Visos', 'Ceremonija', 'Vakarėlis', 'Portretai', 'ona@example.test'].map((name, i) => `<a class="album__section" href="#"${i === 4 ? ' aria-current="page"' : ''}>${name}</a>`).join('')}</nav>
<div class="album__main"><div class="album__tools">
    <button class="link link--button" type="button" data-album-js data-album-copy="album-file-names" data-done="Failų vardai nukopijuoti.">Kopijuoti failų vardus</button>
    <details class="album__names" data-album-nojs><summary class="link">Failų vardai</summary><p class="small" id="album-file-names">IMG_1.jpg, IMG_2.jpg</p></details>
    <div class="album__controls album__wide" data-album-js><label class="album__control"><input type="checkbox" data-album-files checked> Failų vardai</label>
        <label class="album__control">Dydis <input class="album__size" type="range" min="84" max="260" value="132" data-album-size></label></div></div>
<div class="album__scroll"><form style="--album-row: 132px; --album-row-phone: 92px"><ul class="grid">${tiles}</ul></form></div></div>
<aside class="album__settings"><div class="album__settings-head"><h2 class="album__settings-title" id="album-settings">Nustatymai</h2>
    <button class="link link--button album__toggle album__wide" type="button" aria-labelledby="album-settings" data-album-js data-album-toggle></button></div>
    <dl class="album__rows"><div class="album__row"><dt>Prieiga</dt><dd>Atvira</dd></div></dl></aside></div>
<div class="album__notice" role="status" data-album-notice data-idle data-seconds="1" data-manual="Nukopijuok pats."><span data-album-said></span>
    <button class="link link--button" type="button" data-album-action hidden></button><textarea class="field stack__field stack__field--text" rows="4" readonly aria-label="Tekstas" hidden></textarea></div>
</main></body></html>`;

// Žymėjimo ekranas: n plytelių, pirma pusė be skyriaus, antra – skyriuje „Ceremonija“.
function selectPage(n) {
    const item = (i) => `<li class="grid__item" style="--ratio: 1.5"><label class="album__tile"><span class="pick album__frame"><i class="grid__ratio"></i><img class="grid__image" alt=""><input type="checkbox" name="photos[]" value="p${i}"></span><span class="album__file">IMG_${i}.jpg</span></label></li>`;
    const all = Array.from({ length: n }, (_, i) => item(i));
    const half = Math.ceil(n / 2);

    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><link rel="stylesheet" href="/css/album.css"><script src="/js/album.js"></script><script src="/js/album-select.js" defer></script></head>
<body><main class="page page--album"><div class="album__body">
<nav class="album__sections"><a class="album__section" href="#">Visos <span>${n}</span></a><a class="album__section" href="#">Ceremonija <span>${n - half}</span></a></nav>
<div class="album__main">
<div class="album__bar"><div class="album__tools album__selection" data-album-selection data-count="Pažymėta: :count" hidden><span class="album__heading" data-album-count role="status"></span>
    <button class="link link--button album__clear" type="button" data-album-clear>Nuimti žymėjimą</button></div>
<div class="album__tools"><h2 class="album__heading">Pažymėjo labai.ilgas.svecio.adresas.kuris.netelpa@example.test</h2><button class="link link--button" type="button">Kopijuoti failų vardus</button><div class="album__controls">${'<label class="album__control">Dydis <input class="album__size" type="range"></label>'.repeat(3)}</div></div></div>
<div class="album__scroll"><form method="post" action="/delete" data-album-grid data-corner="38" style="--album-row: 132px; --album-row-phone: 92px">
    <ul class="grid album__loose">${all.slice(0, half).join('')}</ul><h3 class="album__group">Ceremonija <span>${n - half}</span></h3><ul class="grid">${all.slice(half).join('')}</ul>
    <div class="album__delete"><label><input type="checkbox" name="confirm" value="1"> Suprantu</label><button class="button button--outline">Ištrinti pažymėtas</button></div>
</form></div></div></div>
<div class="album__notice" role="status" data-album-notice data-idle data-seconds="1" data-manual="Nukopijuok pats."><span data-album-said></span>
    <button class="link link--button" type="button" data-album-action hidden></button><textarea class="field stack__field" rows="4" readonly aria-label="Tekstas" hidden></textarea></div>
</main></body></html>`;
}

const state = () => {
    const visible = (selector) => document.querySelector(selector).getClientRects().length > 0;
    const notice = document.querySelector('[data-album-notice]');

    return {
        row: Math.round(parseFloat(getComputedStyle(document.querySelector('.grid')).getPropertyValue('--grid-row'))),
        names: getComputedStyle(document.querySelector('.album__file')).position !== 'absolute',
        panel: Math.round(document.querySelector('.album__settings').getBoundingClientRect().width),
        rows: visible('.album__rows'),
        notice: notice.hasAttribute('data-idle') ? null : notice.querySelector('[data-album-said]').textContent,
        copy: visible('[data-album-copy="album-url"]'),
    };
};

export async function albumChecks(browser) {
    let failed = 0;

    const server = http.createServer((request, response) => {
        const { pathname, searchParams } = new URL(request.url, 'http://test');
        const body = pathname === '/' ? HTML : pathname === '/select' ? selectPage(Number(searchParams.get('n') || 12))
            : pathname === '/probe.js' ? PROBE_JS : FILES[pathname];
        response.writeHead(body === undefined ? 404 : 200, {
            'Content-Type': pathname.endsWith('.css') ? 'text/css' : pathname.endsWith('.js') ? 'text/javascript' : 'text/html; charset=utf-8',
            'Content-Security-Policy': CSP,
        });
        response.end(body ?? '');
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;

    async function run(name, { width = 1440, js = true, broken = false, saved = null, path: at = '', touch = false }, check) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => { if (message.text().includes('Content Security Policy')) problems.push(message.text()); });
        try {
            await page.setViewport({ width, height: 800, hasTouch: touch, isMobile: touch });
            await page.setJavaScriptEnabled(js);
            if (broken) await page.evaluateOnNewDocument(() => Object.defineProperty(window, 'localStorage', { get() { throw new Error('uždrausta'); } }));
            if (saved) await page.evaluateOnNewDocument((values) => Object.entries(values).forEach(([key, value]) => window.localStorage.setItem(key, value)), saved);
            // Iškarpinė: įsimena, kas įrašyta, arba atsisako.
            await page.evaluateOnNewDocument(() => Object.defineProperty(navigator, 'clipboard', { value: {
                writeText(text) { if (window.refuse) return Promise.reject(new Error('ne')); window.written = text; return Promise.resolve(); },
            } }));
            await page.goto(address + at, { waitUntil: 'load' });
            await check(page, problems);
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  albumas: ${name}${problems.slice(0, 3).map((p) => `\n      ${p}`).join('')}`);
    }

    const expect = async (page, problems, step, wanted) => {
        const now = await page.evaluate(state);
        for (const [key, value] of Object.entries(wanted)) {
            if (now[key] !== value) problems.push(`${step}: ${key} = ${now[key]}, laukta ${value}`);
        }
    };
    const resize = (page, value) => page.$eval('[data-album-size]', (el, next) => { el.value = next; el.dispatchEvent(new Event('input', { bubbles: true })); }, value);
    const choose = async (page) => {
        await resize(page, 240);
        await page.click('[data-album-files]');
        await page.click('[data-album-toggle]');
    };
    const chosen = { row: 240, names: false, panel: 48, rows: false };

    try {
        await run('dydis, vardai ir kolona keičiasi ir įsimenami iki pirmo piešimo', {}, async (page, problems) => {
            await expect(page, problems, 'pradžia', { row: 132, names: true, panel: 288, rows: true, copy: true });
            await choose(page);
            await expect(page, problems, 'pakeitus', chosen);
            await page.reload({ waitUntil: 'load' });
            await expect(page, problems, 'perkrovus', chosen);
            const early = await page.evaluate(() => window.early);
            if (early !== 'false 240px true true') problems.push(`prieš piešimą: ${early}`);
            const expanded = await page.$eval('[data-album-toggle]', (el) => el.getAttribute('aria-expanded'));
            if (expanded !== 'false') problems.push(`aria-expanded = ${expanded}`);
        });

        await run('įsimintas dydis už ribų įspraudžiamas', { saved: { 'ftdsk-album-row': '999' } }, async (page, problems) => {
            await expect(page, problems, 'pradžia', { row: 260 });
        });

        await run('be saugyklos viskas veikia iki išėjimo', { broken: true }, async (page, problems) => {
            await choose(page);
            await expect(page, problems, 'pakeitus', chosen);
        });

        await run('kopijavimas: pavyko, o atsisakius tekstas lieka pažymėtas', {}, async (page, problems) => {
            await page.click('[data-album-copy="album-url"]');
            await expect(page, problems, 'nukopijavus', { notice: 'Nuoroda nukopijuota.' });
            await page.click('[data-album-copy="album-file-names"]');
            const written = await page.evaluate(() => window.written);
            if (written !== 'IMG_1.jpg, IMG_2.jpg') problems.push(`nukopijuota: ${written}`);
            await page.waitForFunction(() => document.querySelector('[data-album-notice]').hasAttribute('data-idle'), { timeout: 3000 });

            await page.evaluate(() => { window.refuse = true; });
            await page.click('[data-album-copy="album-url"]');
            await expect(page, problems, 'atsisakius', { notice: 'Nukopijuok pats.' });
            const selected = await page.evaluate(() => document.activeElement.value.slice(document.activeElement.selectionStart, document.activeElement.selectionEnd));
            if (selected !== 'https://ftd.example.test/jonas/rasa') problems.push(`pažymėta: ${selected}`);
            const height = await page.$eval('[data-album-notice] textarea', (el) => el.getBoundingClientRect().height);
            if (height > 130) problems.push(`laukas ${Math.round(height)} px aukščio`);
            // Paspaudus patį pranešimą tekstas lieka, paspaudus šalia – dingsta.
            await page.click('[data-album-said]');
            await expect(page, problems, 'paspaudus pranešimą', { notice: 'Nukopijuok pats.' });
            await page.click('.album__sections');
            await expect(page, problems, 'paspaudus šalia', { notice: null });
            await page.click('[data-album-copy="album-url"]');
            await page.keyboard.press('Escape');
            await expect(page, problems, 'Esc', { notice: null });
        });

        await run('be JS mygtukų nėra, o vardus galima išskleisti', { js: false }, async (page, problems) => {
            await expect(page, problems, 'be JS', { row: 132, copy: false, notice: null, panel: 288 });
                const shown = await page.evaluate(() => ['.album__controls', '.album__toggle', '.album__names'].map((s) => document.querySelector(s).getClientRects().length > 0).join(' '));
            if (shown !== 'false false true') problems.push(`matoma: ${shown}`);
        });

        await run('telefone pasirinktas skirtukas matomas, o sutraukimas negalioja', { width: 360, saved: { 'ftdsk-album-panel': 'collapsed' } }, async (page, problems) => {
            await expect(page, problems, 'telefonas', { panel: 360, rows: true, names: false });
            const [left, right] = await page.$eval('[aria-current="page"]', (el) => [el.getBoundingClientRect().left, el.getBoundingClientRect().right]);
            if (left < 0 || right > 360) problems.push(`skirtukas ${Math.round(left)}–${Math.round(right)}`);
        });
        const picked = (page) => page.$$eval('input[name="photos[]"]:checked', (boxes) => boxes.map((b) => b.value).join(' '));
        const is = (problems, step, now, wanted) => { if (now !== wanted) problems.push(`${step}: ${now}, laukta ${wanted}`); };
        const frame = (page, i) => page.$eval(`input[value="p${i}"]`, (el) => { const r = el.parentElement.getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height }; });
        // Paspaudimas plytelės viduryje arba nurodytoje vietoje nuo kairio viršaus, su klavišu.
        async function tap(page, i, { key = null, at = null } = {}) {
            const box = await frame(page, i);
            if (key) await page.keyboard.down(key);
            await page.mouse.click(box.x + (at ?? box.w / 2), box.y + (at ?? box.h / 2));
            if (key) await page.keyboard.up(key);
        }
        const press = async (page, key, modifier = null) => {
            if (modifier) await page.keyboard.down(modifier);
            await page.keyboard.press(key);
            if (modifier) await page.keyboard.up(modifier);
        };
        const text = (page, selector) => page.$eval(selector, (el) => (el.hidden ? null : el.textContent));
        const all = Array.from({ length: 12 }, (_, i) => `p${i}`).join(' ');

        await run('pelė: vienas, kampas, Cmd ir Ctrl, Shift', { path: 'select' }, async (page, problems) => {
            await tap(page, 1);
            is(problems, 'paspaudus', await picked(page), 'p1');
            is(problems, 'juosta', await text(page, '[data-album-count]'), 'Pažymėta: 1');
            await tap(page, 1);
            is(problems, 'dar kartą', await picked(page), '');
            await tap(page, 1);
            await tap(page, 3, { at: 16 }); // ant varnelio
            await tap(page, 5, { at: 34 }); // šalia varnelio, bet kampe
            is(problems, 'kampas', await picked(page), 'p1 p3 p5');
            await tap(page, 3, { key: 'Meta' });
            await tap(page, 2, { key: 'Control' });
            is(problems, 'Cmd ir Ctrl', await picked(page), 'p1 p2 p5');
            await tap(page, 8, { key: 'Shift' });
            is(problems, 'Shift', await picked(page), 'p2 p3 p4 p5 p6 p7 p8');
            await tap(page, 4);
            is(problems, 'vėl vienas', await picked(page), 'p4');
            await page.click('[data-album-clear]');
            is(problems, 'nuėmus', await picked(page), '');
            is(problems, 'juostos nėra', await page.$eval('[data-album-selection]', (el) => el.hidden), true);
        });

        // 20 plytelių, 1440 px: kiekvienoje dalyje po dvi eiles po penkias.
        await run('klaviatūra: viskas, Esc, rodyklės, Enter', { path: 'select?n=20' }, async (page, problems) => {
            const twenty = Array.from({ length: 20 }, (_, i) => `p${i}`).join(' ');
            await tap(page, 0);
            await press(page, 'KeyA', 'Control');
            is(problems, 'Ctrl+A', await picked(page), twenty);
            await press(page, 'Escape');
            is(problems, 'Esc', await picked(page), '');
            await press(page, 'KeyA', 'Meta');
            is(problems, 'Cmd+A', await picked(page), twenty);
            await tap(page, 1);
            await press(page, 'ArrowRight');
            is(problems, 'dešinėn', await picked(page), 'p2');
            await press(page, 'ArrowDown');
            is(problems, 'žemyn', await picked(page), 'p7');
            await press(page, 'ArrowDown');
            is(problems, 'per antraštę', await picked(page), 'p12');
            await press(page, 'ArrowUp');
            is(problems, 'aukštyn', await picked(page), 'p7');
            await press(page, 'ArrowLeft');
            is(problems, 'kairėn', await picked(page), 'p6');
            await press(page, 'Enter');
            is(problems, 'Enter nuima', await picked(page), '');
        });

        await run('juosta nepajudina tinklelio, o fokusas lieka jame', { path: 'select' }, async (page, problems) => {
            const top = () => frame(page, 0).then((box) => Math.round(box.y));
            const before = await top();
            const rows = await page.$eval('.album__tools:not(.album__selection)', (el) => el.getBoundingClientRect().height);
            if (rows < 60) problems.push(`įrankių eilutė turėjo būti dviejų eilių, o yra ${rows} px`);
            await tap(page, 1);
            is(problems, 'tinklelis', await top(), before);
            await page.focus('[data-album-clear]');
            await page.keyboard.press('Enter');
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.value), 'p1');
            is(problems, 'nuimta', await picked(page), '');
        });

        await run('rodyklės su klavišais lieka naršyklei', { path: 'select' }, async (page, problems) => {
            await tap(page, 2);
            const taken = await page.evaluate(() => ['altKey', 'ctrlKey', 'metaKey', 'shiftKey'].map((key) => {
                const event = new KeyboardEvent('keydown', { key: 'ArrowLeft', [key]: true, bubbles: true, cancelable: true });
                document.activeElement.dispatchEvent(event);
                return event.defaultPrevented;
            }).join(' '));
            is(problems, 'perimta', taken, 'false false false false');
            is(problems, 'žymėjimas', await picked(page), 'p2');
            // Rusiška klaviatūra: tas pats klavišas duoda „ф“.
            await page.evaluate(() => document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'ф', code: 'KeyA', ctrlKey: true, bubbles: true, cancelable: true })));
            is(problems, 'Ctrl+ф', (await picked(page)).split(' ').length, 12);
        });

        await run('liečiamame plačiame ekrane – įprasti varneliai', { path: 'select', width: 1180, touch: true }, async (page, problems) => {
            await tap(page, 0);
            await tap(page, 3);
            is(problems, 'pažymėta', await picked(page), 'p0 p3');
            const seen = await page.evaluate(() => [getComputedStyle(document.querySelector('input[value="p5"]')).opacity, document.querySelector('[data-album-selection]').hidden].join(' '));
            is(problems, 'varnelis ir juosta', seen, '1 true');
        });

        await run('telefone – įprasti varneliai ir forma su patvirtinimu', { path: 'select', width: 390 }, async (page, problems) => {
            await page.click('.album__tile');
            is(problems, 'pažymėta', await picked(page), 'p0');
            const [bar, form] = await page.evaluate(() => ['[data-album-selection]', '.album__delete'].map((s) => document.querySelector(s).getClientRects().length > 0));
            is(problems, 'juosta', bar, false);
            is(problems, 'forma', form, true);
        });

        await run('800 nuotraukų: pažymėti viską ir nuimti', { path: 'select?n=800' }, async (page, problems) => {
            await tap(page, 0);
            const start = Date.now();
            await press(page, 'KeyA', 'Control');
            is(problems, 'juosta', await text(page, '[data-album-count]'), 'Pažymėta: 800');
            await press(page, 'Escape');
            is(problems, 'nuėmus', await picked(page), '');
            const took = Date.now() - start;
            if (took > 3000) problems.push(`truko ${took} ms`);
            else console.log(`      800 nuotraukų: ${took} ms`);
        });
    } finally {
        server.closeAllConnections();
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await albumChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
