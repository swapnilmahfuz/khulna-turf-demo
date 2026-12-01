import test from 'node:test';
import assert from 'node:assert/strict';
import {loadConfig} from '../src/config.mjs';
import {parseProbe,configForQuality,buildPlan,buildArgs,bitrateCapKbps,recommendedBitrateKbps,describeCommand,ProgressParser,backoffSeconds,BACKOFF_SECONDS} from '../src/plan.mjs';
import {secretsOf} from '../src/mask.mjs';

const base={CAMERA_URL:'rtsp://admin:S3cr3t!pw@192.168.1.64:554/H.264',YOUTUBE_STREAM_KEY:'abcd-efgh-ijkl-mnop-qrst'};
const cfg=(extra={})=>loadConfig({...base,...extra}).config;
const probeJson=(v={},a)=>({streams:[{codec_type:'video',codec_name:'h264',width:1920,height:1080,avg_frame_rate:'25/1',bit_rate:'4096000',...v},...(a===null?[]:[{codec_type:'audio',codec_name:'aac',sample_rate:'44100',channels:2,...(a||{})}])]});
const P=(v,a)=>parseProbe(probeJson(v,a));

test('probe parsing: size, fps (fractions), bitrate, audio',()=>{
  const p=P({avg_frame_rate:'30000/1001'});
  assert.equal(p.video.codec,'h264');assert.equal(p.video.height,1080);assert.equal(p.video.fps,29.97);assert.equal(p.video.bitrateKbps,4096);assert.equal(p.audio.codec,'aac');
  assert.equal(P({},null).audio,null);assert.equal(P({avg_frame_rate:'0/0',r_frame_rate:'15/1'}).video.fps,15);assert.equal(P({avg_frame_rate:'0/0',r_frame_rate:'0/0'}).video.fps,25);
  assert.equal(parseProbe({streams:[{codec_type:'audio',codec_name:'aac'}]}).video,null);assert.equal(parseProbe(null).video,null);
});

test('internet policy: stream uses at most 45% of the upload speed (20 Mbps → ~8.9 Mbps video)',()=>{
  assert.equal(bitrateCapKbps(20,128),8872);assert.equal(bitrateCapKbps(25,128),11122);assert.equal(bitrateCapKbps(5,128),2122);assert.equal(bitrateCapKbps(2,128),772);
  assert.equal(recommendedBitrateKbps(1080,30),6000);assert.equal(recommendedBitrateKbps(1080,60),9000);assert.equal(recommendedBitrateKbps(720,30),3500);assert.equal(recommendedBitrateKbps(1440,30),9000);assert.equal(recommendedBitrateKbps(2160,30),20000);
});

test('H.264 camera in auto mode: the picture is sent as it is (copy), AAC audio copied',()=>{
  const plan=buildPlan(P(),cfg());
  assert.equal(plan.mode,'copy');assert.equal(plan.audio.mode,'copy');assert.equal(plan.video.sourceBitrateKbps,4096);assert.deepEqual(plan.warnings,[]);
  const a=buildArgs(plan,cfg(),{ffmpegMajor:6});
  assert.ok(a.join(' ').includes('-c:v copy'));assert.ok(a.join(' ').includes('-c:a copy'));assert.equal(a.at(-3),'-f');assert.equal(a.at(-2),'flv');assert.equal(a.at(-1),cfg().output);
  assert.deepEqual(a.slice(a.indexOf('-rtsp_transport'),a.indexOf('-rtsp_transport')+4),['-rtsp_transport','tcp','-timeout','15000000']);
  assert.ok(a.includes('-progress')&&a.includes('pipe:1'));assert.ok(!a.includes('libx264'));
});
test('forced copy mode warns when the camera bitrate is above what the internet allows; auto mode converts instead',()=>{
  const forced=buildPlan(P({bit_rate:'8000000'}),cfg({UPLOAD_MBPS:'5',MODE:'copy'}));
  assert.equal(forced.mode,'copy');assert.ok(forced.warnings.some(w=>/8000 kbps.*2122/.test(w)));
  const auto=buildPlan(P({bit_rate:'8000000'}),cfg({UPLOAD_MBPS:'5'}));
  assert.equal(auto.mode,'transcode');assert.ok(auto.targetBitrateKbps<=2122);
  assert.deepEqual(buildPlan(P({bit_rate:'4096000'}),cfg()).warnings,[]); // fine at 20 Mbps
  assert.equal(buildPlan(P({bit_rate:'4096000'}),cfg()).mode,'copy');
});
test('quality steps: step 0 is unchanged; lower steps convert and send less, and the smallest step goes to 720p 30 fps',()=>{
  const c=cfg();assert.equal(configForQuality(c,0),c);
  const kb=l=>buildPlan(P({}),configForQuality(c,l)).targetBitrateKbps;
  assert.equal(buildPlan(P({}),configForQuality(c,1)).mode,'transcode');
  assert.ok(kb(1)>kb(2)&&kb(2)>kb(3)&&kb(3)>kb(4)&&kb(4)>=500,[1,2,3,4].map(kb).join());
  const p4=buildPlan(P({}),configForQuality(c,4));assert.equal(p4.targetHeight,720);
  assert.equal(configForQuality(cfg({MODE:'copy'}),2).mode,'transcode'); // (the agent never asks for this when MODE=copy)
});
test('H.265 camera (or MODE=transcode): re-encode to H.264, 1080p at 6 Mbps, keyframe every 2 seconds',()=>{
  const plan=buildPlan(P({codec_name:'hevc',height:1080,width:1920}),cfg());
  assert.equal(plan.mode,'transcode');assert.equal(plan.targetBitrateKbps,6000);assert.equal(plan.targetHeight,1080);assert.equal(plan.gop,50);assert.equal(plan.scale,false);assert.equal(plan.capFps,false);
  const a=buildArgs(plan,cfg(),{ffmpegMajor:6}).join(' ');
  for(const part of ['-c:v libx264','-preset veryfast','-profile:v high','-g 50','-keyint_min 50','-sc_threshold 0','-b:v 6000k','-maxrate 6000k','-bufsize 12000k','-pix_fmt yuv420p'])assert.ok(a.includes(part),part);
  assert.ok(!a.includes('-vf'));
  const forced=buildPlan(P(),cfg({MODE:'transcode'}));assert.equal(forced.mode,'transcode');
});
test('big pictures are scaled down; 60 fps gets 9 Mbps on a 20 Mbps line, less on a slow line; frame rate is capped',()=>{
  const big=buildPlan(P({codec_name:'hevc',width:2560,height:1440}),cfg());
  assert.equal(big.targetHeight,1080);assert.equal(big.scale,true);assert.ok(buildArgs(big,cfg(),{}).join(' ').includes('-vf scale=-2:1080'));
  const f60=buildPlan(P({codec_name:'hevc',avg_frame_rate:'60/1'}),cfg());assert.equal(f60.targetBitrateKbps,8872);assert.ok(f60.warnings.some(w=>/lowered from 9000 to 8872/.test(w))); // 9000 is a little above the 45% cap
  const slow=buildPlan(P({codec_name:'hevc',avg_frame_rate:'60/1'}),cfg({UPLOAD_MBPS:'8'}));assert.equal(slow.targetBitrateKbps,3472);
  const capped=buildPlan(P({codec_name:'hevc',avg_frame_rate:'60/1'}),cfg({MAX_FPS:'30'}));assert.equal(capped.targetFps,30);assert.equal(capped.capFps,true);assert.equal(capped.targetBitrateKbps,6000);
  assert.ok(buildArgs(capped,cfg({MAX_FPS:'30'}),{}).join(' ').includes('-r 30'));
  const forcedRate=buildPlan(P({codec_name:'hevc'}),cfg({VIDEO_BITRATE_KBPS:'4500'}));assert.equal(forcedRate.targetBitrateKbps,4500);
  const odd=buildPlan(P({codec_name:'hevc',height:721,width:1281}),cfg({MAX_HEIGHT:'721'}));assert.equal(odd.targetHeight%2,0);
});
test('copy is refused for a camera YouTube cannot take as it is',()=>{
  assert.throws(()=>buildPlan(P({codec_name:'hevc'}),cfg({MODE:'copy'})),/H265|HEVC/i);
  assert.throws(()=>buildPlan({video:null,audio:null},cfg()),/no video/);
});
test('audio: AAC is copied, other audio is converted to AAC, no audio gets a silent track YouTube accepts',()=>{
  assert.equal(buildPlan(P({}, {codec_name:'pcm_alaw',sample_rate:'8000'}),cfg()).audio.mode,'aac');
  assert.equal(buildPlan(P({}, {codec_name:'aac',sample_rate:'16000'}),cfg()).audio.mode,'aac'); // YouTube wants 44.1/48 kHz
  const none=buildPlan(P({},null),cfg());assert.equal(none.audio.mode,'silent');
  const a=buildArgs(none,cfg(),{ffmpegMajor:6});const j=a.join(' ');
  assert.ok(j.includes('-f lavfi -i anullsrc=channel_layout=stereo:sample_rate=44100'));assert.ok(j.includes('-map 0:v:0 -map 1:a:0'));assert.ok(j.includes('-c:a aac -b:a 128k -ar 44100 -ac 2'));
  const conv=buildArgs(buildPlan(P({}, {codec_name:'pcm_alaw',sample_rate:'8000'}),cfg()),cfg(),{});assert.ok(conv.join(' ').includes('-map 0:v:0 -map 0:a:0')&&conv.join(' ').includes('-c:a aac'));
});
test('hardware encoders and old ffmpeg versions get the right flags',()=>{
  const hev=P({codec_name:'hevc'});
  for(const [enc,codec] of [['h264_nvenc','h264_nvenc'],['h264_qsv','h264_qsv'],['h264_amf','h264_amf'],['h264_videotoolbox','h264_videotoolbox'],['h264_v4l2m2m','h264_v4l2m2m']]){
    const c=cfg({ENCODER:enc});const j=buildArgs(buildPlan(hev,c),c,{}).join(' ');assert.ok(j.includes(`-c:v ${codec}`),enc);assert.ok(j.includes('-b:v 6000k')&&j.includes('-g 50'),enc);
  }
  assert.ok(buildArgs(buildPlan(P(),cfg()),cfg(),{ffmpegMajor:4}).includes('-stimeout'));assert.ok(buildArgs(buildPlan(P(),cfg()),cfg(),{ffmpegMajor:6}).includes('-timeout'));assert.ok(buildArgs(buildPlan(P(),cfg()),cfg(),{ffmpegMajor:NaN}).includes('-timeout'));
});
test('a video file used as a pretend camera loops; no RTSP options for it',()=>{
  const c=loadConfig({CAMERA_URL:process.execPath,OUTPUT_URL:'out.flv'}).config; // any existing file path
  const a=buildArgs(buildPlan(P(),c),c,{});assert.ok(a.join(' ').startsWith('-hide_banner'));assert.ok(a.includes('-stream_loop')&&a.includes('-re'));assert.ok(!a.includes('-rtsp_transport'));assert.equal(a.at(-1),'out.flv');
});
test('the printed command never shows the camera password or the stream key',()=>{
  const c=cfg();const text=describeCommand('ffmpeg',buildArgs(buildPlan(P(),c),c,{ffmpegMajor:6}),secretsOf(c));
  assert.ok(!text.includes('S3cr3t!pw')&&!text.includes('abcd-efgh-ijkl-mnop-qrst'));assert.match(text,/rtsp:\/\/admin:\*\*\*@/);assert.match(text,/live2\/\*\*\*/);
});

test('ffmpeg progress output is parsed across chunk boundaries',()=>{
  const p=new ProgressParser();
  const out=[...p.feed('frame=10\nfps=25\nbitrate= 2468.1kbits/s\nout_time_us=400000\nspeed=1.01x\nprog'),...p.feed('ress=continue\nframe=20\nbitrate=N/A\nout_time_us=800000\nspeed=N/A\nprogress=end\n')];
  assert.deepEqual(out,[{frame:10,bitrateKbps:2468,speed:1.01,outTimeMs:400,totalSize:0,end:false},{frame:20,bitrateKbps:null,speed:null,outTimeMs:800,totalSize:0,end:true}]);
});
test('copy mode: ffmpeg prints no frame counter, only output time and size',()=>{
  const p=new ProgressParser();
  const [a]=p.feed('bitrate= 806.2kbits/s\ntotal_size=100781\nout_time_us=1000000\nspeed=1.99x\nprogress=continue\n');
  assert.deepEqual(a,{frame:0,bitrateKbps:806,speed:1.99,outTimeMs:1000,totalSize:100781,end:false});
});
test('restart pauses grow 2, 5, 10, 20, 30, 60 seconds and stay at 60',()=>{
  assert.deepEqual(BACKOFF_SECONDS,[2,5,10,20,30,60]);assert.deepEqual([0,1,2,3,4,5,6,50,-1].map(backoffSeconds),[2,5,10,20,30,60,60,60,2]);
});
