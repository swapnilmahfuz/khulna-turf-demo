import fs from 'node:fs';
import path from 'node:path';

/** Small JSON files in the state folder: status.json (what the box is doing) and desired.json (what it was told to do). */
export function createStore(dir){
  try{fs.mkdirSync(dir,{recursive:true});}catch{}
  const w=(name,obj)=>{
    try{const f=path.join(dir,name),tmp=f+'.tmp';fs.writeFileSync(tmp,JSON.stringify(obj,null,2));fs.renameSync(tmp,f);}catch{}
  };
  const r=name=>{try{return JSON.parse(fs.readFileSync(path.join(dir,name),'utf8'));}catch{return null;}};
  return {
    writeStatus:s=>w('status.json',s),readStatus:()=>r('status.json'),
    writeDesired:d=>w('desired.json',{running:!!d,at:new Date().toISOString()}),
    readDesired:()=>{const d=r('desired.json');return d?!!d.running:null;}
  };
}
