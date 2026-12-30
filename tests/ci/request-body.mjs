// Ar Caddy užklausos kūną surenka pats ir tik tada kreipiasi į php-fpm (docker/prod/Caddyfile, request_buffers).
//   node tests/ci/request-body.mjs https://localhost docker/prod/fpm-pool.conf
// Atidaroma dvigubai daugiau lėtų POST nei php-fpm turi procesų: kiekvienas atsiunčia kūno pradžią ir toliau po baitą
// per sekundę. Tuo metu /up turi atsakyti. Pabaigoje – 2 MB kūnas: jis turi pasiekti programą (be CSRF žetono – 419).
import { readFileSync } from 'node:fs';
import https from 'node:https';
import tls from 'node:tls';

const [base, pool] = process.argv.slice(2);
const { hostname, port } = new URL(base);
const processes = Number(/^pm\.max_children = (\d+)$/m.exec(readFileSync(pool, 'utf8'))?.[1]);

if (!(processes > 0)) {
    throw new Error(`pm.max_children not found in ${pool}`);
}

const LIMIT_MS = 5000;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Atsakymo kodas arba klaida, jei per LIMIT_MS atsakymo nėra. Sertifikatas – vidinio Caddy CA, todėl netikrinamas. */
function status(path, options = {}, body = undefined) {
    return new Promise((resolve, reject) => {
        const request = https.request(new URL(path, base), {
            rejectUnauthorized: false, agent: false, signal: AbortSignal.timeout(LIMIT_MS), ...options,
        }, (response) => {
            response.resume();
            resolve(response.statusCode);
        });
        request.on('error', (error) => reject(new Error(`${path}: no answer in ${LIMIT_MS} ms (${error.message})`)));
        request.end(body);
    });
}

function expect(what, actual, expected) {
    console.log(`${what}: ${actual}`);

    if (actual !== expected) {
        throw new Error(`${what}: ${actual}, expected ${expected}`);
    }
}

/** Kūno pradžia ilgesnė nei numatytasis Caddy FastCGI buferis (4096 baitai), kitaip nieko nepatikrintume. */
function slowPost() {
    return new Promise((resolve, reject) => {
        const socket = tls.connect({ host: hostname, port: Number(port || 443), servername: hostname, rejectUnauthorized: false }, () => {
            socket.write(`POST /login HTTP/1.1\r\nHost: ${hostname}\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: 100000\r\n\r\n${'a'.repeat(5000)}`);
            const drip = setInterval(() => socket.write('a'), 1000);
            socket.on('close', () => clearInterval(drip));
            resolve(socket);
        });
        socket.on('error', reject);
    });
}

expect('/up before', await status('/up'), 200);

const sockets = await Promise.all(Array.from({ length: 2 * processes }, slowPost));

try {
    await sleep(2000);

    for (let attempt = 1; attempt <= 3; attempt++) {
        expect(`/up with ${sockets.length} unfinished POST requests, attempt ${attempt}`, await status('/up'), 200);
    }

    const open = sockets.filter((socket) => !socket.destroyed && socket.readyState === 'open').length;
    expect('POST requests still open', open, sockets.length);
} finally {
    sockets.forEach((socket) => socket.destroy());
}

const body = JSON.stringify({ files: 'a'.repeat(2_000_000) });
expect('a 2 MB body reaches the application', await status('/login', {
    method: 'POST', headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(body) },
}, body), 419);
