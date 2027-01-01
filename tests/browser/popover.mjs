/*
 * Kabineto iškylantys langai ir meniu (public/js/popover.js, ftdsk.css) tikroje naršyklėje su CSP: atidarymas,
 * Esc ir paspaudimas šalia, fokuso grąžinimas, meniu klaviatūra, vidinis meniu, lango kraštai, lapas iš apačios.
 * Žymėjimas atkartoja resources/views/components/pop.blade.php.
 *
 *   CHROME=/kelias/iki/chrome node popover.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = Object.fromEntries(['js/popover.js', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
// Puslapio klausytojas: Esc atidarytame lange jo neturi pasiekti (albume jis nuimtų žymėjimą).
const PAGE_JS = "window.escapes = 0; window.under = 0; document.addEventListener('keydown', (e) => { if (e.key === 'Escape') window.escapes++; });"
    + "document.addEventListener('click', (e) => { if (e.target.id === 'under') window.under++; });";

const opener = (id, label, extra = '') => `<button class="ghost" type="button" id="open-${id}" data-pop-open="${id}" aria-expanded="false" ${extra}>${label}</button>`;
const dialog = (id, body, extra = '') => `<div class="pop" id="${id}" popover="manual" role="dialog" aria-label="${id}" tabindex="-1" ${extra}>
    <div class="pop__head"><span class="pop__title">${id}</span><button class="ghost" type="button" data-pop-close>Uždaryti</button></div><div class="pop__body">${body}</div></div>`;
const menu = (id, rows) => `<div class="pop pop--menu" id="${id}" popover="manual" role="menu" aria-label="${id}" tabindex="-1">${rows}</div>`;
const item = (id, attributes = '') => `<button class="ghost" type="button" role="menuitem" id="${id}" ${attributes}>${id}</button>`;

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><script src="/page.js"></script><script src="/js/popover.js" defer></script></head>
<body><button type="button" id="under" style="position: fixed; left: 0; top: 0; width: 100%; height: 30px">Po fonu</button>
<h1 id="outside" style="margin-top: 40px">Albumas</h1>
<p style="padding: 0 100px">${opener('end', 'Dešinėje', 'style="float: right"')} ${opener('view', 'Rodinys')} ${opener('account', 'Paskyra')} <a class="ghost" id="open-share" href="/share" data-pop-open="share" aria-expanded="false">Bendrinti</a></p>
${dialog('view', '<label class="pop__row">Dydis <input type="range" id="size"></label><label class="pop__row">Failų vardai <input class="switch" type="checkbox" role="switch" id="names"></label>')}
${menu('account', item('profile') + item('devices') + item('more', 'data-pop-open="sub" aria-expanded="false"') + menu('sub', item('one') + item('two')) + item('exit'))}
${dialog('end', '<p>Eilutė</p>', 'data-pop-end')}
${dialog('share', '<p>Nuoroda</p>'.repeat(12))}
<p style="position: fixed; right: 0; bottom: 0; margin: 0">${opener('corner', 'Kampas')}</p>
${dialog('corner', '<p>Eilutė</p>'.repeat(5))}
</body></html>`;

export async function popoverChecks(browser) {
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, 'http://x').pathname;
        const type = url.endsWith('.js') ? 'text/javascript' : url.endsWith('.css') ? 'text/css' : 'text/html';
        response.writeHead(200, { 'Content-Type': type + '; charset=utf-8', 'Content-Security-Policy': CSP });
        response.end(url === '/page.js' ? PAGE_JS : url === '/share' ? '<!doctype html><title>Prieiga</title>' : FILES[url] ?? HTML);
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;
    let failed = 0;

    async function run(name, { width = 1440, js = true, touch = false }, check) {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => { if (message.text().includes('Content Security Policy')) problems.push(message.text()); });
        try {
            await page.setViewport({ width, height: 800, hasTouch: touch, isMobile: touch });
            await page.setJavaScriptEnabled(js);
            // Judesys (.pop animacija) iškraipytų matmenis.
            await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
            await page.goto(address, { waitUntil: 'load' });
            await check(page, (step, got, wanted) => { if (got !== wanted) problems.push(`${step}: ${got}, laukta ${wanted}`); });
        } catch (error) {
            problems.push(error.message);
        }
        await context.close();
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  langai: ${name}`);
        problems.forEach((problem) => console.log('      ' + problem));
        failed += problems.length === 0 ? 0 : 1;
    }

    const open = (page) => page.evaluate(() => [...document.querySelectorAll('.pop:popover-open')].map((el) => el.id).join(' '));
    const focus = (page) => page.evaluate(() => document.activeElement.id || document.activeElement.tagName);
    const expanded = (page, id) => page.$eval(`#open-${id}`, (el) => el.getAttribute('aria-expanded'));
    const rect = (page, selector) => page.$eval(selector, (el) => { const r = el.getBoundingClientRect(); return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height }; });

    try {
        for (const width of [390, 1440]) {
            await run(`${width} px: mygtukas atidaro ir uždaro, Esc grąžina fokusą ir nepasiekia puslapio`, { width }, async (page, is) => {
                await page.click('#open-view');
                is('atidarytas', await open(page), 'view');
                is('aria-expanded', await expanded(page, 'view'), 'true');
                is('fokusas lange', await focus(page), 'view');
                await page.keyboard.press('Tab');
                await page.keyboard.press('Escape');
                is('po Esc', await open(page), '');
                is('fokusas', await focus(page), 'open-view');
                is('puslapis Esc negavo', await page.evaluate(() => window.escapes), 0);
                await page.keyboard.press('Escape');
                is('be lango Esc puslapiui', await page.evaluate(() => window.escapes), 1);
                await page.click('#open-view');
                if (width >= 1000) {
                    await page.click('#open-view');
                    is('antras paspaudimas uždaro', await open(page), '');
                } else {
                    await page.click('#view [data-pop-close]');
                    is('„Uždaryti“', await open(page), '');
                    is('fokusas po „Uždaryti“', await focus(page), 'open-view');
                }
            });
        }

        await run('paspaudus šalia uždaro, lange – ne; vienu metu atidarytas vienas', {}, async (page, is) => {
            await page.click('#open-view');
            await page.click('#names');
            is('paspaudus lange lieka', await open(page), 'view');
            await page.click('#outside');
            is('šalia', await open(page), '');
            is('fokusas grįžo', await focus(page), 'open-view');
            await page.click('#open-view');
            await page.click('#open-account');
            is('kitas mygtukas', await open(page), 'account');
            is('senas aria-expanded', await expanded(page, 'view'), 'false');
        });

        await run('meniu: rodyklės, Home, End, Enter; vidinis meniu – to paties dalis, Esc uždaro viršutinį', {}, async (page, is) => {
            await page.click('#open-account');
            is('pirma eilutė', await focus(page), 'profile');
            for (const [key, wanted] of [['ArrowDown', 'devices'], ['End', 'exit'], ['ArrowDown', 'profile'], ['ArrowUp', 'exit'], ['Home', 'profile']]) {
                await page.keyboard.press(key);
                is(key, await focus(page), wanted);
            }
            await page.keyboard.press('ArrowDown');
            await page.keyboard.press('ArrowDown');
            await page.keyboard.press('Enter');
            is('vidinis', await open(page), 'account sub');
            is('vidinio pirma', await focus(page), 'one');
            await page.keyboard.press('ArrowDown');
            is('rodyklės vidiniame', await focus(page), 'two');
            await page.keyboard.press('Escape');
            is('Esc viršutinį', await open(page), 'account');
            is('fokusas į eilutę', await focus(page), 'more');
            await page.keyboard.press('Home');
            await page.keyboard.press('Enter');
            is('pasirinkus užsidaro', await open(page), '');
            is('fokusas į mygtuką', await focus(page), 'open-account');
            await page.keyboard.press('Enter');
            await page.keyboard.press('Tab');
            is('Tab uždaro', await open(page), '');
            is('Tab eina toliau', await focus(page), 'open-share');
        });

        await run('1440 px: stovi prie mygtuko, prie krašto apsiverčia ir neišlenda', {}, async (page, is) => {
            await page.click('#open-view');
            const button = await rect(page, '#open-view');
            const panel = await rect(page, '#view');
            is('po mygtuku', Math.round(panel.top - button.bottom), 6);
            is('nuo mygtuko kairės', Math.round(panel.left - button.left), 0);
            is('plotis', Math.round(panel.width), 280);
            await page.keyboard.press('Escape');
            await page.click('#open-end');
            is('data-pop-end: dešinės sutampa', Math.abs((await rect(page, '#end')).right - (await rect(page, '#open-end')).right) <= 1, true);
            await page.keyboard.press('Escape');
            await page.click('#open-corner');
            const corner = await rect(page, '#open-corner');
            const flipped = await rect(page, '#corner');
            is('virš mygtuko', Math.abs(corner.top - flipped.bottom - 6) <= 1, true);
            is('neišlenda į dešinę', flipped.right <= 1440 - 8, true);
            await page.setViewport({ width: 1100, height: 800 });
            await page.waitForFunction(() => document.querySelector('#corner').getBoundingClientRect().right <= 1100 - 8, { timeout: 2000 }).catch(() => {});
            is('pakeitus plotį perstatomas', (await rect(page, '#corner')).right <= 1100 - 8, true);
        });

        await run('390 px: paspaudus foną pele, tai, kas po juo, nepaspaudžiama', { width: 390 }, async (page, is) => {
            await page.click('#open-view');
            await page.mouse.click(195, 15);
            is('uždaryta', await open(page), '');
            is('mygtukas po fonu', await page.evaluate(() => window.under), 0);
            await page.mouse.click(195, 15);
            is('be lango tas mygtukas veikia', await page.evaluate(() => window.under), 1);
        });

        await run('1440 px: aukštas langas slenka, o paslėpus ar nuslinkus mygtukui užsidaro', {}, async (page, is) => {
            await page.click('#open-share');
            await page.$eval('#share .pop__body', (el) => { el.style.height = '2000px'; });
            await page.setViewport({ width: 1440, height: 700 });
            await page.mouse.move(...await page.$eval('#share', (el) => { const r = el.getBoundingClientRect(); return [r.left + 20, r.top + 60]; }));
            await page.mouse.wheel({ deltaY: 300 });
            await page.waitForFunction(() => document.querySelector('#share').scrollTop > 0, { timeout: 2000 }).catch(() => {});
            await new Promise((resolve) => setTimeout(resolve, 100));
            is('nuslinkta', await page.$eval('#share', (el) => el.scrollTop > 0), true);
            is('telpa ekrane', (await rect(page, '#share')).bottom <= 700, true);
            await page.$eval('#open-share', (el) => { el.style.display = 'none'; window.dispatchEvent(new Event('resize')); });
            is('paslėpus mygtuką', await open(page), '');
            await page.evaluate(() => { document.body.style.height = '3000px'; });
            await page.click('#open-view');
            await page.evaluate(() => window.scrollTo(0, 2000));
            await page.waitForFunction(() => !document.querySelector('.pop:popover-open'), { timeout: 2000 }).catch(() => {});
            is('mygtukui nuvažiavus', await open(page), '');
        });

        await run('390 px: lapas iš apačios, palietus foną užsidaro', { width: 390, touch: true }, async (page, is) => {
            await page.tap('#open-share');
            const panel = await rect(page, '#share');
            is('per visą plotį', Math.round(panel.width), 390);
            is('prie apačios', Math.round(panel.bottom), 800);
            is('ne aukštesnis kaip 85 %', panel.height <= 680, true);
            is('uždarymo mygtukas 44 px', (await rect(page, '#share [data-pop-close]')).height >= 44, true);
            await page.touchscreen.tap(195, 15);
            await page.waitForFunction(() => !document.querySelector('.pop:popover-open'), { timeout: 2000 });
            await new Promise((resolve) => setTimeout(resolve, 100));
            is('mygtukas po fonu', await page.evaluate(() => window.under), 0);
        });

        await run('be JS nuoroda veda į puslapį', { js: false }, async (page, is) => {
            is('langas paslėptas', await page.$eval('#share', (el) => el.getClientRects().length), 0);
            await Promise.all([page.waitForNavigation(), page.click('#open-share')]);
            is('adresas', page.url(), address + 'share');
        });
    } finally {
        server.closeAllConnections();
        await new Promise((resolve) => server.close(resolve));
    }

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await popoverChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
