// Renders the panel's real token + table CSS (the output of the css.theme-tokens Blade view, passed as a file) over three tables that
// are marked up the way the pages mark them up, in light and dark and in LTR and RTL, in headless Chrome, and prints the computed styles
// as one JSON object. No server: the page is answered through CDP Fetch interception.
//
//   node tests/js/data_table_look.mjs <path-to-rendered-css-html> [path-to-chrome]
//
// Run by tests/Feature/Admin/DataTableLooksTheSameEverywhereTest.php (skipped with a clear message when node or Chrome is missing).
import { readFileSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { join } from 'node:path';
import { tmpdir } from 'node:os';

const cssHtml = readFileSync(process.argv[2], 'utf8');
const chrome = process.argv[3] || process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

const table = (cls, extra = '') => `<table class="${cls}"${extra}><thead><tr><th><i class="fa fa-user"></i> Name</th><th>Total</th></tr></thead>
<tbody><tr><td>Row 1</td><td>10</td></tr><tr><td>Row 2</td><td>20</td></tr><tr><td>Row 3</td><td>30</td></tr></tbody></table>`;
const page = (dir, dark) => `<!doctype html><html lang="${dir === 'rtl' ? 'ar' : 'en'}" dir="${dir}" class="${dark ? 'dark-mode' : ''}"><head><meta charset="utf-8">
${cssHtml}
</head><body class="${dark ? 'dark-mode' : ''}" style="margin:0;padding:20px">
<div id="a">${table('data-table')}</div>
<div id="b">${table('table table-hover align-middle data-table', ' style="margin-bottom: 0;"')}</div>
<div id="c" class="card">${table('data-table')}</div>
<div id="empty" class="empty-table"><i class="fa fa-inbox"></i><p>Nothing here</p></div>
<span id="p-head" style="background:var(--table-head-bg)"></span><span id="p-odd" style="background:var(--row-odd)"></span><span id="p-even" style="background:var(--row-even)"></span><span id="p-hover" style="background:var(--row-hover)"></span><span id="p-border" style="border-top:1px solid var(--border)"></span>
</body></html>`;

const child = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-sandbox', '--ignore-certificate-errors', '--user-data-dir=' + join(tmpdir(), 'dt-' + process.pid), '--remote-debugging-pipe', '--window-size=1200,900', 'about:blank'], { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'] });
let id = 1, buf = ''; const waiting = new Map(); const listeners = [];
child.stdio[4].on('data', (d) => { buf += d.toString('utf8'); let i; while ((i = buf.indexOf('\0')) !== -1) { const m = JSON.parse(buf.slice(0, i)); buf = buf.slice(i + 1); if (m.id && waiting.has(m.id)) { waiting.get(m.id)(m); waiting.delete(m.id); } else listeners.forEach((l) => l(m)); } });
const send = (method, params = {}, sessionId) => new Promise((res) => { const n = id++; waiting.set(n, res); child.stdio[3].write(JSON.stringify({ id: n, method, params, ...(sessionId ? { sessionId } : {}) }) + '\0'); });
const { result: { targetId } } = await send('Target.createTarget', { url: 'about:blank' });
const { result: { sessionId: S } } = await send('Target.attachToTarget', { targetId, flatten: true });
const pages = { '/ltr-light': page('ltr', false), '/ltr-dark': page('ltr', true), '/rtl-light': page('rtl', false), '/rtl-dark': page('rtl', true) };
listeners.push(async (m) => {
    if (m.method !== 'Fetch.requestPaused') return;
    const { requestId, request } = m.params;
    const u = new URL(request.url);
    const body = pages[u.pathname] ?? '';
    await send('Fetch.fulfillRequest', { requestId, responseCode: pages[u.pathname] ? 200 : 204, responseHeaders: [{ name: 'Content-Type', value: 'text/html' }], body: Buffer.from(body, 'utf8').toString('base64') }, S);
});
await send('Page.enable', {}, S);
// the panel picks its theme from localStorage('admin-theme') (dark when unset), so say which one this page is
await send('Page.addScriptToEvaluateOnNewDocument', { source: "try { localStorage.setItem('admin-theme', location.pathname.indexOf('dark') !== -1 ? 'dark' : 'light'); } catch (e) {}" }, S);
await send('Runtime.enable', {}, S);
await send('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, S);
const ev = async (expr) => { const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true }, S); return r.result?.exceptionDetails ? { error: JSON.stringify(r.result.exceptionDetails).slice(0, 300) } : r.result?.result?.value; };
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

const probe = `(function(){
  var cs = function(el, props){ var s = getComputedStyle(el), o = {}; props.forEach(function(p){ o[p] = s[p]; }); return o; };
  var pick = function(sel){ return document.querySelector(sel); };
  var out = { tables: {} };
  ['a','b','c'].forEach(function(k){
    var t = pick('#'+k+' table');
    var th = t.querySelector('th'), tds = t.querySelectorAll('tbody tr'), td1 = tds[0].querySelector('td');
    out.tables[k] = {
      table: cs(t, ['width','borderCollapse','backgroundColor','color']),
      th: cs(th, ['paddingTop','paddingRight','paddingBottom','paddingLeft','fontSize','fontWeight','textTransform','textAlign','backgroundColor','color','borderBottomWidth','whiteSpace']),
      thIcon: cs(th.querySelector('i'), ['marginLeft','marginRight']),
      td: cs(td1, ['paddingTop','paddingRight','paddingBottom','paddingLeft','fontSize','textAlign','color','borderTopWidth','borderTopColor']),
      firstRowTop: cs(tds[0].querySelector('td'), ['borderTopWidth']).borderTopWidth,
      odd: cs(tds[0].querySelector('td'), ['backgroundColor']).backgroundColor,
      even: cs(tds[1].querySelector('td'), ['backgroundColor']).backgroundColor,
      cellRight: Math.round(td1.getBoundingClientRect().right), cellLeft: Math.round(td1.getBoundingClientRect().left), tableRight: Math.round(t.getBoundingClientRect().right), tableLeft: Math.round(t.getBoundingClientRect().left)
    };
  });
  var bg = function(id){ return getComputedStyle(document.getElementById(id)).backgroundColor; };
  out.tokens = { head: bg('p-head'), odd: bg('p-odd'), even: bg('p-even'), hover: bg('p-hover'), border: getComputedStyle(document.getElementById('p-border')).borderTopColor };
  var e = document.getElementById('empty');
  out.empty = { display: getComputedStyle(e).display, direction: getComputedStyle(e).flexDirection, align: getComputedStyle(e).alignItems, padding: getComputedStyle(e).paddingTop, color: getComputedStyle(e).color };
  var r = document.querySelectorAll('#a tbody tr')[1].getBoundingClientRect();
  out.hoverPoint = { x: Math.round(r.left + r.width / 2), y: Math.round(r.top + r.height / 2) };
  return out;
})()`;

const out = {};
for (const name of Object.keys(pages)) {
    await send('Page.navigate', { url: 'https://localhost' + name }, S);
    for (let n = 0; n < 40; n++) { await wait(150); if ((await ev('document.readyState')) === 'complete') break; }
    await wait(200);
    const r = await ev(probe);
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: r.hoverPoint.x, y: r.hoverPoint.y }, S);
    await wait(400);
    r.hoverRow2 = await ev(`getComputedStyle(document.querySelectorAll('#a tbody tr')[1].querySelector('td')).backgroundColor`);
    out[name.slice(1)] = r;
}
console.log(JSON.stringify(out));
child.kill();
process.exit(0);
