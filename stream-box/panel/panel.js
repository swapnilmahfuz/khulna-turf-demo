'use strict';
/* Khulna Turf Stream Box — control panel. Bangla first, small English under it. Big buttons, green ✔ / red ✘ pictures. */
const $app=document.getElementById('app');
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const B=(bn,en)=>`${bn}<span class="en">${esc(en)}</span>`;
const ICON={
  ok:'<svg width="40" height="40" viewBox="0 0 40 40" role="img" aria-label="ঠিক / OK"><circle cx="20" cy="20" r="19" fill="#2BD66F"/><path d="M11 21l6 6 12-14" fill="none" stroke="#07140E" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
  bad:'<svg width="40" height="40" viewBox="0 0 40 40" role="img" aria-label="ভুল / Problem"><circle cx="20" cy="20" r="19" fill="#FF5A5A"/><path d="M12 12l16 16M28 12L12 28" stroke="#fff" stroke-width="5" stroke-linecap="round"/></svg>',
  wait:'<svg width="40" height="40" viewBox="0 0 40 40" role="img" aria-label="অপেক্ষা / Wait"><circle cx="20" cy="20" r="19" fill="#FFB020"/><path d="M20 9v12l8 4" fill="none" stroke="#07140E" stroke-width="4" stroke-linecap="round"/></svg>',
  cam:'<svg width="48" height="48" viewBox="0 0 48 48" aria-hidden="true"><rect x="4" y="12" width="30" height="24" rx="6" fill="currentColor"/><path d="M36 20l9-6v20l-9-6z" fill="currentColor"/><circle cx="19" cy="24" r="6" fill="#07140E" stroke="#C8FF2E" stroke-width="2"/></svg>',
  play:'<svg width="40" height="40" viewBox="0 0 40 40" aria-hidden="true"><path d="M10 5l26 15-26 15z" fill="currentColor"/></svg>',
  stop:'<svg width="40" height="40" viewBox="0 0 40 40" aria-hidden="true"><rect x="7" y="7" width="26" height="26" rx="4" fill="currentColor"/></svg>',
  big:{live:'<svg width="90" height="90" viewBox="0 0 40 40"><path d="M9 21l8 8 14-17" fill="none" stroke="#2BD66F" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
       off:'<svg width="80" height="80" viewBox="0 0 40 40"><rect x="9" y="9" width="22" height="22" rx="4" fill="#A9BDB0"/></svg>',
       wait:'<svg width="80" height="80" viewBox="0 0 40 40"><path d="M20 7v13l9 5" fill="none" stroke="#FFB020" stroke-width="4" stroke-linecap="round"/></svg>',
       bad:'<svg width="80" height="80" viewBox="0 0 40 40"><path d="M11 11l18 18M29 11L11 29" stroke="#FF5A5A" stroke-width="5" stroke-linecap="round"/></svg>'}
};
const bd=n=>String(n).replace(/\d/g,d=>'০১২৩৪৫৬৭৮৯'[d]);
const sleep=ms=>new Promise(r=>setTimeout(r,ms));

/* ---- talking to the program (secret token comes from the address, kept only for this tab) ---- */
let token='';
try{const m=location.hash.match(/t=([0-9a-f]+)/);if(m){token=m[1];sessionStorage.setItem('kt',token);history.replaceState(null,'',location.pathname);}else token=sessionStorage.getItem('kt')||'';}catch{}
let offline=false;
async function api(path,body){
  try{
    const r=await fetch('/api/'+path,{method:body===undefined?'GET':'POST',headers:{'x-panel-token':token,...(body===undefined?{}:{'content-type':'application/json'})},body:body===undefined?undefined:JSON.stringify(body)});
    if(r.status===401){offline='token';return null;}
    offline=false;return await r.json();
  }catch{offline='gone';return null;}
}

/* ---- state ---- */
let S=null,screen='home',step=1,ui={};
const firstTodo=()=>!S.ffmpeg.ok?1:!S.camera.set?2:!S.key.set?3:4;

function explainBox(x){
  if(!x)return '';
  return `<div class="card bad"><div class="check">${ICON.bad}<div><h2>${B(esc(x.bn),x.en)}</h2>${(x.steps||[]).map((s,i)=>`<div class="num"><b>${i+1}</b><div>${B(esc(s.bn),s.en)}</div></div>`).join('')}</div></div></div>`;
}

function statusPill(){
  const st=S?.stream;let cls='',txt=B('বন্ধ','Off');
  if(st?.live){cls='live';txt=B('লাইভ চলছে','Live');}
  else if(st?.desired){cls=st.problem?'bad':'wait';txt=st.problem?B('সমস্যা','Problem'):B('চালু হচ্ছে…','Starting…');}
  return `<span class="pill ${cls}"><i></i><span>${txt}</span></span>`;
}
function header(){return '';}   // the title bar and the side menu are drawn by shell()
const TITLES={home:['ড্যাশবোর্ড','Dashboard'],help:['সাহায্য','Help'],1:['কম্পিউটার','Computer'],2:['ক্যামেরা','Camera'],3:['YouTube','Stream key'],4:['পরীক্ষা','Test']};
function shell(content){
  const st=S?.stream;
  const key=screen==='home'?'home':screen==='help'?'help':step;
  const done={1:S?.ffmpeg?.ok,2:S?.camera?.set,3:S?.key?.set,4:S?.ready&&ui.tested};
  const item=(k,icon,t,attrs)=>`<button class="nav ${key===k?'on':''}" ${attrs}><span class="ni">${icon}</span><span class="nt">${B(t[0],t[1])}</span>${typeof k==='number'&&done[k]?'<span class="nd" aria-label="done">✓</span>':''}</button>`;
  const quick=!S?'':!S.ready?'':st?.desired?`<button class="btn red small" data-act="stop">■ <span>${B('বন্ধ করো','Stop')}</span></button>`:`<button class="btn green small" data-act="start">▶ <span>${B('লাইভ চালু','Start live')}</span></button>`;
  return `<div class="shell">
  <aside class="side"><div class="brand"><img src="logo.svg" alt=""><div><b>খুলনা টার্ফ</b><small>STREAM BOX</small></div></div>
    <nav>
      ${item('home','▦',TITLES.home,'data-go="home"')}
      <div class="grp">${B('সেটআপ','Setup')}</div>
      ${item(1,'①',TITLES[1],'data-step="1"')}${item(2,'②',TITLES[2],'data-step="2"')}${item(3,'③',TITLES[3],'data-step="3"')}${item(4,'④',TITLES[4],'data-step="4"')}
      <div class="grp">${B('আরও','More')}</div>
      ${item('help','?',TITLES.help,'data-go="help"')}
    </nav>
    <div class="sfoot">${S?`Stream Box ${esc(S.version)}`:''}</div></aside>
  <main><div class="topbar"><div class="pt">${B(TITLES[key][0],TITLES[key][1])}</div><div class="sp"></div>${S?statusPill():''}${quick}</div>
  <div class="content">${content}</div></main></div>`;
}

/* ---- screens ---- */
function home(){
  const st=S.stream,ready=S.ready;
  let disc='off',discTxt=B('লাইভ বন্ধ আছে','Live is OFF'),sub='';
  if(st?.live){disc='live';discTxt=B('লাইভ চলছে ✔','Live is ON');sub=`<div class="help">${B(`চলছে ${fmtDur(st.uptimeS)} · ছবি ${esc(st.picture||'')}`,`running ${fmtDur(st.uptimeS)} · picture ${st.picture||''}`)}</div>`;}
  else if(st?.desired&&!st.problem){disc='wait';discTxt=B('চালু হচ্ছে… একটু অপেক্ষা করো','Starting… please wait');}
  else if(st?.desired&&st.problem){disc='bad';discTxt=B('আবার চেষ্টা করছে…','Trying again…');}
  let main='';
  if(!ready)main=`<button class="btn" data-step="1">${ICON.play}<span>${B('প্রথমে সেটআপ করো — এখানে চাপো','First, set up — press here')}</span></button>`;
  else if(st?.desired)main=`<button class="btn red" data-act="stop">${ICON.stop}<span>${B('লাইভ বন্ধ করো','STOP live')}</span></button>`;
  else main=`<button class="btn green" data-act="start">${ICON.play}<span>${B('লাইভ চালু করো','START live')}</span></button>`;
  const slowNote=st?.live&&st.reduced?`<div class="card warn"><div class="check">${ICON.wait}<div>${B('ইন্টারনেট এখন ধীর, তাই ছবির মান একটু কমানো হয়েছে। লাইভ চলছে — কিছু করতে হবে না। ইন্টারনেট ভালো হলে নিজেই ঠিক হয়ে যাবে।','Internet is slow right now, so the picture quality was lowered a little. Live keeps going. It improves by itself.')}</div></div></div>`:'';
  const tip=st?.live?`<div class="card warn"><h2>${B('⚠ আর একটা কাজ বাকি!','One more thing!')}</h2><div>${B('ক্যামেরার ছবি এখন YouTube-এ পৌঁছাচ্ছে। কিন্তু সবাই দেখবে না, যতক্ষণ YouTube Studio খুলে “Go live / লাইভ যাও” বোতাম না চাপো।','The picture reaches YouTube. People can watch only after you press “Go live” in YouTube Studio.')}</div></div>`:'';
  const auto=S.autostart.supported?`<div class="card"><div class="tog"><div style="flex:1">${B('কম্পিউটার চালু হলে নিজে থেকে লাইভ শুরু','Start live by itself when the PC starts')}</div><button class="btn small ${S.autostart.on?'green':'grey'}" data-act="auto">${S.autostart.on?B('চালু ✔','ON'):B('বন্ধ','OFF')}</button></div></div>`:'';
  const tile=(l,v,sub)=>`<div class="tile"><small>${l}</small><b>${v}</b>${sub?`<em>${sub}</em>`:''}</div>`;
  const tiles=`<div class="tiles">
    ${tile(B('অবস্থা','Status'),st?.live?B('লাইভ','Live'):st?.desired?B('চালু হচ্ছে','Starting'):B('বন্ধ','Off'),st?.live?`${B('চলছে','running')} ${fmtDur(st.uptimeS)}`:'')}
    ${tile(B('ছবির মান','Picture'),esc(st?.picture||'—'),st?.reduced?B('ধীর ইন্টারনেট, মান কমানো','Lowered: slow internet'):'')}
    ${tile(B('ক্যামেরা','Camera'),S.camera.set?esc(S.camera.host||'OK'):B('বসানো হয়নি','Not set'),S.camera.set?B('ঠিক করা আছে','Configured'):'')}
    ${tile(B('YouTube কী','YouTube key'),S.key.set?'…'+esc(S.key.tail):B('বসানো হয়নি','Not set'),S.key.set?B('ঠিক করা আছে','Saved'):'')}
  </div>`;
  return `
  <div class="card status ${disc}"><div class="disc ${disc}">${ICON.big[disc==='live'?'live':disc==='wait'?'wait':disc==='bad'?'bad':'off']}</div>
    <div class="sx"><h1>${discTxt}</h1>${sub}</div><div class="sa">${main}</div></div>
  ${st?.problem?explainBox(st.problem):''}${tiles}${slowNote}${tip}
  <div class="row act">
    ${ready?`<button class="btn grey small" data-act="peek">${B('📷 ক্যামেরার ছবি দেখো','See camera picture')}</button>`:''}
  </div>
  ${ui.peek?`<div class="card" id="peekbox">${ui.peek==='loading'?'<div class="spin"></div>':ui.peek==='fail'?`<div class="check">${ICON.bad}<div>${B('ছবি আনা গেল না','Could not get the picture')}</div></div>`:`<img class="shot" alt="camera" src="${ui.peek}">`}</div>`:''}
  ${auto}`;
}
const fmtDur=s=>{s=Math.max(0,Math.round(s||0));const h=Math.floor(s/3600),m=Math.floor(s%3600/60);return h?`${h}ঘ ${m}মি`:m?`${m}মি`:`${s}সে`;};

function stepsBar(){
  const names=[['১','কম্পিউটার','PC'],['২','ক্যামেরা','Camera'],['৩','YouTube','YouTube'],['৪','পরীক্ষা','Test']];
  const done=[S.ffmpeg.ok,S.camera.set,S.key.set,S.ready&&ui.tested];
  return `<div class="steps">${names.map((n,i)=>`<button data-step="${i+1}" class="${step===i+1?'on':done[i]?'done':''}">${done[i]&&step!==i+1?'✔':n[0]}<span class="en">${n[1]}</span></button>`).join('')}</div>`;
}
const nav=(back,next)=>`<div class="row" style="margin-top:16px">${back?`<button class="btn grey" data-step="${back}">${B('◀ পিছনে','Back')}</button>`:''}${next?`<button class="btn" data-step="${next}">${B('পরের ধাপ ▶','Next')}</button>`:''}</div>`;

function wizard(){
  let body='';
  if(step===1){
    const c=ui.pc;
    body=`<h1>${B('ধাপ ১ · কম্পিউটার ঠিক আছে?','Step 1 · Is this PC ready?')}</h1>
    <div class="card">${!c?'<div class="spin"></div>':c.map(x=>`<div class="check">${x.ok?ICON.ok:ICON.bad}<div><b>${B(esc(x.bn),x.en)}</b>${x.ok?'':explainBox(x.explain)}</div></div>`).join('')}</div>
    <button class="btn grey" data-act="pc">${B('🔄 আবার দেখো','Check again')}</button>
    ${nav(0,S.ffmpeg.ok?2:0)}`;
  }else if(step===2){
    if(ui.shot){
      body=`<h1>${B('এটাই কি তোমার মাঠ?','Is this your pitch?')}</h1><img class="shot" alt="camera" src="${ui.shot}">
      <div class="row" style="margin-top:14px"><button class="btn green" data-act="yes">${ICON.ok}<span>${B('হ্যাঁ, এটাই','Yes')}</span></button><button class="btn red" data-act="no">${ICON.bad}<span>${B('না, অন্য ক্যামেরা','No, another camera')}</span></button></div>`;
    }else if(ui.busy==='scan'){
      body=`<h1>${B('ক্যামেরা খুঁজছি…','Looking for the camera…')}</h1><div class="card big"><div class="spin"></div><div>${B('১০–৩০ সেকেন্ড লাগতে পারে। জানালা বন্ধ কোরো না।','Takes 10–30 seconds. Do not close.')}</div></div>`;
    }else if(ui.busy==='cam'){
      body=`<h1>${B('ক্যামেরায় ঢুকছি…','Connecting to the camera…')}</h1><div class="card big"><div class="spin"></div><div>${B('১ মিনিট পর্যন্ত লাগতে পারে।','Can take up to 1 minute.')}</div></div>`;
    }else{
      const have=S.camera.set?`<div class="card good"><div class="check">${ICON.ok}<div><b>${B('ক্যামেরা ঠিক করা আছে','A camera is already set')}</b><div class="help">${esc(S.camera.host||'')}</div></div></div><div class="row"><button class="btn small grey" data-act="peek2">${B('📷 ছবি দেখো','See picture')}</button></div></div>`:'';
      const found=ui.found;
      body=`<h1>${B('ধাপ ২ · ক্যামেরা','Step 2 · The camera')}</h1>${have}
      <button class="btn" data-act="scan">${ICON.cam}<span>${B(S.camera.set?'অন্য ক্যামেরা খুঁজি':'ক্যামেরা খুঁজি','Find the camera')}</span></button>
      ${found?(found.length?`<div class="card"><h2>${B(`${bd(found.length)}টা ক্যামেরা পেয়েছি — একটা বাছো`,'Cameras found — pick one')}</h2>${found.map((ip,i)=>`<button class="cam ${ui.ip===ip?'on':''}" data-ip="${esc(ip)}">${ICON.cam}<span>${B(`ক্যামেরা ${bd(i+1)}`,ip)}</span></button>`).join('')}</div>`:`<div class="card bad"><div class="check">${ICON.bad}<div><b>${B('কোনো ক্যামেরা পাইনি','No camera found')}</b>${explainBox({bn:'ক্যামেরা চালু আছে কি?',en:'Is the camera on?',steps:[{bn:'ক্যামেরার লাইট দেখো; না জ্বললে প্লাগ খুলে আবার লাগাও।',en:'Check the light; replug if off.'},{bn:'ক্যামেরা ও এই কম্পিউটার একই রাউটারে থাকতে হবে।',en:'Camera and PC must use the same router.'},{bn:'নিচে ক্যামেরার নম্বর (IP) জানা থাকলে নিজে লেখো।',en:'Or type the camera number (IP) below.'}]})}</div></div></div>`):''}
      ${found?`<div class="card"><label for="ipm">${B('নিজে নম্বর লিখতে চাইলে (যেমন 192.168.1.64)','Or type the number yourself')}</label><input id="ipm" type="text" inputmode="decimal" autocomplete="off" placeholder="192.168.1.64" value="${esc(ui.ip||'')}"></div>`:''}
      ${ui.ip||found?`<div class="card"><label for="pw">${B('ক্যামেরার পাসওয়ার্ড','Camera password')}</label><div class="help">${B('ক্যামেরার নিচে/পিছনের স্টিকারে “Verification code” লেখা আছে — ওটাই।','On the camera sticker: “Verification code”.')}</div><input id="pw" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="ABCDEF"><button class="btn green" style="margin-top:12px" data-act="cam">${ICON.ok}<span>${B('ঠিক আছে — ছবি দেখাও','OK — show the picture')}</span></button></div>`:''}
      ${ui.err?explainBox(ui.err):''}${nav(1,S.camera.set?3:0)}`;
    }
  }else if(step===3){
    body=`<h1>${B('ধাপ ৩ · YouTube কী','Step 3 · YouTube key')}</h1>
    <div class="card"><div class="num"><b>১</b><div>${B('কম্পিউটারে YouTube Studio খোলো: studio.youtube.com','Open studio.youtube.com')}</div></div>
    <div class="num"><b>২</b><div>${B('ওপরে ডানে “তৈরি করো / Create” → “লাইভ যাও / Go live”','Top right: Create → Go live')}</div></div>
    <div class="num"><b>৩</b><div>${B('“Stream key / স্ট্রিম কী” পাশের Copy বোতাম চাপো','Press Copy next to “Stream key”')}</div></div>
    <div class="num"><b>৪</b><div>${B('নিচের ঘরে ক্লিক করে Ctrl + V চাপো (পেস্ট)','Click the box below, press Ctrl + V')}</div></div></div>
    ${S.key.set?`<div class="card good"><div class="check">${ICON.ok}<div>${B('কী বসানো আছে','A key is already saved')}<div class="help">…${esc(S.key.tail)}</div></div></div></div>`:''}
    <div class="card"><label for="key">${B('YouTube কী এখানে পেস্ট করো','Paste the YouTube key here')}</label><input id="key" type="password" autocomplete="off" spellcheck="false" placeholder="xxxx-xxxx-xxxx-xxxx-xxxx"><div class="help">${B('🔒 এই কী গোপন — কাউকে দেখিও না।','🔒 Keep this key secret.')}</div></div>
    ${ui.err?explainBox(ui.err):''}
    <button class="btn green" data-act="savekey">${ICON.ok}<span>${B('সেভ করো','Save')}</span></button>${nav(2,S.key.set?4:0)}`;
  }else{
    const t=ui.test;
    body=`<h1>${B('ধাপ ৪ · পরীক্ষা','Step 4 · Test')}</h1>
    ${t==='busy'?`<div class="card big"><div class="spin"></div><div>${B('পরীক্ষা চলছে…','Testing…')}</div></div>`:t?`<div class="card ${t.ok?'good':'bad'}">${t.checks.map(x=>`<div class="check">${x.ok?ICON.ok:ICON.bad}<div><b>${B(esc(x.bn),x.en)}</b>${x.ok?'':explainBox(x.explain)}${!x.ok&&x.step?`<button class="btn small grey" data-step="${x.step}">${B('ধাপ '+x.step+'-এ যাও','Go to step '+x.step)}</button>`:''}</div></div>`).join('')}</div>
    ${t.ok?`<div class="card good"><h2>${B('সব ঠিক আছে! 🎉','Everything is OK!')}</h2><button class="btn green" data-go="home">${B('এবার লাইভ চালু করো ▶','Now go and start live')}</button></div>`:''}`:''}
    ${t&&t!=='busy'&&ui.testShot?`<img class="shot" alt="camera" src="${ui.testShot}">`:''}
    <button class="btn" data-act="test">${B('🧪 পরীক্ষা করো','Run the test')}</button>${nav(3,0)}`;
  }
  return `${body}`;
}

function helpScreen(){
  return `
  <div class="card"><h2>${B('লাইভ চলছে, কিন্তু YouTube-এ কিছু দেখা যাচ্ছে না?','Live is ON but YouTube shows nothing?')}</h2><div>${B('YouTube Studio → Go live-এ গিয়ে “Go live / লাইভ যাও” বোতাম চাপো।','Open YouTube Studio → Go live and press the “Go live” button.')}</div></div>
  <div class="card"><h2>${B('কালো জানালা বন্ধ করলে কী হবে?','What if the black window is closed?')}</h2><div>${B('লাইভ থেমে যাবে। START.bat-এ আবার ডাবল-ক্লিক করো।','Live stops. Double-click START.bat again.')}</div></div>
  <div class="card"><h2>${B('ক্যামেরা বা ইন্টারনেটের সমস্যা?','Camera or internet problem?')}</h2><div>${B('লাইভ নিজে থেকে আবার চেষ্টা করে। ক্যামেরা/রাউটারের লাইট দেখো, দরকারে প্লাগ খুলে আবার লাগাও।','It retries by itself. Check the camera/router lights; replug if needed.')}</div></div>
  <div class="card"><button class="btn grey small" data-act="log">${B('📄 লগ দেখো (মালিককে দেখাতে)','Show the log (for the Owner)')}</button>${ui.log!==undefined?`<pre>${esc(ui.log)}</pre>`:''}</div>
  <div class="card"><h2>${B('সম্পূর্ণ বন্ধ করো','Close everything')}</h2><div class="help">${B('এটা চাপলে লাইভও বন্ধ হবে।','This also stops the live.')}</div><button class="btn red small" data-act="quit" style="margin-top:10px">${B('প্রোগ্রাম বন্ধ করো','Close the program')}</button></div>
  `;
}

function offlineScreen(){
  return `${header()}<div class="card bad big">${ICON.bad}<h1>${offline==='token'?B('এই পাতা ঠিকমতো খোলা হয়নি','This page was not opened the right way'):B('প্রোগ্রাম বন্ধ হয়ে গেছে','The program has stopped')}</h1><div>${B('START.bat-এ ডাবল-ক্লিক করো — তাহলে পাতা নিজে খুলবে।','Double-click START.bat — the page opens by itself.')}</div></div>`;
}

/* ---- drawing ---- */
let lastHtml='';
function draw(force){
  let html;
  if(offline||!S)html=offlineScreen();
  else html=shell(screen==='home'?home():screen==='help'?helpScreen():wizard());
  const active=document.activeElement;
  const typing=active&&(active.tagName==='INPUT');
  if(!force&&(html===lastHtml||typing))return;
  const keep={};document.querySelectorAll('input').forEach(i=>{keep[i.id]=i.value;});
  $app.innerHTML=html;lastHtml=html;
  $app.querySelectorAll('.btn svg').forEach(v=>{v.removeAttribute('aria-label');v.removeAttribute('role');v.setAttribute('aria-hidden','true');});
  for(const [id,v] of Object.entries(keep)){const el=document.getElementById(id);if(el&&v)el.value=v;}
}
async function refresh(){const s=await api('state');if(s){S=s;}draw();}

/* ---- actions ---- */
const go=(sc,st)=>{screen=sc;if(st)step=st;if(sc==='wizard'&&!st)step=1;ui.err=null;draw(true);if(sc==='wizard'&&step===1&&!ui.pc)runPc();};
async function runPc(){ui.pc=null;draw(true);const r=await api('check',{});ui.pc=(r?.checks||[]).filter(x=>x.id==='ffmpeg'||x.id==='internet');await refresh();draw(true);}
async function peek(){ui.peek='loading';draw(true);ui.peek=await blobOf('snapshot.jpg')||'fail';draw(true);}
async function blobOf(p){try{const r=await fetch('/api/'+p,{headers:{'x-panel-token':token}});if(!r.ok)return null;return URL.createObjectURL(await r.blob());}catch{return null;}}

document.addEventListener('click',async e=>{
  const t=e.target.closest('button');if(!t)return;
  if(t.dataset.go){go(t.dataset.go);return;}
  if(t.dataset.step){step=Number(t.dataset.step);screen='wizard';ui.err=null;ui.shot=null;draw(true);if(step===1)runPc();return;}
  if(t.dataset.ip){ui.ip=t.dataset.ip;draw(true);return;}
  const a=t.dataset.act;if(!a)return;
  if(a==='start'||a==='stop'){await api(a,{});await refresh();draw(true);}
  else if(a==='peek'){ui.peek?(ui.peek=null,draw(true)):peek();}
  else if(a==='auto'){await api('autostart',{on:!S.autostart.on});await refresh();draw(true);}
  else if(a==='pc')runPc();
  else if(a==='scan'){ui.busy='scan';ui.err=null;draw(true);const r=await api('scan',{});ui.busy=null;ui.found=r?.cameras||[];if(ui.found.length===1)ui.ip=ui.found[0];draw(true);}
  else if(a==='cam'){
    const ip=(document.getElementById('ipm')?.value||ui.ip||'').trim(),pw=(document.getElementById('pw')?.value||'').trim();
    if(!ip||!pw){ui.err={bn:'ক্যামেরা বাছো আর পাসওয়ার্ড লেখো।',en:'Pick a camera and type the password.',steps:[]};draw(true);return;}
    ui.ip=ip;ui.busy='cam';ui.err=null;draw(true);
    const r=await api('camera',{ip,password:pw});ui.busy=null;await refresh();
    if(r?.ok){ui.shot='loading';draw(true);ui.shot=await blobOf('snapshot.jpg');if(!ui.shot)ui.err={bn:'ক্যামেরা পাওয়া গেছে কিন্তু ছবি আনা যায়নি। আবার চেষ্টা করো।',en:'Camera found but no picture. Try again.',steps:[]};}
    else ui.err=r?.explain||{bn:'ক্যামেরায় ঢোকা গেল না।',en:'Could not connect.',steps:[]};
    draw(true);
  }
  else if(a==='yes'){ui.shot=null;step=3;draw(true);}
  else if(a==='no'){ui.shot=null;ui.found=null;ui.ip=null;draw(true);}
  else if(a==='peek2'){ui.shot=await blobOf('snapshot.jpg');draw(true);}
  else if(a==='savekey'){
    const k=(document.getElementById('key')?.value||'').trim();ui.err=null;
    if(k){const r=await api('key',{key:k});if(!r?.ok){ui.err={bn:'কী-টা ঠিক মনে হচ্ছে না। YouTube থেকে আবার কপি করো (স্পেস ছাড়া)।',en:'The key looks wrong. Copy it again from YouTube.',steps:[]};draw(true);return;}}
    await refresh();
    if(S.key.set){step=4;ui.test=null;}else ui.err={bn:'আগে YouTube কী পেস্ট করো।',en:'Paste the YouTube key first.',steps:[]};
    draw(true);
  }
  else if(a==='test'){
    ui.test='busy';ui.testShot=null;draw(true);
    const r=await api('check',{});ui.test=r||{ok:false,checks:[]};ui.tested=!!r?.ok;
    if(r?.checks?.some(x=>x.id==='camera'&&x.ok))ui.testShot=await blobOf('snapshot.jpg');
    await refresh();draw(true);
  }
  else if(a==='log'){const r=await api('log');ui.log=r?.text||'(খালি / empty)';draw(true);}
  else if(a==='quit'){if(confirm('লাইভ বন্ধ হয়ে যাবে। বন্ধ করবে?\nThe live will stop. Close?')){await api('quit',{});offline='gone';S=null;draw(true);}}
});

(async()=>{await refresh();if(S&&!S.ready)go('wizard');setInterval(refresh,2500);})();
