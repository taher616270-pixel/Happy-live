// Runs public/js/panel-anim.js in a fake phone / weak desktop / desktop; prints what plays and what is downloaded.
const vm = require('vm');
const fs = require('fs');
const path = require('path');

const code = fs.readFileSync(path.join(__dirname, '..', '..', '..', '..', 'public', 'js', 'panel-anim.js'), 'utf8');

function videoEl(i, extra) {
    const attrs = { 'data-anim': 'video', 'data-src': 'v' + i + '.mp4', 'data-autoplay': '1', ...(extra || {}) };
    const classes = new Set();
    const video = {
        src: null, plays: 0, pauses: 0, loads: 0,
        getAttribute() { return this.src; }, setAttribute(k, v) { this.src = v; }, removeAttribute() { this.src = null; },
        play() { this.plays++; return { catch() {} }; }, pause() { this.pauses++; }, load() { this.loads++; },
    };
    return {
        i, video, attrs, classes,
        getAttribute: (k) => (k in attrs ? attrs[k] : null),
        setAttribute: (k, v) => { attrs[k] = v; },
        hasAttribute: (k) => k in attrs,
        classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c) },
        querySelector: (s) => (s === 'video' ? video : null),
    };
}

function browser(elements, env) {
    let observer = null;
    const listeners = {};
    const doc = {
        readyState: 'complete', body: {},
        addEventListener: (type, fn) => { listeners[type] = fn; },
        querySelectorAll: () => elements,
    };
    const sandbox = {
        document: doc,
        console: { error() {} },
        MutationObserver: function () { this.observe = () => {}; },
        jQuery: () => ({ on: () => {} }),
        navigator: env.navigator || {},
        matchMedia: (q) => ({ matches: (env.media || []).indexOf(q) !== -1 }),
        IntersectionObserver: function (cb) { observer = { cb, watched: [] }; this.observe = (el) => observer.watched.push(el); },
    };
    sandbox.window = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(code, sandbox);
    const prevented = [];
    const tap = (el) => listeners.click({ target: { closest: () => el }, preventDefault() { prevented.push(el.i); } });
    const key = (el, k) => { el.click = () => tap(el); return listeners.keydown({ key: k, target: { closest: () => el }, preventDefault() {} }); };
    return { sandbox, observer: () => observer, tap, key, prevented };
}

const downloading = (els) => els.filter((e) => e.video.src).length;
const playing = (els) => els.filter((e) => e.classes.has('is-on')).length;
const scrollAll = (b, els) => { const o = b.observer(); if (o) o.cb(els.map((el) => ({ target: el, isIntersecting: true }))); };
const out = {};

{ // phone (narrow screen): 20 rows come into view, nothing downloads, nothing plays; a tap plays one; the next tap swaps
    const els = Array.from({ length: 20 }, (_, i) => videoEl(i, { 'data-label': 'Play animation' }));
    const b = browser(els, { media: ['(max-width: 820px)'] });
    scrollAll(b, els);
    out.phoneA11y = { role: els[0].attrs.role, tabindex: els[0].attrs.tabindex, label: els[0].attrs['aria-label'] };
    out.phone = { mode: b.sandbox.panelAnimMode, observed: b.observer() ? b.observer().watched.length : 0, tapMarked: els.filter((e) => e.attrs['data-anim-tap']).length, downloading: downloading(els), plays: els.reduce((n, e) => n + e.video.plays, 0) };
    b.tap(els[0]);
    out.phonePressed = { first: els[0].attrs['aria-pressed'], other: els[1].attrs['aria-pressed'] || null };
    out.phoneTap1 = { downloading: downloading(els), playing: playing(els), src: els[0].video.src };
    b.tap(els[3]);
    out.phoneTap2 = { downloading: downloading(els), playing: playing(els), firstSrcFreed: els[0].video.src === null, firstPaused: els[0].video.pauses, secondSrc: els[3].video.src };
    b.tap(els[3]);
    out.phoneTap3 = { playing: playing(els), downloading: downloading(els), pressedAfterStop: els[3].attrs['aria-pressed'] };
    b.key(els[5], 'x');
    out.keyOther = playing(els);
    b.key(els[5], 'Enter');
    out.keyEnter = { playing: playing(els), src: els[5].video.src };
}

{ // little memory, data saver: the same as a phone
    for (const [name, navigator] of [['lowMemory', { deviceMemory: 2 }], ['saveData', { connection: { saveData: true } }]]) {
        const els = Array.from({ length: 8 }, (_, i) => videoEl(i));
        const b = browser(els, { navigator });
        scrollAll(b, els);
        out[name] = { mode: b.sandbox.panelAnimMode, downloading: downloading(els) };
    }
}

{ // a picture with its own full-size preview keeps that on tap
    const el = videoEl(0, { 'data-preview-svga': 'x.svga' });
    const b = browser([el], { media: ['(max-width: 820px)'] });
    b.tap(el);
    out.previewKept = { plays: el.video.plays, downloading: downloading([el]) };
}

{ // weak desktop (3 cores): autoplay stays, 2 at once
    const els = Array.from({ length: 14 }, (_, i) => videoEl(i));
    const b = browser(els, { navigator: { hardwareConcurrency: 3 } });
    scrollAll(b, els);
    out.weak = { mode: b.sandbox.panelAnimMode, playing: playing(els) };
}

{ // a normal desktop: 12 at once, as before
    const els = Array.from({ length: 14 }, (_, i) => videoEl(i));
    const b = browser(els, { navigator: { hardwareConcurrency: 8, deviceMemory: 8 } });
    scrollAll(b, els);
    out.desktop = { mode: b.sandbox.panelAnimMode, playing: playing(els), tapMarked: els.filter((e) => e.attrs['data-anim-tap']).length };
}

{ // each phone signal alone makes tap mode; no signal at all is the full desktop
    const mode = (env) => { const els = [videoEl(0)]; const b = browser(els, env); scrollAll(b, els); return b.sandbox.panelAnimMode; };
    out.signals = {
        narrow: mode({ media: ['(max-width: 820px)'], navigator: { hardwareConcurrency: 8 } }),
        touchOnly: mode({ media: ['(pointer: coarse) and (hover: none)'], navigator: { hardwareConcurrency: 8 } }),
        reducedMotion: mode({ media: ['(prefers-reduced-motion: reduce)'], navigator: { hardwareConcurrency: 8 } }),
        memory4: mode({ navigator: { deviceMemory: 4, hardwareConcurrency: 8 } }),
        memory8: mode({ navigator: { deviceMemory: 8, hardwareConcurrency: 8 } }),
        none: mode({ navigator: { hardwareConcurrency: 8 } }),
    };
}

{ // the keyboard: Enter and Space press, another key does nothing; no data-label falls back to the title
    const el = videoEl(0, { title: 'Open full size' });
    const b = browser([el], { media: ['(max-width: 820px)'] });
    out.titleLabel = el.attrs['aria-label'];
    b.key(el, 'x');
    out.afterX = playing([el]);
    b.key(el, ' ');
    out.afterSpace = playing([el]);
}

{ // the tap stops the browser's own click; a picture with a preview of its own is left to it
    const play = videoEl(0);
    const prev = videoEl(1, { 'data-preview-src': 'x.webp' });
    const svga = videoEl(2, { 'data-preview-svga': 'x.svga' });
    const b = browser([play, prev, svga], { media: ['(max-width: 820px)'] });
    b.tap(play); b.tap(prev); b.tap(svga);
    out.clicks = { prevented: b.prevented, playing: playing([play, prev, svga]), previewPlays: prev.video.plays + svga.video.plays };
}

{ // aria-pressed belongs to the phone button only
    const els = Array.from({ length: 2 }, (_, i) => videoEl(i));
    const b = browser(els, { navigator: { hardwareConcurrency: 8, deviceMemory: 8 } });
    scrollAll(b, els);
    out.desktopPressed = els.map((e) => e.attrs['aria-pressed'] || null);
}

process.stdout.write(JSON.stringify(out));
