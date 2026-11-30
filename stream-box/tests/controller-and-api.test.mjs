import test from 'node:test';
import assert from 'node:assert/strict';
import {createController} from '../src/controller.mjs';
import {createApiClient,desiredFrom} from '../src/api.mjs';

const cfg=(o={})=>({autoStart:true,pollSeconds:10,...o});
function fakeAgent(desired=false){const calls=[];let d=desired;return {calls,status:()=>({desired:d,state:d?'live':'stopped'}),setDesired:(x,o)=>{d=x;calls.push([x,o]);},shutdown:async()=>{calls.push(['shutdown']);}};}
const quietLog=()=>{const l=[];return {l,info:m=>l.push(['info',m]),warn:m=>l.push(['warn',m]),error:m=>l.push(['error',m])};};
const json=(body,status=200)=>({ok:status>=200&&status<300,status,json:async()=>body});

test('without a server the feed starts by itself (AUTO_START) and is not remembered as a command',()=>{
  const a=fakeAgent();const c=createController({config:cfg({autoStart:true}),agent:a,log:quietLog()});c.start();
  assert.deepEqual(a.calls,[[true,{persistChoice:false}]]);
  const b=fakeAgent();createController({config:cfg({autoStart:false}),agent:b,log:quietLog()}).start();assert.deepEqual(b.calls,[[false,{persistChoice:false}]]);
});
test('with a server: waits for the Owner (off), but after a reboot resumes what the Owner last asked',()=>{
  const api={getCommands:async()=>[],sendHeartbeat:async()=>{}};
  const off=createController({config:cfg({autoStart:false}),agent:fakeAgent(),api,store:{readDesired:()=>null},log:quietLog(),setIntervalFn:()=>1});
  assert.equal(off.initial,false);
  const on=createController({config:cfg({autoStart:false}),agent:fakeAgent(),api,store:{readDesired:()=>true},log:quietLog(),setIntervalFn:()=>1});
  assert.equal(on.initial,true);
  assert.equal(createController({config:cfg({autoStart:false}),agent:fakeAgent(),api,store:{readDesired:()=>false},log:quietLog(),setIntervalFn:()=>1}).initial,false);
});
test('start_feed / stop_feed commands switch the feed; the last command wins; no command changes nothing',async()=>{
  const a=fakeAgent(false);let cmds=[];const api={getCommands:async()=>cmds,sendHeartbeat:async()=>{}};
  const c=createController({config:cfg(),agent:a,api,log:quietLog(),setIntervalFn:()=>1});
  cmds=[];await c.poll();assert.deepEqual(a.calls,[]);
  cmds=[{id:1,command:'start_feed'}];await c.poll();assert.deepEqual(a.calls,[[true,{persistChoice:true}]]);
  await c.poll();assert.equal(a.calls.length,1);                                    // same command again: nothing more to do
  cmds=[{id:2,command:'start_feed'},{id:3,command:'stop_feed'}];await c.poll();assert.deepEqual(a.calls.at(-1),[false,{persistChoice:true}]);
});
test('a server that cannot be reached never switches a running stream off; one warning per outage; heartbeat tried anyway',async()=>{
  const a=fakeAgent(true);const log=quietLog();let beats=0,fail=true;
  const api={getCommands:async()=>{if(fail)throw new Error('fetch failed');return [];},sendHeartbeat:async s=>{beats++;if(fail)throw new Error('x');}};
  const c=createController({config:cfg(),agent:a,api,log,setIntervalFn:()=>1});
  await c.poll();await c.poll();await c.poll();
  assert.deepEqual(a.calls,[]);assert.equal(log.l.filter(x=>x[0]==='warn').length,1);assert.equal(beats,3);
  fail=false;await c.poll();assert.ok(log.l.some(x=>/reachable again/.test(x[1])));
});
test('polling runs on a timer and stops on shutdown',async()=>{
  const a=fakeAgent();const api={getCommands:async()=>[],sendHeartbeat:async()=>{}};let ticks=null,cleared=false;
  const c=createController({config:cfg({pollSeconds:7}),agent:a,api,log:quietLog(),setIntervalFn:(f,ms)=>{ticks={f,ms};return 42;},clearIntervalFn:id=>{cleared=id===42;}});
  c.start();assert.equal(ticks.ms,7000);await c.shutdown();assert.equal(cleared,true);assert.ok(a.calls.some(x=>x[0]==='shutdown'));
});

test('API client sends the device token, reads commands, ignores unknown ones',async()=>{
  const seen=[];const fetchFn=async(url,init)=>{seen.push({url,init});return json({commands:[{id:1,command:'start_feed'},{id:2,command:'format_disk'},null,{id:3,command:'stop_feed'}]});};
  const api=createApiClient({url:'https://app.example.com',token:'tok-123456',fetchFn});
  const cmds=await api.getCommands();
  assert.deepEqual(cmds,[{id:1,command:'start_feed'},{id:3,command:'stop_feed'}]);
  assert.equal(seen[0].url,'https://app.example.com/api/device/commands');assert.equal(seen[0].init.headers.Authorization,'Bearer tok-123456');
  assert.equal(desiredFrom(cmds),false);assert.equal(desiredFrom([]),null);assert.equal(desiredFrom([{command:'start_feed'}]),true);
});
test('API client: heartbeat is a JSON POST; refused token and server errors are clear',async()=>{
  const seen=[];let status=200;const fetchFn=async(url,init)=>{seen.push({url,init});return json({commands:[]},status);};
  const api=createApiClient({url:'https://app.example.com',token:'tok-123456',fetchFn});
  await api.sendHeartbeat({feed_running:true,state:'live',bitrate_kbps:2000});
  assert.equal(seen[0].url,'https://app.example.com/api/device/heartbeat');assert.equal(seen[0].init.method,'POST');assert.equal(seen[0].init.headers['Content-Type'],'application/json');
  assert.deepEqual(JSON.parse(seen[0].init.body),{feed_running:true,state:'live',bitrate_kbps:2000});
  status=401;await assert.rejects(()=>api.getCommands(),/refused the device token/);
  status=503;await assert.rejects(()=>api.getCommands(),/answered 503/);
  assert.deepEqual(await createApiClient({url:'https://x',token:'t',fetchFn:async()=>json({})}).getCommands(),[]);
});
