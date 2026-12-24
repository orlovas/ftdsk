/*
 * Viršelio kadras tikroje naršyklėje su CSP: redaktorius (public/js/cover.js) – tempimas, rodyklės, mastelis, kita
 * nuotrauka, išsaugojimas ir tas pats vaizdas perkrovus – ir svečio puslapis (ftdsk.css), rodantis išsaugotą kadrą.
 * Serveris netikras; žymėjimas atkartoja app/_cover-editor.blade.php ir gallery/show.blade.php.
 *
 *   CHROME=/kelias/iki/chrome node cover.mjs      (SHOTS=aplankas įrašo ekrano nuotraukas)
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = {
    '/js/cover.js': ['text/javascript', fs.readFileSync(path.join(ROOT, 'public/js/cover.js'), 'utf8')],
    '/css/ftdsk.css': ['text/css', fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8')],
};
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; font-src 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";
const PHOTOS = { plati: [1500, 1000], auksta: [1000, 1500], kvadratine: [900, 900] };
const PHONE = 'screen and (max-width: 743.98px) and (orientation: portrait)';
const EMPTY = { photo: 'plati', phonePhoto: null, phoneFrame: null, desktopFrame: null };

const svg = (name) => {
    const [w, h] = PHOTOS[name];

    return `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="${w}" height="${h}" fill="#79a"/><circle cx="${w / 4}" cy="${h / 3}" r="${w / 12}" fill="#e33"/></svg>`;
};
const escape = (text) => text.replaceAll('&', '&amp;').replaceAll('"', '&quot;');
const doc = (body, bodyClass = '') => `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/css/ftdsk.css"></head><body class="${bodyClass}">${body}</body></html>`;

function editor(saved) {
    const data = { ...saved, step: 12, photos: Object.fromEntries(Object.entries(PHOTOS).map(([name, [width, height]]) => [name, { view: `/p/${name}.svg`, width, height, mode: height > width ? 'fill' : 'whole' }])) };
    const screens = ['phone', 'desktop'];

    return doc(`<main class="page page--cover">
        <section class="cover-editor" data-cover-editor="${escape(JSON.stringify(data))}" data-on="phone" hidden>
            <div class="cover-editor__tabs">${screens.map((s) => `<button type="button" data-tab="${s}" aria-pressed="${s === 'phone'}">${s}</button>`).join('')}</div>
            <div class="cover-editor__stage">${screens.map((s) => `<div class="cover-editor__screen cover-editor__screen--${s}"><h2 class="cover-editor__name">${s}</h2>
                <div class="cover-editor__frame cover-editor__frame--${s}" data-frame="${s}" data-for="${s}" tabindex="0" role="group" aria-label="${s}"><img alt="" draggable="false">
                ${s === 'phone' ? '<div class="cover-editor__caption" aria-hidden="true"><p class="cover-editor__title display-font">Rasa ir Tomas</p><p class="cover-editor__facts">742 nuotraukos</p></div>' : ''}</div></div>`).join('')}</div>
            <form class="cover-editor__controls" method="post" action="/editor"><span data-fields></span>
                <div class="cover-editor__row"><strong data-target></strong>
                    <fieldset class="cover-editor__mode cover-editor__row" data-mode>
                        <label><input type="radio" name="cover_view" value="whole">Visa nuotrauka</label><label><input type="radio" name="cover_view" value="fill">Per visą ekraną</label></fieldset>
                    <label class="cover-editor__zoom" data-zoom><span>Mastelis</span><input type="range" min="1" max="2" step="0.01"></label></div>
                <p data-hint data-fill="fill" data-whole="whole"></p>
                <div class="cover-editor__strip" role="group">${Object.entries(PHOTOS).map(([name, [w, h]]) => `<button class="pick" type="button" data-photo="${name}" aria-pressed="false" aria-label="${name}"><img src="/p/${name}.svg" width="${w}" height="${h}" alt="" draggable="false"></button>`).join('')}</div>
                <div class="cover-editor__row"><button class="button" type="submit">Išsaugoti</button><button class="link link--button" type="button" data-clear>Atstatyti</button></div>
            </form>
        </section>
        <div data-cover-picker><p>be JS</p></div></main><script src="/js/cover.js" defer></script>`);
}

// Kaip gallery/show.blade.php ir CoverFrame::css.
function guest(saved) {
    const phone = saved.phonePhoto ?? saved.photo;
    const [width, height] = PHOTOS[phone];
    const view = saved.phoneFrame?.mode ?? (height > width ? 'fill' : 'whole');
    const vars = (frame, name) => (frame?.x === undefined ? '' : `; --${name}-x: ${frame.x * 100}%; --${name}-y: ${frame.y * 100}%; --${name}-zoom: ${frame.zoom}`);
    const [w, h] = PHOTOS[saved.photo];
    const image = `<img class="cover__image" src="/p/${saved.photo}.svg" width="${w}" height="${h}" alt="">`;

    return doc(`<header class="cover cover--${view}" style="background-color: #807a4e${vars(saved.desktopFrame, 'cover')}${vars(saved.phoneFrame, 'cover-phone')}">
        ${phone === saved.photo ? image : `<picture><source media="${PHONE}" srcset="/p/${phone}.svg" width="${width}" height="${height}">${image}</picture>`}
        <div class="cover__text"><p class="cover__title">Rasa ir Tomas</p></div></header><main style="height: 2000px"></main>`, 'gallery');
}

/** Formos laukai – kaip juos priima AlbumCoverController: tuščia reikšmė – null, neatsiųstas laukas lieka. */
function parse(body, was) {
    const fields = new URLSearchParams(body);
    const sent = (name) => [...fields.keys()].some((key) => key === name || key.startsWith(`${name}[`));
    const frame = (name, keys) => (fields.has(`${name}[${keys[0]}]`)
        ? Object.fromEntries(keys.filter((k) => fields.has(`${name}[${k}]`)).map((k) => [k, k === 'mode' ? fields.get(`${name}[${k}]`) : Number(fields.get(`${name}[${k}]`))]))
        : null);

    return {
        photo: fields.get('photo'),
        phonePhoto: sent('phone_photo') ? fields.get('phone_photo') || null : was.phonePhoto,
        phoneFrame: sent('phone_frame') ? frame('phone_frame', ['mode', 'x', 'y', 'zoom']) : was.phoneFrame,
        desktopFrame: sent('desktop_frame') ? frame('desktop_frame', ['x', 'y', 'zoom']) : was.desktopFrame,
    };
}

export async function coverChecks(browser) {
    let saved = { ...EMPTY };
    const requested = [];
    const server = http.createServer((request, response) => {
        const { pathname } = new URL(request.url, 'http://x');
        const send = (type, body) => response.writeHead(200, { 'content-type': `${type}; charset=utf-8`, 'content-security-policy': CSP, 'cache-control': 'no-store' }).end(body);

        if (request.method === 'POST') {
            let body = '';
            request.on('data', (chunk) => { body += chunk; });
            request.on('end', () => { saved = parse(body, saved); response.writeHead(303, { location: '/editor' }).end(); });
        } else if (FILES[pathname]) send(...FILES[pathname]);
        else if (pathname.startsWith('/p/')) { requested.push(pathname.slice(3, -4)); send('image/svg+xml', svg(pathname.slice(3, -4))); } else if (pathname === '/editor') send('text/html', editor(saved));
        else if (pathname === '/guest') send('text/html', guest(saved));
        else response.writeHead(404).end();
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const base = `http://127.0.0.1:${server.address().port}`;
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => message.type() === 'error' && !message.text().includes('404') && errors.push(message.text()));
    await page.setCacheEnabled(false);
    let failed = 0;

    async function run(name, body) {
        const problems = [];
        errors.length = 0;
        try {
            await body((ok, message) => { if (!ok) problems.push(message); });
        } catch (error) {
            problems.push(error.message);
        }
        problems.push(...errors);
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  viršelio kadras: ${name}${problems.slice(0, 5).map((p) => `\n      ${p}`).join('')}`);
    }

    const open = async (url, width, height, state = null) => {
        if (state) saved = { ...EMPTY, ...state };
        // Keičiant ankstesnio puslapio plotį <picture> atsisiųstų kitą nuotrauką ir sugadintų skaičiavimą.
        await page.goto('about:blank');
        await page.setViewport({ width, height });
        requested.length = 0;
        await page.goto(base + url, { waitUntil: 'networkidle0' });
    };
    const look = (selector) => page.$eval(selector, (image) => {
        const style = getComputedStyle(image);
        const [x, y] = style.objectPosition.split(' ').map((v) => parseFloat(v));

        return { x, y, zoom: style.transform === 'none' ? 1 : new DOMMatrix(style.transform).a, fit: style.objectFit, src: image.getAttribute('src') };
    });
    const phone = () => look('[data-frame="phone"] img');
    const desktop = () => look('[data-frame="desktop"] img');
    const fields = () => page.$eval('.cover-editor__controls', (form) => Object.fromEntries(new FormData(form)));
    const pressed = () => page.$$eval('[data-photo][aria-pressed="true"]', (buttons) => buttons.map((b) => b.dataset.photo));
    const drag = async (frame, dx, dy) => {
        const element = await page.$(`[data-frame="${frame}"]`);
        await element.evaluate((el) => el.scrollIntoView({ block: 'center' }));
        const box = await element.boundingBox();
        const [x, y] = [box.x + box.width / 2, box.y + box.height / 2];
        await page.mouse.move(x, y);
        await page.mouse.down();
        await page.mouse.move(x + dx, y + dy, { steps: 4 });
        await page.mouse.up();
    };
    const zoom = (value) => page.$eval('.cover-editor__zoom input', (input, v) => { input.value = v; input.dispatchEvent(new Event('input', { bubbles: true })); }, value);
    const save = () => Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0' }), page.click('.cover-editor__controls .button')]);
    const shot = async (name) => { if (process.env.SHOTS) await page.screenshot({ path: path.join(process.env.SHOTS, `cover-${name}.png`), fullPage: true }); };

    await run('be pasirinkimo rodoma kaip svečiui ir nieko nesiunčiama', async (check) => {
        await open('/editor', 1440, 900, {});
        const form = await fields();
        check(Object.keys(form).filter((k) => k !== 'cover_view').join() === 'photo' && form.photo === 'plati', `laukai ${JSON.stringify(form)}`);
        check(await page.$eval('.cover-editor__controls .button', (b) => b.disabled), 'nieko nepakeitus „Išsaugoti“ turi būti neaktyvus');
        check((await phone()).fit === 'contain', 'plati nuotrauka telefone turi būti visa');
        check(await page.$eval('[data-cover-picker]', (el) => el.hidden), 'pasirinkimas be JS nepaslėptas');
        check((await pressed()).join() === 'plati', 'juostoje nepažymėta rodoma');
        await shot('pradzia-1440');
    });

    await run('tempimas, rodyklės, mastelis ir išsaugojimas: tas pats vaizdas perkrovus ir svečiui', async (check) => {
        await open('/editor', 1440, 900, {});
        await page.click('[name="cover_view"][value="fill"]');
        await drag('phone', 80, 0);
        const moved = await phone();
        check(moved.fit === 'cover' && moved.x < 50 && moved.x > 0, `tempimas telefone: ${JSON.stringify(moved)}`);
        await page.focus('[data-frame="phone"]');
        await page.keyboard.press('ArrowLeft');
        check((await phone()).x < moved.x, 'rodyklė nepaslinko');
        await drag('desktop', 0, 0);
        check(!('desktop_frame' in await fields()), 'bakstelėjimas be judesio neturi kurti kadro');
        await zoom('1.6');
        await drag('desktop', -60, 40);
        const before = [await phone(), await desktop()];
        check(before[1].zoom === 1.6 && before[1].x > 50 && before[1].y < 50, `kompiuteris: ${JSON.stringify(before[1])}`);
        await shot('keista-1440');
        await save();
        const after = [await phone(), await desktop()];
        check(after.every((now, i) => Math.abs(now.x - before[i].x) < 0.1 && Math.abs(now.y - before[i].y) < 0.1 && now.zoom === before[i].zoom),
            `po perkrovimo ${JSON.stringify(after)}, buvo ${JSON.stringify(before)}`);
        await open('/guest', 390, 844);
        const onPhone = await look('.cover__image');
        check(Math.abs(onPhone.x - before[0].x) < 0.1 && onPhone.zoom === before[0].zoom && onPhone.fit === 'cover', `svečias telefone ${JSON.stringify(onPhone)}`);
        await open('/guest', 1440, 900);
        const onDesktop = await look('.cover__image');
        check(Math.abs(onDesktop.x - before[1].x) < 0.1 && onDesktop.zoom === 1.6, `svečias kompiuteryje ${JSON.stringify(onDesktop)}`);
    });

    await run('kita nuotrauka telefonui, „Visa nuotrauka“ ir „Atstatyti“', async (check) => {
        const framed = { desktopFrame: { x: 0.2, y: 0.3, zoom: 1.5 }, phoneFrame: { mode: 'fill', x: 0.1, y: 0.5, zoom: 1.2 } };
        await open('/editor', 1440, 900, framed);
        await page.click('[data-photo="auksta"]');
        check((await phone()).src === '/p/auksta.svg' && (await desktop()).src === '/p/plati.svg', 'telefonui kita, kompiuteriui ta pati');
        let form = await fields();
        check(form.phone_photo === 'auksta' && form.phone_frame === '' && !('desktop_frame[x]' in form), `laukai ${JSON.stringify(form)}`);
        await page.click('[name="cover_view"][value="whole"]');
        check((await phone()).fit === 'contain', '„Visa nuotrauka“');
        form = await fields();
        check(form['phone_frame[mode]'] === 'whole' && !('phone_frame[x]' in form), `laukai ${JSON.stringify(form)}`);
        await save();
        check(saved.phonePhoto === 'auksta' && saved.phoneFrame.mode === 'whole' && saved.desktopFrame.x === 0.2, `išsaugota ${JSON.stringify(saved)}`);
        await page.click('[data-photo="plati"]');
        check((await fields()).phone_photo === '', 'ta pati nuotrauka kaip kompiuteriui – ne atskira');
        check(!await page.$eval('.cover-editor__controls .button', (b) => b.disabled), '„Išsaugoti“ po pakeitimo');
        await page.focus('[data-frame="desktop"]');
        await page.click('[data-photo="kvadratine"]');
        form = await fields();
        check(form.photo === 'kvadratine' && form.desktop_frame === '', `nauja kompiuteriui: ${JSON.stringify(form)}`);
        await page.click('[data-clear]');
        form = await fields();
        check(form.photo === 'kvadratine' && form.phone_photo === '' && form.phone_frame === '' && form.desktop_frame === '', `„Atstatyti“: ${JSON.stringify(form)}`);
    });

    await run('telefono ekranas: skirtukai, 44 px, be horizontalios slinkties, abi temos', async (check) => {
        await open('/editor', 390, 844, { phonePhoto: 'auksta' });
        const shown = () => page.$$eval('[data-frame]', (frames) => frames.filter((f) => f.getClientRects().length > 0).map((f) => f.dataset.frame).join());
        check(await shown() === 'phone', 'turi būti tik telefono langas');
        await shot('telefonas-390');
        await page.click('[data-tab="desktop"]');
        check(await shown() === 'desktop', 'skirtukas „Kompiuteris“');
        check((await pressed()).join() === 'plati', 'juosta rodo kompiuterio nuotrauką');
        const small = await page.$$eval('.cover-editor button, .cover-editor label', (items) => items.filter((i) => i.getClientRects().length > 0 && i.getBoundingClientRect().height < 43.5).map((i) => i.outerHTML.slice(0, 60)));
        check(small.length === 0, `mažesni už 44 px: ${small.join(' ')}`);
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'horizontali slinktis');
        for (const theme of ['light', 'dark']) {
            await page.evaluate((t) => document.documentElement.setAttribute('data-theme', t), theme);
            const colors = await page.$eval('.cover-editor__frame--phone', (f) => [getComputedStyle(f).backgroundColor, getComputedStyle(f).color].join());
            check(colors === 'rgb(0, 0, 0),rgb(255, 255, 255)', `${theme}: ${colors}`);
        }
    });

    await run('svečio puslapis: telefonas siunčia tik savo nuotrauką, „visa“ be kadro', async (check) => {
        const state = { phonePhoto: 'auksta', phoneFrame: { mode: 'whole' }, desktopFrame: { x: 0.2, y: 0.3, zoom: 2 } };
        await open('/guest', 390, 844, state);
        check(requested.join() === 'auksta', `telefonas atsisiuntė ${requested.join()}`);
        const onPhone = await look('.cover__image');
        check(onPhone.fit === 'contain' && onPhone.zoom === 1 && onPhone.x === 50, `telefone ${JSON.stringify(onPhone)}`);
        await open('/guest', 1440, 900);
        check(requested.join() === 'plati', `kompiuteris atsisiuntė ${requested.join()}`);
        const onDesktop = await look('.cover__image');
        check(onDesktop.zoom === 2 && onDesktop.x === 20 && onDesktop.y === 30, `kompiuteryje ${JSON.stringify(onDesktop)}`);
    });

    await page.close();
    server.close();

    return failed;
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME ?? '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await coverChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
