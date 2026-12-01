import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {spawnSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import {createRuntime} from '../../src/runtime.mjs';
import {createPanelServer} from '../../src/panel-server.mjs';
import {createAutostart} from '../../src/autostart.mjs';

const here=path.dirname(fileURLToPath(import.meta.url));
export const realRoot=path.resolve(here,'..','..');
export const GOOD_PASSWORD='GOODPASS';

function testJpeg(){
  const r=spawnSync('ffmpeg',['-v','error','-f','lavfi','-i','color=c=0x17703c:s=640x360:d=1','-frames:v','1','-f','image2','-vcodec','mjpeg','pipe:1'],{maxBuffer:1<<20});
  if(r.status===0&&r.stdout?.length>200)return r.stdout;
  return Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=','base64');
}

/** A fake agent: same shape as the real one, no ffmpeg. */
export function fakeAgent(){
  const s={state:'stopped',desired:false,calls:[],reduced:false};
  return {
    calls:s.calls,
    status:()=>({state:s.state,feed_running:s.state==='live',desired:s.desired,since:new Date().toISOString(),uptime_s:s.state==='live'?125:0,restarts:0,sessions:1,bitrate_kbps:5200,speed:'1.0x',frame:0,mode:'copy',degraded:false,last_error:s.error||null,plan:{video:{width:1920,height:1080,fps:25}},quality:{level:s.reduced?1:0,max:4,reduced:s.reduced}}),
    setReduced(v){s.reduced=!!v;},
    setDesired(on){s.calls.push(on);s.desired=!!on;s.state=on?'live':'stopped';},
    fail(msg){s.error=msg;s.state='waiting';},
    async shutdown(){s.desired=false;s.state='stopped';}
  };
}

/** The real runtime + panel server, with the camera/ffmpeg/network replaced by fakes. Uses a temp folder as the install folder. */
export async function startFixture({platform='win32',port=0,deps={}}={}){
  const root=fs.mkdtempSync(path.join(os.tmpdir(),'kt-panel-'));
  fs.copyFileSync(path.join(realRoot,'.env.example'),path.join(root,'.env.example'));
  const startupDir=path.join(root,'Startup');
  const agent=fakeAgent();
  const jpeg=testJpeg();
  const probe={video:{codec:'h264',width:1920,height:1080,fps:25,bitrateKbps:4096,profile:'Main'},audio:null};
  const calls={find:[],scan:0};
  const runtime=createRuntime({root,autostart:createAutostart({startupDir,batFile:path.join(root,'START.bat'),platform}),deps:{
    ffmpegVersion:async()=>({ok:true,version:'7.0',major:7}),
    localHosts:()=>['192.168.1.10','192.168.1.64'],
    scanPort:async()=>{calls.scan++;return ['192.168.1.64'];},
    findStream:async a=>{calls.find.push(a);return a.password===GOOD_PASSWORD?{ok:true,url:`rtsp://admin:${GOOD_PASSWORD}@${a.ip}:554/H.264`,path:'/H.264',probe}:{ok:false,why:'wrong_password',error:'401 Unauthorized'};},
    probeCamera:async()=>probe,
    snapshot:async()=>jpeg,
    tcpCheck:async()=>{},
    createAgent:()=>agent,
    ...deps
  }});
  await runtime.init();
  const server=createPanelServer({runtime,panelDir:path.join(realRoot,'panel'),port});
  const info=await server.listen();
  return {root,runtime,server,agent,calls,info,token:server.token,port:info.port,base:`http://127.0.0.1:${info.port}`,
    envFile:path.join(root,'.env'),startupDir,
    async close(){await server.close();await runtime.shutdown();fs.rmSync(root,{recursive:true,force:true});}};
}
