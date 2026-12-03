// Runs the inline <script> blocks of a rendered panel view in a fake browser with a fake clock and reports how many timers are
// alive and how many requests fired before / after a pjax navigation. stdin: JSON array of script bodies. stdout: JSON.
const vm = require('vm');
const scripts = JSON.parse(require('fs').readFileSync(0, 'utf8'));

let requests = 0;
let nextId = 1;
const intervals = new Map();
const once = {};
const domReady = [];
const noop = () => {};

function chain() {
    const f = function () { return chain(); };
    return new Proxy(f, {
        get: (t, k) => (k === Symbol.toPrimitive ? () => '' : k === 'length' ? 0 : chain()),
        apply: () => chain(),
    });
}

function $(target) {
    if (typeof target === 'function') { target(); return chain(); }
    return {
        one: (evt, fn) => { (once[evt] = once[evt] || []).push(fn); return $(); },
        ready: (fn) => { domReady.push(fn); return $(); },
        on: () => $(), off: () => $(),
        each: noop, length: 0, text: noop, html: noop, val: noop, css: noop, data: noop, addClass: noop, removeClass: noop,
    };
}
$.getJSON = () => { requests++; return { fail: noop, done: noop }; };
$.ajax = () => { requests++; return { fail: noop, done: noop }; };

function Chart() { this.data = { datasets: [{}, {}] }; this.update = noop; this.destroy = noop; }

const el = {
    addEventListener: noop, getContext: () => ({}), classList: { add: noop, remove: noop },
    style: {}, hidden: false, textContent: '', innerHTML: '',
};
const sandbox = {
    $, jQuery: $, Chart,
    document: {
        readyState: 'loading',
        addEventListener: (e, fn) => { if (e === 'DOMContentLoaded') domReady.push(fn); },
        getElementById: () => el, querySelectorAll: () => [], querySelector: () => el,
    },
    window: {}, console: { log: noop, error: noop }, location: { href: '' },
    fetch: () => { requests++; return new Promise(noop); },
    setInterval: (fn, ms) => { const id = nextId++; intervals.set(id, { fn, ms }); return id; },
    clearInterval: (id) => { intervals.delete(id); },
};
sandbox.window = sandbox;
sandbox.window.addEventListener = noop;
vm.createContext(sandbox);

const errors = [];
for (const code of scripts) {
    try { vm.runInContext(code, sandbox); } catch (e) { errors.push(e.name + ': ' + e.message); }
}
sandbox.document.readyState = 'complete';
domReady.splice(0).forEach((fn) => { try { fn(); } catch (e) { errors.push(e.name + ': ' + e.message); } });

const aliveOnPage = intervals.size;
for (let t = 0; t < 120; t++) for (const { fn } of [...intervals.values()]) { try { fn(); } catch (e) { /* a fake DOM */ } }
const before = requests;

(once['pjax:start'] || []).splice(0).forEach((fn) => fn());
requests = 0;
const aliveAfter = intervals.size;
for (let t = 0; t < 120; t++) for (const { fn } of [...intervals.values()]) { try { fn(); } catch (e) { /* a fake DOM */ } }

process.stdout.write(JSON.stringify({ aliveOnPage, before, aliveAfter, after: requests, errors }));
