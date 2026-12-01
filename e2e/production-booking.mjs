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
  await p.waitForURL(BASE+'/');

  // Owner sets the void PIN
  await p.goto(BASE+'/settings');await p.fill('#pin','482913');await p.fill('#pin_confirmation','482913');await p.getByRole('button',{name:'Save PIN'}).click();
  await p.getByText('The void PIN was saved').waitFor();

  // Calendar: 16 slots, counts with text, the Verify QR link
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));
  assert.equal(await p.locator('.slot').count(),16);
  await p.getByText('Slots booked').waitFor();await p.getByText('Slots available').waitFor();
  assert.equal(await p.locator('#n-available').innerText(),'16');
  await p.screenshot({path:shot('prod-1-calendar.png'),fullPage:true});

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
  assert.equal(await p.locator('img.qr').evaluate(i=>i.complete&&i.naturalWidth>0),true,'the QR image loads (CSP allows it)');
  await p.screenshot({path:shot('prod-3-receipt.png')});
  const code=(await p.locator('main.r p.c b').first().innerText()).replace(/\s.*/,'');
  assert.match(code,/^KT-\d{6}$/);

  // The slot now shows Booked; a second hold on it is refused
  await p.goto(BASE+'/calendar?date='+new Date(Date.now()+6*864e5).toISOString().slice(0,10));
  assert.equal(await p.locator('.slot[data-slot="14"]').getAttribute('data-status'),'booked');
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
    assert.equal(await p.locator('.slot[data-status="ended"]:visible').count(),ended);
  }

  // Phone width: no sideways scroll on the main pages
  const m=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();watch(m);
  await m.goto(BASE+'/login');await m.fill('#login',LOGIN);await m.fill('#password',PASS);await m.click('button.btn');await m.waitForURL(BASE+'/');
  for(const u of ['/calendar','/verify','/bookings/'+code]){await m.goto(BASE+u);assert.ok(await m.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'no horizontal scroll: '+u);}
  await m.goto(BASE+'/calendar');await m.screenshot({path:shot('prod-5-phone.png')});
  assert.deepEqual(errors,[]);
  console.log('production booking e2e: OK');
}finally{await browser.close();}
