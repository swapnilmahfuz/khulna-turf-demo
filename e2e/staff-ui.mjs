// Real-browser check of the staff screens on phones, tablets and computers (Laravel app served locally).
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/staff-ui.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
try{
  // 1. phones: bottom bar, More sheet, nothing hidden, no sideways scrolling on any menu page
  for(const width of [360,390]){
    const ctx=await browser.newContext({viewport:{width,height:800},isMobile:true,hasTouch:true});
    const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/login');await p.fill('#login',LOGIN);await p.fill('#password',PASS);await p.click('button.btn');await p.waitForURL('**/dashboard');

    const tabs=await p.locator('nav.tabs > *').count();
    assert.ok(tabs>=2&&tabs<=5,'the bottom bar has 2 to 5 buttons, found '+tabs);
    for(const b of await p.locator('nav.tabs > *').all()){
      const r=await b.boundingBox();assert.ok(r&&r.x>=0&&r.x+r.width<=width+0.5,'every bottom button is fully on the screen ('+width+')');
      assert.ok(r.height>=48,'bottom buttons are big enough to tap');
    }
    assert.equal(await p.locator('aside.side').isVisible(),false,'no sidebar on a phone');

    // choosing a date shows that day at once; there is no Show button to forget
    await p.goto(BASE+'/calendar');
    assert.equal(await p.getByRole('button',{name:'Show',exact:true}).count(),0,'no Show button on the booking calendar');
    const day=new Date(Date.now()+5*864e5).toISOString().slice(0,10);
    await p.fill('#date',day);await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,day);
    assert.equal(await p.locator('#grid').getAttribute('data-date'),day,'the calendar shows the chosen day');
    assert.equal(new URL(p.url()).search,'','the chosen day is not left in the address');
    await p.reload();
    const today=await p.locator('#date').getAttribute('min');
    assert.equal(await p.locator('#grid').getAttribute('data-date'),today,'a refresh starts from today again');
    assert.equal(await p.locator('#date').inputValue(),today,'and the date box says today too (no stale value)');
    await p.goto(BASE+'/dashboard');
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
    const ctx=await browser.newContext({viewport:{width,height:900}});
    const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/login');await p.fill('#login',LOGIN);await p.fill('#password',PASS);await p.click('button.btn');await p.waitForURL('**/dashboard');
    const bar=await p.locator('nav.tabs').isVisible(),side=await p.locator('aside.side').isVisible();
    if(width>=900){assert.equal(side,true,'sidebar on a computer');assert.equal(bar,false,'no bottom bar on a computer');}
    for(const href of ['/calendar','/pos','/reports','/cash','/admin/health','/settings']){
      await p.goto(BASE+href);
      const w=await p.evaluate(()=>[document.documentElement.scrollWidth,window.innerWidth]);
      assert.ok(w[0]<=w[1]+1,'no sideways scrolling on '+href+' at '+width);
    }
    await ctx.close();
  }
  assert.deepEqual(errors,[],'no script errors');
  console.log('staff UI e2e: OK');
}finally{await browser.close();}
