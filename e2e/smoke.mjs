import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';
import os from 'node:os';
import path from 'node:path';
const BASE=process.env.BASE_URL||'http://localhost:5173';
const shot=n=>path.join(os.tmpdir(),n);
// CI uses Playwright's own Chromium. Locally set CHROMIUM_PATH to use another binary.
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
// Fixed clock so the test never depends on the time of day: 2026-12-01 06:00 Asia/Dhaka (= 00:00 UTC), start of the operational day.
const START='2026-12-01T00:00:00Z';
async function newPage(time,viewport={width:1440,height:1000}){const ctx=await browser.newContext({viewport});const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));p.on('dialog',d=>{errors.push('unexpected dialog: '+d.message());d.dismiss();});await p.clock.install({time:new Date(time)});return p;}
const page=await newPage(START);
await page.goto(BASE);await page.getByRole('heading',{name:'A good day for a great game.'}).waitFor();
await page.screenshot({path:shot('khulna-desktop.png'),fullPage:true});
await page.locator('nav [data-tab="Bookings"]').click();assert.equal(await page.locator('[data-slot]').count(),16);

// Fix 4: "On Hold" label + status text >= 12px
assert.equal(await page.locator('.legend').getByText('On Hold',{exact:true}).count(),1);assert.equal(await page.locator('.legend').getByText('Held').count(),0);
const sizes=await page.evaluate(()=>[...document.querySelectorAll('.slot > span, .slot b, .slot small')].map(e=>parseFloat(getComputedStyle(e).fontSize)));assert.ok(sizes.length>0&&Math.min(...sizes)>=12,'slot text sizes: '+Math.min(...sizes));

// Fix 2: operational date is the default and the picker minimum
assert.equal(await page.locator('#booking-date').inputValue(),'2026-12-01');assert.equal(await page.locator('#booking-date').getAttribute('min'),'2026-12-01');
// Fix 3: Owner has no max; Staff max = today + 60 days
assert.equal(await page.locator('#booking-date').getAttribute('max'),null);

// Fix 1: advance defaults to empty and a zero advance is refused
await page.locator('[data-slot="0"]').click();
assert.equal(await page.locator('[name=advance]').inputValue(),'');
await page.locator('[name=name]').fill('Weekend Warriors');await page.locator('[name=mobile]').fill('01712345678');await page.locator('[name=discount]').fill('200');
await page.locator('[name=advance]').fill('0');await page.evaluate(()=>document.querySelector('#booking-form').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true})));
await page.getByText('Advance payment must be greater than zero.').first().waitFor();assert.equal(await page.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings.length),0);
await page.locator('[name=advance]').fill('500');await page.getByRole('button',{name:'Confirm booking'}).click();
await page.getByRole('button',{name:'Verify booking',exact:true}).click();await page.getByText('✓ Verified in this browser’s demo register.').waitFor();await page.waitForFunction(()=>document.querySelector('#qr')?.width>0);await page.getByRole('button',{name:'Close dialog'}).click();await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="0"]').innerText(),/Booked/);
await page.locator('[data-slot="1"]').click();await page.getByRole('button',{name:'Block this slot'}).click();assert.match(await page.locator('[data-slot="1"]').innerText(),/Blocked/);
await page.locator('[data-slot="2"]').click();
// While a hold is active, the slot shows "On Hold" for other users (second tab simulated by closing the dialog UI state: check stored hold renders as On Hold)
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.holds.forEach(h=>h.until=Date.now()-1);localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="2"]').innerText(),/Available/);
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.holds=[{date:'2026-12-01',slot:3,until:Date.now()+240000,token:'other'}];localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="3"]').innerText(),/On Hold/);

// Fix 3: Staff limited to 60 days (picker max), Owner unlimited
await page.locator('#role').selectOption('Staff');assert.equal(await page.locator('#booking-date').getAttribute('max'),'2027-01-30');
await page.locator('#booking-date').fill('2027-01-31');await page.locator('#booking-date').dispatchEvent('change');assert.equal(await page.locator('#booking-date').inputValue(),'2027-01-30');
await page.locator('#booking-date').fill('2027-01-30');await page.locator('#booking-date').dispatchEvent('change');await page.locator('[data-slot="4"]').click();await page.locator('[name=name]').waitFor();await page.getByRole('button',{name:'Close dialog'}).click();
await page.locator('#role').selectOption('Owner');await page.locator('#booking-date').fill('2028-06-01');await page.locator('#booking-date').dispatchEvent('change');assert.equal(await page.locator('#booking-date').inputValue(),'2028-06-01');
await page.locator('[data-slot="4"]').click();await page.locator('[name=name]').waitFor();await page.getByRole('button',{name:'Close dialog'}).click();
await page.locator('#booking-date').fill('2026-12-01');await page.locator('#booking-date').dispatchEvent('change');

// Fix 6: HTML in a product name must not run or create elements in the cart
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.products[0].name='<img src=x id=pwned onerror="window.__xss=1">Jersey';localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();
await page.locator('nav [data-tab="Retail POS"]').click();await page.locator('[data-product="1"]').click();
assert.equal(await page.locator('.cart-row b').innerText(),'<img src=x id=pwned onerror="window.__xss=1">Jersey');assert.equal(await page.locator('#pwned').count(),0);assert.equal(await page.evaluate(()=>window.__xss),undefined);
await page.locator('[data-remove="1"]').click();
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.products[0].name='Club jersey';localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();
await page.locator('nav [data-tab="Retail POS"]').click();await page.locator('[data-product="1"]').click();await page.locator('#pos-method').selectOption('bKash');await page.locator('#checkout').click();assert.match(await page.locator('[data-product="1"]').innerText(),/23 in stock/);
await page.locator('nav [data-tab="Expenses"]').click();await page.locator('#add-expense').click();await page.locator('[name=name]').fill('Pitch cleaning');await page.locator('[name=amount]').fill('100');await page.getByRole('button',{name:'Save expense',exact:true}).click();await page.locator('[name=counted]').fill('400');await page.getByRole('button',{name:'Save cash count'}).click();await page.getByText('variance ৳0').waitFor();

// Fix 5: live stream embeds youtube-nocookie.com; stop removes it
await page.locator('nav [data-tab="Live studio"]').click();assert.equal(await page.locator('iframe').count(),0);
await page.locator('[name=url]').fill('https://www.youtube.com/watch?v=jfKfPfyJRdk');await page.getByRole('button',{name:'Start Streaming',exact:true}).click();await page.getByText('● SIMULATED LIVE').waitFor();
assert.equal(await page.locator('iframe.stream-embed').getAttribute('src'),'https://www.youtube-nocookie.com/embed/jfKfPfyJRdk');
await page.locator('#stop-stream').click();await page.getByText('○ OFFLINE').waitFor();assert.equal(await page.locator('iframe').count(),0);
await page.locator('[name=url]').fill('https://www.youtube.com/watch?v=jfKfPfyJRdk');await page.getByRole('button',{name:'Start Streaming',exact:true}).click();await page.getByText('● SIMULATED LIVE').waitFor();
await page.locator('#role').selectOption('Staff');assert.equal(await page.locator('#stream-form').count(),0);await page.getByText('Only the Owner can change streaming settings.',{exact:false}).waitFor();assert.equal(await page.locator('iframe.stream-embed').count(),1);
await page.setViewportSize({width:390,height:844});await page.locator('nav [data-tab="Overview"]').click();await page.screenshot({path:shot('khulna-mobile.png'),fullPage:true});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await page.locator('nav [data-tab="Bookings"]').click();assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
await page.screenshot({path:shot('khulna-mobile-bookings.png'),fullPage:true});
await page.locator('nav [data-tab="Live studio"]').click();assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
const data=await page.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')));assert.equal(data.bookings.length,1);assert.equal(data.bookings[0].sms.count,1);assert.equal(data.bookings[0].advance,500);assert.equal(data.sales.length,1);

// Fix 2: at 03:00 Dhaka on 2 Dec it is still operational day 1 Dec. Slots 1–14 have ended, 15–16 are open.
const late=await newPage('2026-12-01T21:00:00Z');await late.goto(BASE);await late.locator('nav [data-tab="Bookings"]').click();
assert.equal(await late.locator('#booking-date').inputValue(),'2026-12-01');assert.equal(await late.locator('#booking-date').getAttribute('min'),'2026-12-01');
for(let i=0;i<=13;i++)assert.match(await late.locator(`[data-slot="${i}"]`).innerText(),/Ended/,'slot index '+i);
assert.match(await late.locator('[data-slot="14"]').innerText(),/Available/);assert.match(await late.locator('[data-slot="15"]').innerText(),/Available/);
await late.locator('[data-slot="3"]').click();await late.getByText('This slot has already ended.').waitFor();assert.equal(await late.locator('[name=name]').count(),0);assert.equal(await late.evaluate(()=>(JSON.parse(localStorage.getItem('khulna-turf-v2'))?.holds||[]).length),0);
await late.locator('[data-slot="14"]').click();await late.locator('[name=name]').waitFor();await late.getByRole('button',{name:'Close dialog'}).click();
await late.locator('nav [data-tab="Overview"]').click();await late.getByText('1 Dec 2026').first().waitFor();

assert.deepEqual(errors,[]);console.log('PASS: booking (advance>0), QR, persistence, blocking, hold expiry + On Hold, operational date + ended slots, staff 60-day limit, POS stock + escaping, expense/cash reconciliation, YouTube embed, streaming role controls, mobile overflow; no JS errors');await browser.close();
