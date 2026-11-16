/*
 * Naršyklės testas įkėlimo ekranui (B-02, PR 2, priėmimo punktai 1–6).
 *
 * Dirba prieš tikrą vietinę aplinką (make up): programa, PostgreSQL ir S3 konteineris.
 * Failai generuojami – atsitiktiniai baitai su nuotraukų plėtiniais; tikrų nuotraukų čia nėra.
 *
 *   INVITE_URL=$(docker compose exec -T app php artisan ftdsk:invite) node upload.mjs
 *
 * Aplinkos kintamieji: FILES (453), FILE_MB (5), CHROME (kelias iki Chrome), SHOTS (aplankas ekrano nuotraukoms).
 */
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import puppeteer from 'puppeteer-core';

const FILES = Number(process.env.FILES || 453);
const FILE_BYTES = Math.round(Number(process.env.FILE_MB || 5) * 1024 * 1024);
const APP = 'http://localhost:8000';
const S3 = 'http://localhost:9000';
const shots = process.env.SHOTS || '';
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'ftdsk-upload-'));

const results = [];

function check(name, ok, detail = '') {
    results.push(ok);
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${detail === '' ? '' : `  [${detail}]`}`);
}

function sql(query) {
    return execFileSync('docker', ['compose', 'exec', '-T', 'postgres', 'psql', '-U', 'ftdsk', '-d', 'ftdsk', '-At', '-c', query], {
        encoding: 'utf8',
    }).trim();
}

/** Aplankas su sugeneruotais failais; kas dešimtas – poaplankyje. */
function folder(name, count, bytes) {
    const dir = path.join(root, name);

    fs.mkdirSync(path.join(dir, 'sub'), { recursive: true });

    for (let i = 1; i <= count; i++) {
        const file = `IMG_${String(i).padStart(4, '0')}.jpg`;

        fs.writeFileSync(path.join(dir, i % 10 === 0 ? 'sub' : '', file), crypto.randomBytes(bytes + i));
    }

    return dir;
}

const browser = await puppeteer.launch({
    executablePath: process.env.CHROME || '/usr/bin/google-chrome',
    headless: true,
    args: ['--no-sandbox'],
    // Laukiama iki keliolikos minučių (2,25 GB), todėl protokolo laiko riba išjungta.
    protocolTimeout: 0,
});

/** Visos naršyklės užklausos: iš jų matyti, kur keliauja failų baitai. */
const requests = [];
// Kiek klaidų iš naršyklės jau išspausdinta (kad žurnalas neišsipūstų).
let noted = 0;

async function openPage(url) {
    const page = await browser.newPage();

    await page.setViewport({ width: 1280, height: 720 });
    page.on('dialog', (dialog) => dialog.accept());
    page.on('pageerror', (error) => console.log(`  [page error] ${error.message}`));
    page.on('console', (message) => {
        if (message.type() === 'error' && noted++ < 40) {
            console.log(`  [console] ${message.text().slice(0, 300)}`);
        }
    });
    page.on('response', async (response) => {
        if (response.status() >= 400 && noted++ < 40) {
            const body = await response.text().catch(() => '');

            console.log(`  [${response.status()}] ${response.request().method()} ${response.url().slice(0, 120)} ${body.slice(0, 300)}`);
        }
    });
    page.on('request', (request) => {
        requests.push({
            method: request.method(),
            url: request.url(),
            bodyBytes: request.hasPostData() ? Buffer.byteLength(request.postData() ?? '') : 0,
            hasBody: request.hasPostData(),
        });
    });
    await page.goto(url);

    return page;
}

/** Aplanko nutempimas ant lango, kaip iš failų tvarkyklės. */
async function drop(page, dir) {
    const cdp = await page.createCDPSession();
    const data = { items: [], files: [dir], dragOperationsMask: 1 };

    for (const type of ['dragEnter', 'dragOver', 'drop']) {
        await cdp.send('Input.dispatchDragEvent', { type, x: 400, y: 300, data });
    }

    await cdp.detach();
}

const counter = (page) => page.$eval('#upload-count', (element) => element.textContent);

const finished = (page, text, timeout) => page.waitForFunction(
    (expected) => document.getElementById('upload-count').textContent === expected
        && document.documentElement.dataset.uploadState === 'idle',
    { timeout },
    text,
);

const reached = (page, count, timeout) => page.waitForFunction(
    (minimum) => Number.parseInt(document.getElementById('upload-count').textContent, 10) >= minimum,
    { timeout },
    count,
);

const albumOf = (page) => page.url().split('/').pop();
const puts = () => requests.filter((request) => request.method === 'PUT' && request.url.startsWith(S3)).length;
const shot = async (page, name) => {
    if (shots !== '') {
        fs.mkdirSync(shots, { recursive: true });
        await page.screenshot({ path: path.join(shots, `${name}.png`) });
    }
};

try {
    // Prisijungimas pakvietimo nuoroda (PR 1).
    let page = await openPage(process.env.INVITE_URL);
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    check('prisijungta pakvietimu', page.url() === `${APP}/app`, page.url());
    await page.goto(`${APP}/app/albums/new`);
    await shot(page, '1-tuscia-zona');

    // 1 punktas: aplankas iš FILES failų atsiduria saugykloje, ekrane „N iš N“, bazėje N įrašų.
    // 5 punktas: 30 MB failas ir .mp4 atmetami dar prieš įkėlimą.
    const wedding = folder('Ieva ir Tomas', FILES, FILE_BYTES);
    fs.writeFileSync(path.join(wedding, 'big.jpg'), Buffer.alloc(30 * 1024 * 1024));
    fs.writeFileSync(path.join(wedding, 'video.mp4'), crypto.randomBytes(100000));
    fs.writeFileSync(path.join(wedding, '.DS_Store'), 'x');

    const started = Date.now();
    await drop(page, wedding);
    await reached(page, Math.ceil(FILES / 3), 600000);
    await shot(page, '2-keliama');
    await finished(page, `${FILES} iš ${FILES}`, 1200000);
    const seconds = Math.round((Date.now() - started) / 1000);
    await shot(page, '3-ikelta');

    const album = albumOf(page);
    const totalBytes = sql(`select coalesce(sum(bytes), 0) from photos where album_id = '${album}' and status = 'processing' and deleted_at is null`);

    check(`1: ekrane „${FILES} iš ${FILES}“`, true, `${seconds} s, ${(Number(totalBytes) / 1024 ** 3).toFixed(2)} GB`);
    check(`1: bazėje ${FILES} įrašų`, sql(`select count(*) from photos where album_id = '${album}'`) === String(FILES));
    check('1: visi įrašai „processing“, dydis saugykloje lygus deklaruotam', sql(`select count(*) from photos where album_id = '${album}' and status = 'processing' and bytes = bytes_declared and deleted_at is null`) === String(FILES));
    check('1: albumas pavadintas aplanko vardu', sql(`select title from albums where id = '${album}'`) === 'Ieva ir Tomas');
    check('1: uploaded_seq nuo 1 iki N be pasikartojimų', sql(`select min(uploaded_seq) || '-' || max(uploaded_seq) || '-' || count(distinct uploaded_seq) from photos where album_id = '${album}'`) === `1-${FILES}-${FILES}`);
    check('1: paskyros apimtis lygi priimtų originalų sumai', sql(`select a.bytes_originals from accounts a join albums b on b.account_id = a.id where b.id = '${album}'`) === totalBytes, totalBytes);
    check('1: failų vardai su poaplankiu išsaugoti', sql(`select count(*) from photos where album_id = '${album}' and original_name like 'sub/%'`) === String(Math.floor(FILES / 10)));
    check('1: objekto rakte nėra failo vardo', sql(`select count(*) from photos where album_id = '${album}' and original_key <> 'o/' || (select account_id from albums where id = '${album}') || '/' || album_id || '/' || id`) === '0');

    const problems = await page.$$eval('#upload-problem-list li', (rows) => rows.map((row) => row.textContent));
    check('5: 30 MB failas ir .mp4 atmesti, .DS_Store praleistas tyliai', problems.length === 2 && problems.some((row) => row.startsWith('big.jpg')) && problems.some((row) => row.startsWith('video.mp4')), problems.join(' | '));
    check('5: atmestiems failams eilučių bazėje nėra', sql(`select count(*) from photos where original_name in ('big.jpg', 'video.mp4', '.DS_Store')`) === '0');

    // 6 punktas: nė vienas failo baitas neina per programą.
    const toApp = requests.filter((request) => request.url.startsWith(APP) && request.hasBody);
    const largest = Math.max(...toApp.map((request) => request.bodyBytes));
    check('6: visi PUT eina tiesiai į saugyklą', puts() === FILES && requests.every((request) => request.method !== 'PUT' || request.url.startsWith(S3)), `${puts()} PUT į ${S3}`);
    check('6: didžiausia užklausa programai – ne failas', largest < 100000 && largest < FILE_BYTES, `${toApp.length} užklausų su turiniu, didžiausia ${largest} B`);

    // 4 punktas: tas pats aplankas dar kartą – nė vienas failas nekeliamas antrą kartą.
    let before = puts();
    await drop(page, wedding);
    await page.waitForFunction(() => !document.getElementById('upload-message').hidden, { timeout: 60000 });
    check('4: pakartotinai nutempus nieko nekeliama', puts() === before && await counter(page) === `${FILES} iš ${FILES}`, await page.$eval('#upload-message', (element) => element.textContent));
    check('4: bazėje tiek pat įrašų', sql(`select count(*) from photos where album_id = '${album}'`) === String(FILES));

    // D-075, D-128: pakeistas failas pakeičia senąjį, naujas pridedamas.
    fs.writeFileSync(path.join(wedding, 'IMG_0003.jpg'), crypto.randomBytes(FILE_BYTES + 777));
    fs.writeFileSync(path.join(wedding, 'IMG_9999.jpg'), crypto.randomBytes(FILE_BYTES));
    before = puts();
    await drop(page, wedding);
    await finished(page, `${FILES + 1} iš ${FILES + 1}`, 120000);
    check('D-075: keliami tik pakeistas ir naujas failai', puts() === before + 2, `${puts() - before} PUT`);
    check('D-128: senoji to paties vardo eilutė pažymėta deleted_at, objektas ir raktas kiti', sql(`select count(*) filter (where deleted_at is not null) || '/' || count(*) || '/' || count(distinct original_key) from photos where album_id = '${album}' and original_name = 'IMG_0003.jpg'`) === '1/2/2');

    // Albumų sąrašas.
    await page.goto(`${APP}/app`);
    await shot(page, '4-albumai');
    check('albumų sąraše būsena „Apdorojama“', (await page.$eval('table', (table) => table.textContent)).includes('Apdorojama'));

    // 3 punktas: skirtukas perkraunamas įkėlimo viduryje – eilė atkuriama.
    const slow = { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: 3 * 1024 * 1024 };
    const reloadDir = folder('Perkrovimas', 60, 512 * 1024);
    page = await openPage(`${APP}/app/albums/new`);
    let cdp = await page.createCDPSession();
    await cdp.send('Network.emulateNetworkConditions', slow);
    await drop(page, reloadDir);
    await reached(page, 10, 120000);
    const atReload = await counter(page);
    await page.reload();
    cdp = await page.createCDPSession();
    await cdp.send('Network.emulateNetworkConditions', slow);
    await new Promise((resolve) => setTimeout(resolve, 1500));
    const afterReload = await counter(page);
    await finished(page, '60 iš 60', 300000);
    const reloadAlbum = albumOf(page);
    check('3: perkrovus skirtuką eilė atkuriama ir įkėlimas baigiamas be naujo nutempimo', true, `perkrauta ties „${atReload}“, po perkrovimo „${afterReload}“`);
    check('3: bazėje 60 priimtų, nė vienos „uploading“', sql(`select count(*) filter (where status = 'processing') || '/' || count(*) filter (where status = 'uploading') || '/' || count(*) from photos where album_id = '${reloadAlbum}' and deleted_at is null`) === '60/0/60');

    // 2 punktas: ryšys dingsta įkėlimo viduryje ir grįžta – įkėlimas tęsiasi pats.
    const offlineDir = folder('Rysys', 60, 512 * 1024);
    page = await openPage(`${APP}/app/albums/new`);
    cdp = await page.createCDPSession();
    await cdp.send('Network.emulateNetworkConditions', slow);
    await drop(page, offlineDir);
    await reached(page, 10, 120000);
    await page.setOfflineMode(true);
    await new Promise((resolve) => setTimeout(resolve, Number(process.env.OFFLINE_SECONDS || 60) * 1000));
    const whileOffline = await counter(page);
    const note = await page.$eval('#upload-note', (element) => element.textContent);
    await shot(page, '5-nera-rysio');
    await page.setOfflineMode(false);
    await cdp.send('Network.emulateNetworkConditions', slow);
    await finished(page, '60 iš 60', 300000);
    const offlineAlbum = albumOf(page);
    check('2: be ryšio rodomas pranešimas, o ryšiui grįžus įkėlimas baigiamas pats', note.startsWith('Nėra interneto ryšio'), `be ryšio ${process.env.OFFLINE_SECONDS || 60} s ties „${whileOffline}“`);
    check('2: bazėje 60 priimtų, nė vienos „uploading“ ar „failed“', sql(`select count(*) filter (where status = 'processing') || '/' || count(*) from photos where album_id = '${offlineAlbum}'`) === '60/60');
} finally {
    await browser.close();
    fs.rmSync(root, { recursive: true, force: true });
}

console.log(results.every(Boolean) ? `\nVISKAS PRAĖJO (${results.length})` : '\nYRA KLAIDŲ');
process.exit(results.every(Boolean) ? 0 : 1);
