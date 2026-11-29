import { state } from "./state.js";
let ctx=null, bgmTimer=0, bgmStep=0;
const coinAudioUrl=new URL("../coin.mp3",import.meta.url).href;
let coinTemplate=null;try{coinTemplate=new Audio(coinAudioUrl);coinTemplate.preload="auto"}catch{}
function audioContext(){ctx=ctx||new (window.AudioContext||window.webkitAudioContext)();if(ctx.state==="suspended")ctx.resume().catch(()=>{});return ctx}
function tone(freq,duration,type="sine",volume=.08,delay=0){
 if(state.muted)return;
 try{const c=audioContext(),o=c.createOscillator(),g=c.createGain(),t=c.currentTime+delay;o.type=type;o.frequency.setValueAtTime(freq,t);g.gain.setValueAtTime(.0001,t);g.gain.exponentialRampToValueAtTime(volume,t+.015);g.gain.exponentialRampToValueAtTime(.0001,t+duration);o.connect(g).connect(c.destination);o.start(t);o.stop(t+duration+.03)}catch{}
}
export function clickSound(){tone(620,.07,"triangle",.045)}
function playCoinMp3(v=.08){if(state.muted)return;try{if(coinTemplate){const clip=coinTemplate.cloneNode();clip.volume=.85;const p=clip.play();if(p&&p.catch)p.catch(()=>tone(880,.16,"sine",v));return}}catch{}tone(880,.16,"sine",v);tone(1320,.12,"triangle",v*.55,.07)}
export function playCoinSound(){playCoinMp3(.075)}
export function playCoinArrival(){playCoinMp3(.045)}
export function cashoutSound(){tone(660,.12,"sine",.08);tone(990,.2,"sine",.06,.1)}
export function crashSound(){tone(95,.42,"sawtooth",.12);tone(48,.55,"triangle",.1,.04)}
export function startBgm(){
 if(bgmTimer||state.muted)return;
 const notes=[110,146.83,164.81,146.83];
 bgmTimer=setInterval(()=>{if(!state.muted){tone(notes[bgmStep++%notes.length],.48,"sine",.012);tone(notes[(bgmStep+2)%4]*2,.25,"triangle",.006,.18)}},520);
}
export function stopBgm(){clearInterval(bgmTimer);bgmTimer=0}
export function toggleMute(){state.muted=!state.muted;if(state.muted)stopBgm();else startBgm();return state.muted}
export function unlockAudio(){try{audioContext();startBgm()}catch{}}
