export const $ = id => document.getElementById(id);
export const fmt = n => Math.floor(Number(n)||0).toLocaleString("en-US");
export const esc = s => String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
export const makeKey = () => "crr:"+crypto.randomUUID();
export async function request(url, token, options={}) {
 const controller=new AbortController(), timer=setTimeout(()=>controller.abort(),options.timeout||4500);
 try {
  const headers={Accept:"application/json",...(token?{Authorization:"Bearer "+token}:{}),...(options.body?{"Content-Type":"application/json"}:{})};
  const response=await fetch(url,{method:options.method||"GET",headers,body:options.body?JSON.stringify(options.body):undefined,cache:"no-store",signal:controller.signal});
  const data=await response.json().catch(()=>({error:"invalid_response"}));
  if(!response.ok) throw new Error(data.error||"http_"+response.status);
  return data;
 } finally { clearTimeout(timer); }
}
export function withTimeout(promise,ms=4500) {
 return Promise.race([promise,new Promise((_,reject)=>setTimeout(()=>reject(new Error("timeout")),ms))]);
}