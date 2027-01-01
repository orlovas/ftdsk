/*
 * Kabineto viršutinė eilutė (paskyros meniu, albumo pasirinkimas; public/js/menu.js, popover.js, album-picker.js,
 * theme.js) ir albumų sąrašas siaurame ekrane tikroje naršyklėje su CSP.
 * Žymėjimas atkartoja app/_nav.blade.php ir app/albums.blade.php; kad šablonuose yra tos pačios klasės,
 * tikrina CabinetHeaderTest (eilutė) ir CabinetPhoneListTest (sąrašas).
 *
 *   CHROME=/kelias/iki/chrome node menu.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = Object.fromEntries(['js/theme.js', 'js/menu.js', 'js/popover.js', 'js/album-picker.js', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";

const row = (title) => `<tr>
    <td class="table__cover"><div class="cover-placeholder"></div></td>
    <td class="table__name"><a class="table__title" href="/album">${title}</a> <a class="link small table__add" href="/add">Pridėti nuotraukų</a></td>
    <td class="table__date muted">2026-09-12</td>
    <td class="table__count"><span class="table__wide">214</span><span class="table__narrow">214 nuotraukų</span></td>
    <td class="table__state">Keliama <span class="muted small">Paskelbta</span><div class="meter table__progress"><div class="meter__fill" style="width: 56%"></div></div></td>
    <td class="table__access"><a class="link" href="/access">Open</a></td></tr>`;

const item = (label, attributes = '') => `<a class="ghost" role="menuitem" href="/x" ${attributes}>${label}</a>`;
const album = (name, current = '') => `<a class="picker__row" href="/album" data-album-row="${name}" ${current}><span class="picker__cover" aria-hidden="true"></span><span class="picker__text"><span class="picker__name">${name}</span><span class="picker__state">Paskelbta</span></span></a>`;
const LONG = 'Šeimos sesija Vingio parke su seneliais ir visa gimine';

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<script src="/js/theme.js"></script><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
<header class="bar bar--cabinet"><a class="bar__brand" href="/">ftdsk</a><nav class="bar__nav"><script src="/js/menu.js"></script><script src="/js/popover.js" defer></script>
<div class="bar__crumbs"><a class="ghost bar__crumb" href="/x">Albumai</a><span class="bar__slash" aria-hidden="true">/</span>
<a class="ghost bar__album" href="/list" data-pop-open="album-picker" aria-haspopup="dialog" aria-expanded="false"><span class="bar__title">${LONG}</span></a>
<div class="pop pop--albums" id="album-picker" popover="manual" role="dialog" aria-label="Pasirinkti albumą" tabindex="-1">
<label class="picker__search"><input type="search" data-album-search data-pop-focus aria-label="Ieškoti albumo"></label>
<div class="picker__list">${album(LONG, 'aria-current="true"')}${album('Eglė ir Tomas')}<p class="picker__none" data-album-none hidden>Tokio albumo nėra.</p></div></div>
<script src="/js/album-picker.js" defer></script></div>
<button class="bar__account" type="button" data-pop-open="account-menu" aria-haspopup="menu" aria-expanded="false" aria-label="Paskyra"><span class="bar__initials">TF</span></button>
<div class="pop pop--menu bar__menu" id="account-menu" popover="manual" role="menu" aria-label="Paskyra" tabindex="-1" data-pop-end>
<div class="pop__head"><span class="pop__title" aria-hidden="true">Paskyra</span><button class="ghost" type="button" role="menuitem" data-pop-close>Uždaryti</button></div>
${['Profilis', 'Tarifas', 'Lightroom', 'Įrenginiai', 'Šiukšlinė'].map((name) => item(name)).join('')}<div class="pop__sep" role="separator"></div>
<button class="ghost" type="button" role="menuitemcheckbox" aria-checked="false" data-theme-toggle hidden>Tamsi tema</button>
<form method="POST" action="/revoke"><button class="ghost" type="submit" role="menuitem">Atsijungti</button></form></div></nav></header>
<main class="page page--albums"><div class="split split--center albums__head"><h1 class="title">Albumai</h1><a class="button" href="/new">Naujas albumas</a></div>
<div class="table-scroll"><table class="table table--albums"><thead><tr><th>Viršelis</th><th>Pavadinimas</th><th>Data</th><th>Nuotraukos</th><th>Būsena</th><th>Prieiga</th></tr></thead>
<tbody>${row('Eglė ir Tomas')}${row('Šeimos sesija Vingio parke su seneliais ir visa gimine')}</tbody></table></div></main></body></html>`;

export async function menuChecks(browser) {
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, 'http://x').pathname;
        const type = url.endsWith('.js') ? 'text/javascript' : url.endsWith('.css') ? 'text/css' : 'text/html';
        response.writeHead(200, { 'Content-Type': type + '; charset=utf-8', 'Content-Security-Policy': CSP });
        response.end(url === '/revoke' ? `<!doctype html><title>${request.method}</title>` : FILES[url] ?? HTML);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;
    let failed = 0;

    async function run(name, { width = 390, js = true }, check) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => { if (message.text().includes('Content Security Policy')) problems.push(message.text()); });
        try {
            await page.setViewport({ width, height: 800 });
            await page.setJavaScriptEnabled(js);
            // Judesys (.pop animacija) iškraipytų matmenis.
            await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
            await page.goto(address, { waitUntil: 'load' });
            await check(page, (step, got, wanted) => { if (got !== wanted) problems.push(`${step}: ${got}, laukta ${wanted}`); });
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  meniu: ${name}`);
        problems.forEach((problem) => console.log('      ' + problem));
        failed += problems.length === 0 ? 0 : 1;
    }

    // Kas matoma: paskyros mygtukas, meniu eilutė, lentelės antraštė.
    const shown = (page) => page.evaluate(() => ['.bar__account', '.bar__menu [role="menuitem"]:not([data-pop-close])', 'thead'].map((q) => document.querySelector(q).getClientRects().length > 0).join(' '));
    const focus = (page) => page.evaluate(() => document.activeElement.getAttribute('aria-label') || document.activeElement.textContent.trim());

    try {
        await run('telefone: paskyros mygtukas atidaro lapą iš apačios, tema keičiama neuždarant, Esc grąžina fokusą', {}, async (page, is) => {
            is('pradžia', await shown(page), 'true false false');
            await page.click('.bar__account');
            is('atidarytas', await shown(page), 'true true false');
            const sheet = await page.$eval('#account-menu', (el) => { const r = el.getBoundingClientRect(); return `${Math.round(r.width)} ${Math.round(r.bottom)}`; });
            is('per visą plotį prie apačios', sheet, '390 800');
            is('eilučių mažesnių nei 44 px', await page.$$eval('#account-menu .ghost:not([hidden])', (all) => all.filter((el) => el.getBoundingClientRect().height < 44).length), 0);
            const theme = () => page.evaluate(() => `${document.documentElement.dataset.theme} ${document.querySelector('[data-theme-toggle]').getAttribute('aria-checked')}`);
            is('tema', await theme(), 'light false');
            await page.click('[data-theme-toggle]');
            is('tamsi', await theme(), 'dark true');
            is('meniu liko', await shown(page), 'true true false');
            await page.keyboard.press('Escape');
            is('po Esc', await shown(page), 'true false false');
            is('fokusas', await focus(page), 'Paskyra');
        });

        await run('lape „Uždaryti“ pasiekiamas klaviatūra, o fokusas prasideda nuo pirmos eilutės', {}, async (page, is) => {
            await page.focus('.bar__account');
            await page.keyboard.press('Enter');
            is('pirmas', await focus(page), 'Profilis');
            await page.keyboard.press('ArrowUp');
            is('aukštyn', await focus(page), 'Uždaryti');
            await page.keyboard.press('Enter');
            is('uždaryta', await shown(page), 'true false false');
            is('fokusas', await focus(page), 'Paskyra');
        });

        await run('atsijungimas iš meniu išsiunčia formą POST', {}, async (page, is) => {
            await page.click('.bar__account');
            await Promise.all([page.waitForNavigation(), page.click('form [role="menuitem"]')]);
            is('metodas', await page.title(), 'POST');
        });

        await run('be JavaScript nuorodos matomos eilute, paskyros mygtuko nėra, pavadinimas veda į sąrašą', { js: false }, async (page, is) => {
            is('matoma', await shown(page), 'false true false');
            is('plotis', await page.evaluate(() => document.documentElement.scrollWidth), 390);
            const order = await page.evaluate(() => {
                const box = (q) => document.querySelector(q).getBoundingClientRect();

                return [box('.bar__brand').top < 20, box('.bar__crumbs').top < 20, box('.bar__menu').top >= box('.bar__crumbs').bottom, box('.bar__menu').left < 20].join(' ');
            });
            is('ženklas ir pavadinimas viršuje, meniu po jais', order, 'true true true true');
            await Promise.all([page.waitForNavigation(), page.click('.bar__album')]);
            is('adresas', page.url().endsWith('/list'), true);
        });

        await run('320 px: ilgas pavadinimas trumpinamas, eilutė viena ir telpa', { width: 320 }, async (page, is) => {
            is('plotis', await page.evaluate(() => document.documentElement.scrollWidth), 320);
            is('eilutės aukštis', await page.$eval('.bar', (el) => Math.round(el.getBoundingClientRect().height)), 64);
            is('mažesni nei 44 px', await page.$$eval('.bar__crumbs > .ghost, .bar__account', (all) => all.filter((el) => el.getBoundingClientRect().height < 44).length), 0);
        });

        await run('albumo pasirinkimas: paieška be diakritikos, „nėra“, Enter atidaro pirmą rastą', { width: 1440 }, async (page, is) => {
            await page.click('.bar__album');
            is('adresas nepasikeitė', page.url(), address);
            is('plotis', await page.$eval('#album-picker', (el) => el.getBoundingClientRect().width), 340);
            is('fokusas paieškoje', await focus(page), 'Ieškoti albumo');
            const visible = () => page.$$eval('.picker__row, .picker__none', (all) => all.filter((el) => el.getClientRects().length > 0).map((el) => el.textContent.replace('Paskelbta', '').trim()).join(' | '));
            await page.keyboard.type('egle');
            is('rasta', await visible(), 'Eglė ir Tomas');
            await page.keyboard.type('x');
            is('nerasta', await visible(), 'Tokio albumo nėra.');
            await page.keyboard.press('Backspace');
            await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
            is('Enter', page.url().endsWith('/album'), true);
        });

        await run('kompiuteryje: 48 px eilutė, meniu prie mygtuko dešinės, lentelė be telefono užrašų', { width: 1000 }, async (page, is) => {
            is('matoma', await shown(page), 'true false true');
            is('eilutė', await page.$eval('.bar', (el) => Math.round(el.getBoundingClientRect().height)), 48);
            const hidden = await page.evaluate(() => ['.table__narrow', '.table__progress'].map((q) => document.querySelector(q).getClientRects().length).join(' '));
            is('telefono dalys', hidden, '0 0');
            await page.click('.bar__account');
            const edges = await page.evaluate(() => Math.round(document.querySelector('.bar__account').getBoundingClientRect().right - document.querySelector('#account-menu').getBoundingClientRect().right));
            is('dešinės sutampa', Math.abs(edges) <= 1, true);
        });

        for (const width of [320, 360, 390, 999]) {
            await run(`${width} px: kortelės telpa, „skaičius · data“, visa kortelė veda į albumą`, { width }, async (page, is) => {
                is('plotis', await page.evaluate(() => document.documentElement.scrollWidth), width);
                const look = await page.evaluate(() => {
                    const q = (s) => document.querySelector(s).getBoundingClientRect();
                    const cover = q('.cover-placeholder');
                    const count = q('.table__count');
                    const date = q('.table__date');

                    return {
                        cover: `${cover.width}×${cover.height}`,
                        order: count.top < date.top || (count.top === date.top && count.left < date.left),
                        tap: document.elementFromPoint(cover.left + 40, cover.top + 40).className,
                        add: document.elementFromPoint(q('.table__add').left + 5, q('.table__add').top + 20).className,
                        low: [...document.querySelectorAll('.table__add, .table__access .link, .bar__account')].filter((el) => Math.min(el.getBoundingClientRect().height, el.getBoundingClientRect().width) < 44).length,
                        // Tab tvarka ta pati, kaip matoma: „Pridėti“ kairiau arba aukščiau už prieigą.
                        tab: q('.table__add').top < q('.table__access .link').top || q('.table__add').left < q('.table__access .link').left,
                    };
                });
                is('viršelis', look.cover, '88×88');
                is('tvarka', look.order, true);
                is('paspaudus viršelį', look.tap, 'table__title');
                is('„Pridėti“ lieka savo', look.add, 'link small table__add');
                is('mažesni nei 44 px', look.low, 0);
                is('Tab tvarka', look.tab, true);
            });
        }
    } finally {
        server.closeAllConnections();
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await menuChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
