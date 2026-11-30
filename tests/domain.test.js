import test from 'node:test';
import assert from 'node:assert/strict';
import {slots,price,totals,checkout,confirmBooking} from '../domain.js';
// Fixed "now": 2026-12-01 06:00 Dhaka (= 00:00 UTC) — start of operational day 2026-12-01.
const NOW=Date.parse('2026-12-01T00:00:00Z');
const hold={date:'2026-12-01',slot:0,until:NOW+300000};
const input={name:'Team A',mobile:'01712345678',discount:200,advance:500,method:'Cash',role:'Staff'};
test('16 ninety minute slots span 6 AM to next 6 AM',()=>{assert.equal(slots.length,16);assert.equal(slots[0].start,'06:00');assert.equal(slots[15].end,'06:00');assert.equal(slots[12].start,'00:00');});
test('weekday, weekend and evening prices',()=>{assert.equal(price('2026-11-22',0),1800);assert.equal(price('2026-11-21',0),2200);assert.equal(price('2026-11-21',8),2600);});
test('discount and advance boundaries',()=>{assert.deepEqual(totals(1800,200,500),{total:1600,due:1100});assert.throws(()=>totals(1800,2000,0));assert.throws(()=>totals(1800,0,2000));assert.throws(()=>totals(1800,-1,0));});
test('checkout rejects stock overflow and empty carts',()=>{const p=[{id:1,price:50,stock:2}];assert.equal(checkout(p,[{id:1,qty:2}]),100);assert.throws(()=>checkout(p,[{id:1,qty:3}]));assert.throws(()=>checkout(p,[]));});
test('confirmation requires current hold and mobile; one simulated SMS',()=>{const b=confirmBooking({bookings:[]},hold,input,NOW);assert.equal(b.sms.count,1);assert.equal(b.due,1100);assert.throws(()=>confirmBooking({bookings:[b]},hold,input,NOW));assert.throws(()=>confirmBooking({bookings:[]},hold,input,NOW+302000));assert.throws(()=>confirmBooking({bookings:[]},hold,{...input,mobile:''},NOW));});

// Fix 1: advance must be greater than zero
test('advance of zero, negative or missing is rejected; ৳1 is accepted',()=>{
  assert.throws(()=>totals(1800,0,0),/greater than zero/);
  assert.throws(()=>totals(1800,0,-5),/greater than zero/);
  assert.throws(()=>totals(1800,0,NaN),/greater than zero/);
  assert.throws(()=>totals(1800,0,Number('')),/greater than zero/); // empty form field → 0
  assert.deepEqual(totals(1800,0,1),{total:1800,due:1799});
  assert.deepEqual(totals(1800,0,1800),{total:1800,due:0});
});
test('final total after discount must stay above zero',()=>{assert.throws(()=>totals(1800,1800,100),/greater than zero/);assert.deepEqual(totals(1800,1799,1),{total:1,due:0});});
test('confirmBooking rejects a zero advance',()=>{assert.throws(()=>confirmBooking({bookings:[]},hold,{...input,advance:0},NOW),/greater than zero/);});

// Fix 2: ended slots cannot be booked
test('confirmBooking rejects a slot that has already ended, accepts one still running',()=>{
  const h={date:'2026-12-01',slot:0,until:NOW+3600000+300000};
  const during=NOW+60*60000;             // 07:00, slot 0 (06:00–07:30) still running → walk-in allowed
  assert.ok(confirmBooking({bookings:[]},h,input,during));
  const after=NOW+90*60000;              // 07:30 exactly → ended
  assert.throws(()=>confirmBooking({bookings:[]},{...h,until:after+300000},input,after),/already ended/);
});

// Fix 3: Staff 60-day limit, Owner unlimited
test('Staff cannot book beyond 60 days; Owner can',()=>{
  const far={date:'2027-01-31',slot:5,until:NOW+300000};   // 61 days after 2026-12-01
  const ok={date:'2027-01-30',slot:5,until:NOW+300000};    // exactly 60 days
  assert.throws(()=>confirmBooking({bookings:[]},far,input,NOW),/60 days/);
  assert.ok(confirmBooking({bookings:[]},ok,input,NOW));
  assert.ok(confirmBooking({bookings:[]},far,{...input,role:'Owner'},NOW));
  assert.throws(()=>confirmBooking({bookings:[]},far,{...input,role:undefined},NOW),/60 days/); // unknown role = Staff
});
