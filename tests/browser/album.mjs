/*
 * Fotografo albumo ekrano (public/js/album.js, album.css, ftdsk.css) patikra tikroje naršyklėje su CSP: plytelių
 * dydis, failų vardai, suskleista kolona, kopijavimas, neveikianti saugykla, be JS ir telefono vertikali eilutė.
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
const FILES = Object.fromEntries(['js/album.js', 'css/album.css', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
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
    <textarea class="field stack__field stack__field--text" rows="4" readonly aria-label="Tekstas" hidden></textarea></div>
</main></body></html>`;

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
        const { pathname } = new URL(request.url, 'http://test');
        const body = pathname === '/' ? HTML : pathname === '/probe.js' ? PROBE_JS : FILES[pathname];
        response.writeHead(body === undefined ? 404 : 200, {
            'Content-Type': pathname.endsWith('.css') ? 'text/css' : pathname.endsWith('.js') ? 'text/javascript' : 'text/html; charset=utf-8',
            'Content-Security-Policy': CSP,
        });
        response.end(body ?? '');
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;

    async function run(name, { width = 1440, js = true, broken = false, saved = null }, check) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => { if (message.text().includes('Content Security Policy')) problems.push(message.text()); });
        try {
            await page.setViewport({ width, height: 800 });
            await page.setJavaScriptEnabled(js);
            if (broken) await page.evaluateOnNewDocument(() => Object.defineProperty(window, 'localStorage', { get() { throw new Error('uždrausta'); } }));
            if (saved) await page.evaluateOnNewDocument((values) => Object.entries(values).forEach(([key, value]) => window.localStorage.setItem(key, value)), saved);
            // Iškarpinė: įsimena, kas įrašyta, arba atsisako.
            await page.evaluateOnNewDocument(() => Object.defineProperty(navigator, 'clipboard', { value: {
                writeText(text) { if (window.refuse) return Promise.reject(new Error('ne')); window.written = text; return Promise.resolve(); },
            } }));
            await page.goto(address, { waitUntil: 'load' });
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
