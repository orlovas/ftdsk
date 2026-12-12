import fs from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(new URL('../browser/package.json', import.meta.url));
const loaded = require('puppeteer-core');
const puppeteer = loaded.default ?? loaded;

const targetsPath = process.argv[2];
if (!targetsPath) {
    console.error('Usage: node tests/ci/check-csp.mjs <zap-targets.json>');
    process.exit(2);
}

const baseUrl = (process.env.BASE_URL || 'http://localhost:8000').replace(/\/$/, '');
const targets = JSON.parse(fs.readFileSync(targetsPath, 'utf8'));
const violations = new Map();
const failures = [];

const browser = await puppeteer.launch({
    executablePath: process.env.CHROME || '/usr/bin/google-chrome',
    headless: true,
    args: ['--no-sandbox'],
});

async function preparePage(page) {
    await page.setViewport({ width: 1280, height: 720 });
    await page.exposeFunction('ftdskCspViolation', (violation) => {
        const blocked = (violation.blocked || '').replace(/[?#].*/, '');
        violations.set(`${violation.directive} ${blocked} ${violation.page}`, {
            ...violation,
            blocked,
        });
    });
    await page.evaluateOnNewDocument(() => {
        document.addEventListener('securitypolicyviolation', (event) => {
            window.ftdskCspViolation({
                directive: event.effectiveDirective,
                blocked: event.blockedURI || event.sample || '(inline)',
                page: location.pathname,
                disposition: event.disposition,
            });
        });
    });
    page.on('pageerror', (error) => {
        failures.push(`pageerror on ${page.url()}: ${error.message}`);
    });
}

async function visit(page, path) {
    const url = `${baseUrl}${path}`;
    const response = await page.goto(url, { waitUntil: 'load' });
    await new Promise((resolve) => setTimeout(resolve, 300));
    const status = response ? response.status() : 0;
    console.log(`${status} ${path}`);
    if (status === 0 || status >= 400) {
        failures.push(`HTTP ${status} on ${path}`);
    }
}

try {
    const page = await browser.newPage();
    await preparePage(page);

    for (const path of targets.public_paths) {
        await visit(page, path);
    }

    await visit(page, targets.invite_path);
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'load' }),
        page.click('button[type=submit]'),
    ]);
    await new Promise((resolve) => setTimeout(resolve, 300));

    if (new URL(page.url()).pathname !== '/app') {
        failures.push(`Expected /app after invite activation, got ${page.url()}`);
    }

    for (const path of targets.cabinet_paths) {
        await visit(page, path);
    }
} finally {
    await browser.close();
}

for (const violation of violations.values()) {
    console.error(`CSP VIOLATION: ${violation.directive} <- ${violation.blocked} (${violation.page}, ${violation.disposition})`);
}
for (const failure of failures) {
    console.error(`FAILURE: ${failure}`);
}

console.log(`CSP violations: ${violations.size}, page failures: ${failures.length}`);
process.exit(violations.size === 0 && failures.length === 0 ? 0 : 1);
