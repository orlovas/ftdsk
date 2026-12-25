/*
 * Kabineto meniu ir albumų sąrašas siaurame ekrane (public/js/menu.js, ftdsk.css) tikroje naršyklėje su CSP.
 * Žymėjimas atkartoja app/_nav.blade.php ir app/albums.blade.php; kad šablonuose yra tos pačios klasės,
 * tikrina CabinetPhoneListTest.
 *
 *   CHROME=/kelias/iki/chrome node menu.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = Object.fromEntries(['js/menu.js', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";

const row = (title) => `<tr>
    <td class="table__cover"><div class="cover-placeholder"></div></td>
    <td class="table__name"><a class="table__title" href="/album">${title}</a> <a class="link small table__add" href="/add">Pridėti nuotraukų</a></td>
    <td class="table__date muted">2026-09-12</td>
    <td class="table__count"><span class="table__wide">214</span><span class="table__narrow">214 nuotraukų</span></td>
    <td class="table__state">Keliama <span class="muted small">Paskelbta</span><div class="meter table__progress"><div class="meter__fill" style="width: 56%"></div></div></td>
    <td class="table__access"><a class="link" href="/access">Open</a></td></tr>`;

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"></head><body>
<header class="bar"><a class="bar__brand" href="/">ftdsk</a><nav class="bar__nav"><script src="/js/menu.js"></script>
<button class="button button--outline bar__toggle" type="button" aria-expanded="false" aria-controls="bar-links" data-menu-toggle data-open="Meniu" data-close="Uždaryti">Meniu</button>
<div class="bar__links" id="bar-links">${['Albumai', 'Šiukšlinė', 'Lightroom', 'Įrenginiai', 'Tarifas', 'Profilis'].map((name) => `<a class="link" href="/x">${name}</a>`).join('')}</div></nav></header>
<main class="page page--albums"><div class="split split--center albums__head"><h1 class="title">Albumai</h1><a class="button" href="/new">Naujas albumas</a></div>
<div class="table-scroll"><table class="table table--albums"><thead><tr><th>Viršelis</th><th>Pavadinimas</th><th>Data</th><th>Nuotraukos</th><th>Būsena</th><th>Prieiga</th></tr></thead>
<tbody>${row('Eglė ir Tomas')}${row('Šeimos sesija Vingio parke su seneliais ir visa gimine')}</tbody></table></div></main></body></html>`;

export async function menuChecks(browser) {
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, 'http://x').pathname;
        const type = url.endsWith('.js') ? 'text/javascript' : url.endsWith('.css') ? 'text/css' : 'text/html';
        response.writeHead(200, { 'Content-Type': type + '; charset=utf-8', 'Content-Security-Policy': CSP });
        response.end(FILES[url] ?? HTML);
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

    // Kas matoma: mygtukas, meniu nuorodos, lentelės antraštė.
    const shown = (page) => page.evaluate(() => ['.bar__toggle', '.bar__links .link', 'thead'].map((q) => document.querySelector(q).getClientRects().length > 0).join(' '));
    const button = (page) => page.$eval('[data-menu-toggle]', (el) => `${el.textContent} ${el.getAttribute('aria-expanded')}`);

    try {
        await run('telefone uždarytas, mygtukas atidaro, Esc uždaro ir grąžina fokusą', {}, async (page, is) => {
            is('pradžia', await shown(page), 'true false false');
            await page.click('[data-menu-toggle]');
            is('atidarytas', await shown(page), 'true true false');
            is('mygtukas', await button(page), 'Uždaryti true');
            const covered = await page.evaluate(() => document.elementFromPoint(200, 700).closest('.bar__links') !== null);
            is('uždengia puslapį', covered, true);
            is('po meniu slinkti nėra kur', await page.evaluate(() => document.documentElement.scrollHeight), 800);
            // Po šešių nuorodų fokusas nepatenka į uždengtą puslapį.
            for (let i = 0; i < 8; i++) await page.keyboard.press('Tab');
            is('fokusas neina po meniu', await page.evaluate(() => !!document.activeElement.closest('.page, .footer')), false);
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow')));
            is('įprastas pageshow neuždaro', await shown(page), 'true true false');
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
            is('grįžus „Atgal“ uždarytas', await shown(page), 'true false false');
            await page.click('[data-menu-toggle]');
            await page.keyboard.press('Escape');
            is('po Esc', await shown(page), 'true false false');
            is('mygtukas po Esc', await button(page), 'Meniu false');
            is('fokusas', await page.evaluate(() => document.activeElement.hasAttribute('data-menu-toggle')), true);
            await page.click('[data-menu-toggle]');
            await page.click('[data-menu-toggle]');
            is('uždarytas mygtuku', await shown(page), 'true false false');
        });

        await run('be JavaScript meniu išskleistas, mygtuko nėra', { js: false }, async (page, is) => {
            is('matoma', await shown(page), 'false true false');
        });

        await run('kompiuteryje – nuorodos eilėje ir lentelė, be mygtuko ir telefono užrašų', { width: 1000 }, async (page, is) => {
            is('matoma', await shown(page), 'false true true');
            const hidden = await page.evaluate(() => ['.table__narrow', '.table__progress'].map((q) => document.querySelector(q).getClientRects().length).join(' '));
            is('telefono dalys', hidden, '0 0');
            const tops = await page.$$eval('.bar__links .link', (all) => new Set(all.map((el) => el.offsetTop)).size);
            is('viena eilė', tops, 1);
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
                        low: [...document.querySelectorAll('.table__add, .table__access .link, .bar__toggle')].filter((el) => Math.min(el.getBoundingClientRect().height, el.getBoundingClientRect().width) < 44).length,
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
