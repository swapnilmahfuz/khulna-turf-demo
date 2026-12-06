import fs from 'node:fs';
import path from 'node:path';
import http from 'node:http';
import {spawn} from 'node:child_process';
import {createRuntime} from './runtime.mjs';
import {createPanelServer} from './panel-server.mjs';
import {createAutostart} from './autostart.mjs';

const alive=pid=>{try{process.kill(pid,0);return true;}catch(e){return e.code==='EPERM';}};
const ping=port=>new Promise(res=>{
  const r=http.get({host:'127.0.0.1',port,path:'/',timeout:1500},x=>{let b='';x.on('data',c=>{b+=c;});x.on('end',()=>res(x.statusCode===200&&b.includes('Khulna')));});
  r.on('error',()=>res(false));r.on('timeout',()=>{r.destroy();res(false);});
});

/**
 * The command that opens the panel like a normal program window (no tabs, no address bar):
 * Edge or Chrome in "app" mode, both normally installed on Windows 10/11. If neither is found: the PC's default browser.
 * `exists` is only a parameter so this can be tested on any system.
 */
export function windowCommand(url,{platform=process.platform,env=process.env,exists=fs.existsSync}={}){
  if(platform==='win32'){
    const bases=[env['ProgramFiles(x86)'],env.ProgramFiles,env.LOCALAPPDATA].filter(Boolean);
    const rel=[['Microsoft','Edge','Application','msedge.exe'],['Google','Chrome','Application','chrome.exe']];
    for(const r of rel)for(const b of bases){
      const exe=path.win32.join(b,...r);
      if(exists(exe))return [exe,[`--app=${url}`,'--window-size=1120,780','--no-first-run']];
    }
    return ['rundll32',['url.dll,FileProtocolHandler',url]];
  }
  return platform==='darwin'?['open',[url]]:['xdg-open',[url]];
}

/** Open the panel. Failure is fine: the address is also printed. */
export function openBrowser(url,platform=process.platform){
  try{
    const [cmd,args]=windowCommand(url,{platform});
    const p=spawn(cmd,args,{detached:true,stdio:'ignore',windowsHide:true});p.on('error',()=>{});p.unref();
  }catch{}
}

/**
 * Default way to run the Stream Box: the stream agent plus the Bangla control panel in the browser.
 * A second double-click on START.bat just re-opens the panel that is already running (never a second stream).
 */
export async function runPanel({root,argv}){
  const flag=n=>argv.includes(n),opt=n=>{const i=argv.indexOf(n);return i>=0?argv[i+1]:null;};
  const auto=flag('--auto');
  const stateDir=path.join(root,'state');fs.mkdirSync(stateDir,{recursive:true});
  const lock=path.join(stateDir,'panel.json');
  try{
    const old=JSON.parse(fs.readFileSync(lock,'utf8'));
    if(old&&alive(old.pid)&&await ping(old.port)){
      const url=`http://127.0.0.1:${old.port}/#t=${old.token}`;
      console.log('The Stream Box is already running. Opening its page again.');
      if(!flag('--no-open')&&!auto)openBrowser(url);
      console.log('\n'+url);
      process.exit(0);
    }
  }catch{}

  const runtime=createRuntime({root,autoStartFeed:auto,autostart:createAutostart(fs.existsSync(path.join(root,'run.cmd'))?{batFile:path.join(root,'run.cmd'),hidden:true}:{batFile:path.join(root,'START.bat')})});
  await runtime.init();
  let closing=false;
  const bye=async why=>{
    if(closing)return;closing=true;
    console.log(`\n${why}: closing...`);
    try{await runtime.shutdown();}catch{}
    try{await server.close();}catch{}
    try{fs.rmSync(lock,{force:true});}catch{}
    process.exit(0);
  };
  const want=Number(opt('--port'))||4455;
  let server=createPanelServer({runtime,panelDir:path.join(root,'panel'),port:want,onQuit:()=>bye('Quit button')});
  let info;
  try{info=await server.listen();}
  catch(e){
    if(e.code!=='EADDRINUSE')throw e;
    server=createPanelServer({runtime,panelDir:path.join(root,'panel'),port:0,onQuit:()=>bye('Quit button')});
    info=await server.listen();
  }
  fs.writeFileSync(lock,JSON.stringify({pid:process.pid,port:info.port,token:server.token}),{mode:0o600});
  console.log([
    '',
    '  ┌──────────────────────────────────────────────┐',
    '  │  Khulna Turf Stream Box                      │',
    '  │  Do NOT close this black window.             │',
    '  │  (closing it stops the live)                 │',
    '  └──────────────────────────────────────────────┘',
    '',
    '  Panel: '+info.url.replace(/#t=.*/,'  (opens in your browser)'),
    ''
  ].join('\n'));
  if(!flag('--no-open')&&!auto)openBrowser(info.url);
  process.on('SIGINT',()=>bye('SIGINT'));process.on('SIGTERM',()=>bye('SIGTERM'));
  process.on('uncaughtException',e=>console.error('Unexpected error: '+e.message));
  process.on('unhandledRejection',e=>console.error('Unexpected error: '+(e?.message||e)));
  return new Promise(()=>{});
}
