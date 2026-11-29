import { $, fmt } from "./utils.js";
import { state } from "./state.js";
import { crashSound } from "./audio.js";

let rocketArtInstalled=false,lastSmokeAt=0,visualMultiplier=1,visualRoundId=null;
function installRocketArtwork(){if(rocketArtInstalled)return;$("rocketGroup").innerHTML=`
<svg x="-39" y="-66" width="78" height="138" viewBox="180 40 664 1180" xmlns="http://www.w3.org/2000/svg" overflow="visible">
<defs>
<linearGradient id="crBody" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#aeb8c4"/><stop offset=".15" stop-color="#fff"/><stop offset=".42" stop-color="#f5f8fc"/><stop offset=".7" stop-color="#fff"/><stop offset="1" stop-color="#aab5c3"/></linearGradient>
<linearGradient id="crGold" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#fff2a6"/><stop offset=".35" stop-color="#e6b94e"/><stop offset=".65" stop-color="#a66a16"/><stop offset="1" stop-color="#ffe69a"/></linearGradient>
<linearGradient id="crRed" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#ff7777"/><stop offset=".4" stop-color="#ed202b"/><stop offset="1" stop-color="#8c0716"/></linearGradient>
<linearGradient id="crGlass" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#e5ffff"/><stop offset=".35" stop-color="#80d9ff"/><stop offset=".75" stop-color="#2585ce"/><stop offset="1" stop-color="#16456f"/></linearGradient>
<linearGradient id="crFire" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#fff9a8"/><stop offset=".25" stop-color="#ffcf32"/><stop offset=".6" stop-color="#ff7a12"/><stop offset="1" stop-color="#ec2714"/></linearGradient>
<linearGradient id="crFireCore" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#fff"/><stop offset=".5" stop-color="#fff8a1"/><stop offset="1" stop-color="#ffb52b"/></linearGradient></defs>
<g id="rocketFlameGroup"><path id="flameOuter" d="M430 815 Q350 945 435 1190 Q512 1070 594 1190 Q674 945 594 815Z" fill="url(#crFire)"/><path id="flameInner" d="M470 820 Q420 930 480 1080 Q512 1015 545 1080 Q604 930 554 820Z" fill="url(#crFireCore)"/><path d="M490 825 Q472 895 512 970 Q550 895 534 825Z" fill="#fff" opacity=".8"/></g>
<path d="M445 675 L340 850 L450 820 L510 690Z" fill="#a70c1c" stroke="url(#crGold)" stroke-width="12"/><path d="M405 635 L225 835 L405 780 L490 650Z" fill="url(#crRed)" stroke="url(#crGold)" stroke-width="15"/><path d="M615 635 L800 835 L620 780 L535 650Z" fill="url(#crRed)" stroke="url(#crGold)" stroke-width="15"/>
<path d="M512 80 C390 190 350 355 350 535 L350 720 Q350 775 405 790 L619 790 Q674 775 674 720 L674 535 C674 355 634 190 512 80Z" fill="url(#crBody)" stroke="url(#crGold)" stroke-width="18"/>
<path d="M470 175 C445 300 445 440 445 570 L445 770 L579 770 L579 570 C579 440 579 300 554 175 Q512 125 470 175Z" fill="url(#crRed)"/><path d="M512 80 C462 135 442 185 430 235 L594 235 C582 185 562 135 512 80Z" fill="url(#crGold)" stroke="#fff0ad" stroke-width="10"/><path d="M512 105 Q475 165 465 205" fill="none" stroke="#fff" stroke-width="12" stroke-linecap="round" opacity=".65"/>
<circle cx="512" cy="445" r="91" fill="url(#crGold)" stroke="#fff0b0" stroke-width="10"/><circle cx="512" cy="445" r="73" fill="#263b52"/><circle cx="512" cy="445" r="62" fill="url(#crGlass)"/><path d="M470 418 Q495 386 531 397" fill="none" stroke="#fff" stroke-width="13" stroke-linecap="round" opacity=".75"/><circle cx="548" cy="470" r="9" fill="#fff" opacity=".55"/>
<path d="M355 650 Q512 685 669 650" fill="none" stroke="url(#crGold)" stroke-width="15"/><path d="M355 715 Q512 750 669 715" fill="none" stroke="url(#crGold)" stroke-width="12"/><path d="M390 320 Q370 490 390 650" fill="none" stroke="#fff" stroke-width="17" stroke-linecap="round" opacity=".8"/><path d="M630 320 Q650 490 630 650" fill="none" stroke="#aab6c5" stroke-width="12" stroke-linecap="round" opacity=".5"/>
<path d="M430 770 L594 770 L570 835 L454 835Z" fill="#5b6470" stroke="url(#crGold)" stroke-width="12"/><path d="M465 810 L559 810 L545 842 L479 842Z" fill="#202b3b"/><path d="M485 837 L539 837" stroke="#ffe9a0" stroke-width="9" stroke-linecap="round"/></svg>`;
const st=document.createElement("style");st.textContent=`#rocketGroup{filter:drop-shadow(0 5px 6px #0008) drop-shadow(0 0 7px #d9f4ff66)}#flameOuter{transform-box:fill-box;transform-origin:50% 0%;animation:crRocketFlame .1s steps(2,end) infinite alternate}#flameInner{transform-box:fill-box;transform-origin:50% 0%;animation:crRocketFlameInner .1s steps(2,end) infinite alternate}@keyframes crRocketFlame{from{transform:scaleY(.58) scaleX(.88)}to{transform:scaleY(1.08) scaleX(1.08)}}@keyframes crRocketFlameInner{from{transform:scaleY(.72)}to{transform:scaleY(1.05)}}.cr-smoke-puff{pointer-events:none;animation:crSmokeFade .85s ease-out forwards}@keyframes crSmokeFade{0%{opacity:.72}100%{opacity:0}}#windFx path{animation:crWindFade .28s ease-out forwards}@keyframes crWindFade{0%{opacity:0;stroke-dasharray:2 18}35%{opacity:.75}100%{opacity:0;stroke-dasharray:25 8}}`;document.head.appendChild(st);rocketArtInstalled=true}
function addSmokeTrail(tail,now){if(now-lastSmokeAt<100)return;lastSmokeAt=now;const puff=document.createElementNS("http://www.w3.org/2000/svg","circle");puff.setAttribute("class","cr-smoke-puff");puff.setAttribute("cx",tail.x);puff.setAttribute("cy",tail.y);puff.setAttribute("r",String(2.2+Math.random()*2.2));puff.setAttribute("fill","#fff");$("chart").appendChild(puff);setTimeout(()=>puff.remove(),900)}
function flightProgress(m){if(m<=1)return 0;if(m<=2)return .42*(m-1);if(m<=5)return .42+.36*(m-2)/3;if(m<=10)return .78+.34*(m-5)/5;return 1.12+Math.min(.5,Math.log(m/10)*.16)}

function pointAt(t){const p0={x:26,y:390},p1={x:48,y:365},p2={x:115,y:360},p3={x:330,y:42},u=Math.max(0,Math.min(1.8,t)),v=1-u;return{x:v*v*v*p0.x+3*v*v*u*p1.x+3*v*u*u*p2.x+u*u*u*p3.x,y:v*v*v*p0.y+3*v*v*u*p1.y+3*v*u*u*p2.y+u*u*u*p3.y}}
function wind(p,m){
 const g=$("windFx");g.replaceChildren();const ns="http://www.w3.org/2000/svg",add=(d,c,w,o)=>{const e=document.createElementNS(ns,"path");e.setAttribute("d",d);e.setAttribute("fill","none");e.setAttribute("stroke",c);e.setAttribute("stroke-width",w);e.setAttribute("stroke-linecap","round");e.setAttribute("opacity",o);g.appendChild(e)};
 const strength=m<2?1:m<4?2:m<8?3:4;
 for(let i=0;i<strength*2;i++){const y=p.y-14+i*8,x=p.x+Math.max(20,25+strength*8);add('M'+(x+8)+' '+(y-4)+' Q'+(x+18+strength*8)+' '+y+' '+(x+34+strength*13)+' '+(y+4),strength===4?'#ff653c':strength>=3?'#bceaff':'#f1fbff',strength===4?2.2:1.4,.75)}
}
export function drawFlight(m,elapsedMs=0){installRocketArtwork();const t=flightProgress(Math.max(1,m)),p=pointAt(t);const launchT=Math.max(0,Math.min(1,elapsedMs/2000)),ease=1-Math.pow(1-launchT,3);const ang=elapsedMs<2000?35*ease:35+2*Math.sin(performance.now()/100*Math.PI*2);const rad=ang*Math.PI/180,tail={x:p.x-Math.sin(rad)*66,y:p.y+Math.cos(rad)*66};
 const path='M26 390 C48 365 115 360 '+tail.x.toFixed(1)+' '+tail.y.toFixed(1);
 state.rocketPoint=p;$("curve").setAttribute("d",path);$("trailGlowPath").setAttribute("d",path);addSmokeTrail(tail,performance.now());
 $("rocketGroup").setAttribute("transform",'translate('+p.x.toFixed(1)+' '+p.y.toFixed(1)+') rotate('+ang.toFixed(1)+')');
 $("rocketHalo").setAttribute("cx",p.x);$("rocketHalo").setAttribute("cy",p.y);
 $("flameOuter").classList.add("flame-flicker");$("flameInner").classList.add("flame-flicker");const fs=Math.max(.65,Math.min(2.1,.65+Math.log(Math.max(1,m))*.42));$("rocketFlameGroup").setAttribute("transform","translate(512 815) scale(1 "+fs.toFixed(2)+") translate(-512 -815)");wind(p,m);
 const color=m>=10?"#ff8738":m>=2?"#ffd36b":"#ffffff";$("multiplier").textContent=m.toFixed(2)+"x";$("multiplier").style.color=color;$("multiplier").style.textShadow="0 0 18px "+color+"99,0 3px 0 #123";$("multiplier").style.fontSize=Math.min(76,42+Math.log(Math.max(1,m))*8)+"px";$("mood").textContent="Good";$("mood").style.color=color;
}
export function renderPhase(){
 if(!state.round)return;
 const now=Date.now()+state.serverOffset,round=state.round;
 if(state.phase==="betting"){
  const left=Math.max(0,(round.bettingEndsAt-now)/1000),num=Math.ceil(left);
  $("countdownWrap").hidden=false;$("countdown").textContent=num;$("countProgress").style.strokeDashoffset=276.46*(1-left/9.9);
  $("phase").textContent="الجولة تبدأ خلال "+num+" ثوانٍ";$("rocketGroup").style.display="none";$("rocketHalo").style.display="none";
  $("curve").setAttribute("d","");$("trailGlowPath").setAttribute("d","");$("windFx").replaceChildren();$("chart").querySelectorAll(".cr-smoke-puff").forEach(n=>n.remove());$("explosion").style.display="none";$("multiplier").textContent="";$("mood").textContent="PLACE YOUR BETS";
 }else if(state.phase==="running"){
  $("countdownWrap").hidden=true;const elapsed=Math.max(0,now-round.launchedAt),serverMultiplier=Math.exp(elapsed*.00045);if(visualRoundId!==round.id){visualRoundId=round.id;visualMultiplier=1;lastSmokeAt=0}visualMultiplier=Math.round((visualMultiplier+.01)*100)/100;$("rocketGroup").style.display="";$("rocketHalo").style.display="";$("phase").textContent="الصاروخ يحلق — اسحب قبل الانفجار";drawFlight(visualMultiplier,elapsed);window.dispatchEvent(new CustomEvent("rocket:multiplier",{detail:{multiplier:serverMultiplier}}));for(const slot of [1,2]){const b=state.bets[slot];if(b?.active&&b.autoBp&&!state.autoSent[slot]&&serverMultiplier*10000>=b.autoBp){state.autoSent[slot]=round.id;window.dispatchEvent(new CustomEvent("rocket:auto-cashout",{detail:{slot}}))}}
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
 $("rocketGroup").style.display="none";$("rocketHalo").style.display="none";$("windFx").replaceChildren();$("chart").querySelectorAll(".cr-smoke-puff").forEach(n=>n.remove());g.replaceChildren();g.setAttribute("transform",'translate('+p.x+' '+p.y+')');g.style.display="";
 const ns="http://www.w3.org/2000/svg",add=(tag,a)=>{const e=document.createElementNS(ns,tag);Object.entries(a).forEach(([k,v])=>e.setAttribute(k,v));g.appendChild(e)};
 add("circle",{class:"blast-fire",cx:0,cy:0,r:18,fill:"#ff6818"});add("circle",{class:"blast-fire",cx:0,cy:0,r:10,fill:"#ffe36a"});
 for(let i=0;i<26;i++){const a=i*Math.PI*2/26,d=15+(i%5)*5;add("path",{class:"shard",d:"M0 0 L"+Math.cos(a)*d+" "+Math.sin(a)*d+" L"+Math.cos(a+.16)*(d+13)+" "+Math.sin(a+.16)*(d+13)+"Z",fill:["#fff18a","#ff6b1d","#e7f4ff","#e64237"][i%4],style:"--dx:"+(Math.cos(a)*(65+i%5*13))+"px;--dy:"+(Math.sin(a)*(65+i%5*13))+"px"})}
 crashSound();setTimeout(()=>$("app").classList.remove("shake"),850);setTimeout(()=>g.style.display="none",850);
}
