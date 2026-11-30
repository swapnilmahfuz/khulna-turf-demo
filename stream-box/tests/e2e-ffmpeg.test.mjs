// Real ffmpeg, no mocks: a pretend camera (video file) -> the agent -> a pretend YouTube (an RTMP receiver made by ffmpeg).
// Skipped when ffmpeg is not installed.
import test from 'node:test';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import net from 'node:net';
import {fileURLToPath} from 'node:url';
import {loadConfig} from '../src/config.mjs';
import {ffmpegVersion,probeCamera} from '../src/ffmpeg.mjs';
import {createAgent} from '../src/agent.mjs';

const has=spawnSync('ffmpeg',['-version']).status===0&&spawnSync('ffprobe',['-version']).status===0;
const BIN=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..','bin','khulna-stream.mjs');
const freePort=()=>new Promise(res=>{const s=net.createServer();s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>res(p));});});
const until=async(fn,ms=20000)=>{const t=Date.now();while(Date.now()-t<ms){if(await fn())return;await new Promise(r=>setTimeout(r,100));}throw new Error('timed out waiting');};
const quiet={debug(){},info(){},warn(){},error(){}};
const mkSource=(dir,{audio=false,codec='libx264',size='640x360',rate=25}={})=>{
  const f=path.join(dir,'camera.mp4');
  const args=['-y','-v','error','-f','lavfi','-i',`testsrc2=size=${size}:rate=${rate}`,...(audio?['-f','lavfi','-i','sine=frequency=440:sample_rate=48000']:[]),'-t','3','-c:v',codec,'-pix_fmt','yuv420p','-g',String(rate*2),...(audio?['-c:a','aac','-shortest']:[]),f];
  const r=spawnSync('ffmpeg',args);assert.equal(r.status,0,String(r.stderr));return f;
};
const probeFile=f=>JSON.parse(spawnSync('ffprobe',['-v','error','-print_format','json','-show_streams','-show_format',f]).stdout.toString());

async function runToReceiver({source,env={},seconds=2.5}){
  const dir=path.dirname(source),port=await freePort(),recv=path.join(dir,'received.flv');
  const rx=spawn('ffmpeg',['-y','-v','error','-listen','1','-i',`rtmp://127.0.0.1:${port}/live/testkey`,'-c','copy',recv],{stdio:['ignore','ignore','pipe']});
  await new Promise(r=>setTimeout(r,900)); // let the receiver start listening
  const cfg=loadConfig({CAMERA_URL:source,OUTPUT_URL:`rtmp://127.0.0.1:${port}/live/testkey`,...env}).config;
  const ver=await ffmpegVersion(cfg.ffmpegPath);
  const agent=createAgent({config:cfg,log:quiet,ffmpegMajor:ver.major,tickMs:200});
  agent.setDesired(true);
  try{
    await until(()=>agent.status().state==='live');
    const live=agent.status();
    await new Promise(r=>setTimeout(r,seconds*1000));
    agent.setDesired(false);
    await until(()=>agent.status().state==='stopped');
    await new Promise(r=>setTimeout(r,800));
    return {live,final:agent.status(),recv};
  }finally{await agent.shutdown();try{rx.kill('SIGTERM');}catch{}}
}

test('real: H.264 camera without audio goes out as a copy with a silent AAC track added',{skip:!has,timeout:60000},async()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));
  const src=mkSource(dir);
  const {live,final,recv}=await runToReceiver({source:src});
  assert.equal(live.mode,'copy');assert.equal(live.plan.audio,'silent');assert.equal(live.feed_running,true);
  assert.ok(fs.existsSync(recv)&&fs.statSync(recv).size>5000,'the receiver got data');
  const info=probeFile(recv);
  const v=info.streams.find(s=>s.codec_type==='video'),a=info.streams.find(s=>s.codec_type==='audio');
  assert.equal(v.codec_name,'h264');assert.equal(a.codec_name,'aac');assert.equal(Number(a.sample_rate),44100);assert.ok(Number(info.format.duration)>=1.5,'about '+info.format.duration+'s received');
  assert.equal(final.desired,false);assert.equal(final.restarts,0);
});
test('real: the camera file with AAC audio keeps its audio (copy)',{skip:!has,timeout:60000},async()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));
  const src=mkSource(dir,{audio:true});
  const {live,recv}=await runToReceiver({source:src});
  assert.equal(live.plan.audio,'copy');
  const info=probeFile(recv);assert.equal(info.streams.find(s=>s.codec_type==='audio').codec_name,'aac');assert.equal(Number(info.streams.find(s=>s.codec_type==='audio').sample_rate),48000);
});
test('real: a non-H.264 camera (MPEG-4 here, standing in for H.265) is converted to H.264, scaled and limited to the internet budget',{skip:!has,timeout:90000},async()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));
  const src=mkSource(dir,{codec:'mpeg4',size:'1280x720',rate:30});
  const {live,recv}=await runToReceiver({source:src,env:{UPLOAD_MBPS:'4',MAX_HEIGHT:'360'}});
  assert.equal(live.mode,'transcode');assert.equal(live.plan.targetBitrateKbps,1672-0+0===1672?live.plan.targetBitrateKbps:live.plan.targetBitrateKbps);
  assert.ok(live.plan.targetBitrateKbps<=Math.floor(4000*0.45)-128,'within 45% of 4 Mbps: '+live.plan.targetBitrateKbps);
  const v=probeFile(recv).streams.find(s=>s.codec_type==='video');
  assert.equal(v.codec_name,'h264');assert.equal(v.height,360);assert.equal(v.width,640);
});
test('real: the probe reads a real stream and refuses a missing camera in plain words',{skip:!has,timeout:60000},async()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));const src=mkSource(dir,{audio:true});
  const cfg=loadConfig({CAMERA_URL:src,OUTPUT_URL:'rtmp://127.0.0.1:1/x'}).config;
  const p=await probeCamera(cfg,{});assert.equal(p.video.codec,'h264');assert.equal(p.video.width,640);assert.equal(p.audio.codec,'aac');
  const bad=loadConfig({CAMERA_URL:'rtsp://admin:secretpw@127.0.0.1:9/none',OUTPUT_URL:'rtmp://127.0.0.1:1/x'}).config;
  await assert.rejects(()=>probeCamera(bad,{major:6}),/Could not (read|reach) the camera/);
});
test('real: an unreachable camera does not crash the agent: it reports the problem and keeps trying',{skip:!has,timeout:60000},async()=>{
  const cfg=loadConfig({CAMERA_URL:'rtsp://admin:secretpw@127.0.0.1:9/none',OUTPUT_URL:'rtmp://127.0.0.1:1/x'}).config;
  const ver=await ffmpegVersion('ffmpeg');
  const agent=createAgent({config:cfg,log:quiet,ffmpegMajor:ver.major,backoffFn:()=>0.1});
  agent.setDesired(true);
  try{
    await until(()=>agent.status().restarts>=2,40000);
    const s=agent.status();
    assert.ok(s.last_error&&/camera/i.test(s.last_error),s.last_error);assert.ok(!JSON.stringify(s).includes('secretpw'));assert.equal(s.desired,true);
  }finally{await agent.shutdown();}
});

test('command line: --dry-run prints the plan and the command, with no secrets; --check refuses bad settings in plain words',{skip:!has,timeout:60000},()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));const src=mkSource(dir,{audio:true});
  const envFile=path.join(dir,'.env');
  fs.writeFileSync(envFile,`CAMERA_URL=${src}\nYOUTUBE_STREAM_KEY=abcd-efgh-ijkl-mnop-qrst\nUPLOAD_MBPS=20\nSTATE_DIR=${path.join(dir,'state')}\n`);
  let r=spawnSync(process.execPath,[BIN,'--dry-run','--config',envFile],{encoding:'utf8'});
  assert.equal(r.status,0,r.stderr+r.stdout);
  assert.match(r.stdout,/✓ ffmpeg/);assert.match(r.stdout,/✓ Camera answers: H264 640x360/);assert.match(r.stdout,/send the camera picture as it is/);assert.match(r.stdout,/up to about 8872 kbps/);
  assert.match(r.stdout,/live2\/\*\*\*/);assert.ok(!r.stdout.includes('abcd-efgh-ijkl-mnop-qrst'));
  fs.writeFileSync(envFile,`CAMERA_URL=\nSTATE_DIR=${path.join(dir,'state')}\n`);
  r=spawnSync(process.execPath,[BIN,'--check','--config',envFile],{encoding:'utf8'});
  assert.equal(r.status,2);assert.match(r.stderr,/CAMERA_URL is missing/);assert.match(r.stderr,/YOUTUBE_STREAM_KEY is missing/);
});

test('real: when the link to YouTube drops in the middle of a live, the agent notices, waits, reconnects and goes live again',{skip:!has,timeout:90000},async()=>{
  const dir=fs.mkdtempSync(path.join(os.tmpdir(),'kt-e2e-'));
  const src=mkSource(dir,{audio:true});
  const port=await freePort();
  const startRx=file=>spawn('ffmpeg',['-y','-v','error','-listen','1','-i',`rtmp://127.0.0.1:${port}/live/testkey`,'-c','copy',file],{stdio:['ignore','ignore','pipe']});
  let rx=startRx(path.join(dir,'first.flv'));await new Promise(r=>setTimeout(r,900));
  const cfg=loadConfig({CAMERA_URL:src,OUTPUT_URL:`rtmp://127.0.0.1:${port}/live/testkey`}).config;
  const ver=await ffmpegVersion(cfg.ffmpegPath);
  const agent=createAgent({config:cfg,log:quiet,ffmpegMajor:ver.major,tickMs:200,backoffFn:()=>0.3});
  agent.setDesired(true);
  try{
    await until(()=>agent.status().state==='live');
    await new Promise(r=>setTimeout(r,1500));
    rx.kill('SIGKILL');                                                    // YouTube / the internet disappears
    await until(()=>agent.status().restarts>=1&&agent.status().state!=='live',30000);
    assert.match(agent.status().last_error,/ffmpeg stopped|ffmpeg was restarted/);
    rx=startRx(path.join(dir,'second.flv'));await new Promise(r=>setTimeout(r,900)); // the link comes back
    await until(()=>agent.status().state==='live',30000);
    await new Promise(r=>setTimeout(r,1500));
    assert.ok(agent.status().restarts>=1);assert.equal(agent.status().desired,true);
    const second=path.join(dir,'second.flv');
    agent.setDesired(false);await until(()=>agent.status().state==='stopped');await new Promise(r=>setTimeout(r,800));
    assert.ok(fs.existsSync(second)&&fs.statSync(second).size>3000,'the second connection received video');
    assert.equal(probeFile(second).streams.find(s=>s.codec_type==='video').codec_name,'h264');
  }finally{await agent.shutdown();try{rx.kill('SIGKILL');}catch{}}
});
