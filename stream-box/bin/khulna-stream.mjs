#!/usr/bin/env node
import path from 'node:path';
import net from 'node:net';
import {fileURLToPath} from 'node:url';
import {loadConfig,readEnvFile} from '../src/config.mjs';
import {createLogger} from '../src/log.mjs';
import {secretsOf,maskSecrets} from '../src/mask.mjs';
import {ffmpegVersion,probeCamera} from '../src/ffmpeg.mjs';
import {buildPlan,buildArgs,describeCommand} from '../src/plan.mjs';
import {createAgent} from '../src/agent.mjs';
import {createController} from '../src/controller.mjs';
import {createStore} from '../src/state.mjs';
import {createApiClient} from '../src/api.mjs';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const argv=process.argv.slice(2);
const flag=n=>argv.includes(n),opt=n=>{const i=argv.indexOf(n);return i>=0?argv[i+1]:null;};

if(flag('--help')||flag('-h')){
  console.log(`Khulna Turf Stream Box agent

  node bin/khulna-stream.mjs            open the control panel in the browser (Bangla); keeps the stream running
  node bin/khulna-stream.mjs --no-panel start streaming without the panel (for a server / headless PC)
  --auto  --no-open  --port N           (panel) start the feed at once / do not open the browser / choose the port
  node bin/khulna-stream.mjs --check    test everything first: ffmpeg, camera, YouTube address (does not go live)
  node bin/khulna-stream.mjs --dry-run  show the exact command it would run (secrets hidden)
  node bin/khulna-stream.mjs --status   show what the running agent is doing
  --config FILE                         use another settings file (default: .env next to this program)`);
  process.exit(0);
}

const headless=flag('--no-panel')||flag('--check')||flag('--dry-run')||flag('--status');
if(!headless){
  // Default: the stream agent plus the Bangla control panel (opens in the browser). Never returns.
  const {runPanel}=await import('../src/panel-main.mjs');
  await runPanel({root,argv});
}

const envFile=path.resolve(opt('--config')||path.join(root,'.env'));
const env={...readEnvFile(envFile),...Object.fromEntries(Object.entries(process.env).filter(([k])=>/^(CAMERA_|YOUTUBE_|OUTPUT_URL|MODE$|ENCODER$|UPLOAD_MBPS|VIDEO_BITRATE|MAX_|AUDIO_|STALL_|STARTUP_|POLL_|API_URL|DEVICE_TOKEN|AUTO_START|STATE_DIR|FFMPEG_PATH|FFPROBE_PATH|LOG_LEVEL)/.test(k)))};
const {ok,config,errors,warnings}=loadConfig(env);
config.stateDir=path.resolve(root,config.stateDir);
const secrets=secretsOf(config);

if(flag('--status')){
  const s=createStore(config.stateDir).readStatus();
  console.log(s?JSON.stringify(s,null,2):'No status yet. The agent has not run on this PC.');process.exit(0);
}
if(!ok){
  console.error('The settings file needs a fix before the stream can start:\n');
  for(const e of errors)console.error('  ✗ '+maskSecrets(e,secrets));
  console.error(`\nSettings file: ${envFile}\nCopy .env.example to .env and fill it in.`);
  process.exit(2);
}
const log=createLogger({dir:path.join(config.stateDir,'logs'),level:config.logLevel,secrets});
for(const w of warnings)log.warn(w);

const ver=await ffmpegVersion(config.ffmpegPath);
if(!ver.ok){log.error(ver.error);process.exit(3);}

if(flag('--check')||flag('--dry-run')){
  let code=0;
  console.log(`✓ ffmpeg ${ver.version}`);
  let plan=null;
  try{
    const probe=await probeCamera(config,{major:ver.major});
    plan=buildPlan(probe,config);
    const v=plan.video;
    console.log(`✓ Camera answers: ${v.codec.toUpperCase()} ${v.width}x${v.height} @ ${v.fps} fps${v.sourceBitrateKbps?`, ${v.sourceBitrateKbps} kbps`:''}, audio: ${probe.audio?probe.audio.codec:'none (a silent track will be added)'}`);
    console.log(`✓ Plan: ${plan.mode==='copy'?'send the camera picture as it is (light on the PC)':`re-encode to H.264 ${plan.targetHeight}p ${plan.targetFps} fps at ${plan.targetBitrateKbps} kbps with ${plan.encoder}`}`);
    console.log(`  Internet: ${config.uploadMbps} Mbps upload → the stream may use up to about ${plan.uploadCapKbps} kbps (45%).`);
    for(const w of plan.warnings){console.log('! '+w);}
    if(flag('--dry-run'))console.log('\n'+describeCommand(config.ffmpegPath,buildArgs(plan,config,{ffmpegMajor:ver.major}),secrets));
  }catch(e){console.log('✗ Camera: '+maskSecrets(e.message,secrets));code=1;}
  if(flag('--check')&&!config.outputUrl){
    try{
      const u=new URL(config.youtubeRtmpUrl),port=Number(u.port)||(u.protocol==='rtmps:'?443:1935);
      await new Promise((res,rej)=>{const s=net.connect({host:u.hostname,port,timeout:6000},()=>{s.destroy();res();});s.on('error',rej);s.on('timeout',()=>{s.destroy();rej(new Error('timed out'));});});
      console.log(`✓ YouTube address ${u.hostname}:${port} can be reached`);
    }catch(e){console.log(`✗ YouTube address cannot be reached (${e.message}). Check the internet and any firewall.`);code=1;}
  }
  console.log(code?'\nNot ready. Fix the lines marked ✗ and run the check again.':'\nReady. Start the stream with: node bin/khulna-stream.mjs');
  process.exit(code);
}

const store=createStore(config.stateDir);
const agent=createAgent({config,log,store,ffmpegMajor:ver.major});
const api=config.apiUrl?createApiClient({url:config.apiUrl,token:config.deviceToken}):null;
const ctl=createController({config,agent,api,store,log});
log.info(`Khulna Turf Stream Box agent 1.0.0 · ffmpeg ${ver.version} · ${api?`server link ON (${config.apiUrl})`:'standalone (no server link)'} · ${ctl.initial?'feed ON':'feed OFF until the Owner starts it'}`);
ctl.start();

let closing=false;
const bye=async sig=>{if(closing)return;closing=true;log.info(`${sig} received: closing.`);await ctl.shutdown();process.exit(0);};
process.on('SIGINT',()=>bye('SIGINT'));process.on('SIGTERM',()=>bye('SIGTERM'));
process.on('uncaughtException',e=>log.error('Unexpected error: '+e.message));
process.on('unhandledRejection',e=>log.error('Unexpected error: '+(e?.message||e)));
