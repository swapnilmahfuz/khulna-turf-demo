import {chromium} from '@playwright/test';
import assert from 'node:assert/strict';
import os from 'node:os';
import path from 'node:path';
const BASE=process.env.BASE_URL||'http://localhost:5173';
const shot=n=>path.join(os.tmpdir(),n);
// CI uses Playwright's own Chromium. Locally set CHROMIUM_PATH to use another binary.
const browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
const errors=[];
// Fixed clock so the test never depends on the time of day: 2026-12-01 00:00 Asia/Dhaka (= 2026-11-30 18:00 UTC), start of the day.
const START='2026-11-30T18:00:00Z';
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
await page.locator('[data-slot="4"]').click();
assert.equal(await page.locator('[name=advance]').inputValue(),'');
await page.locator('[name=name]').fill('Weekend Warriors');await page.locator('[name=mobile]').fill('01712345678');await page.locator('[name=discount]').fill('200');
await page.locator('[name=advance]').fill('0');await page.evaluate(()=>document.querySelector('#booking-form').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true})));
await page.getByText('Advance payment must be greater than zero.').first().waitFor();assert.equal(await page.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings.length),0);
await page.locator('[name=advance]').fill('500');await page.getByRole('button',{name:'Confirm booking'}).click();
await page.getByRole('button',{name:'Verify booking',exact:true}).click();await page.getByText('✓ Verified in this browser’s demo register.').waitFor();await page.waitForFunction(()=>document.querySelector('#qr')?.width>0);await page.getByRole('button',{name:'Close dialog'}).click();await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="4"]').innerText(),/Booked/);
await page.locator('[data-slot="5"]').click();await page.getByRole('button',{name:'Block this slot'}).click();assert.match(await page.locator('[data-slot="5"]').innerText(),/Blocked/);
await page.locator('[data-slot="6"]').click();
// While a hold is active, the slot shows "On Hold" for other users (second tab simulated by closing the dialog UI state: check stored hold renders as On Hold)
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.holds.forEach(h=>h.until=Date.now()-1);localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="6"]').innerText(),/Available/);
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.holds=[{date:'2026-12-01',slot:7,until:Date.now()+240000,token:'other'}];localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();await page.locator('nav [data-tab="Bookings"]').click();assert.match(await page.locator('[data-slot="7"]').innerText(),/On Hold/);

// Fix 3: Staff limited to 60 days (picker max), Owner unlimited
await page.locator('#role').selectOption('Staff');assert.equal(await page.locator('#booking-date').getAttribute('max'),'2027-01-30');
await page.locator('#booking-date').fill('2027-01-31');await page.locator('#booking-date').dispatchEvent('change');assert.equal(await page.locator('#booking-date').inputValue(),'2027-01-30');
await page.locator('#booking-date').fill('2027-01-30');await page.locator('#booking-date').dispatchEvent('change');await page.locator('[data-slot="8"]').click();await page.locator('[name=name]').waitFor();await page.getByRole('button',{name:'Close dialog'}).click();
await page.locator('#role').selectOption('Owner');await page.locator('#booking-date').fill('2028-06-01');await page.locator('#booking-date').dispatchEvent('change');assert.equal(await page.locator('#booking-date').inputValue(),'2028-06-01');
await page.locator('[data-slot="8"]').click();await page.locator('[name=name]').waitFor();await page.getByRole('button',{name:'Close dialog'}).click();
await page.locator('#booking-date').fill('2026-12-01');await page.locator('#booking-date').dispatchEvent('change');

// Fix 6: HTML in a product name must not run or create elements in the cart
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.products[0].name='<img src=x id=pwned onerror="window.__xss=1">Jersey';localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();
await page.locator('nav [data-tab="Retail POS"]').click();await page.locator('[data-product="1"]').click();
assert.equal(await page.locator('.cart-row b').innerText(),'<img src=x id=pwned onerror="window.__xss=1">Jersey');assert.equal(await page.locator('#pwned').count(),0);assert.equal(await page.evaluate(()=>window.__xss),undefined);
await page.locator('[data-remove="1"]').click();
await page.evaluate(()=>{let s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.products[0].name='Club jersey';localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});await page.reload();
await page.locator('nav [data-tab="Retail POS"]').click();await page.locator('[data-product="1"]').click();await page.locator('#pos-method').selectOption('bKash');await page.locator('#checkout').click();await page.getByText('Thank you!').waitFor();await page.getByRole('button',{name:'Close dialog'}).click();assert.match(await page.locator('[data-product="1"]').innerText(),/23 in stock/);
await page.locator('nav [data-tab="Expenses"]').click();await page.locator('#add-expense').click();await page.locator('[name=name]').fill('Pitch cleaning');await page.locator('[name=amount]').fill('100');await page.getByRole('button',{name:'Save expense',exact:true}).click();assert.match(await page.locator('tbody').innerText(),/Pitch cleaning/);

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

// Void, receipt navigation, share and reprint
const v=await newPage(START);
await v.addInitScript(()=>{navigator.canShare=d=>!!d?.files?.length;navigator.share=async d=>{window.__shared={px:await(async()=>{const bm=await createImageBitmap(d.files[0]);const c=document.createElement('canvas');c.width=bm.width;c.height=bm.height;const g=c.getContext('2d');g.drawImage(bm,0,0);return [...g.getImageData(48,32,1,1).data];})(),title:d.title,text:d.text,name:d.files[0].name,type:d.files[0].type,size:d.files[0].size};};window.print=()=>{window.__printed=(window.__printed||0)+1;};});
await v.goto(BASE);await v.locator('nav [data-tab="Bookings"]').click();
const book=async(slot,name)=>{await v.locator(`[data-slot="${slot}"]`).click();await v.locator('[name=name]').fill(name);await v.locator('[name=mobile]').fill('01812345678');await v.locator('[name=advance]').fill('400');await v.getByRole('button',{name:'Confirm booking'}).click();await v.getByRole('button',{name:'Share image'}).waitFor();};
await book(9,'Void Test');
// receipt has a visible Close button plus Back to bookings / Home (not only Esc)
for(const n of ['Close dialog','← Back to bookings','⌂ Home','Share image','Download image','Print receipt','Void booking'])assert.equal(await v.locator('.dialog').getByRole('button',{name:n,exact:true}).isVisible(),true,n);
const dl=v.waitForEvent('download');await v.getByRole('button',{name:'Download image'}).click();assert.match((await dl).suggestedFilename(),/-receipt\.png$/);
await v.getByRole('button',{name:'Share image'}).click();await v.waitForFunction(()=>window.__shared);const sh=await v.evaluate(()=>window.__shared);assert.equal(sh.type,'image/png');assert.ok(sh.px[0]>240&&sh.px[1]>240&&sh.px[2]>240,'booking receipt image has the logo: '+sh.px);assert.equal(await v.locator('.dialog .receipt-logo').evaluate(i=>i.complete&&i.naturalWidth>0),true);assert.match(sh.name,/-receipt\.png$/);assert.ok(sh.size>5000,'image size '+sh.size);assert.doesNotMatch(sh.text,/Void Test|01812345678/);
await v.locator('.dialog #print').click();assert.equal(await v.evaluate(()=>window.__printed),1);assert.equal(await v.getByText(/Printed \d/).count(),0);
await v.getByRole('button',{name:'← Back to bookings'}).click();assert.equal(await v.locator('.dialog').count(),0);assert.equal(await v.locator('nav [data-tab="Bookings"]').getAttribute('class'),'active');
// Booked is orange, with white text on the badge
assert.equal(await v.locator('[data-slot="9"] b').evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(194, 87, 12)');assert.equal(await v.locator('.legend .booked').evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(194, 87, 12)');
// Reprint from the register keeps the counter
await v.locator('tbody [data-receipt]').click();await v.locator('.dialog #print').waitFor();assert.equal(await v.getByText(/Printed|times/).count(),0);await v.locator('.dialog #print').click();assert.equal(await v.evaluate(()=>window.__printed),2);
await v.getByRole('button',{name:'Close dialog'}).click();
// Void from the register as Staff: wrong PIN refused, right PIN voids, slot is free again
await v.locator('#role').selectOption('Staff');await v.locator('[data-void]').click();
assert.equal(await v.locator('#refund-fields').isHidden(),true);await v.locator('#void-refund').check();assert.equal(await v.locator('#refund-fields').isHidden(),false);assert.equal(await v.locator('[name=ramount]').inputValue(),'400');await v.locator('#void-refund').uncheck();assert.equal(await v.locator('#refund-fields').isHidden(),true); // refund is optional; default = no refund
await v.locator('[name=reason]').fill('Customer cancelled');await v.locator('[name=pin]').fill('000000');await v.locator('#void-form').getByRole('button',{name:'Void booking'}).click();await v.getByText('Wrong void PIN. 4 tries left.').waitFor();
assert.equal(await v.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings[0].status??null),null);
await v.locator('[name=pin]').fill('123456');await v.locator('#void-form').getByRole('button',{name:'Void booking'}).click();
await v.locator('[data-slot="9"]').filter({hasText:'Available'}).waitFor();await v.locator('#booking-date').waitFor();
assert.equal(await v.locator('tbody .status.blocked').innerText(),'Voided');assert.equal(await v.locator('[data-void]').count(),0);
let vd=await v.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings);assert.equal(vd.length,1);assert.equal(vd[0].status,'Voided');assert.equal(vd[0].void.by,'Staff');
// Void PIN is separate: only the Owner can change it, then the default PIN stops working
assert.equal(await v.locator('#change-pin').count(),0);
await v.locator('#role').selectOption('Owner');await v.locator('#change-pin').click();
await v.locator('[name=current]').fill('123456');await v.locator('[name=next]').fill('482913');await v.locator('[name=again]').fill('482914');await v.locator('#pin-form').getByRole('button',{name:'Save new PIN'}).click();await v.getByText('The two new PINs do not match.').waitFor();
await v.locator('[name=again]').fill('482913');await v.locator('#pin-form').getByRole('button',{name:'Save new PIN'}).click();await v.getByText('Void PIN changed').waitFor();
await v.locator('#role').selectOption('Staff');
// the freed slot can be booked again; Staff void with a PARTIAL refund (decided once, at void time)
await book(9,'Second Team');await v.getByRole('button',{name:'Close dialog'}).click();vd=await v.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings);assert.equal(vd.length,2);
await v.locator('[data-void]').click();await v.locator('[name=reason]').fill('Cancelled 20h before');await v.locator('[name=pin]').fill('482913');await v.locator('#void-refund').check();
const vf=v.locator('#void-form');
await v.locator('[name=ramount]').fill('401');assert.equal(await v.locator('[name=ramount]').evaluate(e=>e.validity.rangeOverflow),true); // browser blocks it first
await vf.evaluate(f=>f.dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))); // and the app refuses it too
await v.getByText('Refund cannot be more than ৳400, the amount paid.').waitFor();
await v.locator('[name=ramount]').fill('150');await v.locator('[name=rmethod]').selectOption('bKash');await v.locator('[name=pin]').fill('482913');await vf.getByRole('button',{name:'Void booking'}).click();await v.getByText('Enter a reference for a non-cash refund.').waitFor();
await v.locator('[name=rref]').fill('TX-9001');await v.locator('[name=pin]').fill('123456');await vf.getByRole('button',{name:'Void booking'}).click();await v.getByText('Wrong void PIN. 4 tries left.').waitFor(); // old default PIN no longer works
assert.equal(await v.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).bookings[1].status??null),null);
await v.locator('[name=pin]').fill('482913');await vf.getByRole('button',{name:'Void booking'}).click();await v.getByText(/৳150 refunded/).waitFor();
await v.locator('[data-slot="9"]').filter({hasText:'Available'}).waitFor();
// the Owner voids a third booking with a FULL cash refund (also with the PIN)
await book(11,'Third Team');await v.getByRole('button',{name:'Close dialog'}).click();
await v.locator('#role').selectOption('Owner');await v.locator('[data-void]').click();await v.locator('[name=reason]').fill('Rain');await v.locator('[name=pin]').fill('482913');await v.locator('#void-refund').check();assert.equal(await v.locator('[name=ramount]').inputValue(),'400');await v.locator('[name=rmethod]').selectOption('Cash');await v.locator('#void-form').getByRole('button',{name:'Void booking'}).click();await v.getByText(/৳400 refunded/).waitFor();
const vb=await v.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')));assert.equal(vb.bookings.length,3);assert.equal(vb.bookings.filter(b=>b.status==='Voided').length,3);
assert.deepEqual(vb.bookings.map(b=>b.void.refund),[null,{amount:150,method:'bKash',reference:'TX-9001'},{amount:400,method:'Cash'}]);
assert.equal(vb.expenses.length,0); // refunds never create expenses
// voided receipts show the refund result; Overview does not count voided bookings
const rows=v.locator('tbody tr');assert.match(await rows.nth(0).innerText(),/No refund/);assert.match(await rows.nth(1).innerText(),/Refunded ৳150/);assert.match(await rows.nth(2).innerText(),/Refunded ৳400/);
await v.locator('tbody [data-receipt]').nth(0).click();await v.getByText('Booking voided.').waitFor();assert.match(await v.locator('.dialog').innerText(),/No refund · paid amount kept/);await v.getByRole('button',{name:'Close dialog'}).click();
await v.locator('tbody [data-receipt]').nth(1).click();await v.getByText('Booking voided.').waitFor();assert.match(await v.locator('.dialog').innerText(),/Refunded ৳150 \(bKash · TX-9001\)/);await v.getByRole('button',{name:'⌂ Home'}).click();await v.getByText('00',{exact:true}).first().waitFor();
// no Refund category in Expenses; only the cash refund lowers expected cash (cash received 1200 − 400)
await v.locator('nav [data-tab="Daily cash"]').click();assert.equal(await v.locator('#cash-expected').innerText(),'৳800');await v.locator('nav [data-tab="Expenses"]').click();await v.locator('#add-expense').click();assert.equal(await v.locator('#exp-cat').count(),0);await v.getByRole('button',{name:'Close dialog'}).click();
// Reports: collected = refunded + kept, refunds are not an expense
await v.locator('nav [data-tab="Reports"]').click();await v.getByText('Collected ৳1,200 · Refunded ৳550 · Kept ৳650.',{exact:false}).waitFor();assert.equal(await v.locator('.stat:has(span:text-is("Expenses")) strong').innerText(),'৳0');

// Daily cash check + daily report
const cc=await newPage(START);
await cc.addInitScript(()=>{navigator.canShare=d=>!!d?.files?.length;navigator.share=async d=>{window.__shared={px:await(async()=>{const bm=await createImageBitmap(d.files[0]);const c=document.createElement('canvas');c.width=bm.width;c.height=bm.height;const g=c.getContext('2d');g.drawImage(bm,0,0);return [...g.getImageData(48,32,1,1).data];})(),name:d.files[0].name,type:d.files[0].type,size:d.files[0].size,text:d.text};};window.print=()=>{window.__printed=(window.__printed||0)+1;};});
await cc.goto(BASE);
// a booking (৳500 cash advance), a cash shop sale (৳120), a bKash shop sale and a cash expense (৳100) on 1 Dec
await cc.locator('nav [data-tab="Bookings"]').click();await cc.locator('[data-slot="9"]').click();await cc.locator('[name=name]').fill('Cash Team');await cc.locator('[name=mobile]').fill('01712345670');await cc.locator('[name=advance]').fill('500');await cc.getByRole('button',{name:'Confirm booking'}).click();await cc.getByRole('button',{name:'Close dialog'}).click();
await cc.locator('nav [data-tab="Retail POS"]').click();await cc.locator('[data-product="6"]').click();await cc.locator('#pos-method').selectOption('Cash');await cc.locator('#checkout').click();await cc.getByText('Thank you!').waitFor();await cc.getByRole('button',{name:'Close dialog'}).click();
await cc.locator('[data-product="4"]').click();await cc.locator('#pos-method').selectOption('bKash');await cc.locator('#checkout').click();await cc.getByText('Thank you!').waitFor();await cc.getByRole('button',{name:'Close dialog'}).click();
await cc.locator('nav [data-tab="Expenses"]').click();await cc.locator('#add-expense').click();await cc.locator('[name=name]').fill('Cleaning');await cc.locator('[name=amount]').fill('100');await cc.getByRole('button',{name:'Save expense',exact:true}).click();
assert.equal(await cc.locator('.panel h3', {hasText:'Cash reconciliation'}).count(),0); // the old all-time panel is gone from Expenses
await cc.locator('nav [data-tab="Daily cash"]').click();
assert.equal(await cc.locator('#cash-date').inputValue(),'2026-12-01');assert.equal(await cc.locator('#cash-date').getAttribute('max'),'2026-12-01');
assert.equal(await cc.locator('#cash-opening').innerText(),'৳0');
assert.equal(await cc.locator('#cash-expected').innerText(),'৳520'); // 0 + (500 cash booking + 120 cash shop) − 100 cash expense; the ৳250 bKash sale is not in the drawer
assert.match(await cc.locator('body').innerText(),/Not in the drawer \(digital\): bKash ৳250/);
assert.match(await cc.locator('#cash-verdict').innerText(),/Mismatch · Short −৳520/); // nothing counted yet: far beyond ±৳100
assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict mismatch');
// count: 1×৳500 + 1×৳20 = ৳520 → Match
await cc.locator('[name=d500]').fill('1');await cc.locator('[name=d20]').fill('1');
assert.equal(await cc.locator('#line500').innerText(),'৳500');assert.equal(await cc.locator('#cash-counted').innerText(),'৳520');assert.match(await cc.locator('#cash-verdict').innerText(),/Match/);assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict match');
// tolerance: within ±৳100 is orange, more is red
await cc.locator('[name=others]').fill('30');assert.equal(await cc.locator('#cash-counted').innerText(),'৳550');assert.match(await cc.locator('#cash-verdict').innerText(),/Within tolerance \(±৳100\) · Over \+৳30/);assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict tolerance');
await cc.locator('[name=others]').fill('100');assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict tolerance'); // exactly +100 is still tolerance
await cc.locator('[name=others]').fill('101');assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict mismatch');assert.match(await cc.locator('#cash-verdict').innerText(),/Mismatch · Over \+৳101/);
await cc.locator('[name=d500]').fill('0');await cc.locator('[name=others]').fill('450');assert.equal(await cc.locator('#cash-verdict').getAttribute('class'),'cash-verdict tolerance');assert.match(await cc.locator('#cash-verdict').innerText(),/Short −৳50/); // 20 + 450 = 470 vs 520
await cc.locator('[name=d500]').fill('1');await cc.locator('[name=others]').fill('');
await cc.locator('[name=d500]').fill('-1');assert.match(await cc.locator('#cash-error').innerText(),/whole number/);
await cc.locator('[name=d500]').fill('1');await cc.locator('[name=others]').fill('');
await cc.locator('#save-cash').click();await cc.getByText('Cash check saved · Match').waitFor();
assert.match(await cc.locator('body').innerText(),/Last saved .* by Owner: counted ৳520, Match/);assert.equal(await cc.locator('#save-cash').innerText(),'Update cash check');
assert.equal(await cc.locator('[name=d500]').inputValue(),'1'); // the saved count is shown again
// Owner-only manual adjustment: ৳200 to savings lowers expected cash, so the drawer is now over
await cc.locator('#move-form [name=amount]').fill('200');await cc.locator('#move-form [name=reason]').fill('Savings');await cc.locator('#move-form').getByRole('button',{name:'Add adjustment'}).click();await cc.getByText('Adjustment added').waitFor();
assert.equal(await cc.locator('#cash-expected').innerText(),'৳320');assert.match(await cc.locator('#cash-verdict').innerText(),/Mismatch · Over \+৳200/);
// Staff can do exactly the same: adjust the drawer (here +৳50 float) and count
await cc.locator('#role').selectOption('Staff');assert.equal(await cc.locator('#move-form').count(),1);assert.equal(await cc.locator('#opening-form').count(),1);
await cc.locator('#move-form [name=type]').selectOption('added');await cc.locator('#move-form [name=amount]').fill('50');await cc.locator('#move-form [name=reason]').fill('Float');await cc.locator('#move-form').getByRole('button',{name:'Add adjustment'}).click();await cc.getByText('Adjustment added').waitFor();
assert.equal(await cc.locator('#cash-expected').innerText(),'৳370');assert.match(await cc.locator('body').innerText(),/Added[\s\S]*Staff/);
await cc.locator('[name=d500]').fill('0');await cc.locator('[name=d200]').fill('1');await cc.locator('[name=d100]').fill('1');await cc.locator('[name=d50]').fill('1');await cc.locator('[name=d20]').fill('1');assert.equal(await cc.locator('#cash-counted').innerText(),'৳370');
await cc.locator('#save-cash').click();await cc.getByText('Cash check saved · Match').waitFor();assert.match(await cc.locator('body').innerText(),/by Staff: counted ৳370, Match/);assert.match(await cc.locator('body').innerText(),/Earlier counts for this day/);
// Generate daily report
assert.equal(await cc.locator('#view-report').count(),0);assert.match(await cc.locator('#report-info').innerText(),/No report generated yet/); // nothing saved before the first run
await cc.getByRole('button',{name:'Generate daily report'}).click();await cc.getByText('Tuesday, 1 December 2026').waitFor();assert.doesNotMatch(await cc.locator('#report-meta').innerText(),/times/);
const rp=await cc.locator('.dialog').innerText();
for(const t of ['Booking sales value','৳1,800 · 1 booking','Booking collections (received today)','Booking outstanding','Retail sales','৳370 · 2 sales','Digital (not in the drawer)','bKash','Expected cash','৳370','Counted cash','Match ✓','Checked by','Staff','Expenses paid today','Cleaning','Total paid today','Cash update','Previous day closing','Today actual closing'])assert.ok(rp.toLowerCase().includes(t.toLowerCase()),'report missing: '+t);
for(const n of ['Close dialog','Share image','Download image','Print report','← Back to daily cash','⌂ Home'])assert.equal(await cc.locator('.dialog').getByRole('button',{name:n,exact:true}).isVisible(),true,n);
const rdl=cc.waitForEvent('download');await cc.getByRole('button',{name:'Download image'}).click();assert.equal((await rdl).suggestedFilename(),'daily-report-2026-12-01.png');
await cc.getByRole('button',{name:'Share image'}).click();await cc.waitForFunction(()=>window.__shared);const rs=await cc.evaluate(()=>window.__shared);assert.equal(rs.type,'image/png');assert.ok(rs.px[0]>240&&rs.px[1]>240&&rs.px[2]>240,'daily report image has the logo: '+rs.px);assert.equal(await cc.locator('.dialog .receipt-logo').evaluate(i=>i.complete&&i.naturalWidth>0),true);assert.ok(rs.size>8000);assert.match(rs.text,/Expected cash ৳370 · Counted ৳370 \(Match\)/);
await cc.getByRole('button',{name:'Print report'}).click();assert.equal(await cc.evaluate(()=>window.__printed),1);
await cc.getByRole('button',{name:'← Back to daily cash'}).click();assert.equal(await cc.locator('.dialog').count(),0);assert.equal(await cc.locator('#cash-date').count(),1);
const ccs=await cc.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')));assert.equal(ccs.cashChecks.length,2);assert.equal(ccs.cashMoves.length,2);assert.deepEqual(ccs.cashMoves.map(m=>[m.by,m.type,m.amount]),[['Owner','removed',200],['Staff','added',50]]);assert.deepEqual(ccs.cashChecks.map(c=>[c.by,c.counted,c.expected,c.verdict]),[['Owner',520,520,'Match'],['Staff',370,370,'Match']]);
// The report can be generated many times a day; the LAST one is kept for that date and can be reopened
assert.equal(await cc.locator('#view-report').isVisible(),true);assert.match(await cc.locator('#report-info').innerText(),/Last report for this day: generated \d{1,2}:\d\d (am|pm) by Staff/);assert.doesNotMatch(await cc.locator('#report-info').innerText(),/changed/);
await cc.locator('#move-form [name=type]').selectOption('added');await cc.locator('#move-form [name=amount]').fill('10');await cc.locator('#move-form [name=reason]').fill('Tip');await cc.locator('#move-form').getByRole('button',{name:'Add adjustment'}).click();await cc.getByText('Adjustment added').waitFor();
assert.match(await cc.locator('#report-info').innerText(),/Figures have changed since/);
await cc.locator('#view-report').click();await cc.locator('#report-meta').waitFor();                                     // opens the SAVED report, not a new one
assert.ok((await cc.locator('.dialog').innerText()).includes('৳370'));assert.ok(!(await cc.locator('.dialog').innerText()).includes('৳380'));assert.equal(await cc.locator('#report-outdated').isVisible(),true);assert.doesNotMatch(await cc.locator('#report-meta').innerText(),/times/);
await cc.getByRole('button',{name:'Generate again'}).click();await cc.waitForFunction(()=>/generated 2 times, this is the latest/.test(document.querySelector('#report-meta')?.textContent||''));
assert.ok((await cc.locator('.dialog').innerText()).includes('৳380'));assert.equal(await cc.locator('#report-outdated').count(),0);   // regenerated: new figures, replaces the old one
await cc.getByRole('button',{name:'← Back to daily cash'}).click();assert.match(await cc.locator('#report-info').innerText(),/generated 2 times; this is the latest/);assert.doesNotMatch(await cc.locator('#report-info').innerText(),/changed/);
await cc.reload();await cc.locator('nav [data-tab="Daily cash"]').click();await cc.locator('#view-report').click();assert.ok((await cc.locator('.dialog').innerText()).includes('৳380')); // still there after a reload
await cc.getByRole('button',{name:'← Back to daily cash'}).click();
await cc.locator('#cash-date').fill('2026-11-30');await cc.locator('#cash-date').dispatchEvent('change');assert.equal(await cc.locator('#view-report').count(),0);assert.match(await cc.locator('#report-info').innerText(),/No report generated yet/); // each date has its own
const dr=await cc.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).dailyReports);assert.deepEqual(Object.keys(dr),['2026-12-01']);assert.equal(dr['2026-12-01'].count,2);


// Simple retail POS: add product, price, discount, receipt, share
const r=await newPage(START);
await r.addInitScript(()=>{navigator.canShare=d=>!!d?.files?.length;navigator.share=async d=>{window.__shared={px:await(async()=>{const bm=await createImageBitmap(d.files[0]);const c=document.createElement('canvas');c.width=bm.width;c.height=bm.height;const g=c.getContext('2d');g.drawImage(bm,0,0);return [...g.getImageData(48,32,1,1).data];})(),name:d.files[0].name,type:d.files[0].type,size:d.files[0].size,text:d.text};};});
await r.goto(BASE);await r.locator('nav [data-tab="Retail POS"]').click();
await r.locator('#inventory').click();
await r.locator('#product-form [name=name]').fill('Energy drink');await r.locator('#product-form [name=category]').fill('Drinks');await r.locator('#product-form [name=price]').fill('90');await r.locator('#product-form [name=stock]').fill('10');await r.locator('#product-form').getByRole('button',{name:'Add product'}).click();
await r.getByText('Added Energy drink').waitFor();
await r.locator('#product-form [name=name]').fill('energy DRINK');await r.locator('#product-form [name=price]').fill('50');await r.locator('#product-form').getByRole('button',{name:'Add product'}).click();await r.getByText('A product with this name already exists.').waitFor();
await r.locator('#product-form [name=name]').fill('Bad price');await r.locator('#product-form [name=price]').fill('0');await r.locator('#product-form').evaluate(f=>f.dispatchEvent(new Event('submit',{cancelable:true,bubbles:true})));await r.getByText('Price must be a whole number of taka').waitFor();
await r.locator('#stock-form [name=price1]').fill('900');await r.locator('#stock-form').getByRole('button',{name:'Save prices and stock'}).click();await r.getByText('Prices and stock saved').waitFor();
const tile=r.locator('[data-product="7"]');assert.match(await tile.innerText(),/Energy drink/);assert.match(await tile.innerText(),/৳90/);assert.match(await tile.innerText(),/10 in stock/);assert.match(await r.locator('[data-product="1"]').innerText(),/৳900/);
await tile.click();await tile.click();await r.locator('[data-product="1"]').click();
assert.equal(await r.locator('#pos-total').innerText(),'৳1,080');
await r.locator('#pos-discount').fill('5000');assert.match(await r.locator('#pos-error').innerText(),/less than/);
await r.locator('#pos-discount').fill('100');assert.equal(await r.locator('#pos-error').innerText(),'');assert.equal(await r.locator('#pos-total').innerText(),'৳980');assert.equal(await r.locator('#pos-disc').innerText(),'−৳100');
await r.locator('#pos-method').selectOption('Cash');await r.locator('#checkout').click();await r.getByText('Thank you!').waitFor();
const dlg=r.locator('.dialog');assert.match(await dlg.innerText(),/Energy drink × 2/);assert.match(await dlg.innerText(),/Club jersey × 1/);assert.match(await dlg.innerText(),/Discount\s*−৳100/);assert.match(await dlg.innerText(),/Total\s*৳980/);
for(const n of ['Close dialog','Share image','Download image','Print receipt','← New sale','⌂ Home'])assert.equal(await dlg.getByRole('button',{name:n,exact:true}).isVisible(),true,n);
await r.getByRole('button',{name:'Share image'}).click();await r.waitForFunction(()=>window.__shared);const shr=await r.evaluate(()=>window.__shared);assert.equal(shr.type,'image/png');assert.ok(shr.px[0]>240&&shr.px[1]>240&&shr.px[2]>240,'shop receipt image has the logo: '+shr.px);assert.equal(await r.locator('.dialog .receipt-logo').evaluate(i=>i.complete&&i.naturalWidth>0),true);assert.ok(shr.size>5000);assert.match(shr.text,/Total ৳980/);
await r.getByRole('button',{name:'← New sale'}).click();assert.equal(await r.locator('.dialog').count(),0);assert.match(await tile.innerText(),/8 in stock/);assert.equal(await r.locator('#pos-total').innerText(),'৳0');assert.equal(await r.locator('#pos-discount').inputValue(),'');
const sale=await r.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')).sales[0]);assert.equal(sale.subtotal,1080);assert.equal(sale.discount,100);assert.equal(sale.total,980);assert.equal(sale.items[1].price,900);
await r.locator('nav [data-tab="Reports"]').click();await r.locator('[data-sale]').click();await r.getByText('Thank you!').waitFor();await r.getByRole('button',{name:'Close dialog'}).click();
// Staff can sell but not add products
await r.locator('#role').selectOption('Staff');await r.locator('nav [data-tab="Retail POS"]').click();assert.equal(await r.locator('#inventory').count(),0);await r.getByText('Only the Owner can add products or change prices.').waitFor();

// Dashboard: "Today's collection" is first and counts money actually received (not sales value)
const d=await newPage(START);await d.goto(BASE);
const stat=async l=>d.locator(`.stats .stat:has(span:text-is("${l}")) strong`).innerText();
assert.equal(await d.locator('.stats .stat').first().locator('span').innerText(),'Today’s collection');
assert.equal(await stat('Today’s collection'),'৳0');
await d.locator('nav [data-tab="Bookings"]').click();await d.locator('[data-slot="10"]').click();await d.locator('[name=name]').fill('Dash Team');await d.locator('[name=mobile]').fill('01912345678');await d.locator('[name=discount]').fill('250');await d.locator('[name=advance]').fill('500');await d.getByRole('button',{name:'Confirm booking'}).click();await d.getByRole('button',{name:'Close dialog'}).click();
await d.locator('nav [data-tab="Overview"]').click();
assert.equal(await stat('Today’s collection'),'৳500');assert.equal(await stat('Today’s sales value'),'৳1,550');assert.equal(await stat('Payments due'),'৳1,050'); // value ৳1,550 but only ৳500 received
await d.locator('nav [data-tab="Retail POS"]').click();await d.locator('[data-product="6"]').click();await d.locator('#checkout').click();await d.getByText('Thank you!').waitFor();await d.getByRole('button',{name:'Close dialog'}).click();
await d.locator('nav [data-tab="Overview"]').click();assert.equal(await stat('Today’s collection'),'৳620');assert.match(await d.locator('.stats .stat').first().innerText(),/Bookings ৳500 · Shop ৳120/);assert.equal(await stat('Today’s sales value'),'৳1,670');
await d.locator('nav [data-tab="Bookings"]').click();await d.locator('[data-collect]').click();await d.locator('[name=amount]').fill('100');await d.getByRole('button',{name:'Record demo payment'}).click();
await d.locator('nav [data-tab="Overview"]').click();assert.equal(await stat('Today’s collection'),'৳720');assert.equal(await stat('Payments due'),'৳950');
await d.locator('nav [data-tab="Bookings"]').click();await d.locator('[data-void]').click();await d.locator('[name=reason]').fill('Cancelled');await d.locator('[name=pin]').fill('123456');await d.locator('#void-refund').check();await d.locator('[name=ramount]').fill('200');await d.locator('#void-form').getByRole('button',{name:'Void booking'}).click();await d.getByText(/৳200 refunded/).waitFor();
await d.locator('nav [data-tab="Overview"]').click();
assert.equal(await stat('Today’s collection'),'৳520');assert.match(await d.locator('.stats .stat').first().innerText(),/Refunds −৳200/); // 500 + 100 + 120 − 200 refund
assert.equal(await stat('Today’s sales value'),'৳120');assert.equal(await stat('Payments due'),'৳0'); // voided booking no longer counts as sales or due

// R20: the day is the regular calendar day. At 03:00 Dhaka on 2 Dec it is already 2 Dec: slots 1–2 (00:00–03:00) have ended, the rest are open.
const late=await newPage('2026-12-01T21:00:00Z');await late.goto(BASE);await late.locator('nav [data-tab="Bookings"]').click();
assert.equal(await late.locator('#booking-date').inputValue(),'2026-12-02');assert.equal(await late.locator('#booking-date').getAttribute('min'),'2026-12-02');
for(let i=0;i<=1;i++)assert.equal(await late.locator(`[data-slot="${i}"]`).count(),0,'ended slot index '+i+' is hidden');assert.equal(await late.locator('[data-slot]').count(),14);assert.match(await late.locator('.ended-note').innerText(),/2 ended slots are hidden/);assert.equal(await late.locator('.legend').getByText('Ended',{exact:true}).count(),0);
// the button shows the ended slots of the selected date (and hides them again); picking another date resets it
await late.getByRole('button',{name:'Show ended slots (2)'}).click();
assert.equal(await late.locator('[data-slot]').count(),16);for(let i=0;i<=1;i++)assert.match(await late.locator(`[data-slot="${i}"]`).innerText(),/Ended/);assert.match(await late.locator('[data-slot="0"]').innerText(),/12:00 am – 1:30 am/);
assert.equal(await late.locator('.legend').getByText('Ended',{exact:true}).count(),1);
await late.getByRole('button',{name:'Hide ended slots'}).click();assert.equal(await late.locator('[data-slot]').count(),14);
await late.getByRole('button',{name:'Show ended slots (2)'}).click();await late.locator('#booking-date').fill('2026-12-03');await late.locator('#booking-date').dispatchEvent('change');
assert.equal(await late.locator('[data-slot]').count(),16);assert.equal(await late.getByRole('button',{name:/ended slots/}).count(),0,'no ended slots on a future date, so no button');
await late.locator('#booking-date').fill('2026-12-02');await late.locator('#booking-date').dispatchEvent('change');assert.equal(await late.locator('[data-slot]').count(),14,'the choice was reset');
for(let i=2;i<=15;i++)assert.match(await late.locator(`[data-slot="${i}"]`).innerText(),/Available/,'slot index '+i);
assert.match(await late.locator('[data-slot="2"]').innerText(),/3:00 am – 4:30 am/);assert.match(await late.locator('[data-slot="4"]').innerText(),/6:00 am – 7:30 am/);assert.match(await late.locator('[data-slot="15"]').innerText(),/10:30 pm – 12:00 am/);
assert.equal(await late.evaluate(()=>(JSON.parse(localStorage.getItem('khulna-turf-v2'))?.holds||[]).length),0); // no hold was created for the hidden ended slots
await late.locator('[data-slot="2"]').click();await late.locator('[name=name]').waitFor();await late.getByRole('button',{name:'Close dialog'}).click();
await late.locator('nav [data-tab="Overview"]').click();await late.getByText('2 Dec 2026').first().waitFor();
// Everything on the dashboard uses the same calendar day: only money received and bookings of 2 Dec count
await late.evaluate(()=>{const mk=(id,date,slot,at,amt)=>({id,name:'T'+id,mobile:'01712345678',date,slot,base:1800,discount:0,total:1800,due:1800-amt,advance:amt,method:'Cash',created:at,payments:[{amount:amt,method:'Cash',at}],sms:{count:1}});localStorage.setItem('khulna-turf-v2',JSON.stringify({v:2,bookings:[mk('A','2026-12-01',20,'2026-12-01T17:00:00Z',500),mk('B','2026-12-02',3,'2026-12-01T19:00:00Z',300)],holds:[],blocked:[],sales:[],expenses:[],reconciliations:[],stream:'',live:false,products:[]}));});
await late.reload();await late.locator('nav [data-tab="Overview"]').click();
const lstat=async l=>late.locator(`.stats .stat:has(span:text-is("${l}")) strong`).innerText();
assert.equal(await lstat('Today’s collection'),'৳300'); // 23:00 on 1 Dec (৳500) is yesterday; 01:00 on 2 Dec (৳300) is today
assert.match(await late.locator('.stats .stat').first().innerText(),/12 am to 12 am/);
assert.equal(await lstat('Turf bookings'),'01'); // only the booking dated 2 Dec
assert.equal(await lstat('Today’s sales value'),'৳1,800');
// Dashboard: a match whose slot has ended disappears from "Today at the turf"; the counts still tell the truth
assert.equal(await late.locator('.day-panel .match').count(),1);assert.match(await late.locator('.day-panel').innerText(),/TB/);assert.match(await late.locator('.day-panel .badge').innerText(),/1 coming up/);
await late.evaluate(()=>{const s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.bookings.push({...s.bookings.find(b=>b.id==='B'),id:'C',name:'EndedGuy',slot:0});localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});
await late.reload();await late.locator('nav [data-tab="Overview"]').click();
assert.equal(await late.locator('.day-panel .match').count(),1);assert.doesNotMatch(await late.locator('.day-panel').innerText(),/EndedGuy/,'an ended slot is not shown');assert.match(await late.locator('.day-panel .badge').innerText(),/1 coming up/);
assert.equal(await lstat('Turf bookings'),'02');assert.match(await late.locator('.stats .stat:has(span:text-is("Turf bookings"))').innerText(),/13 slots still available today/);
// Bookings page: number of slots booked and available, with text
await late.locator('nav [data-tab="Bookings"]').click();
assert.equal(await late.locator('.day-count .dc.booked b').innerText(),'2');assert.equal(await late.locator('.day-count .dc.free b').innerText(),'13');
assert.match(await late.locator('.day-count').innerText(),/Slots booked/);assert.match(await late.locator('.day-count').innerText(),/Slots available/);assert.match(await late.locator('.day-count p').innerText(),/2026-12-02: 2 booked · 13 available · 2 ended \(hidden\) \(of 16 slots\)/);

// Data saved under the old 06:00–06:00 rule is migrated once: old slot 0 (06:00) → index 4; old slot 12 (00:00 next day) → next date, index 0
const mg=await newPage(START);
await mg.addInitScript(()=>{if(!localStorage.getItem('khulna-turf-v2'))localStorage.setItem('khulna-turf-v2',JSON.stringify({bookings:[{id:'OLD1',name:'Old Six',mobile:'01712345678',date:'2026-12-01',slot:0,base:1800,discount:0,total:1800,due:1300,advance:500,method:'Cash',created:'2026-11-30T10:00:00Z',payments:[{amount:500,method:'Cash'}],sms:{count:1}},{id:'OLD2',name:'Old Midnight',mobile:'01712345679',date:'2026-12-01',slot:12,base:1800,discount:0,total:1800,due:1300,advance:500,method:'Cash',created:'2026-11-30T10:00:00Z',payments:[{amount:500,method:'Cash'}],sms:{count:1}}],holds:[],blocked:['2026-12-01:5'],sales:[],expenses:[],reconciliations:[],stream:'',live:false,products:[]}));});
await mg.goto(BASE);const md=await mg.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')));
assert.equal(md.v,2);assert.deepEqual(md.bookings.map(b=>[b.id,b.date,b.slot]),[['OLD1','2026-12-01',4],['OLD2','2026-12-02',0]]);assert.deepEqual(md.blocked,['2026-12-01:9']);
await mg.locator('nav [data-tab="Bookings"]').click();assert.match(await mg.locator('[data-slot="4"]').innerText(),/Booked/);assert.match(await mg.locator('[data-slot="4"]').innerText(),/6:00 am – 7:30 am/);assert.match(await mg.locator('[data-slot="9"]').innerText(),/Blocked/);
await mg.locator('#booking-date').fill('2026-12-02');await mg.locator('#booking-date').dispatchEvent('change');assert.match(await mg.locator('[data-slot="0"]').innerText(),/Booked/);assert.match(await mg.locator('[data-slot="0"]').innerText(),/12:00 am – 1:30 am/);
await mg.reload();assert.equal((await mg.evaluate(()=>JSON.parse(localStorage.getItem('khulna-turf-v2')))).bookings[1].slot,0); // not migrated twice

// ───── Public site: slots (status + price only), news, live (only when the Owner allows it) ─────
const pb=await newPage(START,{width:1280,height:900});
const openPublic=async(h='#/public')=>{await pb.goto(BASE+h);await pb.reload();};
const openStaff=async()=>{await pb.goto(BASE+'#');await pb.reload();};
await openPublic();
assert.equal(await pb.locator('aside').count(),0);assert.equal(await pb.locator('nav [data-tab]').count(),0); // no workspace shell, no staff navigation
assert.equal(await pb.locator('[data-pub-slot]').count(),16);assert.equal(await pb.locator('#pub-date').inputValue(),'2026-12-01');assert.equal(await pb.locator('#pub-date').getAttribute('min'),'2026-12-01');assert.equal(await pb.locator('#pub-date').getAttribute('max'),'2027-01-30');
assert.match(await pb.locator('[data-pub-slot="0"]').innerText(),/available[\s\S]*12:00 am[\s\S]*to 1:30 am[\s\S]*৳1,800/i);assert.match(await pb.locator('[data-pub-slot="12"]').innerText(),/6:00 pm[\s\S]*to 7:30 pm[\s\S]*৳2,200/); // evening premium
assert.deepEqual((await pb.locator('.public-nav a').allInnerTexts()).map(t=>t.trim().toLowerCase()),['slots','feed','store','live']);
await pb.locator('.public-nav a',{hasText:'Feed'}).click();await pb.getByText('No news yet').waitFor();
await pb.locator('.public-nav a',{hasText:'Live'}).click();await pb.getByText('Not live right now').waitFor();assert.equal(await pb.locator('iframe').count(),0);
// staff creates data: a booking, a maintenance block and a hold
await openStaff();await pb.locator('nav [data-tab="Bookings"]').click();
await pb.locator('[data-slot="9"]').click();await pb.locator('[name=name]').fill('Secret Team');await pb.locator('[name=mobile]').fill('01812345670');await pb.locator('[name=advance]').fill('400');await pb.getByRole('button',{name:'Confirm booking'}).click();await pb.getByRole('button',{name:'Close dialog'}).click();
await pb.locator('[data-slot="10"]').click();await pb.getByRole('button',{name:'Block this slot'}).click();
await pb.evaluate(()=>{const s=JSON.parse(localStorage.getItem('khulna-turf-v2'));s.holds=[{date:'2026-12-01',slot:11,until:Date.now()+240000,token:'x'}];localStorage.setItem('khulna-turf-v2',JSON.stringify(s));});
assert.equal(await pb.locator('a.public-link').getAttribute('href'),'#/public');assert.equal(await pb.locator('a.public-link').getAttribute('target'),'_blank');
await openPublic();
const ps=async i=>(await pb.locator(`[data-pub-slot="${i}"] b`).innerText()).trim().toLowerCase();
assert.equal(await ps(9),'booked');assert.equal(await ps(10),'unavailable');assert.equal(await ps(11),'booked');assert.equal(await ps(8),'available');assert.equal(await ps(12),'available');
const pubText=await pb.locator('body').innerText();for(const secret of ['Secret Team','01812345670','KT-','৳400','advance','Due'])assert.ok(!pubText.includes(secret),'public page leaks: '+secret);
const pubHtml=await pb.content();assert.ok(!pubHtml.includes('Secret Team')&&!pubHtml.includes('01812345670'));
await pb.locator('#pub-date').fill('2027-01-30');await pb.locator('#pub-date').dispatchEvent('change');assert.equal(await pb.locator('#pub-date').inputValue(),'2027-01-30');assert.equal((await pb.locator('[data-pub-slot="9"] b').innerText()).toLowerCase(),'available');
await pb.locator('#pub-date').fill('2027-02-15');await pb.locator('#pub-date').dispatchEvent('change');assert.equal(await pb.locator('#pub-date').inputValue(),'2027-01-30'); // beyond 60 days is clamped
await pb.locator('a.public-staff').click();await pb.locator('nav [data-tab="Overview"]').waitFor(); // link back to the staff workspace
// Owner writes news; validation; hide / show; escaping
await pb.locator('nav [data-tab="Public site"]').click();await pb.getByText('No posts yet').waitFor();assert.equal(await pb.locator('#open-public').getAttribute('href'),'#/public');
await pb.locator('#new-news').click();await pb.locator('#news-form [name=title]').fill('Grand opening <img src=x onerror="window.__xss=1">');await pb.locator('#news-form [name=body]').fill('Come and play!\nSecond line');await pb.locator('#news-form [name=image]').fill('http://insecure.example/a.png');
await pb.locator('#news-form').getByRole('button',{name:'Publish post'}).click();await pb.getByText(/https/).first().waitFor(); // http images are refused
await pb.locator('#news-form [name=image]').fill('https://example.invalid/a.png');await pb.locator('#news-form').getByRole('button',{name:'Publish post'}).click();await pb.getByText('Post published on the public site').waitFor();
await pb.locator('#new-news').click();await pb.locator('#news-form [name=title]').fill('Second story');await pb.locator('#news-form [name=body]').fill('Floodlights are now brighter.');await pb.locator('#news-form').getByRole('button',{name:'Publish post'}).click();await pb.getByText('Post published on the public site').waitFor();
await pb.locator('tbody tr',{hasText:'Grand opening'}).locator('[data-news-toggle]').click();await pb.getByText('Post hidden from the public').waitFor();assert.match(await pb.locator('tbody tr',{hasText:'Grand opening'}).innerText(),/Hidden/);
await openPublic('#/public/news');
assert.equal(await pb.locator('.news-card').count(),1);assert.match(await pb.locator('.news-card').innerText(),/second story/i);assert.doesNotMatch(await pb.locator('body').innerText(),/grand opening/i); // hidden post is not public
// show it again: newest first, text escaped, image https only
await openStaff();await pb.locator('nav [data-tab="Public site"]').click();await pb.locator('tbody tr',{hasText:'Grand opening'}).locator('[data-news-toggle]').click();await pb.getByText('Post is public again').waitFor();
await pb.locator('tbody tr',{hasText:'Second story'}).locator('[data-news-edit]').click();await pb.locator('#news-form [name=title]').fill('Second story (updated)');await pb.locator('#news-form').getByRole('button',{name:'Save changes'}).click();await pb.getByText('Post updated').waitFor();
await openPublic('#/public/news');
assert.deepEqual((await pb.locator('.news-card h3').allInnerTexts()).map(t=>t.toLowerCase()),['second story (updated)','grand opening <img src=x onerror="window.__xss=1">']);assert.equal(await pb.locator('#pwned, .news-card h3 img').count(),0);assert.equal(await pb.evaluate(()=>window.__xss),undefined);
assert.equal(await pb.locator('.news-img').count(),1);assert.equal(await pb.locator('.news-img').getAttribute('src'),'https://example.invalid/a.png');assert.match(await pb.locator('.news-card').nth(1).innerText(),/Come and play!\s*Second line/);
// Staff cannot edit news
await openStaff();await pb.locator('#role').selectOption('Staff');await pb.locator('nav [data-tab="Public site"]').click();assert.equal(await pb.locator('#new-news').count(),0);assert.equal(await pb.locator('[data-news-edit]').count(),0);await pb.getByText('Only the Owner can write or change news.').waitFor();
// Live: the public sees the video only when the stream runs AND the Owner allowed it
await pb.locator('#role').selectOption('Owner');await pb.locator('nav [data-tab="Live studio"]').click();assert.equal(await pb.locator('#public-live-state').innerText(),'OFF');
await pb.locator('[name=url]').fill('https://www.youtube.com/watch?v=jfKfPfyJRdk');await pb.getByRole('button',{name:'Start Streaming',exact:true}).click();await pb.getByText('● SIMULATED LIVE').waitFor();
await openPublic('#/public/live');await pb.getByText('Not live right now').waitFor();assert.equal(await pb.locator('iframe').count(),0);assert.ok(!(await pb.content()).includes('jfKfPfyJRdk')); // running but not allowed: nothing leaks
await openStaff();await pb.locator('nav [data-tab="Live studio"]').click();await pb.locator('#role').selectOption('Staff');assert.equal(await pb.locator('#public-live-toggle').count(),0);await pb.locator('#role').selectOption('Owner');
await pb.locator('#public-live-toggle').click();await pb.getByText('The public can now watch the live stream').waitFor();assert.equal(await pb.locator('#public-live-state').innerText(),'ON');
await openPublic('#/public/live');assert.equal(await pb.locator('iframe.stream-embed').getAttribute('src'),'https://www.youtube-nocookie.com/embed/jfKfPfyJRdk');assert.equal(await pb.locator('.public-nav .live-tag').count(),1);
await pb.locator('.public-nav a',{hasText:'Slots'}).click();assert.equal(await pb.locator('.public-nav .live-tag').count(),1); // live badge shows on every public page
await openStaff();await pb.locator('nav [data-tab="Live studio"]').click();await pb.locator('#stop-stream').click();await pb.getByText('○ OFFLINE').waitFor();
await openPublic('#/public/live');await pb.getByText('Not live right now').waitFor();assert.equal(await pb.locator('iframe').count(),0);assert.equal(await pb.locator('.public-nav .live-tag').count(),0);
// phone width: no sideways scroll on any public page
await pb.setViewportSize({width:390,height:844});
for(const h of ['#/public','#/public/news','#/public/live']){await pb.goto(BASE+h);await pb.reload();assert.equal(await pb.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'overflow on '+h);}
await pb.goto(BASE+'#/public');await pb.reload();assert.equal(await pb.locator('[data-pub-slot]').count(),16);

// ───── Public site look: logo, no player photo, dates, phone number, read more, folded ended slots, reduced motion ─────
await pb.setViewportSize({width:1280,height:900});await openPublic();
const loaded=async sel=>pb.locator(sel).evaluate(i=>i.complete&&i.naturalWidth>0);
assert.equal(await loaded('.pub-brand img'),true);assert.equal(await pb.locator('.pub-legend, img[src*="legend"]').count(),0);assert.equal(await pb.locator('.pub-prime').count(),1);assert.equal(await pb.locator('.pub-ticker').count(),1);assert.equal(await pb.locator('[data-pub-day]').count(),7);
assert.equal(await pb.locator('.pub-ticker').count(),1);assert.equal(await pb.locator('[data-pub-day]').count(),7);
await pb.waitForFunction(()=>document.querySelector('.pub-stats em')?.textContent==='13',null,{polling:100,timeout:8000}); // count-up ends on the real number (16 slots minus the booked, blocked and held ones)
await pb.locator('[data-pub-day]').nth(2).click();assert.equal(await pb.locator('#pub-date').inputValue(),'2026-12-03');assert.match(await pb.locator('.pub-h2').innerText(),/thursday, 3 december 2026/i);assert.equal(await pb.locator('[data-pub-day].on').count(),1);
// the "Call to book" button shows the number only after the Owner sets it
assert.match(await pb.locator('.pub-cta .pub-btn').innerText(),/call or visit the turf/i);assert.equal(await pb.locator('a[href^="tel:"]').count(),0);
await openStaff();await pb.locator('nav [data-tab="Public site"]').click();
await pb.locator('#phone-form [name=phone]').fill('abc');await pb.locator('#phone-form').evaluate(f=>f.dispatchEvent(new Event('submit',{cancelable:true,bubbles:true})));await pb.getByText(/digits only/).waitFor();
await pb.locator('#phone-form [name=phone]').fill('01712-345 678');await pb.locator('#phone-form').getByRole('button',{name:'Save number'}).click();await pb.getByText('Phone number saved').waitFor();
await pb.locator('#role').selectOption('Staff');assert.equal(await pb.locator('#phone-form').count(),0);await pb.locator('#role').selectOption('Owner');
await openPublic();assert.equal(await pb.locator('a[href="tel:01712345678"]').count(),1);assert.match(await pb.locator('.pub-cta .pub-btn').innerText(),/call 01712-345 678/i);
// a long story folds behind "Read more"
await openStaff();await pb.locator('nav [data-tab="Public site"]').click();await pb.locator('#new-news').click();await pb.locator('#news-form [name=title]').fill('A long story');
await pb.locator('#news-form [name=body]').fill('Line one of a long story. '.repeat(14)+'THE-END-MARK');await pb.locator('#news-form').getByRole('button',{name:'Publish post'}).click();await pb.getByText('Post published on the public site').waitFor();
await openPublic('#/public/news');const lc=pb.locator('.news-card',{hasText:/a long story/i});assert.equal(await lc.locator('details.news-det').count(),1);assert.equal(await lc.locator('.news-full').isVisible(),false);
await lc.locator('summary').click();assert.equal(await lc.locator('.news-full').isVisible(),true);assert.ok((await lc.locator('.news-full').innerText()).includes('THE-END-MARK'));
assert.match(await pb.locator('.news-card.is-feature').innerText(),/latest/i); // the newest post is the featured card
// at 03:00 the first two slots have ended: they are folded away, the rest stay in front
const pl=await newPage('2026-12-01T21:00:00Z',{width:1280,height:900});await pl.goto(BASE+'#/public');await pl.reload();
assert.equal(await pl.locator('[data-pub-slot]').count(),16);assert.equal(await pl.locator('details.pub-ended').count(),1);assert.equal(await pl.locator('details.pub-ended').evaluate(d=>d.open),false);assert.match(await pl.locator('.pub-ended summary').innerText(),/2 slots ended/i);
assert.equal(await pl.locator('.pub-grid:not(.pub-ended .pub-grid) .ps.ended').count(),0);assert.equal(await pl.locator('[data-pub-slot="0"]').isVisible(),false);
await pl.locator('.pub-ended summary').click();assert.equal(await pl.locator('[data-pub-slot="0"]').isVisible(),true);
// visitors who asked for less motion get none
const rmCtx=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'});const rm=await rmCtx.newPage();rm.on('pageerror',e=>errors.push(e.message));await rm.goto(BASE+'#/public');
assert.equal(await rm.locator('.pub-ball').evaluate(e=>getComputedStyle(e).animationName),'none');assert.equal(await rm.locator('.pub-ticker .track').evaluate(e=>getComputedStyle(e).animationName),'none');
const mo=await browser.newContext({viewport:{width:1280,height:900}});const mp=await mo.newPage();await mp.goto(BASE+'#/public');
assert.notEqual(await mp.locator('.pub-ball').evaluate(e=>getComputedStyle(e).animationName),'none'); // and everyone else gets the dynamic touch
assert.equal(await mp.locator('.pub-ball').evaluate(e=>getComputedStyle(e).animationName),'pubDrop'); // the ball drops onto the pitch and bounces
assert.equal(await mp.locator('.pub-ball polygon').count(),6); // a real football pattern: centre pentagon + 5 around it
assert.equal(await mp.locator('.pub-ball-shadow').evaluate(e=>getComputedStyle(e).animationName),'pubShadow');
// the workspace shows the logo too
const wk=await newPage(START);await wk.goto(BASE);assert.equal(await wk.locator('aside .brandlogo').evaluate(i=>i.complete&&i.naturalWidth>0),true);

assert.deepEqual(errors,[]);console.log('PASS: booking (advance>0), void + separate void PIN, receipt share/reprint, retail POS (add product, discount, receipt), QR, persistence, blocking, hold expiry + On Hold, regular-day dates + ended slots + migration, staff 60-day limit, POS stock + escaping, daily cash check + daily report, YouTube embed, streaming role controls, public site (slots without private data, news, live only when allowed, logo, phone number, motion), mobile overflow; no JS errors');await browser.close();
