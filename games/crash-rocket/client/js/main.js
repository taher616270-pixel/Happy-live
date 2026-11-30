import { API_BASE, HEALTH_URL, WS_URL, GAME_ID, CONNECT_TIMEOUT_MS, BOT_COUNT } from "./constants.js";
import { state, resetConnection } from "./state.js";
import { $, fmt, makeKey, request, withTimeout } from "./utils.js";
import { note, setLoading, loadingError, finishLoading, renderHistory, renderPlayers, updateWallet, renderBet, resetSlot } from "./ui.js";
import { drawFlight, startFlightTicker, stopFlightTicker, renderPhase, explode } from "./game.js";
import { clickSound, cashoutSound, toggleMute, unlockAudio, startBgm } from "./audio.js";
let connectTimer=0, reconnectDelay=1200, started=false;
const checks=["فحص الخادم","التحقق من الجلسة","قراءة المحفظة","بيانات اللاعب","حالة الجولة","جاهزية الرهان"];
async function ensureGsap(){if(window.gsap)return;await new Promise(resolve=>{const script=document.createElement("script");script.src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js";script.onload=resolve;script.onerror=resolve;document.head.appendChild(script);setTimeout(resolve,1300)})}
function progress(index){setLoading(Math.round((index/checks.length)*100),checks[Math.min(index,5)]||"اكتملت الفحوص")}
function botsForRound(roundNo){
 const names=["عبدالله اليافعي","أحمد اليافعي","محمد اليافعي","خالد اليافعي","فيصل اليافعي","ماجد اليافعي","سالم اليافعي","ناصر اليافعي","ياسر اليافعي","علي اليافعي","حسين اليافعي","إبراهيم اليافعي","فهد اليافعي","راشد اليافعي","سعيد اليافعي","عمر اليافعي","بدر اليافعي","تركي اليافعي","وليد اليافعي","منصور اليافعي","أبو خالد اليافعي","أبو محمد اليافعي","أبو فهد اليافعي","أبو سعد اليافعي","أبو يافع","سارة","نورة","ريم","دانة","لولو","طاهر اليافعي"];
 // A round-based seed keeps the same names, avatars, stakes and behavior on every player's device.
 let seed=(Math.imul(Number(roundNo)||1,2654435761)>>>0)||1;
 const rand=()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed/4294967296};
 const shuffle=list=>{const copy=[...list];for(let i=copy.length-1;i>0;i--){const j=Math.floor(rand()*(i+1));[copy[i],copy[j]]=[copy[j],copy[i]]}return copy};
 const selected=shuffle(names).slice(0,Math.max(0,BOT_COUNT));
 const roster=shuffle(selected);
 const palette=["#f4a261","#73c8a9","#8b9cf6","#e58ab4","#56b9d8","#d7aa57","#a78bfa","#e58c70"];
 const femaleNames=new Set(["سارة","نورة","ريم","دانة","لولو"]);
 const portraitFor=name=>{
  let hash=0;for(const ch of name)hash=(Math.imul(hash,31)+ch.charCodeAt(0))>>>0;
  const gender=femaleNames.has(name)?"women":"men";
  const photoId=(hash%90)+1;
  return "https://randomuser.me/api/portraits/"+gender+"/"+photoId+".jpg";
 };
 return roster.map((name,i)=>{
  const behavior=rand();
  const cashoutAt=behavior<.34?1.15+rand()*.35:behavior<.68?1.8+rand()*.55:behavior<.88?2.7+rand()*.8:Number.POSITIVE_INFINITY;
  const stakes=[48,95,160,225,315,480,725,940,1327,1580,2100];
  return {name,stake:stakes[Math.floor(rand()*stakes.length)],cashoutAt,cashed:false,multiplierBp:0,avatarColor:palette[i%palette.length],avatarInitial:name.trim().charAt(0),avatarUrl:portraitFor(name)};
 });
}
function updateBots(multiplier){
 let changed=false;
 for(const bot of state.bots){if(!bot.cashed&&multiplier>=bot.cashoutAt){bot.cashed=true;bot.multiplierBp=Math.round(bot.cashoutAt*10000);changed=true}}
 if(changed)renderPlayers(state.round?.players||[],state.bots);
}
async function checkGate(generation){
 const deadline=Date.now()+CONNECT_TIMEOUT_MS;
 const remaining=()=>Math.max(100,deadline-Date.now());
 try{
  progress(0);
  const health=await withTimeout(request(HEALTH_URL,"", {timeout:remaining()}),remaining());
  if(!health.ok)throw Error("health_unavailable");progress(1);
  const [session,wallet,profile]=await Promise.all([
   withTimeout(request(API_BASE+"/session",state.token,{timeout:remaining()}),remaining()),
   withTimeout(request(API_BASE+"/wallet",state.token,{timeout:remaining()}),remaining()),
   withTimeout(request(API_BASE+"/profile",state.token,{timeout:remaining()}),remaining())
  ]);
  if(generation!==state.generation)return;
  if(session.game?.id!==GAME_ID)throw Error("wrong_game_session");progress(2);
  updateWallet(wallet.balance);progress(3);
  state.player=profile.player||profile.profile||null;
  if(!state.player)throw Error("player_profile_unavailable");progress(4);
  await openSocket(generation,remaining());
  if(generation!==state.generation)return;
  if(!state.round||!["betting","running","crashed","settled"].includes(state.phase))throw Error("round_state_unavailable");
  progress(5);
  if(!state.round.id||!Number.isFinite(Number(state.round.bettingEndsAt))||typeof state.round.bettingAvailable!=="boolean")throw Error("bet_readiness_unavailable");
  progress(6);finishLoading();state.ready=true;note("متصل بالخادم — الرصيد جاهز");startBgm();maybeAutoBet();
 }catch(error){
  if(generation!==state.generation)return;
  console.warn("[Crash Rocket readiness]",error);
  loadingError(Date.now()>=deadline?"الخادم لم يستجب خلال 5 ثوانٍ":"تعذر إكمال فحوص اللعبة");
  note("تعذر تجهيز اللعبة. حاول مرة ثانية.");
 }
}
function openSocket(generation,timeout){
 return new Promise((resolve,reject)=>{
  const socket=new WebSocket(WS_URL,["happy-live-game","session."+state.token]);state.socket=socket;
  let settled=false;const finish=(err)=>{if(settled)return;settled=true;clearTimeout(connectTimer);err?reject(err):resolve()};
  connectTimer=setTimeout(()=>{try{socket.close()}catch{}finish(Error("round_timeout"))},Math.max(100,timeout));
  socket.onopen=()=>{if(generation!==state.generation)return;socket.send(JSON.stringify({t:"sync"}))};
  socket.onmessage=event=>{
   if(generation!==state.generation)return;
   let message;try{message=JSON.parse(event.data)}catch{return}
   const data=message.data||{};
   if(message.t==="state"){
    applyState(data);if(!settled)finish();
   }else if(message.t==="launch"){
    state.phase="running";state.round={...state.round,...data,phase:"running"};state.round.launchedAt=data.launchedAt;startFlightTicker();maybeAutoBet(); 
   }else if(message.t==="players"){
    if(state.round)state.round.players=Array.isArray(data)?data:[];renderPlayers(state.round?.players||[],state.bots);
   }else if(message.t==="betResult"){
    renderBet(data.slot||1,data);if(data.ok&&data.balance!=null)updateWallet(data.balance);
   }else if(message.t==="cashoutResult"){
    if(data.ok){const slot=data.slot||1;$("state"+slot).textContent="سحب "+fmt(data.payout)+" عند "+(data.cashoutMultiplierBp/10000).toFixed(2)+"x ✓";resetSlot(slot,"تم السحب");cashoutSound();if(data.balance!=null)updateWallet(data.balance)}
   }else if(message.t==="crash"){
    state.phase="crashed";stopFlightTicker();explode();$("mood").textContent="ROCKET EXPLODED";$("multiplier").textContent=(data.crashMultiplierBp/10000).toFixed(2)+"x";$("phase").textContent="انتهت الجولة";renderPlayers(state.round?.players||[],state.bots);
    for(const slot of [1,2])if(state.bets[slot]?.active)resetSlot(slot,"لم يتم السحب");
   }else if(message.t==="error"){note("تعذر تنفيذ العملية الآن. حاول مجدداً")}
  };
  socket.onerror=()=>{if(!settled)finish(Error("socket_error"))};
  socket.onclose=()=>{if(!settled)finish(Error("socket_closed"));if(state.token&&state.ready){state.ready=false;note("انقطع الاتصال — جارٍ إعادة الاتصال");setTimeout(()=>{if(state.token)connect(false)},reconnectDelay);reconnectDelay=Math.min(8000,reconnectDelay*1.6)}};
 });
}
function applyState(data){
 const oldId=state.round?.id;state.round=data.round;state.phase=data.round.phase;state.serverOffset=(data.round.serverNow||Date.now())-Date.now();
 state.history=data.history||[];renderHistory(state.history);
 if(oldId!==data.round.id){state.bets={1:null,2:null};state.autoSent={1:"",2:""};for(const slot of [1,2])resetSlot(slot);state.bots=botsForRound(data.round.roundNo)}
 state.round.players=data.players||[];renderPlayers(state.round.players,state.bots);
 startFlightTicker();maybeAutoBet();
}
function send(type,data){if(state.socket?.readyState===WebSocket.OPEN)state.socket.send(JSON.stringify({t:type,...data}));else note("الاتصال بالخادم غير متاح")}
function maybeAutoBet(){
 if(!state.ready||state.phase!=="betting"||!state.round?.id)return;
 for(const slot of [1,2]){
  if(!$("autobet"+slot).checked||state.bets[slot]?.active||state.autoSent[slot]===state.round.id)continue;
  const stake=Number($("amount"+slot).value),auto=Number($("auto"+slot).value);
  if(!Number.isSafeInteger(stake)||stake<1)continue;
  state.autoSent[slot]=state.round.id;
  send("bet",{slot,stake,autoCashoutBp:Number.isFinite(auto)&&auto>=1.01?Math.round(auto*10000):null,idempotencyKey:makeKey()});
 }
}
function connect(showGate=true){
 const generation=resetConnection();if(showGate){$("loadingGate").hidden=false;$("retry").hidden=true;setLoading(0,"إعادة فحص الاتصال…")}
 checkGate(generation);
}
function receiveSession(event){
 if(event.source!==parent||event.origin!==location.origin||event.data?.type!=="happy-live-game-session"||typeof event.data.sessionToken!=="string"||!event.data.sessionToken)return;
 if(state.token===event.data.sessionToken&&state.ready)return;
 state.token=event.data.sessionToken;parent.postMessage({type:"happy-live-game-session-received"},location.origin);
 if(!started){started=true;connect(true)}
}
$("retry").addEventListener("click",()=>{clickSound();if(!state.token){parent.postMessage({type:"happy-live-game-session-retry"},location.origin);return}connect(true)});
$("refresh").addEventListener("click",()=>{clickSound();request(API_BASE+"/wallet",state.token).then(w=>updateWallet(w.balance)).catch(()=>note("تعذر تحديث الرصيد"))});
for(const slot of [1,2]){
 $("bet"+slot).addEventListener("click",()=>{unlockAudio();clickSound();const stake=Number($("amount"+slot).value),auto=Number($("auto"+slot).value);if(!Number.isSafeInteger(stake)||stake<1){$("state"+slot).textContent="أدخل مبلغاً صحيحاً";return}send("bet",{slot,stake,autoCashoutBp:Number.isFinite(auto)&&auto>=1.01?Math.round(auto*10000):null,idempotencyKey:makeKey()})});
 $("cash"+slot).addEventListener("click",()=>{unlockAudio();send("cashout",{slot,idempotencyKey:makeKey()})});
}
window.addEventListener("rocket:auto-cashout",e=>send("cashout",{slot:e.detail.slot,idempotencyKey:makeKey()}));
window.addEventListener("rocket:multiplier",e=>updateBots(e.detail.multiplier));
document.querySelectorAll(".amount button").forEach(button=>button.addEventListener("click",()=>{clickSound();const input=button.parentElement.querySelector("input");input.value=Math.max(1,Number(input.value||1)+Number(button.dataset.step)*100)}));
$("mute").addEventListener("click",()=>{const muted=toggleMute();$("mute").textContent=muted?"♪̸":"♫";$("mute").setAttribute("aria-pressed",String(muted))});
$("settings").onclick=$("help").onclick=()=>{$("modal").hidden=false};
$("close").onclick=$("done").onclick=()=>{$("modal").hidden=true};
document.addEventListener("pointerdown",unlockAudio,{once:true});
window.addEventListener("message",event=>{if(event.source===parent&&event.origin===location.origin&&event.data?.type==="happy-live-game-session-error")loadingError("تعذر استلام الجلسة — حاول مرة ثانية")});
await ensureGsap();
window.addEventListener("message",receiveSession);
note("بانتظار جلسة Happy Live…");parent.postMessage({type:"happy-live-game-ready"},location.origin);
setTimeout(()=>{if(!started){loadingError("بانتظار جلسة Happy Live…");}},CONNECT_TIMEOUT_MS);
