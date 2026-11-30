import test from 'node:test';
import assert from 'node:assert/strict';
import {parseEnv,loadConfig} from '../src/config.mjs';
import {maskSecrets,secretsOf} from '../src/mask.mjs';

const good={CAMERA_URL:'rtsp://admin:S3cr3t!pw@192.168.1.64:554/H.264',YOUTUBE_STREAM_KEY:'abcd-efgh-ijkl-mnop-qrst'};

test('parseEnv reads KEY=VALUE, comments, quotes and CRLF',()=>{
  const e=parseEnv('# comment\r\nA=1\r\nB = two words # trailing note\r\nC="quoted # keep"\r\nD=\'single\'\r\n\r\nbad line\r\nE=x=y\r\n');
  assert.deepEqual(e,{A:'1',B:'two words',C:'quoted # keep',D:'single',E:'x=y'});
});
test('a good minimal config gets safe defaults for a 20 Mbps turf',()=>{
  const r=loadConfig(good);
  assert.equal(r.ok,true);assert.deepEqual(r.errors,[]);
  const c=r.config;
  assert.equal(c.mode,'auto');assert.equal(c.encoder,'libx264');assert.equal(c.uploadMbps,20);assert.equal(c.maxHeight,1080);assert.equal(c.maxFps,60);
  assert.equal(c.autoStart,true);assert.equal(c.stallSeconds,30);assert.equal(c.pollSeconds,10);assert.equal(c.cameraIsRtsp,true);
  assert.equal(c.output,'rtmp://a.rtmp.youtube.com/live2/abcd-efgh-ijkl-mnop-qrst');
  assert.ok(r.warnings.some(w=>/rtmps/.test(w)));
});
test('missing or wrong settings give plain, specific errors',()=>{
  let r=loadConfig({});assert.equal(r.ok,false);assert.ok(r.errors.some(e=>/CAMERA_URL is missing/.test(e)));assert.ok(r.errors.some(e=>/YOUTUBE_STREAM_KEY is missing/.test(e)));
  r=loadConfig({...good,CAMERA_URL:'ftp://x'});assert.ok(r.errors.some(e=>/must start with rtsp/.test(e)));
  r=loadConfig({...good,YOUTUBE_STREAM_KEY:'bad key!'});assert.ok(r.errors.some(e=>/looks wrong/.test(e)));
  r=loadConfig({...good,MODE:'fast'});assert.ok(r.errors.some(e=>/MODE must be/.test(e)));
  r=loadConfig({...good,ENCODER:'x265'});assert.ok(r.errors.some(e=>/ENCODER must be/.test(e)));
  r=loadConfig({...good,UPLOAD_MBPS:'1'});assert.ok(r.errors.some(e=>/UPLOAD_MBPS/.test(e)));
  r=loadConfig({...good,UPLOAD_MBPS:'abc'});assert.ok(r.errors.some(e=>/UPLOAD_MBPS/.test(e)));
  r=loadConfig({...good,YOUTUBE_RTMP_URL:'http://x'});assert.ok(r.errors.some(e=>/YOUTUBE_RTMP_URL/.test(e)));
});
test('server link needs a token; AUTO_START defaults to off with a server and on without',()=>{
  let r=loadConfig({...good,API_URL:'https://app.example.com'});assert.ok(r.errors.some(e=>/DEVICE_TOKEN/.test(e)));
  r=loadConfig({...good,API_URL:'https://app.example.com',DEVICE_TOKEN:'tok-123456'});assert.equal(r.ok,true);assert.equal(r.config.autoStart,false);
  r=loadConfig({...good,API_URL:'https://app.example.com/',DEVICE_TOKEN:'tok-123456',AUTO_START:'yes'});assert.equal(r.config.autoStart,true);assert.equal(r.config.apiUrl,'https://app.example.com');
  r=loadConfig({...good,API_URL:'http://app.example.com',DEVICE_TOKEN:'tok-123456'});assert.ok(r.warnings.some(w=>/https/.test(w)));
  r=loadConfig({...good,API_URL:'ftp://x',DEVICE_TOKEN:'t'});assert.ok(r.errors.some(e=>/API_URL must start/.test(e)));
});
test('OUTPUT_URL (testing) replaces the YouTube address and key',()=>{
  const r=loadConfig({CAMERA_URL:good.CAMERA_URL,OUTPUT_URL:'rtmp://127.0.0.1:1935/live/test'});assert.equal(r.ok,true);assert.equal(r.config.output,'rtmp://127.0.0.1:1935/live/test');
  assert.equal(loadConfig({...good,YOUTUBE_RTMP_URL:'rtmps://a.rtmps.youtube.com:443/live2/'}).config.output,'rtmps://a.rtmps.youtube.com:443/live2/abcd-efgh-ijkl-mnop-qrst');
});

test('secrets (camera password, stream key, device token) are hidden everywhere',()=>{
  const cfg=loadConfig({...good,API_URL:'https://x.example',DEVICE_TOKEN:'dev-token-777'}).config;
  const secrets=secretsOf(cfg);
  const line='ffmpeg -i rtsp://admin:S3cr3t!pw@192.168.1.64:554/H.264 -f flv rtmp://a.rtmp.youtube.com/live2/abcd-efgh-ijkl-mnop-qrst token dev-token-777';
  const m=maskSecrets(line,secrets);
  for(const s of ['S3cr3t!pw','abcd-efgh-ijkl-mnop-qrst','dev-token-777'])assert.ok(!m.includes(s),s);
  assert.match(m,/rtsp:\/\/admin:\*\*\*@192\.168\.1\.64/);
  // even with no secret list, a password inside any URL is hidden
  assert.match(maskSecrets('open rtsp://user:pa%24ss@10.0.0.2/x'),/user:\*\*\*@10\.0\.0\.2/);
  assert.equal(maskSecrets(null,[]),'');assert.equal(maskSecrets('plain text',['ab']),'plain text'); // too-short "secrets" are ignored
});
