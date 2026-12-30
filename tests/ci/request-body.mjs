// Užklausos kūnas serverio Caddy (docker/prod/Caddyfile): surenkamas prieš kreipiantis į php-fpm, ribotas dydis ir laikas.
//   node tests/ci/request-body.mjs https://localhost
// Atidaroma dvigubai daugiau nebaigtų POST nei php-fpm turi procesų; kiekvieno kūnas beveik pasiekęs ribą, todėl per mažas
// request_buffers čia iškart matomas. Kol jie laukia, /up atsako, o jie patys – tik pasibaigus laikui.
import { readFileSync } from 'node:fs';
import https from 'node:https';
import tls from 'node:tls';

const base = process.argv[2];
const { hostname, port } = new URL(base);
const processes = setting('docker/prod/fpm-pool.conf', /^pm\.max_children = (\d+)$/m);
const maxBytes = 1_000_000 * setting('docker/prod/Caddyfile', /^\t\tmax_size (\d+)MB$/m);
const timeoutMs = 1000 * setting('docker/prod/Caddyfile', /^\t\t\tread_body (\d+)s$/m);

/** Kiek laukiama atsakymo, kuris turi ateiti iškart. */
const ANSWER_MS = 5000;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function setting(file, pattern) {
    const value = Number(pattern.exec(readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8'))?.[1]);

    if (!(value > 0)) {
        throw new Error(`${pattern} not found in ${file}`);
    }

    return value;
}

/**
 * Atsakymo kodas. Sertifikatas – vidinio Caddy CA, todėl netikrinamas. Kūnas siunčiamas tik serveriui sutikus
 * (100-continue): per didelį Caddy atmeta neskaitęs, ir atsakymas dingtų uždarant jungtį, į kurią dar rašoma.
 */
function status(path, body = undefined) {
    return new Promise((resolve, reject) => {
        const request = https.request(new URL(path, base), {
            method: body === undefined ? 'GET' : 'POST',
            headers: body === undefined ? {} : { 'Content-Type': 'application/json', 'Content-Length': body.length, Expect: '100-continue' },
            rejectUnauthorized: false,
            agent: false,
            signal: AbortSignal.timeout(ANSWER_MS),
        }, (response) => {
            resolve(response.statusCode);
            request.destroy();
        });
        request.on('error', (error) => reject(new Error(`${path}: ${error.message}`)));

        if (body === undefined) {
            request.end();
        } else {
            request.on('continue', () => request.end(body));
            request.flushHeaders();
        }
    });
}

function expect(what, actual, expected) {
    console.log(`${what}: ${actual}`);

    if (actual !== expected) {
        throw new Error(`${what}: ${actual}, expected ${expected}`);
    }
}

/** POST, kurio kūnas nebaigtas: beveik visas iškart, toliau po baitą per sekundę. „finishedAt“ – kada serveris atsakė ar uždarė. */
function unfinishedPost() {
    return new Promise((resolve, reject) => {
        const post = { finishedAt: null };
        const socket = tls.connect({ host: hostname, port: Number(port || 443), servername: hostname, rejectUnauthorized: false }, () => {
            socket.write(`POST /login HTTP/1.1\r\nHost: ${hostname}\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: ${maxBytes}\r\n\r\n`);
            socket.write('a'.repeat(maxBytes - 1000));
            post.drip = setInterval(() => socket.write('a'), 1000);
            resolve(post);
        });
        const finish = () => {
            post.finishedAt ??= Date.now();
            clearInterval(post.drip);
        };
        post.close = () => socket.destroy();
        socket.on('data', finish).on('end', finish).on('close', finish).on('error', (error) => {
            finish();
            reject(error);
        });
    });
}

expect('/up', await status('/up'), 200);

const started = Date.now();
const posts = await Promise.all(Array.from({ length: 2 * processes }, unfinishedPost));
const waiting = () => posts.filter((post) => post.finishedAt === null).length;

try {
    await sleep(2000);

    for (let attempt = 1; attempt <= 3; attempt++) {
        expect(`/up, unfinished POST requests: ${waiting()}, attempt ${attempt}`, await status('/up'), 200);
    }

    expect('POST requests waiting for the rest of the body', waiting(), posts.length);

    while (waiting() > 0 && Date.now() - started < timeoutMs + 10_000) {
        await sleep(500);
    }

    expect(`POST requests waiting after ${Math.round((Date.now() - started) / 1000)} s`, waiting(), 0);

    const first = Math.min(...posts.map((post) => post.finishedAt)) - started;
    expect(`the first one ended after ${Math.round(first / 1000)} s, not before the limit`, first > timeoutMs - 3000, true);
} finally {
    posts.forEach((post) => post.close());
}

// Be CSRF žetono programa atsako 419: tai reiškia, kad kūnas ją pasiekė.
expect(`a body of ${maxBytes} bytes`, await status('/login', Buffer.alloc(maxBytes, 'a')), 419);
expect(`a body of ${maxBytes + 1} bytes`, await status('/login', Buffer.alloc(maxBytes + 1, 'a')), 413);
