import test from 'node:test';
import assert from 'node:assert/strict';
import {collectionOn} from '../domain.js';
import {calendarDate} from '../clock.js';
const dhaka=s=>new Date(Date.parse(s+'+06:00')).toISOString();
const base={name:'A',mobile:'01712345678',total:1550,due:1050,advance:500,method:'Cash'};

test('collection uses the regular calendar day (00:00–24:00 Asia/Dhaka), NOT the 06:00 operational day',()=>{
  const pay=(id,t,amt)=>({...base,id,created:dhaka(t),payments:[{amount:amt,method:'Cash',at:dhaka(t)}]});
  const st={sales:[],bookings:[pay('K1','2026-12-01T23:59:00',500),pay('K2','2026-12-02T00:00:00',300),pay('K3','2026-12-02T05:59:00',40),pay('K4','2026-12-02T06:00:00',7)]};
  assert.equal(collectionOn(st,'2026-12-01').bookings,500);            // 23:59 is still 1 Dec
  assert.equal(collectionOn(st,'2026-12-02').bookings,300+40+7);       // 00:00–05:59 belongs to 2 Dec here (operational day would say 1 Dec)
  assert.equal(collectionOn(st,'2026-12-03').net,0);
});
test('calendarDate flips at Dhaka midnight and does not depend on the machine timezone',()=>{
  assert.equal(calendarDate(Date.parse('2026-12-01T23:59:59+06:00')),'2026-12-01');
  assert.equal(calendarDate(Date.parse('2026-12-02T00:00:00+06:00')),'2026-12-02');
  assert.equal(calendarDate(Date.parse('2026-12-01T18:00:00Z')),'2026-12-02'); // 18:00 UTC = 00:00 Dhaka
  assert.equal(calendarDate(Date.parse('2026-12-01T17:59:59Z')),'2026-12-01');
});
test('collection is money received, not sales value: a ৳1,550 booking with ৳500 advance counts ৳500; later balance counts on its own day',()=>{
  const st={bookings:[{...base,id:'K1',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,method:'Cash',at:dhaka('2026-12-01T10:00:00')},{amount:1050,method:'bKash',at:dhaka('2026-12-03T09:00:00')}]}],sales:[]};
  assert.equal(collectionOn(st,'2026-12-01').net,500);assert.equal(collectionOn(st,'2026-12-02').net,0);assert.equal(collectionOn(st,'2026-12-03').net,1050);
});
test('shop sales are collected on the sale date; refunds given at void time are deducted on the void date',()=>{
  const st={sales:[{date:'2026-12-01',at:dhaka('2026-12-01T15:00:00'),total:120},{date:'2026-12-02',at:dhaka('2026-12-02T09:00:00'),total:50}],bookings:[{...base,id:'K1',status:'Voided',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,method:'Cash',at:dhaka('2026-12-01T10:00:00')}],void:{at:dhaka('2026-12-02T11:00:00'),refund:{amount:200,method:'Cash'}}}]};
  assert.deepEqual(collectionOn(st,'2026-12-01'),{bookings:500,retail:120,refunds:0,net:620});   // voided later, but the money WAS received that day
  assert.deepEqual(collectionOn(st,'2026-12-02'),{bookings:0,retail:50,refunds:200,net:-150});
});
test('a shop sale just after midnight counts on the new calendar day; a legacy sale without a timestamp uses its saved date',()=>{
  const st={bookings:[],sales:[{date:'2026-12-01',at:dhaka('2026-12-02T00:30:00'),total:90},{date:'2026-12-01',total:25}]}; // first: operational 1 Dec but calendar 2 Dec
  assert.equal(collectionOn(st,'2026-12-02').retail,90);assert.equal(collectionOn(st,'2026-12-01').retail,25);
});
test('a void without refund deducts nothing',()=>{
  const st={sales:[],bookings:[{...base,id:'K1',status:'Voided',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,at:dhaka('2026-12-01T10:00:00')}],void:{at:dhaka('2026-12-01T12:00:00'),refund:null}}]};
  assert.equal(collectionOn(st,'2026-12-01').net,500);
});
test('older bookings without payment dates fall back to the booking time',()=>{
  const st={sales:[],bookings:[{...base,id:'K1',created:dhaka('2026-12-01T10:00:00')}]}; // no payments array at all
  assert.equal(collectionOn(st,'2026-12-01').bookings,500);
  const st2={sales:[],bookings:[{...base,id:'K1',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,method:'Cash'}]}]};
  assert.equal(collectionOn(st2,'2026-12-01').bookings,500);
});
