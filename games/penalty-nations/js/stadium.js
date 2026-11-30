// Paints the whole static backdrop (sky, stands, crowd, flags, floodlights, ad boards, pitch) into one canvas.
// Everything is drawn with code, so it adapts to any screen size. Re-painted on resize.
import { mkCanvas } from './gfx.js';

const mulberry = (a) => () => { a |= 0; a = (a + 0x6d2b79f5) | 0; let t = Math.imul(a ^ (a >>> 15), 1 | a); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
const CROWD = ['#d33a3a', '#e8e8e8', '#2f5fd0', '#f0c53a', '#2aa05a', '#c9a07a', '#8a5a3a', '#f08a2a', '#7a3fb0', '#1c1c24', '#e0b090'];

// Arab flags: [type, c1, c2, c3, c4, c5]
const FLAGS = [
  ['t', '#ce1126', '#fff', '#000', '#4aa3df', '#ce1126'],  // South Arabia (الجنوب العربي)
  ['s', '#006c35', '#fff'],                                  // Saudi Arabia
  ['u', '#00732f', '#fff', '#000', '#ff0000'],               // UAE
  ['h', '#ce1126', '#fff', '#000', '#c09300'],               // Egypt
  ['h', '#ce1126', '#fff', '#000', '#007a3d'],               // Iraq
  ['h', '#ce1126', '#fff', '#000'],                          // Yemen
  ['h', '#007a3d', '#fff', '#000', '#ce1126'],               // Syria
  ['t', '#d21034', '#fff', '#000', '#007229'],               // Sudan
  ['t', '#000', '#fff', '#007a3d', '#ce1126', '#fff'],       // Jordan
  ['t', '#000', '#fff', '#007a3d', '#ce1126'],               // Palestine
  ['k', '#007a3d', '#fff', '#ce1126', '#000'],               // Kuwait
  ['o', '#fff', '#db161b', '#008000', '#db161b'],            // Oman
  ['q', '#8a1538', '#fff'],                                  // Qatar
  ['q', '#ce1126', '#fff'],                                  // Bahrain
  ['H', '#e70013', '#000', '#239e46', '#fff'],               // Libya
  ['a'],                                                     // Algeria
  ['c', '#c1272d', '#006233'],                               // Morocco
  ['T', '#e70013'],                                          // Tunisia
  ['H', '#ed1c24', '#fff', '#ed1c24', '#00a651'],            // Lebanon
];

function drawFlag(g, f, x, y, w, h) {
  const [t, a, b, c, d, e] = f;
  const R = (col, rx, ry, rw, rh) => { g.fillStyle = col; g.fillRect(x + rx * w, y + ry * h, rw * w + 0.5, rh * h + 0.5); };
  const P = (col, pts) => { g.fillStyle = col; g.beginPath(); pts.forEach(([px, py], i) => g[i ? 'lineTo' : 'moveTo'](x + px * w, y + py * h)); g.closePath(); g.fill(); };
  const D = (col, cx, cy, r) => { g.fillStyle = col; g.beginPath(); g.arc(x + cx * w, y + cy * h, r, 0, 6.3); g.fill(); };
  const S = (col, cx, cy, r) => {
    g.fillStyle = col; g.beginPath();
    for (let i = 0; i < 10; i++) { const an = -Math.PI / 2 + i * Math.PI / 5, rr = i % 2 ? r * 0.4 : r; g[i ? 'lineTo' : 'moveTo'](x + cx * w + Math.cos(an) * rr, y + cy * h + Math.sin(an) * rr); }
    g.closePath(); g.fill();
  };
  const bands = () => { R(a, 0, 0, 1, 1 / 3); R(b, 0, 1 / 3, 1, 1 / 3); R(c, 0, 2 / 3, 1, 1 / 3); };

  switch (t) {
    case 'h': bands(); if (d) D(d, 0.5, 0.5, h * 0.14); break;                       // 3 horizontal bands (+ centre dot)
    case 'H': R(a, 0, 0, 1, 0.25); R(b, 0, 0.25, 1, 0.5); R(c, 0, 0.75, 1, 0.25); if (d) D(d, 0.5, 0.5, h * 0.2); break;
    case 't': bands(); P(d, [[0, 0], [0.4, 0.5], [0, 1]]); if (e) S(e, 0.13, 0.5, h * 0.17); break;   // hoist triangle (+ star)
    case 'k': bands(); P(d, [[0, 0], [0.3, 1 / 3], [0.3, 2 / 3], [0, 1]]); break;    // Kuwait
    case 'u': bands(); R(d, 0, 0, 0.27, 1); break;                                   // UAE
    case 'o': bands(); R(d, 0, 0, 0.28, 1); break;                                   // Oman
    case 'q': R(a, 0, 0, 1, 1); P(b, [[0, 0], [0.3, 0], [0.36, 0.1], [0.3, 0.2], [0.36, 0.3], [0.3, 0.4], [0.36, 0.5], [0.3, 0.6], [0.36, 0.7], [0.3, 0.8], [0.36, 0.9], [0.3, 1], [0, 1]]); break; // Qatar / Bahrain
    case 'c': R(a, 0, 0, 1, 1); S(b, 0.5, 0.52, h * 0.32); break;                    // Morocco
    case 'T': R(a, 0, 0, 1, 1); D('#fff', 0.5, 0.5, h * 0.3); D(a, 0.52, 0.5, h * 0.2); break; // Tunisia
    case 'a': R('#006233', 0, 0, 0.5, 1); R('#fff', 0.5, 0, 0.5, 1); D('#d21034', 0.5, 0.5, h * 0.3); D('#fff', 0.55, 0.5, h * 0.24); S('#d21034', 0.55, 0.5, h * 0.14); break; // Algeria
    case 's': R(a, 0, 0, 1, 1); R(b, 0.2, 0.7, 0.6, 0.07); R(b, 0.25, 0.3, 0.5, 0.1); break; // Saudi Arabia
  }
  g.fillStyle = 'rgba(0,0,0,.18)'; g.fillRect(x, y + h * 0.7, w, h * 0.3);          // fold shadow
}

export function paintStadium(L, dpr) {
  const W = L.W, H = L.H, c = mkCanvas(W * dpr, H * dpr), g = c.getContext('2d'), rnd = mulberry(20261129);
  g.scale(dpr, dpr);
  const hz = L.horizon, sTop = L.standTop, sBot = L.boardTop, sh = sBot - sTop;

  // ---- sky
  let gr = g.createLinearGradient(0, 0, 0, hz);
  gr.addColorStop(0, '#1d2552'); gr.addColorStop(0.5, '#3c5596'); gr.addColorStop(1, '#8f7fb0');
  g.fillStyle = gr; g.fillRect(0, 0, W, hz);

  // ---- stand bowl (curved top edge)
  const curve = sh * 0.22;
  const bowl = () => { g.beginPath(); g.moveTo(-5, sTop + curve); g.quadraticCurveTo(W / 2, sTop - curve * 0.9, W + 5, sTop + curve); g.lineTo(W + 5, sBot); g.lineTo(-5, sBot); g.closePath(); };
  bowl(); gr = g.createLinearGradient(0, sTop, 0, sBot); gr.addColorStop(0, '#2a2a46'); gr.addColorStop(1, '#161827'); g.fillStyle = gr; g.fill();

  // ---- crowd rows (clipped to the bowl)
  g.save(); bowl(); g.clip();
  const rows = Math.max(10, Math.floor(sh / 5.5)), r0 = sTop + sh * 0.05;
  for (let r = 0; r < rows; r++) {
    const y = r0 + (sBot - r0) * (r / rows), dx = 5.4 + r * 0.02, rr = 2.1 + r * 0.01, off = (r % 2) * dx * 0.5;
    for (let x = -dx + off; x < W + dx; x += dx) {
      g.fillStyle = CROWD[Math.floor(rnd() * CROWD.length)]; g.globalAlpha = 0.55 + rnd() * 0.45;
      g.beginPath(); g.arc(x, y + rnd() * 1.5, rr, 0, 6.3); g.fill();
    }
  }
  g.globalAlpha = 1;
  gr = g.createLinearGradient(0, sTop, 0, sBot); gr.addColorStop(0, 'rgba(8,10,30,.62)'); gr.addColorStop(0.55, 'rgba(8,10,30,.15)'); gr.addColorStop(1, 'rgba(0,0,0,.35)');
  g.fillStyle = gr; g.fillRect(0, sTop - curve, W, sh + curve);
  // tier walkway + hanging flags
  const wy = sTop + sh * 0.56, fh = Math.max(8, sh * 0.1), fw = fh * 1.45;
  g.fillStyle = 'rgba(10,10,20,.8)'; g.fillRect(0, wy - 2, W, fh + 6);
  let fi = 0; for (let x = 0; x < W; x += fw + 1) drawFlag(g, FLAGS[fi++ % FLAGS.length], x, wy, fw, fh);
  g.restore();

  // ---- roof canopy
  g.beginPath(); g.moveTo(-5, sTop + curve - sh * 0.09); g.quadraticCurveTo(W / 2, sTop - curve * 0.9 - sh * 0.09, W + 5, sTop + curve - sh * 0.09);
  g.lineTo(W + 5, sTop + curve + 2); g.quadraticCurveTo(W / 2, sTop - curve * 0.9 + 2, -5, sTop + curve + 2); g.closePath();
  gr = g.createLinearGradient(0, sTop - curve, 0, sTop + curve); gr.addColorStop(0, '#0e1226'); gr.addColorStop(1, '#3a3f66'); g.fillStyle = gr; g.fill();

  // ---- floodlights (top corners)
  g.globalCompositeOperation = 'lighter';
  for (const side of [-1, 1]) {
    const lx = side < 0 ? W * 0.06 : W * 0.94, ly = sTop + curve * 0.35, R = Math.max(W, hz) * 0.2;
    const rg = g.createRadialGradient(lx, ly, 0, lx, ly, R);
    rg.addColorStop(0, 'rgba(255,248,210,1)'); rg.addColorStop(0.25, 'rgba(255,226,140,.55)'); rg.addColorStop(1, 'rgba(255,200,90,0)');
    g.fillStyle = rg; g.fillRect(lx - R, ly - R, R * 2, R * 2);
  }
  g.globalCompositeOperation = 'source-over';
  for (const side of [-1, 1]) {
    const lx = side < 0 ? W * 0.06 : W * 0.94, ly = sTop + curve * 0.35, s = Math.max(9, W * 0.022);
    g.save(); g.translate(lx, ly); g.rotate(side * 0.35); g.fillStyle = '#1a1a26'; g.fillRect(-s * 2.6, -s * 1.9, s * 5.2, s * 3.8);
    for (let i = 0; i < 4; i++) for (let j = 0; j < 3; j++) { g.fillStyle = '#fffbe8'; g.fillRect(-s * 2.4 + i * s * 1.25, -s * 1.7 + j * s * 1.2, s * 1.0, s * 0.9); }
    g.restore();
  }

  // ---- advertising boards (red / white / green blocks, no text)
  const bh = hz - sBot; g.fillStyle = '#111'; g.fillRect(0, sBot, W, bh + 2);
  const cols = ['#c4161c', '#f2f2f2', '#12803a', '#1b4fb0'], bw = Math.max(40, W / 7);
  for (let i = 0, x = 0; x < W; x += bw, i++) {
    g.fillStyle = cols[i % cols.length]; g.fillRect(x + 1, sBot + 2, bw - 2, bh - 3);
    g.fillStyle = i % cols.length === 1 ? '#c4161c' : '#fff'; g.globalAlpha = 0.85;
    g.fillRect(x + bw * 0.14, sBot + bh * 0.34, bw * 0.5, bh * 0.14); g.fillRect(x + bw * 0.14, sBot + bh * 0.58, bw * 0.3, bh * 0.1); g.globalAlpha = 1;
  }
  gr = g.createLinearGradient(0, sBot, 0, hz); gr.addColorStop(0, 'rgba(0,0,0,.5)'); gr.addColorStop(1, 'rgba(0,0,0,0)'); g.fillStyle = gr; g.fillRect(0, sBot, W, bh);

  // ---- pitch
  const ph = H - hz;
  gr = g.createLinearGradient(0, hz, 0, H); gr.addColorStop(0, '#2f7f1c'); gr.addColorStop(0.5, '#3c9a22'); gr.addColorStop(1, '#2b7a18');
  g.fillStyle = gr; g.fillRect(0, hz, W, ph + 1);
  const N = 14;
  for (let k = 0; k < N; k++) {                                                 // perspective mowing stripes
    const y0 = hz + ph * Math.pow(k / N, 1.55), y1 = hz + ph * Math.pow((k + 1) / N, 1.55);
    g.fillStyle = k % 2 ? 'rgba(255,255,200,.07)' : 'rgba(0,30,0,.10)'; g.fillRect(0, y0, W, y1 - y0 + 0.5);
  }
  for (let i = 0; i < 2200; i++) {                                              // grass blades
    const y = hz + rnd() * ph, x = rnd() * W, s = 1 + ((y - hz) / ph) * 4;
    g.strokeStyle = rnd() > 0.5 ? 'rgba(210,255,150,.10)' : 'rgba(0,40,0,.12)'; g.lineWidth = 1;
    g.beginPath(); g.moveTo(x, y); g.lineTo(x + (rnd() - 0.5) * 2, y - s); g.stroke();
  }
  // lines: goal line + 6-yard box (perspective)
  g.strokeStyle = 'rgba(255,255,255,.92)'; g.lineWidth = Math.max(2, L.goalH * 0.02);
  const gy = L.goalLineY; g.beginPath(); g.moveTo(0, gy); g.lineTo(W, gy); g.stroke();
  const bx0 = L.goalX + L.goalW * 0.04, bx1 = L.goalX + L.goalW * 0.96, by = gy + (H - gy) * 0.2;
  g.beginPath(); g.moveTo(bx0, gy); g.lineTo(bx0 - L.goalW * 0.1, by); g.lineTo(bx1 + L.goalW * 0.1, by); g.lineTo(bx1, gy); g.stroke();
  // penalty spot under the ball
  g.fillStyle = 'rgba(255,255,255,.85)'; g.beginPath(); g.ellipse(L.ballX, L.ballY + L.ballR * 1.05, L.ballR * 0.34, L.ballR * 0.12, 0, 0, 6.3); g.fill();
  // light pool + vignette
  const lp = g.createRadialGradient(W / 2, H * 0.62, 0, W / 2, H * 0.62, W * 0.7);
  lp.addColorStop(0, 'rgba(255,255,190,.14)'); lp.addColorStop(1, 'rgba(255,255,190,0)'); g.fillStyle = lp; g.fillRect(0, hz, W, ph);
  const vg = g.createLinearGradient(0, 0, W, 0); vg.addColorStop(0, 'rgba(0,0,0,.35)'); vg.addColorStop(0.2, 'rgba(0,0,0,0)'); vg.addColorStop(0.8, 'rgba(0,0,0,0)'); vg.addColorStop(1, 'rgba(0,0,0,.35)');
  g.fillStyle = vg; g.fillRect(0, 0, W, H);
  return c;
}
