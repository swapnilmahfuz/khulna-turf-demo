import {spawn as nodeSpawn} from 'node:child_process';
import {buildPlan,buildArgs,describeCommand,ProgressParser,backoffSeconds,configForQuality,QUALITY_STEPS} from './plan.mjs';
import {probeCamera as realProbe} from './ffmpeg.mjs';
import {maskSecrets,secretsOf} from './mask.mjs';

const wait=ms=>new Promise(r=>setTimeout(r,ms));

/**
 * The part that keeps the stream alive. It asks the camera what it sends, builds the ffmpeg command, runs it,
 * watches its progress, and starts it again (with growing pauses) whenever the camera, the internet or ffmpeg fails.
 * Everything that touches the outside world (spawn, probe, clock) can be replaced in tests.
 */
export function createAgent({config,log,store=null,ffmpegMajor=NaN,spawnFn=nodeSpawn,probeFn=realProbe,now=()=>Date.now(),tickMs=1000,killGraceMs=5000,backoffFn=backoffSeconds,adaptSlowMs=20000,adaptUpMs=10*60000}){
  const secrets=secretsOf(config),mask=t=>maskSecrets(t,secrets);
  const st={state:'stopped',desired:false,since:now(),restarts:0,sessions:0,lastError:null,bitrateKbps:null,speed:null,frame:0,mode:null,plan:null,liveSince:null,degraded:false,killReason:null};
  let child=null,loop=null,sleeper=null,lastWrite=0;
  // Automatic picture quality: step down when the internet cannot keep up, try a better step again after a quiet while.
  // A camera set to MODE=copy is never changed (the Owner asked for the picture as it is).
  const maxLevel=config.mode==='copy'?0:QUALITY_STEPS.length-1;
  let level=0,pendingLevel=null,upAfterMs=adaptUpMs,justUpgraded=false;
  const persist=(force=false)=>{if(!store)return;const t=now();if(!force&&t-lastWrite<4000)return;lastWrite=t;store.writeStatus(status());};
  const setState=s=>{if(st.state!==s){st.state=s;st.since=now();}persist(true);};
  const sleep=ms=>new Promise(res=>{const t=setTimeout(done,ms);function done(){clearTimeout(t);sleeper=null;res();}sleeper=done;});

  function status(){
    const t=now();
    return {state:st.state,feed_running:st.state==='live',desired:st.desired,since:new Date(st.since).toISOString(),
      uptime_s:st.liveSince!==null?Math.round((t-st.liveSince)/1000):0,restarts:st.restarts,sessions:st.sessions,
      bitrate_kbps:st.bitrateKbps,speed:st.speed,frame:st.frame,mode:st.mode,degraded:st.degraded,last_error:st.lastError,
      plan:st.plan,quality:{level,max:maxLevel,reduced:level>0},agent_version:'1.0.0'};
  }
  const killChild=reason=>{
    const p=child;if(!p)return;
    st.killReason=reason;
    try{p.kill('SIGTERM');}catch{}
    setTimeout(()=>{try{if(child===p)p.kill('SIGKILL');}catch{}},killGraceMs).unref?.();
  };

  /** One run of ffmpeg. Returns true when it was live for at least a minute. */
  async function session(){
    setState('checking');
    const probe=await probeFn(config,{major:ffmpegMajor});
    const cfgQ=configForQuality(config,level);
    const plan=buildPlan(probe,cfgQ);
    st.mode=plan.mode;
    st.plan={mode:plan.mode,video:plan.video,audio:plan.audio.mode,targetBitrateKbps:plan.targetBitrateKbps??null,uploadCapKbps:plan.uploadCapKbps,warnings:plan.warnings};
    log.info(`Camera: ${plan.video.codec.toUpperCase()} ${plan.video.width}x${plan.video.height} @ ${plan.video.fps} fps${plan.video.sourceBitrateKbps?`, ${plan.video.sourceBitrateKbps} kbps`:''}. Plan: ${plan.mode==='copy'?'send the picture as it is':`re-encode to H.264 ${plan.targetHeight}p ${plan.targetFps} fps at ${plan.targetBitrateKbps} kbps (${plan.encoder})`}; audio: ${plan.audio.mode}.`);
    for(const w of plan.warnings)log.warn(w);
    const args=buildArgs(plan,cfgQ,{ffmpegMajor});
    log.info('Starting: '+describeCommand(config.ffmpegPath,args,secrets));
    setState('starting');st.sessions++;st.frame=0;st.bitrateKbps=null;st.speed=null;st.liveSince=null;st.degraded=false;st.killReason=null;

    const p=spawnFn(config.ffmpegPath,args,{stdio:['ignore','pipe','pipe'],windowsHide:true});
    child=p;
    const parser=new ProgressParser(),startedAt=now();
    let liveAt=null,lastProgress=startedAt,slow=0,lastOut=-1,lastSize=-1,slowSince=null,troubled=false;
    const wasUpgrade=justUpgraded;justUpgraded=false;const errTail=[];
    p.stdout?.on('data',d=>{
      for(const pr of parser.feed(d)){
        // ffmpeg keeps printing progress even when nothing flows, so only real growth counts as "alive"
        const grew=pr.outTimeMs>lastOut||pr.totalSize>lastSize;
        if(pr.outTimeMs>lastOut)lastOut=pr.outTimeMs;if(pr.totalSize>lastSize)lastSize=pr.totalSize;
        if(grew)lastProgress=now();
        st.frame=pr.frame;st.bitrateKbps=pr.bitrateKbps;st.speed=pr.speed;
        // in copy mode ffmpeg prints no frame counter, so output time is the sign that data is going out
        if(liveAt===null&&(pr.frame>0||pr.outTimeMs>0)){liveAt=now();st.liveSince=liveAt;setState('live');log.info('LIVE: the picture is going to YouTube.');}
        if(pr.speed!==null){slow=pr.speed<0.85?slow+1:0;const d=slow>=6;if(d&&!st.degraded)log.warn(`The PC or the link is too slow (speed ${pr.speed}x). Lower the picture size or use a hardware ENCODER.`);st.degraded=d;}
        if(pr.speed!==null&&liveAt!==null){
          if(pr.speed<0.9){troubled=true;slowSince??=now();}else slowSince=null;
          if(slowSince!==null&&now()-slowSince>=adaptSlowMs&&level<maxLevel&&pendingLevel===null){
            pendingLevel=level+1;
            if(wasUpgrade)upAfterMs=Math.min(upAfterMs*2,80*60000); // the better step did not hold: wait longer before trying it again
            log.warn(`The internet is too slow for this picture quality (speed ${pr.speed}x). Lowering the picture quality a little.`);
            killChild('the picture quality is being lowered');
          }
        }
        persist();
      }
    });
    p.stderr?.on('data',d=>{for(const l of String(d).split(/\r?\n/)){const t=l.trim();if(t){errTail.push(mask(t));if(errTail.length>6)errTail.shift();}}});
    const exited=new Promise(res=>{p.on('close',(code,sig)=>res({code,sig}));p.on('error',e=>res({error:e}));});
    const wd=setInterval(()=>{
      const t=now();
      if(liveAt===null&&t-startedAt>config.startupSeconds*1000)killChild('did not start sending within '+config.startupSeconds+' seconds');
      else if(liveAt!==null&&t-lastProgress>config.stallSeconds*1000)killChild('the picture stopped for '+config.stallSeconds+' seconds');
      else if(liveAt!==null&&level>0&&pendingLevel===null&&!troubled&&t-liveAt>=upAfterMs){pendingLevel=level-1;justUpgraded=true;log.info('The internet looks fine again. Trying a better picture quality.');killChild('a better picture quality is being tried');}
    },tickMs);
    const r=await exited;
    clearInterval(wd);child=null;
    const lived=liveAt!==null?now()-liveAt:0;
    if(pendingLevel!==null){
      level=pendingLevel;pendingLevel=null;
      if(st.desired){st.lastError=null;log.info(`Picture quality step is now ${level} (0 is the best).`);}
      st.liveSince=null;st.bitrateKbps=null;st.speed=null;
      return true; // not a failure: restart straight away
    }
    if(st.desired){
      const why=st.killReason?`ffmpeg was restarted because ${st.killReason}`:r.error?`ffmpeg could not start (${r.error.message})`:`ffmpeg stopped (code ${r.code??r.sig})`;
      st.lastError=mask(errTail.length?`${why}. Last message: ${errTail[errTail.length-1]}`:why);
      log.warn(st.lastError);
    }
    st.liveSince=null;st.bitrateKbps=null;st.speed=null;
    return lived>=60000;
  }

  async function run(){
    let attempt=0;
    while(st.desired){
      let longRun=false;
      try{longRun=await session();}
      catch(e){st.lastError=mask(String(e.message||e));log.error(st.lastError);}
      if(!st.desired)break;
      if(longRun)attempt=0;
      const secs=backoffFn(attempt++);st.restarts++;
      setState('waiting');log.warn(`Trying again in ${secs} seconds.`);
      await sleep(secs*1000);
    }
    setState('stopped');loop=null;
  }

  return {
    status,
    /** Turn the feed on or off (the Owner's command, or AUTO_START at boot). */
    setDesired(on,{persistChoice=true}={}){
      on=!!on;
      if(persistChoice&&store)store.writeDesired(on);
      st.desired=on;
      if(on){if(!loop)loop=run();}
      else{killChild('the feed was switched off');sleeper?.();}
      persist(true);
    },
    /** Stop everything because the program is closing. Does not forget the Owner's choice. */
    async shutdown(){
      st.desired=false;killChild('the agent is closing');sleeper?.();
      if(loop)await loop.catch(()=>{});
      persist(true);
    }
  };
}
