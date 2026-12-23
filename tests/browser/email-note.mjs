/*
 * Paaiškinimas po svečio el. pašto lauku (gallery/partials/email-note.blade.php) su nuoroda į privatumo politiką: kai PIN
 * langas el. pašto bloką paslepia, nuoroda dingsta kartu su juo ir Tab ratas (favorites.js, trapTab) jos nebeskaičiuoja.
 *
 *   CHROME=/kelias/iki/chrome node email-note.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const FILES = { '/js/favorites.js': 'application/javascript; charset=utf-8', '/js/pin.js': 'application/javascript; charset=utf-8', '/css/ftdsk.css': 'text/css' };
const CSP = "default-src 'self'; script-src 'self'; style-src-elem 'self'; style-src-attr 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'";

const note = (id) => `<p class="muted small" id="${id}">Tavo el. paštą matys tik fotografas. Daugiau – <a href="/privatumas" target="_blank" rel="noopener">privatumo politikoje</a>.</p>`;
const config = (id, value) => `<script type="application/json" id="${id}">${JSON.stringify(value)}</script>`;

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><link rel="stylesheet" href="/css/ftdsk.css"></head><body>
    <a class="link" id="zip" href="/g/zip" data-needs-pin>Atsisiųsti</a>
    <div id="favorites-bar" hidden><p id="favorites-status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
    <dialog class="dialog" id="favorites-dialog"><form class="dialog__body" id="favorites-form"><p id="favorites-dialog-lead"></p>
        <input class="field" id="favorites-email-input" type="email" required aria-describedby="favorites-email-note">${note('favorites-email-note')}
        <p id="favorites-dialog-error" hidden></p><button class="button" type="submit">OK</button><button class="link" type="button" id="favorites-dialog-cancel">X</button></form></dialog>
    ${config('favorites-config', { csrf: 'x', page: 'grid', texts: {}, urls: { state: '/g/favorites', guest: '/g/guest', submit: '/g/submit', mark: '/g/{photo}' } })}<script src="/js/favorites.js" defer></script>
    <dialog class="dialog dialog--pin" id="pin-dialog"><form class="dialog__body" id="pin-form"><h2 id="pin-title" tabindex="-1"></h2><p id="pin-lead"></p>
        <div class="dialog__field" id="pin-code"><input class="field field--pin" id="pin-input" required></div><p id="pin-error" hidden></p>
        <div class="dialog__field" id="pin-email" hidden><input class="field field--email" id="pin-email-input" type="email" required disabled>${note('pin-email-note')}</div><p id="pin-email-error" hidden></p>
        <p id="pin-note" hidden></p><p id="pin-status" role="status"></p>
        <div class="actions"><button class="button" type="submit" id="pin-primary"></button><button class="link link--button" type="button" id="pin-secondary"></button></div>
        <a class="link" id="pin-web" href="/g/zip-web">Be PIN</a></form></dialog>
    ${config('pin-config', { url: '/g/pin', email: true, digits: 4, texts: { title: 'PIN', both_title: 'PIN', close: 'Uždaryti', cancel: 'Atšaukti', download: 'Atsisiųsti', checking: 'Tikrinama' } })}<script src="/js/pin.js" defer></script>
    </body></html>`;

function startServer() {
    const server = http.createServer((req, res) => {
        const { pathname } = new URL(req.url, 'http://127.0.0.1');
        const send = (status, type, body, headers = {}) => { res.writeHead(status, { 'Content-Type': type, ...headers }); res.end(body); };

        if (FILES[pathname]) return send(200, FILES[pathname], fs.readFileSync(path.join(ROOT, 'public', pathname)));
        if (pathname === '/g') return send(200, 'text/html; charset=utf-8', HTML, { 'Content-Security-Policy': CSP });
        if (pathname === '/g/favorites') return send(200, 'application/json', JSON.stringify({ guest: null, ask: 'download', marks: [], list: null }));
        if (pathname === '/g/pin') return send(429, 'application/json', JSON.stringify({ error: 'pin_too_many', message: 'Per daug bandymų.' }));
        send(204, 'text/plain');
    });

    return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

export async function emailNoteChecks(browser) {
    const server = await startServer();
    const page = await browser.newPage();
    const problems = [];
    page.on('pageerror', (error) => problems.push(`klaida: ${error.message}`));

    const press = async (keys) => {
        const seen = [];
        for (const key of keys) {
            if (key === 'Shift+Tab') { await page.keyboard.down('Shift'); await page.keyboard.press('Tab'); await page.keyboard.up('Shift'); } else await page.keyboard.press(key);
            seen.push(await page.evaluate(() => document.activeElement.id || document.activeElement.textContent));
        }

        return seen.join(' → ');
    };
    const expect = (step, now, wanted) => { if (now !== wanted) problems.push(`${step}: ${now}, laukta ${wanted}`); };

    try {
        await page.goto(`http://127.0.0.1:${server.address().port}/g`, { waitUntil: 'networkidle0' });
        await page.click('#zip');
        await page.waitForSelector('#pin-dialog[open]');
        expect('kol laukas matomas, nuoroda rate yra', await press(['Tab', 'Tab', 'Tab', 'Tab', 'Tab', 'Tab']), 'pin-email-input → privatumo politikoje → pin-primary → pin-secondary → pin-web → pin-input');

        await page.type('#pin-input', '0427');
        await page.type('#pin-email-input', 'ona@example.test');
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.getElementById('pin-email').hidden && document.activeElement.id === 'pin-primary');
        expect('po ribos lieka tik matomi mygtukai', await press(['Tab', 'Tab', 'Shift+Tab']), 'pin-web → pin-primary → pin-web');
    } catch (error) {
        problems.push(error.message);
    }
    await page.close();
    // Naršyklė kartais laiko atvirą ryšį, kuriuo nieko neatsiuntė: server.close() jo lauktų be galo.
    await new Promise((resolve) => { server.close(resolve); server.closeAllConnections(); });
    console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  paaiškinimas prie el. pašto: paslėpta nuoroda nestabdo Tab rato${problems.map((p) => `\n      ${p}`).join('')}`);

    return problems.length === 0 ? 0 : 1;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await emailNoteChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
