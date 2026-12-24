/*
 * Nuorodos paveikslo (preview) užrašai – paruošti PNG, kad serveryje nereikėtų šrifto. Perrašius tekstą:
 *
 *   (cd tests/browser && npm ci) && CHROME=/usr/bin/google-chrome node resources/share/make-cards.mjs
 *
 * locked-{kalba}.png – permatomas 1200×630 sluoksnis virš sulieto viršelio (App\Processing\VipsShareRenderer);
 * public/img/share/empty-{kalba}.png – juoda kortelė atvirai galerijai be paruoštų nuotraukų.
 * Eilutės telpa į 600 px: žinučių programėlės kortelę gali apkirpti iki vidurinio 630×630 kvadrato.
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const puppeteer = createRequire(path.join(ROOT, 'tests/browser/package.json'))('puppeteer-core');
const FONT = fs.readFileSync(path.join(ROOT, 'public/fonts/archivo-var.woff2')).toString('base64');
const WIDTH = 600;

const CARDS = [
    ['resources/share/locked-lt.png', null, ['Galerija su', 'slaptažodžiu']],
    ['resources/share/locked-en.png', null, ['Password-protected', 'gallery']],
    ['public/img/share/empty-lt.png', '#000', ['Nuotraukų', 'galerija']],
    ['public/img/share/empty-en.png', '#000', ['Photo', 'gallery']],
];

const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox', '--force-color-profile=srgb'] });
const page = await browser.newPage();
await page.setViewport({ width: 1200, height: 630 });

for (const [file, background, lines] of CARDS) {
    await page.setContent(`<!doctype html><meta charset="utf-8"><style>
        @font-face { font-family: Archivo; src: url(data:font/woff2;base64,${FONT}) format('woff2'); font-weight: 400 700; font-stretch: 62% 125%; }
        html, body { margin: 0; width: 1200px; height: 630px; background: ${background ?? 'transparent'}; }
        body { display: flex; align-items: center; justify-content: center; }
        p { margin: 0; color: #fff; font: 600 50px/1.2 Archivo; font-stretch: 125%; text-align: center; white-space: nowrap; }
    </style><p>${lines.join('<br>')}</p>`);
    await page.evaluate(() => document.fonts.ready);
    const width = await page.evaluate(() => document.querySelector('p').getBoundingClientRect().width);

    if (width > WIDTH || !await page.evaluate(() => document.fonts.check('600 50px Archivo'))) {
        throw new Error(`${file}: ${width} px`);
    }

    fs.mkdirSync(path.join(ROOT, path.dirname(file)), { recursive: true });
    await page.screenshot({ path: path.join(ROOT, file), omitBackground: background === null });
    console.log(file, Math.round(width));
}

await browser.close();
