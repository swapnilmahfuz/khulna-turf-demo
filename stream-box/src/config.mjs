import fs from 'node:fs';
export const MODES=['auto','copy','transcode'];
export const ENCODERS=['libx264','h264_nvenc','h264_qsv','h264_amf','h264_videotoolbox','h264_v4l2m2m'];
const NET=/^(rtsps?|https?):\/\//i;

/** Parse a simple .env file: KEY=VALUE, # comments, optional quotes. */
export function parseEnv(text){
  const out={};
  for(const raw of String(text??'').split(/\r?\n/)){
    const line=raw.trim();if(!line||line.startsWith('#'))continue;
    const i=line.indexOf('=');if(i<1)continue;
    const k=line.slice(0,i).trim();let v=line.slice(i+1).trim();
    if((v.startsWith('"')&&v.endsWith('"')&&v.length>1)||(v.startsWith("'")&&v.endsWith("'")&&v.length>1))v=v.slice(1,-1);
    else v=v.replace(/\s+#.*$/,'');
    out[k]=v;
  }
  return out;
}
export const readEnvFile=file=>{try{return parseEnv(fs.readFileSync(file,'utf8'));}catch{return {};}};

/**
 * Turn raw settings into a checked config. Returns {ok, config, errors[], warnings[]}.
 * Plain messages: a non-technical person reads them.
 */
export function loadConfig(env={}){
  const errors=[],warnings=[];
  const get=k=>{const v=env[k];return v===undefined||v===null?'':String(v).trim();};
  const num=(k,d,min,max,label)=>{
    const v=get(k);if(v==='')return d;const n=Number(v);
    if(!Number.isFinite(n)||n<min||n>max){errors.push(`${k} must be a number between ${min} and ${max}${label?` (${label})`:''}.`);return d;}
    return n;
  };
  const cameraUrl=get('CAMERA_URL')||get('CAMERA_RTSP_URL');
  if(!cameraUrl)errors.push('CAMERA_URL is missing. Put the camera address in the .env file, for example rtsp://admin:PASSWORD@192.168.1.64:554/H.264');
  else if(!NET.test(cameraUrl)&&!fs.existsSync(cameraUrl))errors.push('CAMERA_URL must start with rtsp:// (or be a video file path for testing).');
  const streamKey=get('YOUTUBE_STREAM_KEY'),outputUrl=get('OUTPUT_URL');
  let youtubeRtmpUrl=get('YOUTUBE_RTMP_URL')||'rtmp://a.rtmp.youtube.com/live2';
  if(!/^rtmps?:\/\//i.test(youtubeRtmpUrl))errors.push('YOUTUBE_RTMP_URL must start with rtmp:// or rtmps://.');
  youtubeRtmpUrl=youtubeRtmpUrl.replace(/\/+$/,'');
  if(!outputUrl){
    if(!streamKey)errors.push('YOUTUBE_STREAM_KEY is missing. Copy it from YouTube Studio → Go live → Stream key.');
    else if(!/^[\w-]{8,}$/.test(streamKey))errors.push('YOUTUBE_STREAM_KEY looks wrong. It has letters, numbers and dashes only, with no spaces.');
  }
  const mode=(get('MODE')||'auto').toLowerCase();if(!MODES.includes(mode))errors.push(`MODE must be one of: ${MODES.join(', ')}.`);
  const encoder=get('ENCODER')||'libx264';if(!ENCODERS.includes(encoder))errors.push(`ENCODER must be one of: ${ENCODERS.join(', ')}.`);
  const uploadMbps=num('UPLOAD_MBPS',20,2,1000,'your real internet upload speed in Mbps');
  const videoBitrateKbps=get('VIDEO_BITRATE_KBPS')===''?null:num('VIDEO_BITRATE_KBPS',null,500,60000);
  const maxHeight=num('MAX_HEIGHT',1080,360,2160);
  const maxFps=num('MAX_FPS',60,10,60);
  const audioBitrateKbps=num('AUDIO_BITRATE_KBPS',128,64,320);
  const stallSeconds=num('STALL_SECONDS',30,10,300);
  const startupSeconds=num('STARTUP_SECONDS',45,15,300);
  const pollSeconds=num('POLL_SECONDS',10,5,120);
  const apiUrl=get('API_URL').replace(/\/+$/,''),deviceToken=get('DEVICE_TOKEN');
  if(apiUrl){
    if(!/^https?:\/\//i.test(apiUrl))errors.push('API_URL must start with https://');
    if(!deviceToken)errors.push('DEVICE_TOKEN is missing (needed when API_URL is set).');
    if(/^http:\/\//i.test(apiUrl)&&!/localhost|127\.0\.0\.1/.test(apiUrl))warnings.push('API_URL is not https. Use https so the device token is not sent in the clear.');
  }
  const auto=get('AUTO_START');
  const autoStart=auto===''?!apiUrl:/^(1|true|yes|on)$/i.test(auto);
  if(mode==='copy'&&get('VIDEO_BITRATE_KBPS'))warnings.push('VIDEO_BITRATE_KBPS is ignored in copy mode (the camera picture is sent as it is).');
  if(/^rtmp:\/\//i.test(youtubeRtmpUrl)&&!outputUrl)warnings.push('Using plain rtmp://. For an encrypted link set YOUTUBE_RTMP_URL=rtmps://a.rtmps.youtube.com:443/live2 (needs an ffmpeg with TLS, which normal builds have).');
  const stateDir=get('STATE_DIR')||'state';
  const config={
    cameraUrl,streamKey,outputUrl,youtubeRtmpUrl,
    output:outputUrl||(streamKey?`${youtubeRtmpUrl}/${streamKey}`:''),
    mode,encoder,uploadMbps,videoBitrateKbps,maxHeight,maxFps,audioBitrateKbps,
    stallSeconds,startupSeconds,pollSeconds,apiUrl,deviceToken,autoStart,stateDir,
    ffmpegPath:get('FFMPEG_PATH')||'ffmpeg',ffprobePath:get('FFPROBE_PATH')||'ffprobe',
    logLevel:(get('LOG_LEVEL')||'info').toLowerCase(),
    cameraIsNetwork:NET.test(cameraUrl),cameraIsRtsp:/^rtsps?:\/\//i.test(cameraUrl)
  };
  return {ok:errors.length===0,config,errors,warnings};
}
