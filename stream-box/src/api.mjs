/**
 * Optional link to the Khulna Turf server (docs/12-STREAMING §3.1, §8).
 *   GET  {API_URL}/api/device/commands   → { "commands": [ { "id": 1, "command": "start_feed" | "stop_feed" } ] }
 *   POST {API_URL}/api/device/heartbeat  ← { feed_running, state, bitrate_kbps, speed, restarts, last_error, ... }
 * The device token goes in the Authorization header. (Response shape is the agent's proposal until Phase 6b builds the server.)
 */
export function createApiClient({url,token,fetchFn=globalThis.fetch,timeoutMs=8000}){
  const headers={Authorization:`Bearer ${token}`,Accept:'application/json'};
  const call=async(path,init={})=>{
    const res=await fetchFn(url+path,{...init,headers:{...headers,...(init.headers||{})},signal:AbortSignal.timeout(timeoutMs)});
    if(res.status===401||res.status===403)throw new Error('The server refused the device token.');
    if(!res.ok)throw new Error(`The server answered ${res.status}.`);
    return res;
  };
  return {
    /** Returns the commands in order. Throws if the server cannot be reached; the caller keeps the current state then. */
    async getCommands(){
      const res=await call('/api/device/commands');
      const body=await res.json();
      return (Array.isArray(body?.commands)?body.commands:[]).filter(c=>c&&(c.command==='start_feed'||c.command==='stop_feed')).map(c=>({id:c.id,command:c.command}));
    },
    async sendHeartbeat(status){
      await call('/api/device/heartbeat',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(status)});
    }
  };
}
/** Last command wins. null when there is none. */
export const desiredFrom=commands=>commands.length?commands[commands.length-1].command==='start_feed':null;
