import fs from 'node:fs';
import path from 'node:path';
import {maskSecrets} from './mask.mjs';
const LEVELS={debug:10,info:20,warn:30,error:40};

/** Console + rotating file log (3 files of up to 2 MB). Every line is passed through the secret mask. */
export function createLogger({dir,level='info',secrets=[],stdout=true}={}){
  const min=LEVELS[level]??20;
  let file=null;
  if(dir){try{fs.mkdirSync(dir,{recursive:true});file=path.join(dir,'agent.log');}catch{file=null;}}
  const rotate=()=>{
    try{
      if(!file||!fs.existsSync(file)||fs.statSync(file).size<2*1024*1024)return;
      for(let i=2;i>=1;i--){const a=`${file}.${i}`,b=`${file}.${i+1}`;if(fs.existsSync(a)){if(i===2)fs.rmSync(a,{force:true});else fs.renameSync(a,b);}}
      fs.renameSync(file,`${file}.1`);
    }catch{}
  };
  const write=(lvl,msg)=>{
    if((LEVELS[lvl]??20)<min)return;
    const line=`${new Date().toISOString()} ${lvl.toUpperCase().padEnd(5)} ${maskSecrets(msg,secrets)}`;
    if(stdout)(lvl==='error'||lvl==='warn'?console.error:console.log)(line);
    if(file){try{rotate();fs.appendFileSync(file,line+'\n');}catch{}}
  };
  return {debug:m=>write('debug',m),info:m=>write('info',m),warn:m=>write('warn',m),error:m=>write('error',m),file};
}
