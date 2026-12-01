// The features added after the first demo, clicked through in a real browser: online booking and payment, find booking,
// the price lock, Feed (story 24 h, news 15 days + Keep), the Store, money to pay back.
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';
import os from 'node:os';
import path from 'node:path';
const BASE=process.env.BASE_URL||'http://localhost:5173';
const shot=n=>path.join(os.tmpdir(),n);
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==','base64');
const day=n=>new Date(Date.now()+n*864e5).toLocaleDateString('en-CA',{timeZone:'Asia/Dhaka'});
try{
  const ctx=await browser.newContext({viewport:{width:1280,height:900},acceptDownloads:true});
  const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>d.accept());
  const noSideScroll=async(pg,what)=>assert.ok(await pg.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll: '+what);
  const D=day(3);
  await p.goto(BASE+'/#/public');await p.evaluate(()=>localStorage.clear());await p.reload();
  assert.deepEqual((await p.locator('.public-nav a').allInnerTexts()).map(t=>t.trim().toLowerCase()),['slots','feed','store','live']);

  // ── Owner: the Store is empty until products are ticked, then the Owner ticks one with a photo
  await p.goto(BASE+'/#/public/store');await p.getByText('The store is getting ready').waitFor();
  await p.goto(BASE+'/');await p.reload();
  await p.locator('nav [data-tab="Store listing"]').click();
  await p.locator('[data-site="2"]').check();await p.locator('[data-photo="2"]').setInputFiles({name:'ball.png',mimeType:'image/png',buffer:png});await p.waitForSelector('img[alt=""][width="56"]');
  await p.locator('[data-site="6"]').check();
  await p.locator('nav [data-tab="Retail POS"]').click(); // (stock stays as it is)

  // ── Customer on a phone: pick a slot, fill the form, pay on the (pretend) gateway page, get the ticket
  const phone=await (await browser.newContext({viewport:{width:390,height:844},acceptDownloads:true})).newPage();phone.on('pageerror',e=>errors.push(e.message));
  // same browser storage as the Owner: share it through a copy of localStorage
  const store=await p.evaluate(()=>localStorage.getItem('khulna-turf-v2'));
  await phone.goto(BASE+'/#/public');await phone.evaluate(s=>localStorage.setItem('khulna-turf-v2',s),store);
  await phone.goto(BASE+'/#/public');await phone.reload();
  await phone.locator(`[data-pub-day="${D}"]`).click().catch(async()=>{await phone.fill('#pub-date',D);});
  await phone.locator('a.ps-link').first().click();
  await phone.getByText('not held while you fill').waitFor();await noSideScroll(phone,'booking form');
  assert.equal(await phone.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).holds.length),0,'nothing is held while the form is filled');
  await phone.fill('#b-name','Sabbir Hasan');await phone.fill('#b-mobile','01912345678');  await phone.fill('#b-amount','800');await phone.getByRole('button',{name:'Pay securely'}).click();
  await phone.getByText('DEMO payment page').waitFor();await noSideScroll(phone,'payment page');
  assert.equal(await phone.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).holds.filter(h=>h.online).length),1,'pressing Pay holds the slot');
  await phone.getByRole('button',{name:/^Pay ৳800/}).click();
  await phone.locator('#ticket-img').waitFor();await phone.waitForFunction(()=>document.getElementById('ticket-img').complete&&document.getElementById('ticket-img').naturalWidth>0);
  await noSideScroll(phone,'ticket');
  const [dl]=await Promise.all([phone.waitForEvent('download'),phone.click('#save-ticket')]);assert.match(dl.suggestedFilename(),/\.png$/);
  await phone.screenshot({path:shot('new-ticket.png'),fullPage:true});
  const bookings=await phone.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings);
  assert.equal(bookings.length,1);assert.deepEqual([bookings[0].name,bookings[0].mobile,bookings[0].source,bookings[0].advance],['Sabbir Hasan','01912345678','online',800]);

  // second customer cancels; a third pays "but the slot is gone"
  await phone.goto(BASE+'/#/public');await phone.locator('a.ps-link').first().click();
  await phone.fill('#b-name','Nope');await phone.fill('#b-mobile','01811111111');await phone.getByRole('button',{name:'Pay securely'}).click();
  await phone.getByRole('button',{name:'Cancel'}).click();await phone.getByText('Nothing was charged').waitFor();
  assert.equal(await phone.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).holds.length),0,'a cancel lets the slot go');
  await phone.evaluate(()=>{});await phone.goto(BASE+'/#/public');await phone.locator('a.ps-link').first().click();
  await phone.fill('#b-name','Late Payer');await phone.fill('#b-mobile','01722222222');await phone.fill('#b-amount','700');await phone.getByRole('button',{name:'Pay securely'}).click();
  await phone.getByRole('button',{name:/slot is gone/}).click();await phone.getByText('paid back by the turf').waitFor();

  // ── Staff side: the shared storage has the online booking
  const fresh=await phone.evaluate(()=>localStorage.getItem('khulna-turf-v2'));
  await p.evaluate(s=>localStorage.setItem('khulna-turf-v2',s),fresh);await p.goto(BASE+'/');await p.reload();
  await p.locator('nav [data-tab="Find booking"]').click();
  await p.fill('#find-form [name=q]','5678');await p.getByRole('button',{name:'Search'}).click();
  await p.getByText('Sabbir Hasan').waitFor();assert.equal(await p.getByText('Late Payer').count(),0);await p.locator('td .badge',{hasText:'Online'}).waitFor();
  await p.locator('[data-collect]').first().click();await p.getByRole('button',{name:'Record demo payment'}).click();await p.getByText('Payment recorded').waitFor();
  await p.locator('nav [data-tab="Online payments"]').click();await p.getByText('Paid, but the slot was gone').waitFor();
  await p.fill('.dues-form [name=reference]','SSL-REF-1');await p.getByRole('button',{name:'Paid back'}).click();await p.getByText('Marked as paid back').waitFor();await p.getByText('SSL-REF-1').waitFor();

  // ── Prices: locked, wrong password, unlock, change, locked again, the public sees the new price; a special date price
  await p.locator('nav [data-tab="Prices"]').click();await p.locator('.lock-note:not(.open)').waitFor();
  assert.equal(await p.locator('#price-form input').first().isDisabled(),true);
  await p.fill('#unlock-form [name=password]','wrong');await p.getByRole('button',{name:'Unlock'}).click();await p.getByText(/not correct/).waitFor();
  await p.fill('#unlock-form [name=password]','owner');await p.getByRole('button',{name:'Unlock'}).click();await p.getByText('Prices are open',{exact:true}).waitFor();
  const wd=new Date(D+'T12:00:00').getDay(),input=`input[name="p-${wd}-0"]`;
  await p.fill(input,'2999');await p.getByRole('button',{name:'Save prices'}).click();await p.getByText(/1 price\(s\) changed/).waitFor();await p.locator('.lock-note:not(.open)').waitFor();
  await p.goto(BASE+'/#/public');await p.reload();await p.locator(`[data-pub-day="${D}"]`).click().catch(async()=>{await p.fill('#pub-date',D);});await p.locator('[data-pub-slot="0"]').getByText('৳2,999').waitFor();
  await p.goto(BASE+'/');await p.reload();await p.locator('nav [data-tab="Prices"]').click();
  await p.fill('#unlock-form [name=password]','owner');await p.getByRole('button',{name:'Unlock'}).click();
  await p.fill('#ex-form [name=date]',D);await p.fill('#ex-form [name=price]','4500');await p.fill('#ex-form [name=reason]','Cup final');await p.check('#ex-form [name=slot][value="1"]');await p.getByRole('button',{name:'Save special price'}).click();await p.getByText('Cup final').waitFor();
  await p.goto(BASE+'/#/public');await p.reload();await p.locator(`[data-pub-day="${D}"]`).click().catch(async()=>{await p.fill('#pub-date',D);});await p.locator('[data-pub-slot="1"]').getByText('৳4,500').waitFor();
  await p.goto(BASE+'/');await p.reload();

  // ── Feed: a story, news that fades, news that is kept
  await p.locator('nav [data-tab="Feed"]').click();
  await p.locator('#story-form [name=photo]').setInputFiles({name:'s.png',mimeType:'image/png',buffer:png});await p.getByRole('button',{name:'Post story'}).click();await p.getByText('The story is live for 24 hours.').waitFor();
  await p.fill('#post-form [name=title]','Fades away');await p.fill('#post-form [name=body]','This one is deleted after 15 days.');await p.getByRole('button',{name:'Publish'}).click();await p.getByText('The post was published.').waitFor();
  await p.fill('#post-form [name=title]','Stays for good');await p.fill('#post-form [name=body]','Kept.');await p.check('#post-form [name=keep]');await p.getByRole('button',{name:'Publish'}).click();await p.getByText('The post was published.').waitFor();
  await p.goto(BASE+'/#/public/news');await p.reload();assert.equal(await p.locator('.pub-story').count(),1);
  await p.locator('.pub-story').click();await p.locator('#storyview').waitFor({state:'visible'});await p.click('#storyclose');await p.locator('#storyview').waitFor({state:'hidden'});
  assert.equal(await p.locator('.news-card h3').count(),2);
  await p.goto(BASE+'/');await p.reload();await p.locator('nav [data-tab="Feed"]').click();
  await p.getByRole('button',{name:'Skip 25 hours'}).click();await p.getByText(/1 story deleted/).waitFor();
  await p.goto(BASE+'/#/public/news');await p.reload();assert.equal(await p.locator('.pub-story').count(),0,'the story is gone after 24 hours');assert.equal(await p.locator('.news-card h3').count(),2);
  await p.goto(BASE+'/');await p.reload();await p.locator('nav [data-tab="Feed"]').click();
  await p.getByRole('button',{name:'Skip 16 days'}).click();await p.getByText(/1 news deleted/).waitFor();
  await p.goto(BASE+'/#/public/news');await p.reload();assert.equal(await p.locator('.news-card h3').count(),1);assert.match(await p.locator('.news-card h3').innerText(),/Stays for good/i);

  // ── the public Store
  await p.goto(BASE+'/#/public/store');await p.reload();
  assert.equal(await p.locator('.store-card').count(),2);await p.getByText('Match football').waitFor();assert.ok(await p.locator('img.store-img').first().evaluate(i=>i.naturalWidth>0));
  assert.equal(await p.getByText('Club jersey').count(),0,'a product that was not ticked is not on the website');
  assert.doesNotMatch(await p.locator('body').innerText(),/stock|SKU/i);
  await p.screenshot({path:shot('new-store.png'),fullPage:true});
  const pm=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();pm.on('pageerror',e=>errors.push(e.message));
  await pm.goto(BASE+'/#/public');await pm.evaluate(s=>localStorage.setItem('khulna-turf-v2',s),await p.evaluate(()=>localStorage.getItem('khulna-turf-v2')));
  for(const h of ['#/public','#/public/news','#/public/store','#/public/live']){await pm.goto(BASE+'/'+h);await pm.reload();await noSideScroll(pm,h);}
  // ── a first visit by a person (not by this test robot) opens with sample content, so nothing looks empty
  const first=await (await browser.newContext({viewport:{width:1280,height:900}})).newPage();first.on('pageerror',e=>errors.push(e.message));
  await first.addInitScript(()=>Object.defineProperty(navigator,'webdriver',{get:()=>false}));
  await first.goto(BASE+'/#/public/news');await first.reload();assert.equal(await first.locator('.pub-story').count(),3);assert.equal(await first.locator('.news-card h3').count(),3);
  await first.goto(BASE+'/#/public/store');await first.reload();assert.equal(await first.locator('.store-card').count(),5);assert.equal(await first.locator('.store-card.soldout').count(),1);
  await first.goto(BASE+'/#/public');await first.reload();await first.locator(`[data-pub-day="${D}"]`).click().catch(async()=>{await first.fill('#pub-date',D);});assert.ok(await first.locator('a.ps-link').count()>3);assert.equal(await first.locator('.prime',{hasText:'HOT'}).count(),4);
  await first.screenshot({path:shot('new-first-slots.png'),fullPage:true});
  await first.goto(BASE+'/');await first.reload();await first.locator('nav [data-tab="Online payments"]').click();await first.getByText('Paid, but the slot was gone').waitFor();
  await first.locator('nav [data-tab="Find booking"]').click();await first.getByText('Imran Khan').waitFor();
  await first.screenshot({path:shot('new-first-find.png'),fullPage:true});
  assert.deepEqual(errors,[]);
  console.log('PASS: online booking, ticket, find booking, price lock, Feed clocks, Store, paybacks');
}finally{await browser.close();}
