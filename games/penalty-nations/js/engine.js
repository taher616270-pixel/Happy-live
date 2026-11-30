// =====================================================================
//  engine.js  -  game maths + the two back-ends (demo / real)
// =====================================================================
import { round2 } from './util.js';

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

export function createBackend(CFG) {
  if (!CFG || CFG.mode !== 'real') throw new Error('PRODUCTION_ONLY_DEMO_MODE_DISABLED');
  return new RealBackend(CFG);
}
