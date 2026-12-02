// =====================================================================
//  scene.js  -  everything drawn by PixiJS (WebGL): pitch, goal, net, keeper, ball, aim cursor, coins.
//  Keeper / ball / player artwork comes from the files listed in js/config.js (never hard-coded here).
// =====================================================================
import { clamp, lerp, ease } from './util.js';
import { tween, sleep } from './tween.js';
import { COLS, ROWS, ZONES } from './engine.js';
import { paintStadium } from './stadium.js';
import { texFrom } from './gfx.js';
import { Keeper3D } from './keeper3d.js';

const PIXI = window.PIXI;
const { Container, Sprite, Graphics } = PIXI;
const GREEN = 0x3dff6f;

export class Scene {
  constructor(app, CFG, assets, audio) {
    this.app = app; this.CFG = CFG; this.A = assets; this.audio = audio;
    this.diff = CFG.defaultDifficulty; this.t = 0; this.idle = true; this.ringOn = true; this.aimOn = false;
    this.pointer = { x: 0, y: 0 }; this.netT = 99; this.netAmp = 0; this.netImpact = { x: 0, y: 0 }; this.follow = null;
    this.flashT = 0; this.sparks = []; this.sparkClock = 0; this.touchAimUntil = 0; this.lastSize = '';
    const st = app.stage;
    this.bg = new Sprite(); this.flashG = new Graphics(); this.netG = new Graphics(); this.targetG = new Graphics();
    this.playerSp = new Sprite(); this.keeperC = new Container(); this.stand = new Sprite(); this.diveSp = new Sprite();
    this.frameG = new Graphics(); this.aimG = new Graphics();
    this.ballC = new Container(); this.shadowG = new Graphics(); this.ballSp = new Sprite(); this.ringG = new Graphics();
    this.fxC = new Container();
    this.keeper3d = new Keeper3D(app, 'assets/keeper-3d/Goalkeeper_All_Motions.fbx', () => {
      if (this.diff === 'medium') { this.stand.visible = false; this.diveSp.visible = false; }
      if (this.L) this.keeper3d.layout(this.L);
    });
    this.keeperC.addChild(this.stand, this.diveSp); this.diveSp.visible = false;
    this.ballC.addChild(this.shadowG, this.ballSp, this.ringG);
    st.addChild(this.bg, this.flashG, this.netG, this.targetG, this.playerSp, this.keeperC, this.frameG, this.aimG, this.ballC, this.fxC);
    this.stand.anchor.set(0.5, 1); this.ballSp.anchor.set(0.5); this.ballSp.texture = this.A.ball.texture;
    if (CFG.player && CFG.player.enabled && this.A.player) { this.playerSp.texture = this.A.player.texture; this.playerSp.anchor.set(0.5, 1); } else this.playerSp.visible = false;
  }

  /* ----------------------------------------------------------------- layout */
  relayout(top, bottom) {
    const W = this.app.screen.width, H = this.app.screen.height, C = this.CFG.layout, S = this.CFG.sizes;
    if (W < 10 || H < 10) return;
    this.insets = { top, bottom };
    const free = Math.max(120, H - top - bottom);
    let goalH = Math.min((W * C.goalMaxWidth) / C.goalAspect, free * C.goalMaxHeight) * S.goal, goalW = goalH * C.goalAspect;
    if (goalW > W * 0.98) { goalW = W * 0.98; goalH = goalW / C.goalAspect; }
    const goalTop = top + free * 0.1, goalBottom = goalTop + goalH, goalX = (W - goalW) / 2;
    const ballR = Math.min(W * 0.085, free * 0.08) * S.ball;
    const ballY = Math.min(goalBottom + (H - bottom - goalBottom) * 0.5, H - bottom - ballR * 1.9);
    const pw = Math.max(4, goalW * 0.014);
    const x0 = goalX + pw, x1 = goalX + goalW - pw, y0 = goalTop + pw, y1 = goalBottom;
    this.L = { W, H, goalX, goalW, goalTop, goalH, goalBottom, cx: W / 2, pw, ballX: W / 2, ballY, ballR,
      horizon: goalBottom - goalH * 0.02, goalLineY: goalBottom, boardTop: goalTop + goalH * 0.58, standTop: Math.max(0, goalTop - goalH * 0.55),
      inner: { x0, x1, y0, y1 }, zoneW: (x1 - x0) / COLS, zoneH: (y1 - y0) / ROWS, keeperH: goalH * C.keeperHeight * S.keeper };
    const L = this.L, dpr = Math.min(2, window.devicePixelRatio || 1);
    // background
    const old = this.bg.texture; this.bg.texture = texFrom(paintStadium(L, dpr)); this.bg.width = W; this.bg.height = H;
    if (old && old !== PIXI.Texture.EMPTY && old.destroy) old.destroy(true);
    // ball
    const bw = this.A.ball.texture.width; this.ballSp.scale.set((ballR * 2) / bw);
    this.shadowG.clear().ellipse(0, ballR * 0.95, ballR * 0.85, ballR * 0.22).fill({ color: 0x000000, alpha: 0.35 });
    if (this.idle) this.ballC.position.set(L.ballX, L.ballY);
    // keeper + player
    this.setDifficulty(this.diff, true);
    this.keeper3d.layout(L);
    if (this.playerSp.visible) { const ph = ballR * 7, k = this.A.player; this.playerSp.scale.set(ph / k.h / k.k); this.playerSp.position.set(L.ballX, L.ballY + ballR * 2.5); }
    this.drawFrame(); this.drawNet(0, 0); this.drawTargets();
  }

  setDifficulty(key, keepPose) {
    this.diff = key; const L = this.L; if (!L) return;
    const a = this.A.keeper[key], d = this.A.dive[key] || null;
    this.keeperArt = a; this.diveArt = d; this.scaleU = L.keeperH / a.h;
    const use3D = key === 'medium';
    // Medium uses the single FBX keeper; hide both legacy keeper images even while FBX loads.
    if (this.keeper3d) this.keeper3d.setEnabled(use3D);
    this.stand.texture = a.texture;
    if (d) this.diveSp.texture = d.texture;
    if (!keepPose || this.idle) {
      this.stand.anchor.set(0.5, 1); this.stand.rotation = 0; this.stand.visible = true; this.diveSp.visible = false;
      this.stand.scale.set(this.scaleU / a.k); this.keeperC.alpha = 1;
      if (use3D) { this.stand.visible = false; this.diveSp.visible = false; }
      this.stand.position.set(L.cx, L.goalBottom - L.goalH * 0.04);
    }
    if (d) this.diveSp.scale.set((this.scaleU * this.CFG.sizes.diveSprite) / d.k);
  }

  /* ------------------------------------------------------------- goal parts */
  drawFrame() {
    const g = this.frameG, L = this.L, x = L.goalX, y = L.goalTop, w = L.goalW, h = L.goalH, pw = L.pw;
    g.clear();
    g.rect(x + pw, y + pw, w - 2 * pw, pw * 1.8).fill({ color: 0x000000, alpha: 0.2 });
    const vert = (rx) => { g.rect(rx, y, pw, h).fill(0xe6eaf0); g.rect(rx + pw * 0.12, y, pw * 0.38, h).fill({ color: 0xffffff, alpha: 0.95 }); g.rect(rx + pw * 0.72, y, pw * 0.28, h).fill({ color: 0x7c8797, alpha: 0.7 }); };
    vert(x); vert(x + w - pw);
    g.rect(x, y, w, pw).fill(0xe6eaf0); g.rect(x, y + pw * 0.12, w, pw * 0.38).fill({ color: 0xffffff, alpha: 0.95 }); g.rect(x, y + pw * 0.72, w, pw * 0.28).fill({ color: 0x7c8797, alpha: 0.7 });
  }

  // Net = grid of lines. When a goal is scored a ripple travels outward from the impact point.
  drawNet(T, amp) {
    const g = this.netG, L = this.L, { x0, x1, y0, y1 } = L.inner; g.clear();
    const nx = Math.max(10, Math.round((x1 - x0) / 13)), ny = Math.max(6, Math.round((y1 - y0) / 13)), seg = 14, imp = this.netImpact;
    const disp = (x, y) => {
      if (amp <= 0.002) return [x, y];
      const dx = x - imp.x, dy = y - imp.y, d0 = Math.hypot(dx, dy), d = d0 / L.goalH;
      const w = Math.sin(T * 17 - d * 10) * Math.exp(-T * 3.1) * Math.exp(-d * 1.5) * amp, k = w * L.goalH * 0.07, inv = 1 / (d0 || 1);
      return [x + dx * inv * k * 0.6, y + dy * inv * k * 0.6 + w * L.goalH * 0.03];
    };
    g.rect(x0, y0, x1 - x0, y1 - y0).fill({ color: 0x0a1a0a, alpha: 0.18 });
    for (let i = 0; i <= nx; i++) { const x = lerp(x0, x1, i / nx); for (let s = 0; s <= seg; s++) { const p = disp(x, lerp(y0, y1, s / seg)); s ? g.lineTo(p[0], p[1]) : g.moveTo(p[0], p[1]); } }
    for (let j = 0; j <= ny; j++) { const y = lerp(y0, y1, j / ny); for (let s = 0; s <= seg * 2; s++) { const p = disp(lerp(x0, x1, s / (seg * 2)), y); s ? g.lineTo(p[0], p[1]) : g.moveTo(p[0], p[1]); } }
    g.stroke({ width: 1, color: 0xffffff, alpha: 0.5 });
  }

  // Six fixed target markers on the goal, visible before every shot.
  drawTargets() {
    const g = this.targetG, L = this.L; g.clear();
    if (!L) return;
    const radius = Math.max(7, Math.min(L.zoneW, L.zoneH) * 0.105);
    for (let row = 0; row < 2; row++) {
      for (let col = 0; col < 3; col++) {
        const x = L.inner.x0 + L.inner.x1 * 0 + (col + 0.5) * (L.inner.x1 - L.inner.x0) / 3;
        const y = L.inner.y0 + (row + 0.5) * (L.inner.y1 - L.inner.y0) / 2;
        g.circle(x, y, radius + 2).fill({ color: 0xffffff, alpha: 0.13 });
        g.circle(x, y, radius).stroke({ width: 2.5, color: 0xffffff, alpha: 0.95 });
        g.circle(x, y, Math.max(2, radius * 0.22)).fill({ color: 0xffffff, alpha: 0.95 });
      }
    }
  }

  /* ------------------------------------------------------------------ zones */
  zoneCenter(z) { const L = this.L, c = z % COLS, r = Math.floor(z / COLS); return { x: L.inner.x0 + (c + 0.5) * L.zoneW, y: L.inner.y0 + (r + 0.5) * L.zoneH }; }
  zoneAt(x, y) {
    const L = this.L; if (!L) return -1; const { x0, x1, y0, y1 } = L.inner;
    if (x < x0 || x > x1 || y < y0 || y > y1) return -1;
    return clamp(Math.floor((y - y0) / L.zoneH), 0, ROWS - 1) * COLS + clamp(Math.floor((x - x0) / L.zoneW), 0, COLS - 1);
  }
  nearBall(x, y) { const L = this.L; return Math.hypot(x - L.ballX, y - L.ballY) < L.ballR * 1.8; }
  setPointer(x, y, on) { this.pointer.x = x; this.pointer.y = y; this.aimOn = on; this.touchAimUntil = 0; }
  touchAim(x, y) { this.pointer.x = x; this.pointer.y = y; this.aimOn = true; this.touchAimUntil = this.t + 450; }

  /* ----------------------------------------------------------------- frame tick */
  tick(dt) {
    if (!this.L) return;
    this.t += dt; const L = this.L, t = this.t;
    if (this.touchAimUntil && t > this.touchAimUntil) { this.aimOn = false; this.touchAimUntil = 0; }
    if (this.idle && this.diff !== 'medium') {                                  // image keepers pace; Hard uses the FBX animation
      const a = Math.sin(t * 0.0011), s = this.stand;
      s.x = L.cx + a * L.goalW * 0.085; s.y = L.goalBottom - L.goalH * 0.04 - Math.abs(Math.sin(t * 0.0033)) * L.goalH * 0.012; s.rotation = Math.cos(t * 0.0011) * 0.035;
    }
    if (this.follow) { const b = this.follow.body; this.ballC.position.set(b.x + this.follow.dx, b.y + this.follow.dy); }
    this.drawRing(t); this.drawAim(t);
    if (this.netAmp > 0) {
      this.netT += dt / 1000;
      if (this.netT > 1.8) { this.netAmp = 0; this.drawNet(0, 0); } else this.drawNet(this.netT, this.netAmp);
    }
    this.drawCrowd(dt);
    if (this.keeper3d) this.keeper3d.update(dt);
    if (this.playerSp.visible) this.playerSp.alpha = this.idle ? 1 : 0.95;
  }

  drawRing(t) {
    const g = this.ringG; g.clear(); if (!this.ringOn) return;
    const R = this.L.ballR, p = 1 + 0.05 * Math.sin(t * 0.004), r = R * 1.5 * p;
    g.circle(0, R * 0.05, r).stroke({ width: Math.max(5, R * 0.2), color: GREEN, alpha: 0.2 });
    g.circle(0, R * 0.05, r).stroke({ width: Math.max(2, R * 0.07), color: GREEN, alpha: 0.95 });
    const off = Math.sin(t * 0.006) * R * 0.06, sz = R * 0.2;
    for (const a of [-90, 0, 90, 180]) {
      const rad = (a * Math.PI) / 180, ux = Math.cos(rad), uy = Math.sin(rad), px = -uy, py = ux, d = r + R * 0.16 + off;
      g.poly([ux * (d + sz) + 0, uy * (d + sz), ux * d + px * sz * 0.7, uy * d + py * sz * 0.7, ux * d - px * sz * 0.7, uy * d - py * sz * 0.7]).fill({ color: GREEN, alpha: 0.95 });
    }
  }

  drawAim(t) {
    const g = this.aimG; g.clear(); if (!this.aimOn || !this.idle) return;
    const L = this.L, p = this.pointer, z = this.zoneAt(p.x, p.y); if (z < 0) return;
    for (let i = 0; i < ZONES; i++) { const c = i % COLS, r = Math.floor(i / COLS); g.roundRect(L.inner.x0 + c * L.zoneW + 2, L.inner.y0 + r * L.zoneH + 2, L.zoneW - 4, L.zoneH - 4, 5); }
    g.stroke({ width: 1, color: 0xffffff, alpha: 0.2 });
    const c = z % COLS, r = Math.floor(z / COLS);
    g.roundRect(L.inner.x0 + c * L.zoneW + 2, L.inner.y0 + r * L.zoneH + 2, L.zoneW - 4, L.zoneH - 4, 5).fill({ color: GREEN, alpha: 0.2 }).stroke({ width: 2, color: 0x8dffae, alpha: 0.95 });
    const R = L.ballR * 0.5, a0 = t * 0.003;
    g.circle(p.x, p.y, R).stroke({ width: 2, color: GREEN, alpha: 0.95 });
    for (let i = 0; i < 4; i++) { const a = a0 + (i * Math.PI) / 2; g.moveTo(p.x + Math.cos(a) * R * 1.15, p.y + Math.sin(a) * R * 1.15).lineTo(p.x + Math.cos(a) * R * 1.7, p.y + Math.sin(a) * R * 1.7); }
    g.stroke({ width: 3, color: 0xbaffcc, alpha: 0.95 });
    g.circle(p.x, p.y, 3).fill({ color: 0xffffff, alpha: 1 });
  }

  // crowd reaction after a goal: camera flashes + pulsing stands
  celebrate() { this.flashT = 1.7; }
  drawCrowd(dt) {
    const g = this.flashG, L = this.L; g.clear(); if (this.flashT <= 0) return;
    this.flashT -= dt / 1000; this.sparkClock -= dt;
    if (this.sparkClock <= 0) {
      this.sparkClock = 70; this.sparks = [];
      for (let i = 0; i < 22; i++) this.sparks.push({ x: Math.random() * L.W, y: L.standTop + Math.random() * (L.boardTop - L.standTop), r: 1.5 + Math.random() * 3, a: 0.4 + Math.random() * 0.6 });
    }
    const k = clamp(this.flashT / 1.7, 0, 1);
    g.rect(0, L.standTop, L.W, L.boardTop - L.standTop).fill({ color: 0xffffff, alpha: 0.05 * k * (1 + Math.sin(this.t * 0.02)) });
    for (const s of this.sparks) g.circle(s.x, s.y, s.r).fill({ color: 0xffffff, alpha: s.a * k });
  }

  /* -------------------------------------------------------------- the shot */
  async playShot(zone, result, keeperZone) {
    const L = this.L, T = this.zoneCenter(zone), K = this.zoneCenter(keeperZone);
    this.idle = false; this.ringOn = false; this.aimOn = false; this.ringG.clear(); this.aimG.clear(); this.targetG.clear();
    const P1 = { x: T.x + (Math.random() - 0.5) * L.zoneW * 0.35, y: T.y + (Math.random() - 0.5) * L.zoneH * 0.3 };
    this.audio.play('kick'); this.audio.play('whoosh', { vol: 0.55 });
    this.kickPlayer();
    const flight = this.flyBall(P1, result);
    const dive = sleep(this.CFG.timing.keeperReactMs).then(() => this.diveKeeper(K, result, P1));
    await Promise.all([flight, dive]);
  }

  async kickPlayer() {
    if (!this.playerSp.visible) return;
    const L = this.L, y0 = this.playerSp.y;
    await tween(160, (k) => { this.playerSp.y = y0 - Math.sin(k * Math.PI) * L.ballR * 0.9; });
  }

  async flyBall(P1, result) {
    const L = this.L, b = this.ballC, P0 = { x: L.ballX, y: L.ballY }, dur = this.CFG.timing.flightMs, endS = 0.4;
    const curve = (Math.random() < 0.5 ? -1 : 1) * L.goalW * (0.05 + Math.random() * 0.1);
    const C = { x: (P0.x + P1.x) / 2 + curve, y: (P0.y + P1.y) / 2 - L.goalH * 0.35 }, spin = (Math.random() < 0.5 ? -1 : 1) * 14;
    this.shadowG.visible = false;
    await tween(dur, (k) => {
      const u = 1 - k; b.x = u * u * P0.x + 2 * u * k * C.x + k * k * P1.x; b.y = u * u * P0.y + 2 * u * k * C.y + k * k * P1.y;
      b.scale.set(lerp(1, endS, k)); this.ballSp.rotation = k * spin;
    }, ease.outQuad);
    if (result === 'goal') {
      this.netImpact = { x: P1.x, y: P1.y }; this.netT = 0; this.netAmp = 1; this.celebrate();
      this.audio.play('net'); this.audio.play('goal'); setTimeout(() => this.audio.play('crowd', { vol: 0.8 }), 350);
      await tween(300, (k) => { b.y = P1.y + L.goalH * 0.08 * ease.outBounce(k); b.scale.set(lerp(endS, endS * 0.88, k)); this.ballSp.rotation += 0.05; });
    } else {                                                                      // keeper catches it
      this.audio.play('save');
      if (this.diff !== 'medium') {
        const body = this.diveSp.visible ? this.diveSp : this.stand;
        this.follow = { body, dx: b.x - body.x, dy: b.y - body.y };
      }
      await sleep(120);
    }
  }

  async diveKeeper(K, result, ballTarget) {
    if (this.diff === 'medium') {
      if (this.keeper3d && this.keeper3d.ready) {
        const remainingMs = Math.max(120, this.CFG.timing.flightMs - this.CFG.timing.keeperReactMs);
        this.keeper3d.playForShot(ballTarget, result, remainingMs, this.L);
      } else {
        console.warn('[Penalty Nations keeper] 3D goalkeeper is not ready for this shot');
      }
      return;
    }
    const L = this.L, hasDive = !!this.diveArt, S = this.CFG.sizes;
    const dir = Math.abs(K.x - L.cx) < L.zoneW * 0.3 ? (Math.random() < 0.5 ? -1 : 1) : K.x > L.cx ? 1 : -1;
    const up = clamp((L.goalBottom - K.y) / L.goalH, 0, 1), hk = L.keeperH;
    this.audio.play('dive', { vol: 0.7 });
    const feet = { x: this.stand.x, y: this.stand.y }, body = hasDive ? this.diveSp : this.stand;
    let rot0, rot1, tip, groundOff;
    if (hasDive) {
      const dw = this.diveArt.w * this.scaleU * S.diveSprite, dh = this.diveArt.h * this.scaleU * S.diveSprite;
      this.stand.visible = false; this.diveSp.visible = true; this.diveSp.anchor.set(0.5);
      this.diveSp.scale.x = dir * Math.abs(this.diveSp.scale.x);
      rot0 = -dir * Math.PI / 2 * 0.92; rot1 = -dir * (-0.3 + up * 1.0);
      tip = { x: dir * dw * 0.46, y: -dh * 0.04 }; groundOff = dh * 0.4;
    } else {
      this.stand.anchor.set(0.5); rot0 = 0; rot1 = dir * (1.25 - up * 0.75); tip = { x: 0, y: -hk * 0.46 }; groundOff = hk * 0.22;
    }
    const cs = Math.cos(rot1), sn = Math.sin(rot1), E = { x: K.x - (tip.x * cs - tip.y * sn), y: K.y - (tip.x * sn + tip.y * cs) };
    const S0 = { x: feet.x, y: feet.y - hk * 0.5 };
    body.position.set(S0.x, S0.y); body.rotation = rot0;
    await tween(420, (k) => {
      body.x = lerp(S0.x, E.x, k); body.y = lerp(S0.y, E.y, k) - Math.sin(k * Math.PI) * L.goalH * 0.1; body.rotation = lerp(rot0, rot1, k);
    }, ease.outQuad);
    if (result === 'save') await sleep(70);
    const gy = Math.max(E.y, L.goalBottom - groundOff - L.goalH * 0.02), y0 = body.y, r0 = body.rotation, r2 = rot1 + (hasDive ? dir * 0.25 : 0);
    await tween(260, (k) => { body.y = lerp(y0, gy, k); body.rotation = lerp(r0, r2, k); }, ease.inQuad);
    await tween(160, (k) => { body.y = gy - Math.sin(k * Math.PI) * L.goalH * 0.025; });
    await sleep(result === 'goal' ? 500 : 700);
  }

  /** Puts keeper + ball back for the next shot. */
  async resetRound() {
    await tween(260, (k) => { this.keeperC.alpha = 1 - k; this.ballC.alpha = 1 - k; });
    this.follow = null; const L = this.L;
    this.diveSp.visible = false; this.stand.visible = this.diff !== 'medium'; this.keeperC.alpha = 0;
    this.stand.anchor.set(0.5, 1); this.stand.rotation = 0;
    this.ballC.position.set(L.ballX, L.ballY); this.ballSp.rotation = 0; this.shadowG.visible = true; this.ballC.scale.set(0.2);
    await tween(this.CFG.timing.resetMs * 0.45, (k) => { this.keeperC.alpha = k; this.ballC.alpha = k; this.ballC.scale.set(lerp(0.2, 1, ease.outBack(k))); });
    this.ballC.scale.set(1); this.idle = true; this.ringOn = true; this.stand.visible = this.diff !== 'medium'; this.diveSp.visible = false; this.stand.alpha = 1; this.diveSp.alpha = 0; this.stand.position.set(L.cx, L.goalBottom - L.goalH * 0.04); this.stand.scale.x = Math.abs(this.stand.scale.x); this.drawTargets();
  }

  /* ------------------------------------------------------------------ coins */
  /** Golden coins fly from `from` to `to` (stage px). onLand(i) fires as each coin arrives. */
  flyCoins(from, to, n, onLand) {
    const tex = this.A.coin.texture, size = this.L.W < 500 ? 22 : 28, jobs = [];
    for (let i = 0; i < n; i++) {
      const sp = new Sprite(tex); sp.anchor.set(0.5); sp.visible = false; sp.scale.set(size / tex.width); this.fxC.addChild(sp);
      const C = { x: (from.x + to.x) / 2 + (Math.random() - 0.5) * 220, y: Math.min(from.y, to.y) - 30 + Math.random() * 120 };
      jobs.push(sleep(i * 45).then(() => {
        sp.visible = true; const dur = 650 + Math.random() * 250;
        return tween(dur, (k) => {
          const u = 1 - k; sp.x = u * u * from.x + 2 * u * k * C.x + k * k * to.x; sp.y = u * u * from.y + 2 * u * k * C.y + k * k * to.y;
          sp.scale.x = (size / tex.width) * Math.cos(k * 12); sp.alpha = k > 0.9 ? (1 - k) * 10 : 1;
        }, ease.inQuad);
      }).then(() => { sp.destroy(); onLand && onLand(i); }));
    }
    return Promise.all(jobs);
  }
}
