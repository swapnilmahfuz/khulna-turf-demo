import fs from 'node:fs';
import path from 'node:path';

const fmt=v=>/[\s#"'=]/.test(v)?JSON.stringify(v):v;

/**
 * Change some KEY=VALUE lines of the .env file and keep every other line (comments, other keys) as it is.
 * A value of null removes the key. The file is written in one go (no half-written file if the PC loses power).
 */
export function updateEnvFile(file,updates,{templateFile=null}={}){
  let text='';
  try{text=fs.readFileSync(file,'utf8');}
  catch{
    // First save: start from the example file, but switch its sample values OFF (a sample key must never count as a real one)
    if(templateFile){try{text=fs.readFileSync(templateFile,'utf8').split(/\r?\n/).map(l=>/^\s*[A-Z0-9_]+\s*=/.test(l)?'#'+l.trim():l).join('\n');}catch{}}
  }
  const lines=text===''?[]:text.split(/\r?\n/);
  const done=new Set();
  const out=[];
  for(const line of lines){
    const m=line.match(/^\s*([A-Z0-9_]+)\s*=/);
    if(m&&Object.hasOwn(updates,m[1])){
      if(done.has(m[1]))continue;
      done.add(m[1]);
      const v=updates[m[1]];
      if(v!==null&&v!==undefined)out.push(`${m[1]}=${fmt(String(v))}`);
      continue;
    }
    out.push(line);
  }
  while(out.length&&out[out.length-1]==='')out.pop();
  for(const [k,v] of Object.entries(updates)){
    if(!done.has(k)&&v!==null&&v!==undefined)out.push(`${k}=${fmt(String(v))}`);
  }
  fs.mkdirSync(path.dirname(file),{recursive:true});
  const tmp=file+'.tmp';
  fs.writeFileSync(tmp,out.join('\n')+'\n',{mode:0o600});
  fs.renameSync(tmp,file);
}

/** Build rtsp://user:pass@ip:port/path with the user and password written safely. */
export function buildCameraUrl({ip,user='admin',password='',port=554,path:p='/'}){
  const auth=password!==''||user!==''?`${encodeURIComponent(user)}:${encodeURIComponent(password)}@`:'';
  return `rtsp://${auth}${ip}:${port}${p.startsWith('/')?p:'/'+p}`;
}
