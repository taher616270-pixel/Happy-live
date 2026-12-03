// Runs the inline <script> blocks of a rendered admin widget in a fake browser,
// drives a fake clock, and reports how many polling requests fired before and
// after a pjax navigation. Input (stdin): JSON array of script bodies.
// Output (stdout): JSON, see the bottom of this file
const vm = require('vm');

const scripts = JSON.parse(require('fs').readFileSync(0, 'utf8'));

let requests = 0;
let nextId = 1;
const intervals = new Map();
const handlers = { once: {}, on: {} };
const domReady = [];

const noop = () => {};
const canvas = { getContext: () => ({}) };

function $(target) {
    return {
        one: (evt, fn) => { (handlers.once[evt] = handlers.once[evt] || []).push(fn); return $(target); },
        on: (evt, fn) => { (handlers.on[evt] = handlers.on[evt] || []).push(fn); return $(target); },
        ready: (fn) => { domReady.push(fn); return $(target); },
    };
}
$.ajax = () => { requests++; };

function Chart() {
    this.data = { datasets: [{}, {}] };
    this.update = noop;
    this.destroy = noop;
}

const document = {
    readyState: 'loading',
    addEventListener: (evt, fn) => { if (evt === 'DOMContentLoaded') domReady.push(fn); },
    getElementById: () => canvas,
};

const sandbox = {
    $, jQuery: $, Chart, document,
    window: {},
    console: { log: noop, error: noop },
    fetch: () => { requests++; return new Promise(noop); },
    setInterval: (fn, ms) => { const id = nextId++; intervals.set(id, { fn, ms }); return id; },
    clearInterval: (id) => { intervals.delete(id); },
};
sandbox.window = sandbox;
vm.createContext(sandbox);

const errors = [];
function evalScripts() {
    for (const code of scripts) {
        try { vm.runInContext(code, sandbox); } catch (e) { errors.push(e.name + ': ' + e.message); }
    }
}

function runSeconds(seconds) {
    for (let t = 10; t <= seconds; t += 10) {
        for (const { fn } of [...intervals.values()]) fn();
    }
}

function leavePage() {
    (handlers.once['pjax:start'] || []).splice(0).forEach((fn) => fn());
    (handlers.on['pjax:start'] || []).forEach((fn) => fn());
}

// 1. full page load
evalScripts();
document.readyState = 'complete';
domReady.splice(0).forEach((fn) => fn());
runSeconds(60);
const before = requests;

// 2. pjax navigation away
leavePage();
requests = 0;
runSeconds(60);
const after = requests;
const activeAfterLeaving = intervals.size;

// 3. pjax back to the page: the inline scripts are evaluated again in the same
// document (same global scope), DOMContentLoaded does not fire again
requests = 0;
evalScripts();
domReady.splice(0); // DOMContentLoaded listeners registered now are never called
runSeconds(60);
const afterReturn = requests;
const activeAfterReturn = intervals.size;

// 4. and away once more
leavePage();
requests = 0;
runSeconds(60);

process.stdout.write(JSON.stringify({
    before, after, activeIntervals: activeAfterLeaving,
    afterReturn, activeAfterReturn, errors, afterSecondLeave: requests, activeAfterSecondLeave: intervals.size,
}));
