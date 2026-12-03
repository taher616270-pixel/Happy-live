// Proves (or disproves) that no legacy stylesheet changes how the panel UI kit looks.
//
//   php tools/panel-assets/kit-harness.php <dir>          # writes kit-with-legacy-{light,dark}.html and kit-alone-{light,dark}.html
//   node tools/panel-assets/css-conflicts.mjs <dir>       # needs playwright-core (PLAYWRIGHT_CORE=<path to it>) and Chrome (CHROME=<exe>)
//
// For every element of the kit page and every property a rule of the kit (the css-ui bundle's `.pnl-*` rules, media queries evaluated) declares on it,
// the browser's computed value in the page with the legacy stylesheets (css-pre, css-base, the AdminLTE skin) is compared with the computed value in a
// page with the kit alone. A difference means a legacy rule wins over the kit on that property; the report names the rule. Light and dark theme, a
// desktop and a phone width. Exit code 1 when there is any.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const publicDir = path.resolve(here, '../../public');
const dir = path.resolve(process.argv[2] || '');
if (!process.argv[2] || !fs.existsSync(dir)) { console.error('usage: node css-conflicts.mjs <harness dir>'); process.exit(2); }
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || 'playwright-core');
const chrome = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

const types = { '.css': 'text/css', '.js': 'text/javascript', '.html': 'text/html', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg' };
const server = http.createServer((req, res) => {
  const url = decodeURIComponent(req.url.split('?')[0]);
  const file = url.startsWith('/h/') ? path.join(dir, url.slice(3)) : path.join(publicDir, url);
  if (!file.startsWith(dir) && !file.startsWith(publicDir) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) { res.writeHead(404); res.end(); return; }
  res.writeHead(200, { 'content-type': types[path.extname(file)] || 'application/octet-stream' });
  fs.createReadStream(file).pipe(res);
}).listen(0);
const base = `http://127.0.0.1:${server.address().port}`;

// runs in the page: { "<element index>": { "<property>": "<computed value>" } } for the properties the kit's rules declare on each element
function measure(everything) {
  const kitSheet = [...document.styleSheets].find((s) => (s.href || '').includes('css-ui'));
  const rules = [];
  const walk = (list) => {
    for (const r of list) {
      if (r.type === CSSRule.STYLE_RULE) rules.push(r);
      else if (r.type === CSSRule.MEDIA_RULE && window.matchMedia(r.conditionText || r.media.mediaText).matches) walk(r.cssRules);
      else if (r.type === CSSRule.SUPPORTS_RULE && CSS.supports(r.conditionText)) walk(r.cssRules);
    }
  };
  walk(kitSheet.cssRules);
  const out = {};
  const all = [...document.body.querySelectorAll('*')];
  all.forEach((el, i) => {
    const props = new Set();
    for (const r of rules) {
      for (const sel of r.selectorText.split(',')) {
        const s = sel.trim();
        if (!s.includes('pnl-') || /::|:hover|:focus|:active|:checked|:disabled|:visited/.test(s)) continue;
        let hit = false;
        try { hit = el.matches(s); } catch (e) { hit = false; }
        if (hit) for (let k = 0; k < r.style.length; k++) { if (!r.style[k].startsWith('--')) props.add(r.style[k]); }
      }
    }
    if (!props.size) return;
    const cs = getComputedStyle(el);
    if (everything) { for (let k = 0; k < cs.length; k++) props.add(cs[k]); }
    const o = {};
    props.forEach((p) => { o[p] = cs.getPropertyValue(p); });
    out[i] = { tag: el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 3).join('.') : ''), props: o };
  });
  return out;
}

// runs in the page: the non-kit rules that set the property on the element (the culprits)
function culprits([index, prop]) {
  const el = [...document.body.querySelectorAll('*')][index];
  const found = [];
  const probe = document.createElement('div');
  const walk = (list, href) => {
    for (const r of list) {
      if (r.type === CSSRule.STYLE_RULE) {
        probe.style.cssText = r.style.cssText;   // a shorthand (border-radius) sets its longhands (border-top-left-radius)
        const value = probe.style.getPropertyValue(prop);
        if (value === '') continue;
        for (const sel of r.selectorText.split(',')) {
          try { if (el.matches(sel.trim())) found.push(`${href.split('/').pop()}  ${sel.trim()}  { ${prop}: ${value} }`); } catch (e) { /* a selector this browser cannot parse */ }
        }
      } else if (r.cssRules && (r.type !== CSSRule.MEDIA_RULE || window.matchMedia(r.conditionText || r.media.mediaText).matches)) walk(r.cssRules, href);
    }
  };
  for (const s of document.styleSheets) { if (!(s.href || '').includes('css-ui')) { try { walk(s.cssRules, s.href || 'inline'); } catch (e) { /* cross-origin sheet */ } } }
  return found.slice(0, 4);
}

// values that follow the size of the harness page's container or of an icon (the icon font is a legacy stylesheet, so the page without it draws icons 0 px high), not a rule that wins
const followsTheContainer = /^(width|inline-size|min-width|max-width|grid-template-columns|margin-inline-(start|end)|background-position-x|transform|transform-origin|perspective-origin)$/;

// ALL=1: not only the properties the kit declares but every computed property of a kit element - what the kit silently takes from the legacy
// stylesheets (box-sizing, the font, line-height ...): the list of what the kit must say itself before they can go
const ALL = !!process.env.ALL;

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const report = [];
let total = 0;
for (const theme of ['light', 'dark']) {
  for (const [name, width, height] of [['desktop', 1366, 900], ['phone', 390, 800]]) {
    const ctx = await browser.newContext({ viewport: { width, height } });
    await ctx.addInitScript((t) => { try { localStorage.setItem('admin-theme', t); } catch (e) { /* none */ } }, theme);
    const withLegacy = await ctx.newPage();
    const alone = await ctx.newPage();
    await withLegacy.goto(`${base}/h/kit-with-legacy-${theme}.html`, { waitUntil: 'networkidle' });
    await alone.goto(`${base}/h/kit-alone-${theme}.html`, { waitUntil: 'networkidle' });
    const a = await withLegacy.evaluate(measure, ALL);
    const b = await alone.evaluate(measure, ALL);
    let n = 0;
    for (const [i, entry] of Object.entries(a)) {
      const other = b[i];
      if (!other) continue;
      for (const [prop, value] of Object.entries(entry.props)) {
        if (other.props[prop] !== undefined && other.props[prop] !== value && !followsTheContainer.test(prop)) {
          n++;
          const who = ALL ? [] : await withLegacy.evaluate(culprits, [Number(i), prop]);
          report.push({ theme, viewport: name, element: entry.tag, prop, legacy: value, kit: other.props[prop], by: who });
        }
      }
    }
    console.log(`${theme} ${name}: ${Object.keys(a).length} kit elements, ${n} properties differ`);
    total += n;
    await ctx.close();
  }
}
await browser.close();
server.close();

if (ALL) {
  const byProp = new Map();
  for (const r of report) { const g = byProp.get(r.prop) || { n: 0, example: r }; g.n++; byProp.set(r.prop, g); }
  for (const [prop, g] of [...byProp].sort((x, y) => y[1].n - x[1].n)) console.log(`${String(g.n).padStart(5)}  ${prop}   e.g. ${g.example.element}: legacy ${g.example.legacy} / kit alone ${g.example.kit}`);
  console.log(`${byProp.size} properties of kit elements the kit does not set itself`);
  process.exit(0);
}

const groups = new Map();
for (const r of report) {
  const key = `${r.element} ${r.prop}: legacy ${r.legacy} / kit ${r.kit}\n      by ${r.by.join('\n         ') || '(no rule found: inheritance)'}`;
  const g = groups.get(key) || new Set();
  g.add(`${r.theme}/${r.viewport}`);
  groups.set(key, g);
}
for (const [key, where] of groups) console.log(`- ${key}\n      in ${[...where].join(', ')}`);
console.log(total === 0 ? 'OK: no legacy rule changes a property the kit declares' : `${total} differences in ${groups.size} places`);
process.exit(total === 0 ? 0 : 1);
