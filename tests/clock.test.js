import test from 'node:test';
import assert from 'node:assert/strict';
import {operationalDate,slotStartMs,slotEndMs,isEnded,maxStaffDate,withinBookingLimit,assertCanBook} from '../clock.js';
const at=(iso)=>Date.parse(iso); // helper: ISO with explicit offset
const dhaka=(s)=>at(s+'+06:00');

// Fix 2: operational date
test('operational date flips at 06:00 Asia/Dhaka, not at midnight',()=>{
  assert.equal(operationalDate(dhaka('2026-12-02T05:59:59')),'2026-12-01');
  assert.equal(operationalDate(dhaka('2026-12-02T06:00:00')),'2026-12-02');
  assert.equal(operationalDate(dhaka('2026-12-02T00:00:00')),'2026-12-01'); // calendar midnight still previous day
  assert.equal(operationalDate(dhaka('2026-12-01T23:59:59')),'2026-12-01');
});
test('operational date does not depend on the machine timezone',()=>{
  // 18:00 UTC on 1 Dec == 00:00 Dhaka on 2 Dec → still operational 1 Dec.
  assert.equal(operationalDate(at('2026-12-01T18:00:00Z')),'2026-12-01');
  assert.equal(operationalDate(at('2026-12-02T00:00:00Z')),'2026-12-02');
});
test('slot times: slot 1 = 06:00–07:30, slot 13 starts 00:00 next calendar day, slot 16 ends 06:00',()=>{
  assert.equal(slotStartMs('2026-12-01',0),dhaka('2026-12-01T06:00:00'));
  assert.equal(slotEndMs('2026-12-01',0),dhaka('2026-12-01T07:30:00'));
  assert.equal(slotStartMs('2026-12-01',12),dhaka('2026-12-02T00:00:00'));
  assert.equal(slotEndMs('2026-12-01',15),dhaka('2026-12-02T06:00:00'));
});
test('a slot is ended exactly at its end time',()=>{
  assert.equal(isEnded('2026-12-01',0,dhaka('2026-12-01T07:29:59')),false);
  assert.equal(isEnded('2026-12-01',0,dhaka('2026-12-01T07:30:00')),true);
});
test('at 03:00 Dhaka the operational day is still yesterday: slots 1–14 ended, 15–16 open',()=>{
  const now=dhaka('2026-12-02T03:00:00');
  assert.equal(operationalDate(now),'2026-12-01');
  for(let i=0;i<=13;i++)assert.equal(isEnded('2026-12-01',i,now),true,'slot '+(i+1));
  assert.equal(isEnded('2026-12-01',14,now),false);
  assert.equal(isEnded('2026-12-01',15,now),false);
  assert.throws(()=>assertCanBook('Staff','2026-12-01',13,now),/already ended/);
  assert.doesNotThrow(()=>assertCanBook('Staff','2026-12-01',14,now));
});
test('past dates are fully ended; future dates are open',()=>{
  const now=dhaka('2026-12-01T12:00:00');
  assert.equal(isEnded('2026-11-30',15,now),true);
  assert.equal(isEnded('2026-12-02',0,now),false);
});

// Fix 3: Staff limit
test('maxStaffDate is operational today + 60 days',()=>{
  assert.equal(maxStaffDate('2026-12-01'),'2027-01-30');
  assert.equal(maxStaffDate('2026-12-31'),'2027-03-01');
  assert.equal(maxStaffDate('2027-01-01'),'2027-03-02');
});
test('Staff limit uses the operational date, not the calendar date',()=>{
  const now=dhaka('2026-12-02T03:00:00'); // operational 2026-12-01
  assert.equal(withinBookingLimit('Staff','2027-01-30',now),true);
  assert.equal(withinBookingLimit('Staff','2027-01-31',now),false);
});
test('Owner has no booking limit; unknown roles are treated as Staff',()=>{
  const now=dhaka('2026-12-01T12:00:00');
  assert.equal(withinBookingLimit('Owner','2030-01-01',now),true);
  assert.equal(withinBookingLimit('Staff','2030-01-01',now),false);
  assert.equal(withinBookingLimit(undefined,'2030-01-01',now),false);
  assert.throws(()=>assertCanBook('Staff','2030-01-01',0,now),/60 days/);
  assert.doesNotThrow(()=>assertCanBook('Owner','2030-01-01',0,now));
});
test('invalid date strings are rejected',()=>{assert.throws(()=>assertCanBook('Owner','nope',0),/valid date/);});
