// =====================================================================
//  engine.js  -  game maths + the two back-ends (demo / real)
// =====================================================================
import { round2, rand, pick } from './util.js';

export const COLS = 5, ROWS = 3, ZONES = COLS * ROWS;     // 5x3 grid = 15 shooting zones

/** Multiplier table for one difficulty. table[0] = 0, table[n] = multiplier after n goals in a row. */
export function buildTable(CFG, diffKey) {
  const d = CFG.difficulties[diffKey], n = CFG.maxSteps, table = [0];
  if (Array.isArray(d.multipliers) && d.multipliers.length) {              // manual list from config.js
    for (let i = 0; i < n; i++) {
      const v = d.multipliers[i];
      table.push(v != null ? v : round2(table[i] * (d.multipliers[d.multipliers.length - 1] / (d.multipliers[d.multipliers.length - 2] || 1))));
    }
    return table;
  }
  const f = ZONES / d.safeZones;                                            // automatic: RTP * (15/safe)^step
  for (let i = 1; i <= n; i++) table.push(round2(CFG.rtp * Math.pow(f, i)));
  return table;
}
export function payout(CFG, bet, mult) {
  let w = round2(bet * mult);
  if (CFG.maxWin > 0) w = Math.min(w, CFG.maxWin);
  return w;
}

// ---------------------------------------------------------------------------------------------
//  DEMO BACKEND  - runs entirely in the browser. Fun-money balance lives in localStorage.
// ---------------------------------------------------------------------------------------------
class DemoBackend {
  constructor(CFG) { this.CFG = CFG; this.round = null; this.tables = {}; this.balance = this._load(); }
  _load() {
    try { const v = parseFloat(localStorage.getItem(this.CFG.demo.storageKey)); if (isFinite(v)) return v; } catch (e) {}
    return this.CFG.demo.startBalance;
  }
  _save() { try { localStorage.setItem(this.CFG.demo.storageKey, String(this.balance)); } catch (e) {} }
  table(d) { return this.tables[d] || (this.tables[d] = buildTable(this.CFG, d)); }
  async init() { return { balance: this.balance }; }
  resetDemo() { this.balance = this.CFG.demo.startBalance; this._save(); return this.balance; }

  async start({ bet, difficulty }) {
    if (!this.CFG.difficulties[difficulty]) throw new Error('BAD_DIFFICULTY');
    if (this.CFG.demo.autoRefill && this.balance < this.CFG.bets[0]) this.resetDemo();
    if (!(bet > 0) || bet > this.balance) throw new Error('INSUFFICIENT_FUNDS');
    this.balance = round2(this.balance - bet); this._save();
    this.round = { id: 'demo-' + Date.now().toString(36) + Math.floor(rand() * 1e6).toString(36), bet, difficulty, step: 0 };
    return { roundId: this.round.id, balance: this.balance };
  }

  async shot({ roundId, zone }) {
    const r = this.round; if (!r || r.id !== roundId) throw new Error('NO_ROUND');
    const d = this.CFG.difficulties[r.difficulty], table = this.table(r.difficulty);
    // === RNG HOOK (demo) ===  The outcome is rolled with the same probability on EVERY zone,
    // so the player cannot "find a lucky corner" and RTP stays exact.
    const goal = rand() < d.safeZones / ZONES;
    const out = { result: goal ? 'goal' : 'save', step: r.step, multiplier: 0, balance: this.balance, roundOver: !goal };
    if (!goal) { out.keeperZone = zone; this.round = null; return out; }              // keeper dives to the player's zone
    const far = []; for (let z = 0; z < ZONES; z++) if (Math.abs((z % COLS) - (zone % COLS)) >= 2) far.push(z);
    out.keeperZone = pick(far.length ? far : [(zone + 7) % ZONES]);                    // keeper dives away from the ball
    r.step++; out.step = r.step; out.multiplier = table[r.step];
    if (r.step >= this.CFG.maxSteps) {                                                  // top of the ladder -> automatic cash-out
      const win = payout(this.CFG, r.bet, out.multiplier);
      this.balance = round2(this.balance + win); this._save(); this.round = null;
      Object.assign(out, { autoCashout: true, win, balance: this.balance, roundOver: true });
    }
    return out;
  }

  async settle({ roundId }) {
    const r = this.round; if (!r || r.id !== roundId || r.step < 1) throw new Error('NOTHING_TO_SETTLE');
    const mult = this.table(r.difficulty)[r.step], win = payout(this.CFG, r.bet, mult);
    this.balance = round2(this.balance + win); this._save(); this.round = null;
    return { win, multiplier: mult, balance: this.balance };
  }
}

// ---------------------------------------------------------------------------------------------
//  REAL-MONEY BACKEND  - talks to YOUR server through 3 endpoints (see README.md section 5).
// ---------------------------------------------------------------------------------------------
class RealBackend {
  constructor(CFG) { this.CFG = CFG; this.api = CFG.api; this.tables = {}; }
  table(d) { return this.tables[d] || (this.tables[d] = buildTable(this.CFG, d)); }   // display only - the server is the source of truth
  async _call(method, path, body) {
    // === SESSION HOOK ===  headers() in config.js adds your auth token / cookie.
    const res = await fetch(this.api.baseUrl + path, {
      method, credentials: this.api.credentials || 'same-origin',
      headers: Object.assign({ 'Content-Type': 'application/json' }, this.api.headers ? this.api.headers() : {}),
      body: method === 'GET' ? undefined : JSON.stringify(body || {})
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { const e = new Error(data.error || 'HTTP_' + res.status); e.code = data.error; throw e; }
    return data;
  }
  async init() {
    // Fail closed: a missing API/session must never look like a valid zero/demo wallet.
    const [wallet, active] = await Promise.all([
      this._call('GET', this.api.paths.balance),
      this.api.paths.active ? this._call('GET', this.api.paths.active) : Promise.resolve({ round: null })
    ]);
    if (!Number.isFinite(Number(wallet.balance)) || Number(wallet.balance) < 0) throw new Error('INVALID_WALLET_BALANCE');
    return { balance: Number(wallet.balance), round: active.round || null };
  }
  // === WALLET HOOK ===  the server must debit the bet here (atomically) and return the new balance.
  start(p) { return this._call('POST', this.api.paths.start, { bet: p.bet, difficulty: p.difficulty }); }
  // === RNG HOOK ===  the server must roll the outcome (never trust the client) and return it.
  shot(p) { return this._call('POST', this.api.paths.shot, { roundId: p.roundId, zone: p.zone }); }
  // === WALLET HOOK ===  the server must credit bet * multiplier here.
  settle(p) { return this._call('POST', this.api.paths.settle, { roundId: p.roundId }); }
}

export function createBackend(CFG) { return CFG.mode === 'real' ? new RealBackend(CFG) : new DemoBackend(CFG); }
