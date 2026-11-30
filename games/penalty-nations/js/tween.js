// Tiny promise-based tween engine, driven by the Pixi ticker (see main.js).
import { ease as E } from './util.js';
const active = new Set();
export function tween(durMs, fn, easing = E.linear) {
  return new Promise((resolve) => { active.add({ t: 0, dur: Math.max(1, durMs), fn, easing, resolve }); });
}
export const sleep = (ms) => tween(ms, () => {});
export function updateTweens(dtMs) {
  for (const tw of Array.from(active)) {
    tw.t += dtMs; const k = Math.min(1, tw.t / tw.dur);
    tw.fn(tw.easing(k), k);
    if (k >= 1) { active.delete(tw); tw.resolve(); }
  }
}
