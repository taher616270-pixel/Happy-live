// DOM overlay: header, multiplier ladder, control panel, popups, menu, loading screen.
import { fmtBal, fmtInt, fmtShort, fmtMult, clamp } from './util.js';

const $ = (id) => document.getElementById(id);
export const logoHTML = (ball) =>
  `<span class="l1">PENALTY</span><span class="l2">NATI<img src="${ball}" alt="O">NS CUP</span>`;

export class UI {
  constructor(CFG) {
    this.CFG = CFG; this.app = $('app'); this.stageEl = $('stage'); this.panel = $('panel'); this.ladder = $('ladder');
    this.balEl = $('balTxt'); this.claimBtn = $('claim'); this.claimAmt = null; this.busy = false; this.balance = 0; this.cb = {};
    document.title = CFG.title;
    const ball = CFG.ball + (CFG.assetVersion ? '?v=' + CFG.assetVersion : '');
    $('hdrLogo').innerHTML = logoHTML(ball); $('loadLogo').innerHTML = logoHTML(ball);
    // ladder cells
    this.cells = []; const box = $('ladCells');
    for (let i = 0; i < 6; i++) {
      const c = document.createElement('div'); c.className = 'cell6';
      c.innerHTML = `<img class="lb" src="${ball}" alt=""><span class="dot"></span><span class="lab"></span>`; box.appendChild(c); this.cells.push(c);
    }
    $('difUp').onclick = () => this.cb.diff && this.cb.diff(1); $('difDn').onclick = () => this.cb.diff && this.cb.diff(-1);
    $('betUp').onclick = () => this.cb.bet && this.cb.bet(1);   $('betDn').onclick = () => this.cb.bet && this.cb.bet(-1);
    this.claimBtn.onclick = () => this.cb.claim && this.cb.claim();
    // menu
    const menu = $('menu'); $('menuBtn').onclick = (e) => { e.stopPropagation(); menu.hidden = !menu.hidden; };
    document.addEventListener('pointerdown', (e) => { if (!menu.hidden && !menu.contains(e.target) && e.target.id !== 'menuBtn' && !$('menuBtn').contains(e.target)) menu.hidden = true; });
    const tog = (id, name) => { const b = $(id); b.onclick = () => { const on = !b.classList.contains('on'); b.classList.toggle('on', on); b.querySelector('b').textContent = on ? 'ON' : 'OFF'; this.cb[name] && this.cb[name](on); }; };
    tog('tgSound', 'sound'); tog('tgMusic', 'music');
    $('mFull').onclick = () => { const d = document.documentElement; (d.requestFullscreen || d.webkitRequestFullscreen || function () {}).call(d); menu.hidden = true; };
    $('mReset').onclick = () => { this.cb.reset && this.cb.reset(); menu.hidden = true; };
    if (CFG.mode !== 'demo') $('mReset').style.display = 'none';
    $('modeTag').textContent = CFG.mode === 'demo' ? 'DEMO' : '';
    $('modeTag').style.display = CFG.mode === 'demo' ? '' : 'none';
  }
  setToggles(sound, music) {
    for (const [id, on] of [['tgSound', sound], ['tgMusic', music]]) { const b = $(id); b.classList.toggle('on', on); b.querySelector('b').textContent = on ? 'ON' : 'OFF'; }
  }

  /* ---- loader */
  setLoader(p) { $('loadBar').style.width = p + '%'; $('loadText').textContent = 'Loading... ' + p + '%'; }
  hideLoader() { const l = $('loader'); l.classList.add('hide'); setTimeout(() => (l.style.display = 'none'), 500); }
  fatal(msg) { $('loadText').textContent = msg; $('loadText').style.color = '#ff8a8a'; }

  /* ---- wallet */
  setBalance(n) { this.balance = n; this.balEl.textContent = fmtBal(n); }
  animateBalance(to, dur = 1000) {
    const from = this.balance, t0 = performance.now(); this.balance = to; cancelAnimationFrame(this._raf);
    const step = (now) => { const k = clamp((now - t0) / dur, 0, 1), e = 1 - Math.pow(1 - k, 3); this.balEl.textContent = fmtBal(from + (to - from) * e); if (k < 1) this._raf = requestAnimationFrame(step); };
    this._raf = requestAnimationFrame(step);
  }

  /* ---- panel */
  setDifficulty(label) { $('difVal').textContent = label; }
  setBet(n) { $('betVal').textContent = fmtInt(n); }
  setLastWin(n) { $('lwVal').textContent = fmtShort(n); }
  lock(on) { this.panel.classList.toggle('locked', on); }
  setBusy(b) { this.busy = b; this._claimState(); }
  setClaim(amount) { this.claimAmount = amount; this._claimState(); }
  _claimState() {
    const on = this.claimAmount != null && !this.busy, btn = this.claimBtn;
    btn.disabled = !on; btn.classList.toggle('ready', this.claimAmount != null);
    $('claimAmt').textContent = this.claimAmount != null ? fmtShort(this.claimAmount) : '';
  }

  /* ---- ladder: 6-cell window that scrolls as the player climbs */
  setLadder(table, step) {
    const win = this.CFG.timing.ladderWindow, last = table.length - 1;
    const start = Math.min(Math.floor(step / win) * win, Math.max(0, last - win));
    this.cells.forEach((c, i) => {
      const idx = start + i, ok = idx <= last;
      c.style.visibility = ok ? 'visible' : 'hidden';
      c.querySelector('.lab').textContent = 'X' + (idx === 0 ? '0' : fmtMult(table[idx] || 0));
      c.classList.toggle('on', ok && idx <= step); c.classList.toggle('cur', idx === step);
    });
    $('ladFill').style.width = clamp(((step - start) / win) * 100, 0, 100) + '%';
  }

  /* ---- popups */
  popup(text, ms = 1500) {
    const p = $('popup'); p.textContent = text; p.classList.remove('show'); void p.offsetWidth; p.classList.add('show');
    clearTimeout(this._pt); this._pt = setTimeout(() => p.classList.remove('show'), ms);
  }
  showYouWin(amount, ms) {
    const y = $('youwin'); $('ywAmt').textContent = fmtShort(amount); $('ywTxt').textContent = this.CFG.texts.youWin;
    y.classList.remove('show'); void y.offsetWidth; y.classList.add('show'); clearTimeout(this._yt); this._yt = setTimeout(() => y.classList.remove('show'), ms);
  }
  setWinning(on) { this.app.classList.toggle('winning', on); }

  /* ---- geometry (all relative to the stage / canvas) */
  stageRect() { return this.stageEl.getBoundingClientRect(); }
  topInset() { return this.ladder.getBoundingClientRect().bottom - this.stageRect().top + 6; }
  bottomInset() { return this.stageRect().bottom - this.panel.getBoundingClientRect().top + 6; }
  centerOf(el) { const r = el.getBoundingClientRect(), s = this.stageRect(); return { x: r.left + r.width / 2 - s.left, y: r.top + r.height / 2 - s.top }; }
  claimCenter() { return this.centerOf(this.claimBtn); }
  balanceCenter() { return this.centerOf($('balBox')); }
}
