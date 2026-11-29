import { $, fmt } from "./utils.js";
import { state } from "./state.js";
import { crashSound } from "./audio.js";
function pointAt(t){const p0={x:26,y:390},p1={x:48,y:365},p2={x:115,y:360},p3={x:330,y:42},u=Math.max(0,Math.min(1,t)),v=1-u;return{x:v*v*v*p0.x+3*v*v*u*p1.x+3*v*u*u*p2.x+u*u*u*p3.x,y:v*v*v*p0.y+3*v*v*u*p1.y+3*v*u*u*p2.y+u*u*u*p3.y}}
function angleAt(t){const a=pointAt(Math.max(0,t-.006)),b=pointAt(Math.min(1,t+.006));return Math.atan2(b.y-a.y,b.x-a.x)*180/Math.PI+90}
function wind(p,m){
 const g=$("windFx");g.replaceChildren();const ns="http://www.w3.org/2000/svg",add=(d,c,w,o)=>{const e=document.createElementNS(ns,"path");e.setAttribute("d",d);e.setAttribute("fill","none");e.setAttribute("stroke",c);e.setAttribute("stroke-width",w);e.setAttribute("stroke-linecap","round");e.setAttribute("opacity",o);g.appendChild(e)};
 const strength=m<2?1:m<4?2:m<8?3:4;
 for(let i=0;i<strength*2;i++){const y=p.y-14+i*8,x=p.x+Math.max(20,25+strength*8);add('M'+(x+8)+' '+(y-4)+' Q'+(x+18+strength*8)+' '+y+' '+(x+34+strength*13)+' '+(y+4),strength===4?'#ff653c':strength>=3?'#bceaff':'#f1fbff',strength===4?2.2:1.4,.75)}
}
export function drawFlight(m){
 const t=Math.min(.96,Math.max(0,Math.log(Math.max(1,m))/Math.log(100))),p=pointAt(t),ang=angleAt(t),rad=ang*Math.PI/180,tail={x:p.x-Math.cos(rad)*29,y:p.y-Math.sin(rad)*29};
 const path='M26 390 C48 365 115 360 '+tail.x.toFixed(1)+' '+tail.y.toFixed(1);
 state.rocketPoint=p;$("curve").setAttribute("d",path);$("trailGlowPath").setAttribute("d",path);
 $("rocketGroup").setAttribute("transform",'translate('+p.x.toFixed(1)+' '+p.y.toFixed(1)+') rotate('+ang.toFixed(1)+')');
 $("rocketHalo").setAttribute("cx",p.x);$("rocketHalo").setAttribute("cy",p.y);
 $("flameOuter").classList.add("flame-flicker");$("flameInner").classList.add("flame-flicker");wind(p,m);
 const color=m>=8?"#ff4c43":m>=4?"#ff8a35":m>=2.5?"#ffd34c":m>=1.5?"#62ec91":"#79d9ff";
 $("multiplier").textContent=m.toFixed(2)+"x";$("multiplier").style.color=color;$("multiplier").style.textShadow="0 0 18px "+color+"99,0 3px 0 #123";
 $("multiplier").style.fontSize=Math.min(76,42+Math.log(Math.max(1,m))*8)+"px";
 $("mood").textContent=(m>=8?"UNBELIEVABLE":m>=5?"CRAZY":m>=3.5?"EXCELLENT":m>=2.5?"AMAZING":m>=1.5?"GREAT":"GOOD");$("mood").style.color=color;
}
export function renderPhase(){
 if(!state.round)return;
 const now=Date.now()+state.serverOffset,round=state.round;
 if(state.phase==="betting"){
  const left=Math.max(0,(round.bettingEndsAt-now)/1000),num=Math.ceil(left);
  $("countdownWrap").hidden=false;$("countdown").textContent=num;$("countProgress").style.strokeDashoffset=276.46*(1-left/9.9);
  $("phase").textContent="الجولة تبدأ خلال "+num+" ثوانٍ";$("rocketGroup").style.display="none";$("rocketHalo").style.display="none";
  $("curve").setAttribute("d","");$("trailGlowPath").setAttribute("d","");$("explosion").style.display="none";$("multiplier").textContent="";$("mood").textContent="PLACE YOUR BETS";
 }else if(state.phase==="running"){
  $("countdownWrap").hidden=true;const elapsed=Math.max(0,now-round.launchedAt),m=Math.exp(elapsed*.00045);
  $("rocketGroup").style.display="";$("rocketHalo").style.display="";$("phase").textContent="الصاروخ يحلق — اسحب قبل الانفجار";drawFlight(m);window.dispatchEvent(new CustomEvent("rocket:multiplier",{detail:{multiplier:m}}));
  for(const slot of [1,2]){const b=state.bets[slot];if(b?.active&&b.autoBp&&!state.autoSent[slot]&&m*10000>=b.autoBp){state.autoSent[slot]=round.id;window.dispatchEvent(new CustomEvent("rocket:auto-cashout",{detail:{slot}}))}}
 }else{$("countdownWrap").hidden=true;$("phase").textContent="انتهت الجولة"}
}
export function startFlightTicker(){
 stopFlightTicker();
 const tick=()=>{if(state.phase==="betting"||state.phase==="running"){renderPhase()}};
 if(window.gsap?.ticker){state.gsapTicker=tick;window.gsap.ticker.add(tick)}else{const loop=()=>{tick();if(state.phase==="betting"||state.phase==="running")state.gsapTicker=requestAnimationFrame(loop)};state.gsapTicker=requestAnimationFrame(loop)}
}
export function stopFlightTicker(){
 if(state.gsapTicker){if(window.gsap?.ticker)window.gsap.ticker.remove(state.gsapTicker);else cancelAnimationFrame(state.gsapTicker);state.gsapTicker=null}
}
export function explode(){
 const g=$("explosion"),p=state.rocketPoint||{x:26,y:390};$("app").classList.remove("shake");void $("app").offsetWidth;$("app").classList.add("shake");
 $("rocketGroup").style.display="none";$("rocketHalo").style.display="none";$("windFx").replaceChildren();g.replaceChildren();g.setAttribute("transform",'translate('+p.x+' '+p.y+')');g.style.display="";
 const ns="http://www.w3.org/2000/svg",add=(tag,a)=>{const e=document.createElementNS(ns,tag);Object.entries(a).forEach(([k,v])=>e.setAttribute(k,v));g.appendChild(e)};
 add("circle",{class:"blast-fire",cx:0,cy:0,r:18,fill:"#ff6818"});add("circle",{class:"blast-fire",cx:0,cy:0,r:10,fill:"#ffe36a"});
 for(let i=0;i<26;i++){const a=i*Math.PI*2/26,d=15+(i%5)*5;add("path",{class:"shard",d:"M0 0 L"+Math.cos(a)*d+" "+Math.sin(a)*d+" L"+Math.cos(a+.16)*(d+13)+" "+Math.sin(a+.16)*(d+13)+"Z",fill:["#fff18a","#ff6b1d","#e7f4ff","#e64237"][i%4],style:"--dx:"+(Math.cos(a)*(65+i%5*13))+"px;--dy:"+(Math.sin(a)*(65+i%5*13))+"px"})}
 crashSound();setTimeout(()=>$("app").classList.remove("shake"),850);setTimeout(()=>g.style.display="none",850);
}
