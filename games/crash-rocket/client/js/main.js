import { API_BASE, HEALTH_URL, WS_URL, GAME_ID, CONNECT_TIMEOUT_MS, BOT_COUNT } from "./constants.js";
import { state, resetConnection } from "./state.js";
import { $, fmt, makeKey, request, withTimeout } from "./utils.js";
import { note, setLoading, loadingError, finishLoading, renderHistory, renderPlayers, updateWallet, renderBet, resetSlot } from "./ui.js";
import { drawFlight, startFlightTicker, stopFlightTicker, renderPhase, explode } from "./game.js";
import { clickSound, toggleMute, unlockAudio, startBgm, playCoinSound, playCoinArrival } from "./audio.js";
let connectTimer=0, reconnectDelay=1200, started=false;
const popupStage=document.getElementById("flight");if(popupStage)popupStage.id="crash-stage";
function installBetPresentation(){
 const stage=document.getElementById("crash-stage");if(!stage)return;
 if(!document.getElementById("centerPopup")){const p=document.createElement("div");p.id="centerPopup";p.setAttribute("role","status");p.setAttribute("aria-live","polite");stage.appendChild(p)}
 const wallet=document.querySelector(".wallet"),balance=document.getElementById("balance");
 if(wallet&&balance&&!document.getElementById("walletBalance")){const w=document.createElement("span");w.id="walletBalance";w.style.display="inline-flex";balance.parentNode.insertBefore(w,balance);w.appendChild(balance)}
 if(document.getElementById("crashBetStyle"))return;
 const s=document.createElement("style");s.id="crashBetStyle";s.textContent=`
 #crash-stage{position:relative}#centerPopup{position:absolute;z-index:25;left:50%;top:50%;transform:translate(-50%,-50%) scale(.96);min-width:min(78%,270px);max-width:90%;padding:15px 20px;border:1px solid #8bd6ff;border-radius:17px;background:linear-gradient(145deg,#0c2a4cf7,#041125f7);box-shadow:0 12px 38px #0009,0 0 22px #48baff55;color:white;text-align:center;font-weight:900;font-size:14px;opacity:0;visibility:hidden;transition:.18s;pointer-events:none;direction:rtl}
 #centerPopup.show{opacity:1;visibility:visible;transform:translate(-50%,-50%) scale(1)}.popup-check{display:inline-grid;place-items:center;width:25px;height:25px;margin-inline-start:8px;border-radius:50%;background:#20c875;color:white;font-size:17px;vertical-align:middle}
 .slot.bet-accepted{border-color:#ffd36b;box-shadow:inset 0 0 0 1px #ffe6a2,0 0 12px #ffca4d99,0 0 25px #ffbf3e55}.slot .bet.bet-locked{display:block!important;background:linear-gradient(#ffc56a,#e77b19 55%,#a9430a)!important;border-color:#ffe0a1!important;color:#402000!important}
 .slot .amount button:disabled{opacity:.35;filter:grayscale(1);cursor:not-allowed}.slot-state,#notice{display:none!important}
 .coin-flight{position:fixed;z-index:60;width:19px;height:19px;border-radius:50%;border:2px solid #fff0a1;background:radial-gradient(circle at 32% 25%,#fff8b6 0 12%,#ffd54e 38%,#e18a08 78%,#9d5100);box-shadow:0 0 9px #ffcf45;pointer-events:none}
 `;document.head.appendChild(s);document.querySelectorAll(".slot-state").forEach(e=>e.textContent="");
}
let popupTimer=0;
function showPopup(message,kind="info",duration=1800){installBetPresentation();const p=document.getElementById("centerPopup");if(!p)return;clearTimeout(popupTimer);p.innerHTML=(kind==="success"?'<span class="popup-check">✓</span>':"")+String(message||"");p.classList.add("show");popupTimer=setTimeout(()=>p.classList.remove("show"),duration)}
function setSlotAccepted(slot,accepted){const box=document.querySelector('.slot[data-slot="'+slot+'"]'),bet=document.getElementById("bet"+slot);if(!box||!bet)return;box.classList.toggle("bet-accepted",accepted);bet.classList.toggle("bet-locked",accepted);bet.disabled=accepted;bet.hidden=false;bet.textContent=accepted?"تم الرهان بالفعل":"ضع الرهان";box.querySelectorAll(".amount button").forEach(b=>b.disabled=accepted)}
function animateWalletCredit(from,to,rect){const start=Number(from)||0,target=Number(to)||0,delta=target-start,wallet=document.getElementById("walletBalance")||document.querySelector(".wallet");if(!wallet||delta<=0){updateWallet(target);return}const b=wallet.getBoundingClientRect();if(!rect?.width||!b.width){updateWallet(target);return}let done=0;wallet.style.filter="drop-shadow(0 0 7px #ffd45a)";for(let i=0;i<10;i++){const c=document.createElement("div");c.className="coin-flight";document.body.appendChild(c);const x=rect.left+rect.width/2,y=rect.top+rect.height/2,tx=b.left+b.width/2,ty=b.top+b.height/2;c.style.left=x+"px";c.style.top=y+"px";const mx=(x+tx)/2+(Math.random()-.5)*80,my=Math.min(y,ty)-65-Math.random()*45;c.animate([{transform:"translate(0,0) scale(.6)",opacity:0},{transform:"translate("+(mx-x)+"px,"+(my-y)+"px) scale(1.1) rotate(180deg)",opacity:1,offset:.5},{transform:"translate("+(tx-x)+"px,"+(ty-y)+"px) scale(.4) rotate(420deg)",opacity:0}],{duration:700,delay:i*55,easing:"ease-out",fill:"forwards"}).onfinish=()=>{c.remove();done++;updateWallet(Math.round(start+delta*done/10));playCoinArrival();if(done===10)wallet.style.filter=""}}}
installBetPresentation();

const checks=["فحص الخادم","التحقق من الجلسة","قراءة المحفظة","بيانات اللاعب","حالة الجولة","جاهزية الرهان"];
async function ensureGsap(){if(window.gsap)return;await new Promise(resolve=>{const script=document.createElement("script");script.src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js";script.onload=resolve;script.onerror=resolve;document.head.appendChild(script);setTimeout(resolve,1300)})}
function progress(index){setLoading(Math.round((index/checks.length)*100),checks[Math.min(index,5)]||"اكتملت الفحوص")}
function botsForRound(roundNo){
 const names=["أبو خالد اليافعي","سارة","فيصل اليافعي","نورة","عبدالله اليافعي","ريم","ماجد","لولو","أبو سعد","دانة","أبو يافع","طاهر اليافعي"];
 // A round-based seed keeps the same names, avatars, stakes and behavior on every player's device.
 let seed=(Math.imul(Number(roundNo)||1,2654435761)>>>0)||1;
 const rand=()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed/4294967296};
 const shuffle=list=>{const copy=[...list];for(let i=copy.length-1;i>0;i--){const j=Math.floor(rand()*(i+1));[copy[i],copy[j]]=[copy[j],copy[i]]}return copy};
 const selected=shuffle(names.filter(name=>name!=="طاهر اليافعي")).slice(0,Math.max(0,BOT_COUNT-1));
 selected.push("طاهر اليافعي");
 const roster=shuffle(selected);
 const palette=["#f4a261","#73c8a9","#8b9cf6","#e58ab4","#56b9d8","#d7aa57","#a78bfa","#e58c70"];
 return roster.map((name,i)=>{
  const behavior=rand();
  const cashoutAt=behavior<.34?1.15+rand()*.35:behavior<.68?1.8+rand()*.55:behavior<.88?2.7+rand()*.8:Number.POSITIVE_INFINITY;
  const stakes=[48,95,160,225,315,480,725,940,1327,1580,2100];
  return {name,stake:stakes[Math.floor(rand()*stakes.length)],cashoutAt,cashed:false,multiplierBp:0,avatarColor:palette[i%palette.length],avatarInitial:name.trim().charAt(0)};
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
  progress(6);finishLoading();state.ready=true;showPopup("متصل بالخادم — الرصيد جاهز");startBgm();maybeAutoBet();
 }catch(error){
  if(generation!==state.generation)return;
  console.warn("[Crash Rocket readiness]",error);
  loadingError(Date.now()>=deadline?"الخادم لم يستجب خلال 5 ثوانٍ":"تعذر إكمال فحوص اللعبة");
  showPopup("تعذر تجهيز اللعبة. حاول مرة ثانية.");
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
   }else if(message.t==="betResult"){
    const slot=Number(data.slot)||1;renderBet(slot,data);$("state"+slot).textContent="";
    if(data.ok){setSlotAccepted(slot,true);showPopup("لقد تم قبول رهانك","success",1500);if(data.balance!=null)updateWallet(data.balance);else request(API_BASE+"/wallet",state.token).then(w=>updateWallet(w.balance)).catch(()=>{})}
    else showPopup(data.error==="insufficient_balance"?"الرصيد غير كافٍ":data.error==="betting_closed"?"انتهى وقت الرهان":"تعذر قبول الرهان","error");
   }else if(message.t==="cashoutResult"){
    if(data.ok){const slot=Number(data.slot)||1,button=document.getElementById("cash"+slot),rect=button.getBoundingClientRect(),old=state.balance;resetSlot(slot,"");setSlotAccepted(slot,false);showPopup("تم السحب بنجاح","success",1200);request(API_BASE+"/wallet",state.token).then(w=>animateWalletCredit(old,w.balance,rect)).catch(()=>animateWalletCredit(old,old+Number(data.payout||0),rect))}
    else showPopup("تعذر تنفيذ السحب","error");
   }else if(message.t==="crash"){
    state.phase="crashed";stopFlightTicker();explode();$("mood").textContent="ROCKET EXPLODED";$("multiplier").textContent=(data.crashMultiplierBp/10000).toFixed(2)+"x";$("phase").textContent="انتهت الجولة";renderPlayers(state.round?.players||[],state.bots);
    for(const slot of [1,2])if(state.bets[slot]?.active){resetSlot(slot,"");setSlotAccepted(slot,false);}showPopup("انفجر الصاروخ — انتهت الجولة","error",1800);
   }else if(message.t==="error"){showPopup("تعذر تنفيذ العملية الآن. حاول مجدداً")}
  };
  socket.onerror=()=>{if(!settled)finish(Error("socket_error"))};
  socket.onclose=()=>{if(!settled)finish(Error("socket_closed"));if(state.token&&state.ready){state.ready=false;showPopup("انقطع الاتصال — جارٍ إعادة الاتصال");setTimeout(()=>{if(state.token)connect(false)},reconnectDelay);reconnectDelay=Math.min(8000,reconnectDelay*1.6)}};
 });
}
function applyState(data){
 const oldId=state.round?.id;state.round=data.round;state.phase=data.round.phase;state.serverOffset=(data.round.serverNow||Date.now())-Date.now();
 state.history=data.history||[];renderHistory(state.history);
 if(oldId!==data.round.id){state.bets={1:null,2:null};state.autoSent={1:"",2:""};for(const slot of [1,2]){resetSlot(slot);setSlotAccepted(slot,false);}state.bots=botsForRound(data.round.roundNo)}
 state.round.players=data.players||[];renderPlayers(state.round.players,state.bots);
 startFlightTicker();maybeAutoBet();
}
function send(type,data){if(state.socket?.readyState===WebSocket.OPEN)state.socket.send(JSON.stringify({t:type,...data}));else showPopup("الاتصال بالخادم غير متاح")}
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
$("refresh").addEventListener("click",()=>{clickSound();request(API_BASE+"/wallet",state.token).then(w=>updateWallet(w.balance)).catch(()=>showPopup("تعذر تحديث الرصيد"))});
for(const slot of [1,2]){
 $("bet"+slot).addEventListener("click",()=>{unlockAudio();if(state.bets[slot]?.active)return;playCoinSound();const stake=Number($("amount"+slot).value),auto=Number($("auto"+slot).value);if(!Number.isSafeInteger(stake)||stake<1){showPopup("أدخل مبلغاً صحيحاً","error");return}send("bet",{slot,stake,autoCashoutBp:Number.isFinite(auto)&&auto>=1.01?Math.round(auto*10000):null,idempotencyKey:makeKey()})});
 $("cash"+slot).addEventListener("click",()=>{unlockAudio();playCoinSound();send("cashout",{slot,idempotencyKey:makeKey()})});
}
window.addEventListener("rocket:auto-cashout",e=>send("cashout",{slot:e.detail.slot,idempotencyKey:makeKey()}));
window.addEventListener("rocket:multiplier",e=>updateBots(e.detail.multiplier));
document.querySelectorAll(".amount button").forEach(button=>button.addEventListener("click",()=>{clickSound();const input=button.parentElement.querySelector("input");input.value=Math.max(1,Number(input.value||1)+Number(button.dataset.step)*100)}));
$("mute").addEventListener("click",()=>{const muted=toggleMute();$("mute").textContent=muted?"♪̸":"♫";$("mute").setAttribute("aria-pressed",String(muted));showPopup(muted?"تم كتم الصوت":"تم تشغيل الصوت","info",900)});
$("settings").onclick=$("help").onclick=()=>{$("modal").hidden=false};
$("close").onclick=$("done").onclick=()=>{$("modal").hidden=true};
document.addEventListener("pointerdown",unlockAudio,{once:true});
window.addEventListener("message",event=>{if(event.source===parent&&event.origin===location.origin&&event.data?.type==="happy-live-game-session-error")loadingError("تعذر استلام الجلسة — حاول مرة ثانية")});
await ensureGsap();
window.addEventListener("message",receiveSession);
showPopup("بانتظار جلسة Happy Live…");parent.postMessage({type:"happy-live-game-ready"},location.origin);
setTimeout(()=>{if(!started){loadingError("بانتظار جلسة Happy Live…");}},CONNECT_TIMEOUT_MS);
