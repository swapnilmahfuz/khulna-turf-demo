import fs from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import {loadConfig,readEnvFile} from './config.mjs';
import {createLogger} from './log.mjs';
import {secretsOf,maskSecrets} from './mask.mjs';
import {ffmpegVersion as realVersion,probeCamera as realProbe} from './ffmpeg.mjs';
import {buildPlan} from './plan.mjs';
import {createAgent as realAgent} from './agent.mjs';
import {createController} from './controller.mjs';
import {createStore} from './state.mjs';
import {createApiClient} from './api.mjs';
import {updateEnvFile} from './envfile.mjs';
import {localHosts as realHosts,scanPort as realScan,findStream as realFind,snapshot as realSnap} from './discover.mjs';
import {explainError} from './explain.mjs';

export const VERSION='1.1.0';
const KEY_RE=/^[\w-]{8,}$/;

/** Use the ffmpeg that START.bat downloaded into tools/ffmpeg when the .env does not name one. */
export function toolPaths(root,env,exists=fs.existsSync){
  const exe=process.platform==='win32'?'.exe':'';
  const pick=(name,fromEnv)=>{
    if(fromEnv)return fromEnv;
    const local=path.join(root,'tools','ffmpeg','bin',name+exe);
    return exists(local)?local:name;
  };
  return {ffmpeg:pick('ffmpeg',env.FFMPEG_PATH),ffprobe:pick('ffprobe',env.FFPROBE_PATH)};
}

const tcpCheck=(host,port,timeoutMs=6000)=>new Promise((res,rej)=>{
  const s=net.connect({host,port,timeout:timeoutMs},()=>{s.destroy();res();});
  s.on('error',rej);s.on('timeout',()=>{s.destroy();rej(new Error('timed out'));});
});

/**
 * Everything the control panel does, in one place, with every outside thing replaceable for tests.
 * The browser never receives the camera password, the stream key or the device token.
 */
export function createRuntime({root,envFile=path.join(root,'.env'),autoStartFeed=false,autostart=null,deps={}}){
  const d={ffmpegVersion:realVersion,probeCamera:realProbe,createAgent:realAgent,localHosts:realHosts,scanPort:realScan,findStream:realFind,snapshot:realSnap,tcpCheck,...deps};
  const templateFile=path.join(root,'.env.example');
  let cur=null,ver={ok:false,error:'not checked yet'},logger=null;

  const envNow=()=>{const e=readEnvFile(envFile);const t=toolPaths(root,e);return {...e,FFMPEG_PATH:t.ffmpeg,FFPROBE_PATH:t.ffprobe};};
  const load=()=>{
    const env=envNow();
    const res=loadConfig({...env,STATE_DIR:env.STATE_DIR||'state'});
    res.config.stateDir=path.resolve(root,res.config.stateDir);
    return res;
  };

  async function build({wantOn}){
    const res=load();
    const {config}=res;
    const secrets=secretsOf(config);
    logger=createLogger({dir:path.join(config.stateDir,'logs'),level:config.logLevel,secrets});
    ver=await d.ffmpegVersion(config.ffmpegPath);
    cur={res,config,secrets,agent:null,ctl:null,store:null};
    if(res.ok&&ver.ok){
      const store=createStore(config.stateDir);
      const agent=d.createAgent({config,log:logger,store,ffmpegMajor:ver.major});
      const api=config.apiUrl?createApiClient({url:config.apiUrl,token:config.deviceToken}):null;
      const ctl=createController({config:{...config,autoStart:api?config.autoStart:wantOn},agent,api,store,log:logger});
      cur.agent=agent;cur.ctl=ctl;cur.store=store;
      ctl.start();
    }
  }

  const mask=t=>maskSecrets(t,cur?.secrets||[]);
  const hostOf=u=>{try{return new URL(u).hostname;}catch{return null;}};
  const pathOf=u=>{try{const x=new URL(u);return x.pathname+x.search;}catch{return null;}};

  const rt={
    async init(){await build({wantOn:autoStartFeed});},
    /** Re-read the .env after a change. A running stream is restarted with the new settings. */
    async reload(){
      const wasOn=!!cur?.agent?.status().desired;
      if(cur?.ctl)await cur.ctl.shutdown();
      await build({wantOn:wasOn});
    },
    async shutdown(){if(cur?.ctl)await cur.ctl.shutdown();},

    state(){
      const {config,res,agent}=cur;
      const s=agent?agent.status():null;
      const cameraSet=!!config.cameraUrl;
      return {
        version:VERSION,platform:process.platform,
        ffmpeg:ver.ok?{ok:true,version:ver.version}:{ok:false,explain:explainError(ver.error||'was not found')},
        camera:{set:cameraSet,host:cameraSet?hostOf(config.cameraUrl):null,path:cameraSet?pathOf(config.cameraUrl):null},
        key:{set:!!config.streamKey,tail:config.streamKey?config.streamKey.slice(-4):null},
        uploadMbps:config.uploadMbps,
        ready:res.ok&&ver.ok,
        stream:s?{state:s.state,desired:s.desired,live:s.feed_running,uptimeS:s.uptime_s,restarts:s.restarts,bitrateKbps:s.bitrate_kbps,mode:s.mode,
          problem:s.last_error&&s.state!=='live'?explainError(s.last_error):null,
          picture:s.plan?`${s.plan.video.width}x${s.plan.video.height} ${Math.round(s.plan.video.fps)}fps`:null}:null,
        autostart:autostart?{supported:autostart.supported,on:autostart.isOn()}:{supported:false,on:false},
        serverLink:!!config.apiUrl
      };
    },

    async scan(){
      const hosts=d.localHosts();
      const found=await d.scanPort(hosts,{port:554});
      return {cameras:found,searched:hosts.length};
    },

    async setCamera({ip,user='admin',password=''}){
      if(!/^\d{1,3}(\.\d{1,3}){3}$/.test(String(ip||'')))return {ok:false,explain:explainError('x'),error:'bad_ip'};
      if(!String(password).length)return {ok:false,error:'empty_password'};
      if(String(user).length>40||String(password).length>80)return {ok:false,error:'too_long'};
      const r=await d.findStream({ip,user,password,ffprobePath:envNow().FFPROBE_PATH,major:ver.major});
      if(!r.ok)return {ok:false,why:r.why,explain:explainError(r.why==='no_path'?'404':r.error)};
      updateEnvFile(envFile,{CAMERA_URL:r.url},{templateFile});
      await rt.reload();
      const v=r.probe.video;
      return {ok:true,picture:`${v.width}x${v.height}`,codec:v.codec,path:r.path};
    },

    async setKey(key){
      const k=String(key||'').trim().replace(/\s+/g,'');
      if(!KEY_RE.test(k))return {ok:false,error:'bad_key'};
      updateEnvFile(envFile,{YOUTUBE_STREAM_KEY:k},{templateFile});
      await rt.reload();
      return {ok:true,tail:k.slice(-4)};
    },

    async setSpeed(mbps){
      const n=Number(mbps);
      if(!Number.isFinite(n)||n<2||n>1000)return {ok:false,error:'bad_speed'};
      updateEnvFile(envFile,{UPLOAD_MBPS:Math.round(n)},{templateFile});
      await rt.reload();
      return {ok:true,uploadMbps:Math.round(n)};
    },

    /** The test page. Each line is {id, ok, bn, en, explain?}. Does not go live. */
    async check(){
      const {config,res}=cur;const out=[];
      out.push(ver.ok?{id:'ffmpeg',ok:true,bn:'ভিডিও প্রোগ্রাম ঠিক আছে',en:'Video program OK'}:{id:'ffmpeg',ok:false,bn:'ভিডিও প্রোগ্রাম নেই',en:'Video program missing',explain:explainError(ver.error||'was not found')});
      if(!config.cameraUrl)out.push({id:'camera',ok:false,bn:'ক্যামেরা এখনো বাছা হয়নি',en:'Camera not chosen yet',step:2});
      else if(!ver.ok)out.push({id:'camera',ok:false,bn:'আগে ভিডিও প্রোগ্রাম ঠিক করো',en:'Fix the video program first'});
      else{
        try{
          const probe=await d.probeCamera({...config,probeTimeoutUs:8000000},{major:ver.major});
          const plan=buildPlan(probe,config);
          out.push({id:'camera',ok:true,bn:'ক্যামেরা থেকে ছবি আসছে',en:'Camera picture is coming',detail:`${plan.video.width}x${plan.video.height}`});
          out.push({id:'plan',ok:true,bn:plan.mode==='copy'?'ছবি যেমন আছে তেমনই পাঠানো হবে (কম্পিউটারের উপর চাপ কম)':'ছবি কনভার্ট করে পাঠানো হবে',en:plan.mode==='copy'?'Picture will be sent as it is':'Picture will be converted',detail:plan.mode});
        }catch(e){out.push({id:'camera',ok:false,bn:'ক্যামেরা থেকে ছবি আসছে না',en:'No picture from the camera',explain:explainError(mask(e.message)),step:2});}
      }
      try{
        const u=new URL(config.youtubeRtmpUrl),port=Number(u.port)||(u.protocol==='rtmps:'?443:1935);
        await d.tcpCheck(u.hostname,port);
        out.push({id:'internet',ok:true,bn:'ইন্টারনেট আছে, YouTube-এ পৌঁছানো যাচ্ছে',en:'Internet works, YouTube is reachable'});
      }catch(e){out.push({id:'internet',ok:false,bn:'YouTube-এ পৌঁছানো যাচ্ছে না',en:'Cannot reach YouTube',explain:explainError('getaddrinfo ENOTFOUND')});}
      out.push(config.streamKey||config.outputUrl?{id:'key',ok:true,bn:'YouTube কী বসানো আছে',en:'YouTube key is set'}:{id:'key',ok:false,bn:'YouTube কী এখনো বসানো হয়নি',en:'YouTube key not set yet',step:3});
      return {ok:out.every(x=>x.ok)&&res.ok,checks:out};
    },

    async snapshot(){
      const {config}=cur;
      if(!config.cameraUrl)throw new Error('no camera');
      return d.snapshot({url:config.cameraUrl,ffmpegPath:config.ffmpegPath,major:ver.major});
    },

    start(){if(!cur.agent)return {ok:false,error:'not_ready'};cur.agent.setDesired(true);logger.info('The Owner pressed START.');return {ok:true};},
    stop(){if(!cur.agent)return {ok:false,error:'not_ready'};cur.agent.setDesired(false);logger.info('The Owner pressed STOP.');return {ok:true};},

    setAutostart(on){
      if(!autostart?.supported)return {ok:false,error:'unsupported'};
      on?autostart.enable():autostart.disable();
      return {ok:true,on:autostart.isOn()};
    },

    logTail(lines=80){
      try{
        const f=logger?.file;if(!f)return '';
        return mask(fs.readFileSync(f,'utf8').split('\n').slice(-lines).join('\n'));
      }catch{return '';}
    }
  };
  return rt;
}
