import 'dotenv/config';
import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import express from 'express';
import helmet from 'helmet';
import cors from 'cors';
import jwt from 'jsonwebtoken';
import pg from 'pg';
import Redis from 'ioredis';
import pino from 'pino';
import pinoHttp from 'pino-http';

const { Pool } = pg;
const app = express();
const log = pino({ level: process.env.LOG_LEVEL || 'info', redact: ['req.headers.authorization', 'req.headers.cookie'] });
const pool = new Pool({ connectionString: process.env.DATABASE_URL, max: Number(process.env.PG_POOL_MAX || 40), connectionTimeoutMillis: 5000, idleTimeoutMillis: 30000, statement_timeout: 10000, application_name: 'penalty-nations' });
const redis = new Redis(process.env.REDIS_URL, { maxRetriesPerRequest: 2, retryStrategy: n => Math.min(n * 250, 3000) });
const dir = path.dirname(fileURLToPath(import.meta.url));
const API = (process.env.HAPPY_LIVE_GAME_API || '').replace(/\/$/, '');
const GAME_ID = process.env.HAPPY_LIVE_GAME_ID || '';
const SERVER_KEY = process.env.HAPPY_LIVE_GAME_SERVER_KEY || '';
const SECRET = process.env.JWT_SECRET || '';
const ISSUER = process.env.JWT_ISSUER || 'penalty-nations-server';
const AUDIENCE = process.env.JWT_AUDIENCE || 'penalty-nations-client';
const PREFIX = process.env.REDIS_KEY_PREFIX || 'pnc:prod:';
const MAX_MULTIPLIER = 13774950;
const IDLE_MS = Number(process.env.ROUND_IDLE_TIMEOUT_MS || 900000);
const LOCK_MS = Number(process.env.USER_LOCK_WAIT_MS || 2500);
const RATE = Number(process.env.RATE_LIMIT_PER_SECOND || 5);
const BURST = Number(process.env.RATE_LIMIT_BURST || 12);
const GAME = Object.freeze({ rtp: 0.96, zones: 15, maxSteps: 15, maxWin: 5000000, difficulties: { easy: { safeZones: 11 }, medium: { safeZones: 8 }, hard: { safeZones: 5 } } });

function configCheck() {
  const missing = [];
  if (SECRET.length < 32 || SECRET.includes('REPLACE_WITH')) missing.push('JWT_SECRET');
  if (!API.startsWith('https://')) missing.push('HAPPY_LIVE_GAME_API');
  if (!GAME_ID || GAME_ID.includes('REPLACE_WITH')) missing.push('HAPPY_LIVE_GAME_ID');
  if (SERVER_KEY.length < 32 || SERVER_KEY.includes('REPLACE_WITH')) missing.push('HAPPY_LIVE_GAME_SERVER_KEY');
  if (!process.env.DATABASE_URL) missing.push('DATABASE_URL');
  if (!process.env.REDIS_URL) missing.push('REDIS_URL');
  for (const name of ['GAME_ORIGIN', 'ALLOWED_APP_ORIGIN']) {
    try {
      const value = new URL(process.env[name] || '');
      if (value.protocol !== 'https:' || value.origin !== process.env[name]) missing.push(name);
    } catch { missing.push(name); }
  }
  if (missing.length) throw new Error('Missing or invalid configuration: ' + [...new Set(missing)].join(', '));
}
const rk = s => PREFIX + s;
const round2 = n => Math.round((n + Number.EPSILON) * 100) / 100;
function mult(diff, step) {
  const d = GAME.difficulties[diff];
  if (!d || !Number.isSafeInteger(step) || step < 1 || step > GAME.maxSteps) throw new Error('BAD_MULTIPLIER');
  return Math.min(MAX_MULTIPLIER, round2(GAME.rtp * Math.pow(GAME.zones / d.safeZones, step)));
}
function payout(bet, m) {
  const n = Math.round(bet * m);
  return GAME.maxWin > 0
    ? Math.min(n, GAME.maxWin)
    : n;
}
function validKey(k) { return typeof k === 'string' && /^[A-Za-z0-9._:-]{8,128}$/.test(k); }
function idem(req) { return req.get('Idempotency-Key') || req.get('X-Idempotency-Key') || req.body?.idempotencyKey || ''; }
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function lockUser(userId, fn) {
  const key = rk('lock:' + userId), token = crypto.randomUUID(), end = Date.now() + LOCK_MS;
  while (Date.now() < end) {
    if (await redis.set(key, token, 'PX', 30000, 'NX') === 'OK') {
      try { return await fn(); }
      finally { await redis.eval("if redis.call('get',KEYS[1])==ARGV[1] then return redis.call('del',KEYS[1]) else return 0 end", 1, key, token).catch(() => {}); }
    }
    await sleep(25);
  }
  const e = new Error('USER_ACTION_QUEUED_TRY_AGAIN'); e.status = 429; throw e;
}
async function limitUser(userId) {
  const k = rk('rate:' + userId + ':' + Math.floor(Date.now() / 1000));
  const n = await redis.incr(k); if (n === 1) await redis.expire(k, 3);
  if (n > RATE + BURST) { const e = new Error('RATE_LIMITED'); e.status = 429; throw e; }
}
async function hl(endpoint, options = {}) {
  const headers = { Accept: 'application/json' };
  if (options.token) headers.Authorization = 'Bearer ' + options.token;
  if (options.server) headers['X-Happy-Live-Game-Key'] = SERVER_KEY;
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  const response = await fetch(API + endpoint, { method: options.method || 'GET', headers, body: options.body === undefined ? undefined : JSON.stringify(options.body), signal: AbortSignal.timeout(8000) });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) { const e = new Error(data.error || 'HAPPY_LIVE_API_ERROR'); e.status = response.status; e.upstream = data.error; throw e; }
  return data;
}
async function exchange(raw) {
  if (typeof raw !== 'string' || raw.length < 32 || raw.length > 512) { const e = new Error('HAPPY_LIVE_SESSION_REQUIRED'); e.status = 401; throw e; }
  const [s, p, w] = await Promise.all([hl('/session', { token: raw }), hl('/profile', { token: raw }), hl('/wallet', { token: raw })]);
  if (s.game?.id !== GAME_ID) { const e = new Error('WRONG_GAME_SESSION'); e.status = 403; throw e; }
  const userId = p.player?.id || p.player?.userCode;
  if (!userId || p.player?.accountStatus !== 'active') { const e = new Error('PLAYER_NOT_ACTIVE'); e.status = 403; throw e; }
  const sid = crypto.randomUUID();
  await redis.set(rk('session:' + sid), JSON.stringify({ userId: String(userId), gameToken: raw }), 'EX', 900);
  const accessToken = jwt.sign({ sid, sub: String(userId), game: GAME_ID }, SECRET, { algorithm: 'HS256', issuer: ISSUER, audience: AUDIENCE, expiresIn: '15m', jwtid: crypto.randomUUID() });
  return { accessToken, expiresIn: 900, balance: Number(w.balance || 0), player: p.player };
}
async function auth(req, res, next) {
  try {
    const m = (req.get('Authorization') || '').match(/^Bearer\s+([A-Za-z0-9._-]{40,4096})$/i);
    if (!m) return res.status(401).json({ error: 'JWT_REQUIRED' });
    const c = jwt.verify(m[1], SECRET, { algorithms: ['HS256'], issuer: ISSUER, audience: AUDIENCE });
    if (!c.sid || !c.sub || c.game !== GAME_ID) return res.status(401).json({ error: 'JWT_INVALID' });
    const raw = await redis.get(rk('session:' + c.sid)); if (!raw) return res.status(401).json({ error: 'GAME_SESSION_EXPIRED' });
    const s = JSON.parse(raw); if (s.userId !== String(c.sub)) return res.status(401).json({ error: 'JWT_SESSION_MISMATCH' });
    req.auth = { sid: c.sid, userId: s.userId, gameToken: s.gameToken };
    await limitUser(s.userId); next();
  } catch (e) { return res.status(e.status || 401).json({ error: e.status ? e.message : 'JWT_INVALID_OR_EXPIRED' }); }
}
async function sessionFor(req) {
  const s = await redis.get(rk('session:' + req.auth.sid));
  if (!s) { const e = new Error('GAME_SESSION_EXPIRED'); e.status = 401; throw e; }
  return JSON.parse(s);
}
async function walletAudit(client, r) {
  await client.query("INSERT INTO wallet_transactions(user_id,bet_id,round_id,app_round_id,result,multiplier,amount,balance_after,idempotency_key) VALUES($1,$2,$3,$4,$5,$6,$7,$8,$9) ON CONFLICT(idempotency_key) DO NOTHING",
    [r.userId,r.betId,r.roundId,r.appRoundId,r.result,r.multiplier,r.amount,r.balance,r.key]);
}
async function settleUpstream(r, result, amount) {
  try {
    const out = await hl('/server/rounds/' + r.app_round_id + '/settle', { method: 'POST', server: true, body: { result: { game: 'Penalty Nations Cup', outcome: result, difficulty: r.difficulty, step: Number(r.current_step), multiplier: Number(r.multiplier), serverSettledAt: new Date().toISOString() }, payouts: [{ betId: r.bet_id, payout: amount }] } });
    return Number(out.balance || 0);
  } catch (e) {
    // A lost HTTP response after D1 commit must not cause a second wallet credit.
    if (e.status === 409 && e.upstream === 'game_round_already_settled') {
      const raw = await redis.get(rk('round-session:' + r.session_id));
      if (raw) {
        const s = JSON.parse(raw), state = await hl('/rounds/' + r.app_round_id, { token: s.gameToken });
        if (state.round?.status === 'settled' && Number(state.round.totalPayout) === Number(amount)) return Number((await hl('/wallet', { token: s.gameToken })).balance || 0);
      }
    }
    throw e;
  }
}
async function finalize(id, result, amount, m) {
  if (!Number.isFinite(m) || m > MAX_MULTIPLIER) { const e = new Error('PAYOUT_EXCEEDS_GAME_MAX_MULTIPLIER'); e.status = 409; throw e; }
  const c = await pool.connect(); let r;
  try {
    await c.query('BEGIN');
    r = (await c.query('SELECT * FROM pnc_rounds WHERE id=$1 FOR UPDATE', [id])).rows[0];
    if (!r) throw Object.assign(new Error('ROUND_NOT_FOUND'), { status: 404 });
    if (r.status === 'settled' || r.status === 'cancelled') { await c.query('COMMIT'); return { balance: r.wallet_balance_after, payout: Number(r.payout), reused: true }; }
    await c.query("UPDATE pnc_rounds SET status='settling',result=$2,payout=$3,multiplier=$4,last_activity_at=NOW() WHERE id=$1", [id,result,amount,m]);
    await c.query('COMMIT');
  } catch (e) { await c.query('ROLLBACK').catch(() => {}); c.release(); throw e; }
  c.release();
  const balance = await settleUpstream({ ...r, multiplier: m }, result, amount);
  const w = await pool.connect();
  try {
    await w.query('BEGIN');
    const latest = (await w.query('SELECT * FROM pnc_rounds WHERE id=$1 FOR UPDATE', [id])).rows[0];
    if (latest && latest.status !== 'settled') {
      await w.query("UPDATE pnc_rounds SET status='settled',result=$2,payout=$3,multiplier=$4,wallet_balance_after=$5,settled_at=NOW(),last_activity_at=NOW() WHERE id=$1", [id,result,amount,m,balance]);
      await walletAudit(w, { userId: latest.user_id, betId: latest.bet_id, roundId: id, appRoundId: latest.app_round_id, result, multiplier: m, amount, balance, key: 'settle:' + latest.app_round_id });
    }
    await w.query('COMMIT');
  } catch (e) { await w.query('ROLLBACK').catch(() => {}); throw e; } finally { w.release(); }
  return { balance, payout: amount, multiplier: m };
}
async function refund(r) {
  const out = await hl('/server/rounds/' + r.app_round_id + '/cancel', { method: 'POST', server: true, body: { reason: 'round_idle_timeout_before_first_shot' } });
  const c = await pool.connect();
  try {
    await c.query('BEGIN');
    await c.query("UPDATE pnc_rounds SET status='cancelled',result='expired_refund',payout=0,wallet_balance_after=$2,settled_at=NOW() WHERE id=$1 AND status IN ('active','settling')", [r.id,Number(out.balance || 0)]);
    await walletAudit(c,{ userId:r.user_id,betId:r.bet_id,roundId:r.id,appRoundId:r.app_round_id,result:'expired_refund',multiplier:0,amount:Number(r.bet),balance:Number(out.balance || 0),key:'refund:'+r.app_round_id });
    await c.query('COMMIT');
  } catch(e) { await c.query('ROLLBACK').catch(()=>{}); throw e; } finally { c.release(); }
}
const farKeeper = zone => { const a=[]; for(let z=0;z<15;z++) if(Math.abs(z%5-zone%5)>=2) a.push(z); return a.length?a[crypto.randomInt(a.length)]:(zone+7)%15; };

app.disable('x-powered-by');
app.use(helmet({ crossOriginResourcePolicy: { policy: 'cross-origin' }, contentSecurityPolicy: false }));
const origins = [process.env.GAME_ORIGIN, process.env.ALLOWED_APP_ORIGIN].filter(Boolean);
app.use(cors({ origin(o, cb) { if (!o || origins.includes(o)) cb(null,true); else cb(new Error('ORIGIN_NOT_ALLOWED')); }, methods:['GET','POST','OPTIONS'], allowedHeaders:['Authorization','Content-Type','Idempotency-Key','X-Idempotency-Key'], credentials:false, maxAge:600 }));
app.use(express.json({ limit: (Number(process.env.MAX_REQUEST_BYTES)||8192) + 'b', strict:true }));
app.use(pinoHttp({ logger: log }));

app.get('/health', async (_q,s) => { try { await pool.query('SELECT 1'); await redis.ping(); s.json({ok:true,service:'penalty-nations'}); } catch { s.status(503).json({ok:false}); } });
app.post('/api/session/exchange', async (q,s,n) => { try { s.json({ok:true,...await exchange(q.body?.sessionToken)}); } catch(e) { n(e); } });
app.post('/api/session/refresh', auth, async (q,s,n) => {
  try {
    const x=await sessionFor(q); await hl('/session/refresh',{token:x.gameToken,method:'POST'});
    const w=await hl('/wallet',{token:x.gameToken}); await redis.set(rk('session:'+q.auth.sid),JSON.stringify(x),'EX',900);
    const accessToken=jwt.sign({sid:q.auth.sid,sub:q.auth.userId,game:GAME_ID},SECRET,{algorithm:'HS256',issuer:ISSUER,audience:AUDIENCE,expiresIn:'15m',jwtid:crypto.randomUUID()});
    s.json({ok:true,accessToken,expiresIn:900,balance:Number(w.balance||0)});
  } catch(e) { n(e); }
});
app.get('/api/balance',auth,async(q,s,n)=>{try{const x=await sessionFor(q);s.json({balance:Number((await hl('/wallet',{token:x.gameToken})).balance||0),currency:'coins'});}catch(e){n(e);}});
app.get('/api/round/active',auth,async(q,s,n)=>{try{const r=await pool.query("SELECT app_round_id AS \"roundId\",bet,difficulty,current_step AS step,multiplier,status,expires_at AS \"expiresAt\" FROM pnc_rounds WHERE user_id=$1 AND status IN ('active','settling') ORDER BY created_at DESC LIMIT 1",[q.auth.userId]);s.json({round:r.rows[0]||null});}catch(e){n(e);}});

app.post('/api/round/start',auth,async(q,s,n)=>{
 try {
  const key=idem(q); if(!validKey(key)) return s.status(400).json({error:'IDEMPOTENCY_KEY_REQUIRED'});
  const bet=Number(q.body?.bet),diff=q.body?.difficulty;
  if(!Number.isSafeInteger(bet)||bet<=0||!GAME.difficulties[diff]) return s.status(400).json({error:'BAD_REQUEST'});
  const out=await lockUser(q.auth.userId,async()=>{
   const dup=await pool.query('SELECT * FROM pnc_rounds WHERE user_id=$1 AND idempotency_key=$2',[q.auth.userId,key]);
   if(dup.rows[0]) {const x=await sessionFor(q);return {roundId:dup.rows[0].app_round_id,balance:Number((await hl('/wallet',{token:x.gameToken})).balance||0),step:Number(dup.rows[0].current_step),multiplier:Number(dup.rows[0].multiplier),reused:true};}
   const active=await pool.query("SELECT id FROM pnc_rounds WHERE user_id=$1 AND status IN ('active','settling') LIMIT 1",[q.auth.userId]);
   if(active.rows.length){const e=new Error('ACTIVE_ROUND_EXISTS');e.status=409;throw e;}
   const x=await sessionFor(q);
   const created=await hl('/rounds',{token:x.gameToken,method:'POST',body:{idempotencyKey:'pnc:'+key+':round'}});
   const appRoundId=created.round?.id;if(!appRoundId)throw new Error('HAPPY_LIVE_ROUND_CREATE_FAILED');
   const accepted=await hl('/rounds/'+appRoundId+'/bets',{token:x.gameToken,method:'POST',body:{idempotencyKey:'pnc:'+key+':bet',stake:bet,selection:{difficulty:diff,game:'Penalty Nations Cup'}}});
   const betId=accepted.bet?.id;if(!betId)throw new Error('HAPPY_LIVE_BET_DEBIT_FAILED');
   const sessionId=q.auth.userId+':'+appRoundId+':'+crypto.randomBytes(16).toString('hex');
   await redis.set(rk('round-session:'+sessionId),JSON.stringify({gameToken:x.gameToken}),'EX',86400);
   const saved=await pool.query("INSERT INTO pnc_rounds(user_id,session_id,app_round_id,bet_id,idempotency_key,bet,difficulty,expires_at) VALUES($1,$2,$3,$4,$5,$6,$7,NOW()+($8::bigint*INTERVAL '1 millisecond')) ON CONFLICT(user_id,idempotency_key) DO NOTHING RETURNING id",[q.auth.userId,sessionId,appRoundId,betId,key,bet,diff,IDLE_MS]);
   const row=saved.rows[0]?(await pool.query('SELECT * FROM pnc_rounds WHERE id=$1',[saved.rows[0].id])).rows[0]:(await pool.query('SELECT * FROM pnc_rounds WHERE user_id=$1 AND idempotency_key=$2',[q.auth.userId,key])).rows[0];
   if(!row)throw new Error('ROUND_PERSISTENCE_FAILED');
   const c=await pool.connect();try{await c.query('BEGIN');await walletAudit(c,{userId:q.auth.userId,betId,roundId:row.id,appRoundId,result:'bet_debit',multiplier:0,amount:-bet,balance:Number(accepted.balance||0),key:'debit:'+appRoundId});await c.query('COMMIT');}catch(e){await c.query('ROLLBACK').catch(()=>{});throw e;}finally{c.release();}
   return {roundId:appRoundId,balance:Number(accepted.balance||0),betId,sessionId,reused:false};
  });
  s.status(out.reused?200:201).json(out);
 } catch(e){n(e);}
});

app.post('/api/shot',auth,async(q,s,n)=>{
 try{
  const key=idem(q);if(!validKey(key))return s.status(400).json({error:'IDEMPOTENCY_KEY_REQUIRED'});
  const appRoundId=String(q.body?.roundId||''),zone=Number(q.body?.zone);
  if(!/^[0-9a-f-]{36}$/i.test(appRoundId)||!Number.isSafeInteger(zone)||zone<0||zone>14)return s.status(400).json({error:'BAD_SHOT'});
  const out=await lockUser(q.auth.userId,async()=>{
   const c=await pool.connect();let r,shot,finish=false,amount=0,result;
   try{
    await c.query('BEGIN');
    r=(await c.query('SELECT * FROM pnc_rounds WHERE app_round_id=$1 AND user_id=$2 FOR UPDATE',[appRoundId,q.auth.userId])).rows[0];
    if(!r){const e=new Error('NO_ROUND');e.status=404;throw e;}
    const prev=(await c.query('SELECT * FROM pnc_shots WHERE round_id=$1 AND idempotency_key=$2',[r.id,key])).rows[0];
    if(prev){await c.query('COMMIT');if(r.status==='settling'){const z=await finalize(r.id,r.result,Number(r.payout),Number(r.multiplier));return {result:prev.result,step:Number(prev.step),multiplier:Number(prev.multiplier),keeperZone:Number(prev.keeper_zone),balance:z.balance,roundOver:true};}const x=await sessionFor(q);return {result:prev.result,step:Number(prev.step),multiplier:Number(prev.multiplier),keeperZone:Number(prev.keeper_zone),balance:Number((await hl('/wallet',{token:x.gameToken})).balance||0),roundOver:prev.result==='save'||Number(prev.step)>=15};}
    if(r.status!=='active'){const e=new Error('ROUND_NOT_ACTIVE');e.status=409;throw e;}
    const goal=crypto.randomInt(15)<GAME.difficulties[r.difficulty].safeZones;
    const step=goal?Number(r.current_step)+1:Number(r.current_step),m=goal?mult(r.difficulty,step):0,kz=goal?farKeeper(zone):zone,shotResult=goal?'goal':'save';
    await c.query('INSERT INTO pnc_shots(round_id,user_id,idempotency_key,zone,result,step,multiplier,keeper_zone) VALUES($1,$2,$3,$4,$5,$6,$7,$8)',[r.id,q.auth.userId,key,zone,shotResult,step,m,kz]);
    await walletAudit(c,{userId:q.auth.userId,betId:r.bet_id,roundId:r.id,appRoundId:r.app_round_id,result:shotResult,multiplier:m,amount:0,balance:null,key:'shot:'+r.app_round_id+':'+key});
    finish=!goal||step>=GAME.maxSteps;result=!goal?'save':'auto_cashout';amount=goal?payout(Number(r.bet),m):0;
    if(finish)await c.query("UPDATE pnc_rounds SET current_step=$2,multiplier=$3,status='settling',result=$4,payout=$5,last_activity_at=NOW() WHERE id=$1",[r.id,step,m,result,amount]);
    else await c.query("UPDATE pnc_rounds SET current_step=$2,multiplier=$3,last_activity_at=NOW(),expires_at=NOW()+($4::bigint*INTERVAL '1 millisecond') WHERE id=$1",[r.id,step,m,IDLE_MS]);
    await c.query('COMMIT');shot={result:shotResult,step,multiplier:m,keeper_zone:kz};
   }catch(e){await c.query('ROLLBACK').catch(()=>{});throw e;}finally{c.release();}
   let balance;
   if(finish)balance=(await finalize(r.id,result,amount,Number(shot.multiplier))).balance;
   else {const x=await sessionFor(q);balance=Number((await hl('/wallet',{token:x.gameToken})).balance||0);}
   return {result:shot.result,step:Number(shot.step),multiplier:Number(shot.multiplier),keeperZone:Number(shot.keeper_zone),balance,roundOver:finish,...(result==='auto_cashout'&&finish?{autoCashout:true,win:amount}:{})};
  });
  s.json(out);
 }catch(e){n(e);}
});

app.post('/api/settle',auth,async(q,s,n)=>{
 try{
  const key=idem(q);if(!validKey(key))return s.status(400).json({error:'IDEMPOTENCY_KEY_REQUIRED'});
  const id=String(q.body?.roundId||'');if(!/^[0-9a-f-]{36}$/i.test(id))return s.status(400).json({error:'BAD_ROUND_ID'});
  const out=await lockUser(q.auth.userId,async()=>{
   const r=(await pool.query('SELECT * FROM pnc_rounds WHERE app_round_id=$1 AND user_id=$2',[id,q.auth.userId])).rows[0];
   if(!r){const e=new Error('NO_ROUND');e.status=404;throw e;}
   if(r.status==='settled')return {win:Number(r.payout),multiplier:Number(r.multiplier),balance:Number(r.wallet_balance_after||0),reused:true};
   if(r.status!=='active'||Number(r.current_step)<1){const e=new Error('NOTHING_TO_SETTLE');e.status=409;throw e;}
   const m=mult(r.difficulty,Number(r.current_step)),amount=payout(Number(r.bet),m);
   const z=await finalize(r.id,'cashout',amount,m);return {win:amount,multiplier:m,balance:z.balance,reused:false};
  });
  s.json(out);
 }catch(e){n(e);}
});

async function cleanupRounds(){
 const rows=await pool.query("SELECT * FROM pnc_rounds WHERE (status='active' AND expires_at<=NOW()) OR (status='settling' AND last_activity_at<=NOW()-INTERVAL '10 seconds') ORDER BY expires_at LIMIT 100");
 for(const r of rows.rows)try{await lockUser(r.user_id,async()=>{
  const current=(await pool.query("SELECT * FROM pnc_rounds WHERE id=$1 AND status IN ('active','settling')",[r.id])).rows[0];if(!current)return;
  if(current.status==='settling'){await finalize(current.id,current.result,Number(current.payout),Number(current.multiplier));return;}
  if(new Date(current.expires_at).getTime()>Date.now())return;
  if(Number(current.current_step)>0){const m=mult(current.difficulty,Number(current.current_step));await finalize(current.id,'expired_cashout',payout(Number(current.bet),m),m);}
  else await refund(current);
 });}catch(e){log.error({err:e,roundId:r.id},'round cleanup retry pending');}
}
app.use((e,_q,s,_n)=>{const status=Number(e.status)||(e.message==='ORIGIN_NOT_ALLOWED'?403:500);if(status>=500)log.error({err:e},'request failed');s.status(status).json({error:status>=500?'INTERNAL_SERVER_ERROR':e.message});});

async function start(){
 configCheck();
 await pool.query(await fs.readFile(path.join(dir,'schema.sql'),'utf8'));
 await redis.ping();
 app.listen(Number(process.env.PORT||8787),'0.0.0.0',()=>log.info({port:Number(process.env.PORT||8787),gameId:GAME_ID},'Penalty Nations Cup server ready'));
 const timer=setInterval(()=>cleanupRounds().catch(e=>log.error({err:e},'cleanup failed')),Number(process.env.CLEANUP_INTERVAL_MS||15000));timer.unref();
}
process.on('SIGTERM',async()=>{await pool.end();redis.disconnect();process.exit(0);});
process.on('SIGINT',async()=>{await pool.end();redis.disconnect();process.exit(0);});
start().catch(e=>{log.fatal({err:e},'startup failed');process.exit(1);});