import { $, fmt, esc } from "./utils.js";
import { state } from "./state.js";
export function note(message){$("notice").textContent=message}
export function setLoading(percent,status){
 const fill=$("loadingFill");if(!fill)return;
 const p=Math.max(0,Math.min(100,Math.round(percent)));
 fill.style.width=p+"%";$("loadingPercent").textContent=p+"%";$("loadingStatus").textContent=status;
 fill.classList.toggle("complete",p===100);
}
export function loadingError(message){
 $("loadingStatus").textContent=message;$("retry").hidden=false;
}
export function finishLoading(){setLoading(100,"اكتملت الفحوص — أهلاً بك");$("loadingGate").hidden=true}
export function renderHistory(rows){
 const items=$("history").querySelectorAll("b"),values=(rows||[]).slice(0,items.length);
 items.forEach((el,i)=>{const row=values[i];el.textContent=row?(Number(row.crashMultiplierBp)/10000).toFixed(2)+"x":"—";el.style.color=row&&row.crashMultiplierBp>=20000?"#65ef9a":"#ffd37a"});
}
export function renderPlayers(rows,bots=[]){
 const all=[...(rows||[]).map(p=>({...p,isBot:false})),...bots.map(p=>({...p,isBot:true}))].slice(0,16);
 $("playerCount").textContent=all.length;
 $("playerList").innerHTML=all.map(p=>{
  const name=p.isBot?p.name:(p.displayName||p.userCode||"لاعب");
  const avatar=p.isBot
   ? '<img src="'+esc(p.avatarUrl||"")+'" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display=\'none\';this.parentElement.textContent=\''+esc(p.avatarInitial||name.trim().charAt(0)||"؟")+'\'">'
   : (p.avatarKey&&/^https:\/\//i.test(p.avatarKey)?'<img src="'+esc(p.avatarKey)+'" alt="">':esc((name.trim()[0]||"؟").toUpperCase()));
  const status=p.status==="cashed"||p.cashed;
  const cash=status?'<span class="player-cash">'+(Number(p.cashoutMultiplierBp||p.multiplierBp||0)/10000).toFixed(2)+'x ✓</span>':(p.isBot&&state.phase==="crashed"?'<span class="player-cash player-lost">لم يسحب</span>':"");
  return '<div class="player'+(p.isBot?" is-bot":"")+'"><span class="avatar">'+avatar+'</span><span class="player-name">'+esc(name)+(p.isBot?'<span class="player-bot-tag" title="حساب آلي" aria-label="حساب آلي">🤖</span>':"")+'</span><span class="player-stake">'+fmt(p.stake)+' 🪙</span>'+cash+'</div>';
 }).join("");
}
export function updateWallet(value){state.balance=Number(value)||0;$("balance").textContent=fmt(state.balance)}
export function renderBet(slot,data){
 const label=$("state"+slot);
 if(data.error){label.textContent=data.error==="insufficient_balance"?"الرصيد غير كافٍ":data.error==="betting_closed"?"انتهى وقت الرهان":"تعذر قبول الرهان";return}
 if(data.ok){
  const auto=Number($("auto"+slot).value);
  state.bets[slot]={active:true,betId:data.betId,autoBp:Number.isFinite(auto)&&auto>=1.01?Math.round(auto*10000):null};
  state.autoSent[slot]=state.round?.id||"";
  label.textContent="تم قبول الرهان ✓";$("bet"+slot).hidden=true;$("cash"+slot).hidden=false;
  if(data.balance!=null)updateWallet(data.balance);
 }
}
export function resetSlot(slot,message="جاهز للرهان"){
 state.bets[slot]=null;state.autoSent[slot]="";$("state"+slot).textContent=message;
 $("cash"+slot).hidden=true;$("bet"+slot).hidden=false;
}
