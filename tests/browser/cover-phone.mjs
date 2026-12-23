/*
 * Galerijos viršelis telefone stačiai (ftdsk.css): užima pirmą ekraną, aukšta nuotrauka jį užpildo, plati ir kvadratinė telpa
 * visa, pavadinimas matomas ir tada, kai apačioje yra atrankos juosta (viena eilutė arba su pranešimu – 120 px). Kompiuteryje ir telefone gulsčiai viršelis toks, koks
 * buvo be užrašo. Žymėjimas atkartoja resources/views/gallery/show.blade.php, pats šablonas – GalleryCoverPhoneTest.
 *
 *   CHROME=/kelias/iki/chrome node cover-phone.mjs
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const CSS = fs.readFileSync(new URL('../../public/css/ftdsk.css', import.meta.url), 'utf8');
const SHORT = 'Rasa ir Tomas';
const LONG = 'Aleksandros ir Konstantino Vaičiulevičių-Žemgulių vestuvės Palangoje';
// Ilgiausias leidžiamas (Album::TITLE_LENGTH).
const LONGEST = 'Vestuvės Palangoje '.repeat(11).slice(0, 200);
const PHOTOS = { aukšta: [800, 1200], plati: [1200, 800], kvadratinė: [900, 900] };

const picture = (w, h) => `data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="${w}" height="${h}" fill="#cde"/></svg>`)}`;

function html([w, h], title, { text = true, panel = false } = {}) {
    const down = h <= w ? '<a class="link cover__down" href="#photos">Nuotraukos ↓</a>' : '';

    return `<!doctype html><html lang="lt"${panel ? ` class="has-picks"${panel === true ? '' : ` style="--picks-height: ${panel}px"`}` : ''}><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><style>${CSS}</style><body class="gallery">
        <header class="cover ${h > w ? 'cover--fill' : 'cover--whole'}" data-cover-id="p1" style="background-color: rgb(128, 122, 78)">
            <img class="cover__image" src="${picture(w, h)}" width="${w}" height="${h}" alt="">
            ${text ? `<div class="cover__text"><div aria-hidden="true"><p class="cover__title display-font">${title}</p><p class="cover__facts">2026-12-12 · 742 nuotraukos</p></div>${down}</div>` : ''}
        </header>
        <main class="gallery__main" id="photos"><h1 class="gallery__title display-font">${title}</h1>
            <div class="picks" id="favorites-panel"${Number.isInteger(panel) ? ` style="height: ${panel}px"` : ''}><div class="picks__row"><span class="favorites__counter">3 / 6</span></div></div><div style="height: 2000px"></div></main></body></html>`;
}

const measure = () => {
    const box = (selector) => { const el = document.querySelector(selector); const r = el?.getClientRects()[0]; return r ? { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height } : null; };
    const picks = document.documentElement.classList.contains('has-picks') ? box('#favorites-panel') : null;

    return {
        cover: box('.cover'), image: box('.cover__image'), title: box('.cover__title'), facts: box('.cover__facts'), down: box('.cover__down'),
        floor: picks ? picks.top : innerHeight, screen: innerHeight, width: innerWidth, scroll: document.documentElement.scrollWidth > innerWidth, background: getComputedStyle(document.querySelector('.cover')).backgroundColor, fit: getComputedStyle(document.querySelector('.cover__image')).objectFit,
    };
};

export async function coverPhoneChecks(browser) {
    const page = await browser.newPage();
    let failed = 0;

    async function run(name, body) {
        const problems = [];
        try {
            await body((ok, message) => { if (!ok) problems.push(message); });
        } catch (error) {
            problems.push(error.message);
        }
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  viršelis: ${name}${problems.slice(0, 5).map((p) => `\n      ${p}`).join('')}`);
    }

    const load = async (width, height, ...args) => {
        await page.setViewport({ width, height });
        await page.setContent(html(...args), { waitUntil: 'load' });

        return page.evaluate(measure);
    };

    for (const [kind, size] of Object.entries(PHOTOS)) {
        await run(`${kind} nuotrauka telefone: pirmas ekranas, užrašas matomas su juosta ir be jos`, async (check) => {
            for (const [width, height] of [[320, 568], [360, 640], [390, 844], [430, 932]]) {
                for (const title of [SHORT, LONG, LONGEST]) {
                    for (const panel of [false, true, 120]) {
                        const now = await load(width, height, size, title, { panel });
                        const note = `${width}×${height}${title === SHORT ? '' : `, pavadinimas ${title.length} ženklų`}${panel ? `, su juosta${panel === true ? '' : ` ${panel} px`}` : ''}`;
                        const down = now.down ?? { top: now.floor, bottom: now.floor };

                        check(Math.abs(now.cover.height - now.screen) < 1 && !now.scroll, `${note}: viršelis ${now.cover.height} px`);
                        check(now.background === 'rgb(0, 0, 0)', `${note}: fonas ${now.background}`);
                        check(now.title.top >= 0 && now.title.left >= 16 && now.title.right <= width - 16 && now.facts.bottom <= down.top + 0.5 && down.bottom <= now.floor, `${note}: užrašas uždengtas arba netelpa ${JSON.stringify([now.title, now.facts, now.down, now.floor])}`);
                        if (kind === 'aukšta') check(now.image.width === width && Math.abs(now.image.height - now.screen) < 1, `${note}: nuotrauka neužpildo ekrano`);
                        else check(now.fit === 'contain' && now.image.top >= 0 && now.image.bottom <= now.title.top && now.image.height > 30, `${note}: nuotrauka ne visa ${JSON.stringify(now.image)}`);
                    }
                }
            }
        });

        await run(`${kind} nuotrauka kompiuteryje, planšetėje ir gulsčiame telefone – kaip be užrašo`, async (check) => {
            for (const [width, height] of [[1440, 900], [768, 1024], [744, 1133], [844, 390], [667, 375]]) {
                for (const panel of [false, true]) {
                    await load(width, height, size, SHORT, { panel, text: false });
                    const before = await page.screenshot({ encoding: 'base64' });
                    const now = await load(width, height, size, SHORT, { panel });
                    check(now.title === null && now.down === null, `${width}×${height}: užrašas matomas`);
                    check(now.background === 'rgb(128, 122, 78)' && Math.abs(now.cover.height - Math.min(0.9 * height, width * size[1] / size[0])) < 1, `${width}×${height}: viršelis kitoks nei buvo: ${now.cover.height} px, ${now.background}`);
                    check(await page.screenshot({ encoding: 'base64' }) === before, `${width}×${height}: vaizdas pasikeitė`);
                }
            }
        });
    }

    await run('„Nuotraukos ↓“ atveda prie galerijos pradžios', async (check) => {
        await load(390, 844, PHOTOS.plati, SHORT);
        await page.click('.cover__down');
        check(await page.evaluate(() => Math.abs(document.getElementById('photos').getBoundingClientRect().top) < 1), 'galerija ne viršuje');
    });

    await page.close();

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await coverPhoneChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
