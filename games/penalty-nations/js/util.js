// Small helpers shared by every module.
export const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
export const lerp = (a, b, t) => a + (b - a) * t;
export const round2 = (n) => Math.round(n * 100) / 100;
const sep = (s) => s.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
export const fmtInt = (n) => sep(String(Math.round(n)));
export const fmtMoney = (n) => { const [i, f] = Math.abs(n).toFixed(2).split('.'); return sep(i) + '.' + f; };
export const isWhole = (n) => Math.abs(n - Math.round(n)) < 0.005;
export const fmtBal = (n) => (isWhole(n) ? fmtInt(n) : fmtMoney(n));                 // header balance: 1 002 825
export const fmtShort = (n) => {                                                        // CLAIM $ 2.59K
  if (n >= 1e9) return (n / 1e9).toFixed(2) + 'B';
  if (n >= 1e6) return (n / 1e6).toFixed(2) + 'M';
  if (n >= 1e3) return (n / 1e3).toFixed(2) + 'K';
  return isWhole(n) ? String(Math.round(n)) : n.toFixed(2);
};
export const fmtMult = (m) => (m >= 1000 ? Math.round(m).toLocaleString('en-US') : String(+m.toFixed(2)));  // X1.8  X22.25  X13,774,950
export const ease = {
  linear: (t) => t,
  outQuad: (t) => 1 - (1 - t) * (1 - t),
  inQuad: (t) => t * t,
  inOutSine: (t) => -(Math.cos(Math.PI * t) - 1) / 2,
  outCubic: (t) => 1 - Math.pow(1 - t, 3),
  outBack: (t) => { const c1 = 1.70158, c3 = c1 + 1; return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2); },
  outBounce: (t) => { const n = 7.5625, d = 2.75; if (t < 1 / d) return n * t * t; if (t < 2 / d) return n * (t -= 1.5 / d) * t + 0.75; if (t < 2.5 / d) return n * (t -= 2.25 / d) * t + 0.9375; return n * (t -= 2.625 / d) * t + 0.984375; }
};
// Cryptographically strong random float in [0,1) - used by the demo RNG.
export function rand() {
  if (window.crypto && crypto.getRandomValues) { const a = new Uint32Array(1); crypto.getRandomValues(a); return a[0] / 4294967296; }
  return Math.random();
}
export const pick = (arr) => arr[Math.floor(rand() * arr.length)];
