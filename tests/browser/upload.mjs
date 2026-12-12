/*
 * Naršyklės testas: įkėlimo ekranas (B-02, PR 2, priėmimo punktai 1–6) ir apdorojimas (PR 3, punktai 1, 2, 5, 6).
 *
 * Dirba prieš tikrą vietinę aplinką (make up): programa, PostgreSQL, S3 konteineris ir du apdorojimo darbuotojai.
 * Failai – sugeneruotos nuotraukos iš tests/browser/make-photos.php; tikrų nuotraukų čia nėra.
 *
 *   docker compose exec -T app php tests/browser/make-photos.php
 *   INVITE_URL=$(docker compose exec -T app php artisan ftdsk:invite) node upload.mjs
 *
 * Aplinkos kintamieji: FILES (453), PHOTOS (aplankas su sugeneruotais failais), CHROME (kelias iki Chrome), RELOAD_ROUNDS (1: kiek kartų kartoti perkrovimo bandymą; pataisai tikrinti nustatyk 3),
 * SHOTS (aplankas ekrano nuotraukoms), BROKEN_WITHIN (kiek sekundžių laukti, kol sugadintas failas taps „failed“).
 */
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import puppeteer from 'puppeteer-core';
import { rawChecks } from './raw.mjs';

const FILES = Number(process.env.FILES || 453);
const PHOTOS = process.env.PHOTOS || path.join(path.dirname(new URL(import.meta.url).pathname), 'photos');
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

/** CRC32 (tas pats, kurį skaičiuoja darbuotojas: zlib/ZIP variantas). */
const CRC_TABLE = Array.from({ length: 256 }, (_, n) => {
    let c = n;

    for (let k = 0; k < 8; k++) {
        c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }

    return c >>> 0;
});

function crc32(buffer) {
    let crc = 0xffffffff;

    for (const byte of buffer) {
        crc = CRC_TABLE[(crc ^ byte) & 0xff] ^ (crc >>> 8);
    }

    return ((crc ^ 0xffffffff) >>> 0).toString(16).padStart(8, '0');
}

/** Sugeneruoti failai: pavadinimas → baitai, SHA-256, CRC32. */
const fixtures = new Map();

for (const name of fs.readdirSync(PHOTOS)) {
    const bytes = fs.readFileSync(path.join(PHOTOS, name));

    fixtures.set(name, { bytes, sha256: crypto.createHash('sha256').update(bytes).digest('hex'), crc32: crc32(bytes) });
}

const fixture = (name) => fixtures.get(name) ?? (() => { throw new Error(`Trūksta ${name} aplanke ${PHOTOS}: paleisk make-photos.php`); })();

/** Kuris sugeneruotas failas guli po numeriu i: dauguma JPEG, kartais PNG, TIFF ir HEIC. */
function sourceOf(i) {
    if (i % 90 === 7) return { ext: 'png', fixture: fixture('png.png') };
    if (i % 90 === 11) return { ext: 'tif', fixture: fixture('tiff.tif') };
    if (i % 90 === 13) return { ext: 'heic', fixture: fixture('heic.heic') };

    return { ext: 'jpg', fixture: fixture(`jpeg-${(i % 6) + 1}.jpg`) };
}

/** Aplankas su sugeneruotais failais; kas dešimtas – poaplankyje. */
function folder(name, count) {
    const dir = path.join(root, name);

    fs.mkdirSync(path.join(dir, 'sub'), { recursive: true });

    for (let i = 1; i <= count; i++) {
        const { ext, fixture: source } = sourceOf(i);
        const file = `IMG_${String(i).padStart(4, '0')}.${ext}`;

        fs.writeFileSync(path.join(dir, i % 10 === 0 ? 'sub' : '', file), source.bytes);
    }

    return dir;
}

/**
 * Aplankas iš mažų tikrų nuotraukų (kas dešimtas – poaplankyje). Tikros todėl, kad atsitiktiniai baitai
 * būtų atmesti („rejected“) per sekundę, o atmestas failas nebelaikomas priimtu: perkrovus skirtuką jis
 * keliamas iš naujo ir bandymas, kuris tikrina eilės atkūrimą, matytų kitokią eilę.
 */
function smallFolder(name, count) {
    const dir = path.join(root, name);

    fs.mkdirSync(path.join(dir, 'sub'), { recursive: true });

    for (let i = 1; i <= count; i++) {
        fs.writeFileSync(path.join(dir, i % 10 === 0 ? 'sub' : '', `IMG_${String(i).padStart(4, '0')}.jpg`), fixture(`small-${(i % 4) + 1}.jpg`).bytes);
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
// Atsakymai su klaidos kodu ir nutrūkusios užklausos: rodomi tik laiko ribos atveju.
const refused = [];
// Kiek klaidų iš naršyklės jau išspausdinta (kad žurnalas neišsipūstų).
let noted = 0;
// Content-Security-Policy pažeidimai (S2): politika įjungta tikrai (S2b), todėl kiekvienas čia – kažkas užblokuota.
const violations = new Map();

async function openPage(url) {
    const page = await browser.newPage();

    await page.setViewport({ width: 1280, height: 720 });
    await page.exposeFunction('ftdskCspViolation', (violation) => {
        // Be užklausos eilutės: kiekvienas pasirašytas PUT turi savo, o prasmė ta pati.
        violation.blocked = violation.blocked.replace(/[?#].*/, '');
        violations.set(`${violation.directive} ${violation.blocked} ${violation.page}`, violation);
    });
    await page.evaluateOnNewDocument(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
            window.ftdskCspViolation({
                directive: event.effectiveDirective,
                blocked: event.blockedURI || event.sample || '(inline)',
                page: location.pathname.replace(/[0-9a-z]{20,}/gi, ':id'),
                disposition: event.disposition,
            });
        });
    });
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
    page.on('response', (response) => {
        if (response.status() >= 400) {
            refused.push(`${response.status()} ${response.request().method()} ${response.url().replace(/[?].*/, '').slice(-70)}`);
        }
    });
    page.on('requestfailed', (request) => {
        refused.push(`FAILED ${request.method()} ${request.url().replace(/[?].*/, '').slice(-70)} ${request.failure()?.errorText ?? ''}`);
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

/** Laukia, kol sąlyga išsipildys; grąžina false, jei neišsipildė per timeoutMs. */
async function waitFor(condition, timeoutMs, everyMs = 2000) {
    const until = Date.now() + timeoutMs;

    while (Date.now() < until) {
        if (condition()) {
            return true;
        }

        await new Promise((resolve) => setTimeout(resolve, everyMs));
    }

    return condition();
}

const counter = (page) => page.$eval('#upload-count', (element) => element.textContent);

async function finished(page, text, timeout) {
    try {
        await page.waitForFunction(
            (expected) => document.getElementById('upload-count').textContent === expected
                && document.documentElement.dataset.uploadState === 'idle',
            { timeout },
            text,
        );
    } catch (error) {
        // Laiko riba: prieš nutraukiant parodoma, ką rodė ekranas ir kas vyko tinkle.
        const screen = await page.evaluate(() => ({
            count: document.getElementById('upload-count')?.textContent,
            state: document.documentElement.dataset.uploadState,
            note: document.getElementById('upload-note')?.textContent,
            problems: [...document.querySelectorAll('#upload-problem-list li')].map((row) => row.textContent),
        })).catch(() => ({}));

        console.log(`  [laiko riba] laukta „${text}“, ekrane: ${JSON.stringify(screen)}`);
        console.log(`  [laiko riba] paskutinės užklausos: ${JSON.stringify(requests.slice(-12).map((request) => `${request.method} ${request.url.replace(/[?].*/, '').slice(-60)}`))}`);
        console.log(`  [laiko riba] klaidos ir nutrūkusios užklausos (paskutinės 15 iš ${refused.length}): ${JSON.stringify(refused.slice(-15))}`);
        await describeStuck(page);
        await shot(page, 'laiko-riba');
        throw error;
    }
}

/**
 * Naršyklės atsargos (IndexedDB) būsena tik šio albumo. Be filtro rodytų svetimus albumus.
 */
async function savedQueue(page, albumId) {
    return page.evaluate(async (albumId) => {
        const out = { blobs: 0, files: 0, ghosts: 0, complete: 0, withPhoto: 0 };

        for (const info of await indexedDB.databases()) {
            const db = await new Promise((resolve, reject) => { const open = indexedDB.open(info.name); open.onsuccess = () => resolve(open.result); open.onerror = reject; });

            for (const store of db.objectStoreNames) {
                const rows = await new Promise((resolve) => { const all = db.transaction(store, 'readonly').objectStore(store).getAll(); all.onsuccess = () => resolve(all.result); all.onerror = () => resolve([]); });
                const metadata = rows.filter((row) => 'metadata' in row && String(row.id).includes(albumId));

                if (metadata.length > 0) {
                    const files = Object.values(JSON.parse(metadata[0].metadata).files || {});
                    out.files = files.length;
                    out.ghosts = files.filter((file) => file.isGhost).length;
                    out.complete = files.filter((file) => file.progress.uploadComplete).length;
                    out.withPhoto = files.filter((file) => file.meta && file.meta.photo).length;
                }

                out.blobs += rows.filter((row) => !('metadata' in row) && String(row.store).includes(albumId)).length;
            }

            db.close();
        }

        return out;
    }, albumId).catch((failure) => ({ klaida: String(failure) }));
}

/**
 * Laiko ribos diagnostika: kuriose eilutėse liko „uploading“ ir kodėl. Skiria tris atvejus:
 * objekto saugykloje nėra (failas neįkeltas), objektas yra, bet patvirtinimas nebuvo išsiųstas,
 * objektas yra, o patvirtinimas išsiųstas, bet nutrūko ar pavėlavo. Nieko netaiso ir nemeta klaidų.
 */
async function describeStuck(page) {
    try {
        const album = albumOf(page);
        const message = await page.$eval('#upload-message', (element) => element.textContent).catch(() => '');
        const byStatus = sql(`select status || '=' || count(*) from photos where album_id = '${album}' and deleted_at is null group by status order by status`).split('\n').join(', ');
        const stuck = sql(`select original_key || '|' || original_name || '|' || bytes_declared from photos where album_id = '${album}' and status = 'uploading' and deleted_at is null order by original_name`)
            .split('\n').filter(Boolean).map((line) => line.split('|'));

        const stored = await savedQueue(page, album);

        console.log(`  [laiko riba] pranešimas ekrane: „${message}“; bazėje: ${byStatus}; naršyklės atsarga: ${JSON.stringify(stored)}`);

        if (stuck.length === 0) {
            return;
        }

        const sizes = new Map(execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', `--execute=foreach (explode(',', '${stuck.map((row) => row[0]).join(',')}') as $key) { echo $key.' '.var_export(app(App\\Storage\\OriginalStore::class)->size($key), true).PHP_EOL; }`], { encoding: 'utf8', maxBuffer: 1 << 24, timeout: 60000 })
            .split('\n').map((line) => line.trim().split(' ')).filter((parts) => parts.length === 2 && parts[0].startsWith('o/')));

        for (const [key, name, declared] of stuck.slice(0, 20)) {
            const photo = key.split('/').pop();
            const inBucket = sizes.get(key);
            const sent = requests.filter((request) => request.method === 'POST' && request.url.includes(`/photos/${photo}/uploaded`)).length;
            const aborted = refused.filter((line) => line.includes(`/photos/${photo}/uploaded`)).length;

            console.log(`  [laiko riba] uploading: ${name}; saugykloje ${inBucket === 'NULL' ? 'nėra' : inBucket === declared ? 'visas' : `${inBucket} iš ${declared} B`}; patvirtinimų išsiųsta ${sent}, nutrūko ${aborted}`);
        }
    } catch (failure) {
        console.log(`  [laiko riba] diagnostikos surinkti nepavyko: ${failure.message}`);
    }
}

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
    const wedding = folder('Ieva ir Tomas', FILES);
    fs.writeFileSync(path.join(wedding, 'big.jpg'), Buffer.alloc(30 * 1024 * 1024));
    fs.writeFileSync(path.join(wedding, 'video.mp4'), crypto.randomBytes(100000));
    fs.writeFileSync(path.join(wedding, '.DS_Store'), 'x');

    const started = Date.now();
    await drop(page, wedding);
    await reached(page, Math.ceil(FILES / 3), 600000);
    await shot(page, '2-keliama');
    await finished(page, `${FILES} iš ${FILES}`, 1200000);
    const uploadedAt = Date.now();
    const seconds = Math.round((uploadedAt - started) / 1000);
    await shot(page, '3-ikelta');

    const album = albumOf(page);
    const totalBytes = sql(`select coalesce(sum(bytes), 0) from photos where album_id = '${album}' and status in ('processing', 'ready') and deleted_at is null`);

    check(`1: ekrane „${FILES} iš ${FILES}“`, true, `${seconds} s, ${(Number(totalBytes) / 1024 ** 3).toFixed(2)} GB`);
    check(`1: bazėje ${FILES} įrašų`, sql(`select count(*) from photos where album_id = '${album}'`) === String(FILES));
    check('1: visi įrašai priimti („processing“ arba jau „ready“), dydis saugykloje lygus deklaruotam', sql(`select count(*) from photos where album_id = '${album}' and status in ('processing', 'ready') and bytes = bytes_declared and deleted_at is null`) === String(FILES));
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
    check('6: didžiausia užklausa programai – ne failas', largest < 100000, `${toApp.length} užklausų su turiniu, didžiausia ${largest} B`);

    // PR 3, 1 ir 2 punktai: apdorojimas. Laukiama, kol albume nebelieka „processing“; matuojamas laikas.
    console.log(`  [mašina] ${os.cpus().length} CPU (${os.cpus()[0].model}), ${(os.totalmem() / 1024 ** 3).toFixed(1)} GB RAM`);
    const settled = await waitFor(() => sql(`select count(*) from photos where album_id = '${album}' and status = 'processing' and deleted_at is null`) === '0', 30 * 60 * 1000, 3000);
    const processedAt = Date.now();
    const afterUpload = Math.round((processedAt - uploadedAt) / 1000);
    const sinceDrop = Math.round((processedAt - started) / 1000);
    const byStatus = sql(`select status || '=' || count(*) from photos where album_id = '${album}' and deleted_at is null group by status order by status`).split('\n').join(', ');

    check(`PR3-1: visos ${FILES} nuotraukos apdorotos („ready“)`, settled && byStatus === `ready=${FILES}`, `${byStatus}; po įkėlimo dar ${afterUpload} s, nuo nutempimo ${sinceDrop} s, ${(FILES / sinceDrop).toFixed(2)} nuotr./s`);
    check('PR3-1: kiekviena turi tris variantus (D-283: ir web), sha256, crc32, width, height, avg_color', sql(`select count(*) from photos p where album_id = '${album}' and deleted_at is null and status = 'ready' and sha256 ~ '^[0-9a-f]{64}$' and crc32 ~ '^[0-9a-f]{8}$' and width > 0 and height > 0 and avg_color ~ '^#[0-9a-f]{6}$' and (select count(*) from previews v where v.photo_id = p.id) = 3`) === String(FILES));
    check('PR3-1: variantų failų aplanke 3 × N', execFileSync('docker', ['compose', 'exec', '-T', 'app', 'sh', '-c', `find storage/app/previews/p/${album} -type f | wc -l`], { encoding: 'utf8' }).trim() === String(3 * FILES));

    // 2 punktas: darbuotojo suskaičiuotos sumos lygios tam, ką naršyklė išsiuntė (tai vietinių failų sumos).
    const rows = sql(`select original_name || '|' || sha256 || '|' || crc32 || '|' || original_key from photos where album_id = '${album}' and deleted_at is null`).split('\n').map((line) => line.split('|'));
    const expected = (name) => sourceOf(Number(name.match(/IMG_(\d+)/)[1])).fixture;
    const wrong = rows.filter(([name, sha, crc]) => expected(name).sha256 !== sha || expected(name).crc32 !== crc);
    check('PR3-2: sha256 ir crc32 bazėje lygūs vietinių failų sumoms (visiems)', rows.length === FILES && wrong.length === 0, `${rows.length - wrong.length} iš ${rows.length}`);

    // Dar kartą perskaitoma iš saugyklos jau po apdorojimo (imtis): objektas turi likti tas pats.
    const sample = rows.filter((_, index) => index % Math.ceil(FILES / 25) === 0);
    const reread = execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', `--execute=foreach (explode(',', '${sample.map((row) => row[3]).join(',')}') as $key) { echo $key.' '.hash('sha256', stream_get_contents(app(App\\Storage\\OriginalStore::class)->read($key))).PHP_EOL; }`], { encoding: 'utf8', maxBuffer: 1 << 24 })
        .split('\n').filter((line) => /^o\/\S+ [0-9a-f]{64}$/.test(line.trim())).map((line) => line.trim().split(' '));
    const changed = sample.filter(([name, , , key]) => reread.find(([k]) => k === key)?.[1] !== expected(name).sha256);
    check('PR3-2: objektų saugykloje po apdorojimo sha256 tas pats (imtis)', reread.length === sample.length && changed.length === 0, `${reread.length - changed.length} iš ${sample.length}`);

    // 4 punktas: tas pats aplankas dar kartą – nė vienas failas nekeliamas antrą kartą.
    let before = puts();
    await drop(page, wedding);
    await page.waitForFunction(() => !document.getElementById('upload-message').hidden, { timeout: 60000 });
    check('4: pakartotinai nutempus nieko nekeliama', puts() === before && await counter(page) === `${FILES} iš ${FILES}`, await page.$eval('#upload-message', (element) => element.textContent));
    check('4: bazėje tiek pat įrašų', sql(`select count(*) from photos where album_id = '${album}'`) === String(FILES));

    // D-075, D-357: pakeistas failas, pasirinkus „pakeisti“, pakeičia senąjį; naujas pridedamas.
    assert.notEqual(fixture('jpeg-5.jpg').bytes.length, sourceOf(3).fixture.bytes.length, 'pakeistas failas turi skirtis dydžiu');
    fs.writeFileSync(path.join(wedding, 'IMG_0003.jpg'), fixture('jpeg-5.jpg').bytes);
    fs.writeFileSync(path.join(wedding, 'IMG_9999.jpg'), fixture('jpeg-2.jpg').bytes);
    before = puts();
    await drop(page, wedding);
    await page.waitForSelector('#upload-choice[open]', { timeout: 60000 });
    await page.click('#upload-choice button[value="replace"]');
    await finished(page, `${FILES + 1} iš ${FILES + 1}`, 120000);
    check('D-075: keliami tik pakeistas ir naujas failai', puts() === before + 2, `${puts() - before} PUT`);
    check('D-357 pakeisti: senoji to paties vardo eilutė pažymėta deleted_at, objektas ir raktas kiti', sql(`select count(*) filter (where deleted_at is not null) || '/' || count(*) || '/' || count(distinct original_key) from photos where album_id = '${album}' and original_name = 'IMG_0003.jpg'`) === '1/2/2');

    // D-357 „palikti abi“: naujas failas gauna „ (2)“, senasis lieka; tas pats aplankas dar kartą nieko nekelia.
    assert.notEqual(fixture('jpeg-1.jpg').bytes.length, sourceOf(4).fixture.bytes.length, 'pakeistas failas turi skirtis dydžiu');
    fs.writeFileSync(path.join(wedding, 'IMG_0004.jpg'), fixture('jpeg-1.jpg').bytes);
    before = puts();
    await drop(page, wedding);
    await page.waitForSelector('#upload-choice[open]', { timeout: 60000 });
    await page.click('#upload-choice button[value="keep"]');
    await finished(page, `${FILES + 2} iš ${FILES + 2}`, 120000);
    check('D-357 palikti abi: įkeltas tik vienas failas', puts() === before + 1, `${puts() - before} PUT`);
    check('D-357 palikti abi: abi eilutės galerijoje', sql(`select count(*) from photos where album_id = '${album}' and deleted_at is null and original_name in ('IMG_0004.jpg', 'IMG_0004 (2).jpg')`) === '2');
    before = puts();
    // Perkrovus atkuriama naršyklės eilė; kol ji tikrinama, nutempimas praleidžiamas, todėl laukiama, kol tinklas nurims.
    await page.reload({ waitUntil: 'networkidle0' });
    const sent = requests.length;
    await drop(page, wedding);
    await page.waitForFunction(() => !document.getElementById('upload-message').hidden, { timeout: 60000 }).catch(async (error) => {
        console.log(`  [laiko riba] po perkrovimo: ${JSON.stringify(await page.evaluate(() => ({
            count: document.getElementById('upload-count').textContent,
            status: document.getElementById('upload-status')?.textContent,
            state: document.documentElement.dataset.uploadState,
            choice: document.getElementById('upload-choice').open,
        })))}`);
        // Ar nutempimas pasiekė programą (po jo išėjo „plan“) ir kas liko naršyklės eilėje.
        console.log(`  [laiko riba] užklausos po nutempimo: ${JSON.stringify(requests.slice(sent).map((request) => `${request.method} ${request.url.replace(/[?].*/, '').slice(-60)}`))}; eilė: ${JSON.stringify(await savedQueue(page, albumOf(page)))}`);
        throw error;
    });
    check('D-357: pakartotinai nutempus neklausiama ir nekeliama', puts() === before && !(await page.$('#upload-choice[open]')));

    // Albumų sąrašas.
    await page.goto(`${APP}/app`);
    await shot(page, '4-albumai');
    const listed = await page.$eval('table', (table) => table.textContent);
    check('albumų sąraše būsena „Apdorojama“ arba „Paruošta“', listed.includes('Apdorojama') || listed.includes('Paruošta'));

    // 3 punktas: skirtukas perkraunamas įkėlimo viduryje – eilė atkuriama. Bandymas anksčiau kartais nepraeidavo,
    // todėl jį galima kartoti (RELOAD_ROUNDS, numatyta 1 kaip ir buvo): pataisai patikrinti vieno praėjimo neužtenka.
    const slow = { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: 3 * 1024 * 1024 };
    let cdp;
    // Nulis ar ne skaičius neturi leisti praleisti viso 3 punkto, todėl bent vienas raundas.
    const reloadRounds = Math.max(1, Number.parseInt(process.env.RELOAD_ROUNDS ?? '1', 10) || 1);

    for (let round = 1; round <= reloadRounds; round++) {
        const reloadDir = smallFolder(`Perkrovimas ${round}`, 60);
        page = await openPage(`${APP}/app/albums/new`);
        cdp = await page.createCDPSession();
        await cdp.send('Network.emulateNetworkConditions', slow);
        await drop(page, reloadDir);
        await reached(page, 10, 120000);
        const atReload = await counter(page);
        // Tik į žurnalą (sąlygos nekeičia): ką naršyklė iki perkrovimo spėjo išsaugoti, kad nesėkmės priežastį būtų galima matyti.
        const saved = await savedQueue(page, albumOf(page));
        await page.reload();
        cdp = await page.createCDPSession();
        await cdp.send('Network.emulateNetworkConditions', slow);
        await new Promise((resolve) => setTimeout(resolve, 1500));
        const afterReload = await counter(page);
        await finished(page, '60 iš 60', 300000);
        const reloadAlbum = albumOf(page);
        check(`3 (${round}): perkrovus skirtuką eilė atkuriama ir įkėlimas baigiamas be naujo nutempimo`, true, `perkrauta ties „${atReload}“, po perkrovimo „${afterReload}“; naršyklės atsarga prieš perkrovimą ${JSON.stringify(saved)}`);
        check(`3 (${round}): bazėje 60 priimtų, nė vienos „uploading“`, sql(`select count(*) filter (where status in ('processing', 'ready')) || '/' || count(*) filter (where status = 'uploading') || '/' || count(*) from photos where album_id = '${reloadAlbum}' and deleted_at is null`) === '60/0/60');
    }

    // 2 punktas: ryšys dingsta įkėlimo viduryje ir grįžta – įkėlimas tęsiasi pats.
    const offlineDir = smallFolder('Rysys', 60);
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
    check('2: bazėje 60 priimtų, nė vienos „uploading“ ar „failed“', sql(`select count(*) filter (where status in ('processing', 'ready')) || '/' || count(*) from photos where album_id = '${offlineAlbum}'`) === '60/60');

    // PR 3, 5 punktas: sugadintas failas po trijų bandymų tampa „failed“, nepažįstamas – „rejected“, kiti „ready“.
    const brokenDir = path.join(root, 'Sugadinti');
    fs.mkdirSync(brokenDir, { recursive: true });

    for (const index of [1, 2, 3]) {
        fs.writeFileSync(path.join(brokenDir, `good_${index}.jpg`), fixture(`jpeg-${index}.jpg`).bytes);
    }

    fs.writeFileSync(path.join(brokenDir, 'broken.jpg'), fixture('broken.jpg').bytes);
    fs.writeFileSync(path.join(brokenDir, 'garbage.jpg'), fixture('garbage.jpg').bytes);

    page = await openPage(`${APP}/app/albums/new`);
    await drop(page, brokenDir);
    await finished(page, '5 iš 5', 120000);
    const brokenAlbum = albumOf(page);
    const brokenFrom = Date.now();
    const brokenSettled = await waitFor(() => sql(`select count(*) from photos where album_id = '${brokenAlbum}' and status = 'processing'`) === '0', Number(process.env.BROKEN_WITHIN || 480) * 1000, 3000);
    const brokenSeconds = Math.round((Date.now() - brokenFrom) / 1000);
    const outcome = sql(`select original_name || '=' || status from photos where album_id = '${brokenAlbum}' order by original_name`).split('\n').join(', ');
    check('PR3-5: sugadintas „failed“, nepažįstamas „rejected“, kiti trys „ready“', brokenSettled && outcome === 'broken.jpg=failed, garbage.jpg=rejected, good_1.jpg=ready, good_2.jpg=ready, good_3.jpg=ready', `${outcome}; ${brokenSeconds} s`);
    check('PR3-5: bandymai kartojami su pauze (trys bandymai, dvi pauzės po 60 s)', brokenSeconds >= 100, `${brokenSeconds} s`);
    const brokenId = sql(`select id from photos where album_id = '${brokenAlbum}' and original_name = 'broken.jpg'`);
    // grep -c be sutapimų spausdina 0 ir baigiasi kodu 1: „|| true“ palieka tą vieną 0, o tuščias ar nesantis žurnalas duoda 0 ir nepraeina.
    const logged = Number(execFileSync('docker', ['compose', 'exec', '-T', 'app', 'sh', '-c', `grep -c "Photo processing failed.*${brokenId}" storage/logs/laravel.log 2>/dev/null || true`], { encoding: 'utf8' }).trim() || 0);
    check('PR3-5: klaida įrašyta į žurnalą (būtent šios nuotraukos)', /^[0-9A-Za-z]+$/.test(brokenId) && logged > 0, `įrašų: ${logged}`);
    check('PR3-5: nepavykusi nuotrauka kvotos neberiboja', sql(`select a.bytes_originals = (select coalesce(sum(p.bytes), 0) from photos p join albums b on b.id = p.album_id where b.account_id = a.id and p.deleted_at is null and p.status in ('processing', 'ready')) from accounts a join albums b on b.account_id = a.id where b.id = '${brokenAlbum}'`) === 't');

    // S1b: po 412 nuotrauka įkelta tik tada, kai saugykloje tas pats turinys. Kitas turinys keliamas nauju raktu.
    const takenDir = path.join(root, 'Uzimta');
    fs.mkdirSync(takenDir, { recursive: true });
    fs.writeFileSync(path.join(takenDir, 'same.jpg'), fixture('small-1.jpg').bytes);
    fs.writeFileSync(path.join(takenDir, 'other.jpg'), fixture('small-2.jpg').bytes);

    const occupied = new Set();
    page = await openPage(`${APP}/app/albums/new`);
    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = request.url();
        const name = request.method() === 'PUT' && url.startsWith(S3)
            ? sql(`select original_name from photos where '${decodeURIComponent(new URL(url).pathname)}' like '%' || original_key`) : '';

        if (name === '' || occupied.has(name)) {
            await request.continue();

            return;
        }

        // Tik pirmas kiekvieno failo PUT: saugykloje jau guli tas pats arba kitas to paties dydžio turinys.
        occupied.add(name);
        const body = name === 'same.jpg' ? fixture('small-1.jpg').bytes : crypto.randomBytes(fixture('small-2.jpg').bytes.length);

        await fetch(url, { method: 'PUT', body });
        await request.respond({ status: 412, headers: { 'Access-Control-Allow-Origin': APP } });
    });
    await drop(page, takenDir);
    await finished(page, '2 iš 2', 120000);
    const takenAlbum = albumOf(page);
    const takenRows = () => sql(`select original_name || '=' || (case when deleted_at is null then coalesce(sha256, status) else 'pakeista' end) from photos where album_id = '${takenAlbum}' order by original_name collate "C", deleted_at nulls first`).split('\n').join(', ');
    const takenExpected = `other.jpg=${fixture('small-2.jpg').sha256}, other.jpg=pakeista, same.jpg=${fixture('small-1.jpg').sha256}`;
    await waitFor(() => takenRows() === takenExpected, 120000, 3000);
    check('S1b: po 412 tas pats turinys priimtas, kitas įkeltas nauju raktu', takenRows() === takenExpected, takenRows());

    // RAW: įkėlimas, 412 ir atsisiuntimas (raw.mjs).
    await rawChecks({ page: await openPage(`${APP}/app`), album: brokenAlbum, app: APP, storage: S3, root, sql, check });

    // S2: ar kuris nors puslapis ar užklausa pažeidė Content-Security-Policy (S2b: antraštė jau blokuoja).
    const cspLines = [...violations.values()].map((v) => `${v.directive} ← ${v.blocked} (${v.page}, ${v.disposition})`);
    cspLines.forEach((line) => console.log(`  [CSP] ${line}`));
    check('S2: Content-Security-Policy pažeidimų nėra', cspLines.length === 0, `${cspLines.length}`);
} finally {
    await browser.close();
    fs.rmSync(root, { recursive: true, force: true });
}

console.log(results.every(Boolean) ? `\nVISKAS PRAĖJO (${results.length})` : '\nYRA KLAIDŲ');
process.exit(results.every(Boolean) ? 0 : 1);
