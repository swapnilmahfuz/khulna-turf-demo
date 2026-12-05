import test from 'node:test';
import assert from 'node:assert/strict';
import {slots,price,totals,checkout,confirmBooking} from '../domain.js';
// Fixed "now": 2026-12-01 00:00 Dhaka — start of the day (R20: regular calendar day).
const NOW=Date.parse('2026-12-01T00:00:00+06:00');
const hold={date:'2026-12-01',slot:0,until:NOW+300000};
const input={name:'Team A',mobile:'01712345678',discount:200,advance:500,method:'Cash',role:'Staff'};
test('16 ninety minute slots cover the whole day, 00:00 to 24:00',()=>{assert.equal(slots.length,16);assert.equal(slots[0].start24,'00:00');assert.equal(slots[0].end24,'01:30');assert.equal(slots[4].start24,'06:00');assert.equal(slots[15].start24,'22:30');assert.equal(slots[15].end24,'24:00');
  // people read the 12-hour clock (R46)
  assert.equal(slots[0].start,'12:00 am');assert.equal(slots[0].end,'1:30 am');assert.equal(slots[4].start,'6:00 am');assert.equal(slots[8].start,'12:00 pm');assert.equal(slots[13].start,'7:30 pm');assert.equal(slots[15].start,'10:30 pm');assert.equal(slots[15].end,'12:00 am');});
test('weekday, weekend and evening prices',()=>{assert.equal(price('2026-11-22',0),1800);assert.equal(price('2026-11-21',0),2200);assert.equal(price('2026-11-21',12),2600);assert.equal(price('2026-11-21',11),2200);assert.equal(price('2026-11-22',15),2200);assert.equal(price('2026-11-22',3),1800);assert.equal(price('2026-11-27',0),2200);/* Friday 00:00 is a weekend slot (R20) */});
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
  const during=NOW+60*60000;             // 01:00, slot 0 (00:00–01:30) still running → walk-in allowed
  assert.ok(confirmBooking({bookings:[]},h,input,during));
  const after=NOW+90*60000;              // 01:30 exactly → ended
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

// R20 migration of data saved under the old 06:00–06:00 rule
import {migrateState} from '../domain.js';
test('migration: old slots 0–11 keep their date and move to indices 4–15; old slots 12–15 move to the next date and become 0–3',()=>{
  const st={bookings:[{date:'2026-12-01',slot:0},{date:'2026-12-01',slot:11},{date:'2026-12-01',slot:12},{date:'2026-12-31',slot:15}],holds:[{date:'2026-12-01',slot:13}],blocked:['2026-12-01:5','2026-12-01:14']};
  assert.equal(migrateState(st),true);
  assert.deepEqual(st.bookings.map(b=>[b.date,b.slot]),[['2026-12-01',4],['2026-12-01',15],['2026-12-02',0],['2027-01-01',3]]);
  assert.deepEqual(st.holds.map(h=>[h.date,h.slot]),[['2026-12-02',1]]);
  assert.deepEqual(st.blocked,['2026-12-01:9','2026-12-02:2']);
  assert.equal(st.v,2);
});
test('migration keeps real clock times: old 06:00 slot is still 06:00; old after-midnight slot is still the same moment',()=>{
  // old slot 12 under date 2026-12-01 = 00:00 on 2 Dec. After migration: date 2026-12-02, slot index 0 = 00:00 on 2 Dec.
  const st={bookings:[{date:'2026-12-01',slot:12}],holds:[],blocked:[]};migrateState(st);
  assert.equal(slots[st.bookings[0].slot].start24,'00:00');assert.equal(st.bookings[0].date,'2026-12-02');
  const st2={bookings:[{date:'2026-12-01',slot:0}],holds:[],blocked:[]};migrateState(st2);assert.equal(slots[st2.bookings[0].slot].start24,'06:00');
});
test('migration runs once: a migrated state is left alone; empty/new state just gets the version',()=>{
  const st={v:2,bookings:[{date:'2026-12-01',slot:5}],holds:[],blocked:[]};assert.equal(migrateState(st),false);assert.equal(st.bookings[0].slot,5);
  const e={};assert.equal(migrateState(e),true);assert.equal(e.v,2);assert.equal(migrateState(e),false);
});
