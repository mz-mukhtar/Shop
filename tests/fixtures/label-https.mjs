// Loopback-only TLS bridge for opening the encoded URL in a disposable browser.
import { createServer } from 'node:https';
import { request } from 'node:http';
import { readFileSync } from 'node:fs';

const [port, upstreamPort, certPath, keyPath] = process.argv.slice(2);
createServer({ cert: readFileSync(certPath), key: readFileSync(keyPath) }, (incoming, outgoing) => {
    const upstream = request({
        hostname: '127.0.0.1', port: upstreamPort, path: incoming.url, method: incoming.method,
        headers: { ...incoming.headers, 'x-fixture-https': '1' },
    }, response => {
        outgoing.writeHead(response.statusCode, response.headers);
        response.pipe(outgoing);
    });
    upstream.on('error', () => { outgoing.writeHead(502); outgoing.end(); });
    incoming.pipe(upstream);
}).listen(Number(port), '127.0.0.1');
