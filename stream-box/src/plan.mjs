import {maskSecrets} from './mask.mjs';

/** Share of the upload speed the stream may use (the rest is headroom for other traffic and bursts). */
export const UPLOAD_SHARE=0.45;

const evenDown=n=>Math.max(2,Math.floor(n/2)*2);
const frac=s=>{const m=String(s??'').match(/^(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)$/);if(m&&Number(m[2])>0)return Number(m[1])/Number(m[2]);const n=Number(s);return Number.isFinite(n)&&n>0?n:0;};

/** Read the ffprobe JSON into the few facts the plan needs. */
export function parseProbe(json){
  const streams=Array.isArray(json?.streams)?json.streams:[];
  const v=streams.find(s=>s.codec_type==='video'),a=streams.find(s=>s.codec_type==='audio');
  if(!v)return {video:null,audio:null};
  const fps=frac(v.avg_frame_rate)||frac(v.r_frame_rate)||25;
  const br=Number(v.bit_rate)||0;
  return {
    video:{codec:String(v.codec_name||'').toLowerCase(),width:Number(v.width)||0,height:Number(v.height)||0,fps:Math.round(fps*100)/100,bitrateKbps:br?Math.round(br/1000):null,profile:v.profile||''},
    audio:a?{codec:String(a.codec_name||'').toLowerCase(),sampleRate:Number(a.sample_rate)||0,channels:Number(a.channels)||0}:null
  };
}

/** Maximum video bitrate (kbps) allowed by the internet upload speed, after leaving room for audio. */
export const bitrateCapKbps=(uploadMbps,audioKbps=128)=>Math.max(500,Math.floor(uploadMbps*1000*UPLOAD_SHARE)-audioKbps);

/** What YouTube recommends for the picture size and frame rate (kbps). */
export function recommendedBitrateKbps(height,fps){
  const hi=fps>30;
  if(height<=480)return 1500;
  if(height<=720)return hi?5500:3500;
  if(height<=1080)return hi?9000:6000;
  if(height<=1440)return hi?13000:9000;
  return hi?30000:20000;
}

/**
 * Decide how to send the camera picture to YouTube.
 *  - H.264 camera, mode auto/copy: send the picture as it is (copy): almost no CPU.
 *  - Anything else (H.265, MJPEG...) or mode transcode: re-encode to H.264.
 * Audio: AAC is copied; other audio is converted to AAC; no audio gets a silent track (YouTube wants audio).
 */
export function buildPlan(probe,cfg){
  const notes=[],warnings=[];
  const v=probe?.video;
  if(!v)throw new Error('The camera answered but sent no video. Check the camera address and that its stream is switched on.');
  const cap=bitrateCapKbps(cfg.uploadMbps,cfg.audioBitrateKbps);
  const isH264=v.codec==='h264';
  let mode=cfg.mode;
  if(mode==='auto')mode=isH264&&!(v.bitrateKbps&&v.bitrateKbps>cap)?'copy':'transcode'; // a camera picture bigger than the internet allows is converted, not copied
  if(mode==='copy'&&!isH264)throw new Error(`The camera sends ${v.codec.toUpperCase()}, which YouTube cannot take as it is. Set MODE=auto (or transcode) in the .env file.`);
  if(isH264&&mode==='transcode'&&cfg.mode==='auto')notes.push('auto');
  const srcFps=Math.max(1,Math.round(v.fps||25));
  let fps=Math.min(srcFps,cfg.maxFps);
  if(fps<10)fps=srcFps;
  let height=v.height||1080;
  const plan={mode,video:{codec:v.codec,width:v.width,height:v.height,fps:srcFps,sourceBitrateKbps:v.bitrateKbps},warnings,notes,uploadCapKbps:cap};
  if(mode==='copy'){
    plan.gop=Math.max(1,fps*2);
    plan.targetBitrateKbps=v.bitrateKbps||null;
    if(v.bitrateKbps&&v.bitrateKbps>cap)warnings.push(`The camera picture is ${v.bitrateKbps} kbps but your internet allows about ${cap} kbps. Lower the camera bitrate, or set MODE=transcode.`);
    if(!v.bitrateKbps)notes.push('Camera did not report its bitrate.');
    notes.push('Keyframes come from the camera. If YouTube warns about keyframe frequency, set MODE=transcode or set the camera keyframe interval to 2 seconds.');
  }else{
    height=Math.min(height,cfg.maxHeight);height=evenDown(height);
    const scale=v.height&&height<v.height;
    const want=cfg.videoBitrateKbps||recommendedBitrateKbps(height,fps);
    const kbps=Math.max(500,Math.floor(Math.min(want,cap)*(cfg.qualityFactor||1)));
    if(kbps<want&&!cfg.qualityFactor)warnings.push(`Video bitrate lowered from ${want} to ${kbps} kbps to stay within ${Math.round(UPLOAD_SHARE*100)}% of your ${cfg.uploadMbps} Mbps upload.`);
    plan.targetBitrateKbps=kbps;plan.targetHeight=height;plan.targetFps=fps;plan.scale=scale;plan.capFps=fps<srcFps;plan.gop=fps*2;
    plan.encoder=cfg.encoder;
  }
  const a=probe.audio;
  if(!a)plan.audio={mode:'silent'};
  else if(a.codec==='aac'&&(a.sampleRate===44100||a.sampleRate===48000))plan.audio={mode:'copy'};
  else plan.audio={mode:'aac'};
  return plan;
}

/** Picture quality steps used when the internet is too slow: 0 = best. Each step is tried by the agent on its own. */
export const QUALITY_STEPS=[1,0.7,0.5,0.35,0.25];
/** The settings for one quality step (step 0 = the settings as they are). Steps above 0 always convert the picture. */
export function configForQuality(cfg,level){
  if(!level)return cfg;
  return {...cfg,mode:'transcode',videoBitrateKbps:null,qualityFactor:QUALITY_STEPS[level],
    maxHeight:level>=3?Math.min(cfg.maxHeight,720):cfg.maxHeight,maxFps:level>=2?Math.min(cfg.maxFps,30):cfg.maxFps};
}

const timeoutOpt=major=>(Number.isFinite(major)&&major<5)?'-stimeout':'-timeout';

/** The ffmpeg command line (as an array, never through a shell). */
export function buildArgs(plan,cfg,{ffmpegMajor=NaN}={}){
  const a=['-hide_banner','-loglevel','warning','-progress','pipe:1','-nostats'];
  if(cfg.cameraIsRtsp)a.push('-rtsp_transport','tcp',timeoutOpt(ffmpegMajor),'15000000');
  else if(!cfg.cameraIsNetwork)a.push('-re','-stream_loop','-1'); // a video file used as a pretend camera
  a.push('-fflags','+genpts','-i',cfg.cameraUrl);
  if(plan.audio.mode==='silent')a.push('-f','lavfi','-i','anullsrc=channel_layout=stereo:sample_rate=44100');
  a.push('-map','0:v:0','-map',plan.audio.mode==='silent'?'1:a:0':'0:a:0');
  if(plan.mode==='copy')a.push('-c:v','copy');
  else{
    const k=plan.targetBitrateKbps,g=String(plan.gop);
    const vf=[];if(plan.scale)vf.push(`scale=-2:${plan.targetHeight}`);
    if(vf.length)a.push('-vf',vf.join(','));
    if(plan.capFps)a.push('-r',String(plan.targetFps));
    const rate=['-b:v',`${k}k`,'-maxrate',`${k}k`,'-bufsize',`${k*2}k`];
    switch(plan.encoder){
      case 'h264_nvenc':a.push('-c:v','h264_nvenc','-preset','p4','-rc','cbr','-profile:v','high','-g',g,...rate);break;
      case 'h264_qsv':a.push('-c:v','h264_qsv','-preset','veryfast','-profile:v','high','-g',g,...rate);break;
      case 'h264_amf':a.push('-c:v','h264_amf','-usage','lowlatency','-rc','cbr','-profile:v','high','-g',g,...rate);break;
      case 'h264_videotoolbox':a.push('-c:v','h264_videotoolbox','-profile:v','high','-g',g,...rate);break;
      case 'h264_v4l2m2m':a.push('-c:v','h264_v4l2m2m','-g',g,...rate);break;
      default:a.push('-c:v','libx264','-preset','veryfast','-profile:v','high','-g',g,'-keyint_min',g,'-sc_threshold','0',...rate);
    }
    a.push('-pix_fmt','yuv420p');
  }
  if(plan.audio.mode==='copy')a.push('-c:a','copy');
  else a.push('-c:a','aac','-b:a',`${cfg.audioBitrateKbps}k`,'-ar','44100','-ac','2');
  a.push('-f','flv',cfg.output);
  return a;
}

/** The same command for humans, with every secret hidden. */
export const describeCommand=(bin,args,secrets)=>maskSecrets([bin,...args.map(x=>/\s/.test(x)?JSON.stringify(x):x)].join(' '),secrets);

/** Parse ffmpeg's `-progress pipe:1` output (key=value lines, a block ends with progress=...). */
export class ProgressParser{
  constructor(){this.buf='';this.cur={};}
  feed(chunk){
    this.buf+=String(chunk);const out=[];let i;
    while((i=this.buf.indexOf('\n'))>=0){
      const line=this.buf.slice(0,i).trim();this.buf=this.buf.slice(i+1);
      const eq=line.indexOf('=');if(eq<1)continue;
      const k=line.slice(0,eq),v=line.slice(eq+1);this.cur[k]=v;
      if(k==='progress'){
        const c=this.cur;this.cur={};
        const br=String(c.bitrate||'').match(/([\d.]+)\s*kbits\/s/);
        const sp=String(c.speed||'').match(/([\d.]+)x/);
        out.push({frame:Number(c.frame)||0,bitrateKbps:br?Math.round(Number(br[1])):null,speed:sp?Number(sp[1]):null,outTimeMs:Math.round((Number(c.out_time_us)||0)/1000),totalSize:Number(c.total_size)||0,end:v==='end'});
      }
    }
    return out;
  }
}

/** Waiting times (seconds) between restarts: 2, 5, 10, 20, 30, then 60. */
export const BACKOFF_SECONDS=[2,5,10,20,30,60];
export const backoffSeconds=attempt=>BACKOFF_SECONDS[Math.min(Math.max(0,attempt),BACKOFF_SECONDS.length-1)];
