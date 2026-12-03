// Runs the numbers block of public/js/panel-kit.js (between "numbers are Latin" and the user-picker block) against a tiny DOM stub and prints one JSON object.
// What it proves: the digits typed in Arabic become 0-9 and NOTHING else about the text is changed (no clamping, no dropped minus, no dropped letters); a value that is
// wrong (negative with min >= 0, outside min..max, "1e5") is marked invalid with a message and the form's submit is stopped; a number input is turned into a text one.
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const src = readFileSync(join(root, 'public/js/panel-kit.js'), 'utf8');
const a = src.indexOf('/* ---- numbers are Latin');
const b = src.indexOf('/* ---- <x-panel.user-picker>');
if (a < 0 || b < a) { console.log(JSON.stringify({ error: 'block not found' })); process.exit(0); }

const handlers = {};
const makeNote = () => ({ className: '', textContent: '', setAttribute() {}, remove() { this.gone = true; } });
const document = {
  addEventListener: (type, fn) => { (handlers[type] ||= []).push(fn); },
  querySelectorAll: () => [],
  createElement: makeNote,
  body: {},
};
const window = {};
vm.runInNewContext(src.slice(a, b), { document, window, MutationObserver: class { observe() {} }, parseFloat, String, isNaN });

const field = (attrs, value) => {
  const own = { ...attrs }, classes = new Set();
  return {
    type: 'number', value, validity: '', note: null,
    getAttribute: (k) => (k in own ? own[k] : null), setAttribute: (k, v) => { own[k] = v; }, removeAttribute: (k) => { delete own[k]; }, hasAttribute: (k) => k in own,
    classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)), contains: (c) => classes.has(c) },
    setCustomValidity(m) { this.validity = m; },
    closest: () => null, parentNode: { insertBefore(n) { n.inserted = true; } }, nextSibling: null, focus() {},
    invalid: () => classes.has('is-invalid'),
  };
};
const fire = (type, target, extra = {}) => { const ev = { target, prevented: false, preventDefault() { this.prevented = true; }, stopImmediatePropagation() {}, ...extra }; (handlers[type] || []).forEach((fn) => fn(ev)); return ev; };
const typed = (attrs, text) => { const f = field({ 'data-numeric': '', ...attrs }, text); fire('input', f); fire('change', f); return f; };
const out = (f) => ({ value: f.value, invalid: f.invalid(), message: f.validity });

const result = {
  arabic: out(typed({ min: '0' }, '٣٠')),
  persian: out(typed({}, '۱٫۵')),
  negative: out(typed({ min: '0' }, '-5')),
  negativeMin1: out(typed({ min: '1' }, '-5')),
  overMax: out(typed({ min: '0', max: '100' }, '250')),
  underMin: out(typed({ min: '1' }, '0')),
  exponent: out(typed({ min: '0' }, '1e5')),
  trailingMinus: out(typed({}, '5-')),
  letters: out(typed({}, 'abc')),
  okSigned: out(typed({}, '-2.5')),
  okEmpty: out(typed({ min: '1' }, '')),
  okInRange: out(typed({ min: '1', max: '10' }, '10')),
};

// an error clears as soon as it is put right
const fixing = typed({ min: '0' }, '-5');
fixing.value = '5';
fire('input', fixing);
result.cleared = out(fixing);

// the form does not submit while a field is wrong, and does when every field is right
const bad = field({ 'data-numeric': '', min: '0' }, '-5');
const good = field({ 'data-numeric': '', min: '0' }, '5');
const form = { querySelectorAll: () => [good, bad] };
result.submitBlocked = fire('submit', form.querySelectorAll ? form : form).prevented;
bad.value = '6';
result.submitAllowed = !fire('submit', form).prevented;

// a number input a feature printed is turned into a text one with a digits keyboard
const upgraded = field({ min: '0', step: '1' }, '30');
document.querySelectorAll = () => [upgraded];
(handlers.DOMContentLoaded || []).forEach((fn) => fn());
result.upgraded = { type: upgraded.type, mode: upgraded.getAttribute('inputmode'), marked: upgraded.hasAttribute('data-numeric') };

console.log(JSON.stringify(result));
