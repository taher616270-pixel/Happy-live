// =====================================================================
//  engine.js  -  game maths + production-only real-money backend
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
//  REAL-MONEY BACKEND - talks to the authenticated Penalty Nations server.
// ---------------------------------------------------------------------------------------------
class RealBackend {
  constructor(CFG) {
    this.CFG = CFG; this.api = CFG.api; this.tables = {}; this.refreshing = null;
    this.refreshTimer = setInterval(() => this._refreshIfNeeded().catch((e) => console.warn('[PNC] session refresh failed', e.message)), 30000);
  }
  table(d) { return this.tables[d] || (this.tables[d] = buildTable(this.CFG, d)); }   // display only - the server is the source of truth
  _tokenExpiry() {
    const token = window.PNC_JWT;
    if (typeof token !== 'string' || !token) throw new Error('PENALTY_NATIONS_JWT_REQUIRED');
    try {
      const part = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
      const payload = JSON.parse(atob(part + '='.repeat((4 - part.length % 4) % 4)));
      return Number(payload.exp) * 1000;
    } catch (_) { throw new Error('PENALTY_NATIONS_JWT_INVALID'); }
  }
  async _refreshIfNeeded() {
    if (!this.api.paths.refresh) return;
    if (this._tokenExpiry() - Date.now() > 120000) return;
    if (!this.refreshing) {
      this.refreshing = this._call('POST', this.api.paths.refresh, {}).then((data) => {
        if (typeof data.accessToken !== 'string' || data.accessToken.length < 40) throw new Error('PENALTY_NATIONS_SESSION_REFRESH_FAILED');
        window.PNC_JWT = data.accessToken;
      }).finally(() => { this.refreshing = null; });
    }
    await this.refreshing;
  }
  async _call(method, path, body) {
    if (path !== this.api.paths.refresh) await this._refreshIfNeeded();
    // Production credentials are short-lived and refreshed before they expire.
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timer = setTimeout(() => { if (controller) controller.abort(); }, 15000);
    let res;
    try {
      const requestHeaders = Object.assign(
        { 'Content-Type': 'application/json' },
        this.api.headers ? this.api.headers() : {}
      );
      // GET requests need the bearer token but never need an idempotency key.
      // Avoid triggering a needless custom-header preflight on wallet reads.
      if (method === 'GET') {
        delete requestHeaders['Idempotency-Key'];
        delete requestHeaders['X-Idempotency-Key'];
      }
      res = await fetch(this.api.baseUrl + path, {
        method, credentials: this.api.credentials || 'same-origin',
        headers: requestHeaders,
        body: method === 'GET' ? undefined : JSON.stringify(body || {}),
        signal: controller ? controller.signal : undefined
      });
    } catch (error) {
      if (error && error.name === 'AbortError') throw new Error('PENALTY_NATIONS_API_TIMEOUT');
      throw error;
    } finally { clearTimeout(timer); }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { const e = new Error(data.error || 'HTTP_' + res.status); e.code = data.error; throw e; }
    return data;
  }
  async init() {
    // The exchange endpoint has already authenticated the Happy Live session
    // and fetched its canonical wallet balance. Use that exact value for the
    // first render instead of making the UI depend on a second wallet request.
    const exchangedBalance = Number(window.PNC_EXCHANGE_BALANCE);
    const [wallet, active] = await Promise.all([
      Number.isFinite(exchangedBalance) && exchangedBalance >= 0
        ? Promise.resolve({ balance: exchangedBalance })
        : this._call('GET', this.api.paths.balance),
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
  // Fail closed: without a real Happy Live session config the game never starts (no demo mode).
  if (!CFG || CFG.mode !== 'real') throw new Error('PRODUCTION_ONLY_DEMO_MODE_DISABLED');
  return new RealBackend(CFG);
}
