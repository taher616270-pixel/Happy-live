// Runs Modules/AnimatedMedia/Resources/public/js/animated-media.js against a fake page and a fake svga.min.js that, like the real one, calls getContext on
// whatever box it is given (a div breaks it: "getContext is not a function"). Prints what happened as JSON.
//   node Modules/AnimatedMedia/Tests/js/svga_canvas.mjs   (run by Modules/AnimatedMedia/Tests/Feature/SvgaPlayerGetsACanvasTest.php)
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const src = readFileSync(new URL('../../Resources/public/js/animated-media.js', import.meta.url), 'utf8');

function box(tag, w = 80, h = 60) {
  const e = { tag, children: [], clientWidth: w, clientHeight: h, style: {}, dataset: {}, attrs: {}, className: '', nodeType: 1 };
  e.appendChild = (c) => { e.children.push(c); return c; };
  e.querySelector = (sel) => (sel.includes('canvas') ? e.children.find((c) => c.tag === 'canvas') ?? null : sel.includes('img') ? e.children.find((c) => c.tag === 'img') ?? null : null);
  e.querySelectorAll = () => e.descendants ?? [];
  e.getAttribute = (k) => e.attrs[k] ?? null;
  Object.defineProperty(e, 'textContent', { set() { e.children = []; }, get() { return ''; } });
  if (tag === 'canvas') e.getContext = () => ({});
  return e;
}

function page(boxes, { preBound = false, failLoads = false } = {}) {
  const out = { players: [], parsers: [], loads: [], errors: [], started: 0, stopped: 0, observers: 0, jq: [], kinds: [], frames: 0, cleared: 0, disconnected: 0, mutate: null };
  const observers = new Map();
  const ctx = {
    console: { error: (...a) => out.errors.push(a.join(' ')) },
    URL, setTimeout: (f) => f(), devicePixelRatio: 1,
    MutationObserver: class { constructor(cb) { out.mutate = cb; } observe() {} },
    jQuery: () => ({ on: (events) => out.jq.push(events) }),
    SVGA: {
      Player: class { constructor(c) { out.players.push(typeof c.getContext === 'function'); this.c = c; } setVideoItem() {} startAnimation() { out.started++; } stopAnimation() { out.stopped++; } stepToFrame() { out.frames++; } clear() { out.cleared++; } },
      Parser: class { constructor(c) { out.parsers.push(typeof c.getContext === 'function'); } load(url, ok, fail) { out.loads.push(url); if (failLoads) fail(); else ok({}); } },
    },
  };
  ctx.IntersectionObserver = class {
    constructor(cb) { this.cb = cb; out.observers++; }
    observe(el) { observers.set(el, this.cb); }
    disconnect() { out.disconnected++; }
  };
  ctx.document = {
    readyState: 'complete', currentScript: null, body: {}, getElementById: () => null,
    createElement: (t) => box(t), querySelectorAll: (sel) => (sel === '.svga-player' ? boxes : []), addEventListener() {},
  };
  ctx.window = ctx;
  if (preBound) ctx.__svgaPanelPlayerBound = true;
  ctx.panelLoadScript = (n, u, check, done) => done();
  const hooks = {};
  ctx.panelAnimPlayer = (kind, h) => { hooks[kind] = h; out.kinds.push(kind); };
  vm.runInNewContext(src, ctx);
  const see = (el, visible) => observers.get(el)([{ isIntersecting: visible }]);

  return { out, ctx, hooks, see };
}

const result = {};

{ // a box gets a canvas of its size, loads nothing until it is on screen, plays when it enters, stops when it leaves
  const a = box('div', 80, 60); a.id = 'a'; a.dataset.url = '/m/a.svga';
  const p = page([a]);
  result.loadsBeforeVisible = p.out.loads.length;
  p.see(a, true);
  result.playersAreCanvases = p.out.players;
  result.parsersAreCanvases = p.out.parsers;
  result.canvasSize = a.children[0] ? [a.children[0].width, a.children[0].height] : null;
  result.loadsAfterVisible = p.out.loads.length;
  p.see(a, false);
  result.stoppedAfterLeaving = p.out.stopped;
  p.see(a, true);
  result.loadsAfterReturn = p.out.loads.length;
  result.errors = p.out.errors;
  result.jq = p.out.jq;
}

{ // at most 12 run at once; a box that leaves hands its place to the next one waiting
  const boxes = Array.from({ length: 20 }, (_, i) => { const b = box('div'); b.id = 'b' + i; b.dataset.url = '/m/' + i + '.svga'; return b; });
  const p = page(boxes);
  boxes.forEach((b) => p.see(b, true));
  result.loadsWith20Visible = p.out.started;   // the animations started: 12, the rest only wait
  result.runningWith20Visible = p.ctx.__svgaRunning();
  result.box14Children = boxes[14].children.length;   // a waiting box is not an empty box: it holds a canvas with its first frame
  result.waitingFrames = p.out.frames;
  p.see(boxes[0], false);
  result.loadsAfterOneLeft = p.out.started;
  result.runningAfterOneLeft = p.ctx.__svgaRunning();
  p.see(boxes[19], false); // one still waiting leaves: nothing starts for it
  result.loadsAfterAWaitingOneLeft = p.out.started;
}

{ // the panel's product picture (panelAnimPlayer 'svga') draws into a canvas on its stage
  const stage = box('div', 50, 40);
  const holder = box('span'); holder.querySelector = () => stage; holder.attrs['data-src'] = '/m/p.svga';
  const p = page([]);
  p.hooks.svga.start(holder, () => true);
  result.stagePlayer = p.out.players;
  result.stageParser = p.out.parsers;
  result.stageCanvasSize = stage.children[0] ? [stage.children[0].width, stage.children[0].height] : null;
  p.hooks.svga.stop(holder);
  result.stageStopped = p.out.stopped;
}

{ // a waiting product picture that has a poster keeps the poster: it draws nothing over it
  const stages = Array.from({ length: 14 }, (_, i) => { const st = box('div'); st.appendChild(box('img')); return st; });
  const holders = stages.map((st, i) => { const h = box('span'); h.querySelector = () => st; h.attrs['data-src'] = '/m/' + i + '.svga'; return h; });
  const p = page([]);
  holders.forEach((h) => p.hooks.svga.start(h, () => true));
  result.posterStages = { started: p.out.started, keepPoster: stages.slice(12).map((st) => st.children.length === 1 && st.children[0].tag === 'img'), loadedForWaiting: p.out.loads.length };
}

{ // 14 files that fail to load: each is tried once, none keeps a place
  const boxes = Array.from({ length: 14 }, (_, i) => { const b = box('div'); b.id = 'f' + i; b.dataset.url = '/m/f' + i + '.svga'; return b; });
  const p = page(boxes, { failLoads: true });
  boxes.forEach((b) => p.see(b, true));
  result.failing = { tried: new Set(p.out.loads).size, loads: p.out.loads.length, running: p.ctx.__svgaRunning(), errors: p.out.errors };
}

{ // an element taken out of the page (pjax): the observer stops, the player is cleared, the place goes back to a waiting box
  const boxes = Array.from({ length: 14 }, (_, i) => { const b = box('div'); b.id = 'r' + i; b.dataset.url = '/m/r' + i + '.svga'; return b; });
  const p = page(boxes);
  boxes.forEach((b) => p.see(b, true));
  const wrapper = box('div'); wrapper.descendants = boxes.slice(0, 3);
  const before = { running: p.ctx.__svgaRunning(), started: p.out.started };
  p.out.mutate([{ removedNodes: [wrapper], addedNodes: [] }]);
  result.removed = { before, disconnected: p.out.disconnected, cleared: p.out.cleared, running: p.ctx.__svgaRunning(), started: p.out.started, loadedFlagCleared: boxes.slice(0, 3).every((b) => b.dataset.loaded === undefined) };
}

{ // a page that already has another copy of the player: this file binds no second observer and registers no second kind
  const a = box('div'); a.id = 'a'; a.dataset.url = '/m/a.svga';
  const p = page([a], { preBound: true });
  result.elsewhere = { observers: p.out.observers, kinds: p.out.kinds, jq: p.out.jq };
}

{ // a page with no player binds no observer
  result.noPlayerObservers = page([]).out.observers;
}

console.log(JSON.stringify(result));
