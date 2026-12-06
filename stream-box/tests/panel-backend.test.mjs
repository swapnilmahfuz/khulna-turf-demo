import {test,afterEach} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';
import os from 'node:os';
import {startFixture,GOOD_PASSWORD} from './helpers/panel-fixture.mjs';
import {updateEnvFile,buildCameraUrl} from '../src/envfile.mjs';
import {explainError} from '../src/explain.mjs';
import {RTSP_PATHS,scanPort,localHosts,findStream} from '../src/discover.mjs';
import {createAutostart} from '../src/autostart.mjs';
import {toolPaths} from '../src/runtime.mjs';

let fx=null;
afterEach(async()=>{if(fx){await fx.close();fx=null;}});
const call=(f,p,{method='GET',body,token=f.token,headers={}}={})=>fetch(f.base+p,{method,headers:{...(token?{'x-panel-token':token}:{}),...(body!==undefined?{'content-type':'application/json'}:{}),...headers},body:body===undefined?undefined:JSON.stringify(body)});

test('updateEnvFile keeps comments and other keys, replaces, adds, removes',()=>{
  const d=fs.mkdtempSync(path.join(fs.realpathSync(process.env.TMPDIR||'/tmp'),'env-'));const f=path.join(d,'.env');
  fs.writeFileSync(f,'# note\nCAMERA_URL=old\nUPLOAD_MBPS=20\nUPLOAD_MBPS=30\nOTHER=keep me\n');
  updateEnvFile(f,{CAMERA_URL:'rtsp://a',UPLOAD_MBPS:50,NEWKEY:'x y',OTHER:null});
  assert.equal(fs.readFileSync(f,'utf8'),'# note\nCAMERA_URL=rtsp://a\nUPLOAD_MBPS=50\nNEWKEY="x y"\n');
});
test('buildCameraUrl writes a hard password safely',()=>{
  const u=buildCameraUrl({ip:'192.168.1.64',user:'admin',password:'p@ss:w/rd #1'});
  const x=new URL(u);assert.equal(decodeURIComponent(x.password),'p@ss:w/rd #1');assert.equal(x.hostname,'192.168.1.64');assert.equal(x.port,'554');
});
test('explainError gives plain Bangla + English steps and never echoes the raw text',()=>{
  for(const [raw,code] of [['RTSP/1.0 401 Unauthorized','wrong_password'],['Connection refused','camera_off'],['rtmp://a.rtmp.youtube.com/live2/SECRET Broken pipe','youtube_key'],['"ffmpeg" was not found','ffmpeg_missing'],['getaddrinfo ENOTFOUND','internet'],['zzz','unknown']]){
    const x=explainError(raw);assert.equal(x.code,code,raw);assert.ok(/[\u0980-\u09FF]/.test(x.bn));assert.ok(x.en.length>3);assert.ok(x.steps.length>=1);assert.ok(!JSON.stringify(x).includes('SECRET'));
  }
});
test('localHosts: only private /24 networks, leaves out this PC and loopback',()=>{
  const h=localHosts({lo:[{family:'IPv4',address:'127.0.0.1',internal:true}],eth:[{family:'IPv4',address:'192.168.1.10',internal:false}],pub:[{family:'IPv4',address:'8.8.8.8',internal:false}],v6:[{family:'IPv6',address:'fe80::1',internal:false}]});
  assert.equal(h.length,253);assert.ok(!h.includes('192.168.1.10')&&h.includes('192.168.1.64'));
});
test('scanPort finds an open port and ignores closed ones (real sockets)',async()=>{
  const srv=net.createServer(s=>s.destroy());await new Promise(r=>srv.listen(0,'127.0.0.1',r));
  const port=srv.address().port;
  try{assert.deepEqual(await scanPort(['127.0.0.1'],{port,timeoutMs:500}),['127.0.0.1']);}finally{srv.close();}
  assert.deepEqual(await scanPort(['127.0.0.1'],{port,timeoutMs:300}),[]);
});
test('findStream tries paths in order, stops at once on a wrong password, reports a missing path',async()=>{
  const seen=[];
  const okOn='/Streaming/Channels/101';
  const probe=async cfg=>{const p=new URL(cfg.cameraUrl).pathname;seen.push(p);if(p===okOn)return {video:{codec:'h264'}};throw new Error('RTSP 404 Not Found');};
  const r=await findStream({ip:'1.2.3.4',password:'x',probeFn:probe});
  assert.ok(r.ok);assert.equal(r.path,okOn);assert.deepEqual(seen,['/H.264',okOn]);
  const bad=[];const r2=await findStream({ip:'1.2.3.4',password:'x',probeFn:async c=>{bad.push(c.cameraUrl);throw new Error('401 Unauthorized');}});
  assert.equal(r2.why,'wrong_password');assert.equal(bad.length,1);
  const r3=await findStream({ip:'1.2.3.4',password:'x',probeFn:async()=>{throw new Error('404 Not Found');}});
  assert.equal(r3.ok,false);assert.equal(r3.why,'no_path');
  assert.ok(RTSP_PATHS.includes('/H.264'));
});
test('autostart: writes and removes the Startup file on Windows, not supported elsewhere',()=>{
  const d=fs.mkdtempSync(path.join(fs.realpathSync(process.env.TMPDIR||'/tmp'),'su-'));
  const a=createAutostart({startupDir:d,batFile:'C:\\Khulna Turf\\stream-box\\START.bat',platform:'win32'});
  assert.equal(a.isOn(),false);a.enable();assert.equal(a.isOn(),true);
  const t=fs.readFileSync(a.file,'utf8');assert.ok(t.includes('START.bat')&&t.includes(' auto'));
  a.disable();assert.equal(a.isOn(),false);
  const l=createAutostart({startupDir:d,batFile:'x',platform:'linux'});assert.equal(l.supported,false);assert.throws(()=>l.enable());
});
test('toolPaths prefers the .env value, then tools/ffmpeg, then PATH',()=>{
  assert.equal(toolPaths('/r',{FFMPEG_PATH:'/x/ffmpeg'},()=>false).ffmpeg,'/x/ffmpeg');
  assert.ok(toolPaths('/r',{},p=>p.includes('tools'))?.ffmpeg.includes('tools'));
  assert.equal(toolPaths('/r',{},()=>false).ffmpeg,'ffmpeg');
});

test('panel server: token, Host and Origin checks; only listed files are served',async()=>{
  fx=await startFixture();
  assert.equal((await call(fx,'/api/state',{token:null})).status,401);
  assert.equal((await call(fx,'/api/state',{token:'wrong'})).status,401);
  assert.equal((await call(fx,'/api/state')).status,200);
  assert.equal((await call(fx,'/api/state',{headers:{origin:'https://evil.example'}})).status,403);
  // POST without JSON content-type is refused (a plain web form cannot send JSON)
  assert.equal((await fetch(fx.base+'/api/stop',{method:'POST',headers:{'x-panel-token':fx.token,'content-type':'text/plain'},body:'{}'})).status,415);
  // DNS-rebinding style Host header
  const code=await new Promise(res=>{const r=http.request({host:'127.0.0.1',port:fx.port,path:'/',headers:{host:'evil.example'}},x=>{x.resume();res(x.statusCode);});r.end();});
  assert.equal(code,403);
  for(const p of ['/','/panel.js','/panel.css','/logo.svg','/fonts/noto-sans-bengali-bengali-wght-normal.woff2'])assert.equal((await fetch(fx.base+p)).status,200,p);
  for(const p of ['/.env','/../.env','/package.json','/fonts/../../.env','/state/status.json','/%2e%2e/.env'])assert.equal((await fetch(fx.base+p)).status,404,p);
  const html=await (await fetch(fx.base+'/')).text();assert.ok(!html.includes(fx.token));
});
test('panel server listens on 127.0.0.1 only (not on the LAN)',async()=>{fx=await startFixture();assert.equal(fx.server.address().address,'127.0.0.1');});
test('setup flow: scan → camera (wrong then right password) → key → test → start/stop; secrets never leave the PC',async()=>{
  fx=await startFixture();
  let s=await (await call(fx,'/api/state')).json();
  assert.equal(s.ready,false);assert.equal(s.camera.set,false);assert.equal(s.key.set,false);assert.equal(s.ffmpeg.ok,true);
  assert.deepEqual((await (await call(fx,'/api/scan',{method:'POST',body:{}})).json()).cameras,['192.168.1.64']);
  // wrong password: friendly Bangla explanation and nothing is written
  let r=await (await call(fx,'/api/camera',{method:'POST',body:{ip:'192.168.1.64',password:'nope'}})).json();
  assert.equal(r.ok,false);assert.equal(r.explain.code,'wrong_password');assert.ok(!fs.existsSync(fx.envFile)||!fs.readFileSync(fx.envFile,'utf8').includes('CAMERA_URL=rtsp'));
  // bad input
  assert.equal((await (await call(fx,'/api/camera',{method:'POST',body:{ip:'not an ip',password:'x'}})).json()).ok,false);
  assert.equal((await (await call(fx,'/api/camera',{method:'POST',body:{ip:'192.168.1.64',password:''}})).json()).ok,false);
  r=await (await call(fx,'/api/camera',{method:'POST',body:{ip:'192.168.1.64',password:GOOD_PASSWORD}})).json();
  assert.equal(r.ok,true);assert.equal(r.picture,'1920x1080');
  assert.ok(fs.readFileSync(fx.envFile,'utf8').includes(`CAMERA_URL=rtsp://admin:${GOOD_PASSWORD}@192.168.1.64:554/H.264`));
  s=await (await call(fx,'/api/state')).json();assert.equal(s.camera.set,true);assert.equal(s.key.set,false,'the sample key from .env.example is not a real key');assert.equal(s.ready,false);
  // key
  assert.equal((await (await call(fx,'/api/key',{method:'POST',body:{key:'short'}})).json()).ok,false);
  assert.equal((await (await call(fx,'/api/key',{method:'POST',body:{key:' abcd-efgh-ijkl-mnop-qrst '}})).json()).ok,true);
  assert.equal((await call(fx,'/api/speed',{method:'POST',body:{mbps:30}})).status,404,'there is no speed setting any more: the software adapts by itself');
  const env=fs.readFileSync(fx.envFile,'utf8');assert.ok(env.includes('YOUTUBE_STREAM_KEY=abcd-efgh-ijkl-mnop-qrst')&&!/^UPLOAD_MBPS=/m.test(env));assert.ok(env.includes('#AUTO_START=true'),'keeps the template lines, switched off');assert.ok(!/^YOUTUBE_STREAM_KEY=xxxx/m.test(env)&&!/^CAMERA_URL=.*CAMERA_PASSWORD/m.test(env),'sample values are not kept');
  s=await (await call(fx,'/api/state')).json();
  assert.equal(s.ready,true);assert.equal(s.camera.host,'192.168.1.64');assert.equal(s.key.tail,'qrst');
  const everything=JSON.stringify(s)+await (await call(fx,'/api/log')).text();
  assert.ok(!everything.includes(GOOD_PASSWORD)&&!everything.includes('abcd-efgh'),'no secret in what the browser receives');
  // the test page
  const t=await (await call(fx,'/api/check',{method:'POST',body:{}})).json();
  assert.equal(t.ok,true,JSON.stringify(t));assert.deepEqual(t.checks.map(x=>x.id),['ffmpeg','camera','plan','internet','key']);
  assert.ok(!JSON.stringify(t).includes(GOOD_PASSWORD));
  // picture
  const img=await call(fx,'/api/snapshot.jpg');assert.equal(img.status,200);assert.equal(img.headers.get('content-type'),'image/jpeg');
  // start / stop
  assert.equal((await (await call(fx,'/api/start',{method:'POST',body:{}})).json()).ok,true);
  s=await (await call(fx,'/api/state')).json();assert.equal(s.stream.live,true);assert.equal(s.stream.picture,'1920x1080 25fps');
  fx.agent.setReduced(true);s=await (await call(fx,'/api/state')).json();assert.equal(s.stream.reduced,true);
  await call(fx,'/api/stop',{method:'POST',body:{}});
  assert.deepEqual(fx.agent.calls.slice(-2),[true,false]);
});
test('the check page explains each failure in simple words and points to the step to fix',async()=>{
  fx=await startFixture({deps:{tcpCheck:async()=>{throw new Error('ENOTFOUND');},probeCamera:async()=>{throw new Error('RTSP 401 Unauthorized rtsp://admin:GOODPASS@1.2.3.4');}}});
  fs.writeFileSync(fx.envFile,'CAMERA_URL=rtsp://admin:GOODPASS@192.168.1.64:554/H.264\n');await fx.runtime.reload();
  const t=await (await call(fx,'/api/check',{method:'POST',body:{}})).json();
  assert.equal(t.ok,false);
  const by=Object.fromEntries(t.checks.map(x=>[x.id,x]));
  assert.equal(by.camera.explain.code,'wrong_password');assert.equal(by.camera.step,2);assert.equal(by.internet.explain.code,'internet');assert.equal(by.key.step,3);
  assert.ok(!JSON.stringify(t).includes('GOODPASS'));
});
test('a stream problem is shown as a plain explanation, and autostart toggles the Startup file',async()=>{
  fx=await startFixture();
  fs.writeFileSync(fx.envFile,'CAMERA_URL=rtsp://admin:pw12@192.168.1.64:554/H.264\nYOUTUBE_STREAM_KEY=abcd-efgh-ijkl\n');await fx.runtime.reload();
  await call(fx,'/api/start',{method:'POST',body:{}});fx.agent.fail('ffmpeg: Connection refused');
  let s=await (await call(fx,'/api/state')).json();assert.equal(s.stream.problem.code,'camera_off');
  assert.equal(s.autostart.supported,true);assert.equal(s.autostart.on,false);
  await call(fx,'/api/autostart',{method:'POST',body:{on:true}});assert.ok(fs.existsSync(path.join(fx.startupDir,'KhulnaTurfStream.vbs')));
  s=await (await call(fx,'/api/state')).json();assert.equal(s.autostart.on,true);
  await call(fx,'/api/autostart',{method:'POST',body:{on:false}});assert.ok(!fs.existsSync(path.join(fx.startupDir,'KhulnaTurfStream.vbs')));
});
test('panel files: Bangla font is bundled, all text is Bangla first, no external requests',()=>{
  const dir=path.resolve(import.meta.dirname,'..','panel');
  for(const f of ['fonts/noto-sans-bengali-bengali-wght-normal.woff2','fonts/OFL-LICENSE.txt','index.html','panel.js','panel.css'])assert.ok(fs.existsSync(path.join(dir,f)),f);
  const all=['index.html','panel.js','panel.css'].map(f=>fs.readFileSync(path.join(dir,f),'utf8')).join('\n');
  assert.ok(!/https?:\/\/(?!studio\.youtube)[a-z]/i.test(all.replace(/http:\/\/www\.w3\.org\/2000\/svg/g,'')),'no external address');
  assert.ok(/[\u0980-\u09FF]{10}/.test(all));
});

test('the panel opens like a program window: Edge or Chrome in app mode, else the default browser',async()=>{
  const {windowCommand}=await import('../src/panel-main.mjs');
  const env={'ProgramFiles(x86)':'C:\\Program Files (x86)',ProgramFiles:'C:\\Program Files',LOCALAPPDATA:'C:\\Users\\a\\AppData\\Local'};
  const edge='C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
  let [cmd,args]=windowCommand('http://127.0.0.1:4455/#t=ab',{platform:'win32',env,exists:f=>f===edge});
  assert.equal(cmd,edge);assert.ok(args.includes('--app=http://127.0.0.1:4455/#t=ab'));
  [cmd,args]=windowCommand('http://x/',{platform:'win32',env,exists:f=>/chrome\.exe$/.test(f)});
  assert.match(cmd,/chrome\.exe$/);
  [cmd]=windowCommand('http://x/',{platform:'win32',env,exists:()=>false});
  assert.equal(cmd,'rundll32');
  assert.equal(windowCommand('http://x/',{platform:'linux'})[0],'xdg-open');
});

test('autostart can start the installed program hidden (no black window)',()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-as-'));
  const a=createAutostart({startupDir:dir,batFile:'C:\\App\\run.cmd',hidden:true,platform:'win32'});a.enable();
  assert.match(fs.readFileSync(a.file,'utf8'),/run\.cmd"" auto""", 0, False/);
  const b=createAutostart({startupDir:dir,batFile:'C:\\App\\START.bat',platform:'win32'});b.enable();
  assert.match(fs.readFileSync(b.file,'utf8'),/START\.bat"" auto""", 7, False/);
});
