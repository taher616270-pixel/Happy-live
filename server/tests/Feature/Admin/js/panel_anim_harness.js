// Runs public/js/panel-anim.js in a fake browser; prints how the player manager behaves.
const vm = require('vm');
const fs = require('fs');
const path = require('path');

const code = fs.readFileSync(path.join(__dirname, '..', '..', '..', '..', 'public', 'js', 'panel-anim.js'), 'utf8');

function videoEl(i) {
    const video = { src: null, plays: 0, pauses: 0, getAttribute() { return this.src; }, setAttribute(k, v) { this.src = v; }, play() { this.plays++; return { catch() {} }; }, pause() { this.pauses++; } };
    return {
        i, video,
        getAttribute: (k) => ({ 'data-anim': 'video', 'data-src': 'v' + i + '.mp4', 'data-autoplay': '1' })[k],
        querySelector: (s) => (s === 'video' ? video : null),
    };
}

function browser(elements, withObserver) {
    const jq = [];
    let observer = null;
    const doc = {
        readyState: 'complete',
        body: {},
        addEventListener() {},
        querySelectorAll: () => elements,
    };
    const sandbox = {
        document: doc,
        console: { error() {} },
        MutationObserver: function () { this.observe = () => {}; },
        jQuery: () => ({ on: (events) => jq.push(events) }),
    };
    if (withObserver) {
        sandbox.IntersectionObserver = function (cb) {
            observer = { cb, watched: [] };
            this.observe = (el) => observer.watched.push(el);
        };
    }
    sandbox.window = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(code, sandbox);
    return { sandbox, jq, observer: () => observer };
}

const playing = (els) => els.filter((e) => e.video.plays > e.video.pauses).length;
const out = {};

{ // 14 rows scroll into view at once: 12 play, 2 wait; one leaves, a waiting one takes its place
    const els = Array.from({ length: 14 }, (_, i) => videoEl(i));
    const b = browser(els, true);
    const o = b.observer();
    o.cb(els.map((el) => ({ target: el, isIntersecting: true })));
    out.cap = { playing: playing(els), srcSet: els.filter((e) => e.video.src).length };
    o.cb([{ target: els[0], isIntersecting: false }]);
    out.drain = { playing: playing(els), firstPaused: els[0].video.pauses, thirteenthPlays: els[12].video.plays, fourteenthPlays: els[13].video.plays };
    o.cb([{ target: els[13], isIntersecting: false }]); // a waiting one leaves: it never played, nothing to pause
    out.waitingLeaves = { fourteenthPlays: els[13].video.plays, fourteenthPauses: els[13].video.pauses };
    b.sandbox.initPanelAnims();
    out.reinit = { watched: o.watched.length };
}

{ // no IntersectionObserver: they start at once, still capped
    const els = Array.from({ length: 14 }, (_, i) => videoEl(i));
    browser(els, false);
    out.fallback = { playing: playing(els) };
}

{ // pjax/modal hook is bound exactly once
    const b = browser([], true);
    out.pjax = b.jq;
}

process.stdout.write(JSON.stringify(out));
