// Drives the REAL head-js and body-js bundles (public/build/panel) in headless Chrome, laid out the way vendor/admin/index.blade.php
// lays out a panel page: head-js in <head>, the page content with its own script, body-js AFTER the content. Prints one JSON object.
// No server: the page and the bundle files are answered through CDP Fetch interception.
//
//   node tests/js/sweetalert_one_version.mjs [path-to-chrome]
//
// Run by tests/Unit/SweetAlertOneVersionTest.php (skipped with a clear message when node or Chrome is missing).
import { readFileSync, existsSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const chrome = process.argv[2] || process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const manifest = JSON.parse(readFileSync(join(root, 'public/build/panel/manifest.json'), 'utf8')).bundles;
const bundle = (name) => '/build/panel/' + manifest[name].file;

const page = `<!doctype html><html lang="en"><head><meta charset="utf-8"><title>fixture</title>
<script>window.PANEL_LAZY = {};</script>
<script src="${bundle('head-js')}"></script></head>
<body class="hold-transition skin-black-light"><div id="pjax-container">
<script>
window.__atPageScript = (window.Swal && Swal.version) || 'none';
window.pageAsk = function () { return Swal.fire({ title: 'Delete?', icon: 'warning', showCancelButton: true }).then(function (r) { window.__page = r; return r; }); };
window.legacyAsk = function () {
    return $.admin.swal({ title: 'Delete?', type: 'warning', showCancelButton: true, confirmButtonColor: '#DD6B55', showLoaderOnConfirm: true,
        preConfirm: function () { return new Promise(function (resolve) { resolve({ status: true, message: 'done' }); }); }
    }).then(function (r) { window.__legacy = r; return r; });
};
</script>
</div>
<script>window.LA = { token: 'x', pjax_timeout: 5000 };</script>
<script src="${bundle('body-js')}"></script>
</body></html>`;

const child = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-sandbox', '--ignore-certificate-errors', '--user-data-dir=' + join(tmpdir(), 'swal-' + process.pid), '--remote-debugging-pipe', '--window-size=1200,800', 'about:blank'], { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
let id = 1, buf = ''; const waiting = new Map(); const listeners = [];
child.stdio[4].on('data', (d) => { buf += d.toString('utf8'); let i; while ((i = buf.indexOf('\0')) !== -1) { const m = JSON.parse(buf.slice(0, i)); buf = buf.slice(i + 1); if (m.id && waiting.has(m.id)) { waiting.get(m.id)(m); waiting.delete(m.id); } else listeners.forEach((l) => l(m)); } });
const send = (method, params = {}, sessionId) => new Promise((res) => { const n = id++; waiting.set(n, res); child.stdio[3].write(JSON.stringify({ id: n, method, params, ...(sessionId ? { sessionId } : {}) }) + '\0'); });
const { result: { targetId } } = await send('Target.createTarget', { url: 'about:blank' });
const { result: { sessionId: S } } = await send('Target.attachToTarget', { targetId, flatten: true });
const errors = [];
listeners.push(async (m) => {
    if (m.method === 'Runtime.exceptionThrown') errors.push((m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text).slice(0, 200));
    if (m.method !== 'Fetch.requestPaused') return;
    const { requestId, request } = m.params;
    const u = new URL(request.url);
    let body = '', type = 'text/html', status = 200;
    if (u.hostname !== 'localhost') { type = 'application/javascript'; }
    else if (u.pathname === '/admin/swal') body = page;
    else if (u.pathname.startsWith('/build/') || u.pathname.startsWith('/vendor/') || u.pathname.startsWith('/js/')) {
        const file = join(root, 'public', decodeURIComponent(u.pathname));
        if (existsSync(file)) { body = readFileSync(file, 'utf8'); type = u.pathname.endsWith('.css') ? 'text/css' : 'application/javascript'; } else status = 404;
    } else status = 404;
    await send('Fetch.fulfillRequest', { requestId, responseCode: status, responseHeaders: [{ name: 'Content-Type', value: type }], body: Buffer.from(body, 'utf8').toString('base64') }, S);
});
await send('Page.enable', {}, S);
await send('Runtime.enable', {}, S);
await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, S);
await send('Page.navigate', { url: 'https://localhost/admin/swal' }, S);
const ev = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }, S); return r.result?.exceptionDetails ? { error: JSON.stringify(r.result.exceptionDetails).slice(0, 300) } : r.result?.result?.value; };
for (let n = 0; n < 40; n++) { await new Promise((r) => setTimeout(r, 250)); if ((await ev('document.readyState')) === 'complete') break; }
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
await wait(600);

const click = (sel) => ev(`(function(){var b=document.querySelector('${sel}');if(!b)return false;b.click();return true;})()`);
const dialog = () => ev(`(function(){var p=document.querySelector('.swal2-popup');return p?{title:(p.querySelector('.swal2-title')||{}).textContent,icon:(p.querySelector('.swal2-icon.swal2-icon-show')||{className:''}).className.replace(/swal2-icon|swal2-icon-show|\\s+/g,' ').trim()}:null;})()`);
const closeAll = async () => { await ev('(function(){Swal.close();return 1;})()'); await wait(400); };

const out = { errors };
out.versionAtPageScript = await ev('window.__atPageScript'); out.dbg = await ev('JSON.stringify({swal: typeof Swal, S2: typeof Sweetalert2, sw: typeof swal, jq: typeof jQuery, ls: typeof LA})');
out.versionAfterBundle = await ev('Swal.version');
out.swalIsTheCompatFunction = await ev('typeof swal === "function" && swal !== Swal && swal.fire === Swal.fire');
out.styleSheetsWithSwal = await ev(`[].filter.call(document.querySelectorAll('style,link[rel=stylesheet]'),function(s){return /swal2-popup/.test(s.textContent||'');}).length`);

// 1. a page written for v11: confirm and cancel
await ev('(function(){window.pageAsk();return 1;})()'); await wait(700);
out.pageDialog = await dialog();
await click('.swal2-confirm'); await wait(500);
out.pageConfirm = await ev('JSON.stringify({isConfirmed: window.__page.isConfirmed, value: window.__page.value})');
await ev('(function(){window.__page = null; window.pageAsk(); return 1;})()'); await wait(700);
await click('.swal2-cancel'); await wait(500);
out.pageCancel = await ev('JSON.stringify({isConfirmed: window.__page.isConfirmed, isDismissed: window.__page.isDismissed, dismiss: window.__page.dismiss})');
await closeAll();

// 2. laravel-admin's own call, v7 style: type, preConfirm promise, result.value
await ev('(function(){window.legacyAsk();return 1;})()'); await wait(700);
out.legacyDialog = await dialog();
await click('.swal2-confirm'); await wait(900);
out.legacyConfirm = await ev('JSON.stringify(window.__legacy && window.__legacy.value)');
await closeAll();
await ev('(function(){window.__legacy = null; window.legacyAsk(); return 1;})()'); await wait(700);
await click('.swal2-cancel'); await wait(500);
out.legacyCancel = await ev('JSON.stringify({dismiss: window.__legacy.dismiss, value: window.__legacy.value === undefined ? "undefined" : window.__legacy.value})');
await closeAll();

// 3a. the lifecycle hooks v8 renamed: the old names (what laravel-admin-era code and 6 live sites wrote) and the new ones both run
await ev(`(function(){ window.__hooks = []; var log = function(n){ return function(){ window.__hooks.push(n); }; };
  swal({ title: 'hooks', type: 'info', onBeforeOpen: log('onBeforeOpen'), onOpen: log('onOpen'), onRender: log('onRender'), onClose: log('onClose'), onAfterClose: log('onAfterClose') });
  return 1; })()`); await wait(700);
out.hooksOpen = await ev('window.__hooks.join(",")');
out.hookPopupArg = await ev(`(function(){ window.__arg = null; Swal.close(); return 1; })()`);
await wait(600);
out.hooksAfterClose = await ev('window.__hooks.join(",")');
await ev(`(function(){ window.__hooks = []; var log = function(n){ return function(){ window.__hooks.push(n); }; };
  Swal.fire({ title: 'new', icon: 'info', willOpen: log('willOpen'), didOpen: log('didOpen'), willClose: log('willClose'), didClose: log('didClose') });
  return 1; })()`); await wait(700);
await ev('(function(){ Swal.close(); return 1; })()'); await wait(600);
out.hooksNewNames = await ev('window.__hooks.join(",")');
// the live shape: an AJAX/select2 start in onOpen and a spinner in onOpen, with the popup element passed in
await ev(`(function(){ window.__popup = null; Swal.fire({ title: 'x', onOpen: function(el){ window.__popup = !!(el && el.classList && el.classList.contains('swal2-popup')); Swal.showLoading(); } }); return 1; })()`); await wait(700);
out.onOpenGetsThePopup = await ev('window.__popup');
out.loadingShown = await ev(`!!document.querySelector('.swal2-loading')`);
await closeAll();

// 3b. the shorthand laravel-admin prints after a delete: swal(message, '', 'success')
await ev(`(function(){swal('Saved', '', 'success');return 1;})()`); await wait(700);
out.shorthand = await dialog();
await closeAll();

console.log(JSON.stringify(out));
child.kill();
process.exit(0);
