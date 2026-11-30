import {spawn} from 'node:child_process';
import {parseProbe} from './plan.mjs';

export function run(bin,args,{timeoutMs=25000}={}){
  return new Promise((resolve,reject)=>{
    let out='',err='',done=false;
    let p;try{p=spawn(bin,args,{stdio:['ignore','pipe','pipe'],windowsHide:true});}catch(e){return reject(e);}
    const t=setTimeout(()=>{if(!done){done=true;try{p.kill('SIGKILL');}catch{}reject(new Error('timed out'));}},timeoutMs);
    p.stdout.on('data',d=>{out+=d;});p.stderr.on('data',d=>{err+=d;});
    p.on('error',e=>{if(!done){done=true;clearTimeout(t);reject(e);}});
    p.on('close',code=>{if(!done){done=true;clearTimeout(t);resolve({code,out,err});}});
  });
}

/** ffmpeg major version (NaN for development builds). */
export async function ffmpegVersion(bin='ffmpeg'){
  try{
    const r=await run(bin,['-version'],{timeoutMs:8000});
    const m=r.out.match(/ffmpeg version (\S+)/);
    if(!m)return {ok:false,error:'ffmpeg did not answer as expected'};
    const maj=Number((m[1].match(/^(\d+)\./)||[])[1]);
    return {ok:true,version:m[1],major:Number.isFinite(maj)?maj:NaN};
  }catch(e){return {ok:false,error:e.code==='ENOENT'?`"${bin}" was not found. Install ffmpeg or set FFMPEG_PATH in the .env file.`:String(e.message||e)};}
}

/** Ask the camera what it sends (codec, size, frame rate, audio) without streaming. */
export async function probeCamera(cfg,{major=NaN}={}){
  const args=['-v','error','-print_format','json','-show_streams'];
  if(cfg.cameraIsRtsp)args.push('-rtsp_transport','tcp',(Number.isFinite(major)&&major<5)?'-stimeout':'-timeout',String(cfg.probeTimeoutUs||15000000));
  args.push(cfg.cameraUrl);
  let r;
  try{r=await run(cfg.ffprobePath,args,{timeoutMs:Math.round((cfg.probeTimeoutUs||15000000)/1000)+10000});}
  catch(e){throw new Error(e.code==='ENOENT'?`"${cfg.ffprobePath}" was not found. Install ffmpeg (it includes ffprobe) or set FFPROBE_PATH.`:`Could not reach the camera in time (${e.message}).`);}
  if(r.code!==0)throw new Error(`Could not read the camera stream: ${(r.err||'unknown error').trim().split('\n').slice(-2).join(' ').slice(0,300)}`);
  let json;try{json=JSON.parse(r.out);}catch{throw new Error('The camera answer could not be read.');}
  return parseProbe(json);
}
