import test from 'node:test';
import assert from 'node:assert/strict';
import {collectionOn} from '../domain.js';
const dhaka=s=>new Date(Date.parse(s+'+06:00')).toISOString();
const base={name:'A',mobile:'01712345678',total:1550,due:1050,advance:500,method:'Cash'};

test('collection counts money received on the operational date, not the calendar date',()=>{
  const st={bookings:[{...base,id:'K1',created:dhaka('2026-12-02T05:59:00'),payments:[{amount:500,method:'Cash',at:dhaka('2026-12-02T05:59:00')}]},
                      {...base,id:'K2',created:dhaka('2026-12-02T06:00:00'),payments:[{amount:300,method:'Cash',at:dhaka('2026-12-02T06:00:00')}]}],sales:[]};
  assert.equal(collectionOn(st,'2026-12-01').bookings,500);  // 05:59 still belongs to 1 Dec
  assert.equal(collectionOn(st,'2026-12-02').bookings,300);  // 06:00 starts 2 Dec
  assert.equal(collectionOn(st,'2026-12-03').net,0);
});
test('collection is money received, not sales value: a ৳1,550 booking with ৳500 advance counts ৳500; later balance counts on its own day',()=>{
  const st={bookings:[{...base,id:'K1',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,method:'Cash',at:dhaka('2026-12-01T10:00:00')},{amount:1050,method:'bKash',at:dhaka('2026-12-03T09:00:00')}]}],sales:[]};
  assert.equal(collectionOn(st,'2026-12-01').net,500);assert.equal(collectionOn(st,'2026-12-02').net,0);assert.equal(collectionOn(st,'2026-12-03').net,1050);
});
test('shop sales are collected on the sale date; refunds given at void time are deducted on the void date',()=>{
  const st={sales:[{date:'2026-12-01',total:120},{date:'2026-12-02',total:50}],bookings:[{...base,id:'K1',status:'Voided',created:dhaka('2026-12-01T10:00:00'),payments:[{amount:500,method:'Cash',at:dhaka('2026-12-01T10:00:00')}],void:{at:dhaka('2026-12-02T11:00:00'),refund:{amount:200,method:'Cash'}}}]};
  assert.deepEqual(collectionOn(st,'2026-12-01'),{bookings:500,retail:120,refunds:0,net:620});   // voided later, but the money WAS received that day
  assert.deepEqual(collectionOn(st,'2026-12-02'),{bookings:0,retail:50,refunds:200,net:-150});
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
