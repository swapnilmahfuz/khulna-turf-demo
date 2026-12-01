import test,{afterEach} from 'node:test';
import assert from 'node:assert/strict';
import {EventEmitter} from 'node:events';
import {loadConfig} from '../src/config.mjs';
import {parseProbe} from '../src/plan.mjs';
import {createAgent} from '../src/agent.mjs';

const KEY='abcd-efgh-ijkl-mnop-qrst',PASS='S3cr3t!pw';
const baseEnv={CAMERA_URL:`rtsp://admin:${PASS}@192.168.1.64:554/H.264`,YOUTUBE_STREAM_KEY:KEY};
const probe=()=>parseProbe({streams:[{codec_type:'video',codec_name:'h264',width:1920,height:1080,avg_frame_rate:'25/1',bit_rate:'4096000'},{codec_type:'audio',codec_name:'aac',sample_rate:'44100'}]});
const quiet={debug(){},info(){},warn(){},error(){}};
const opened=[];
afterEach(async()=>{await Promise.all(opened.splice(0).map(a=>a.shutdown().catch(()=>{})));}); // a failing test must never leave an agent running
const until=async(fn,ms=3000)=>{const t=Date.now();while(Date.now()-t<ms){if(fn())return;await new Promise(r=>setTimeout(r,10));}throw new Error('condition not met in time');};
function fakeChild(){
  const c=new EventEmitter();c.stdout=new EventEmitter();c.stderr=new EventEmitter();c.signals=[];
  c.kill=sig=>{c.signals.push(sig);setImmediate(()=>c.emit('close',null,sig));return true;};
  c.exit=code=>c.emit('close',code,null);
  c.progress=(frame,speed='1.0')=>c.stdout.emit('data',`frame=${frame}\nbitrate=2000.0kbits/s\nout_time_us=${frame*40000}\nspeed=${speed}x\nprogress=continue\n`);
  return c;
}
function mk(extra={},cfgExtra={}){
  const cfg=loadConfig({...baseEnv,...cfgExtra}).config;
  const children=[],logs=[],desiredWrites=[],statusWrites=[];
  const log={debug(){},info:m=>logs.push(['info',m]),warn:m=>logs.push(['warn',m]),error:m=>logs.push(['error',m])};
  const store={writeDesired:d=>desiredWrites.push(d),writeStatus:s=>statusWrites.push(s)};
  const backoffCalls=[];
  const agent=createAgent({config:cfg,log,store,ffmpegMajor:6,tickMs:20,killGraceMs:50,
    spawnFn:()=>{const c=fakeChild();children.push(c);return c;},probeFn:async()=>probe(),backoffFn:a=>{backoffCalls.push(a);return 0.02;},...extra});
  opened.push(agent);
  return {agent,children,logs,desiredWrites,statusWrites,backoffCalls,cfg};
}

test('it goes live when ffmpeg starts sending frames',async()=>{
  const {agent,children,logs}=mk();
  assert.equal(agent.status().state,'stopped');
  agent.setDesired(true);
  await until(()=>children.length===1);
  assert.notEqual(agent.status().state,'live');
  children[0].progress(5);
  assert.equal(agent.status().state,'live');assert.equal(agent.status().feed_running,true);assert.equal(agent.status().bitrate_kbps,2000);assert.equal(agent.status().mode,'copy');
  assert.ok(logs.some(l=>/LIVE/.test(l[1])));assert.ok(logs.some(l=>/Starting: ffmpeg/.test(l[1])));
  await agent.shutdown();
});
test('a crash is followed by a restart; the error is shown and secrets in it are hidden',async()=>{
  const {agent,children}=mk();
  agent.setDesired(true);await until(()=>children.length===1);
  children[0].progress(3);
  children[0].stderr.emit('data',`[tcp] Connection to rtmp://a.rtmp.youtube.com/live2/${KEY} failed; rtsp://admin:${PASS}@192.168.1.64 reset\n`);
  children[0].exit(1);
  await until(()=>children.length===2);
  const s=agent.status();
  assert.equal(s.restarts,1);assert.match(s.last_error,/ffmpeg stopped \(code 1\)/);
  assert.ok(!s.last_error.includes(KEY)&&!s.last_error.includes(PASS),s.last_error);assert.match(s.last_error,/\*\*\*/);
  children[1].progress(2);await until(()=>agent.status().state==='live');
  await agent.shutdown();
});
test('a picture that freezes is detected and ffmpeg is restarted',async()=>{
  const {agent,children}=mk({},{STALL_SECONDS:'10'});
  // the agent itself takes seconds from config; shorten for the test
  const m=mk({}, {});
  m.cfg.stallSeconds=0.15;
  const a=createAgent({config:m.cfg,log:{debug(){},info(){},warn(){},error(){}},ffmpegMajor:6,tickMs:20,killGraceMs:50,spawnFn:()=>{const c=fakeChild();m.children.push(c);return c;},probeFn:async()=>probe(),backoffFn:()=>0.02});
  opened.push(a);a.setDesired(true);await until(()=>m.children.length===1);
  m.children[0].progress(1);await until(()=>a.status().state==='live');
  await until(()=>m.children[0].signals.includes('SIGTERM'));            // no new frames for 0.15 s → killed
  await until(()=>m.children.length===2);
  assert.match(a.status().last_error,/picture stopped/);
  await a.shutdown();await agent.shutdown();
});
test('if ffmpeg never starts sending, it is restarted after the start-up time',async()=>{
  const m=mk();m.cfg.startupSeconds=0.15;
  const a=createAgent({config:m.cfg,log:{debug(){},info(){},warn(){},error(){}},ffmpegMajor:6,tickMs:20,killGraceMs:50,spawnFn:()=>{const c=fakeChild();m.children.push(c);return c;},probeFn:async()=>probe(),backoffFn:()=>0.02});
  opened.push(a);a.setDesired(true);await until(()=>m.children.length===2);
  assert.ok(m.children[0].signals.includes('SIGTERM'));assert.match(a.status().last_error,/did not start sending/);
  await a.shutdown();
});
test('switching the feed off stops ffmpeg and does not restart; the choice is remembered. Closing the program does not forget it',async()=>{
  const {agent,children,desiredWrites}=mk();
  agent.setDesired(true);await until(()=>children.length===1);children[0].progress(2);
  agent.setDesired(false);
  await until(()=>agent.status().state==='stopped');
  assert.ok(children[0].signals.includes('SIGTERM'));assert.equal(children.length,1);assert.equal(agent.status().desired,false);
  assert.deepEqual(desiredWrites,[true,false]);
  // shutdown while live: no desired write
  const m=mk();m.agent.setDesired(true,{persistChoice:false});await until(()=>m.children.length===1);m.children[0].progress(1);
  await m.agent.shutdown();assert.deepEqual(m.desiredWrites,[]);assert.equal(m.agent.status().state,'stopped');
});
test('an unreachable camera is retried with growing pauses; a good attempt then works',async()=>{
  let n=0;const m=mk({probeFn:async()=>{n++;if(n<3)throw new Error('Could not reach the camera in time (timed out).');return probe();}});
  m.agent.setDesired(true);await until(()=>m.children.length===1);
  assert.equal(n,3);assert.deepEqual(m.backoffCalls.slice(0,2),[0,1]);
  assert.ok(m.logs.some(l=>l[0]==='error'&&/Could not reach the camera/.test(l[1])));
  await m.agent.shutdown();
});
test('after a long good run the pauses start again from the short one',async()=>{
  let t=0;const m=mk({now:()=>t});
  m.agent.setDesired(true);
  await until(()=>m.children.length===1);m.children[0].exit(1);                      // quick crash → attempt 0
  await until(()=>m.children.length===2);m.children[1].exit(1);                      // quick crash → attempt 1
  await until(()=>m.children.length===3);m.children[2].progress(1);                  // live at t=0
  t=61000;m.children[2].progress(2);m.children[2].exit(1);                           // lived 61 s → resets
  await until(()=>m.children.length===4);
  assert.deepEqual(m.backoffCalls.slice(0,3),[0,1,0]);
  await m.agent.shutdown();
});
test('too-slow encoding is flagged as degraded once, and cleared when speed recovers',async()=>{
  const {agent,children,logs}=mk();agent.setDesired(true);await until(()=>children.length===1);
  for(let i=1;i<=7;i++)children[0].progress(i,'0.50');
  assert.equal(agent.status().degraded,true);assert.equal(logs.filter(l=>/too slow/.test(l[1])).length,1);
  children[0].progress(8,'1.00');assert.equal(agent.status().degraded,false);
  await agent.shutdown();
});
test('status is written for other tools and carries what the Owner needs to see',async()=>{
  const {agent,children,statusWrites}=mk();agent.setDesired(true);await until(()=>children.length===1);children[0].progress(4);
  const s=agent.status();
  for(const k of ['state','feed_running','desired','uptime_s','restarts','bitrate_kbps','speed','last_error','plan','agent_version'])assert.ok(k in s,k);
  assert.equal(s.plan.mode,'copy');assert.equal(s.plan.audio,'copy');assert.equal(JSON.stringify(s).includes(KEY),false);assert.equal(JSON.stringify(s).includes(PASS),false);
  assert.ok(statusWrites.length>0&&statusWrites.at(-1).state==='live');
  await agent.shutdown();
});

test('copy mode (no frame counter) still counts as live as soon as output time moves',async()=>{
  const {agent,children}=mk();agent.setDesired(true);await until(()=>children.length===1);
  children[0].stdout.emit('data','bitrate=N/A\ntotal_size=0\nout_time_us=N/A\nspeed=N/A\nprogress=continue\n');
  assert.notEqual(agent.status().state,'live');                               // first block has nothing yet
  children[0].stdout.emit('data','bitrate= 806.2kbits/s\ntotal_size=100781\nout_time_us=1000000\nspeed=1.99x\nprogress=continue\n');
  assert.equal(agent.status().state,'live');assert.equal(agent.status().bitrate_kbps,806);
});
test('a frozen picture is detected even while ffmpeg keeps printing the same progress',async()=>{
  const m=mk();m.cfg.stallSeconds=0.2;
  const a=createAgent({config:m.cfg,log:quiet,ffmpegMajor:6,tickMs:20,killGraceMs:50,spawnFn:()=>{const c=fakeChild();m.children.push(c);return c;},probeFn:async()=>probe(),backoffFn:()=>0.02});
  opened.push(a);a.setDesired(true);await until(()=>m.children.length===1);
  const c=m.children[0];c.progress(5);await until(()=>a.status().state==='live');
  const timer=setInterval(()=>c.stdout.emit('data','frame=5\nbitrate=2000.0kbits/s\ntotal_size=5000\nout_time_us=200000\nspeed=1.0x\nprogress=continue\n'),30);   // same numbers again and again
  try{await until(()=>c.signals.includes('SIGTERM'));await until(()=>a.status().last_error);}finally{clearInterval(timer);}   // the message is set once ffmpeg has really ended
  assert.match(a.status().last_error,/picture stopped/);
});

/* ---- automatic picture quality ---- */
function mkQ(cfgExtra={}){
  let t=1_000_000;const spawned=[];
  const m=mk({now:()=>t,adaptSlowMs:20000,adaptUpMs:600000,spawnFn:(bin,args)=>{const c=fakeChild();m.children.push(c);spawned.push(args);return c;}},cfgExtra);
  return {...m,spawned,advance:ms=>{t+=ms;}};
}
const vcodec=args=>args[args.indexOf('-c:v')+1];
const kbpsOf=args=>{const i=args.indexOf('-b:v');return i<0?null:Number(args[i+1].replace('k',''));};

test('quality: a slow internet lowers the picture quality by itself, and the stream restarts straight away',async()=>{
  const {agent,children,spawned,advance}=mkQ();
  agent.setDesired(true);await until(()=>children.length===1);
  assert.equal(vcodec(spawned[0]),'copy');assert.equal(agent.status().quality.level,0);
  children[0].progress(5,'1.0');
  children[0].progress(6,'0.6');advance(10000);children[0].progress(7,'0.6');
  assert.equal(children[0].signals.length,0,'not yet: only 10 s of slowness');
  advance(11000);children[0].progress(8,'0.6');
  await until(()=>children[0].signals.length>0);
  await until(()=>children.length===2);
  const s=agent.status();assert.equal(s.quality.level,1);assert.equal(s.quality.reduced,true);assert.equal(s.last_error,null,'this is not shown as a problem');
  assert.equal(vcodec(spawned[1]),'libx264');assert.ok(kbpsOf(spawned[1])>=500&&kbpsOf(spawned[1])<=6000);
  await agent.shutdown();
});
test('quality: a short dip (speed recovers in time) changes nothing',async()=>{
  const {agent,children,advance}=mkQ();
  agent.setDesired(true);await until(()=>children.length===1);
  children[0].progress(5,'1.0');children[0].progress(6,'0.7');advance(15000);children[0].progress(7,'0.7');advance(3000);children[0].progress(8,'1.0');advance(30000);children[0].progress(9,'1.0');
  await new Promise(r=>setTimeout(r,80));
  assert.equal(children[0].signals.length,0);assert.equal(agent.status().quality.level,0);
  await agent.shutdown();
});
test('quality: keeps stepping down while it stays slow, never below the last step, each step sends less',async()=>{
  const {agent,children,spawned,advance}=mkQ();
  agent.setDesired(true);
  const rates=[];
  for(let i=0;i<5;i++){
    await until(()=>children.length===i+1);
    const c=children[i];c.progress(5,'1.0');
    c.progress(6,'0.5');advance(21000);c.progress(7,'0.5');
    if(i<4)await until(()=>children.length===i+2);
    rates.push(kbpsOf(spawned[i]));
  }
  await new Promise(r=>setTimeout(r,80));
  assert.equal(agent.status().quality.level,4);assert.equal(agent.status().quality.max,4);
  const sent=rates.filter(Boolean);assert.ok(sent.length>=4);for(let i=1;i<sent.length;i++)assert.ok(sent[i]<=sent[i-1],sent.join());
  await agent.shutdown();
});
test('quality: after a good quiet while it tries one step better; if that fails it waits twice as long',async()=>{
  const {agent,children,advance}=mkQ();
  agent.setDesired(true);await until(()=>children.length===1);
  children[0].progress(5,'1.0');children[0].progress(6,'0.5');advance(21000);children[0].progress(7,'0.5');
  await until(()=>children.length===2);assert.equal(agent.status().quality.level,1);
  children[1].progress(3,'1.0');advance(300000);children[1].progress(4,'1.0');
  await new Promise(r=>setTimeout(r,80));assert.equal(children[1].signals.length,0,'5 minutes is not enough');
  advance(310000);children[1].progress(5,'1.0');   // past 10 minutes of a smooth picture (ffmpeg keeps printing progress)
  await until(()=>children[1].signals.length>0);await until(()=>children.length===3);
  assert.equal(agent.status().quality.level,0,'tried the better step');
  // the better step is slow again → back down, and the next try is after 20 minutes
  children[2].progress(3,'1.0');children[2].progress(4,'0.5');advance(21000);children[2].progress(5,'0.5');
  await until(()=>children.length===4);assert.equal(agent.status().quality.level,1);
  children[3].progress(3,'1.0');advance(700000);children[3].progress(4,'1.0');
  await new Promise(r=>setTimeout(r,80));assert.equal(children[3].signals.length,0,'11 minutes is no longer enough: it waits 20');
  advance(600000);children[3].progress(5,'1.0');
  await until(()=>children[3].signals.length>0);
  await agent.shutdown();
});
test('quality: MODE=copy (the Owner asked for the picture as it is) is never changed',async()=>{
  const {agent,children,advance}=mkQ({MODE:'copy'});
  agent.setDesired(true);await until(()=>children.length===1);
  children[0].progress(5,'1.0');children[0].progress(6,'0.4');advance(60000);children[0].progress(7,'0.4');
  await new Promise(r=>setTimeout(r,80));
  assert.equal(children[0].signals.length,0);assert.equal(agent.status().quality.max,0);
  await agent.shutdown();
});
