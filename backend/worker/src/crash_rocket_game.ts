import { DurableObject } from "cloudflare:workers";

interface Env { DB?: D1Database; }
type Phase = "betting" | "running" | "crashed" | "settled";
type Round = { id:string; roundNo:number; phase:Phase; seed:string; seedHash:string; crashMultiplierBp:number; bettingStartedAt:number; bettingEndsAt:number; launchedAt:number|null; crashedAt:number|null; };
type Bet = { id:string; roundId:string; userId:string; slot:number; gameRoundId:string; gameBetId:string; stake:number; status:"active"|"cashed"|"lost"; autoCashoutBp:number|null; cashoutMultiplierBp:number|null; payout:number; cashoutAt:number|null; };
const GAME_ID="7c9a2f31-6e84-4b12-9d57-2f6a8c1e4b90";
const BETTING_MS=9900, GROWTH=0.00045, MAX_BP=1_000_000;
const enc=new TextEncoder();
const hex=(b:Uint8Array)=>Array.from(b,x=>x.toString(16).padStart(2,"0")).join("");
async function sha(s:string){return hex(new Uint8Array(await crypto.subtle.digest("SHA-256",enc.encode(s))));}
function seed(){return hex(crypto.getRandomValues(new Uint8Array(32)));}
function crashBp(s:string):number{
  const n=parseInt(s.slice(0,13),16)/0x10000000000000;
  const raw=Math.floor((1/(1-n))*0.95*10000);
  return Math.max(10000,Math.min(MAX_BP,raw));
}
function multBp(at:number,launch:number){return Math.min(MAX_BP,Math.floor(Math.exp(Math.max(0,at-launch)*GROWTH)*10000));}
function safeSend(ws:WebSocket,t:string,data:unknown){try{ws.send(JSON.stringify({t,data}));}catch{}}
function fail(status:number,error:string){return Response.json({error},{status});}
export class CrashRocketGame extends DurableObject<Env>{
  private db?:D1Database; private sockets=new Set<WebSocket>(); private queue:Promise<void>=Promise.resolve();
  constructor(ctx:DurableObjectState,env:Env){super(ctx,env);this.db=env.DB;}
  private dbx(){if(!this.db)throw new Error("database_unavailable");return this.db;}
  private async current():Promise<Round|null>{
    return this.dbx().prepare("SELECT id,round_no AS roundNo,phase,seed,seed_hash AS seedHash,crash_multiplier_bp AS crashMultiplierBp,betting_started_at AS bettingStartedAt,betting_ends_at AS bettingEndsAt,launched_at AS launchedAt,crashed_at AS crashedAt FROM crash_rocket_rounds WHERE phase IN ('betting','running','crashed') ORDER BY round_no DESC LIMIT 1").first<Round>();
  }
  private async makeRound(start=Date.now()):Promise<Round>{
    const db=this.dbx(),s=seed(),h=await sha(s),bp=crashBp(s),last=await db.prepare("SELECT COALESCE(MAX(round_no),0) AS n FROM crash_rocket_rounds").first<{n:number}>();
    const id=crypto.randomUUID(),n=(last?.n??0)+1,ends=start+BETTING_MS;
    await db.prepare("INSERT INTO crash_rocket_rounds(id,round_no,phase,seed,seed_hash,crash_multiplier_bp,betting_started_at,betting_ends_at,created_at) VALUES(?,?,'betting',?,?,?,?,?,?)").bind(id,n,s,h,bp,start,ends,new Date(start).toISOString()).run();
    await this.ctx.storage.setAlarm(ends);
    return {id,roundNo:n,phase:"betting",seed:s,seedHash:h,crashMultiplierBp:bp,bettingStartedAt:start,bettingEndsAt:ends,launchedAt:null,crashedAt:null};
  }
  private async ensure():Promise<Round>{
    let r=await this.current();if(r)return r;
    const last=await this.dbx().prepare("SELECT betting_ends_at AS at FROM crash_rocket_rounds ORDER BY round_no DESC LIMIT 1").first<{at:number}>();
    return this.makeRound(Math.max(Date.now(),last?.at??Date.now()));
  }
  private async broadcast(t:string,data:unknown){for(const ws of this.sockets)safeSend(ws,t,data);}
  private async state(ws?:WebSocket){
    const r=await this.ensure(),now=Date.now(),rows=await this.dbx().prepare("SELECT b.slot,b.stake,b.status,b.cashout_multiplier_bp AS cashoutMultiplierBp,b.payout,p.happy_id AS userCode,p.display_name AS displayName,p.avatar_key AS avatarKey FROM crash_rocket_bets b LEFT JOIN profiles p ON p.user_id=b.user_id WHERE b.round_id=? ORDER BY b.created_at").bind(r.id).all();
    const history=await this.dbx().prepare("SELECT round_no AS roundNo,crash_multiplier_bp AS crashMultiplierBp FROM crash_rocket_rounds WHERE phase IN ('crashed','settled') ORDER BY round_no DESC LIMIT 8").all<{roundNo:number;crashMultiplierBp:number}>();
    const data={round:{id:r.id,roundNo:r.roundNo,phase:r.phase,seedHash:r.seedHash,bettingStartedAt:r.bettingStartedAt,bettingEndsAt:r.bettingEndsAt,launchedAt:r.launchedAt,crashedAt:r.crashedAt,serverNow:now,multiplierBp:r.phase==="running"&&r.launchedAt?multBp(now,r.launchedAt):10000,bettingAvailable:r.phase==="betting"&&now<r.bettingEndsAt},players:rows.results??[],history:history.results??[],rtp:0.95};
    if(ws)safeSend(ws,"state",data);else await this.broadcast("state",data);
  }
  private async broadcastPlayers(roundId:string){
    const rows=await this.dbx().prepare("SELECT b.slot,b.stake,b.status,b.cashout_multiplier_bp AS cashoutMultiplierBp,b.payout,p.happy_id AS userCode,p.display_name AS displayName,p.avatar_key AS avatarKey FROM crash_rocket_bets b LEFT JOIN profiles p ON p.user_id=b.user_id WHERE b.round_id=? ORDER BY b.created_at").bind(roundId).all();
    await this.broadcast("players",rows.results??[]);
  }
  private async startRun(r:Round){
    const now=r.bettingEndsAt;
    await this.dbx().prepare("UPDATE crash_rocket_rounds SET phase='running',launched_at=? WHERE id=? AND phase='betting'").bind(now,r.id).run();
    await this.broadcast("launch",{roundId:r.id,roundNo:r.roundNo,launchedAt:now,seedHash:r.seedHash,serverNow:Date.now()});
    await this.scheduleRunningAlarm({...r,phase:"running",launchedAt:now});
  }
  private async scheduleRunningAlarm(r:Round){
    if(!r.launchedAt)return;
    const crashAt=r.launchedAt+Math.ceil(Math.log(r.crashMultiplierBp/10000)/GROWTH);
    const rows=await this.dbx().prepare("SELECT auto_cashout_bp AS bp FROM crash_rocket_bets WHERE round_id=? AND status='active' AND auto_cashout_bp IS NOT NULL").bind(r.id).all<{bp:number}>();
    const targets=(rows.results??[]).map(x=>r.launchedAt!+Math.ceil(Math.log(x.bp/10000)/GROWTH)).filter(x=>x>Date.now());
    await this.ctx.storage.setAlarm(Math.max(Date.now()+1,Math.min(crashAt,...targets)));
  }
  private async crash(r:Round){
    const now=Date.now(),crashAt=(r.launchedAt??now)+Math.ceil(Math.log(r.crashMultiplierBp/10000)/GROWTH);
    const db=this.dbx(),bets=await db.prepare("SELECT id,user_id AS userId,game_round_id AS gameRoundId,game_bet_id AS gameBetId,stake FROM crash_rocket_bets WHERE round_id=? AND status='active'").bind(r.id).all<Bet>();
    for(const b of bets.results??[]){
      const stamp=new Date(now).toISOString(),settleId=crypto.randomUUID(),key="crash-rocket-loss:"+b.id;
      await db.batch([
        db.prepare("UPDATE crash_rocket_bets SET status='lost',payout=0,settled_at=? WHERE id=? AND status='active'").bind(stamp,b.id),
        db.prepare("UPDATE game_bets SET status='settled',payout=0,settled_at=? WHERE id=? AND status='accepted'").bind(stamp,b.gameBetId),
        db.prepare("UPDATE game_rounds SET status='settled',total_payout=0,result_json=?,settled_at=?,settlement_id=? WHERE id=? AND status='open'").bind(JSON.stringify({roundNo:r.roundNo,outcome:"lost",stake:b.stake,crashMultiplierBp:r.crashMultiplierBp,seed:r.seed,seedHash:r.seedHash}),stamp,settleId,b.gameRoundId)
      ]);
    }
    await db.prepare("UPDATE crash_rocket_rounds SET phase='crashed',crashed_at=?,settled_at=? WHERE id=? AND phase='running'").bind(crashAt,new Date(now).toISOString(),r.id).run();
    await this.broadcast("crash",{roundNo:r.roundNo,crashMultiplierBp:r.crashMultiplierBp,crashAt,seed:r.seed,seedHash:r.seedHash,serverNow:now});
    await this.state();
    await this.ctx.storage.setAlarm(now+4000);
  }
  private async bet(userId:string,msg:any){
    const r=await this.current(),now=Date.now(),slot=Number(msg.slot),stake=Number(msg.stake),key=String(msg.idempotencyKey??"");
    if(!r||r.phase!=="betting"||now>=r.bettingEndsAt)return {error:"betting_closed"};
    if(![1,2].includes(slot)||!Number.isSafeInteger(stake)||stake<1||stake>10_000_000||!/^[A-Za-z0-9._:-]{8,128}$/.test(key))return {error:"invalid_bet"};
    const old=await this.dbx().prepare("SELECT id,stake,slot,status FROM crash_rocket_bets WHERE round_id=? AND user_id=? AND slot=?").bind(r.id,userId,slot).first<any>();
    if(old)return {error:"slot_already_used"};
    const idem=await this.dbx().prepare("SELECT id,stake FROM game_bets WHERE game_id=? AND user_id=? AND idempotency_key=?").bind(GAME_ID,userId,key).first<any>();
    if(idem)return {ok:true,reused:true,betId:idem.id,stake:idem.stake};
    const wallet=await this.dbx().prepare("SELECT balance FROM user_wallets WHERE user_id=?").bind(userId).first<{balance:number}>();
    if(!wallet||wallet.balance<stake)return {error:"insufficient_balance"};
    const gameRoundId=crypto.randomUUID(),betId=crypto.randomUUID(),metaId=crypto.randomUUID(),nowIso=new Date(now).toISOString(),debitKey="crash-rocket-debit:"+key;
    const statements=[
      // Create the financial parent rows first. Each INSERT joins every referenced
      // parent explicitly, so a missing registry/user row cannot surface as a raw FK error.
      this.dbx().prepare("INSERT INTO game_rounds(id,game_id,user_id,idempotency_key,status,total_stake,total_payout,created_at) SELECT ?,g.id,u.id,?,'open',?,0,? FROM users u JOIN game_registry g ON g.id=? JOIN user_wallets w ON w.user_id=u.id WHERE u.id=? AND w.balance>=?").bind(gameRoundId,"round:"+key,stake,nowIso,GAME_ID,userId,stake),
      this.dbx().prepare("INSERT INTO game_bets(id,round_id,game_id,user_id,idempotency_key,stake,selection_json,payout,status,created_at) SELECT ?,gr.id,gr.game_id,gr.user_id,?, ?, ?,0,'accepted',? FROM game_rounds gr JOIN users u ON u.id=gr.user_id JOIN game_registry g ON g.id=gr.game_id WHERE gr.id=? AND gr.status='open'").bind(betId,key,stake,JSON.stringify({globalRoundId:r.id,roundNo:r.roundNo,slot}),nowIso,gameRoundId),
      // Preserve the canonical Happy Live wallet: debit once, only after both
      // financial records exist. D1 batch is atomic across this complete sequence.
      this.dbx().prepare("UPDATE user_wallets SET balance=balance-?,updated_at=? WHERE user_id=? AND balance>=? AND EXISTS(SELECT 1 FROM game_bets b JOIN game_rounds gr ON gr.id=b.round_id WHERE b.id=? AND b.status='accepted' AND gr.status='open')").bind(stake,nowIso,userId,stake,betId),
      this.dbx().prepare("INSERT INTO game_wallet_ledger(id,game_id,round_id,bet_id,user_id,entry_type,amount,balance_after,idempotency_key,created_at) SELECT ?,b.game_id,b.round_id,b.id,b.user_id,'bet_debit',-?,w.balance,?,? FROM user_wallets w JOIN game_bets b ON b.id=? AND b.status='accepted' JOIN game_rounds gr ON gr.id=b.round_id AND gr.status='open' WHERE w.user_id=? AND changes()=1 AND NOT EXISTS(SELECT 1 FROM game_wallet_ledger WHERE idempotency_key=?)").bind(crypto.randomUUID(),stake,debitKey,nowIso,betId,userId,debitKey),
      this.dbx().prepare("INSERT INTO crash_rocket_bets(id,round_id,user_id,slot,game_round_id,game_bet_id,stake,status,auto_cashout_bp,created_at) SELECT ?,cr.id,gr.user_id,?,gr.id,b.id,?,'active',?,? FROM crash_rocket_rounds cr JOIN game_rounds gr ON gr.id=? JOIN game_bets b ON b.id=? AND b.round_id=gr.id JOIN game_wallet_ledger l ON l.bet_id=b.id AND l.idempotency_key=? WHERE cr.id=? AND cr.phase='betting' AND gr.status='open' AND b.status='accepted'").bind(metaId,slot,stake,Number.isSafeInteger(msg.autoCashoutBp)&&msg.autoCashoutBp>=10100&&msg.autoCashoutBp<=MAX_BP?msg.autoCashoutBp:null,nowIso,gameRoundId,betId,debitKey,r.id),
      // If the wallet could not be debited (for example, a simultaneous wager),
      // close the unused financial rows in this same atomic batch.
      this.dbx().prepare("UPDATE game_bets SET status='cancelled',settled_at=? WHERE id=? AND status='accepted' AND NOT EXISTS(SELECT 1 FROM game_wallet_ledger WHERE bet_id=?)").bind(nowIso,betId,betId),
      this.dbx().prepare("UPDATE game_rounds SET status='cancelled',settled_at=?,settlement_id=? WHERE id=? AND status='open' AND NOT EXISTS(SELECT 1 FROM game_wallet_ledger WHERE round_id=?)").bind(nowIso,crypto.randomUUID(),gameRoundId,gameRoundId)
    ];
    await this.dbx().batch(statements);
    const check=await this.dbx().prepare("SELECT status FROM crash_rocket_bets WHERE id=?").bind(metaId).first<{status:string}>();
    const ledger=await this.dbx().prepare("SELECT id FROM game_wallet_ledger WHERE idempotency_key=?").bind(debitKey).first<{id:string}>();
    if(!check||!ledger){
      const latest=await this.dbx().prepare("SELECT balance FROM user_wallets WHERE user_id=?").bind(userId).first<{balance:number}>();
      return {error:!latest||latest.balance<wallet.balance?"insufficient_balance":"bet_not_committed"};
    }
    await this.broadcastPlayers(r.id);
    return {ok:true,betId,roundNo:r.roundNo,slot,balance:wallet.balance-stake};
  }
  private async cash(userId:string,msg:any,forcedMultiplierBp?:number){
    const r=await this.current();if(!r||r.phase!=="running"||!r.launchedAt)return {error:"round_not_running"};
    const now=Date.now(),slot=Number(msg.slot),reqKey=String(msg.idempotencyKey??"");
    if(![1,2].includes(slot)||!/^[A-Za-z0-9._:-]{8,128}$/.test(reqKey))return {error:"invalid_cashout"};
    const db=this.dbx();
    const bet=await db.prepare("SELECT id,game_round_id AS gameRoundId,game_bet_id AS gameBetId,stake,status,cashout_multiplier_bp AS cashoutMultiplierBp,payout FROM crash_rocket_bets WHERE round_id=? AND user_id=? AND slot=?").bind(r.id,userId,slot).first<any>();
    if(!bet)return {error:"bet_not_found"};
    if(bet.status==="cashed")return {ok:true,reused:true,slot,payout:bet.payout,cashoutMultiplierBp:bet.cashoutMultiplierBp};
    if(bet.status!=="active")return {error:"already_settled"};
    const crashAt=r.launchedAt+Math.ceil(Math.log(r.crashMultiplierBp/10000)/GROWTH);
    const cashoutAt=forcedMultiplierBp?r.launchedAt+Math.ceil(Math.log(forcedMultiplierBp/10000)/GROWTH):now;
    if((!forcedMultiplierBp&&now>=crashAt)||cashoutAt>=crashAt)return {error:"too_late"};
    const multiplierBp=forcedMultiplierBp??multBp(now,r.launchedAt);
    if(multiplierBp>=r.crashMultiplierBp)return {error:"too_late"};
    const payout=Math.floor(bet.stake*multiplierBp/10000),stamp=new Date(now).toISOString(),ledgerKey="crash-rocket-payout:"+bet.id;
    const wallet=await db.prepare("SELECT balance FROM user_wallets WHERE user_id=?").bind(userId).first();
    if(!wallet)return {error:"wallet_unavailable"};
    await db.batch([
      db.prepare("UPDATE crash_rocket_bets SET status='cashed',cashout_multiplier_bp=?,payout=?,cashout_at=?,settled_at=? WHERE id=? AND status='active' AND EXISTS(SELECT 1 FROM crash_rocket_rounds WHERE id=? AND phase='running')").bind(multiplierBp,payout,cashoutAt,stamp,bet.id,r.id),
      db.prepare("UPDATE game_bets SET status='settled',payout=?,settled_at=? WHERE id=? AND status='accepted' AND changes()=1").bind(payout,stamp,bet.gameBetId),
      db.prepare("UPDATE game_rounds SET status='settled',total_payout=?,result_json=?,settled_at=?,settlement_id=? WHERE id=? AND status='open' AND changes()=1").bind(payout,JSON.stringify({outcome:'cashed',stake:bet.stake,payout,cashoutMultiplierBp:multiplierBp,cashoutAt,roundNo:r.roundNo}),stamp,crypto.randomUUID(),bet.gameRoundId),
      db.prepare("UPDATE user_wallets SET balance=balance+?,updated_at=? WHERE user_id=? AND changes()=1").bind(payout,stamp,userId),
      db.prepare("INSERT INTO game_wallet_ledger(id,game_id,round_id,bet_id,user_id,entry_type,amount,balance_after,idempotency_key,created_at) SELECT ?,?,?,?,?, 'payout_credit',?,balance,?,? FROM user_wallets WHERE user_id=? AND changes()=1 AND NOT EXISTS(SELECT 1 FROM game_wallet_ledger WHERE idempotency_key=?)").bind(crypto.randomUUID(),GAME_ID,bet.gameRoundId,bet.gameBetId,userId,payout,ledgerKey,stamp,userId,ledgerKey)
    ]);
    const settled=await db.prepare("SELECT status,cashout_multiplier_bp AS bp,payout FROM crash_rocket_bets WHERE id=?").bind(bet.id).first<any>();
    if(settled?.status!=="cashed")return {error:"already_settled"};
    const result={ok:true,slot,payout:settled.payout,cashoutMultiplierBp:settled.bp,balance:(await db.prepare("SELECT balance FROM user_wallets WHERE user_id=?").bind(userId).first<any>())?.balance};
    await this.broadcastPlayers(r.id);
    return result;
  }
  private async message(ws:WebSocket,userId:string,m:any){
    if(m?.t==="sync")return this.state(ws);
    if(m?.t==="bet"){const out=await this.bet(userId,m);safeSend(ws,"betResult",out);return;}
    if(m?.t==="cashout"){const out=await this.cash(userId,m);safeSend(ws,"cashoutResult",out);return;}
    if(m?.t==="auto"){const b=await this.dbx().prepare("SELECT slot,auto_cashout_bp AS bp FROM crash_rocket_bets WHERE round_id=(SELECT id FROM crash_rocket_rounds WHERE phase='running' ORDER BY round_no DESC LIMIT 1) AND user_id=? AND status='active'").bind(userId).all<any>();for(const x of b.results??[]){const r=await this.current();if(r?.launchedAt&&multBp(Date.now(),r.launchedAt)>=x.bp){const out=await this.cash(userId,{slot:x.slot,idempotencyKey:crypto.randomUUID()});safeSend(ws,"cashoutResult",out);}}}
  }
  async fetch(request:Request):Promise<Response>{
    const u=new URL(request.url);if(u.pathname!=="/connect"||request.headers.get("Upgrade")?.toLowerCase()!=="websocket")return fail(404,"not_found");
    const userId=request.headers.get("x-hl-user-id")??"",sessionId=request.headers.get("x-hl-game-session-id")??"";
    if(!userId||!sessionId)return fail(401,"unauthorized");
    const pair=new WebSocketPair(),client=pair[0],server=pair[1];server.accept();this.sockets.add(server);
    server.addEventListener("close",()=>this.sockets.delete(server));server.addEventListener("error",()=>this.sockets.delete(server));
    server.addEventListener("message",ev=>{this.queue=this.queue.then(async()=>{try{const m=JSON.parse(String(ev.data));await this.message(server,userId,m);}catch(e){safeSend(server,"error",{error:e instanceof Error?e.message:"server_error"});}});});
    await this.state(server);return new Response(null,{status:101,webSocket:client,headers:{"Sec-WebSocket-Protocol":"happy-live-game"}});
  }
  async alarm():Promise<void>{
    this.queue=this.queue.then(async()=>{
      const r=await this.current();if(!r)return;
      if(r.phase==="betting"&&Date.now()>=r.bettingEndsAt){await this.startRun(r);return;}
      if(r.phase==="running"&&r.launchedAt){
        const now=Date.now(),at=r.launchedAt+Math.ceil(Math.log(r.crashMultiplierBp/10000)/GROWTH);
        const autos=await this.dbx().prepare("SELECT user_id AS userId,slot,id FROM crash_rocket_bets WHERE round_id=? AND status='active' AND auto_cashout_bp IS NOT NULL").bind(r.id).all<{userId:string;slot:number;id:string}>();
        for(const b of autos.results??[]){const row=await this.dbx().prepare("SELECT auto_cashout_bp AS bp FROM crash_rocket_bets WHERE id=? AND status='active'").bind(b.id).first<{bp:number}>();if(row){const targetAt=r.launchedAt+Math.ceil(Math.log(row.bp/10000)/GROWTH);if(now>=targetAt&&targetAt<at){await this.cash(b.userId,{slot:b.slot,idempotencyKey:"auto:"+b.id},row.bp);}}}
        if(now>=at){await this.crash(r);return;}
        const still=await this.current();if(still?.phase==="running")await this.scheduleRunningAlarm(still);return;
      }
      if(r.phase==="crashed"){await this.dbx().prepare("UPDATE crash_rocket_rounds SET phase='settled' WHERE id=? AND phase='crashed'").bind(r.id).run();await this.makeRound(Date.now());await this.state();}
    });await this.queue;
  }}
