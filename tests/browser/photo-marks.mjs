/*
 * Nuotraukos ekranas: dvigubas bakstelėjimas (gestures.js) parodo didelę širdelę tik tada, kai favorites.js žymą uždėjo.
 * Be el. pašto atsidaro langas, pilname sąraše rodomas pranešimas – širdelės tada nėra. Kita ekrano elgsena – photo.mjs.
 *
 *   CHROME=/kelias/iki/chrome node photo-marks.mjs
 */
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const PUBLIC = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../public');
const FILES = { '/js/favorites.js': 'application/javascript; charset=utf-8', '/js/viewer.js': 'application/javascript; charset=utf-8', '/js/gestures.js': 'application/javascript; charset=utf-8', '/css/ftdsk.css': 'text/css' };
const LIMIT = 'Jau pažymėta :limit iš :limit.';
const config = (id, value) => `<script type="application/json" id="${id}">${JSON.stringify(value)}</script>`;

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/css/ftdsk.css"></head><body class="viewer">
    <main class="viewer__frame"><img class="viewer__image" src="/photo.svg" width="600" height="900" style="--ratio: 0.6667" alt=""></main>
    <div class="viewer__chrome"><a class="link viewer__back" href="/g">Visos</a><span class="viewer__position">1 / 1</span>
        <div class="viewer__mark"><button class="heart" type="button" data-heart="p1" aria-pressed="false" hidden><svg class="heart__icon" viewBox="0 0 24 24"><path d="M2 2h9v9z"/></svg></button></div>
        <div class="favorites__bar" id="favorites-bar" hidden><p class="favorites__status" id="favorites-status" role="status" hidden></p><button type="button" id="favorites-reload" hidden>R</button></div>
        <nav class="viewer__nav"></nav></div>
    <dialog class="dialog" id="favorites-dialog"><form id="favorites-form"><p id="favorites-dialog-lead"></p><input id="favorites-email-input" type="email" required><p id="favorites-dialog-error" hidden></p><button type="submit">OK</button><button type="button" id="favorites-dialog-cancel">X</button></form></dialog>
    ${config('favorites-config', { csrf: 'x', page: 'photo', texts: { counter: ':count / :limit', change: ':email', limit_full: LIMIT }, urls: { state: '/g/favorites', guest: '/g/guest', submit: '/g/submit', mark: '/g/mark/{photo}' } })}<script src="/js/favorites.js" defer></script>
    ${config('viewer-config', { sheet_quiet_ms: 350, swipe_distance: 0.22, swipe_speed: 0.45, edge_resistance: 0.25, back_edge_px: 24, drag_slop_px: 8, tap_ms: 500, double_tap_ms: 320, double_tap_px: 40, burst_ms: 420, down_px: 100, max_zoom: 4 })}
    <script src="/js/viewer.js" defer></script><script src="/js/gestures.js" defer></script></body></html>`;

const ona = { email: 'ona@example.test' };
const CASES = [
    ['be el. pašto', { guest: null, list: null, marks: [] }, { burst: false, pressed: 'false', dialog: true, status: '', sent: 0 }],
    ['sąrašas pilnas', { guest: ona, list: { limit: 1, count: 1, instruction: null, submitted: false }, marks: ['p2'] }, { burst: false, pressed: 'false', dialog: false, status: 'Jau pažymėta 1 iš 1.', sent: 0 }],
    ['galima žymėti', { guest: ona, list: null, marks: [] }, { burst: true, pressed: 'true', dialog: false, status: '', sent: 1 }],
    ['jau pažymėta', { guest: ona, list: null, marks: ['p1'] }, { burst: true, pressed: 'true', dialog: false, status: '', sent: 0 }],
];

export async function photoMarksChecks(browser) {
    let state = null;
    let sent = 0;
    let failed = 0;
    const server = http.createServer((req, res) => {
        const { pathname } = new URL(req.url, 'http://127.0.0.1');
        const send = (type, body) => { res.writeHead(200, { 'Content-Type': type }); res.end(body); };

        if (FILES[pathname]) return send(FILES[pathname], fs.readFileSync(path.join(PUBLIC, pathname)));
        if (pathname === '/p/1') return send('text/html; charset=utf-8', HTML);
        if (pathname === '/photo.svg') return send('image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="900"><rect width="600" height="900" fill="#789"/></svg>');
        if (pathname === '/g/favorites') return send('application/json', JSON.stringify({ ask: 'action', ...state }));
        if (pathname === '/g/mark/p1') { sent += 1; return send('application/json', JSON.stringify({ marked: true, count: 1, limit: null })); }
        res.writeHead(204);
        res.end();
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));

    for (const [name, now, wanted] of CASES) {
        state = now;
        sent = 0;
        const page = await browser.newPage();
        const problems = [];
        page.on('pageerror', (error) => problems.push(`klaida: ${error.message}`));
        try {
            await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
            await page.goto(`http://127.0.0.1:${server.address().port}/p/1`, { waitUntil: 'load' });
            await page.waitForSelector('.heart:not([hidden])');
            await page.touchscreen.tap(195, 400);
            await page.touchscreen.tap(195, 400);
            const seen = await page.evaluate(() => ({
                burst: document.querySelector('.viewer__burst') !== null,
                pressed: document.querySelector('.heart').getAttribute('aria-pressed'),
                dialog: document.getElementById('favorites-dialog').open,
                status: document.getElementById('favorites-status').textContent,
            }));
            await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 60)));
            if (JSON.stringify({ ...seen, sent }) !== JSON.stringify(wanted)) problems.push(JSON.stringify({ ...seen, sent }));
        } catch (error) {
            problems.push(error.message);
        }
        await page.close();
        failed += problems.length === 0 ? 0 : 1;
        console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  dvigubas bakstelėjimas: ${name}${problems.map((p) => `\n      ${p}`).join('')}`);
    }
    // Naršyklė kartais laiko atvirą ryšį, kuriuo nieko neatsiuntė: server.close() jo lauktų be galo.
    await new Promise((resolve) => { server.close(resolve); server.closeAllConnections(); });

    return failed;
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
    const failed = await photoMarksChecks(browser);
    await browser.close();
    process.exit(failed === 0 ? 0 : 1);
}
