/*
 * Šviesios ir tamsios temos (public/js/theme.js, partials/theme.blade.php, ftdsk.css) patikra tikroje naršyklėje su
 * tikru CSP: perjungimas, pasirinkimo atmintis, įrenginio nustatymas, „Atgal“, neveikianti saugykla, be JS; ir ar tai,
 * kas guli ant juodo arba ant nuotraukos (ir pradiniame puslapyje, landing.css), abiejose temose vienoda. Kur perjungiklis stovi – ThemeTest.
 *
 *   CHROME=/kelias/iki/chrome node theme.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const THEME_JS = fs.readFileSync(path.join(ROOT, 'public/js/theme.js'), 'utf8');
const FTD_CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');
const LANDING_CSS = fs.readFileSync(path.join(ROOT, 'public/css/landing.css'), 'utf8');
const ALBUM_CSS = fs.readFileSync(path.join(ROOT, 'public/css/album.css'), 'utf8');
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

// Eina iškart po theme.js: ką matytų naršyklė, prieš piešdama pirmą kadrą.
const PROBE_JS = "window.early = (document.body ? 'su body' : 'be body') + ', ' + document.documentElement.getAttribute('data-theme');";

const KEY = 'ftdsk-theme';
const LIGHT = 'rgb(255, 255, 255)';
const DARK = 'rgb(18, 18, 18)';
const BLACK = 'rgb(0, 0, 0)';

const SWITCH = `<div class="theme" role="group" aria-label="Tema" data-theme-switch hidden>
    <button class="link link--button theme__option" type="button" data-theme-choice="light" aria-pressed="false">Šviesi</button>
    <button class="link link--button theme__option" type="button" data-theme-choice="dark" aria-pressed="false">Tamsi</button>
</div>`;

const doc = (body, bodyClass = '') => `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="/js/theme.js"></script><link rel="stylesheet" href="/css/ftdsk.css"></head><body class="${bodyClass}">${body}</body></html>`;

const GUEST_ROW = `<div class="gallery__switches"><form class="gallery__lang">
    <button class="link link--button small gallery__lang-option" type="submit" aria-current="true">LT</button><button class="link link--button small gallery__lang-option" type="submit">EN</button>
    </form>${SWITCH}</div>`;

const PAGES = {
    // Dvi grupės: ta pati dalis bus ir meniu, ir nustatymuose.
    '/a': doc(`<main class="page"><h1 class="title">A</h1><a class="link" href="/b">B</a></main><footer class="footer">${SWITCH}</footer>${SWITCH}`),
    '/b': doc(`<main class="page"><h1 class="title">B</h1></main><footer class="footer">${SWITCH}</footer>`),
    '/guest': doc(`<main class="gallery__main"></main><footer class="gallery__footer">${GUEST_ROW}</footer>`, 'gallery'),
    '/early': doc('').replace('</script>', '</script><script src="/js/probe.js"></script>'),
    '/zip': doc(`<main class="page page--narrow page--zip"><footer class="zip__footer">${GUEST_ROW}</footer></main>`, 'gallery'),
    '/viewer': doc(`<main class="viewer__frame"></main><div class="viewer__chrome viewer__chrome--sheet viewer__chrome--open">
        <a class="link viewer__back" href="/a">Atgal</a>
        <div class="viewer__mark"><button class="heart" type="button" aria-pressed="false"><svg class="heart__icon" viewBox="0 0 24 24"><path d="M2 2h9v9z"/></svg></button></div>
        <div class="favorites__bar"><p class="favorites__status">Nepavyko</p></div>
        <span class="viewer__downloads"><a class="link viewer__save is-ready" href="/d">Paruošta</a><a class="link viewer__web" href="/w">2048 px</a></span></div>
        <span class="viewer__burst"></span>`, 'viewer'),
    '/grid': doc(`<ul class="grid"><li class="grid__item" style="--ratio: 1.5"><button class="heart" type="button" aria-pressed="false"></button></li>
        <li class="grid__item" style="--ratio: 1.5"><button class="heart" id="marked" type="button" aria-pressed="true"><svg class="heart__icon" viewBox="0 0 24 24"><path d="M2 2h9v9z"/></svg></button></li>
        <li class="grid__item" style="--ratio: 1.5"><button class="pick" type="button" aria-pressed="true"><span class="pick__mark">Viršelis</span></button></li>
        <li class="grid__item" style="--ratio: 1.5"><label class="pick" id="ticked"><input type="checkbox" checked></label></li></ul>
        <div class="picks" id="panel"><div class="picks__row"><span class="picks__progress"></span><span class="favorites__counter">3 / 6</span></div></div>
        <div class="slideshow"><button class="link link--button" id="slide-link" type="button">Kita</button>
        <div class="slideshow__choices"><button class="link link--button" id="choice" type="button" aria-pressed="true">5 s</button></div></div>`),
    '/album': doc(`<div class="pick album__frame"><span class="album__hearts"><svg class="heart__icon" viewBox="0 0 24 24"><path d="M2 2h9v9z"/></svg> 3</span><input type="checkbox" checked></div>`).replace('<html', '<html data-album-select').replace('</head>', '<link rel="stylesheet" href="/css/album.css"></head>'),
    '/cover': doc(`<header class="cover cover--whole" style="background-color: rgb(128, 122, 78)"><div class="cover__text"><p class="cover__title">Rasa</p><a class="link cover__down" href="/a">Nuotraukos</a></div></header>`, 'gallery'),
    '/landing': doc(`<div class="landing-cover__overlay"><a class="landing-btn landing-btn--inverted" href="/a">Demo</a></div>
        <span class="landing-heart"></span><section class="landing-dark"><a id="dark-link" href="/b">B</a><span class="landing-dark__icons"></span></section>
        <div class="landing-phone"><div class="landing-phone__overlay">Rasa</div></div>`, 'landing').replace('</head>', '<link rel="stylesheet" href="/css/landing.css"></head>'),
};

/** Kas guli ant juodo arba ant nuotraukos: [puslapis, elementas, savybė, laukiama reikšmė, pseudoelementas, fokusas]. */
const WHITE = 'rgb(255, 255, 255)';
const FIXED = [
    ['/viewer', '.viewer', 'backgroundColor', BLACK],
    ['/viewer', '.viewer', 'color', WHITE],
    ['/viewer', '.viewer__back', 'color', WHITE],
    ['/viewer', '.viewer__back', 'outlineColor', WHITE, null, true],
    ['/viewer', '.viewer__downloads', 'backgroundColor', BLACK],
    ['/viewer', '.is-ready', 'backgroundColor', WHITE],
    ['/viewer', '.is-ready', 'color', BLACK],
    ['/viewer', '.viewer__web', 'color', WHITE],
    ['/viewer', '.viewer__burst', 'color', WHITE],
    ['/viewer', '.favorites__status', 'color', WHITE],
    ['/viewer', '.heart', 'color', WHITE],
    ['/viewer', '.heart', 'outlineColor', WHITE, null, true],
    ['/grid', '.heart', 'color', WHITE],
    ['/grid', '.heart', 'backgroundColor', 'rgba(0, 0, 0, 0.62)', '::before'],
    ['/grid', '#marked', 'backgroundColor', WHITE, '::before'],
    ['/grid', '#marked .heart__icon', 'fill', 'rgb(239, 68, 68)'],
    ['/grid', '.heart', 'outlineColor', BLACK, null, true],
    ['/grid', '.pick__mark', 'backgroundColor', BLACK],
    ['/grid', '.pick__mark', 'color', WHITE],
    ['/grid', '.pick[aria-pressed]', 'borderTopColor', BLACK, '::after'],
    ['/grid', '.pick[aria-pressed]', 'outlineColor', WHITE, '::after'],
    ['/grid', '#ticked', 'borderTopColor', BLACK, '::after'],
    ['/grid', '#ticked input', 'colorScheme', 'light'],
    ['/grid', '.slideshow', 'backgroundColor', BLACK],
    ['/grid', '.slideshow', 'color', WHITE],
    ['/grid', '#choice', 'color', WHITE],
    ['/grid', '#slide-link', 'outlineColor', WHITE, null, true],
    ['/album', '.album__hearts', 'color', WHITE],
    ['/album', '.album__hearts', 'backgroundColor', 'rgba(0, 0, 0, 0.62)'],
    ['/album', '.album__hearts .heart__icon', 'fill', 'rgb(239, 68, 68)'],
    ['/album', '.album__frame', 'borderTopColor', BLACK, '::after'],
    ['/album', '.album__frame', 'outlineColor', WHITE, '::after'],
    ['/album', '.album__frame input', 'backgroundColor', BLACK],
    ['/album', '.album__frame input', 'borderTopColor', BLACK],
    ['/album', '.album__frame input', 'borderRightColor', WHITE, '::after'],
    ['/cover', '.cover', 'backgroundColor', BLACK],
    ['/cover', '.cover__title', 'color', WHITE],
    ['/cover', '.cover__down', 'color', WHITE],
    ['/cover', '.cover__down', 'outlineColor', WHITE, null, true],
    ['/landing', '.landing-cover__overlay', 'color', WHITE],
    ['/landing', '.landing-btn--inverted', 'backgroundColor', WHITE],
    ['/landing', '.landing-btn--inverted', 'color', BLACK],
    ['/landing', '.landing-btn--inverted', 'outlineColor', WHITE, null, true],
    ['/landing', '.landing-heart', 'backgroundColor', WHITE],
    ['/landing', '.landing-heart', 'color', BLACK],
    ['/landing', '.landing-dark', 'backgroundColor', BLACK],
    ['/landing', '.landing-dark', 'color', WHITE],
    ['/landing', '#dark-link', 'outlineColor', WHITE, null, true],
    ['/landing', '.landing-dark__icons', 'color', WHITE],
    ['/landing', '.landing-phone__overlay', 'color', WHITE],
];

function startServer() {
    const server = http.createServer((req, res) => {
        const { pathname } = new URL(req.url, 'http://127.0.0.1');
        const send = (type, body, headers = {}) => { res.writeHead(200, { 'Content-Type': type, ...headers }); res.end(body); };

        if (pathname === '/js/theme.js') return send('application/javascript; charset=utf-8', THEME_JS);
        if (pathname === '/js/probe.js') return send('application/javascript; charset=utf-8', PROBE_JS);
        if (pathname === '/css/ftdsk.css') return send('text/css', FTD_CSS);
        if (pathname === '/css/landing.css') return send('text/css', LANDING_CSS);
        if (pathname === '/css/album.css') return send('text/css', ALBUM_CSS);
        if (PAGES[pathname]) return send('text/html; charset=utf-8', PAGES[pathname], { 'Content-Security-Policy': CSP });
        res.writeHead(204);
        res.end();
    });

    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

/** Kas matoma: tema, fonas, kiek perjungiklių matoma ir kuris mygtukas pažymėtas kiekviename. */
const read = (page) => page.evaluate(() => ({
    theme: document.documentElement.getAttribute('data-theme'),
    scheme: getComputedStyle(document.documentElement).colorScheme,
    background: getComputedStyle(document.body).backgroundColor,
    pressed: [...document.querySelectorAll('[data-theme-switch]')].filter((group) => group.offsetParent !== null)
        .map((group) => [...group.querySelectorAll('[aria-pressed="true"]')].map((button) => button.dataset.themeChoice).join()).join(' '),
}));

const seen = (theme, groups) => JSON.stringify({
    theme,
    scheme: theme === 'dark' ? 'dark' : 'normal',
    background: theme === 'dark' ? DARK : LIGHT,
    pressed: Array(groups).fill(theme).join(' '),
});

export async function themeChecks(browser) {
    const server = await startServer();
    const origin = `http://127.0.0.1:${server.address().port}`;
    let failed = 0;

    async function run(name, { device = 'light', js = true, before = null, width = 1440 }, body) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(`klaida: ${error.message}`));
        page.on('console', (message) => { if (message.type() === 'error') problems.push(`konsolė: ${message.text()}`); });
        await page.setViewport({ width, height: 900 });
        await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: device }]);
        if (!js) await page.setJavaScriptEnabled(false);
        if (before) await page.evaluateOnNewDocument(before);

        const open = (url) => page.goto(origin + url, { waitUntil: 'load' });
        const expect = async (step, theme, groups = 2) => {
            const now = JSON.stringify(await read(page));
            if (now !== seen(theme, groups)) problems.push(`${step}: ${now}`);
        };

        try {
            await body({ page, open, expect, problems });
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  tema: ${name}${problems.map((p) => `\n      ${p}`).join('')}`);
    }

    const choose = (page, theme) => page.click(`[data-theme-choice="${theme}"]`);
    // „change“ naršyklė išsiunčia piešdama kitą kadrą, todėl jo palaukiama.
    const device = async (page, value) => {
        await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value }]);
        await page.evaluate(() => new Promise((resolve) => { requestAnimationFrame(() => requestAnimationFrame(resolve)); }));
    };
    const stored = (page) => page.evaluate((key) => localStorage.getItem(key), KEY);

    try {
        await run('perjungimas veikia visose puslapio grupėse ir išlieka po perkrovimo', {}, async ({ page, open, expect, problems }) => {
            await open('/a');
            await expect('pradžia', 'light');
            await choose(page, 'dark');
            await expect('pasirinkus tamsią', 'dark');
            await page.reload({ waitUntil: 'load' });
            await expect('po perkrovimo', 'dark');
            await open('/b');
            await expect('kitame puslapyje', 'dark', 1);
            await choose(page, 'light');
            await expect('grąžinus šviesią', 'light', 1);
            if ((await stored(page)) !== 'light') problems.push(`saugykloje: ${await stored(page)}`);
        });

        await run('be pasirinkimo tema seka įrenginį ir keičiasi kartu su juo', { device: 'dark' }, async ({ page, open, expect, problems }) => {
            await open('/a');
            await expect('įrenginys tamsus', 'dark');
            await device(page, 'light');
            await expect('įrenginys tapo šviesus', 'light');
            await device(page, 'dark');
            await expect('ir vėl tamsus', 'dark');
            if ((await stored(page)) !== null) problems.push('įrenginio nustatymas įrašytas kaip pasirinkimas');
        });

        await run('pasirinkimas svarbesnis už įrenginį', { device: 'dark' }, async ({ page, open, expect }) => {
            await open('/a');
            await choose(page, 'light');
            await device(page, 'light');
            await device(page, 'dark');
            await expect('įrenginiui pasikeitus', 'light');
            await page.reload({ waitUntil: 'load' });
            await expect('po perkrovimo', 'light');
        });

        await run('„Atgal“ rodo kitame puslapyje pasirinktą temą', {}, async ({ page, open, expect }) => {
            await open('/a');
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('a[href="/b"]')]);
            await choose(page, 'dark');
            await page.goBack({ waitUntil: 'load' });
            await expect('grįžus', 'dark');
            // Įšaldytas puslapis (bfcache) scenarijaus iš naujo nepaleidžia, ateina tik pageshow.
            await page.evaluate((key) => {
                localStorage.setItem(key, 'light');
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            }, KEY);
            await expect('po pageshow', 'light');
        });

        for (const junk of ['', 'Dark', 'auto', '{"theme":"dark"}']) {
            await run(`šiukšlės saugykloje („${junk}“) – ne pasirinkimas`, { device: 'dark' }, async ({ page, open, expect }) => {
                await open('/a');
                await page.evaluate((key, value) => localStorage.setItem(key, value), KEY, junk);
                await page.reload({ waitUntil: 'load' });
                await expect('po perkrovimo', 'dark');
                await device(page, 'light');
                await expect('įrenginiui pasikeitus', 'light');
            });
        }

        await run('saugykla meta išimtį: pasirinkimas gyvena iki išėjimo iš puslapio', {
            before: () => { Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('denied', 'SecurityError'); } }); },
        }, async ({ page, open, expect }) => {
            await open('/a');
            await expect('pradžia', 'light');
            await choose(page, 'dark');
            await expect('pasirinkus', 'dark');
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
            await expect('po pageshow', 'dark');
            await page.reload({ waitUntil: 'load' });
            await expect('po perkrovimo', 'light');
        });

        await run('saugykla pilna: naujas pasirinkimas svarbesnis už seną įrašą', {}, async ({ page, open, expect }) => {
            await open('/a');
            await choose(page, 'light');
            await page.evaluate(() => { window.realSetItem = Storage.prototype.setItem; Storage.prototype.setItem = () => { throw new DOMException('full', 'QuotaExceededError'); }; });
            await choose(page, 'dark');
            await expect('pasirinkus', 'dark');
            await page.evaluate(() => { Storage.prototype.setItem = window.realSetItem; });
            await choose(page, 'light');
            await expect('saugyklai vėl veikiant', 'light');
        });

        // Kitaip tamsią temą turintis žmogus kiekviename puslapyje matytų baltą blyksnį.
        await run('tema uždėta dar <head>, kol <body> nėra', { device: 'dark' }, async ({ page, open, problems }) => {
            await open('/early');
            const early = await page.evaluate(() => window.early);
            if (early !== 'be body, dark') problems.push(early);
        });

        await run('be JS puslapis šviesus ir perjungiklio nėra', { device: 'dark', js: false }, async ({ page, open, problems }) => {
            await open('/a');
            const now = JSON.stringify(await read(page));
            if (now !== JSON.stringify({ theme: null, scheme: 'normal', background: LIGHT, pressed: '' })) problems.push(now);
        });

        for (const width of [320, 390]) {
            await run(`${width} px: mygtukai ne mažesni kaip 44 px, kalba ir tema telpa į vieną eilutę`, { width }, async ({ page, open, problems }) => {
                await open('/guest');
                const now = await page.evaluate(() => {
                    const boxes = (selector) => [...document.querySelectorAll(selector)].map((el) => el.getBoundingClientRect());
                    const options = boxes('.theme__option');

                    return {
                        small: options.some((box) => box.width < 44 || box.height < 44),
                        rows: new Set([...options, ...boxes('.gallery__lang-option')].map((box) => Math.round(box.top + box.height / 2))).size,
                        gap: options[1].left - options[0].right,
                        scroll: document.documentElement.scrollWidth > innerWidth,
                    };
                });
                if (JSON.stringify(now) !== JSON.stringify({ small: false, rows: 1, gap: 8, scroll: false })) problems.push(JSON.stringify(now));
            });
        }

        await run('netelpanti tema į kitą eilutę keliasi visa, ne po vieną mygtuką', { width: 390 }, async ({ page, open, problems }) => {
            await open('/guest');
            const now = await page.evaluate(() => {
                document.querySelector('.gallery__switches').style.width = '140px';
                const rows = (selector) => [...new Set([...document.querySelectorAll(selector)].map((el) => Math.round(el.getBoundingClientRect().top)))];

                return { language: rows('.gallery__lang-option').length, theme: rows('.theme__option').length, below: rows('.theme__option')[0] > rows('.gallery__lang-option')[0] };
            });
            if (JSON.stringify(now) !== JSON.stringify({ language: 1, theme: 1, below: true })) problems.push(JSON.stringify(now));
        });

        await run('ZIP puslapyje kalba kairėje, tema dešinėje', { width: 390 }, async ({ page, open, problems }) => {
            await open('/zip');
            const now = await page.evaluate(() => {
                const box = (selector) => document.querySelector(selector).getBoundingClientRect();

                return { left: box('.gallery__lang').left - box('.zip__footer').left < 1, right: Math.abs(box('.theme').right - box('.zip__footer').right) < 1, row: Math.abs(box('.gallery__lang').top - box('.theme').top) < 1 };
            });
            if (JSON.stringify(now) !== JSON.stringify({ left: true, right: true, row: true })) problems.push(JSON.stringify(now));
        });

        await run('ant juodo ir ant nuotraukos abiejose temose tos pačios spalvos', { width: 390 }, async ({ page, open, problems }) => {
            for (const theme of ['light', 'dark']) {
                await device(page, theme);
                for (const [url, selector, property, wanted, pseudo = null, focus = false] of FIXED) {
                    if (new URL(page.url()).pathname !== url) await open(url);
                    if (focus) {
                        // :focus-visible – kaip klaviatūra.
                        await page.keyboard.press('Tab');
                        await page.focus(selector);
                    }
                    const [now, on] = await page.evaluate((q, prop, after) => {
                        const el = document.querySelector(q);

                        return [getComputedStyle(el, after)[prop], document.documentElement.getAttribute('data-theme')];
                    }, selector, property, pseudo);
                    if (on !== theme) problems.push(`${url}: tema ${on}, laukta ${theme}`);
                    if (now !== wanted) problems.push(`${theme} ${selector}${pseudo ?? ''}${focus ? ':focus' : ''} ${property}: ${now}, laukta ${wanted}`);
                }
            }
        });

        await run('atrankos juosta keičiasi kartu su puslapiu', { width: 390 }, async ({ page, open, problems }) => {
            await open('/grid');
            await page.evaluate(() => document.documentElement.classList.add('has-picks'));
            for (const [theme, background, text, line] of [['light', LIGHT, BLACK, 'rgb(208, 208, 208)'], ['dark', DARK, 'rgb(242, 242, 242)', 'rgb(58, 58, 58)']]) {
                await device(page, theme);
                const now = await page.$eval('#panel', (el) => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color, getComputedStyle(el).borderTopColor, getComputedStyle(el.querySelector('.picks__progress')).backgroundColor].join(' '));
                if (now !== `${background} ${text} ${line} ${text}`) problems.push(`${theme}: ${now}`);
            }
            const over = () => page.evaluate(() => ['.slideshow', '#panel', '.grid__item'].find((selector) => document.elementFromPoint(20, innerHeight - 20)?.closest(selector)));
            if (await over() !== '.slideshow') problems.push('skaidrių peržiūra turi būti virš juostos');
            await page.evaluate(() => document.querySelector('.slideshow').remove());
            if (await over() !== '#panel') problems.push('juosta turi būti virš nuotraukų');
        });

        await run('telefono maketo rėmas tamsioje temoje pilkas, o ekranas – puslapio spalvos', {}, async ({ page, open, problems }) => {
            await open('/landing');
            for (const [theme, frame, screen] of [['light', BLACK, LIGHT], ['dark', 'rgb(58, 58, 58)', DARK]]) {
                await device(page, theme);
                const now = await page.$eval('.landing-phone', (el) => [getComputedStyle(el).borderTopColor, getComputedStyle(el).backgroundColor].join(' '));
                if (now !== `${frame} ${screen}`) problems.push(`${theme}: ${now}`);
            }
        });
    } finally {
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await themeChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
