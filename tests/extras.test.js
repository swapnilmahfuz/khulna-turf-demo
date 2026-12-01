import test from 'node:test';
import assert from 'node:assert/strict';
import {price,setPriceResolver,basePrice,publicSlots} from '../domain.js';
import * as X from '../extras.js';
const NOW=Date.parse('2026-12-02T10:00:00+06:00'); // Wednesday 10:00 Dhaka
const D5='2026-12-05';                                 // Saturday
const fresh=()=>{const s={bookings:[],holds:[],blocked:[],news:[],products:[{id:1,name:'Ball',category:'Balls',price:800,stock:3,icon:'⚽'},{id:2,name:'Cap',category:'Caps',price:250,stock:0,icon:'C'}]};X.ensureExtras(s);setPriceResolver((d,i)=>X.extrasPrice(s,d,i));return s;};
const png='data:image/png;base64,iVBORw0KGgo=';
test.after(()=>setPriceResolver(null));

// ---- prices ----
test('the starting price applies until the Owner changes it; a weekday price beats it; a date exception beats both',()=>{
  const s=fresh();assert.equal(price(D5,2),2200);assert.equal(price('2026-12-03',2),1800);
  X.unlockPrices(s,{password:'owner',role:'Owner',now:NOW});
  assert.equal(X.savePrices(s,{cells:{6:{2:2500}},role:'Owner',now:NOW}),1);                  // Saturday slot 2
  assert.equal(price(D5,2),2500);assert.equal(price('2026-12-12',2),2500);assert.equal(price('2026-12-04',2),2200,'Friday untouched');
  X.unlockPrices(s,{password:'owner',role:'Owner',now:NOW});
  X.addException(s,{date:D5,slotIds:[2,3],price:4000,reason:'Cup final',role:'Owner',now:NOW});
  assert.equal(price(D5,2),4000);assert.equal(price(D5,3),4000);assert.equal(price('2026-12-12',2),2500,'only that date');
  X.unlockPrices(s,{password:'owner',role:'Owner',now:NOW});X.removeException(s,{date:D5,slot:2,role:'Owner',now:NOW});
  assert.equal(price(D5,2),2500);assert.equal(price(D5,3),4000);
});
test('prices are locked: the password opens them for 15 minutes or one save, a wrong password and a stranger do nothing',()=>{
  const s=fresh();
  assert.throws(()=>X.savePrices(s,{cells:{6:{2:2500}},role:'Owner',now:NOW}),/locked/);
  assert.throws(()=>X.unlockPrices(s,{password:'nope',role:'Owner',now:NOW}),/not correct/);
  assert.throws(()=>X.unlockPrices(s,{password:'owner',role:'Staff',now:NOW}),/Only the Owner/);
  X.unlockPrices(s,{password:'owner',role:'Owner',now:NOW});assert.ok(X.isUnlocked(s,NOW+14*60e3));assert.ok(!X.isUnlocked(s,NOW+16*60e3),'locks by itself');
  assert.equal(X.savePrices(s,{cells:{6:{2:2200}},role:'Owner',now:NOW}),0,'an unchanged price is not a change');
  assert.ok(!X.isUnlocked(s,NOW),'locked again after saving');
  assert.throws(()=>X.addException(s,{date:D5,slotIds:[1],price:3000,reason:'x',role:'Owner',now:NOW}),/locked/);
});
test('bad prices, dates and reasons are refused and nothing is saved',()=>{
  const s=fresh();X.unlockPrices(s,{password:'owner',role:'Owner',now:NOW});
  for(const bad of [0,-5,1.5,'abc',1_000_001])assert.throws(()=>X.savePrices(s,{cells:{6:{2:bad}},role:'Owner',now:NOW}),/whole number/);
  for(const [date,reason] of [['2026-12-01','x'],['2028-02-01','x'],['2026-02-30','x'],[D5,'  ']])assert.throws(()=>X.addException(s,{date,slotIds:[1],price:2000,reason,role:'Owner',now:NOW}));
  assert.equal(s.prices.exceptions.length,0);assert.deepEqual(s.prices.matrix,{});
});
test('HOT is only a label: it never changes a price',()=>{
  const s=fresh();const before=price(D5,5);assert.ok(X.isHot(s,12)&&!X.isHot(s,5));
  X.setHotSlots(s,[5],{role:'Owner'});assert.ok(X.isHot(s,5)&&!X.isHot(s,12));assert.equal(price(D5,5),before);
  assert.throws(()=>X.setHotSlots(s,[1],{role:'Staff'}),/Only the Owner/);
});
test('the public slot list keeps exactly time, status and price (no HOT field, no names)',()=>{
  const s=fresh();for(const x of publicSlots(s,D5,NOW))assert.deepEqual(Object.keys(x).sort(),['end','id','price','start','status']);
});

// ---- feed ----
test('a story shows for 24 hours and is then deleted; news is deleted after 15 days unless kept; old posts stay',()=>{
  const s=fresh();
  const st=X.addStory(s,{photo:png,role:'Owner',now:NOW});
  const a=X.addFeedPost(s,{title:'Fades',body:'Text',role:'Owner',now:NOW});
  const b=X.addFeedPost(s,{title:'Stays',body:'Text',keep:true,role:'Owner',now:NOW});
  s.news.push({id:'OLD',title:'Old post',body:'x',published:true,at:'2026-01-01T00:00:00Z',updatedAt:'2026-01-01T00:00:00Z'});
  assert.equal(a.expiresAt,new Date(NOW+15*X.DAY).toISOString());assert.equal(b.expiresAt,null);
  assert.equal(X.activeStories(s,NOW+23*X.HOUR).length,1);assert.equal(X.activeStories(s,NOW+24*X.HOUR).length,0);
  assert.deepEqual(X.purgeFeed(s,NOW+24*X.HOUR-1),{stories:0,news:0});
  assert.deepEqual(X.purgeFeed(s,NOW+24*X.HOUR),{stories:1,news:0});assert.equal(s.stories.length,0);
  assert.equal(X.publicFeed(s,NOW+15*X.DAY).map(n=>n.title).sort().join(),'Old post,Stays','an expired post is hidden even before the clean-up');
  assert.deepEqual(X.purgeFeed(s,NOW+15*X.DAY),{stories:0,news:1});
  assert.deepEqual(s.news.map(n=>n.title).sort(),['Old post','Stays']);
  assert.ok(st&&a);
});
test('Keep stops the clock; unticking Keep starts 15 new days from that moment',()=>{
  const s=fresh();const n=X.addFeedPost(s,{title:'T',body:'B',role:'Owner',now:NOW});
  const later=NOW+10*X.DAY;X.setKeep(s,n.id,true,{role:'Owner',now:later});assert.equal(n.expiresAt,null);
  assert.equal(X.purgeFeed(s,NOW+60*X.DAY).news,0);
  const t=NOW+20*X.DAY;X.setKeep(s,n.id,false,{role:'Owner',now:t});assert.equal(n.expiresAt,new Date(t+15*X.DAY).toISOString());
  assert.equal(X.purgeFeed(s,t+15*X.DAY-1).news,0);assert.equal(X.purgeFeed(s,t+15*X.DAY).news,1);
});
test('only real pictures from the Owner; the demo clock can age the Feed',()=>{
  const s=fresh();
  for(const bad of ['','data:text/html;base64,PHNjcmlwdD4=','http://x/y.png','data:image/svg+xml;base64,AAAA'])assert.throws(()=>X.addStory(s,{photo:bad,role:'Owner',now:NOW}));
  assert.throws(()=>X.addStory(s,{photo:png,role:'Staff',now:NOW}),/Only the Owner/);
  assert.throws(()=>X.addStory(s,{photo:'data:image/png;base64,'+'A'.repeat(900_001),role:'Owner',now:NOW}),/too big/);
  X.addStory(s,{photo:png,role:'Owner',now:NOW});X.addFeedPost(s,{title:'T',body:'B',role:'Owner',now:NOW});
  X.ageFeed(s,25*X.HOUR);assert.equal(X.purgeFeed(s,NOW).stories,1);assert.equal(s.news.length,1);
  X.ageFeed(s,15*X.DAY);assert.equal(X.purgeFeed(s,NOW).news,1);
});

// ---- store ----
test('the Store shows only what the Owner ticked, with Available / Sold out and no stock numbers',()=>{
  const s=fresh();assert.deepEqual(X.publicStore(s),[]);
  X.setSite(s,1,{show:true,photo:png,role:'Owner'});X.setSite(s,2,{show:true,role:'Owner'});
  const list=X.publicStore(s);assert.deepEqual(list.map(p=>[p.name,p.available]),[['Ball',true],['Cap',false]]);
  for(const p of list)assert.ok(!('stock' in p)&&!('sku' in p));
  X.setSite(s,1,{show:false,role:'Owner'});assert.equal(X.publicStore(s).length,1);
  s.products[1].stock=5;assert.equal(X.publicStore(s)[0].available,true,'the website follows the shop stock');
  assert.throws(()=>X.setSite(s,1,{show:true,role:'Staff'}),/Only the Owner/);
});

// ---- online booking ----
const form=(o={})=>({date:D5,slot:13,name:'Sabbir Hasan',mobile:'01912345678',amount:800,...o});
test('looking at a slot holds nothing; pressing Pay holds it for 5 minutes and the public sees Booked',()=>{
  const s=fresh();const q=X.quoteOnline(s,D5,13,NOW);assert.deepEqual([q.price,q.min,q.hot],[2600,500,true]);
  assert.equal(s.holds.length,0);
  const c=X.startOnline(s,form(),{now:NOW});assert.equal(c.status,'pending');assert.equal(s.holds[0].until,NOW+5*60e3);
  assert.equal(publicSlots(s,D5,NOW).find(x=>x.id===13).status,'Booked');
  assert.throws(()=>X.startOnline(s,form({mobile:'01811111111'}),{ip:'1.2.3.4',now:NOW}),/not available/);
});
test('the amount is between the Owner minimum and the price; names and mobiles are checked',()=>{
  const s=fresh();
  for(const amount of [0,499,2601,12.5,'abc',-1])assert.throws(()=>X.startOnline(s,form({amount}),{now:NOW}),/Pay at least/);
  assert.throws(()=>X.startOnline(s,form({name:' '}),{now:NOW}),/name/);assert.throws(()=>X.startOnline(s,form({mobile:'12345'}),{now:NOW}),/mobile/);
  assert.equal(s.checkouts.length,0);s.online.minAdvance=99999;assert.equal(X.quoteOnline(s,D5,0,NOW).min,2200,'the minimum is never more than the price');
  s.online.enabled=false;assert.throws(()=>X.startOnline(s,form(),{now:NOW}),/closed/);
});
test('success makes one booking with name, mobile and the online payment; repeated answers change nothing',()=>{
  const s=fresh();const c=X.startOnline(s,form(),{now:NOW});
  X.gatewayResult(s,c.token,'success',NOW+60e3);X.gatewayResult(s,c.token,'success',NOW+61e3);X.gatewayResult(s,c.token,'cancel',NOW+62e3);
  assert.equal(s.bookings.length,1);const b=s.bookings[0];
  assert.deepEqual([b.name,b.mobile,b.total,b.due,b.source,b.sms.count,b.payments.length],['Sabbir Hasan','01912345678',2600,1800,'online',1,1]);
  assert.equal(s.holds.length,0);assert.equal(c.status,'paid');assert.ok(X.checkoutByTicket(s,c.ticket));assert.equal(X.checkoutByTicket(s,c.token),undefined,'the ticket link is not the payment token');
  assert.equal(publicSlots(s,D5,NOW).find(x=>x.id===13).status,'Booked');
});
test('fail and cancel free the slot and book nothing',()=>{
  const s=fresh();for(const o of ['fail','cancel']){const c=X.startOnline(s,form({mobile:o==='fail'?'01911111111':'01922222222'}),{ip:o,now:NOW});X.gatewayResult(s,c.token,o,NOW+1000);assert.equal(c.status,o==='fail'?'failed':'cancelled');}
  assert.equal(s.bookings.length,0);assert.equal(s.holds.length,0);assert.equal(publicSlots(s,D5,NOW).find(x=>x.id===13).status,'Available');
});
test('money that arrives when the slot is gone becomes a refund due, never a double booking',()=>{
  const s=fresh();const c=X.startOnline(s,form(),{now:NOW});
  X.gatewayResult(s,c.token,'late',NOW+60e3);
  assert.equal(c.status,'refund_due');assert.equal(s.bookings.length,0);assert.deepEqual(s.refundDues.map(d=>[d.amount,d.status]),[[800,'pending']]);
  const d=s.refundDues[0];assert.throws(()=>X.markPaidBack(s,d.id,'SSL-1',{role:'Staff'}),/Only the Owner/);assert.throws(()=>X.markPaidBack(s,d.id,' ',{role:'Owner'}),/reference/);
  X.markPaidBack(s,d.id,'SSL-REF-9',{role:'Owner',now:NOW});assert.deepEqual([d.status,d.reference],['done','SSL-REF-9']);
  // a staff booking took the slot meanwhile
  const s2=fresh();const c2=X.startOnline(s2,form(),{now:NOW});s2.holds=[];s2.bookings.push({id:'KT-A',name:'Walk in',mobile:'01711111111',date:D5,slot:13,total:2600,due:0});
  X.gatewayResult(s2,c2.token,'success',NOW+9*60e3);assert.equal(s2.bookings.length,1);assert.equal(c2.status,'refund_due');
});
test('one open payment per mobile or address, and at most 3 an hour; an unfinished payment expires',()=>{
  const s=fresh();const c=X.startOnline(s,form(),{ip:'a',now:NOW});
  assert.throws(()=>X.startOnline(s,form({slot:14}),{ip:'b',now:NOW}),/already have a payment open/);
  assert.throws(()=>X.startOnline(s,form({slot:14,mobile:'01833333333'}),{ip:'a',now:NOW}),/already have a payment open/);
  assert.equal(X.expireCheckouts(s,NOW+5*60e3),1);assert.equal(c.status,'expired');assert.equal(s.holds.length,0);
  for(const slot of [14,15]){const x=X.startOnline(s,form({slot}),{ip:'a',now:NOW+6*60e3});X.gatewayResult(s,x.token,'cancel',NOW+6*60e3+1);}
  assert.throws(()=>X.startOnline(s,form({slot:12}),{ip:'a',now:NOW+7*60e3}),/Too many tries/);
  assert.doesNotThrow(()=>X.startOnline(s,form({slot:12}),{ip:'a',now:NOW+61*60e3}));
});

// ---- find a booking ----
test('a booking is found by any part of the mobile number, by name or by code, with the money, source and date filters',()=>{
  const s=fresh();
  s.bookings.push({id:'KT-AAA1',name:'Rahim Uddin',mobile:'01711111111',date:'2026-12-02',slot:1,total:1800,due:0,source:'online'},{id:'KT-BBB2',name:'Salma Begum',mobile:'01822222222',date:'2026-12-06',slot:3,total:1800,due:900},{id:'KT-CCC3',name:'Void Person',mobile:'01933333333',date:'2026-12-07',slot:3,total:1800,due:1800,status:'Voided'});
  const ids=o=>X.findBookings(s,o).map(b=>b.id).sort().join();
  for(const q of ['01711111111','1711111111','+8801711111111','8801711111111','017 1111 1111','01711-111111','111111','1711'])assert.equal(ids({q}),'KT-AAA1',q);
  assert.equal(ids({q:'salma'}),'KT-BBB2');assert.equal(ids({q:'kt-bbb2'}),'KT-BBB2');assert.equal(ids({q:'99999999'}),'');assert.equal(ids({q:'%'}),'');
  assert.equal(ids({status:'due'}),'KT-BBB2');assert.equal(ids({status:'paid'}),'KT-AAA1');assert.equal(ids({status:'void'}),'KT-CCC3');
  assert.equal(ids({source:'online'}),'KT-AAA1');assert.equal(ids({source:'staff'}),'KT-BBB2,KT-CCC3');assert.equal(ids({from:'2026-12-06',to:'2026-12-06'}),'KT-BBB2');
});

// ---- sample content ----
test('the sample content fills the demo once, and the public pages still show no customer data',()=>{
  const s=fresh();assert.equal(X.sampleContent(s,NOW),true);assert.equal(X.sampleContent(s,NOW),false,'only once');
  assert.equal(X.activeStories(s,NOW).length,3);assert.deepEqual([6,13,21].map(h=>X.activeStories(s,NOW+h*X.HOUR).length),[2,1,0],'stories run out one by one');
  assert.deepEqual(X.publicFeed(s,NOW).map(n=>n.id).sort(),['N-lights','N-league','N-water'].sort());
  assert.ok(X.publicFeed(s,NOW+14*X.DAY).some(n=>n.id==='N-league'),'the kept post stays');assert.ok(!X.publicFeed(s,NOW+14*X.DAY).some(n=>n.id==='N-lights'));
  const store=X.publicStore(s);assert.equal(store.length,2,'the first five products are ticked (the test shop has two)');assert.equal(store.filter(p=>!p.available).length,1,'one is sold out');
  assert.equal(s.refundDues.length,1);assert.equal(X.findBookings(s,{source:'online'}).length,2);
  const j=JSON.stringify(publicSlots(s,'2026-12-03',NOW));for(const secret of ['Imran','01766666666','KT-DEMO'])assert.ok(!j.includes(secret),secret);
  for(const n of X.publicFeed(s,NOW))assert.ok(!/01\d{9}/.test(JSON.stringify(n)));
});
