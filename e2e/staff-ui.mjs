// Real-browser check of the staff screens on phones, tablets and computers (Laravel app served locally).
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/staff-ui.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';
import zlib from 'node:zlib';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});

// a small real PNG (a green/lime gradient, 160 x 100) made here, so no picture file is needed
function makePng(w=160,h=100){
  const raw=Buffer.alloc((w*3+1)*h);
  for(let y=0;y<h;y++){const o=y*(w*3+1);raw[o]=0;for(let x=0;x<w;x++){raw[o+1+x*3]=20+Math.round(180*x/w);raw[o+2+x*3]=120+Math.round(100*y/h);raw[o+3+x*3]=60;}}
  const chunk=(t,d)=>{const len=Buffer.alloc(4);len.writeUInt32BE(d.length);const td=Buffer.concat([Buffer.from(t),d]);const crc=Buffer.alloc(4);crc.writeUInt32BE(zlib.crc32(td)>>>0);return Buffer.concat([len,td,crc]);};
  const ihdr=Buffer.alloc(13);ihdr.writeUInt32BE(w,0);ihdr.writeUInt32BE(h,4);ihdr[8]=8;ihdr[9]=2;
  return Buffer.concat([Buffer.from([137,80,78,71,13,10,26,10]),chunk('IHDR',ihdr),chunk('IDAT',zlib.deflateSync(raw)),chunk('IEND',Buffer.alloc(0))]);
}
const errors=[];
let STATE=null;   // one login for the whole run (the login box allows 5 tries a minute)

try{
  {const boot=await browser.newContext();const bp=await boot.newPage();
   await bp.goto(BASE+'/login');await bp.fill('#login',LOGIN);await bp.fill('#password',PASS);await bp.click('button.btn');await bp.waitForURL('**/dashboard');
   STATE=await boot.storageState();await boot.close();}
  // 0. a phone or PC with the WRONG clock (a month ahead): the pages still show the server's day, and the warning appears
  {
    const wrong=await browser.newContext({storageState:STATE,viewport:{width:1280,height:900}});const w=await wrong.newPage();w.on('pageerror',e=>errors.push(e.message));
    await w.clock.install({time:new Date(Date.now()+31*864e5)});
    await w.goto(BASE+'/dashboard');
    const serverToday=await w.locator('.overview .card .big').innerText();
    await w.locator('#clockwarn').waitFor({state:'visible'});
    assert.match(await w.locator('#clockwarn-text').innerText(),/This device says .*The turf \(server\) says /,'the warning names both clocks');
    await w.goto(BASE+'/calendar');
    const day=await w.locator('#date').inputValue();assert.equal(day,serverToday.split('-').reverse().join('/'),'the calendar opens on the SERVER day (shown DD/MM/YYYY), not the device day');
    assert.match(await w.locator('#grid').getAttribute('data-date'),/^\d{4}-\d{2}-\d{2}$/);assert.equal(await w.locator('#grid').getAttribute('data-date'),serverToday);
    await w.locator('#clockwarn-x').click();assert.equal(await w.locator('#clockwarn').isHidden(),true);
    await w.goto(BASE+'/dashboard');assert.equal(await w.locator('#clockwarn').isHidden(),true,'hidden for this visit once closed');
    await wrong.close();
    const right=await browser.newContext({storageState:STATE,viewport:{width:1280,height:900}});const r=await right.newPage();
    await r.goto(BASE+'/dashboard');
    assert.equal(await r.locator('#clockwarn').isHidden(),true,'a correct clock: no warning');
    await right.close();
  }
  // 1. phones: bottom bar, More sheet, nothing hidden, no sideways scrolling on any menu page
  for(const width of [360,390]){
    const ctx=await browser.newContext({storageState:STATE,viewport:{width,height:800},isMobile:true,hasTouch:true});
    const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/dashboard');

    const tabs=await p.locator('nav.tabs > *').count();
    assert.ok(tabs>=2&&tabs<=5,'the bottom bar has 2 to 5 buttons, found '+tabs);
    for(const b of await p.locator('nav.tabs > *').all()){
      const r=await b.boundingBox();assert.ok(r&&r.x>=0&&r.x+r.width<=width+0.5,'every bottom button is fully on the screen ('+width+')');
      assert.ok(r.height>=48,'bottom buttons are big enough to tap');
    }
    assert.equal(await p.locator('aside.side').isVisible(),false,'no sidebar on a phone');

    if(width===390){
      // my own profile picture: choose, save, and it shows in the top bar and the phone menu
      await p.goto(BASE+'/profile');
      assert.equal(await p.locator('#photo-save').isDisabled(),true,'Save photo waits for a picture');
      await p.setInputFiles('#photo',{name:'me.png',mimeType:'image/png',buffer:makePng()});
      await p.waitForFunction(()=>!document.getElementById('photo-save').disabled);
      assert.equal(await p.locator('#pavatar img').count(),1,'the chosen picture shows at once');
      assert.equal(await p.locator('#pavatar img').evaluate(i=>i.complete&&i.naturalWidth>0),true,'and it really loads (the page rules allow the preview)');
      await p.click('#photo-save');await p.getByText('Your picture was saved.').waitFor();
      const src=await p.locator('#pavatar img').getAttribute('src');assert.match(src,/\/uploads\/avatars\/\d{4}\/\d{2}\/[0-9a-f]{32}\.jpg\?|\/uploads\/avatars\/\d{4}\/\d{2}\/[0-9a-f]{32}\.jpg$/);
      assert.equal(await p.locator('#pavatar img').evaluate(i=>i.complete&&i.naturalWidth===i.naturalHeight&&i.naturalWidth>0),true,'it loads (CSP allows it) and is square');
      await p.click('#more-open');assert.ok(await p.locator('#more-sheet .sheet-head img').count()===1,'the phone menu shows the picture');
      await p.keyboard.press('Escape');
      assert.ok(await p.locator('.topbar .userchip img').count()===1);
    }
    // choosing a date shows that day at once; there is no Show button to forget
    await p.goto(BASE+'/calendar');
    assert.equal(await p.getByRole('button',{name:'Show',exact:true}).count(),0,'no Show button on the booking calendar');
    const day=new Date(Date.now()+5*864e5).toISOString().slice(0,10);
    await p.fill('#date',day.split('-').reverse().join('/'));await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,day);
    assert.equal(await p.locator('#grid').getAttribute('data-date'),day,'the calendar shows the chosen day');
    assert.equal(new URL(p.url()).search,'','the chosen day is not left in the address');
    await p.reload();
    const today=await p.locator('.dpick .dp-native').getAttribute('min');
    assert.equal(await p.locator('#grid').getAttribute('data-date'),today,'a refresh starts from today again');
    assert.equal(await p.locator('#date').inputValue(),today.split('-').reverse().join('/'),'and the date box says today too, as DD/MM/YYYY (no stale value)');
    // a booked slot shows name and number: a long one must wrap inside its card, never push the grid wider than the phone
    {const t2=new Date(Date.now()+2*864e5).toISOString().slice(0,10);await p.fill('#date',t2.split('-').reverse().join('/'));await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,t2);}   // a day ahead, so no slot is hidden as ended
    const gw=await p.evaluate(()=>{const v=[...document.querySelectorAll('#grid .slot')].filter(e=>e.offsetParent);v[0].querySelector('.who').textContent='Very Long Group Name Here · 01407505404';return [document.documentElement.scrollWidth,window.innerWidth,Math.max(...v.map(e=>e.getBoundingClientRect().right))];});   // set and measured in one step, so a screen refresh cannot reset it
    assert.ok(gw[0]<=width+1&&gw[2]<=width+1,`the slot cards stay inside the screen (page ${gw[0]}, cards end at ${Math.round(gw[2])}) at ${width}px`);   // against the phone's real width: a phone widens its own view when something sticks out
    await p.goto(BASE+'/dashboard');
    if(width===360){
      // the Feed page: a 16:9 picture is praised, another shape is only advised against; the page does not break on a phone
      await p.goto(BASE+'/admin/feed');
      await p.setInputFiles('#picture',{name:'wide.png',mimeType:'image/png',buffer:makePng(160,90)});await p.getByText('A good 16:9 picture.').waitFor();
      await p.setInputFiles('#picture',{name:'tall.png',mimeType:'image/png',buffer:makePng(90,160)});await p.getByText('Not 16:9. It is accepted').waitFor();
      assert.equal(await p.locator('#picture').evaluate(i=>i.files.length),1,'the picture stays chosen: nothing is refused');
      await p.goto(BASE+'/dashboard');
    }
    if(width===390){
      // Help: the Ask box in the phone menu finds answers while typing; the Help page filters too
      await p.goto(BASE+'/dashboard');await p.click('#more-open');await p.locator('#more-sheet').waitFor({state:'visible'});
      await p.fill('#faq-q','void');
      await p.getByText('How do I cancel (void) a booking?').first().waitFor();
      assert.equal(await p.locator('#sheet-menu').isHidden(),true,'while asking, the menu steps aside');
      await p.getByText('How do I cancel (void) a booking?').first().click();
      await p.getByText('Write the reason and type the void PIN').waitFor();
      assert.equal(await p.locator('#faq-res a.faqall').count(),1,'a link to all questions');
      await p.fill('#faq-q','বাতিল');await p.getByText('How do I cancel (void) a booking?').first().waitFor();   // Bangla words find it too
      await p.fill('#faq-q','how do i collect the rest of the money');await p.getByText('How do I collect the rest of the money?').first().waitFor();
      await p.fill('#faq-q','zzzzqq');await p.getByText('No question matches').waitFor();
      await p.fill('#faq-q','');assert.equal(await p.locator('#sheet-menu').isVisible(),true,'cleared: the menu is back');
      assert.equal(await p.locator('#faq-res').isHidden(),true);
      await p.fill('#faq-q','receipt');await p.locator('#faq-res a.faqall').click();await p.waitForURL('**/help');
      assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'the Help page fits the phone');
      const total=await p.locator('.faqi').count();assert.ok(total>=30,'the Owner sees all the questions ('+total+')');
      await p.fill('#help-q','cash');
      assert.ok(await p.locator('.faqi:not([hidden])').count()<total&&await p.locator('.faqi:not([hidden])').count()>=2,'typing narrows the list');
      assert.match(await p.locator('#help-count').innerText(),/ of \d+ questions/);
      await p.fill('#help-q','zzzzqq');await p.locator('#help-none').waitFor({state:'visible'});
      await p.fill('#help-q','');assert.equal(await p.locator('.faqi:not([hidden])').count(),total);
      await p.goto(BASE+'/dashboard');
    }
    // the small "i" buttons open a box that stays on the screen, one at a time
    const infos=await p.locator('.stats .info summary').all();assert.equal(infos.length,4,'four i buttons on the dashboard');
    for(const i of infos){
      await i.click();
      const box=await p.locator('.stats details.info[open] p').boundingBox();
      assert.ok(box&&box.x>=0&&box.x+box.width<=width+0.5,'the i box is fully on the screen ('+width+')');
      assert.equal(await p.locator('.stats details.info[open]').count(),1,'only one i box open');
    }
    await p.keyboard.press('Escape');assert.equal(await p.locator('.stats details.info[open]').count(),0,'Escape closes the i box');
    await infos[1].click();await p.click('h1');assert.equal(await p.locator('.stats details.info[open]').count(),0,'a tap elsewhere closes the i box');
    await p.click('#more-open');await p.locator('#more-sheet').waitFor({state:'visible'});
    assert.equal(await p.locator('#more-open').getAttribute('aria-expanded'),'true');
    const links=await p.locator('#more-sheet .sheet-grid a').evaluateAll(a=>a.map(x=>x.getAttribute('href')));
    assert.ok(links.length>=10,'the More sheet lists the whole menu ('+links.length+')');
    await p.locator('#more-sheet button:has-text("Log out")').scrollIntoViewIfNeeded();
    assert.equal(await p.locator('#more-sheet button:has-text("Log out")').isVisible(),true,'Log out is reachable on a phone');
    await p.keyboard.press('Escape');await p.locator('#more-sheet').waitFor({state:'hidden'});
    await p.click('#more-open');await p.click('#more-sheet .sheet-bg',{position:{x:10,y:10}});await p.locator('#more-sheet').waitFor({state:'hidden'});

    for(const href of links){
      await p.goto(href);
      const w=await p.evaluate(()=>[document.documentElement.scrollWidth,window.innerWidth]);
      assert.ok(w[0]<=w[1]+1,'no sideways scrolling on '+href+' at '+width+' (page '+w[0]+' > screen '+w[1]+')');
      // the last thing on the page must be reachable above the bottom bar
      const gap=await p.evaluate(()=>{const m=document.querySelector('.main');const t=document.querySelector('nav.tabs').getBoundingClientRect();return {pad:parseFloat(getComputedStyle(m).paddingBottom),bar:t.height};});
      assert.ok(gap.pad>=gap.bar,'content can scroll clear of the bottom bar on '+href);
    }
    await ctx.close();
  }

  // 2. tablet + computer: sidebar shows, bottom bar does not
  for(const width of [820,1280]){
    const ctx=await browser.newContext({storageState:STATE,viewport:{width,height:900}});
    const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/dashboard');
    const bar=await p.locator('nav.tabs').isVisible(),side=await p.locator('aside.side').isVisible();
    if(width>=900){assert.equal(side,true,'sidebar on a computer');assert.equal(bar,false,'no bottom bar on a computer');}
    if(width===1280){
      await p.goto(BASE+'/dashboard');
      assert.equal(await p.locator('aside .who img').count(),1,'the sidebar shows my picture');
      assert.equal(await p.locator('.topbar .userchip img').count(),1,'and so does the top bar');
      await p.goto(BASE+'/profile');p.once('dialog',d=>d.accept());
      await p.getByRole('button',{name:'Remove my photo'}).click();await p.getByText('Your picture was removed.').waitFor();
      assert.equal(await p.locator('aside .who img').count(),0,'back to the initials');
    }
    for(const href of ['/calendar','/pos','/reports','/cash','/admin/health','/settings']){
      await p.goto(BASE+href);
      const w=await p.evaluate(()=>[document.documentElement.scrollWidth,window.innerWidth]);
      assert.ok(w[0]<=w[1]+1,'no sideways scrolling on '+href+' at '+width);
    }
    await ctx.close();
  }
  // the staff link is quiet and at the very bottom of the public site
  {const ctx=await browser.newContext({storageState:STATE,viewport:{width:390,height:800}});const pb=await ctx.newPage();
   await pb.goto(BASE+'/');
   assert.equal(await pb.locator('.public-top a.public-staff').count(),0,'not in the top bar');
   const link=pb.locator('.public-foot a.public-staff');assert.equal(await link.count(),1);
   const [lb,fb]=await Promise.all([link.boundingBox(),pb.locator('.public-foot').boundingBox()]);
   assert.ok(lb.y+lb.height<=fb.y+fb.height+1,'the link sits inside the footer');
   const docH=await pb.evaluate(()=>document.documentElement.scrollHeight);assert.ok(lb.y+lb.height>docH-80,'and it is the last thing on the page');
   await ctx.close();}
  assert.deepEqual(errors,[],'no script errors');
  console.log('staff UI e2e: OK');
}finally{await browser.close();}
