// Full-screen win celebration (Big / Epic / Mega / Legendary). Own title, picture and music per tier (config.winTiers).
import { ease, fmtMoney, fmtMult } from './util.js';
import { tween, sleep } from './tween.js';
import { goldTitle, radialGlow, whiteRect } from './gfx.js';

const PIXI = window.PIXI;
const { Container, Sprite, Graphics, Text } = PIXI;
const COLORS = [0xff3b5c, 0x3b9bff, 0xffd23b, 0x3bff8a, 0xc23bff, 0xff8a3b, 0xffffff];

export class WinScreen {
  constructor(app, CFG, assets, audio) {
    this.app = app; this.CFG = CFG; this.A = assets; this.audio = audio; this.active = false; this.t = 0; this.counting = false;
    const r = (this.root = new Container()); r.visible = false; app.stage.addChild(r);
    this.dim = new Graphics(); this.rays = new Graphics(); this.rays.blendMode = 'add';
    this.glow = new Sprite(radialGlow(256, '255,205,90')); this.glow.anchor.set(0.5); this.glow.blendMode = 'add';
    this.ped = new Graphics(); this.obj = new Sprite(); this.obj.anchor.set(0.5); this.title = new Sprite(); this.title.anchor.set(0.5);
    this.amount = new Text({ text: '', style: { fontFamily: 'Montserrat, Arial, sans-serif', fontSize: 36, fontWeight: '800', fill: 0xffffff } }); this.amount.anchor.set(0.5);
    this.pillG = new Graphics();
    this.pill = new Text({ text: '', style: { fontFamily: 'Montserrat, Arial, sans-serif', fontSize: 14, fontWeight: '700', fill: 0xf4e04a } }); this.pill.anchor.set(0.5);
    this.hint = new Text({ text: CFG.texts.pressToContinue, style: { fontFamily: 'Montserrat, Arial, sans-serif', fontSize: 14, fontWeight: '600', fill: 0xffffff, letterSpacing: 1 } }); this.hint.anchor.set(0.5);
    this.conf = new Container(); const rt = whiteRect(); this.bits = [];
    for (let i = 0; i < 110; i++) { const s = new Sprite(rt); s.anchor.set(0.5); s.tint = COLORS[i % COLORS.length]; this.conf.addChild(s); this.bits.push({ s, vx: 0, vy: 0, vr: 0, w: 0 }); }
    r.addChild(this.dim, this.rays, this.glow, this.ped, this.obj, this.title, this.pillG, this.amount, this.pill, this.hint, this.conf);
  }

  layout() {
    const W = this.app.screen.width, H = this.app.screen.height; this.W = W; this.H = H;
    this.dim.clear().rect(0, 0, W, H).fill({ color: 0x050a18, alpha: 0.72 });
    const tw = Math.min(W * 0.52, 300), tx = W / 2, ty = H * 0.57, plY = H * 0.66, ph = 76, pw = Math.min(W * 0.62, 340);
    this.ped.clear();
    this.ped.poly([tx - tw * 0.85, ty, tx + tw * 0.85, ty, tx + tw, H * 0.80, tx - tw, H * 0.80]).fill(0x14391c);
    this.ped.ellipse(tx, ty, tw * 0.85, H * 0.022).fill(0x2a7a3a);
    this.ped.poly([tx - tw * 0.85, ty, tx + tw * 0.85, ty, tx + tw * 0.9, ty + 8, tx - tw * 0.9, ty + 8]).fill({ color: 0xffd43b, alpha: 0.9 });
    this.ped.roundRect(tx - pw / 2, plY - ph / 2, pw, ph, 8).fill({ color: 0x0c2f16, alpha: 0.96 }).stroke({ width: 2, color: 0x4fb06a, alpha: 0.9 });
    this.plY = plY; this.pw = pw; this.ph = ph;
    this.amount.style.fontSize = Math.min(40, W * 0.095); this.amount.position.set(tx, plY - 8);
    this.pill.position.set(tx, plY + 24); this.hint.position.set(tx, H * 0.84);
    this.title.position.set(tx, H * 0.15); this.obj.position.set(tx, H * 0.385); this.glow.position.set(tx, H * 0.385);
    this.glow.width = this.glow.height = Math.min(W * 1.1, H * 0.7);
  }
  _fit(sp, art, maxW, maxH) { const s = Math.min(maxW / art.texture.width, maxH / art.texture.height); sp.scale.set(s); sp._base = s; }
  _setTier(tier) {
    const W = this.W, H = this.H, key = tier.id + '_' + Math.round(W);
    this.titleArt = goldTitle(tier.title, Math.min(78, W * 0.17)); this.title.texture = this.titleArt.texture;
    const k = Math.min(1, (W * 0.92) / this.titleArt.w); this.title.scale.set(k); this.title._base = k;
    this.tierArt = this.A.win[tier.id];
  }

  /** Resolves when the player has tapped to continue. */
  async show({ tier, amount, bet, mult }) {
    this.active = true; this.root.visible = true; this.layout(); this.t = 0; this.amountTarget = amount; this.counting = true; this.countT = 0; this.tickClock = 0;
    this._setTier(tier);
    const W = this.W, H = this.H, maxH = Math.min(H * 0.3, W * 0.55), maxW = W * 0.7;
    const ball = this.A.win.big || this.tierArt, morph = ball !== this.tierArt;
    this.obj.texture = (morph ? ball : this.tierArt).texture; this._fit(this.obj, morph ? ball : this.tierArt, maxW, maxH);
    this.pill.text = fmtMult(amount / bet) + ' x BET';
    this.pillG.clear().roundRect(W / 2 - 62, this.plY + 11, 124, 26, 13).fill({ color: 0x000000, alpha: 0.55 }).stroke({ width: 1, color: 0xf4e04a, alpha: 0.8 });
    this.amount.text = '$0.00'; this.title.alpha = 0; this.title.scale.set(0);
    for (const b of this.bits) { b.s.x = Math.random() * W; b.s.y = -Math.random() * H; b.vy = 1.5 + Math.random() * 3; b.vx = (Math.random() - 0.5) * 1.2; b.vr = (Math.random() - 0.5) * 0.2; b.w = Math.random() * 6; b.s.scale.set(0.5 + Math.random() * 0.7); }
    this.audio.playMusic(tier.music); this.audio.play('win_stinger');
    tween(550, (k) => { this.title.alpha = Math.min(1, k * 2); this.title.scale.set(this.title._base * ease.outBack(k)); });
    if (morph) sleep(650).then(() => {                                                  // golden ball turns into the tier picture
      this.audio.play('claim', { vol: 0.6 });
      tween(450, (k) => { const p = ease.outBack(k); this.obj.scale.set(0); if (k > 0) { if (k > 0.02 && this.obj.texture !== this.tierArt.texture) { this.obj.texture = this.tierArt.texture; this._fit(this.obj, this.tierArt, maxW, maxH); } this.obj.scale.set(this.obj._base * p); } });
    });
    await new Promise((res) => { this._done = res; if (this.CFG.winScreen.autoCloseMs > 0) setTimeout(() => this.tap(true), this.CFG.winScreen.autoCloseMs + this.CFG.winScreen.countMs); });
  }

  tap(force) {
    if (!this.active) return;
    if (this.counting && !force) { this.countT = this.CFG.winScreen.countMs; return; }          // 1st tap = skip to the final amount
    this.active = false; this.root.visible = false; this.audio.playMusic('music_main');
    const d = this._done; this._done = null; d && d();
  }

  tick(dt) {
    if (!this.active) return;
    this.t += dt; const W = this.W, H = this.H, t = this.t;
    if (this.counting) {
      this.countT += dt; const D = this.CFG.winScreen.countMs, k = Math.min(1, this.countT / D);
      this.amount.text = '$' + fmtMoney(this.amountTarget * ease.outQuad(k));
      this.tickClock -= dt; if (this.tickClock <= 0 && k < 1) { this.tickClock = 75; this.audio.play('coins_count', { vol: 0.35 }); }
      if (k >= 1) { this.counting = false; this.amount.text = '$' + fmtMoney(this.amountTarget); this.audio.play('crowd', { vol: 0.8 }); }
    }
    const g = this.rays; g.clear();
    for (let i = 0; i < 7; i++) { const x = (W / 6) * i, a = 0.05 + 0.04 * Math.sin(t * 0.002 + i * 1.3); g.poly([x - 6, 0, x + 6, 0, x + 40, H * 0.8, x - 40, H * 0.8]).fill({ color: 0xaed0ff, alpha: a }); }
    this.obj.y = H * 0.385 + Math.sin(t * 0.003) * 6; this.obj.rotation = Math.sin(t * 0.0015) * 0.03;
    this.glow.alpha = 0.55 + 0.25 * Math.sin(t * 0.004);
    this.hint.alpha = this.counting ? 0.25 : 0.55 + 0.45 * Math.sin(t * 0.006);
    for (const b of this.bits) {
      b.s.x += b.vx + Math.sin(t * 0.004 + b.w) * 0.6; b.s.y += b.vy * (dt / 16); b.s.rotation += b.vr; b.s.scale.y = Math.cos(t * 0.01 + b.w);
      if (b.s.y > H + 20) { b.s.y = -20; b.s.x = Math.random() * W; }
    }
  }
}
