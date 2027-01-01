/*
 * Fotografo albumo ekrano (public/js/album.js, album-select.js, album.css, ftdsk.css) patikra tikroje naršyklėje su CSP:
 * plytelių dydis, failų vardai, suskleista kolona, kopijavimas, neveikianti saugykla, be JS, telefono vertikali eilutė,
 * žymėjimas pele ir klaviatūra, trynimas su „Atkurti“ (serveris čia netikras).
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
const FILES = Object.fromEntries(['js/popover.js', 'js/album.js', 'js/album-select.js', 'js/album-viewer.js', 'css/album.css', 'css/ftdsk.css'].map((name) => ['/' + name, fs.readFileSync(path.join(ROOT, 'public', name), 'utf8')]));
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

// Eina iškart po album.js: ką matytų naršyklė, prieš piešdama pirmą kadrą.
const PROBE_JS = "const r = document.documentElement; window.early = [!!document.body, r.style.getPropertyValue('--album-row-chosen'), r.hasAttribute('data-album-no-files'), r.hasAttribute('data-album-collapsed')].join(' ');";

const tiles = Array.from({ length: 12 }, (_, i) => `<li class="grid__item" style="--ratio: 1.5"><label class="album__tile"><span class="pick album__frame">
    <i class="grid__ratio"></i><img class="grid__image" alt=""><input type="checkbox" name="photos[]" value="${i}"></span><span class="album__file">IMG_${i}.jpg</span></label></li>`).join('');

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><link rel="stylesheet" href="/css/album.css"><script src="/js/album.js"></script><script src="/probe.js"></script><script src="/js/popover.js" defer></script></head>
<body><main class="page page--album">
<div class="album__head"><div class="album__narrow album__top"><a class="link album__back" href="#">← Albumai</a><button class="link link--button" type="button" data-album-js data-album-sheet-open>Nustatymai</button></div>
    <input type="hidden" id="album-url" value="https://ftd.example.test/jonas/rasa">
    <a class="button album__share" href="#" data-pop-open="share" aria-haspopup="dialog" aria-expanded="false">Bendrinti</a>
    <div class="pop pop--share" id="share" popover="manual" role="dialog" aria-label="Bendrinti galeriją" tabindex="-1"><div class="share"><button class="button share__send" type="button" data-album-send data-pop-close>Nusiųsti klientui</button></div></div></div>
<div class="album__body">
<nav class="album__sections">${['Visos', 'Ceremonija', 'Vakarėlis', 'Portretai', 'ona@example.test'].map((name, i) => `<a class="album__section" href="#"${i === 4 ? ' aria-current="page"' : ''}>${name}</a>`).join('')}</nav>
<div class="album__main"><div class="album__tools">
    <button class="link link--button" type="button" data-album-js data-album-copy="album-file-names" data-done="Failų vardai nukopijuoti.">Kopijuoti failų vardus</button>
    <details class="album__names" data-album-nojs><summary class="link">Failų vardai</summary><p class="small" id="album-file-names">IMG_1.jpg, IMG_2.jpg</p></details>
    <div class="album__controls album__wide" data-album-js><button class="ghost" type="button" data-pop-open="album-view" aria-expanded="false">Rodinys</button>
        <div class="pop" id="album-view" popover="manual" role="dialog" aria-label="Rodinys" tabindex="-1"><div class="pop__body"><label class="pop__row">Dydis <input type="range" min="84" max="260" value="132" data-album-size></label>
            <label class="pop__row">Failų vardai <input class="switch" type="checkbox" role="switch" data-album-files checked></label></div></div></div></div>
<div class="album__scroll"><form style="--album-row: 132px; --album-row-phone: 92px"><ul class="grid">${tiles}</ul></form></div></div>
<aside class="album__settings"><div class="album__settings-head"><h2 class="album__settings-title" id="album-settings">Nustatymai</h2>
    <button class="link link--button album__toggle album__wide" type="button" aria-labelledby="album-settings" data-album-js data-album-toggle></button>
    <button class="link link--button album__sheet-close" type="button" data-album-sheet-close>Uždaryti</button></div>
    <dl class="album__rows"><div class="album__row"><dt>Prieiga</dt><dd>Atvira</dd></div></dl>
    <textarea id="album-message" readonly aria-label="Tekstas klientui">Sveiki, štai jūsų nuotraukos</textarea>
    <button class="link link--button small" type="button" data-album-js data-album-copy="album-message" data-done="Tekstas nukopijuotas.">Kopijuoti</button>
    <ul class="album__links"><li class="album__narrow" data-album-js><button class="link link--button" type="button" data-album-copy="album-url" data-done="Nuoroda nukopijuota.">Kopijuoti nuorodą</button></li></ul></aside></div>
<dialog class="album__sheet" data-album-sheet aria-labelledby="album-settings"></dialog>
<div class="album__notice" role="status" data-album-notice data-idle data-seconds="1" data-manual="Nukopijuok pats."><span data-album-said></span>
    <button class="link link--button" type="button" data-album-action hidden></button><textarea class="field stack__field stack__field--text" rows="4" readonly aria-label="Tekstas" hidden></textarea></div>
</main></body></html>`;

const SECTION_DIALOG = `<dialog class="album__sheet album__move" data-album-section-dialog aria-label="Perkelti į skyrių">
    <button class="link link--button album__sheet-close" type="button" data-album-section-close>Uždaryti</button>
    <ul class="album__targets"><li><button class="album__target" type="button" data-album-section-to="Ceremonija">Ceremonija</button></li><li><button class="album__target" type="button" data-album-section-to="">Be skyriaus</button></li></ul>
    <form class="album__new" data-album-section-new><label for="album-new-section">Naujas skyrius</label><div class="album__new-row"><input class="field" id="album-new-section" type="text" maxlength="100" required><button class="button" type="submit">Perkelti</button></div></form>
</dialog>`;

// Žymėjimo ekranas: n plytelių, pirma pusė be skyriaus, antra – skyriuje „Ceremonija“.
// sections – su perkėlimu į skyrių: mygtukas juostoje ir langas.
function selectPage(n, undo, sections = false) {
    const item = (i) => `<li class="grid__item" style="--ratio: 1.5"><label class="album__tile" data-view="/view/p${i}.jpg"><span class="pick album__frame"><i class="grid__ratio"></i><img class="grid__image" alt=""><input type="checkbox" name="photos[]" value="p${i}"><span class="album__cover-mark" hidden>Viršelis</span></span><span class="album__file">IMG_${i}.jpg</span></label></li>`;
    const all = Array.from({ length: n }, (_, i) => item(i));
    const half = Math.ceil(n / 2);

    return `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/ftdsk.css"><link rel="stylesheet" href="/css/album.css"><script src="/js/album.js"></script><script src="/js/album-select.js" defer></script><script src="/js/album-viewer.js" defer></script></head>
<body><main class="page page--album"><div class="album__body">
<nav class="album__sections"><a class="album__section" href="#">Visos <span data-album-number="total">${n}</span></a><a class="album__section" href="#">ona@example.test <span data-album-number="guest:g1">2</span></a><a class="album__section" href="#" data-album-drop="Ceremonija">Ceremonija <span data-album-number="section:Ceremonija">${n - half}</span></a></nav>
<div class="album__main">
<div class="album__bar"><div class="album__tools album__selection" data-album-selection data-count="Pažymėta: :count" hidden><span class="album__heading" data-album-count role="status"></span>
    <div class="album__picked"><button class="link link--button" type="button" data-album-move="start">Į pradžią</button><button class="link link--button" type="button" data-album-move="end">Į pabaigą</button>${sections ? '<button class="link link--button album__to-section" type="button" data-album-section-open>Į skyrių…</button>' : ''}<button class="link link--button" type="button" data-album-cover-set>Viršelis</button><button class="link link--button" type="button" data-album-delete>Ištrinti</button></div><button class="link link--button album__clear" type="button" data-album-clear><span class="album__wide">Nuimti žymėjimą</span><span class="album__narrow">Baigti</span></button></div>
<div class="album__tools"><h2 class="album__heading">Pažymėjo labai.ilgas.svecio.adresas.kuris.netelpa@example.test</h2><button class="link link--button" type="button">Kopijuoti failų vardus</button><div class="album__controls"><label class="album__control">Tvarka <select class="field album__order-mode" data-album-mode><option value="name" selected>pagal pavadinimą</option><option value="time">pagal laiką</option><option value="manual">rankinė</option></select></label>${'<label class="album__control">Dydis <input type="range"></label>'.repeat(3)}</div></div></div>
<textarea id="album-file-names" hidden>a.jpg</textarea><dl><dd class="album__cover" data-album-cover><img src="/sena.jpg" alt=""><span class="small">sena.jpg</span></dd></dl>
<div class="album__scroll"><form method="post" action="/delete" data-album-grid data-guest="g1" data-corner="38" data-move-url="/move" data-order-url="/order" data-section-url="/section" data-section-undo-url="/section/undo" data-moved="Perkelta nuotraukų: :count" data-already="Jau ten." data-cover-url="/cover" data-cover-changed="Viršelis pakeistas." data-restore-url="/restore" data-undo="${undo}" data-failed="Nepavyko išsaugoti." data-deleted="Ištrinta nuotraukų: :count" data-restore="Atkurti" style="--album-row: 132px; --album-row-phone: 92px">
    <input type="hidden" name="_token" value="zetonas">
    <div class="album__narrow album__mark" data-album-js><button class="link link--button" type="button" data-album-mark>Žymėti</button></div>
    <ul class="grid album__loose">${all.slice(0, half).join('')}</ul><h3 class="album__group">Ceremonija <span>${n - half}</span></h3><ul class="grid">${all.slice(half).join('')}</ul>
    <div class="album__delete"><label><input type="checkbox" name="confirm" value="1"> Suprantu</label><button class="button button--outline">Ištrinti pažymėtas</button></div>
</form></div></div></div>
<dialog class="album__viewer" tabindex="-1" data-album-viewer aria-label="Peržiūra" data-position=":number iš :count">
    <div class="album__viewer-bar"><span class="album__viewer-name" data-album-viewer-name></span><span data-album-viewer-count></span><button class="link link--button" type="button" data-album-viewer-close autofocus>Uždaryti</button></div>
    <img class="album__viewer-image" alt="" data-album-viewer-image>
    <div class="album__viewer-bar"><button class="link link--button" type="button" data-album-viewer-prev>Ankstesnė</button><button class="link link--button" type="button" data-album-viewer-next>Kita</button></div>
</dialog>
${sections ? SECTION_DIALOG : ''}
<div class="album__notice" role="status" data-album-notice data-idle data-seconds="1" data-manual="Nukopijuok pats."><span data-album-said></span>
    <button class="link link--button" type="button" data-album-action hidden></button><textarea class="field stack__field" rows="4" readonly aria-label="Tekstas" hidden></textarea></div>
</main></body></html>`;
}

// Netikras serveris: atsako kaip AlbumPhotosController::destroy ir TrashController::restorePhotos.
function fakeAlbum(n) {
    const gone = new Set();
    // wait – pažadas, kurio laukia atsakymas; short – kiek nuotraukų serveris „nepakeitė“; extra – svečiai ir viršelis.
    const api = { log: [], fail: null, wait: null, short: 0, extra: {}, gone };

    api.answer = async (pathname, request, body) => {
        api.log.push({ pathname, body, token: request.headers['x-csrf-token'], accept: request.headers.accept });
        await api.wait;
        if (api.fail) return api.fail;
        if (pathname === '/move') return [200, { mode: 'manual' }];
        if (pathname === '/section') return [200, { moved: body.photos.length - api.short, undo: 'zyme' }];
        if (pathname === '/section/undo') return [200, {}];
        if (pathname === '/order') return [200, { mode: body.mode }];
        if (pathname === '/cover') return [200, { cover: { id: body.photo, name: `IMG_${body.photo.slice(1)}.jpg`, thumb: `/thumb/${body.photo}.jpg` } }];
        const ids = body.photos;
        ids.forEach((id) => (pathname === '/delete' ? gone.add(id) : gone.delete(id)));
        const left = Array.from({ length: n }, (_, i) => i).filter((i) => !gone.has(`p${i}`));

        return [200, {
            [pathname === '/delete' ? 'deleted' : 'restored']: ids.length - api.short, total: left.length,
            sections: { Ceremonija: left.filter((i) => i >= Math.ceil(n / 2)).length }, guests: {}, cover: null, ...api.extra,
        }];
    };

    return api;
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
        copy: visible('[data-album-copy="album-message"]'),
    };
};

export async function albumChecks(browser) {
    let failed = 0;

    let album = fakeAlbum(12);
    const server = http.createServer((request, response) => {
        const { pathname, searchParams } = new URL(request.url, 'http://test');
        if (request.method === 'POST') {
            let text = '';
            request.on('data', (chunk) => { text += chunk; });
            request.on('end', async () => {
                const [status, answer] = await album.answer(pathname, request, JSON.parse(text));
                response.writeHead(status, { 'Content-Type': 'application/json' });
                response.end(JSON.stringify(answer));
            });

            return;
        }
        const body = pathname === '/' ? HTML : pathname === '/select' ? selectPage(Number(searchParams.get('n') || 12), searchParams.get('undo') || 10, searchParams.has('sections'))
            : pathname === '/probe.js' ? PROBE_JS : FILES[pathname];
        response.writeHead(body === undefined ? 404 : 200, {
            'Content-Type': pathname.endsWith('.css') ? 'text/css' : pathname.endsWith('.js') ? 'text/javascript' : 'text/html; charset=utf-8',
            'Content-Security-Policy': CSP,
        });
        response.end(body ?? '');
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = `http://127.0.0.1:${server.address().port}/`;

    async function run(name, { width = 1440, js = true, broken = false, saved = null, path: at = '', touch = false, share = null }, check) {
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
            // Sistemos „Bendrinti“ meniu: yra arba nėra, nepriklausomai nuo naršyklės.
            if (share !== null) await page.evaluateOnNewDocument((has) => Object.defineProperty(navigator, 'share', { writable: true, value: has ? (data) => { (window.shared ||= []).push(data); return Promise.resolve(); } : undefined }), share);
            // Iškarpinė: įsimena, kas įrašyta, arba atsisako.
            await page.evaluateOnNewDocument(() => Object.defineProperty(navigator, 'clipboard', { value: {
                writeText(text) { if (window.refuse) return Promise.reject(new Error('ne')); window.written = text; return Promise.resolve(); },
            } }));
            album = fakeAlbum(Number(new URL(address + at).searchParams.get('n') || 12));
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
        await page.click('[data-pop-open="album-view"]');
        await page.click('[data-album-files]');
        await page.keyboard.press('Escape');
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
            await page.click('[data-album-copy="album-message"]');
            await expect(page, problems, 'nukopijavus', { notice: 'Tekstas nukopijuotas.' });
            await page.click('[data-album-copy="album-file-names"]');
            const written = await page.evaluate(() => window.written);
            if (written !== 'IMG_1.jpg, IMG_2.jpg') problems.push(`nukopijuota: ${written}`);
            await page.waitForFunction(() => document.querySelector('[data-album-notice]').hasAttribute('data-idle'), { timeout: 3000 });

            await page.evaluate(() => { window.refuse = true; });
            await page.click('[data-album-copy="album-message"]');
            await expect(page, problems, 'atsisakius', { notice: 'Nukopijuok pats.' });
            const selected = await page.evaluate(() => document.activeElement.value.slice(document.activeElement.selectionStart, document.activeElement.selectionEnd));
            if (selected !== 'Sveiki, štai jūsų nuotraukos') problems.push(`pažymėta: ${selected}`);
            const height = await page.$eval('[data-album-notice] textarea', (el) => el.getBoundingClientRect().height);
            if (height > 130) problems.push(`laukas ${Math.round(height)} px aukščio`);
            // Paspaudus patį pranešimą tekstas lieka, paspaudus šalia – dingsta.
            await page.click('[data-album-said]');
            await expect(page, problems, 'paspaudus pranešimą', { notice: 'Nukopijuok pats.' });
            await page.click('.album__sections');
            await expect(page, problems, 'paspaudus šalia', { notice: null });
            await page.click('[data-album-copy="album-message"]');
            await page.keyboard.press('Escape');
            await expect(page, problems, 'Esc', { notice: null });
        });

        await run('be JS mygtukų nėra, o vardus galima išskleisti', { js: false }, async (page, problems) => {
            await expect(page, problems, 'be JS', { row: 132, copy: false, notice: null, panel: 288 });
            const shown = await page.evaluate(() => ['.album__controls', '.album__toggle', '.album__names'].map((s) => document.querySelector(s).getClientRects().length > 0).join(' '));
            if (shown !== 'false false true') problems.push(`matoma: ${shown}`);
        });

        await run('telefone nustatymai – apatinis langas su ta pačia kolona ir pranešimu', { width: 360, saved: { 'ftdsk-album-panel': 'collapsed' } }, async (page, problems) => {
            await expect(page, problems, 'uždaryta', { panel: 0, rows: false, names: false });
            await page.click('[data-album-sheet-open]');
            await expect(page, problems, 'atidaryta', { panel: 360, rows: true });
            const sheet = () => page.evaluate(() => { const d = document.querySelector('[data-album-sheet]'); const r = d.getBoundingClientRect(); return [d.open, d.contains(document.querySelector('[data-album-notice]')), Math.round(innerHeight - r.bottom)].join(' '); });
            if (await sheet() !== 'true true 0') problems.push(`langas: ${await sheet()}`);
            await page.click('.album__links [data-album-copy="album-url"]');
            await expect(page, problems, 'kopija lange', { notice: 'Nuoroda nukopijuota.' });
            await page.click('[data-album-sheet-close]');
            await expect(page, problems, 'uždarius', { panel: 0 });
            // „close“ įvykis ateina po atskira užduotimi.
            await page.waitForFunction(() => document.querySelector('.album__body > .album__settings') !== null, { timeout: 3000 });
            const home = await page.evaluate(() => [document.querySelector('.album__body > .album__settings') !== null, document.querySelector('[data-album-sheet] *') === null, !document.querySelector('[data-album-sheet]').contains(document.querySelector('[data-album-notice]'))].join(' '));
            if (home !== 'true true true') problems.push(`grįžo: ${home}`);
            // Paspaudus šalia lango jis užsidaro.
            await page.click('[data-album-sheet-open]');
            await page.mouse.click(180, 5);
            await expect(page, problems, 'šalia', { panel: 0 });
        });

        await run('telefone pasirinktas skirtukas matomas, o sutraukimas negalioja', { width: 360 }, async (page, problems) => {
            const [left, right] = await page.$eval('[aria-current="page"]', (el) => [el.getBoundingClientRect().left, el.getBoundingClientRect().right]);
            if (left < 0 || right > 360) problems.push(`skirtukas ${Math.round(left)}–${Math.round(right)}`);
        });
        const picked = (page) => page.$$eval('input[name="photos[]"]:checked', (boxes) => boxes.map((b) => b.value).join(' '));
        const shown = (page) => page.$$eval('input[name="photos[]"]', (boxes) => boxes.map((b) => b.value).join(' '));
        const said = (page) => page.$eval('[data-album-notice]', (el) => el.hasAttribute('data-idle') ? null : el.querySelector('[data-album-said]').textContent);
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
        const settled = (page, count) => page.waitForFunction((n) => document.querySelectorAll('input[name="photos[]"]').length === n, { timeout: 5000 }, count);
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
            is(problems, 'forma neišsiųsta', album.log.length, 0);
        });

        await run('trynimas ir „Atkurti“: tvarka, skaičiai, pranešimas lieka po Esc', { path: 'select' }, async (page, problems) => {
            await tap(page, 1);
            await tap(page, 2, { key: 'Control' });
            await tap(page, 7, { key: 'Control' });
            await press(page, 'Delete');
            await settled(page, 9);
            const [sent] = album.log;
            is(problems, 'užklausa', `${sent.pathname} ${JSON.stringify(sent.body)} ${sent.token} ${sent.accept}`, '/delete {"photos":["p1","p2","p7"],"confirm":1} zetonas application/json');
            is(problems, 'pranešimas', await said(page), 'Ištrinta nuotraukų: 3');
            is(problems, 'visos', await text(page, '[data-album-number="total"]'), '9');
            is(problems, 'skyrius', await text(page, '[data-album-number="section:Ceremonija"]'), '5');
            is(problems, 'antraštė', await text(page, '.album__group span'), '5');
            await press(page, 'Escape');
            is(problems, 'po Esc', await said(page), 'Ištrinta nuotraukų: 3');
            await page.click('[data-album-action]');
            await settled(page, 12);
            is(problems, 'atkurta', await shown(page), all);
            is(problems, 'visos po atkūrimo', await text(page, '[data-album-number="total"]'), '12');
            is(problems, 'pranešimo nėra', await said(page), null);
        });

        await run('serverio klaida nieko nekeičia, o vietos trūkumas parodomas', { path: 'select' }, async (page, problems) => {
            await tap(page, 1);
            album.fail = [500, {}];
            await press(page, 'Backspace');
            await page.waitForFunction(() => !document.querySelector('[data-album-notice]').hasAttribute('data-idle'), { timeout: 3000 });
            is(problems, '500', await said(page), 'Nepavyko išsaugoti.');
            is(problems, 'plytelės', await shown(page), all);
            is(problems, 'žymėjimas', await picked(page), 'p1');
            album.fail = null;
            await page.click('[data-album-delete]');
            await settled(page, 11);
            album.fail = [409, { message: 'Nėra vietos.' }];
            await page.click('[data-album-action]');
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Nėra vietos.', { timeout: 3000 });
            is(problems, '409', (await shown(page)).split(' ').length, 11);
            // „Atkurti“ lieka: atsiradus vietos galima bandyti dar kartą.
            album.fail = null;
            await page.click('[data-album-action]');
            await settled(page, 12);
        });

        await run('po nepavykusio trynimo mygtuku fokusas grįžta į jį', { path: 'select' }, async (page, problems) => {
            await tap(page, 1);
            album.fail = [500, {}];
            await page.focus('[data-album-delete]');
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => !document.querySelector('[data-album-notice]').hasAttribute('data-idle'), { timeout: 3000 });
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.hasAttribute('data-album-delete')), true);
        });

        await run('Ctrl+Z atkuria ir perkelia fokusą į pirmą grąžintą', { path: 'select' }, async (page, problems) => {
            await tap(page, 3);
            await press(page, 'Delete');
            await settled(page, 11);
            await press(page, 'KeyZ', 'Control');
            await settled(page, 12);
            is(problems, 'atkurta', await shown(page), all);
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.value), 'p3');
            // Nebėra ko atkurti – klavišas nieko nesiunčia.
            await press(page, 'KeyZ', 'Control');
            is(problems, 'užklausos', album.log.length, 2);
        });

        await run('kitas pranešimas „Atkurti“ neištrina, o kol trinama – jis nespaudžiamas', { path: 'select' }, async (page, problems) => {
            await tap(page, 0);
            await press(page, 'Delete');
            await settled(page, 11);
            let release;
            album.wait = new Promise((resolve) => { release = resolve; });
            album.fail = [500, {}];
            await tap(page, 1);
            await press(page, 'Delete');
            is(problems, 'mygtukai', await page.$$eval('[data-album-selection] button', (all) => all.every((b) => b.disabled)), true);
            await page.click('[data-album-action]');
            is(problems, 'pasiūlymas lieka', await said(page), 'Ištrinta nuotraukų: 1');
            release();
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Nepavyko išsaugoti.', { timeout: 3000 });
            is(problems, 'užklausos', album.log.length, 2);
            // Klaidos pranešimas trunka sekundę (data-seconds), po jo „Atkurti“ grįžta.
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Ištrinta nuotraukų: 1', { timeout: 3000 });
            album.wait = album.fail = null;
            await page.click('[data-album-action]');
            await settled(page, 12);
        });

        await run('svečio skaičius, failų vardai ir viršelis atnaujinami iš atsakymo', { path: 'select' }, async (page, problems) => {
            const cover = () => page.$eval('[data-album-cover]', (el) => [...el.children].map((c) => c.hidden ? '-' : (c.getAttribute('src') ?? c.textContent)).join(' '));
            album.extra = { guests: { g1: { count: 1, names: 'b.jpg' } }, cover: { id: 'p1', name: 'nauja.jpg', thumb: '/nauja.jpg' } };
            await tap(page, 0);
            await press(page, 'Delete');
            await settled(page, 11);
            is(problems, 'svečias', await text(page, '[data-album-number="guest:g1"]'), '1');
            is(problems, 'vardai', await page.$eval('#album-file-names', (el) => el.textContent), 'b.jpg');
            is(problems, 'viršelis', await cover(), '/nauja.jpg nauja.jpg');
            album.extra = { cover: null };
            await tap(page, 1);
            await press(page, 'Delete');
            await settled(page, 10);
            is(problems, 'svečio nebėra', await text(page, '[data-album-number="guest:g1"]'), '0');
            is(problems, 'viršelio nebėra', await cover(), '- -');
        });

        await run('serveris ištrynė mažiau, nei prašyta – ekraną perkrauna', { path: 'select' }, async (page) => {
            album.short = 1;
            await tap(page, 0);
            await Promise.all([page.waitForNavigation({ timeout: 4000 }), press(page, 'Delete')]);
        });

        await run('pasibaigusi sesija perkrauna puslapį', { path: 'select' }, async (page) => {
            album.fail = [419, {}];
            await tap(page, 0);
            await Promise.all([page.waitForNavigation({ timeout: 4000 }), press(page, 'Delete')]);
        });

        await run('antras trynimas turi savo „Atkurti“, o tuščią ekraną po jo perkrauna', { path: 'select?undo=1' }, async (page, problems) => {
            await tap(page, 0);
            await press(page, 'Delete');
            await settled(page, 11);
            // Po trynimo fokusas lieka tinklelyje.
            await press(page, 'KeyA', 'Control');
            await press(page, 'Delete');
            await settled(page, 0);
            await new Promise((resolve) => setTimeout(resolve, 300));
            is(problems, 'pranešimas', await said(page), 'Ištrinta nuotraukų: 11');
            is(problems, 'mygtukas', await text(page, '[data-album-action]'), 'Atkurti');
            await page.waitForNavigation({ timeout: 4000 });
        });

        const sent = () => album.log.map((e) => `${e.pathname} ${JSON.stringify(e.body)}`).join('; ');
        const moved = (page, count) => page.waitForFunction((n) => document.querySelector('[data-album-mode]').value === 'manual' && !document.querySelector('[data-album-move]').disabled, { timeout: 3000 }, count);

        await run('perkėlimas į pradžią ir į pabaigą: skyriaus viduje, ta pačia tarpusavio tvarka', { path: 'select' }, async (page, problems) => {
            await tap(page, 1);
            await tap(page, 3, { key: 'Control' });
            await tap(page, 8, { key: 'Control' });
            await page.focus('[data-album-move="start"]');
            await page.keyboard.press('Enter');
            await moved(page);
            is(problems, 'pradžia', await shown(page), 'p1 p3 p0 p2 p4 p5 p8 p6 p7 p9 p10 p11');
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.dataset.albumMove), 'start');
            await page.click('[data-album-move="end"]');
            await page.waitForFunction(() => document.querySelector('input[name="photos[]"]').value === 'p0' && !document.querySelector('[data-album-move]').disabled, { timeout: 3000 });
            is(problems, 'pabaiga', await shown(page), 'p0 p2 p4 p5 p1 p3 p6 p7 p9 p10 p11 p8');
            is(problems, 'užklausos', sent(), '/move {"photos":["p1","p3","p8"],"to":"start"}; /move {"photos":["p1","p3","p8"],"to":"end"}');
            is(problems, 'žymėjimas', await picked(page), 'p1 p3 p8');
        });

        const reloads = (page, act) => Promise.all([page.waitForNavigation({ timeout: 4000 }), act()]);

        await run('į skyrių: iš lango, ekraną perkrauna, „Atkurti“ grąžina', { path: 'select?sections' }, async (page, problems) => {
            await tap(page, 1);
            await tap(page, 3, { key: 'Control' });
            await page.click('[data-album-section-open]');
            await reloads(page, () => page.click('[data-album-section-to="Ceremonija"]'));
            is(problems, 'pranešimas', await said(page), 'Perkelta nuotraukų: 2');
            is(problems, 'žymėjimas', await picked(page), '');
            await reloads(page, () => page.click('[data-album-action]'));
            is(problems, 'po „Atkurti“', await said(page), null);
            is(problems, 'užklausos', sent(), '/section {"photos":["p1","p3"],"section":"Ceremonija"}; /section/undo {"undo":"zyme"}');
        });

        await run('naujas skyrius: Enter lauke; netinkamo vardo tekstas matomas; niekur neperkėlus neperkrauna', { path: 'select?sections' }, async (page, problems) => {
            const add = async (name) => {
                await page.click('[data-album-section-open]');
                await page.$eval('#album-new-section', (el) => { el.value = ''; });
                await page.type('#album-new-section', name);
                await page.keyboard.press('Enter');
            };
            await tap(page, 2);
            await add('   ');
            is(problems, 'tuščias', `${album.log.length} ${await page.$eval('[data-album-section-dialog]', (el) => el.open)}`, '0 true');
            await page.click('[data-album-section-close]');
            album.fail = [422, { message: 'x', errors: { section: ['Netinkamas vardas.'] } }];
            await add('a/b');
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Netinkamas vardas.', { timeout: 3000 });
            is(problems, 'žymėjimas lieka', await picked(page), 'p2');
            album.fail = null;
            album.short = 1;
            await add('Ceremonija');
            await page.waitForFunction(() => !document.querySelector('[data-album-section-open]').disabled, { timeout: 3000 });
            is(problems, 'jau ten', await said(page), 'Jau ten.');
            is(problems, 'be „Atkurti“', await page.$eval('[data-album-action]', (el) => el.hidden), true);
            album.short = 0;
            await reloads(page, () => add(' Šokiai '));
            is(problems, 'vardas', album.log.at(-1).body.section, 'Šokiai');
        });

        const drag = async (page, i) => {
            const from = await frame(page, i);
            const to = await page.$eval('[data-album-drop]', (el) => { const r = el.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
            await page.mouse.move(from.x + from.w / 2, from.y + from.h / 2);
            await page.mouse.down();
            await page.mouse.move(from.x + from.w / 2 - 20, from.y + from.h / 2, { steps: 3 });
            await page.mouse.move(to.x, to.y, { steps: 5 });
            await page.mouse.move(to.x + 3, to.y, { steps: 3 }); // „dragover“ ateina tik judant virš tikslo
            await page.mouse.up();
        };

        await run('kitame lange ištrinta nuotrauka: pasenęs ekranas perkraunamas', { path: 'select?sections' }, async (page) => {
            album.fail = [422, { errors: { photos: ['x'] } }];
            await tap(page, 1);
            await page.click('[data-album-section-open]');
            await reloads(page, () => page.click('[data-album-section-to="Ceremonija"]'));
        });

        await run('pele ant skyriaus: tempiant pažymėtą keliauja visa grupė', { path: 'select?sections' }, async (page, problems) => {
            await tap(page, 0);
            await tap(page, 2, { key: 'Control' });
            await reloads(page, () => drag(page, 2));
            is(problems, 'grupė', sent(), '/section {"photos":["p0","p2"],"section":"Ceremonija"}');
        });

        await run('pele ant skyriaus: tempiant nepažymėtą keliauja tik ji', { path: 'select?sections' }, async (page, problems) => {
            await tap(page, 0);
            await reloads(page, () => drag(page, 4));
            is(problems, 'viena', sent(), '/section {"photos":["p4"],"section":"Ceremonija"}');
        });

        await run('telefone „Į skyrių…“ veikia ir penki veiksmai telpa', { path: 'select?sections', width: 360, touch: true }, async (page, problems) => {
            await page.click('[data-album-mark]');
            is(problems, 'be nuotraukų', await page.$eval('[data-album-section-open]', (el) => el.disabled), true);
            await page.tap('input[value="p1"]');
            is(problems, 'plotis', await page.evaluate(() => document.documentElement.scrollWidth <= 360 && [...document.querySelectorAll('.album__picked button')].every((b) => { const r = b.getBoundingClientRect(); return r.left >= 0 && r.right <= 360 && r.height >= 44; })), true);
            await page.click('[data-album-section-open]');
            is(problems, 'langas apačioje', await page.$eval('[data-album-section-dialog]', (el) => Math.round(innerHeight - el.getBoundingClientRect().bottom)), 0);
            await reloads(page, () => page.click('[data-album-section-to=""]'));
            is(problems, 'pranešimas', await said(page), 'Perkelta nuotraukų: 1');
        });

        await run('kita tvarka išsaugoma ir ekranas perkraunamas; po klaidos grįžta buvusi', { path: 'select' }, async (page, problems) => {
            album.fail = [500, {}];
            await page.select('[data-album-mode]', 'time');
            await page.waitForFunction(() => document.querySelector('[data-album-mode]').value === 'name', { timeout: 3000 });
            is(problems, 'klaida', await said(page), 'Nepavyko išsaugoti.');
            album.fail = null;
            await Promise.all([page.waitForNavigation({ timeout: 4000 }), page.select('[data-album-mode]', 'time')]);
            is(problems, 'užklausa', `${album.log.at(-1).pathname} ${album.log.at(-1).body.mode}`, '/order time');
        });

        await run('po perkėlimo „Atkurti“ vietas nupiešia serveris', { path: 'select' }, async (page) => {
            await tap(page, 1);
            await press(page, 'Delete');
            await settled(page, 11);
            await tap(page, 2);
            await page.click('[data-album-move="start"]');
            await moved(page);
            await Promise.all([page.waitForNavigation({ timeout: 4000 }), press(page, 'KeyZ', 'Control')]);
        });

        await run('viršelis: tik vienai pažymėtai, ženklas ir nustatymų miniatiūra', { path: 'select' }, async (page, problems) => {
            const marked = () => page.$$eval('.album__cover-mark', (all) => all.map((m, i) => (m.hidden ? null : i)).filter((i) => i !== null).join(' '));
            const offered = () => page.$eval('[data-album-cover-set]', (el) => !el.hidden && el.getClientRects().length > 0);
            await tap(page, 2);
            await tap(page, 4, { key: 'Control' });
            is(problems, 'dviem', await offered(), false);
            await tap(page, 4);
            is(problems, 'vienai', await offered(), true);
            await page.click('[data-album-cover-set]');
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Viršelis pakeistas.', { timeout: 3000 });
            is(problems, 'ženklas', await marked(), '4');
            is(problems, 'miniatiūra', await page.$eval('[data-album-cover] img', (el) => el.getAttribute('src')), '/thumb/p4.jpg');
            is(problems, 'vardas', await text(page, '[data-album-cover] span'), 'IMG_4.jpg');
        });

        const viewer = (page) => page.$eval('[data-album-viewer]', (el) => el.open ? el.querySelector('[data-album-viewer-count]').textContent + ' ' + el.querySelector('[data-album-viewer-image]').getAttribute('src') : null);

        await run('peržiūra: dvigubas paspaudimas, rodyklės, uždarius pažymėta paskutinė rodyta', { path: 'select' }, async (page, problems) => {
            const box = await frame(page, 2);
            await page.mouse.click(box.x + box.w / 2, box.y + box.h / 2, { count: 2 });
            is(problems, 'atidaryta', await viewer(page), '3 iš 12 /view/p2.jpg');
            is(problems, 'žymėjimas po dvigubo', await picked(page), 'p2');
            await press(page, 'ArrowRight');
            is(problems, 'kita', await viewer(page), '4 iš 12 /view/p3.jpg');
            await press(page, 'Delete');
            is(problems, 'Delete peržiūroje netrina', album.log.length, 0);
            await press(page, 'Space');
            is(problems, 'uždaryta', await viewer(page), null);
            // „close“ įvykis ateina po atskira užduotimi.
            await page.waitForFunction(() => document.activeElement.value === 'p3', { timeout: 3000 });
            is(problems, 'pažymėta rodyta', await picked(page), 'p3');
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.value), 'p3');
        });

        await run('peržiūra: tarpas atidaro, „Uždaryti“ uždaro, o liečiamame ekrane jos nėra', { path: 'select' }, async (page, problems) => {
            await tap(page, 5);
            await press(page, 'Space');
            is(problems, 'tarpas', await viewer(page), '6 iš 12 /view/p5.jpg');
            is(problems, 'žymėjimas', await picked(page), 'p5');
            await page.click('[data-album-viewer-close]');
            is(problems, 'uždaryta', await viewer(page), null);
        });

        const dbl = async (page, i) => { const box = await frame(page, i); await page.mouse.click(box.x + box.w / 2, box.y + box.h / 2, { count: 2 }); };

        await run('peržiūra: nuėjus mygtuku iki krašto klavišai veikia; Esc uždaro', { path: 'select' }, async (page, problems) => {
            await dbl(page, 10);
            await page.click('[data-album-viewer-next]');
            is(problems, 'paskutinė', await viewer(page), '12 iš 12 /view/p11.jpg');
            await press(page, 'ArrowLeft');
            is(problems, 'kairėn', await viewer(page), '11 iš 12 /view/p10.jpg');
            await press(page, 'ArrowRight');
            await page.focus('[data-album-viewer-prev]');
            for (let i = 0; i < 11; i += 1) await press(page, 'Enter');
            is(problems, 'pirma', await viewer(page), '1 iš 12 /view/p0.jpg');
            await press(page, 'ArrowRight');
            is(problems, 'dešinėn', await viewer(page), '2 iš 12 /view/p1.jpg');
            await press(page, 'Escape');
            is(problems, 'Esc', await viewer(page), null);
        });

        await run('dvigubas paspaudimas: pažymėtos nenuima, su Ctrl neatidaro; kelių pažymėtų vartymas nenuima', { path: 'select' }, async (page, problems) => {
            await tap(page, 2);
            await new Promise((resolve) => setTimeout(resolve, 600));
            await dbl(page, 2);
            is(problems, 'atidaryta', await viewer(page), '3 iš 12 /view/p2.jpg');
            is(problems, 'pažymėta', await picked(page), 'p2');
            await press(page, 'Escape');
            await tap(page, 4, { key: 'Control' });
            await new Promise((resolve) => setTimeout(resolve, 600));
            await page.keyboard.down('Control');
            await dbl(page, 6);
            await page.keyboard.up('Control');
            is(problems, 'su Ctrl', await viewer(page), null);
            await press(page, 'Space');
            await press(page, 'ArrowRight');
            await press(page, 'Escape');
            await new Promise((resolve) => setTimeout(resolve, 100));
            is(problems, 'keli lieka', await picked(page), 'p2 p4');
        });

        await run('kol trinama, peržiūra neatidaroma', { path: 'select' }, async (page, problems) => {
            let release;
            album.wait = new Promise((resolve) => { release = resolve; });
            await tap(page, 1);
            await press(page, 'Delete');
            await press(page, 'Space');
            is(problems, 'peržiūra', await viewer(page), null);
            release();
            await settled(page, 11);
        });

        await run('perkėlimo ir viršelio klaida nieko nekeičia', { path: 'select' }, async (page, problems) => {
            album.fail = [500, {}];
            await tap(page, 3);
            await page.click('[data-album-move="start"]');
            await page.waitForFunction(() => document.querySelector('[data-album-said]').textContent === 'Nepavyko išsaugoti.', { timeout: 3000 });
            is(problems, 'tvarka', await shown(page), all);
            await page.click('[data-album-cover-set]');
            await page.waitForFunction(() => !document.querySelector('[data-album-cover-set]').disabled, { timeout: 3000 });
            is(problems, 'viršelio ženklas', await page.$$eval('.album__cover-mark', (marks) => marks.every((m) => m.hidden)), true);
            is(problems, 'žymėjimas', await picked(page), 'p3');
        });

        await run('liečiamame ekrane dvigubas paspaudimas peržiūros neatidaro', { path: 'select', width: 1180, touch: true }, async (page, problems) => {
            const box = await frame(page, 2);
            await page.mouse.click(box.x + box.w / 2, box.y + box.h / 2, { count: 2 });
            is(problems, 'peržiūra', await viewer(page), null);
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

        await run('telefone be JS – įprasti varneliai ir forma su patvirtinimu', { path: 'select', width: 390, js: false }, async (page, problems) => {
            await page.click('.album__tile');
            is(problems, 'pažymėta', await picked(page), 'p0');
            const seen = await page.evaluate(() => ['[data-album-selection]', '[data-album-mark]', '.album__delete'].map((q) => document.querySelector(q).getClientRects().length > 0).join(' '));
            is(problems, 'juosta, „Žymėti“, forma', seen, 'false false true');
        });

        await run('telefone palietimas atidaro nuotrauką, o varneliai – tik režime „Žymėti“', { path: 'select', width: 390, touch: true }, async (page, problems) => {
            const seen = () => page.evaluate(() => [getComputedStyle(document.querySelector('input[value="p3"]')).opacity, ...['[data-album-selection]', '.album__delete'].map((q) => document.querySelector(q).getClientRects().length > 0)].join(' '));
            const off = () => page.$$eval('[data-album-selection] button', (all) => all.map((b) => (b.disabled ? '-' : '+')).join(''));
            is(problems, 'be režimo', await seen(), '0 false false');
            await tap(page, 2);
            is(problems, 'palietus', await viewer(page), '3 iš 12 /view/p2.jpg');
            is(problems, 'nepažymėta', await picked(page), '');
            await page.click('[data-album-viewer-next]');
            await page.click('[data-album-viewer-close]');
            await new Promise((resolve) => setTimeout(resolve, 100));
            is(problems, 'po peržiūros', await picked(page), '');

            await page.click('[data-album-mark]');
            is(problems, 'režimas', await seen(), '1 true false');
            is(problems, 'skaičius', await text(page, '[data-album-count]'), 'Pažymėta: 0');
            is(problems, 'nieko nepažymėjus', await off(), '----+');
            await tap(page, 2);
            is(problems, 'peržiūra neatidaro', await viewer(page), null);
            is(problems, 'vienai', await off(), '+++++');
            await tap(page, 3);
            is(problems, 'dviem', await off(), '++-++');
            is(problems, 'pažymėta', await picked(page), 'p2 p3');
            // Antraštė viršuje, veiksmai apačioje.
            const places = await page.evaluate(() => [Math.round(document.querySelector('[data-album-selection]').getBoundingClientRect().top), Math.round(innerHeight - document.querySelector('.album__picked').getBoundingClientRect().bottom)].join(' '));
            is(problems, 'vietos', places, '0 0');
            await page.click('[data-album-delete]');
            await settled(page, 10);
            is(problems, 'užklausa', sent(), '/delete {"photos":["p2","p3"],"confirm":1}');
            is(problems, 'po trynimo', await text(page, '[data-album-count]'), 'Pažymėta: 0');
            const gap = await page.evaluate(() => Math.round(document.querySelector('.album__picked').getBoundingClientRect().top - document.querySelector('[data-album-notice]').getBoundingClientRect().bottom));
            if (gap < 0) problems.push(`pranešimas lenda po juosta: ${gap}`);
            await page.click('[data-album-action]');
            await settled(page, 12);

            await tap(page, 1);
            await page.click('[data-album-clear]');
            is(problems, '„Baigti“', await seen(), '0 false false');
            is(problems, 'nuimta', await picked(page), '');
            is(problems, 'fokusas', await page.evaluate(() => document.activeElement.hasAttribute('data-album-mark')), true);
        });

        // Lapas įvažiuoja iš apačios – spausti galima tik pasibaigus animacijai.
        const shareOpen = async (page) => {
            await page.click('.album__share');
            await page.evaluate(() => Promise.all(document.querySelector('#share').getAnimations().map((animation) => animation.finished)));
        };
        const offered = (page) => page.evaluate(() => document.querySelector('.share__send').getClientRects().length > 0);

        await run('telefone „Bendrinti“ lange „Nusiųsti klientui“ atiduoda sistemai kliento tekstą', { width: 390, touch: true, share: true }, async (page, problems) => {
            await shareOpen(page);
            is(problems, 'siūloma', await offered(page), true);
            await page.click('[data-album-send]');
            is(problems, 'perduota', await page.evaluate(() => JSON.stringify(window.shared)), '[{"text":"Sveiki, štai jūsų nuotraukos"}]');
        });

        await run('be sistemos meniu „Nusiųsti klientui“ lange nerodomas', { width: 390, touch: true, share: false }, async (page, problems) => {
            await shareOpen(page);
            is(problems, 'siūloma', await offered(page), false);
        });

        await run('keičiant plotį pažymėjimas lieka: plačiame be režimo, siaurame – „Žymėti“', { path: 'select', width: 800 }, async (page, problems) => {
            const selecting = () => page.evaluate(() => document.documentElement.hasAttribute('data-album-selecting'));
            await page.click('[data-album-mark]');
            await tap(page, 1);
            await page.setViewport({ width: 1280, height: 800 });
            await page.waitForFunction(() => !document.documentElement.hasAttribute('data-album-selecting'), { timeout: 3000 });
            is(problems, 'plačiame', await picked(page), 'p1');
            await page.setViewport({ width: 800, height: 800 });
            await page.waitForFunction(() => document.documentElement.hasAttribute('data-album-selecting'), { timeout: 3000 });
            is(problems, 'siaurame', `${await picked(page)} ${await selecting()} ${await text(page, '[data-album-count]')}`, 'p1 true Pažymėta: 1');
        });

        await run('telefone atšaukus ar dukart palietus „Nusiųsti klientui“ – tyla, o klaida parodo tekstą', { width: 390, touch: true, share: true }, async (page, problems) => {
            const fail = async (name) => {
                await page.evaluate((error) => { navigator.share = () => Promise.reject(Object.assign(new Error('x'), { name: error })); }, name);
                await shareOpen(page);
                await page.click('[data-album-send]');
                await new Promise((resolve) => setTimeout(resolve, 100));
            };
            await fail('AbortError');
            await expect(page, problems, 'atšaukta', { notice: null });
            await fail('InvalidStateError');
            await expect(page, problems, 'dukart', { notice: null });
            await fail('NotAllowedError');
            await expect(page, problems, 'klaida', { notice: 'Nukopijuok pats.' });
        });

        await run('telefone be kliento teksto siunčiamas adresas', { width: 390, touch: true, share: true }, async (page, problems) => {
            await page.$eval('#album-message', (el) => el.remove());
            await shareOpen(page);
            await page.click('[data-album-send]');
            is(problems, 'perduota', await page.evaluate(() => JSON.stringify(window.shared)), '[{"text":"https://ftd.example.test/jonas/rasa"}]');
        });

        await run('800 nuotraukų: pažymėti viską, ištrinti ir atkurti', { path: 'select?n=800' }, async (page, problems) => {
            await tap(page, 0);
            const start = Date.now();
            await press(page, 'KeyA', 'Control');
            await press(page, 'Delete');
            await settled(page, 0);
            await page.click('[data-album-action]');
            await settled(page, 800);
            const took = Date.now() - start;
            if (took > 8000) problems.push(`truko ${took} ms`);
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
