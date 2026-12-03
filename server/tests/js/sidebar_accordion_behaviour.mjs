// Drives the REAL public/js/admin-menu.js and the REAL inline restore script of partials/sidebar.blade.php in headless Chrome,
// against a small sidebar fixture, and prints one JSON object. No server, no jsdom: the page is answered through CDP Fetch
// interception at https://localhost/admin/b1, so location.pathname is a real route.
//
//   node tests/js/sidebar_accordion_behaviour.mjs [path-to-chrome]
//
// Run by tests/Unit/SidebarAccordionBehaviourTest.php (skipped with a clear message when node or Chrome is missing).
import { readFileSync, existsSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const chrome = process.argv[2] || process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const menuJs = readFileSync(join(root, 'public/js/admin-menu.js'), 'utf8');
const sidebarBlade = readFileSync(join(root, 'resources/views/vendor/admin/partials/sidebar.blade.php'), 'utf8');
const inline = sidebarBlade.match(/<script>\s*\/\*\s*\n\s*\* Keep the sidebar visually stable[\s\S]*?<\/script>/)?.[0];
if (!inline) { console.log(JSON.stringify({ error: 'inline restore script not found in sidebar.blade.php' })); process.exit(0); }

const tree = (name, leaves, nested = '') => `
<li class="crs-tree crs-item"><a href="#" class="crs-link crs-toggle" aria-expanded="false"><span class="crs-icon"></span><span class="crs-title">${name}</span><i class="crs-arrow"></i></a>
<ul class="crs-submenu">${leaves.map((l) => `<li class="crs-item"><a href="/admin/${l}" class="crs-link crs-leaf"><span class="crs-title">${l}</span></a></li>`).join('')}${nested}</ul></li>`;
const page = `<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"><title>fixture</title>
<style>.crs-submenu{overflow:hidden;max-height:0}.crs-tree.crs-open>.crs-submenu{max-height:none}</style>
<script>window.__pjax={};window.$=function(){return {on:function(e,f){window.__pjax[e]=f;return this;},off:function(e){delete window.__pjax[e];return this;},trigger:function(){},ready:function(){}};};</script></head>
<body class="skin-black-light"><div class="wrapper"><aside id="main-sidebar" class="main-sidebar"><script>${menuJs.replace(/<\/script>/g, '<\\/script>')}</script>
<section class="sidebar"><ul class="sidebar-menu">${tree('A', ['a1', 'a2'])}${tree('B', ['b1', 'b2'])}${tree('C', ['c1', 'c2'])}${tree('D', ['d1'], tree('D2', ['d21', 'd22']))}</ul></section>
${inline}
</aside><div class="content-wrapper"></div></div></body></html>`;

const child = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-sandbox', '--ignore-certificate-errors', '--user-data-dir=' + join(tmpdir(), 'acc-' + process.pid), '--remote-debugging-pipe', '--window-size=1400,900', 'about:blank'], { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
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
    if (u.pathname.startsWith('/admin/')) body = page;
    else { status = 404; }
    await send('Fetch.fulfillRequest', { requestId, responseCode: status, responseHeaders: [{ name: 'Content-Type', value: type }], body: Buffer.from(body, 'utf8').toString('base64') }, S);
});
await send('Page.enable', {}, S);
await send('Runtime.enable', {}, S);
await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, S);
// the previous page left three sections open
await send('Page.addScriptToEvaluateOnNewDocument', { source: `try { if (!sessionStorage.getItem('__seeded')) { sessionStorage.setItem('__seeded', '1'); sessionStorage.setItem('crsMenuState:admin', JSON.stringify({ s: 0, o: [0, 1, 2] })); } } catch (e) {}` }, S);
await send('Page.navigate', { url: 'https://localhost/admin/b1' }, S);
const ev = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true }, S); return r.result?.exceptionDetails ? { error: JSON.stringify(r.result.exceptionDetails).slice(0, 300) } : r.result?.result?.value; };
for (let n = 0; n < 40; n++) { await new Promise((r) => setTimeout(r, 250)); if ((await ev('document.readyState')) === 'complete') break; }
await new Promise((r) => setTimeout(r, 600));

const open = `[].slice.call(document.querySelectorAll('.crs-tree.crs-open')).map(function(t){return t.querySelector(':scope > .crs-toggle .crs-title').textContent.trim();})`;
const wait = (ms) => `new Promise(function(r){setTimeout(r,${ms});})`;
const click = (name) => `(function(){var t=[].slice.call(document.querySelectorAll('.crs-tree')).filter(function(x){return x.querySelector(':scope > .crs-toggle .crs-title').textContent.trim()==='${name}';})[0];t.querySelector(':scope > .crs-toggle').click();})()`;

const out = { errors };
out.loaded = await ev(`!!(window.CrsMenu && window.CrsMenu.findActiveLink)`);
out.activeHref = await ev(`(function(){var a=window.CrsMenu.findActiveLink();return a&&a.getAttribute('href');})()`);
out.afterLoadWithThreeStaleOpen = await ev(open);

await ev(click('C')); await ev(wait(900));
out.afterClickingC = await ev(open);

// ---- collapsed sidebar: toggling all three sections one after the other
await ev(`document.body.classList.add('sidebar-collapse')`); await ev(wait(500));
out.collapsedStart = await ev(open);
for (const name of ['A', 'B', 'C']) { await ev(click(name)); await ev(wait(500)); }
out.collapsedAfterTogglingABC = await ev(open);
await ev(`document.body.classList.remove('sidebar-collapse')`); await ev(wait(900));
out.afterExpanding = await ev(open);

// ---- open A, collapse, open B while collapsed, expand: B only (A was remembered, but B is what the user chose last)
await ev(click('A')); await ev(wait(900));
out.openedAThenCollapse = await ev(open);
await ev(`document.body.classList.add('sidebar-collapse')`); await ev(wait(500));
await ev(click('B')); await ev(wait(500));
await ev(`document.body.classList.remove('sidebar-collapse')`); await ev(wait(900));
out.afterCollapseOpenBExpand = await ev(open);

// ---- a nested section: open D and D2 inside it, collapse, expand: the chain comes back (D2 alone would be hidden inside a closed D)
await ev(click('D')); await ev(wait(900));
await ev(click('D2')); await ev(wait(900));
out.nestedOpen = await ev(open);
await ev(`document.body.classList.add('sidebar-collapse')`); await ev(wait(500));
out.nestedCollapsed = await ev(open);
await ev(`document.body.classList.remove('sidebar-collapse')`); await ev(wait(900));
out.nestedAfterExpand = await ev(open);
out.nestedOuterVisible = await ev(`(function(){var t=[].slice.call(document.querySelectorAll('.crs-tree')).filter(function(x){return x.querySelector(':scope > .crs-toggle .crs-title').textContent.trim()==='D2';})[0];return t.parentElement.closest('.crs-tree').classList.contains('crs-open');})()`);

// ---- pjax navigation to a page of section A
out.pjaxHandlerRegistered = await ev(`typeof window.__pjax['pjax:complete']`);
await ev(`history.pushState(null, '', '/admin/a2'); window.__pjax['pjax:complete']();`); await ev(wait(700));
out.afterPjaxToA = await ev(open);

// ---- evaluating the script a second time must not bind a second handler: one click, one toggle
await ev(`(0, eval)(${JSON.stringify(menuJs)})`);
const before = await ev(`document.querySelectorAll('.crs-tree.crs-open').length`);
await ev(click('B')); await ev(wait(900));
out.afterSecondEvaluation = { before, open: await ev(open) };
console.log(JSON.stringify(out));
child.kill();
process.exit(0);
