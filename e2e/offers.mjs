// Real-browser check of Offers (R80): create one, the public slot cards and the staff windows show the struck-through old price and the new one.
// Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/offers.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
const iso=n=>new Date(Date.now()+n*864e5).toISOString().slice(0,10);
const dmy=s=>s.split('-').reverse().join('/');
const inside=iso(12),outside=iso(30);
try{
  const oc=await browser.newContext({viewport:{width:1100,height:900}});const o=await oc.newPage();o.on('pageerror',e=>errors.push(e.message));
  await o.goto(BASE+'/login');await o.fill('#login',LOGIN);await o.fill('#password',PASS);await o.click('button.btn');await o.waitForURL('**/dashboard');
  await o.goto(BASE+'/offers');
  assert.equal(await o.getByText('Prices and offers are locked').count(),1,'locked first');
  await o.fill('#pw',PASS);await o.getByRole('button',{name:'Unlock'}).click();await o.getByText('Open until').waitFor();
  // the per-slot boxes only show when "All slots" is unticked
  assert.equal(await o.locator('#o-perbox').isHidden(),true);
  await o.uncheck('#o-all');assert.equal(await o.locator('#o-perbox').isVisible(),true,'chosen slots show');assert.equal(await o.locator('#o-allbox').isHidden(),true);
  await o.check('#o-all');
  await o.fill('#o-name','Test offer');await o.fill('#o-from',dmy(iso(10)));await o.fill('#o-to',dmy(iso(14)));await o.fill('#o-amount','600');
  await o.getByRole('button',{name:'Save offer'}).click();await o.getByText('The offer was saved').waitFor();
  await o.getByText('Test offer').first().waitFor();await o.getByText('600 off every slot').waitFor();

  // public: inside the period the cards show the old price struck through, the new price and OFF; outside they do not
  const pc=await browser.newContext({viewport:{width:390,height:844}});const p=await pc.newPage();p.on('pageerror',e=>errors.push(e.message));
  await p.goto(BASE+'/?date='+inside);
  assert.ok(await p.locator('.ps.available .p s.was').count()>=1,'struck old price on a free slot');
  assert.ok(await p.locator('.ps .offtag',{hasText:'৳600 OFF'}).count()>=1,'the OFF tag');
  const was=Number((await p.locator('.ps.available .p s.was').first().innerText()).replace(/\D/g,''));
  const now=Number((await p.locator('.ps.available .p').first().innerText()).replace(/\D/g,'').slice(String(was).length));
  assert.equal(was-now,600,'the new price is 600 less ('+was+' / '+now+')');
  assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth<=390+1),true,'no sideways scroll');
  await p.screenshot({path:'/tmp/offer-public.png'});
  await p.goto(BASE+'/?date='+outside);
  assert.equal(await p.locator('.ps .p s.was').count(),0,'no offer outside the period');

  // staff: the calendar card and the booking window
  await o.goto(BASE+'/calendar');await o.fill('#date',dmy(inside));await o.waitForFunction(d=>document.querySelector('#grid')?.dataset.date===d,inside);
  assert.ok(await o.locator('#grid .slot small s').count()>=1,'struck price on the staff card');
  await o.locator('#grid .slot.available').first().click();
  await o.waitForURL('**/bookings/create**');
  await o.getByText('Test offer: ৳600 off').waitFor();
  assert.ok(await o.locator('#bform p s').count()>=1,'old price struck in the booking window');
  await o.screenshot({path:'/tmp/offer-staff.png'});
  assert.deepEqual(errors,[],'no page errors');
  console.log('offers OK');
}finally{await browser.close();}
