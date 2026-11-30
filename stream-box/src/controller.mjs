import {desiredFrom} from './api.mjs';

/**
 * Decides whether the feed should run: from AUTO_START, from the saved choice, and (if the server link is on)
 * from the server's start/stop commands. A server that cannot be reached never switches a running stream off.
 */
export function createController({config,agent,api=null,store=null,log,setIntervalFn=setInterval,clearIntervalFn=clearInterval}){
  let timer=null,outage=false;
  const saved=store?store.readDesired():null;
  const initial=api?(saved??config.autoStart):config.autoStart;
  async function poll(){
    try{
      const cmds=await api.getCommands();
      if(outage){log.info('The server is reachable again.');outage=false;}
      const d=desiredFrom(cmds);
      if(d!==null&&d!==agent.status().desired){log.info(d?'The Owner switched the camera live ON.':'The Owner switched the camera live OFF.');agent.setDesired(d,{persistChoice:true});}
    }catch(e){
      if(!outage){outage=true;log.warn(`Cannot reach the server (${e.message}). Keeping the feed as it is.`);}
    }
    try{await api.sendHeartbeat(agent.status());}catch{}
  }
  return {
    initial,
    start(){
      agent.setDesired(initial,{persistChoice:false});
      if(api){poll();timer=setIntervalFn(poll,config.pollSeconds*1000);}
    },
    poll,
    async shutdown(){if(timer)clearIntervalFn(timer);await agent.shutdown();}
  };
}
