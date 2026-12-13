/*
 * Naršyklės testas: RAW įkėlimas, ankstesnio PUT atsakymas 412 (tas pats ir kitas turinys) ir atsisiuntimas į aplanką,
 * nutrūkus – nuo to paties baito. Paleidžia upload.mjs, tame pačiame prisijungime.
 *
 * Failai – atsitiktiniai baitai su kameros antrašte: kitokius fono darbuotojas atmeta (RawSignature). Aplanko
 * pasirinkimo lango naršyklėje be ekrano nėra, todėl showDirectoryPicker grąžina jos pačios failų sistemą (OPFS).
 */
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

const digest = (bytes) => crypto.createHash('sha256').update(bytes).digest('hex');

/** Atsitiktinis turinys, kurį serveris laiko RAW (CR3 antraštė) ar .xmp (XML pradžia). */
function content(name) {
    const sidecar = name.endsWith('.xmp');
    const bytes = crypto.randomBytes(sidecar ? 2000 : 3 * 1024 * 1024);

    bytes.write(sidecar ? '<x>' : '\0\0\0\x18ftypcrx ', 0, 'latin1');

    return bytes;
}

/** PUT vietoj naršyklės: saugyklos atsisakymas turi matytis iš karto, ne vėlesniame patikrinime. */
async function put(url, body) {
    const response = await fetch(url, { method: 'PUT', body });

    assert.ok(response.ok, `PUT į saugyklą: ${response.status}`);
}

export async function rawChecks({ page, album, app, storage, root, sql, check }) {
    sql(`update accounts set plan = 'plus' where id = (select account_id from albums where id = '${album}')`);

    const dir = path.join(root, 'raw');
    const bytes = new Map(['A.cr3', 'B.cr3', 'A.xmp', 'SAME.cr3', 'KITAS.cr3']
        .map((name) => [name, content(name)]));

    fs.mkdirSync(dir, { recursive: true });
    bytes.forEach((content, name) => fs.writeFileSync(path.join(dir, name), content));

    const stored = () => sql(`select original_name from raw_files where album_id = '${album}' and uploaded_at is not null order by original_name collate "C"`).split('\n').join(', ');
    const pick = async (names) => {
        const input = await page.$('#raw-pick-files');

        await input.uploadFile(...names.map((name) => path.join(dir, name)));
    };
    // Įkėlimas baigtas: eigos blokas rodomas, o pasirinkimo zona vėl matoma.
    const settled = () => page.waitForFunction(
        () => !document.getElementById('raw-progress').hidden && !document.getElementById('raw-drop').hidden,
        { timeout: 120000 },
    );

    await page.goto(`${app}/app/albums/${album}/raw`);
    await pick(['A.cr3', 'B.cr3', 'A.xmp']);
    await settled();
    check('RAW: trys failai įkelti', stored() === 'A.cr3, A.xmp, B.cr3', stored());

    // Q-117: tas pats vardas ir dydis – „jau yra“ tik tada, kai sutampa ir turinys. Sumas skaičiuoja fono darbuotojas.
    const hashed = () => Number(sql(`select count(*) from raw_files where album_id = '${album}' and sha256 is not null`));

    for (let waited = 0; hashed() < 3 && waited < 120; waited += 3) {
        await new Promise((resolve) => setTimeout(resolve, 3000));
    }

    const other = path.join(root, 'raw-other');
    fs.mkdirSync(other, { recursive: true });
    fs.writeFileSync(path.join(other, 'A.cr3'), content('A.cr3'));
    await page.goto(`${app}/app/albums/${album}/raw`);
    await (await page.$('#raw-pick-files')).uploadFile(path.join(other, 'A.cr3'), path.join(dir, 'B.cr3'));
    await page.waitForFunction(() => document.querySelectorAll('#raw-problem-list li').length > 0
        && !document.getElementById('raw-drop').hidden, { timeout: 60000 });
    const compared = await page.$$eval('#raw-problem-list li', (rows) => rows.map((row) => row.textContent));
    check('RAW: kitas turinys tuo pačiu vardu ir dydžiu įvardytas, tas pats – ne', compared.length === 1 && compared[0].startsWith('A.cr3 – NEĮKELTA'), compared.join('; '));

    // 412: objektą į saugyklą įdeda testas (kaip ankstesnis PUT, kurio atsakymas nebeatėjo), naršyklei atsakoma 412.
    const ranges = [];
    let cutNext = false;
    let lost = true;

    await page.setRequestInterception(true);
    page.on('request', async (request) => {
        const url = request.url();

        if (lost && request.method() === 'PUT' && url.startsWith(storage)) {
            const key = decodeURIComponent(new URL(url).pathname);
            const name = sql(`select original_name || '|' || original_key from raw_files where album_id = '${album}' and uploaded_at is null and deleted_at is null`)
                .split('\n').map((line) => line.split('|')).find((row) => key.endsWith(row[1]))?.[0];
            await put(url, name === 'KITAS.cr3' ? content(name) : bytes.get(name));
            await request.respond({ status: 412, headers: { 'Access-Control-Allow-Origin': app } });

            return;
        }

        if (request.method() === 'GET' && url.startsWith(storage)) {
            ranges.push(request.headers().range ?? '');

            // Pirmas atsisiuntimas nutrūksta: ateina tik pusė failo.
            if (cutNext) {
                cutNext = false;
                const whole = Buffer.from(await (await fetch(url)).arrayBuffer());

                await request.respond({ status: 200, headers: { 'Access-Control-Allow-Origin': app }, body: whole.subarray(0, whole.length >> 1) });

                return;
            }
        }

        await request.continue();
    });

    await page.goto(`${app}/app/albums/${album}/raw`);
    await pick(['SAME.cr3', 'KITAS.cr3']);
    await settled();
    lost = false;

    const problems = await page.$$eval('#raw-problem-list li', (rows) => rows.map((row) => row.textContent));
    // Kito turinio objektas priimamas kaip pirmasis failas (jis saugykloje), o apie antrąjį pasakoma, kad neįkeltas.
    check('RAW 412: abi eilutės priimtos', stored() === 'A.cr3, A.xmp, B.cr3, KITAS.cr3, SAME.cr3', stored());
    check('RAW 412: apie neįkeltą kitą turinį pasakyta, apie tą patį – ne', problems.length === 1 && problems[0].startsWith('KITAS.cr3'), problems.join('; '));

    await page.evaluateOnNewDocument(() => {
        window.showDirectoryPicker = async () => (await navigator.storage.getDirectory()).getDirectoryHandle('raw', { create: true });
    });
    await page.goto(`${app}/app/albums/${album}/raw`);
    ranges.length = 0;
    cutNext = true;
    await page.click('#raw-download-start');
    await page.waitForFunction(() => !document.getElementById('raw-download-start').hidden
        && document.getElementById('raw-download-count').textContent !== '', { timeout: 120000 });

    const saved = await page.evaluate(async () => {
        const folder = await (await navigator.storage.getDirectory()).getDirectoryHandle('raw');
        const out = {};

        for await (const [name, handle] of folder.entries()) {
            const hash = await crypto.subtle.digest('SHA-256', await (await handle.getFile()).arrayBuffer());

            out[name] = Array.from(new Uint8Array(hash), (byte) => byte.toString(16).padStart(2, '0')).join('');
        }

        return out;
    });
    const wrong = ['A.cr3', 'A.xmp', 'B.cr3', 'SAME.cr3'].filter((name) => saved[name] !== digest(bytes.get(name)));

    check('RAW atsisiuntimas: failai aplanke sutampa su įkeltais', wrong.length === 0, wrong.join(', '));
    check('RAW atsisiuntimas: nutrūkęs tęstas nuo to paties baito', ranges.some((range) => /^bytes=[1-9]\d*-$/.test(range)), ranges.join(' '));

    await page.setRequestInterception(false);
}
