/*
 * Tinklelio išdėstymo patikra (B-02, PR 4, priėmimo punktas 2; D-127): eilės užpildo plotį, kadrai vieno aukščio
 * ir neapkarpyti, paskutinė eilė netempiama. Programos ir konteinerių nereikia: tikras public/css/ftdsk.css ir
 * tas pats žymėjimas kaip gallery/show.blade.php bei app/cover.blade.php.
 *
 *   npm ci && node grid.mjs
 *
 * Aplinkos kintamieji: CHROME (kelias iki Chrome), CSS (kitas stilių failas, pvz., senas, palyginimui).
 */
import fs from 'node:fs';
import puppeteer from 'puppeteer-core';
import { slideshowChecks } from './slideshow.mjs';
import { favoritesChecks } from './favorites.mjs';
import { downloadEmailChecks } from './download-email.mjs';
import { downloadPinChecks } from './download-pin.mjs';
import { photoChecks } from './photo.mjs';
import { themeChecks } from './theme.mjs';
import { galleryShareChecks } from './gallery-share.mjs';
import { emailNoteChecks } from './email-note.mjs';
import { photoMarksChecks } from './photo-marks.mjs';
import { coverPhoneChecks } from './cover-phone.mjs';
import { coverChecks } from './cover.mjs';
import { albumChecks } from './album.mjs';
import { menuChecks } from './menu.mjs';
import { popoverChecks } from './popover.mjs';
import { shareChecks } from './share.mjs';
import { selectionChecks } from './selection.mjs';
import { selectionZipChecks } from './selection-zip.mjs';
import { formFieldChecks } from './form-fields.mjs';

const css = fs.readFileSync(process.env.CSS || new URL('../../public/css/ftdsk.css', import.meta.url), 'utf8');

const V = 0.6667;
const H = 1.5;
const repeat = (count, pick) => Array.from({ length: count }, (_, i) => pick(i));

const SETS = {
    'beveik vien vertikalūs': repeat(93, (i) => (i % 10 === 7 ? H : V)),
    'mišrūs': repeat(60, (i) => [H, V, V, H, H, V, H, V, V, V, H, H][(i * 7) % 12]),
    'vien horizontalūs': repeat(21, () => H),
    'įvairių proporcijų': repeat(90, (i) => [H, V, 0.75, 1.3333, 1, 1.7778, V][(i * 5) % 7]),
    'vienas vertikalus': [V],
    'du vertikalūs': [V, V],
};

const WIDTHS = [320, 360, 375, 390, 412, 430, 744, 768, 834, 1280, 1920];

function html(ratios, picker) {
    const items = ratios.map((ratio) => {
        const inner = '<i class="grid__ratio"></i><img class="grid__image" alt="">';
        const tag = picker ? `<button class="pick" type="button">${inner}</button>` : `<a class="grid__link" href="#">${inner}</a>`;

        return `<li class="grid__item" style="--ratio: ${ratio}">${tag}</li>`;
    });
    const [body, main, list] = picker ? ['', 'page page--cover', 'grid grid--picker'] : ['gallery', 'gallery__main', 'grid'];

    return `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><style>${css}</style>`
        + `<body class="${body}"><main class="${main}"><ul class="${list}">${items.join('')}</ul></main>`;
}

function measure() {
    const grid = document.querySelector('.grid');
    const probe = grid.parentElement.appendChild(document.createElement('div'));
    probe.style.cssText = `width: ${getComputedStyle(grid).getPropertyValue('--grid-row')}`;
    const rowTarget = probe.getBoundingClientRect().width;
    probe.remove();

    const rows = new Map();
    for (const li of grid.children) {
        const box = li.getBoundingClientRect();
        const ratio = Number(li.style.getPropertyValue('--ratio'));
        const top = Math.round(box.top);
        rows.set(top, [...(rows.get(top) || []), { ratio, width: box.width, height: box.height, right: box.right }]);
    }

    return {
        rowTarget,
        right: grid.getBoundingClientRect().right,
        height: grid.getBoundingClientRect().height,
        overflow: document.documentElement.scrollWidth > innerWidth,
        rows: [...rows.values()],
    };
}

/** Paveikslėliai gauna turinį: tinklelio aukštis neturi pasikeisti (vieta rezervuota iš anksto). */
async function loadImages() {
    await Promise.all([...document.images].map((img) => {
        img.src = 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="900" height="100"/>';

        return img.decode();
    }));

    return document.querySelector('.grid').getBoundingClientRect().height;
}

const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage();
let failed = 0;

for (const picker of [false, true]) {
    for (const [name, ratios] of Object.entries(SETS)) {
        const problems = new Set();

        for (const width of WIDTHS) {
            await page.setViewport({ width, height: 900 });
            await page.setContent(html(ratios, picker));
            const grid = await page.evaluate(measure);
            const full = grid.rows.slice(0, -1);
            const last = grid.rows.at(-1);
            const note = (what) => problems.add(`${width} px: ${what}`);

            if (grid.overflow) note('horizontali slinktis');
            if (full.some((row) => grid.right - row.at(-1).right > 1)) note('eilė neužpildo pločio');
            if (grid.rows.flat().some((t) => Math.abs(t.width / t.height / t.ratio - 1) > 0.01)) note('kadras apkarpytas (nevienodi aukščiai)');
            if (last.some((t) => t.width > grid.rowTarget * t.ratio + 2)) note('paskutinė eilė ištempta');
            // Telefone vertikalus kadras negali likti eilėje vienas ir išsitempti per visą ekraną (--grid-row, D-121).
            if (!picker && width <= 430 && name === 'mišrūs' && full.some((row) => row.length === 1 && row[0].ratio < 1)) note('vienas vertikalus eilėje');
            if (Math.abs((await page.evaluate(loadImages)) - grid.height) > 0.5) note('įsikėlus paveikslėliams keičiasi aukštis');
        }

        failed += problems.size === 0 ? 0 : 1;
        console.log(`${problems.size === 0 ? 'PASS' : 'FAIL'}  ${picker ? 'viršelio pasirinkimas' : 'galerija'}: ${name} (${ratios.length} kadr., ${WIDTHS.length} pločiai)`
            + [...problems].slice(0, 3).map((p) => `\n      ${p}`).join(''));
    }
}

failed += await slideshowChecks(browser);
failed += await favoritesChecks(browser);
failed += await downloadEmailChecks(browser);
failed += await downloadPinChecks(browser);
failed += await photoChecks(browser);
failed += await themeChecks(browser);
failed += await galleryShareChecks(browser);
failed += await emailNoteChecks(browser);
failed += await photoMarksChecks(browser);
failed += await coverPhoneChecks(browser);
failed += await coverChecks(browser);
failed += await albumChecks(browser);
failed += await menuChecks(browser);
failed += await popoverChecks(browser);
failed += await shareChecks(browser);
failed += await selectionChecks(browser);
failed += await selectionZipChecks(browser);
failed += await formFieldChecks(browser);

await browser.close();
process.exit(failed === 0 ? 0 : 1);
