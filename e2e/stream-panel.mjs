// Real-browser test of the Bangla Stream Box panel (fake camera / ffmpeg / YouTube, real panel + runtime + HTTP server).
import {chromium} from '@playwright/test';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const here=path.dirname(fileURLToPath(import.meta.url));
const shot=n=>path.join(os.tmpdir(),n);
const srv=spawn(process.execPath,[path.join(here,'..','stream-box','tests','helpers','panel-fixture-cli.mjs')],{stdio:['ignore','pipe','inherit']});
const lines=await new Promise((res,rej)=>{let b='';const t=setTimeout(()=>rej(new Error('panel did not start')),15000);srv.stdout.on('data',d=>{b+=d;if(b.includes('ENV_FILE')&&b.includes('\n',b.indexOf('ENV_FILE'))){clearTimeout(t);res(b);}});srv.on('exit',()=>rej(new Error('panel exited')));});
const URL_=lines.match(/PANEL_URL (\S+)/)[1],ENV=lines.match(/ENV_FILE (.+)/)[1].trim();
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
try{
  const ctx=await browser.newContext({viewport:{width:1100,height:900}});
  const p=await ctx.newPage();
  p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>d.accept());
  const failedReq=[];p.on('requestfailed',r=>failedReq.push(r.url()));
  p.on('request',r=>{if(!r.url().startsWith('http://127.0.0.1:')&&!r.url().startsWith('blob:')&&!r.url().startsWith('data:'))errors.push('external request: '+r.url());});
  await p.goto(URL_);

  // First run: nothing is set up, so it opens the set-up steps by itself
  await p.getByRole('heading',{name:/ধাপ ১/}).waitFor();
  // The embedded Bangla font really loads (so the Owner needs no font on the PC)
  const fontOk=await p.evaluate(async()=>{await document.fonts.ready;return [...document.fonts].some(f=>f.family.includes('KT Bangla')&&f.status==='loaded');});
  assert.ok(fontOk,'embedded Bangla font loaded');
  await p.getByText('ভিডিও প্রোগ্রাম ঠিক আছে').waitFor();
  await p.screenshot({path:shot('stream-1-pc.png')});
  await p.getByRole('button',{name:/পরের ধাপ/}).click();

  // Step 2: find the camera
  await p.getByRole('button',{name:/ক্যামেরা খুঁজি/}).click();
  await p.getByRole('button',{name:/ক্যামেরা ১/}).waitFor();
  await p.screenshot({path:shot('stream-2-found.png')});
  await p.locator('#pw').fill('WRONG1');
  await p.getByRole('button',{name:/ঠিক আছে — ছবি দেখাও/}).click();
  await p.getByText('ক্যামেরার পাসওয়ার্ড ভুল মনে হচ্ছে।').waitFor();
  await p.screenshot({path:shot('stream-2-wrong.png')});
  await p.locator('#pw').fill('GOODPASS');
  await p.getByRole('button',{name:/ঠিক আছে — ছবি দেখাও/}).click();
  await p.getByRole('heading',{name:/এটাই কি তোমার মাঠ/}).waitFor();
  await p.waitForFunction(()=>{const i=document.querySelector('img.shot');return i&&i.complete&&i.naturalWidth>0;});
  await p.screenshot({path:shot('stream-2-picture.png')});
  await p.getByRole('button',{name:/হ্যাঁ, এটাই/}).click();

  // Step 3: YouTube key (no internet-speed question: the software adapts by itself)
  await p.getByRole('heading',{name:/ধাপ ৩/}).waitFor();
  await p.locator('#key').fill('bad');
  await p.getByRole('button',{name:/^সেভ করো/}).click();
  await p.getByText('কী-টা ঠিক মনে হচ্ছে না').waitFor();
  await p.locator('#key').fill('abcd-efgh-ijkl-mnop');
  assert.equal(await p.getByText(/আপলোড স্পিড/).count(),0,'no speed question for the client');
  await p.screenshot({path:shot('stream-3-key.png')});
  await p.getByRole('button',{name:/^সেভ করো/}).click();

  // Step 4: test
  await p.getByRole('heading',{name:/ধাপ ৪/}).waitFor();
  await p.getByRole('button',{name:/পরীক্ষা করো/}).click();
  await p.getByText('সব ঠিক আছে!').waitFor();
  assert.equal(await p.getByText('ক্যামেরা থেকে ছবি আসছে').count(),1);
  await p.screenshot({path:shot('stream-4-test.png'),fullPage:true});
  await p.getByRole('button',{name:/এবার লাইভ চালু করো/}).click();

  // Home: big green START, then live, then big red STOP
  const start=p.getByRole('button',{name:/লাইভ চালু করো/});
  await start.waitFor();
  await p.screenshot({path:shot('stream-5-home.png')});
  const box=await start.boundingBox();assert.ok(box.height>=38,'start button is a normal, easy-to-hit button: '+box.height);
  await start.click();
  await p.getByText('লাইভ চলছে ✔').waitFor();
  await p.getByText(/Go live/).first().waitFor();       // reminder to press Go live in YouTube Studio
  await p.screenshot({path:shot('stream-6-live.png'),fullPage:true});
  await p.getByRole('button',{name:/লাইভ বন্ধ করো/}).click();
  await p.getByText('লাইভ বন্ধ আছে').waitFor();

  // Auto-start switch (Windows Startup file)
  await p.getByRole('button',{name:/বন্ধ\s*OFF/}).click();
  await p.getByRole('button',{name:/চালু ✔/}).waitFor();

  // Help page + the page never shows a secret
  await p.getByRole('button',{name:/সাহায্য/}).first().click();
  await p.getByRole('button',{name:/লগ দেখো/}).click();
  await p.locator('pre').waitFor();
  const text=await p.evaluate(()=>document.body.innerText);
  assert.ok(!text.includes('GOODPASS')&&!text.includes('abcd-efgh'),'no secret on screen');
  await p.screenshot({path:shot('stream-7-help.png'),fullPage:true});
  assert.ok(fs.readFileSync(ENV,'utf8').includes('YOUTUBE_STREAM_KEY=abcd-efgh-ijkl-mnop'));

  // Small phone/tablet width still works (no sideways scroll)
  await p.setViewportSize({width:390,height:800});
  await p.getByRole('button',{name:/ড্যাশবোর্ড/}).first().click();
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll at 390px');

  // Opening without the secret token shows a plain message, not the controls
  const p2=await (await browser.newContext()).newPage();
  await p2.goto(URL_.replace(/#t=.*/,''));
  await p2.getByText('এই পাতা ঠিকমতো খোলা হয়নি').waitFor();
  assert.equal(await p2.getByRole('button',{name:/লাইভ চালু করো/}).count(),0);
  assert.deepEqual(errors,[]);
  console.log('stream panel e2e: OK');
}finally{await browser.close();srv.kill('SIGTERM');}
