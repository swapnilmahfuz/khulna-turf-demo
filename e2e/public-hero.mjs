// Real-browser check of the public hero (football and cricket taking turns, tap to play) and the Owner's cloud message.
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/public-hero.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];const watch=p=>{p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(m.type()==='error')errors.push(m.text());});};
try{
  // ---- the Owner writes the cloud message in Settings ----
  const octx=await browser.newContext({viewport:{width:1100,height:900}});const o=await octx.newPage();watch(o);
  await o.goto(BASE+'/login');await o.fill('#login',LOGIN);await o.fill('#password',PASS);await o.click('button.btn');await o.waitForURL('**/dashboard');
  await o.goto(BASE+'/settings');await o.locator('#settabs .settab',{hasText:'Public site'}).click();
  assert.equal(await o.locator('#offer_text').getAttribute('maxlength'),'20','the box stops typing at 20');
  await o.locator('#offer_text').pressSequentially('Cup entry open');
  assert.equal(await o.locator('#offer_count').innerText(),'14','the live count');
  await o.locator('#offer_text').fill('123456789012345678901');   // 21 characters: the box keeps only 20 (a longer one sent by a script is refused by the server, see the PHP tests)
  assert.equal((await o.locator('#offer_text').inputValue()).length,20,'the box cannot hold more than 20');
  assert.equal(await o.locator('#offer_count').innerText(),'20');
  await o.locator('#offer_text').fill('Cup entry open');
  await o.locator('input[name=offer_enabled]').check();
  await o.getByRole('button',{name:'Save cloud message'}).click();await o.getByText('The cloud message is on the public site.').waitFor();

  // ---- the public page: the cloud pops up, can be hidden for the visit, and the two stories take turns ----
  const ctx=await browser.newContext({viewport:{width:1280,height:900}});const pub=await ctx.newPage();watch(pub);
  await pub.clock.install();
  await pub.goto(BASE+'/');
  const cloud=pub.locator('#offer');await cloud.waitFor({state:'visible'});
  assert.equal((await pub.locator('#offer .cloudtxt').innerText()).trim().toLowerCase(),'cup entry open');
  assert.equal(await pub.locator('#offer .cloudtxt').evaluate(e=>getComputedStyle(e).textTransform),'uppercase','it follows the theme: capital letters');
  assert.equal(await pub.locator('.pub-stage').getAttribute('data-scene'),'football','the football story starts');
  assert.equal(await pub.locator('#scF').evaluate(e=>e.classList.contains('on')&&e.classList.contains('run')),true);
  assert.equal(await pub.locator('#scF .fpos').evaluate(e=>getComputedStyle(e).animationName),'fbPos');
  assert.equal(await pub.locator('.tr.trOut').evaluate(e=>getComputedStyle(e).animationName),'pubTrace','the borders keep drawing');
  assert.equal(await pub.locator('.tr.trIn').evaluate(e=>getComputedStyle(e).animationIterationCount),'infinite');
  // a tap on the left half: a shot at the left goal; on the right half: at the right goal
  const wrap=await pub.locator('.pub-pitch-wrap').boundingBox();
  await pub.mouse.click(wrap.x+wrap.width*0.2,wrap.y+wrap.height*0.5);
  assert.equal(await pub.locator('#scF').evaluate(e=>e.classList.contains('shot-l')),true,'tap left: shoot at the left goal');
  assert.equal(await pub.locator('#scF .fpos').evaluate(e=>getComputedStyle(e).animationName),'fbShotL');
  await pub.clock.runFor(800);
  await pub.mouse.click(wrap.x+wrap.width*0.8,wrap.y+wrap.height*0.5);
  assert.equal(await pub.locator('#scF').evaluate(e=>e.classList.contains('shot-r')&&!e.classList.contains('shot-l')),true,'tap right: shoot at the right goal');
  // after a while the cricket story takes over, smoothly (a cross-fade), then the football again
  await pub.clock.runFor(7000);
  assert.equal(await pub.locator('.pub-stage').getAttribute('data-scene'),'cricket','the cricket story follows');
  assert.equal(await pub.locator('#scC').evaluate(e=>e.classList.contains('on')&&e.classList.contains('run')),true);
  assert.equal(await pub.locator('#scF').evaluate(e=>e.classList.contains('on')),false,'the football fades out');
  assert.equal(await pub.locator('#scC .cpos').evaluate(e=>getComputedStyle(e).animationName),'crPos');
  assert.equal(await pub.locator('#scC .bat').evaluate(e=>getComputedStyle(e).animationName),'crBat');
  assert.equal(await pub.locator('#scC').evaluate(e=>getComputedStyle(e).transitionDuration),'1.2s','a soft cross-fade');
  await pub.waitForTimeout(1500);   // real time: the cross-fade
  assert.deepEqual(await pub.locator('.pub-pitch .fm').evaluateAll(a=>a.map(e=>getComputedStyle(e).opacity)),['0','0','0'],'cricket: no penalty boxes, no centre circle or line, no centre spot');
  assert.equal(await pub.locator('.pub-pitch .ropebase').evaluate(e=>getComputedStyle(e).opacity),'1','but the boundary circle stays');
  assert.equal(await pub.locator('.pub-pitch .ropebase').evaluate(e=>getComputedStyle(e).animationName),'pubDraw','and it is drawn in');
  assert.equal(await pub.locator('.pub-pitch .trRope').evaluate(e=>getComputedStyle(e).animationName),'pubTrace','with the moving light on it too');
  await pub.clock.runFor(1500);
  assert.equal(await pub.locator('#scF').evaluate(e=>e.classList.contains('run')),false,'the finished story is switched off');
  await pub.clock.runFor(800);
  await pub.mouse.click(wrap.x+wrap.width*0.5,wrap.y+wrap.height*0.5);   // tap in cricket: bowl again
  assert.ok(await pub.locator('#scC').evaluate(e=>e.getAnimations({subtree:true}).filter(a=>a.animationName!=='pubTrace').every(a=>a.currentTime<1500)),'cricket starts again from the first ball');
  await pub.clock.runFor(10600);
  assert.equal(await pub.locator('.pub-stage').getAttribute('data-scene'),'football','and back to football');
  await pub.waitForTimeout(1500);
  assert.deepEqual(await pub.locator('.pub-pitch .fm').evaluateAll(a=>a.map(e=>getComputedStyle(e).opacity)),['1','1','1'],'the football lines are back with the football');
  await pub.screenshot({path:'/tmp/pub-hero.png'});
  // the visitor hides the cloud: it stays hidden for this visit, but a NEW message shows again
  await pub.locator('#offer .cloudx').click({force:true});
  assert.equal(await cloud.isHidden(),true);
  await pub.reload();assert.equal(await pub.locator('#offer').isHidden(),true,'hidden for this visit');
  await o.locator('#offer_text').fill('Eid cup soon');await o.getByRole('button',{name:'Save cloud message'}).click();await o.getByText('The cloud message is on').waitFor();
  await pub.reload();await pub.locator('#offer').waitFor({state:'visible'});

  // ---- the floodlights: two lamps with six bulbs each, switch on with a flicker, then keep blinking a little ----
  const lctx=await browser.newContext({viewport:{width:1280,height:900}});const lp=await lctx.newPage();watch(lp);
  await lp.goto(BASE+'/');
  assert.equal(await lp.locator('.pub-light').count(),2);assert.equal(await lp.locator('.pub-lamp i').count(),12,'six bulbs on each of the two lamps');
  const start=await lp.locator('.pub-light.l1 .pub-beam').evaluate(e=>getComputedStyle(e).animationName);assert.match(start,/beamOn/,'it switches on with a flicker');
  await lp.waitForTimeout(3200);
  const live=await lp.locator('.pub-light.l1 .pub-beam').evaluate(e=>getComputedStyle(e).animationName);assert.match(live,/beamLive/,'then it lives on');
  const samples=await lp.evaluate(()=>new Promise(res=>{const out={b1:[],b2:[],bulb:[]};const t0=performance.now();(function tick(){
    out.b1.push(+getComputedStyle(document.querySelector('.pub-light.l1 .pub-beam')).opacity);out.b2.push(+getComputedStyle(document.querySelector('.pub-light.l2 .pub-beam')).opacity);
    out.bulb.push(...[...document.querySelectorAll('.pub-lamp i')].map(i=>+getComputedStyle(i).opacity));
    if(performance.now()-t0<9500)setTimeout(tick,60);else res(out);})();}));
  assert.ok(Math.min(...samples.b1)<0.35&&Math.max(...samples.b1)>0.5,'the left beam dips and recovers (min '+Math.min(...samples.b1).toFixed(2)+', max '+Math.max(...samples.b1).toFixed(2)+')');
  assert.ok(Math.min(...samples.b2)<0.35&&Math.max(...samples.b2)>0.5,'the right beam dips and recovers too');
  assert.ok(Math.min(...samples.bulb)<0.5&&Math.max(...samples.bulb)===1,'some bulbs blink (min '+Math.min(...samples.bulb).toFixed(2)+')');
  assert.ok(new Set(samples.b1.map(v=>v.toFixed(2))).size>10,'the light moves smoothly, it is not a fixed picture');
  // the lamp sits at the tip of its beam
  const [lb,bb]=await Promise.all([lp.locator('.pub-light.l1 .pub-lamp').boundingBox(),lp.locator('.pub-light.l1').boundingBox()]);
  assert.ok(lb.y<=bb.y+60,'the lamp is at the top of the beam');
  await lctx.close();

  // ---- phones: nothing sticks out sideways, the cloud does not sit on the other labels ----
  const mctx=await browser.newContext({viewport:{width:360,height:780},isMobile:true,hasTouch:true});const m=await mctx.newPage();watch(m);
  await m.goto(BASE+'/');await m.locator('#offer').waitFor({state:'visible'});await m.waitForTimeout(1800);
  assert.ok(await m.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'no sideways scrolling on a phone');
  const [cb,pb]=await Promise.all([m.locator('#offer .cloudin').boundingBox(),m.locator('.pub-prime').boundingBox()]);
  assert.ok(cb.y+cb.height<=pb.y+8||cb.x+cb.width<=pb.x+4,'the cloud does not cover the Prime time label');
  assert.ok(cb.x>=0&&cb.x+cb.width<=360,'the cloud is fully on the screen');

  // ---- people who asked for less motion: a calm football field, no moving story, the cloud still shows ----
  const rctx=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'});const r=await rctx.newPage();watch(r);
  await r.goto(BASE+'/');await r.waitForTimeout(1500);
  assert.equal(await r.locator('#scF').evaluate(e=>e.classList.contains('on')&&!e.classList.contains('run')),true,'the football field shows, nothing runs');
  assert.equal(await r.locator('.pub-stage').getAttribute('data-scene'),null);
  assert.equal(await r.locator('.tr.trOut').evaluate(e=>getComputedStyle(e).display),'none','no moving light on the lines');
  assert.equal(await r.locator('#scC').evaluate(e=>getComputedStyle(e).opacity),'0');
  assert.equal(await r.locator('#offer').isVisible(),true,'the message still shows');
  assert.equal(await r.locator('.pub-light.l1 .pub-beam').evaluate(e=>getComputedStyle(e).animationName),'none','the lights do not blink for them');
  assert.equal(await r.locator('.pub-lamp i').first().evaluate(e=>getComputedStyle(e).animationName),'none');

  // ---- the day chips say the month and year, the date box has its own row, every card has its date, a refresh starts from today ----
  {
    const dctx=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true});const d=await dctx.newPage();watch(d);
    await d.goto(BASE+'/');await d.waitForTimeout(400);
    assert.match(await d.locator('.pub-chip.on .my').innerText(),/^[A-Za-z]{3} \d{4}$/,'the chip says the month and year (like Dec 2026)');
    assert.match(await d.locator('.pub-chip.on b').innerText(),/^\d{1,2}(st|nd|rd|th)$/i,'and the day with 5th / 6th');
    const chips=await d.locator('.pub-days').boundingBox(),row=await d.locator('.pub-pickrow').boundingBox();
    assert.ok(row.y>=chips.y+chips.height-2,'the date box is its own row below the chips');assert.ok(row.x>=0&&row.x+row.width<=390);
    assert.equal(await d.locator('.pub-days input').count(),0,'nothing hides at the end of the sliding chips');
    const todayText=await d.locator('.pub-h2').innerText();
    const later=new Date(Date.now()+6*864e5).toISOString().slice(0,10);
    await d.fill('#pub-date',later.split('-').reverse().join('/'));await d.waitForFunction(t=>document.querySelector('.pub-h2').innerText!==t,todayText);
    await d.waitForTimeout(400);
    assert.notEqual(await d.locator('.pub-h2').innerText(),todayText,'the picked day shows');
    const cardDate=(await d.locator('.ps .d').first().innerText()).trim();assert.ok(cardDate.length>6,'each slot card carries its date: '+cardDate);
    assert.equal(new URL(d.url()).search,'','the picked day is taken out of the address');
    await d.reload();await d.waitForTimeout(400);
    assert.equal(await d.locator('.pub-h2').innerText(),todayText,'a refresh starts from today again');
    await dctx.close();
  }

  // ---- the Owner switches the cloud off: it is gone ----
  await o.locator('input[name=offer_enabled]').uncheck();await o.getByRole('button',{name:'Save cloud message'}).click();await o.getByText('The cloud message is off.').waitFor();
  await r.reload();assert.equal(await r.locator('#offer').count(),0,'switched off: no cloud');
  assert.deepEqual(errors,[],'no script errors');
  console.log('public hero e2e: OK');
}finally{await browser.close();}
