// =====================================================================
//  main.js  -  boots PixiJS, loads art + sounds, wires UI <-> scene <-> backend.
// =====================================================================
import { createBackend, payout, ZONES } from './engine.js';
import { AudioManager } from './audio.js';
import { UI } from './ui.js';
import { Scene } from './scene.js';
import { WinScreen } from './winscreen.js';
import { loadArt } from './gfx.js';
import { updateTweens } from './tween.js';
import { clamp, rand } from './util.js';

const CFG = window.GAME_CONFIG, PIXI = window.PIXI;

class Game {
  constructor(ui, app, scene, win, audio, backend) {
    Object.assign(this, { ui, app, scene, win, audio, backend });
    this.order = CFG.difficultyOrder; this.diffIdx = Math.max(0, this.order.indexOf(CFG.defaultDifficulty));
    const bi = CFG.bets.indexOf(CFG.defaultBet); this.betIdx = bi < 0 ? 0 : bi;
    this.round = null; this.busy = false; this.balance = 0;
  }
  get diff() { return this.order[this.diffIdx]; }
  get bet() { return CFG.bets[this.betIdx]; }
  table() { return this.backend.table(this.diff); }
  setBalance(n) { this.balance = n; this.ui.setBalance(n); }

  async init(state) {
    if (!state) state = await this.backend.init();
    this.setBalance(state.balance);
    if (state.round) {
      const diffIndex = this.order.indexOf(state.round.difficulty);
      const betIndex = CFG.bets.indexOf(Number(state.round.bet));
      if (diffIndex >= 0) this.diffIdx = diffIndex;
      if (betIndex >= 0) this.betIdx = betIndex;
      this.round = {
        id: state.round.roundId,
        step: Number(state.round.step || 0),
        bet: Number(state.round.bet),
        diff: state.round.difficulty
      };
      this.ui.lock(true);
      if (this.round.step > 0) {
        this.ui.setClaim(payout(CFG, this.round.bet, Number(state.round.multiplier || 0)));
      } else {
        this.ui.setClaim(null);
      }
    } else {
      this.ui.lock(false);
      this.ui.setStart(this.bet);
    }
    this.refreshPanel();
  }
  refreshPanel() {
    this.ui.setDifficulty(CFG.difficulties[this.diff].label); this.ui.setBet(this.bet);
    this.ui.setLadder(this.table(), this.round ? this.round.step : 0); this.scene.setDifficulty(this.diff);
  }
  canEdit() { return !this.busy && !this.round && !this.win.active; }
  changeDifficulty(dir) {
    if (!this.canEdit()) return; const n = clamp(this.diffIdx + dir, 0, this.order.length - 1);
    if (n === this.diffIdx) return; this.diffIdx = n; this.audio.play('click'); this.refreshPanel();
  }
  changeBet(dir) {
    if (!this.canEdit()) return; const n = clamp(this.betIdx + dir, 0, CFG.bets.length - 1);
    if (n === this.betIdx) return; this.betIdx = n; this.audio.play('click'); this.ui.setBet(this.bet); if (!this.round) this.ui.setStart(this.bet);
  }

  /** A kick only plays inside a round already started from the CLAIM button. */
  async shoot(zone) {
    if (this.busy || this.win.active || !this.round || zone < 0 || zone >= ZONES) return;
    this.busy = true; this.ui.setBusy(true);
    try {
      const res = await this.backend.shot({ roundId: this.round.id, zone });
      await this.scene.playShot(zone, res.result, res.keeperZone);
      const table = this.backend.table(this.round.diff);
      if (res.result === 'goal') {
        this.round.step = res.step; this.ui.setLadder(table, res.step);
        if (res.autoCashout) await this.finishWin(res.win, res.balance);
        else { this.setBalance(res.balance); this.ui.setClaim(payout(CFG, this.round.bet, res.multiplier)); }
      } else {
        this.round = null; this.ui.setLadder(table, 0); this.ui.setClaim(null); this.ui.lock(false);
        this.audio.play('lose'); this.setBalance(res.balance); this.ui.setStart(this.bet);
      }
      await this.scene.resetRound();
    } catch (e) {
      console.error('[PNC]', e); this.ui.popup(CFG.texts.error, 1800);
      this.ui.setClaim(this.round && this.round.step > 0 ? payout(CFG, this.round.bet, this.table()[this.round.step]) : null); if (!this.round) { this.ui.lock(false); this.ui.setStart(this.bet); } try { await this.scene.resetRound(); } catch (_) {}
    } finally { this.busy = false; this.ui.setBusy(false); }
  }

  async claim() {
    if (this.busy || this.win.active) return;
    this.busy = true; this.ui.setBusy(true);
    try {
      if (!this.round) {
        const r = await this.backend.start({ bet: this.bet, difficulty: this.diff });
        this.round = { id: r.roundId, step: 0, bet: this.bet, diff: this.diff };
        this.setBalance(r.balance); this.ui.lock(true); this.ui.setClaim(null);
        this.audio.play('bet_accept');
        this.ui.popup(CFG.texts.betAccepted, CFG.timing.betPopupMs);
        return;
      }
      if (this.round.step < 1) return;
      const r = await this.backend.settle({ roundId: this.round.id });
      await this.finishWin(r.win, r.balance);
      await this.scene.resetRound();
    } catch (e) {
      console.error('[PNC]', e);
      const nofunds = e.message === 'INSUFFICIENT_FUNDS' || e.code === 'INSUFFICIENT_FUNDS';
      this.ui.popup(nofunds ? CFG.texts.noFunds : CFG.texts.error, 1800);
    } finally { this.busy = false; this.ui.setBusy(false); }
  }

  /** Pays out: coins fly to the wallet, balance counts up, then the matching win screen (or "YOU WIN"). */
  async finishWin(win, newBalance) {
    const bet = this.round.bet, prev = this.balance, from = this.ui.claimCenter(), to = this.ui.balanceCenter();
    this.round = null; this.balance = newBalance; this.audio.play('claim');
    this.ui.setClaim(null); this.ui.setLadder(this.table(), 0); this.ui.setLastWin(win); this.ui.lock(false); this.ui.setStart(this.bet);
    this.ui.animateBalance(newBalance, 1100);
    await this.scene.flyCoins(from, to, win >= bet * 10 ? 18 : 10, () => this.audio.play('coins_count', { vol: 0.45 }));
    const mult = win / bet, tier = CFG.winTiers.slice().sort((a, b) => b.min - a.min).find((t) => mult >= t.min);
    if (tier) {
      this.ui.setWinning(true); await this.win.show({ tier, amount: win, bet, mult }); this.ui.setWinning(false);
    } else this.ui.showYouWin(win, CFG.timing.youWinMs);
  }
}

async function boot() {
  const ui = new UI(CFG);
  ui.setLoader(0);
  try {
    const audio = new AudioManager(CFG);
    const app = new PIXI.Application();
    await app.init({ width: ui.stageEl.clientWidth || 360, height: ui.stageEl.clientHeight || 640, backgroundAlpha: 0, antialias: true,
      resolution: Math.min(2, window.devicePixelRatio || 1), autoDensity: true, preference: 'webgl' });
    ui.stageEl.insertBefore(app.canvas, ui.stageEl.firstChild);

    // Start the real authenticated wallet/session requests immediately.
    // Media loading must never delay the first balance/active-round requests.
    const backend = createBackend(CFG);
    const backendStateResult = backend.init().then(
      (state) => ({ state }),
      (error) => ({ error })
    );

    // ---- load artwork (paths come from config.js) + sounds, with one progress bar
    const v = CFG.assetVersion, A = { keeper: {}, dive: {}, win: {} };
    const total = Object.keys(CFG.sounds).length + CFG.difficultyOrder.length * 2 + CFG.winTiers.length + 2 + (CFG.player && CFG.player.enabled ? 1 : 0);
    let done = 0; const step = () => ui.setLoader(Math.min(100, Math.round((++done / total) * 100)));
    const art = async (url, ...rest) => { const r = await loadArt(url, v, 2, ...rest); step(); return r; };
    const jobs = [audio.load(step)];
    for (const k of CFG.difficultyOrder) {
      jobs.push(art(CFG.keeper[k], '#4466cc').then((r) => (A.keeper[k] = r)));
      jobs.push((CFG.keeperDive && CFG.keeperDive[k] ? art(CFG.keeperDive[k], '#888', true) : Promise.resolve(null).then((r) => { step(); return r; })).then((r) => (A.dive[k] = r)));
    }
    for (const t of CFG.winTiers) jobs.push(art(t.image, '#d4a017').then((r) => (A.win[t.id] = r)));
    jobs.push(art(CFG.ball, '#ffffff').then((r) => (A.ball = r)));
    jobs.push(art(CFG.coin, '#d4a017').then((r) => (A.coin = r)));
    if (CFG.player && CFG.player.enabled) jobs.push(art(CFG.player.src, '#ffffff').then((r) => (A.player = r)));
    await Promise.all(jobs);

    const backendResult = await backendStateResult;
    if (backendResult.error) throw backendResult.error;
    const scene = new Scene(app, CFG, A, audio), win = new WinScreen(app, CFG, A, audio);
    const game = new Game(ui, app, scene, win, audio, backend);
    window.PNC = { game, scene, app, backend, ui };                         // handy for debugging in the browser console

    const relayout = () => {
      const w = ui.stageEl.clientWidth, h = ui.stageEl.clientHeight; if (w < 10 || h < 10) return;
      app.renderer.resize(w, h); scene.relayout(ui.topInset(), ui.bottomInset()); if (win.active) win.layout();
    };
    let rt; new ResizeObserver(() => { clearTimeout(rt); rt = setTimeout(relayout, 60); }).observe(ui.stageEl);
    window.addEventListener('orientationchange', () => setTimeout(relayout, 250));
    app.ticker.add((t) => { const dt = Math.min(50, t.deltaMS); updateTweens(dt); scene.tick(dt); win.tick(dt); });

    // ---- UI wiring
    ui.cb = {
      diff: (d) => game.changeDifficulty(d), bet: (d) => game.changeBet(d), claim: () => game.claim(),
      sound: (on) => audio.setSound(on), music: (on) => audio.setMusic(on),
    };
    ui.setToggles(audio.soundOn, audio.musicOn);

    // ---- input: hover shows the 15 zones, click / tap shoots
    const stage = ui.stageEl, rel = (e) => { const r = stage.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };
    let musicStarted = false;
    const startMusic = () => { audio.unlock(); if (!musicStarted) { musicStarted = true; audio.playMusic('music_main'); } };
    stage.addEventListener('pointermove', (e) => { if (e.pointerType === 'mouse' && e.target === app.canvas) { const p = rel(e); scene.setPointer(p.x, p.y, true); } });
    stage.addEventListener('pointerleave', () => scene.setPointer(0, 0, false));
    stage.addEventListener('pointerdown', (e) => {
      startMusic();
      if (win.active) { win.tap(); return; }
      if (e.target !== app.canvas) return;
      const p = rel(e); let z = scene.zoneAt(p.x, p.y);
      if (z < 0 && scene.nearBall(p.x, p.y)) z = Math.floor(rand() * ZONES);       // tapping the ball = random zone
      if (z >= 0) { if (e.pointerType !== 'mouse') scene.touchAim(p.x, p.y); game.shoot(z); }
    });
    document.addEventListener('pointerdown', startMusic, { once: true });
    document.addEventListener('keydown', startMusic, { once: true });

    relayout(); await game.init(backendResult.state); relayout();
    setTimeout(() => ui.hideLoader(), 250);
  } catch (e) {
    console.error('[PNC] boot failed', e); ui.fatal('Error: ' + (e && e.message ? e.message : e));
  }
}
boot();
