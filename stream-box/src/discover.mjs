import net from 'node:net';
import os from 'node:os';
import {spawn} from 'node:child_process';
import {probeCamera} from './ffmpeg.mjs';
import {buildCameraUrl} from './envfile.mjs';
import {explainError} from './explain.mjs';

/** Common RTSP picture addresses of EZVIZ / Hikvision-type and other cameras, most likely first. */
export const RTSP_PATHS=['/H.264','/Streaming/Channels/101','/Streaming/Channels/1','/h264_stream','/live/ch00_0','/cam/realmonitor?channel=1&subtype=0','/ch1/main/av_stream','/stream1','/11','/'];

/** The /24 networks this PC is on, as lists of host addresses (the PC itself is left out). Capped at 254 per network. */
export function localHosts(ifaces=os.networkInterfaces()){
  const hosts=new Set();
  for(const list of Object.values(ifaces))for(const a of list||[]){
    if(a.family!=='IPv4'||a.internal)continue;
    const p=a.address.split('.');if(p.length!==4)continue;
    if(!(p[0]==='192'&&p[1]==='168')&&!(p[0]==='10')&&!(p[0]==='172'&&Number(p[1])>=16&&Number(p[1])<=31))continue;
    for(let i=1;i<=254;i++){const h=`${p[0]}.${p[1]}.${p[2]}.${i}`;if(h!==a.address)hosts.add(h);}
  }
  return [...hosts];
}

/** Which of these hosts have the port open (RTSP is 554)? Checks many at once, gives up on each after timeoutMs. */
export async function scanPort(hosts,{port=554,timeoutMs=700,concurrency=64}={}){
  const found=[];let i=0;
  const one=h=>new Promise(res=>{
    const s=net.connect({host:h,port,timeout:timeoutMs});
    s.once('connect',()=>{found.push(h);s.destroy();res();});
    s.once('timeout',()=>{s.destroy();res();});
    s.once('error',()=>{s.destroy();res();});
  });
  await Promise.all(Array.from({length:Math.min(concurrency,hosts.length)},async()=>{while(i<hosts.length){const h=hosts[i++];await one(h);}}));
  return found.sort((a,b)=>a.split('.').map(Number).reduce((x,y)=>x*256+y,0)-b.split('.').map(Number).reduce((x,y)=>x*256+y,0));
}

/**
 * Try the common picture addresses on one camera with the given password.
 * Returns {ok:true, url, path, probe} or {ok:false, why:'wrong_password'|'camera_off'|'no_path'|..., error}.
 * Stops at once when the password is refused (no point trying other paths, and it avoids locking the camera).
 */
export async function findStream({ip,user='admin',password='',port=554,paths=RTSP_PATHS,ffprobePath='ffprobe',major=NaN,probeFn=probeCamera,timeoutUs=6000000}){
  let last=null;
  for(const p of paths){
    const url=buildCameraUrl({ip,user,password,port,path:p});
    try{
      const probe=await probeFn({cameraUrl:url,cameraIsRtsp:true,ffprobePath,probeTimeoutUs:timeoutUs},{major});
      if(probe&&probe.video)return {ok:true,url,path:p,probe};
      last='no video';
    }catch(e){
      last=String(e.message||e);
      const code=explainError(last).code;
      if(code==='wrong_password'||code==='camera_off')return {ok:false,why:code,error:last};
    }
  }
  return {ok:false,why:explainError(last||'404').code==='unknown'?'no_path':explainError(last||'404').code,error:last};
}

/** One still picture (JPEG bytes) from the camera, to show on screen so a person can see it is the right place. */
export function snapshot({url,ffmpegPath='ffmpeg',major=NaN,timeoutMs=15000}){
  return new Promise((resolve,reject)=>{
    const args=['-v','error'];
    if(/^rtsps?:/i.test(url))args.push('-rtsp_transport','tcp',(Number.isFinite(major)&&major<5)?'-stimeout':'-timeout','8000000');
    args.push('-i',url,'-frames:v','1','-vf','scale=640:-2','-q:v','5','-f','image2','-vcodec','mjpeg','pipe:1');
    let p;try{p=spawn(ffmpegPath,args,{stdio:['ignore','pipe','pipe'],windowsHide:true});}catch(e){return reject(e);}
    const chunks=[];let err='',done=false;
    const t=setTimeout(()=>{if(!done){done=true;try{p.kill('SIGKILL');}catch{}reject(new Error('timed out'));}},timeoutMs);
    p.stdout.on('data',d=>chunks.push(d));p.stderr.on('data',d=>{err+=d;});
    p.on('error',e=>{if(!done){done=true;clearTimeout(t);reject(e);}});
    p.on('close',()=>{if(done)return;done=true;clearTimeout(t);const b=Buffer.concat(chunks);b.length>200?resolve(b):reject(new Error(err.trim().split('\n').slice(-2).join(' ')||'no picture'));});
  });
}
