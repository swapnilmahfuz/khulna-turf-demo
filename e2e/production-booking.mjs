// Real-browser test of the production booking flow (Laravel app served locally, real database).
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/production-booking.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';
import os from 'node:os';
import path from 'node:path';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const shot=n=>path.join(os.tmpdir(),n);
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const watch=p=>{p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(m.type()==='error')errors.push(m.text());});};
try{
  const ctx=await browser.newContext({viewport:{width:1280,height:900}});
  const p=await ctx.newPage();watch(p);
  await p.goto(BASE+'/login');await p.fill('#login',LOGIN);await p.fill('#password',PASS);await p.click('button.btn');
  await p.waitForURL(BASE+'/dashboard');

  // Owner sets the void PIN
  await p.goto(BASE+'/settings');await p.fill('#pin','482913');await p.fill('#pin_confirmation','482913');await p.getByRole('button',{name:'Save PIN'}).click();
  await p.getByText('The void PIN was saved').waitFor();

  // Prices are locked until the Owner types the password; saving locks again (R37)
  await p.goto(BASE+'/prices');await p.locator('.locked-note').waitFor();
  assert.equal(await p.locator('input[name="prices[1][1]"]').isDisabled(),true);
  await p.fill('#pw','wrong-password');await p.getByRole('button',{name:'Unlock'}).click();await p.getByText('The password is not correct').waitFor();
  await p.fill('#pw',PASS);await p.getByRole('button',{name:'Unlock'}).click();await p.getByText('Prices are open',{exact:true}).waitFor();
  // one slot at a time: pick a slot from the list (time in brackets), step with the arrows, the others are hidden
  assert.equal(await p.locator('.pslot[data-slot="1"]').isVisible(),true);assert.equal(await p.locator('.pslot[data-slot="2"]').isVisible(),false);
  await p.selectOption('#slotpick','15');assert.equal(await p.locator('.pslot[data-slot="15"]').isVisible(),true);assert.equal(await p.locator('.pslot[data-slot="1"]').isVisible(),false);
  assert.match(await p.locator('#slotpick option:checked').innerText(),/^Slot 15 \(9:00 pm – 10:30 pm\)/);
  await p.click('#slot-next');assert.equal(await p.locator('#slotpick').inputValue(),'16');assert.equal(await p.locator('#slot-next').isDisabled(),true);
  await p.click('#slot-prev');assert.equal(await p.locator('#slotpick').inputValue(),'15');
  await p.screenshot({path:shot('prod-1b-prices.png')});
  await p.selectOption('#slotpick','1');
  await p.fill('input[name="prices[1][1]"]','1950');await p.getByRole('button',{name:'Save prices'}).click();
  await p.getByText('1 price(s) changed and locked again').waitFor();await p.locator('.locked-note').waitFor();
  assert.equal(await p.locator('input[name="prices[1][1]"]').inputValue(),'1950');

  // Calendar: 16 slots, counts with text, the Verify QR link
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));
  assert.equal(await p.locator('.slot').count(),16);
  await p.getByText('Slots booked').waitFor();await p.getByText('Slots available').waitFor();
  assert.equal(await p.locator('#n-available').innerText(),'16');
  await p.screenshot({path:shot('prod-1-calendar.png'),fullPage:true});
  // the date box always reads DD/MM/YYYY, whatever the browser's language is (R70)
  assert.match(await p.locator('#date').inputValue(),/^\d{2}\/\d{2}\/\d{4}$/);
  assert.equal(await p.locator('#date').getAttribute('placeholder'),'DD/MM/YYYY');
  assert.match(await p.locator('#seldate strong').innerText(),/\d{1,2}(st|nd|rd|th) \w+ 20\d\d, \w+day/);
  await p.fill('#date','31/02/2027');await p.locator('#date').blur();
  assert.equal(await p.locator('#date').evaluate(e=>e.classList.contains('dp-bad')),true,'an impossible date turns red and nothing is sent');
  const wantDay=new Date(Date.now()+8*864e5).toISOString().slice(0,10);
  await p.fill('#date','');await p.type('#date',wantDay.split('-').reverse().join(''));   // typing only the digits: the slashes come by themselves
  await p.waitForURL(u=>new URL(u).pathname==='/calendar');await p.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,wantDay);
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));

  // Pick a slot: a hold is created and the booking form opens
  await p.locator('.slot[data-slot="14"]').click();
  await p.waitForURL(/\/bookings\/create/);
  await p.getByText('Held for you:').waitFor();
  assert.match(await p.locator('#left').innerText(),/^0[0-5]:\d\d$/);
  await p.fill('#mobile','01711111111');await p.fill('#name','Rahim Uddin');await p.fill('#payment_amount','500');
  assert.match(await p.locator('#s-due').innerText(),/\d/);
  await p.screenshot({path:shot('prod-2-form.png')});
  await p.getByRole('button',{name:'Confirm booking'}).click();
  await p.waitForURL(/\/receipt/);
  await p.getByText('Rahim Uddin').waitFor();await p.getByText('01711111111').waitFor();
  assert.equal(await p.locator('#rc-qr').evaluate(i=>i.complete&&i.naturalWidth>0),true,'the QR image loads (CSP allows it)');
  await p.screenshot({path:shot('prod-3-receipt.png')});
  const code=(await p.locator('.rc-code').innerText()).trim();
  assert.match(code,/^KT-\d{7,8}(-\d+)?$/);
  // The receipt can be saved as a JPG (drawn in the browser) and shared as one
  const [rdl]=await Promise.all([p.waitForEvent('download'),p.click('#download')]);
  assert.equal(rdl.suggestedFilename(),code+'-receipt.jpg');
  const jpg=await (await import('node:fs/promises')).readFile(await rdl.path());
  assert.equal(jpg[0],0xff);assert.equal(jpg[1],0xd8);assert.ok(jpg.length>20000,'the JPG is a real picture, not empty');
  const jw=jpg.readUInt16BE(jpg.indexOf(Buffer.from([0xff,0xc0]))+7);assert.equal(jw,1200,'the JPG is 1200 px wide');
  const [rdl2]=await Promise.all([p.waitForEvent('download'),p.click('#share')]);  // no share sheet in this browser: it falls back to saving
  assert.equal(rdl2.suggestedFilename(),code+'-receipt.jpg');
  await p.getByText('Attach it in WhatsApp').waitFor();
  await rdl.saveAs(shot('prod-3-receipt.jpg'));

  // The slot now shows Booked; a second hold on it is refused
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));
  assert.equal(await p.locator('.slot[data-slot="14"]').getAttribute('data-status'),'booked');
  assert.match(await p.locator('.slot[data-slot="14"] .who').innerText(),/Rahim Uddin · 01711111111/,'staff see the name and number on a booked slot (R67)');
  assert.equal(await p.locator('#n-booked').innerText(),'1');

  // Booking page: collect the balance, entry, then void with PIN and refund
  await p.goto(BASE+'/bookings/'+code);
  await p.getByText('Balance due').first().waitFor();
  await p.locator('form:has(h2:text("Collect payment")) #amount').fill('99999');
  await p.locator('form:has(h2:text("Collect payment")) button.btn').click();
  await p.getByText(/more than the due amount/).waitFor();
  const due=Number((await p.locator('tr:has(td:text-is("Due")) b').innerText()).replace(/\D/g,''));
  await p.locator('form:has(h2:text("Collect payment")) #amount').fill(String(due));
  await p.locator('form:has(h2:text("Collect payment")) button.btn').click();
  await p.getByText('Payment saved.').waitFor();
  await p.getByText('Fully paid').first().waitFor();
  await p.getByText('Watch login').waitFor();
  await p.getByRole('button',{name:'Authorize entry'}).click();
  await p.getByText('Entry authorized.').first().waitFor();

  // Verify QR (Staff/Owner) and the public page for a stranger
  await p.goto(BASE+'/verify');await p.fill('#q',code);await p.getByRole('button',{name:'Find booking'}).click();
  await p.waitForURL(/\/v\//);
  await p.getByText('Rahim Uddin').waitFor();                       // logged in: full details
  const publicUrl=p.url();
  const anon=await (await browser.newContext()).newPage();watch(anon);
  await anon.goto(publicUrl);await anon.getByText(code).waitFor();await anon.getByText('Fully paid').waitFor();
  const text=await anon.evaluate(()=>document.body.innerText);
  assert.ok(!text.includes('Rahim')&&!text.includes('01711111111')&&!/Total|Paid|৳/.test(text),'a stranger sees no name, mobile or amount');
  await anon.screenshot({path:shot('prod-4-public.png')});

  // Void: wrong PIN refused, right PIN frees the slot; refund 1..paid
  await p.goto(BASE+'/bookings/'+code);
  const v=p.locator('form:has(h2:text("Void booking"))');
  await v.locator('#reason').fill('Customer cancelled');await v.locator('#pin').fill('000000');await v.getByRole('button',{name:'Void booking'}).click();
  await p.getByText('The void PIN is wrong.').waitFor();
  await v.locator('#reason').fill('Customer cancelled');await v.locator('#pin').fill('482913');
  await v.locator('#refund-on').check();await v.locator('#refund_amount').fill('300');
  await v.getByRole('button',{name:'Void booking'}).click();
  await p.getByText('The booking was voided').waitFor();await p.getByText('Refund ৳300').waitFor();
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));
  assert.equal(await p.locator('.slot[data-slot="14"]').getAttribute('data-status'),'available');

  // Ended slots are hidden behind a button (today)
  await p.goto(BASE+'/calendar');
  const ended=Number(await p.locator('.slot[data-status="ended"]').count());
  if(ended>0){
    assert.equal(await p.locator('.slot[data-status="ended"]:visible').count(),0);
    await p.locator('#toggle-ended').click();
    await p.waitForFunction(n=>[...document.querySelectorAll('.slot[data-status="ended"]')].filter(e=>!e.hidden).length===n,ended,{timeout:5000});   // the page shows them a moment after the click
    assert.equal(await p.locator('.slot[data-status="ended"]:visible').count(),ended);
  }

  // ---- Phase 5: shop, expenses, daily cash, reports ----
  await p.goto(BASE+'/products');
  await p.fill('#name','Football');await p.fill('#price','800');await p.fill('#stock','5');await p.fill('#category','Balls');
  await p.getByRole('button',{name:'Add product'}).click();await p.getByText('Product added.').waitFor();
  await p.goto(BASE+'/pos');
  assert.equal(await p.locator('#complete').isDisabled(),true,'Complete sale waits until something is picked');
  await p.fill('#psearch','zzz');assert.equal(await p.locator('.prow:visible').count(),0);await p.locator('#pnone').waitFor();
  await p.fill('#psearch','foot');assert.equal(await p.locator('.prow:visible').count(),1);await p.fill('#psearch','');
  await p.locator('.stepbtn[data-step="1"]').first().click();
  await p.waitForFunction(()=>document.getElementById('p-total').textContent==='800');
  assert.equal(await p.locator('#complete').isDisabled(),false);assert.match(await p.locator('#p-count').innerText(),/1 item/);
  await p.locator('.stepbtn[data-step="-1"]').first().click();assert.equal(await p.locator('#complete').isDisabled(),true);
  await p.locator('input.qty').first().fill('2');
  await p.waitForFunction(()=>document.getElementById('p-total').textContent==='1,600');
  await p.fill('#discount','100');
  await p.waitForFunction(()=>document.getElementById('p-total').textContent==='1,500');
  await p.screenshot({path:shot('prod-6-pos.png')});
  await p.getByRole('button',{name:'Complete sale'}).click();
  await p.waitForURL(/\/pos\/sales\/RS-\d{6}\/receipt/);
  await p.getByText('2 × 800').waitFor();await p.getByText('Discount').waitFor();
  await p.goto(BASE+'/pos');
  assert.equal(await p.locator('.pstock').first().innerText(),'3 in stock','stock went down to 3');
  await p.locator('input.qty').first().fill('9');
  assert.equal(await p.locator('input.qty').first().evaluate(i=>i.validity.rangeOverflow),true,'the browser stops a quantity above the stock (the server checks it again)');
  // expense (cash)
  await p.goto(BASE+'/expenses');
  await p.fill('#amount','250');await p.fill('#description','Bulb');await p.getByRole('button',{name:'Save expense'}).click();
  await p.getByText('Expense saved.').waitFor();await p.getByText('Total ৳250').waitFor();
  // daily cash: expected shows, count by notes with live difference, then save
  await p.goto(BASE+'/cash');
  const expected=Number((await p.locator('#expected').innerText()).replace(/\D/g,''));
  const exact=expected;                                            // count exactly the expected amount with 500s and 5s
  await p.locator('#count input[data-d="500"]').fill(String(Math.floor(exact/500)));
  await p.locator('#count input[data-d="5"]').fill(String(Math.floor((exact%500)/5)));
  await p.fill('#others',String(exact%5));
  await p.waitForFunction(()=>document.getElementById('c-verdict').textContent==='Match');
  await p.screenshot({path:shot('prod-7-cash.png'),fullPage:true});
  await p.getByRole('button',{name:'Save cash check'}).click();
  await p.getByText('The cash count was saved.').waitFor();
  await p.getByText('Match',{exact:true}).first().waitFor();
  // adjustment
  await p.fill('#m-amount','100');await p.fill('#reason','Savings');await p.getByRole('button',{name:'Save',exact:true}).last().click();
  // daily report: generate twice, the count goes up; changing figures marks it outdated
  await p.goto(BASE+'/reports/daily');
  await p.getByRole('button',{name:'Generate daily report'}).click();await p.getByText('Generated 1 time(s)').waitFor();
  await p.getByRole('button',{name:'Generate daily report'}).click();await p.getByText('Generated 2 time(s)').waitFor();
  await p.getByText('Refunds (not an expense)').waitFor();
  await p.screenshot({path:shot('prod-8-report.png'),fullPage:true});
  // reports page + CSV
  await p.goto(BASE+'/reports');await p.getByText('Booking sales value').waitFor();await p.getByText('Kept from voided bookings').waitFor();
  const d0=new Date(Date.now()-864e5).toISOString().slice(0,10),d1=new Date(Date.now()+864e5).toISOString().slice(0,10);
  const csv=await p.request.get(BASE+`/reports/export.csv?type=sales&from=${d0}&to=${d1}`);
  assert.equal(csv.status(),200);assert.match(await csv.text(),/RS-\d{6}/);
  // dashboard: tabs (R53); the Money tab has today's collection first
  await p.goto(BASE+'/dashboard');
  assert.match(await p.locator('.stat').first().innerText(),/Slots booked today/);
  await p.getByRole('link',{name:'Upcoming'}).click();await p.getByText('Future bookings').first().waitFor();
  await p.getByRole('link',{name:'Money'}).click();
  assert.match(await p.locator('.stat').first().innerText(),/Today’s collection/);

  // ---- Phase 6: news, maintenance, staff, scoreboard, the public site ----
  await p.goto(BASE+'/settings');await p.fill('#contact_phone','01711000000');await p.getByRole('button',{name:'Save settings'}).click();await p.getByText('Settings saved.').waitFor();
  await p.goto(BASE+'/admin/feed');
  await p.fill('#title','New floodlights');await p.fill('#body','Brighter, even light across the whole pitch.');await p.getByRole('button',{name:'Publish'}).click();
  await p.getByText('The post was published.').waitFor();
  // a story (one picture, gone after 24 hours) and a kept news post with a picture
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==','base64');
  await p.setInputFiles('#story_picture',{name:'story.png',mimeType:'image/png',buffer:png});await p.getByRole('button',{name:'Post story'}).click();await p.getByText('The story is live for 24 hours').waitFor();
  await p.fill('#title','Kept for good');await p.fill('#body','This one stays.');await p.setInputFiles('#picture',{name:'n.png',mimeType:'image/png',buffer:png});await p.check('input[name=keep] >> nth=0');await p.getByRole('button',{name:'Publish'}).click();
  await p.getByText('The post was published.').waitFor();await p.getByText('Kept',{exact:true}).first().waitFor();
  // 16:9 is advised, nothing is refused: the chosen picture is previewed and a 1 x 1 one is accepted above
  await p.setInputFiles('#picture',{name:'sq.png',mimeType:'image/png',buffer:png});await p.locator('#sp-new img').waitFor();await p.getByText('Not 16:9. It is accepted; the edges may be cut to fit.').first().waitFor();
  await p.setInputFiles('#picture',[]);
  // Feature the OLDER post: it goes to the top (Owner list and public Feed); a story picture can be changed; a post can be edited and deleted
  await p.locator('.npost:has-text("New floodlights")').getByRole('button',{name:'☆ Feature'}).click();
  await p.getByText('The post is featured').waitFor();
  assert.match(await p.locator('.npost').first().innerText(),/New floodlights/,'a featured post is first in the Owner list');
  assert.equal(await p.locator('.npost.featured').count(),1);
  await p.locator('.sadm summary').click();await p.setInputFiles('.sadm input[type=file]',{name:'s2.png',mimeType:'image/png',buffer:png});
  await p.locator('.sadm').getByRole('button',{name:'Save',exact:true}).click();await p.getByText('The story picture was changed').waitFor();
  await p.locator('.npost:has-text("Kept for good") summary:text-is("Edit")').click();
  assert.equal(await p.locator('.npost:has-text("Kept for good") details input[name=title]').inputValue(),'Kept for good');
  await p.locator('.npost:has-text("Kept for good") details').getByRole('button',{name:'Save changes'}).click();await p.getByText('The post was saved.').waitFor();
  await p.fill('#title','Temp post');await p.fill('#body','Delete me.');await p.getByRole('button',{name:'Publish'}).click();await p.getByText('The post was published.').waitFor();
  p.once('dialog',d=>d.accept());await p.locator('.npost:has-text("Temp post")').getByRole('button',{name:'Delete',exact:true}).click();
  await p.getByText('The post and its picture were deleted for good.').waitFor();assert.equal(await p.locator('.npost:has-text("Temp post")').count(),0);
  // a product with a photo, ticked for the public Store
  await p.goto(BASE+'/products');await p.fill('#name','Match Ball Pro');await p.fill('#price','1200');await p.fill('#stock','3');await p.fill('#category','Balls');
  await p.setInputFiles('#photo',{name:'ball.png',mimeType:'image/png',buffer:png});await p.check('input[name=show_on_site] >> nth=0');await p.getByRole('button',{name:'Add product'}).click();await p.getByText('Product added.').waitFor();
  await p.goto(BASE+'/maintenance');
  const mdate=new Date(Date.now()+9*864e5).toISOString().slice(0,10);
  await p.fill('#date',mdate.split('-').reverse().join('/'));await p.fill('#reason','Grass care');await p.getByRole('button',{name:'Block the day'}).click();
  await p.getByText('16 slots blocked, 0 conflicts.').waitFor();
  await p.goto(BASE+'/staff');
  await p.fill('#name','Karim');await p.fill('#login','01733445566');await p.fill('#password','long-password-1');await p.getByRole('button',{name:'Add',exact:true}).click();
  await p.getByText('The person was added.').waitFor();
  await p.goto(BASE+'/scoreboard');
  await p.getByRole('button',{name:'+1'}).first().click();await p.waitForFunction(()=>document.getElementById('sa').textContent==='1');
  await p.getByRole('button',{name:'Start'}).click();await p.waitForFunction(()=>document.getElementById('time').textContent!=='00:00',null,{timeout:5000});
  const tv=await p.locator('a:has-text("Open TV view")').getAttribute('href');
  const tvPage=await (await browser.newContext({viewport:{width:1280,height:720}})).newPage();watch(tvPage);
  await tvPage.goto(tv);await tvPage.waitForFunction(()=>document.getElementById('sa').textContent==='1');
  await p.getByRole('button',{name:'+1'}).first().click();                      // the TV follows by itself (polls every 2 s)
  await tvPage.waitForFunction(()=>document.getElementById('sa').textContent==='2',null,{timeout:8000});
  await tvPage.screenshot({path:shot('prod-9-tv.png')});
  await p.goto(BASE+'/audit');await p.getByText('maintenance.block').first().waitFor();

  // The public site: a stranger, no login
  const pub=await (await browser.newContext({viewport:{width:1280,height:900}})).newPage();watch(pub);
  await pub.goto(BASE+'/');
  await pub.getByRole('heading',{name:/Book the/}).waitFor();
  await pub.getByRole('link',{name:'Call 01711000000'}).waitFor();
  assert.ok(await pub.evaluate(async()=>{await document.fonts.ready;return [...document.fonts].some(f=>f.family.includes('Barlow Condensed')&&f.status==='loaded');}),'the self-hosted font loads');
  assert.equal(await pub.locator('#scF .fpos').count(),1,'a football on the hero field');
  assert.equal(await pub.locator('#scC .cpos').count(),1,'and a cricket ball');
  assert.equal(await pub.evaluate(()=>getComputedStyle(document.querySelector('#scF.run .fpos')||document.createElement('i')).animationName),'fbPos','the football story plays');
  await pub.screenshot({path:shot('prod-10-public.png'),fullPage:true});
  const pubText=await pub.evaluate(()=>document.body.innerText);
  assert.ok(!/Rahim|01711111111|KT-\d{7,8}/.test(pubText),'the public page shows no customer data');
  await pub.goto(BASE+'/?date='+mdate);
  assert.equal(await pub.locator('.ps.unavailable').count(),16,'a maintenance day shows 16 Unavailable slots');
  await pub.goto(BASE+'/feed');await pub.getByText('New floodlights').waitFor();
  assert.equal(await pub.locator('.pub-story').count(),1,'the story shows on the Feed');
  await pub.locator('.pub-story').click();await pub.locator('#storyview').waitFor({state:'visible'});await pub.click('#storyclose');await pub.locator('#storyview').waitFor({state:'hidden'});
  assert.equal(await pub.evaluate(()=>document.querySelector('.news-img')?.naturalWidth>0),true,'an uploaded news picture shows');
  assert.equal(((await pub.locator('.news-card h3').first().textContent())||'').trim(),'New floodlights','the featured (older) post is first on the public Feed');
  assert.equal(await pub.locator('.news-card .pub-tag.feat').count(),1,'and it is marked Featured');
  await pub.goto(BASE+'/store');await pub.getByText('Match Ball Pro').waitFor();await pub.getByText('৳1,200').waitFor();await pub.getByText('Available',{exact:true}).first().waitFor();
  assert.equal(await pub.locator('.store-img').first().evaluate(i=>i.naturalWidth>0),true,'the product photo loads');
  assert.equal(await pub.getByText('Football').count(),0,'a product that was not ticked is not on the website');
  await pub.screenshot({path:shot('prod-13-store.png'),fullPage:true});
  await pub.goto(BASE+'/live');await pub.getByText('Not live right now').waitFor();
  const api=await pub.request.get(BASE+'/api/public/slots?date=2000-01-01');assert.equal(api.status(),422);
  // a phone
  const pm=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();watch(pm);
  for(const u of ['/','/feed','/store','/live']){await pm.goto(BASE+u);assert.ok(await pm.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll (public): '+u);}
  await pm.goto(BASE+'/');await pm.screenshot({path:shot('prod-11-public-phone.png')});

  // ---- Phase 10: a customer books and pays online (the FAKE gateway: PAYMENT_DRIVER=fake) ----
  await p.goto(BASE+'/settings');await p.check('[name=online_booking_enabled]');await p.getByRole('button',{name:'Save settings'}).click();await p.getByText('Settings saved').waitFor();
  const odate=new Date(Date.now()+20*864e5).toISOString().slice(0,10);
  const cust=await (await browser.newContext({viewport:{width:390,height:844},acceptDownloads:true})).newPage();watch(cust);
  await cust.goto(BASE+'/?date='+odate);
  await cust.locator('a.ps-link').first().click();
  await cust.getByText('not held while you fill').waitFor();
  assert.ok(await cust.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll (booking form)');
  assert.equal(await p.request.get(BASE+'/api/public/slots?date='+odate).then(r=>r.json()).then(a=>a.filter(x=>x.status!=='Available').length),0,'nothing is held while the customer fills the form');
  await cust.fill('#name','Karim Test');await cust.fill('#mobile','01755555555');await cust.fill('#amount','600');
  await cust.getByRole('button',{name:'Pay securely'}).click();
  await cust.getByText('FAKE payment gateway').waitFor();
  assert.equal(await p.request.get(BASE+'/api/public/slots?date='+odate).then(r=>r.json()).then(a=>a.filter(x=>x.status==='In progress').length),1,'at the payment page the slot is held and shows as In progress (not Booked)');
  await cust.getByRole('button',{name:'Pay successfully'}).click();
  await cust.getByRole('heading',{name:/ticket/i}).waitFor();
  await cust.waitForFunction(()=>{const i=document.getElementById('ticket-img');return i&&i.complete&&i.naturalWidth>0;});
  assert.ok(await cust.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll (ticket)');
  const [dl]=await Promise.all([cust.waitForEvent('download'),cust.click('#save-png')]);assert.match(dl.suggestedFilename(),/\.png$/);
  await cust.screenshot({path:shot('prod-12-ticket.png'),fullPage:true});
  await p.goto(BASE+'/calendar?date='+odate);await p.getByText('Karim Test').first().waitFor();await p.getByText('01755555555').first().waitFor();await p.locator('.pill.ok',{hasText:'Online'}).first().waitFor();
  // a second customer cancels: nothing is booked and the slot is free again
  const cust2=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();watch(cust2);
  await cust2.goto(BASE+'/?date='+odate);await cust2.locator('a.ps-link').first().click();
  await cust2.fill('#name','Nope Test');await cust2.fill('#mobile','01766666666');await cust2.getByRole('button',{name:'Pay securely'}).click();
  await cust2.getByRole('button',{name:'Cancel'}).click();await cust2.getByText('Payment').first().waitFor();await cust2.getByText('Nothing was charged').waitFor();
  await p.goto(BASE+'/online');await p.getByText('Karim Test').waitFor();
  // staff find the online booking by the customer's mobile number (typed in part) and collect the rest at the turf
  await p.goto(BASE+'/bookings');await p.fill('#q','5555555');await p.getByRole('button',{name:'Search'}).click();
  await p.getByText('Karim Test').waitFor();assert.equal(await p.getByText('Nope Test').count(),0);
  const collect=p.getByRole('link',{name:/Collect ৳[\d,]+/});const dueText=(await collect.innerText()).replace(/\D/g,'');   // the price depends on the weekday, so read the due from the page
  await collect.click();
  await p.fill('#amount',dueText);await p.getByRole('button',{name:'Save payment'}).click();await p.getByText('Payment saved').waitFor();
  await p.getByRole('button',{name:'Authorize entry'}).waitFor();

  // Phone width: no sideways scroll on the main pages
  const m=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();watch(m);
  await m.goto(BASE+'/login');await m.fill('#login',LOGIN);await m.fill('#password',PASS);await m.click('button.btn');await m.waitForURL(BASE+'/dashboard');
  for(const u of ['/calendar','/verify','/bookings/'+code,'/pos','/cash','/reports/daily','/expenses','/staff','/maintenance','/scoreboard','/admin/feed','/audit']){await m.goto(BASE+u);assert.ok(await m.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll: '+u);}
  await m.goto(BASE+'/calendar');await m.screenshot({path:shot('prod-5-phone.png')});
  assert.deepEqual(errors,[]);
  console.log('production booking e2e: OK');
}finally{await browser.close();}
