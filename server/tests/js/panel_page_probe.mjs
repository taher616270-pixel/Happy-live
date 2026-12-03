// Opens one HTML page (a file the PHP test wrote: the panel's real CSS + the markup under test + a `window.__probe = () => ({...})`) in headless
// Chrome at each given width, and prints {"<width>": <what __probe returned>} as one JSON object. No server: the page is answered through CDP
// Fetch interception, so it is the CSS the panel really serves that lays the markup out. Any other URL (an image) answers 404.
// __probe may return a promise (it is awaited).
//
//   node tests/js/panel_page_probe.mjs <page.html> <width,width,...> [path-to-chrome]
import { readFileSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { join } from 'node:path';
import { tmpdir } from 'node:os';

const html = readFileSync(process.argv[2], 'utf8');
const widths = (process.argv[3] || '1200').split(',').map(Number);
const chrome = process.argv[4] || process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

const child = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-sandbox', '--user-data-dir=' + join(tmpdir(), 'pp-' + process.pid), '--remote-debugging-pipe', 'about:blank'], { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
let id = 1, buf = ''; const waiting = new Map(); const listeners = [];
child.stdio[4].on('data', (d) => { buf += d.toString('utf8'); let i; while ((i = buf.indexOf('\0')) !== -1) { const m = JSON.parse(buf.slice(0, i)); buf = buf.slice(i + 1); if (m.id && waiting.has(m.id)) { waiting.get(m.id)(m); waiting.delete(m.id); } else listeners.forEach((l) => l(m)); } });
const send = (method, params = {}, sessionId) => new Promise((res) => { const n = id++; waiting.set(n, res); child.stdio[3].write(JSON.stringify({ id: n, method, params, ...(sessionId ? { sessionId } : {}) }) + '\0'); });
const timer = setTimeout(() => { console.log(JSON.stringify({ error: 'timeout' })); child.kill(); process.exit(0); }, 60000);

const { result: { targetId } } = await send('Target.createTarget', { url: 'about:blank' });
const { result: { sessionId: S } } = await send('Target.attachToTarget', { targetId, flatten: true });
listeners.push(async (m) => {
    if (m.method !== 'Fetch.requestPaused') return;
    const { requestId, request } = m.params;
    const page = new URL(request.url).pathname === '/page';
    await send('Fetch.fulfillRequest', { requestId, responseCode: page ? 200 : 404, responseHeaders: [{ name: 'Content-Type', value: 'text/html; charset=utf-8' }], body: Buffer.from(page ? html : '', 'utf8').toString('base64') }, S);
});
await send('Page.enable', {}, S);
await send('Runtime.enable', {}, S);
await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, S);
const ev = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }, S); return r.result?.exceptionDetails ? { error: JSON.stringify(r.result.exceptionDetails).slice(0, 300) } : r.result?.result?.value; };
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

const out = {};
for (const w of widths) {
    await send('Emulation.setDeviceMetricsOverride', { width: w, height: 900, deviceScaleFactor: 1, mobile: w < 600 }, S);
    await send('Page.navigate', { url: 'https://localhost/page' }, S);
    for (let n = 0; n < 40; n++) { await wait(150); if ((await ev('document.readyState')) === 'complete') break; }
    await ev('document.fonts && document.fonts.ready');
    await wait(150);
    out[w] = await ev('window.__probe ? window.__probe() : {error: "no __probe"}');
}
clearTimeout(timer);
console.log(JSON.stringify(out));
child.kill();
process.exit(0);
