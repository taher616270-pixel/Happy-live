// Drives the REAL public/js/panel-kit.js on a page rendered from the REAL <x-panel.repeater> (the PHP test writes it) in headless Chrome and prints one JSON object on stdout.
// Anything else (Chrome's own noise, a crash) goes to stderr, never into the JSON.
//   node tests/js/repeater_behaviour.mjs <rendered-fixture.html> <path-to-chrome>
// Run by tests/Browser/PanelRepeaterBrowserTest.php (the "Browser" testsuite).
import { readFileSync, writeFileSync, mkdtempSync, rmSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { pathToFileURL, fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const fixture = process.argv[2];
const chrome = process.argv[3];
if (!fixture || !chrome) { console.error('usage: node repeater_behaviour.mjs <fixture.html> <chrome>'); process.exit(2); }
const kit = readFileSync(join(root, 'public/js/panel-kit.js'), 'utf8').replace(/<\/script>/g, '<\\/script>');
const body = readFileSync(fixture, 'utf8');

const scenario = `
(function () {
  var out = {}, box = document.querySelector('[data-repeater]'), form = document.querySelector('form');
  var rows = function () { return [].slice.call(box.querySelectorAll('[data-repeater-row]')); };
  var posted = function () { return Array.from(new FormData(form).entries()).filter(function (p) { return p[0].slice(-6) === '[name]'; }).map(function (p) { return p[0] + '=' + p[1]; }); };
  var click = function (el) { el.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true})); };
  var set = function (i, v) { rows()[i].querySelector('input[name$="[name]"]').value = v; };
  var changes = 0; box.addEventListener('change', function () { changes++; });
  out.start = { rows: rows().length, removeDisabled: rows()[0].querySelector('[data-repeater-remove]').disabled, upDisabled: rows()[0].querySelector('[data-repeater-up]').disabled, downDisabled: rows()[0].querySelector('[data-repeater-down]').disabled };
  click(box.querySelector('[data-repeater-add]'));
  out.afterAdd = { rows: rows().length, removeDisabled: rows()[0].querySelector('[data-repeater-remove]').disabled, newBlank: rows()[1].querySelector('input[name$="[name]"]').value, typeDefault: rows()[1].querySelector('select').value, focused: document.activeElement === rows()[1].querySelector('input:not([type=hidden])') };
  out.edges = { firstUp: rows()[0].querySelector('[data-repeater-up]').disabled, firstDown: rows()[0].querySelector('[data-repeater-down]').disabled, lastUp: rows()[1].querySelector('[data-repeater-up]').disabled, lastDown: rows()[1].querySelector('[data-repeater-down]').disabled };
  set(0, 'A'); set(1, 'B');
  click(rows()[1].querySelector('[data-repeater-up]'));
  out.afterUp = posted();
  // the arrow down on the first row puts it back after the other one
  click(rows()[0].querySelector('[data-repeater-down]'));
  out.afterDown = posted();
  // a disabled arrow does nothing
  var lastDown = rows()[1].querySelector('[data-repeater-down]');
  click(lastDown);
  out.afterDisabledDown = posted();
  click(rows()[1].querySelector('[data-repeater-up]'));
  click(box.querySelector('[data-repeater-add]')); set(2, 'C');
  out.threeRows = { posted: posted(), addDisabled: box.querySelector('[data-repeater-add]').disabled };
  click(rows()[0].querySelector('[data-repeater-remove]'));
  out.afterRemove = posted();
  var ids = rows().map(function (r) { return r.querySelector('input[name$="[name]"]').id; });
  out.idsUnique = new Set(ids).size === ids.length;

  // a drag that starts anywhere but the handle (selecting text in a box) must not move a row
  var last = rows()[1], first = rows()[0];
  var over = function (target, y) { target.getBoundingClientRect = function () { return {top: 100, height: 40}; }; var e = new Event('dragover', {bubbles: true, cancelable: true}); e.clientY = y; target.dispatchEvent(e); };
  last.dispatchEvent(new Event('dragstart', {bubbles: true}));
  over(first, 101);
  last.dispatchEvent(new Event('dragend', {bubbles: true}));
  out.dragWithoutHandle = { posted: posted(), draggable: last.draggable };

  // pressing the handle and letting go without dragging leaves the row not draggable
  last.querySelector('[data-repeater-handle]').dispatchEvent(new MouseEvent('mousedown', {bubbles: true}));
  out.draggableAfterHandle = last.draggable;
  document.dispatchEvent(new MouseEvent('mouseup', {bubbles: true}));
  out.draggableAfterMouseup = last.draggable;

  // drag the last row above the first by its handle
  last.querySelector('[data-repeater-handle]').dispatchEvent(new MouseEvent('mousedown', {bubbles: true}));
  last.dispatchEvent(new Event('dragstart', {bubbles: true}));
  over(first, 101);
  last.dispatchEvent(new Event('dragend', {bubbles: true}));
  out.afterDrag = posted();
  out.draggableAfterDrop = last.draggable;
  out.changes = changes;
  document.getElementById('out').textContent = JSON.stringify(out);
})();`;

const page = `<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"></head><body>${body}<pre id="out"></pre>
<script>window.addEventListener('error', function (e) { document.getElementById('out').textContent = JSON.stringify({error: String(e.message)}); });</script>
<script>${kit}</script><script>window.addEventListener('load', function () { try { ${scenario} } catch (e) { document.getElementById('out').textContent = JSON.stringify({error: String(e && e.stack || e)}); } });</script></body></html>`;

const dir = mkdtempSync(join(tmpdir(), 'repeater-'));
let code = 0;
try {
    const file = join(dir, 'page.html');
    writeFileSync(file, page);
    const r = spawnSync(chrome, ['--headless=new', '--disable-gpu', '--no-sandbox', '--user-data-dir=' + join(dir, 'profile'), '--virtual-time-budget=4000', '--dump-dom', pathToFileURL(file).href], { encoding: 'utf8', timeout: 60000 });
    const m = /<pre id="out">([\s\S]*?)<\/pre>/.exec(r.stdout || '');
    if (r.stderr) console.error(r.stderr.slice(0, 2000));
    if (!m) { console.error('Chrome gave no result (exit ' + r.status + ', error ' + (r.error ? r.error.message : 'none') + ')'); code = 1; }
    else console.log(m[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
} finally {
    rmSync(dir, { recursive: true, force: true });
}
process.exit(code);
