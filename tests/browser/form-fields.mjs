/*
 * Laukelis formoje, kuri yra tiesiog puslapio stulpelyje (.form-contents): .field flex-basis ten tampa aukščiu.
 * Žymėjimas atkartoja admin/login.blade.php ir admin/invite-form.blade.php.
 *
 * Paleidžiama iš grid.mjs.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const CSS = fs.readFileSync(path.join(ROOT, 'public/css/ftdsk.css'), 'utf8');

const HTML = `<!doctype html><html lang="lt"><head><meta charset="utf-8"><style>${CSS}</style></head><body>
<main class="page page--narrow"><form class="form-contents">
<label class="label" for="a">El. paštas</label><input class="field" id="a" type="email">
<label class="label" for="b">Planas</label><select class="field" id="b"><option>free</option></select>
<button class="button" type="submit">Siųsti</button></form></main></body></html>`;

export async function formFieldChecks(browser) {
    const page = await browser.newPage();
    const problems = [];
    try {
        for (const width of [390, 1440]) {
            await page.setViewport({ width, height: 900 });
            await page.setContent(HTML);
            const fields = await page.$$eval('.field', (nodes) => nodes.map((node) => ({
                id: node.id,
                height: node.getBoundingClientRect().height,
                wanted: parseFloat(getComputedStyle(node).getPropertyValue('--control-height')),
                narrow: node.getBoundingClientRect().width < node.form.parentElement.clientWidth / 2,
            })));
            for (const field of fields) {
                if (field.height !== field.wanted) problems.push(`${width} px, #${field.id}: aukštis ${field.height}, laukta ${field.wanted}`);
                if (field.narrow) problems.push(`${width} px, #${field.id}: laukelis nebe per visą plotį`);
            }
        }
    } finally {
        await page.close();
    }
    console.log(`${problems.length === 0 ? 'PASS' : 'FAIL'}  formos: laukelio aukštis puslapio stulpelyje`);
    problems.forEach((problem) => console.log('      ' + problem));
    return problems.length === 0 ? 0 : 1;
}
