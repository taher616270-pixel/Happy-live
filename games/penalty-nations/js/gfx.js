// Canvas-2D helpers that turn into Pixi textures (gradients, glows, gold titles, confetti pieces).
const PIXI = window.PIXI;
export const mkCanvas = (w, h) => { const c = document.createElement('canvas'); c.width = Math.max(1, Math.ceil(w)); c.height = Math.max(1, Math.ceil(h)); return c; };
export const texFrom = (c) => PIXI.Texture.from(c);

export function loadImage(url) {
  return new Promise((ok, no) => {
    const i = new Image(); i.decoding = 'async';
    let settled = false;
    const finish = (fn, value) => { if (settled) return; settled = true; clearTimeout(timer); fn(value); };
    const timer = setTimeout(() => { i.onload = i.onerror = null; finish(no, new Error('image timeout: ' + url)); }, 12000);
    i.onload = () => finish(ok, i);
    i.onerror = () => finish(no, new Error('image failed: ' + url));
    i.src = url;
  });
}
/** Loads an SVG/PNG and rasterises it at `scale`x for crisp rendering. Returns { texture, w, h } (w/h = natural size). */
export async function loadArt(url, ver, scale = 2, fallbackColor = '#888', optional = false) {
  try {
    const img = await loadImage(ver ? url + (url.indexOf('?') < 0 ? '?v=' : '&v=') + ver : url);
    const w = img.naturalWidth || 512, h = img.naturalHeight || 512, s = Math.min(scale, 2048 / Math.max(w, h));
    const c = mkCanvas(w * s, h * s); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return { texture: texFrom(c), w, h, k: c.width / w };
  } catch (e) {
    if (optional) { console.warn('[PNC] optional art missing:', url); return null; }                                                         // missing file -> visible placeholder, game keeps running
    console.warn('[PNC]', e.message);
    const c = mkCanvas(200, 300), g = c.getContext('2d'); g.fillStyle = fallbackColor; g.fillRect(0, 0, 200, 300);
    return { texture: texFrom(c), w: 200, h: 300, k: 1 };
  }
}
export function radialGlow(size, rgb = '255,220,120') {
  const c = mkCanvas(size, size), g = c.getContext('2d'), r = size / 2, gr = g.createRadialGradient(r, r, 0, r, r, r);
  gr.addColorStop(0, `rgba(${rgb},1)`); gr.addColorStop(0.35, `rgba(${rgb},.45)`); gr.addColorStop(1, `rgba(${rgb},0)`);
  g.fillStyle = gr; g.fillRect(0, 0, size, size); return texFrom(c);
}
export function whiteRect() { const c = mkCanvas(8, 12); const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, 8, 12); return texFrom(c); }
/** Big gold italic title with outline + glow, e.g. "EPIC WIN". */
export function goldTitle(text, px) {
  const font = `italic 900 ${px}px Impact, "Arial Black", "Helvetica Neue", Arial, sans-serif`;
  const m = mkCanvas(10, 10).getContext('2d'); m.font = font; const tw = Math.ceil(m.measureText(text).width);
  const pad = px * 0.5, c = mkCanvas(tw + pad * 2, px * 1.5 + pad), g = c.getContext('2d');
  g.font = font; g.textAlign = 'center'; g.textBaseline = 'middle'; g.lineJoin = 'round';
  const cx = c.width / 2, cy = c.height / 2;
  g.shadowColor = 'rgba(255,190,40,.9)'; g.shadowBlur = px * 0.35; g.lineWidth = px * 0.16; g.strokeStyle = '#6b3a00'; g.strokeText(text, cx, cy);
  g.shadowBlur = 0; g.lineWidth = px * 0.07; g.strokeStyle = '#fff2a8'; g.strokeText(text, cx, cy);
  const gr = g.createLinearGradient(0, cy - px * 0.6, 0, cy + px * 0.6);
  gr.addColorStop(0, '#fffbd0'); gr.addColorStop(0.35, '#ffd43b'); gr.addColorStop(0.7, '#e8920c'); gr.addColorStop(1, '#ffd96a');
  g.fillStyle = gr; g.fillText(text, cx, cy);
  return { texture: texFrom(c), w: c.width, h: c.height };
}
