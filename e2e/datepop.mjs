// Real-browser check of the popup calendar (R72) on the staff booking calendar and the public site.
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/datepop.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const DMY=iso=>iso.split('-').reverse().join('/');
const addDays=(iso,n)=>new Date(Date.parse(iso+'T00:00:00Z')+n*864e5).toISOString().slice(0,10);
try{
  // one sign-in for the whole run (the login box allows only a few tries a minute)
  let STATE;{const bc=await browser.newContext();const bp=await bc.newPage();await bp.goto(BASE+'/login');await bp.fill('#login',LOGIN);await bp.fill('#password',PASS);await bp.click('button.btn');await bp.waitForURL('**/dashboard');STATE=await bc.storageState();await bc.close();}
  for(const [name,vp] of [['computer',{width:1280,height:900}],['phone',{width:390,height:800,hasTouch:true,isMobile:true,deviceScaleFactor:3}]]){
    // ---- staff
    const ctx=await browser.newContext({storageState:STATE,viewport:{width:vp.width,height:vp.height},hasTouch:!!vp.hasTouch,isMobile:!!vp.isMobile,deviceScaleFactor:vp.deviceScaleFactor||1});const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(BASE+'/calendar');
    const today=await p.locator('#grid').getAttribute('data-date');
    await p.locator('.dpick .dp-btn').click();
    const pop=p.locator('.dpp');await pop.waitFor();
    assert.equal(await pop.locator('.dpp-dow span').first().innerText(),'Sa',name+': the week starts on Saturday');
    assert.equal(await pop.locator('.dpp-dow span').last().innerText(),'Fr');
    assert.ok(await pop.locator('.dpp-d.today').count()>=1,name+': today is marked');
    assert.equal(await pop.locator('.dpp-d.sel').count(),1,name+': one chosen day');
    assert.equal(await pop.locator('.dpp-d.we').count()>=8,true,name+': Fridays and Saturdays are tinted');
    // the days before today cannot be chosen on the booking calendar
    assert.equal(await pop.locator(`.dpp-d[data-iso="${addDays(today,-1)}"]`).isDisabled(),true,name+': yesterday is greyed out');
    // Tomorrow
    await pop.getByRole('button',{name:'Tomorrow',exact:true}).click();
    await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,addDays(today,1));
    await p.locator('.dpick #date').waitFor();   // the page was just loaded again: wait until the date box script has run
    assert.equal(await p.locator('#date').inputValue(),DMY(addDays(today,1)),name+': the box says tomorrow as DD/MM/YYYY');
    assert.equal(await p.locator('.dpp').count(),0,name+': the popup closes after a choice');
    // a day picked from the grid
    await p.locator('.dpick .dp-btn').click();
    const target=addDays(today,5);
    await p.locator(`.dpp-d[data-iso="${target}"]`).click();
    await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,target);
    // the month list and Esc
    await p.locator('.dpick .dp-btn').click();
    await p.locator('.dpp-ttl').click();assert.equal(await p.locator('.dpp-m').count(),12,name+': the month list shows 12 months');
    await p.keyboard.press('Escape');assert.equal(await p.locator('.dpp').count(),0,name+': Esc closes it');
    // no sideways scroll
    assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true,name+': no sideways scroll');
    if(name==='phone'){await p.locator('.dpick .dp-btn').tap();const b=await p.locator('.dpp').boundingBox();assert.ok(b.y+b.height>=790&&b.width>=388,'the phone shows a bottom sheet');await p.waitForTimeout(400);await p.screenshot({path:'/tmp/datepop-staff-phone.png'});await p.touchscreen.tap(195,60);assert.equal(await p.locator('.dpp').count(),0,'a tap outside closes the sheet');assert.notEqual(await p.evaluate(()=>document.activeElement&&document.activeElement.tagName),'INPUT','the text box is not focused (no keyboard pops up on an iPhone)');assert.equal(new URL(p.url()).pathname,'/calendar','the tap that closed the sheet did not click anything underneath');}
    else{await p.locator('.dpick .dp-btn').click();await p.waitForTimeout(400);await p.screenshot({path:'/tmp/datepop-staff.png'});await p.keyboard.press('Escape');}
    // a date box with no limits (audit): old days can be chosen
    await p.goto(BASE+'/audit');await p.locator('.dpick .dp-btn').first().click();
    assert.equal(await p.locator('.dpp-d:not(.out):not(:disabled)').count()>=28,true,name+': a date box with no limits has every day open');
    await ctx.close();
    // ---- public
    const pc=await browser.newContext({viewport:{width:vp.width,height:vp.height},hasTouch:!!vp.hasTouch,isMobile:!!vp.isMobile,deviceScaleFactor:vp.deviceScaleFactor||1});const q=await pc.newPage();q.on('pageerror',e=>errors.push(e.message));
    await q.goto(BASE+'/');
    const ptoday=await q.locator('#pub-date').getAttribute('data-dp-text')!==null?DMY(await q.evaluate(()=>document.querySelector('.pub-pickrow input[type=hidden]').value)):'';
    await q.locator('.pub-pickrow .dp-btn').click();
    const pp=q.locator('.dpp');await pp.waitFor();
    assert.equal(await pp.evaluate(e=>e.classList.contains('dpp-pub')),true,name+': the public popup wears the dark theme');
    const max=await q.locator('.pub-pickrow').evaluate(f=>f.querySelector('.dp-native').max);
    for(let i=0;i<4&&await pp.locator(`.dpp-d[data-iso="${addDays(max,1)}"]`).count()===0;i++)await pp.locator('.dpp-nav button').last().click();
    assert.equal(await pp.locator(`.dpp-d[data-iso="${addDays(max,1)}"]`).isDisabled(),true,name+': days beyond the allowed window are greyed out');
    assert.equal(await pp.locator(`.dpp-d[data-iso="${max}"]`).isDisabled(),false,name+': the last allowed day can be chosen');
    await q.waitForTimeout(400);await q.screenshot({path:'/tmp/datepop-public-'+name+'.png'});
    await pp.locator(`.dpp-d[data-iso="${max}"]`).click();
    await q.waitForURL(u=>u.toString().includes('date='+max));
    assert.equal(await q.locator('.pub-pickrow .dpick input[data-dp-text]').inputValue(),DMY(max),name+': the public box shows the chosen day');
    await pc.close();
  }
  assert.deepEqual(errors,[],'no page errors');
  console.log('datepop OK');
}finally{await browser.close();}
