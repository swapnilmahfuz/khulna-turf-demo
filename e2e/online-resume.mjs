// Real-browser check of open online payments (R77): Back from the payment page, "In progress" slots, My slots, Continue, Cancel, up to 3 open at once.
// Uses the FAKE gateway (PAYMENT_DRIVER=fake). Usage: BASE_URL=http://127.0.0.1:8000 OWNER_LOGIN=... OWNER_PASSWORD=... node e2e/online-resume.mjs
import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';

const BASE=process.env.BASE_URL||'http://127.0.0.1:8000';
const LOGIN=process.env.OWNER_LOGIN,PASS=process.env.OWNER_PASSWORD;
assert.ok(LOGIN&&PASS,'set OWNER_LOGIN and OWNER_PASSWORD');
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
// the public pages allow 60 requests a minute per address and the scripts before this one used some of them: in CI start in a fresh minute
if(process.env.CI)await new Promise(r=>setTimeout(r,62000));
const day=new Date(Date.now()+25*864e5).toISOString().slice(0,10);
const api=async(p)=>p.request.get(BASE+'/api/public/slots?date='+day).then(r=>r.json());
try{
  // the Owner switches online booking on
  const oc=await browser.newContext();const o=await oc.newPage();
  await o.goto(BASE+'/login');await o.fill('#login',LOGIN);await o.fill('#password',PASS);await o.click('button.btn');await o.waitForURL('**/dashboard');
  await o.goto(BASE+'/settings');await o.check('[name=online_booking_enabled]');await o.getByRole('button',{name:'Save settings'}).click();await o.getByText('Settings saved').waitFor();

  const cc=await browser.newContext({viewport:{width:390,height:844},hasTouch:true,isMobile:true});const c=await cc.newPage();c.on('pageerror',e=>errors.push(e.message));
  const widthOk=async(what)=>assert.equal(await c.evaluate(()=>document.documentElement.scrollWidth<=390+1),true,'no sideways scroll: '+what);
  const pay=async(slotIndex,mobile)=>{   // press the n-th free slot and Pay
    await c.goto(BASE+'/?date='+day);
    await c.locator('a.ps-link').nth(slotIndex).click();
    await c.fill('#name','Karim Test');await c.fill('#mobile',mobile);await c.fill('#amount','600');
    await c.getByRole('button',{name:'Pay securely'}).click();
  };

  // 1. press Pay, then the browser's Back button
  await pay(0,'01755555501');
  await c.getByText('FAKE payment gateway').waitFor();
  assert.equal((await api(c)).filter(x=>x.status==='In progress').length,1,'the slot shows as In progress');
  assert.equal((await api(c)).filter(x=>x.status==='Booked').length,0,'and not as Booked');
  await c.goBack();
  await c.getByText('Your payment is').waitFor();
  await c.getByRole('link',{name:'Continue payment'}).waitFor();await c.getByRole('button',{name:'Cancel this payment'}).waitFor();
  await widthOk('the open-payment page');

  // 2. the slot page: a banner, "My slots", the slot marked as yours
  await c.goto(BASE+'/?date='+day);
  await c.getByText('Your slot in progress').waitFor();
  assert.equal(await c.locator('.ps.inprogress.yours').count(),1,'my slot is marked');
  assert.equal(await c.locator('a.pub-cart .mine-n').innerText(),'1','the My slots button shows 1');
  await widthOk('the slot page with the banner');
  await c.screenshot({path:'/tmp/resume-phone.png'});
  await c.locator('a.pub-cart').click();await c.getByText('Your slot in progress').waitFor();

  // 3. Continue goes back to the very same payment page
  await c.getByRole('link',{name:'Continue payment'}).click();
  await c.getByText('FAKE payment gateway').waitFor();

  // 4. a second and a third payment window, a 4th is refused
  await pay(1,'01755555501');await c.getByText('FAKE payment gateway').waitFor();
  await pay(2,'01755555501');await c.getByText('FAKE payment gateway').waitFor();
  await c.goto(BASE+'/my-slots');
  assert.equal(await c.locator('.pub-open-row').count(),3,'three open payments are listed');
  await pay(3,'01755555501');
  await c.getByText('You already have 3 payments open').waitFor();

  // 5. cancel one: it is gone from the list and its slot is free again
  await c.goto(BASE+'/my-slots');
  await c.locator('.pub-open-row').first().getByRole('button',{name:'Cancel'}).click();
  await c.getByText('Cancelled. Nothing was charged').waitFor();
  await c.goto(BASE+'/my-slots');
  assert.equal(await c.locator('.pub-open-row').count(),2);
  assert.equal((await api(c)).filter(x=>x.status==='In progress').length,2,'two slots in progress now');

  // 6. a stranger sees In progress, no banner, no link on those slots
  const sc=await browser.newContext({viewport:{width:390,height:844}});const s=await sc.newPage();s.on('pageerror',e=>errors.push(e.message));
  await s.goto(BASE+'/?date='+day);
  assert.equal(await s.locator('.pub-open').count(),0,'a stranger has no banner');
  assert.equal(await s.locator('a.pub-cart').count(),0,'and no My slots button');
  assert.equal(await s.locator('.ps.inprogress').count(),2,'but sees two slots In progress');
  assert.equal(await s.locator('a.ps-link .ps.inprogress').count(),0,'which cannot be pressed');
  assert.equal(await s.locator('.ps.yours').count(),0);
  await sc.close();

  // 7. pay one successfully: the booking and the ticket; the other window stays open until it runs out or is cancelled
  await c.goto(BASE+'/my-slots');
  await c.locator('.pub-open-row').first().getByRole('link',{name:'Continue payment'}).click();
  await c.getByRole('button',{name:'Pay successfully'}).click();
  await c.getByRole('heading',{name:/ticket/i}).waitFor();
  await c.goto(BASE+'/my-slots');
  assert.equal(await c.locator('.pub-open-row').count(),1,'the paid one is not "open" any more');
  await c.locator('.pub-open-row').first().getByRole('button',{name:'Cancel'}).click();await c.getByText('Cancelled').waitFor();
  // 8. R79: the Owner switches online booking OFF with his own words: a pressed slot opens the card
  await o.goto(BASE+'/settings');await o.fill('#contact_phone','01407505404');
  await o.fill('#online_closed_message','Due to a cyber security issue with online payments, online booking is temporarily off. Please call 01407505404 and book your slot.');
  await o.uncheck('[name=online_booking_enabled]');await o.getByRole('button',{name:'Save settings'}).click();await o.getByText('Settings saved').waitFor();
  const k=await (await browser.newContext({viewport:{width:390,height:844}})).newPage();k.on('pageerror',e=>errors.push(e.message));
  await k.goto(BASE+'/?date='+day);await k.locator('a.ps-link').first().click();
  await k.getByText('Online booking is paused').waitFor();await k.getByText('cyber security issue with online payments').waitFor();
  assert.equal(await k.locator('a[href="tel:01407505404"]').count()>=1,true,'a Call button');
  assert.equal(await k.evaluate(()=>document.documentElement.scrollWidth<=390+1),true,'no sideways scroll on the card');
  await k.screenshot({path:'/tmp/closed-card.png'});
  // and back on again, so the next scripts find online booking open
  await o.goto(BASE+'/settings');await o.check('[name=online_booking_enabled]');await o.getByRole('button',{name:'Save settings'}).click();await o.getByText('Settings saved').waitFor();
  assert.deepEqual(errors,[],'no page errors');
  console.log('online resume OK');
}finally{await browser.close();}
